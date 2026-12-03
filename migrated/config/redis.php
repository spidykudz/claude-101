<?php
/**
 * Redis cache (PHP 8.3+, predis).
 *
 * The cache is optional: if Redis is not configured or not reachable, every call
 * falls through to the database. After repeated failures the "redis" circuit
 * breaker skips Redis, so that requests do not wait for its timeouts.
 *
 * Keys are scoped by database and tenant:
 *     medcare:{database}:t{tenantId}:{namespace}:v{version}:{hash}
 * cache_invalidate() increments the version, which orphans every older entry of
 * that tenant and namespace. Orphaned entries expire through their TTL.
 *
 * PCI DSS / PII: cached rows can contain patient names and contact details. Never
 * cache national_id or card data. Filter values are hashed so that search terms
 * do not appear in key names.
 *
 * Environment: REDIS_HOST, REDIS_PORT (6379), REDIS_PASSWORD,
 *              CACHE_ENABLED ("0" disables), CACHE_TTL (seconds, 60).
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/CircuitBreaker.php';

// The Docker image keeps dependencies outside the mounted source folder.
(static function (): void {
    $autoload = (getenv('MEDCARE_VENDOR_DIR') ?: __DIR__ . '/../vendor') . '/autoload.php';

    if (is_file($autoload)) {
        require_once $autoload;
    }
})();

/**
 * Returns the shared Redis client, connecting on first use.
 *
 * @return Predis\Client|null Null if the cache is disabled or unavailable, or its
 *                            circuit is open. A failed connection is not retried
 *                            again during the same request.
 */
function redis_connect(): ?Predis\Client
{
    static $client = null;
    static $attempted = false;

    if ($attempted) {
        return $client;
    }
    $attempted = true;

    $host = (string) getenv('REDIS_HOST');

    if ($host === '' || getenv('CACHE_ENABLED') === '0' || !class_exists(Predis\Client::class)) {
        return null;
    }

    $parameters = [
        'scheme'             => 'tcp',
        'host'               => $host,
        'port'               => (int) (getenv('REDIS_PORT') ?: 6379),
        'timeout'            => 0.5,
        'read_write_timeout' => 0.5,
    ];

    $password = (string) getenv('REDIS_PASSWORD');
    if ($password !== '') {
        $parameters['password'] = $password;
    }

    if (!redis_breaker()->allowRequest()) {
        return null;
    }

    try {
        $connection = new Predis\Client($parameters);
        $connection->connect();
    } catch (Predis\PredisException $e) {
        redis_breaker()->recordFailure();
        redis_log_failure('connect', $e);

        return null;
    }

    // Success is recorded by the caller once a command has worked: a server can
    // accept connections and still time out on every command.
    return $client = $connection;
}

function redis_breaker(): CircuitBreaker
{
    static $breaker = null;

    return $breaker ??= CircuitBreaker::forService('redis');
}

/**
 * Returns the cached value, or runs $loader and caches its result.
 *
 * @param string                          $namespace Group of entries that are invalidated together.
 * @param array<int|string, mixed>        $filters   Everything that changes the result, apart from the tenant.
 * @param callable(): (array<mixed>|null) $loader    Returns null on failure; failures are never cached.
 *
 * @return array<mixed>|null The value, or null if $loader failed.
 */
function cache_remember(int $tenantId, string $namespace, array $filters, callable $loader): ?array
{
    $redis = redis_connect();

    if ($redis === null) {
        return $loader();
    }

    $key = null;

    try {
        // The version is read before the database query. If a write happens in between,
        // the result is stored under the old version and is never served again.
        $version = (int) $redis->get(cache_version_key($tenantId, $namespace));
        $key     = sprintf(
            '%s:v%d:%s',
            cache_prefix($tenantId, $namespace),
            $version,
            hash('sha256', serialize($filters))
        );

        $cached = $redis->get($key);
        redis_breaker()->recordSuccess();

        if ($cached !== null) {
            $value = json_decode($cached, true);

            if (is_array($value)) {
                return $value;
            }
        }
    } catch (Predis\PredisException $e) {
        redis_breaker()->recordFailure();
        redis_log_failure('read', $e);
        // Skips the write below, which would only wait for another timeout.
        $key = null;
    }

    $value = $loader();

    if ($value === null || $key === null) {
        return $value;
    }

    try {
        $redis->setex($key, cache_ttl(), json_encode($value, JSON_THROW_ON_ERROR));
    } catch (Predis\PredisException $e) {
        redis_breaker()->recordFailure();
        redis_log_failure('write', $e);
    } catch (JsonException $e) {
        // A value that cannot be encoded says nothing about the health of Redis.
        redis_log_failure('write', $e);
    }

    return $value;
}

/**
 * Invalidates all cached entries of one tenant and namespace. Call after the write is committed.
 *
 * @return bool False if the cache could not be invalidated. Entries then stay
 *              stale for at most CACHE_TTL seconds.
 */
function cache_invalidate(int $tenantId, string $namespace): bool
{
    $redis = redis_connect();

    if ($redis === null) {
        return false;
    }

    try {
        // The version key has no TTL, so the volatile-lru policy never evicts it.
        $redis->incr(cache_version_key($tenantId, $namespace));
    } catch (Predis\PredisException $e) {
        redis_breaker()->recordFailure();
        redis_log_failure('invalidate', $e);

        return false;
    }

    redis_breaker()->recordSuccess();

    return true;
}

function cache_prefix(int $tenantId, string $namespace): string
{
    return sprintf('medcare:%s:t%d:%s', (string) DB_NAME, $tenantId, $namespace);
}

function cache_version_key(int $tenantId, string $namespace): string
{
    return cache_prefix($tenantId, $namespace) . ':version';
}

function cache_ttl(): int
{
    $ttl = (int) getenv('CACHE_TTL');

    return $ttl > 0 ? $ttl : 60;
}

/** Only the operation and exception class are logged: messages can contain connection details. */
function redis_log_failure(string $operation, Throwable $e): void
{
    error_log(sprintf('[CACHE ERROR] %s failed (%s)', $operation, $e::class));
}
