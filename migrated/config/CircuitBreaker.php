<?php
/**
 * Circuit breaker and bounded retry (PHP 8.3+, no extensions or packages required).
 *
 * Protects the application from a dependency that is down or hanging:
 *     closed     calls pass through; failures are counted
 *     open       calls are rejected at once, so requests do not wait for timeouts
 *     half-open  after the reset timeout one probe call is let through; success
 *                closes the circuit, failure opens it again
 *
 * State is kept in small files, so it is shared by all requests of one container
 * and does not depend on any of the services being protected. Each operating
 * system user gets its own directory, so a root CLI process cannot leave files
 * that Apache (www-data) is unable to write.
 *
 * The breaker fails open: if its state cannot be read or written, calls are allowed.
 *
 * PCI DSS / PII: state and log lines hold the service name, counters and
 * timestamps only. Never pass tenant, patient or payment data as a service name.
 *
 * Environment:
 *     CIRCUIT_BREAKER_ENABLED            "0" disables
 *     CIRCUIT_BREAKER_FAILURE_THRESHOLD  failures that open the circuit (5)
 *     CIRCUIT_BREAKER_FAILURE_WINDOW     seconds in which they must occur (60)
 *     CIRCUIT_BREAKER_RESET_TIMEOUT      seconds open before a probe (30)
 *     CIRCUIT_BREAKER_STATE_DIR          base directory (system temp directory)
 */

declare(strict_types=1);

/** Thrown by CircuitBreaker::call() when the circuit is open and no fallback is given. */
final class CircuitOpenException extends RuntimeException
{
}

final class CircuitBreaker
{
    public const string CLOSED    = 'closed';
    public const string OPEN      = 'open';
    public const string HALF_OPEN = 'half_open';

    public function __construct(
        private readonly string $service,
        private readonly int $failureThreshold = 5,
        private readonly int $resetTimeout = 30,
        private readonly int $failureWindow = 60,
        private readonly ?string $stateDirectory = null,
        private readonly bool $enabled = true,
    ) {
        if (preg_match('/^[a-z0-9_-]+$/D', $service) !== 1) {
            throw new InvalidArgumentException('Invalid circuit breaker service name.');
        }
    }

    /** Creates a breaker configured from the CIRCUIT_BREAKER_* environment variables. */
    public static function forService(string $service): self
    {
        $directory = (string) getenv('CIRCUIT_BREAKER_STATE_DIR');

        return new self(
            $service,
            self::positiveIntFromEnv('CIRCUIT_BREAKER_FAILURE_THRESHOLD', 5),
            self::positiveIntFromEnv('CIRCUIT_BREAKER_RESET_TIMEOUT', 30),
            self::positiveIntFromEnv('CIRCUIT_BREAKER_FAILURE_WINDOW', 60),
            $directory !== '' ? $directory : null,
            getenv('CIRCUIT_BREAKER_ENABLED') !== '0',
        );
    }

    /** Reads a setting as a positive integer; anything else yields $default. */
    public static function positiveIntFromEnv(string $name, int $default): int
    {
        $value = (int) getenv($name);

        return $value > 0 ? $value : $default;
    }

    /**
     * Runs $operation, retrying with exponential backoff and jitter.
     *
     * Use only for operations that are safe to repeat, such as opening a connection.
     * Never use it for payment writes or other non-idempotent work.
     *
     * @template T
     * @param callable(): T             $operation
     * @param callable(Throwable): bool $isRetryable
     * @return T
     *
     * @throws Throwable the last failure, once attempts are used up or it is not retryable.
     */
    public static function retry(
        callable $operation,
        callable $isRetryable,
        int $attempts = 2,
        int $baseDelayMs = 200
    ): mixed {
        for ($attempt = 1; ; $attempt++) {
            try {
                return $operation();
            } catch (Throwable $e) {
                if ($attempt >= $attempts || !$isRetryable($e)) {
                    throw $e;
                }

                $delayMs = $baseDelayMs * (2 ** ($attempt - 1));
                usleep(($delayMs + random_int(0, $baseDelayMs)) * 1000);
            }
        }
    }

    /**
     * Runs $operation through the breaker.
     *
     * @template T
     * @param callable(): T                      $operation Must throw on failure.
     * @param (callable(Throwable): T)|null      $fallback  Used when the call fails or is rejected.
     * @return T
     *
     * @throws CircuitOpenException if the circuit is open and there is no fallback.
     * @throws Throwable            the failure of $operation, if there is no fallback.
     */
    public function call(callable $operation, ?callable $fallback = null): mixed
    {
        if (!$this->allowRequest()) {
            $rejection = new CircuitOpenException("Circuit '{$this->service}' is open.");

            return $fallback !== null ? $fallback($rejection) : throw $rejection;
        }

        try {
            $result = $operation();
        } catch (Throwable $e) {
            $this->recordFailure();

            return $fallback !== null ? $fallback($e) : throw $e;
        }

        $this->recordSuccess();

        return $result;
    }

    /**
     * Whether a call may be attempted now. In the half-open state only one caller
     * is given the probe; report its outcome with recordSuccess() or recordFailure().
     * An unreported probe expires after the reset timeout.
     */
    public function allowRequest(): bool
    {
        if (!$this->enabled || $this->read()['opened_at'] === 0) {
            return true;
        }

        $allowed = $this->update(function (array &$state): bool {
            $now = time();

            if ($state['opened_at'] === 0) {
                return true;
            }

            if ($now - $state['opened_at'] < $this->resetTimeout) {
                return false;
            }

            if ($state['probe_at'] !== 0 && $now - $state['probe_at'] < $this->resetTimeout) {
                return false;
            }

            $state['probe_at'] = $now;

            return true;
        });

        return $allowed ?? true;
    }

    public function recordSuccess(): void
    {
        // Healthy path: nothing is recorded, so nothing is written.
        if (!$this->enabled || $this->read() === self::emptyState()) {
            return;
        }

        $this->update(function (array &$state): bool {
            if ($state['opened_at'] !== 0) {
                $this->log('closed');
            }

            $state = self::emptyState();

            return true;
        });
    }

    public function recordFailure(): void
    {
        if (!$this->enabled) {
            return;
        }

        $this->update(function (array &$state): bool {
            $now = time();

            if ($state['opened_at'] !== 0) {
                // A failed probe restarts the open period. Late failures of calls
                // that started before the circuit opened do not extend it.
                if ($state['probe_at'] !== 0) {
                    $state['opened_at'] = $now;
                    $state['probe_at']  = 0;
                    $this->log('reopened');
                }

                return true;
            }

            if ($now - $state['first_failure_at'] > $this->failureWindow) {
                $state['failures']         = 0;
                $state['first_failure_at'] = $now;
            }

            if (++$state['failures'] >= $this->failureThreshold) {
                $state['opened_at'] = $now;
                $this->log('opened');
            }

            return true;
        });
    }

    /** @return self::CLOSED|self::OPEN|self::HALF_OPEN */
    public function state(): string
    {
        $openedAt = $this->enabled ? $this->read()['opened_at'] : 0;

        if ($openedAt === 0) {
            return self::CLOSED;
        }

        return time() - $openedAt < $this->resetTimeout ? self::OPEN : self::HALF_OPEN;
    }

    /** @return array{failures: int, first_failure_at: int, opened_at: int, probe_at: int} */
    private static function emptyState(): array
    {
        return ['failures' => 0, 'first_failure_at' => 0, 'opened_at' => 0, 'probe_at' => 0];
    }

    /** @return array{failures: int, first_failure_at: int, opened_at: int, probe_at: int} */
    private static function decode(string $json): array
    {
        $data  = json_decode($json, true);
        $state = self::emptyState();

        if (is_array($data)) {
            foreach ($state as $key => $default) {
                $state[$key] = is_int($data[$key] ?? null) ? $data[$key] : $default;
            }
        }

        return $state;
    }

    private function directory(): string
    {
        $base = $this->stateDirectory ?? sys_get_temp_dir() . '/medcare-circuit';
        $user = function_exists('posix_geteuid') ? (string) posix_geteuid() : 'shared';

        return rtrim($base, '/') . '/u' . $user;
    }

    private function path(): string
    {
        return $this->directory() . '/' . $this->service . '.json';
    }

    /** @return array{failures: int, first_failure_at: int, opened_at: int, probe_at: int} */
    private function read(): array
    {
        $path = $this->path();
        clearstatcache(true, $path);

        if (!is_file($path)) {
            return self::emptyState();
        }

        return self::decode((string) @file_get_contents($path));
    }

    /**
     * Changes the state under an exclusive lock.
     *
     * @param callable(array{failures: int, first_failure_at: int, opened_at: int, probe_at: int}&): bool $mutate
     *
     * @return bool|null The result of $mutate, or null if the state is not accessible.
     */
    private function update(callable $mutate): ?bool
    {
        $directory = $this->directory();

        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            $this->log('state unavailable');

            return null;
        }

        $handle = @fopen($this->path(), 'c+');

        if ($handle === false) {
            $this->log('state unavailable');

            return null;
        }

        try {
            if (!flock($handle, LOCK_EX)) {
                return null;
            }

            $state  = self::decode((string) stream_get_contents($handle));
            $result = $mutate($state);

            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string) json_encode($state));
            fflush($handle);

            return $result;
        } finally {
            // Closing the handle also releases the lock.
            fclose($handle);
        }
    }

    private function log(string $event): void
    {
        error_log(sprintf('[CIRCUIT] %s: %s', $this->service, $event));
    }
}
