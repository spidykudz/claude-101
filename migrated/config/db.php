<?php
/**
 * PDO Database Connection & Helpers (PHP 8.3+, MariaDB / MySQL 5.7+)
 *
 * New code must pass values as bound parameters:
 *     db_query('SELECT ... WHERE tenant_id = ? AND id = ?', [$tenantId, $id]);
 *
 * Multi-table writes must go through db_transaction().
 *
 * Resiliency: connecting has a timeout, is retried on transient errors and is
 * guarded by the "database" circuit breaker. Queries are never retried, because
 * writes such as payments are not safe to repeat.
 *
 * Environment: DB_CONNECT_TIMEOUT (seconds, 5), DB_CONNECT_ATTEMPTS (2).
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/CircuitBreaker.php';

/**
 * Returns the shared PDO connection, opening it on first use.
 *
 * @throws RuntimeException if the connection cannot be established, or if the
 *                          circuit is open after repeated failures.
 */
function db_connect(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = (string) DB_HOST;
    $port = (string) DB_PORT;

    // Support the legacy "host:port" form of DB_HOST.
    if (preg_match('/^([^:]+):(\d+)$/', $host, $matches) === 1) {
        [, $host, $port] = $matches;
    }

    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $host, (string) DB_NAME);
    if ($port !== '') {
        $dsn .= ';port=' . $port;
    }

    // PHP 8.4 introduced Pdo\Mysql; the PDO::MYSQL_* constants are deprecated from 8.5.
    $multiStatements = PHP_VERSION_ID >= 80400
        ? \Pdo\Mysql::ATTR_MULTI_STATEMENTS
        : PDO::MYSQL_ATTR_MULTI_STATEMENTS;

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_TIMEOUT            => CircuitBreaker::positiveIntFromEnv('DB_CONNECT_TIMEOUT', 5),
        $multiStatements             => false,
    ];

    $breaker = CircuitBreaker::forService('database');

    if (!$breaker->allowRequest()) {
        error_log('[DB ERROR] Connection skipped: circuit open');
        throw new RuntimeException('Database connection failed.');
    }

    try {
        $connection = CircuitBreaker::retry(
            static function () use ($dsn, $options): PDO {
                $connection = new PDO($dsn, (string) DB_USER, (string) DB_PASS, $options);

                // Preserves the legacy non-strict mode (legacy writes rely on values such as '0000-00-00').
                $connection->exec("SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'");

                return $connection;
            },
            db_is_transient_error(...),
            CircuitBreaker::positiveIntFromEnv('DB_CONNECT_ATTEMPTS', 2)
        );
    } catch (PDOException $e) {
        $breaker->recordFailure();
        error_log('[DB ERROR] Connection failed (code ' . $e->getCode() . ')');
        // The original exception is not chained, to keep connection details out of output.
        throw new RuntimeException('Database connection failed.');
    }

    $breaker->recordSuccess();

    return $pdo = $connection;
}

/**
 * Whether a connection error may succeed on retry: too many connections
 * (1040, 1203), server unreachable (2002, 2003) or connection lost (2006, 2013).
 * Rejected credentials and unknown databases are not retried.
 */
function db_is_transient_error(Throwable $e): bool
{
    if (!$e instanceof PDOException) {
        return false;
    }

    return in_array((int) ($e->errorInfo[1] ?? $e->getCode()), [1040, 1203, 2002, 2003, 2006, 2013], true);
}

/**
 * Prepares and executes a statement.
 *
 * Outside a transaction, a failure is logged and returns false (legacy contract).
 * Inside a transaction, the PDOException is rethrown so the caller can roll back.
 *
 * @param array<int|string, mixed> $params Positional (?) or named (:name) bindings.
 */
function db_query(string $sql, array $params = []): PDOStatement|false
{
    $pdo = db_connect();
    db_affected_rows(0);

    try {
        $statement = $pdo->prepare($sql);
        $statement->execute($params);
    } catch (PDOException $e) {
        // SQL text and driver messages are not logged: both can contain PII or card data.
        error_log(sprintf(
            '[DB ERROR] SQLSTATE %s, driver code %s',
            (string) $e->getCode(),
            (string) ($e->errorInfo[1] ?? 'n/a')
        ));

        if ($pdo->inTransaction()) {
            throw $e;
        }

        return false;
    }

    db_affected_rows($statement->rowCount());

    return $statement;
}

/**
 * @return list<array<string, mixed>>
 */
function db_fetch_all(PDOStatement|false $statement): array
{
    return $statement === false ? [] : $statement->fetchAll();
}

/**
 * @return array<string, mixed>|null The next row, or null if there is none.
 */
function db_fetch_one(PDOStatement|false $statement): ?array
{
    if ($statement === false) {
        return null;
    }

    $row = $statement->fetch();

    return $row === false ? null : $row;
}

/**
 * Runs $work inside a transaction: commits on success, rolls back on any error.
 *
 * @template T
 * @param callable(PDO): T $work
 * @return T
 */
function db_transaction(callable $work): mixed
{
    $pdo = db_connect();
    $pdo->beginTransaction();

    try {
        $result = $work($pdo);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $e;
    }

    return $result;
}

/**
 * Escapes a value for interpolation between quotes in a SQL string.
 *
 * @deprecated Transitional shim for legacy callers only. Use bound parameters with db_query().
 */
function db_escape(string|int|float|null $value): string
{
    // PDO::quote() adds surrounding quotes; legacy callers supply their own.
    return substr(db_connect()->quote((string) $value), 1, -1);
}

function db_last_insert_id(): int
{
    return (int) db_connect()->lastInsertId();
}

/**
 * Rows affected by the last db_query() call.
 *
 * @param int|null $record Internal use by db_query().
 */
function db_affected_rows(?int $record = null): int
{
    static $count = 0;

    if ($record !== null) {
        $count = $record;
    }

    return $count;
}
