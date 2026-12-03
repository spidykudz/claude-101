# MedCare CRM - Target PHP 8.x Coding Standards

## 1. Runtime & Dependencies

- **Runtime target**: PHP 8.3 (`"php": "^8.3"`). Composer resolves against platform `8.3.0`, so dependencies must remain installable on 8.3.
- **Strict types**: Use `declare(strict_types=1);` in all new, extracted or refactored files.
- **Required extensions**: `json`, `mbstring`, `openssl`, `pdo`, `pdo_mysql`, `sockets`.

| Package | Constraint | Purpose |
|---|---|---|
| `php-amqplib/php-amqplib` | `^3.7` | RabbitMQ queue |
| `predis/predis` | `^3.8` | Redis cache |
| `phpunit/phpunit` (dev) | `^12.0` | Tests |

- **Autoloading**: Composer classmaps `classes/` (and `tests/` for development). Files in `config/` are not autoloaded; load them with `require_once __DIR__ . '/...'`.
- **Vendor directory**: Code that loads third-party packages must honour `MEDCARE_VENDOR_DIR` (the Docker image keeps dependencies outside the mounted source folder), falling back to `vendor/`.
- **Version compatibility**: Where an API differs between PHP versions, branch on `PHP_VERSION_ID` (e.g. `Pdo\Mysql::ATTR_MULTI_STATEMENTS` on 8.4+, `PDO::MYSQL_ATTR_MULTI_STATEMENTS` before).

## 2. Configuration (`config/`)

| File | Responsibility |
|---|---|
| `config.php` | Application constants and database settings read from the environment |
| `db.php` | PDO connection, query and transaction helpers |
| `CircuitBreaker.php` | Circuit breaker and bounded retry |
| `redis.php` | Optional tenant-scoped cache |
| `rabbitmq.php` | Event publishing and queue topology |

- Read hosts, credentials and tunables from environment variables. Never hard-code secrets.
- Numeric tunables should fall back to a safe default when missing or invalid (see `CircuitBreaker::positiveIntFromEnv()`).

| Area | Variables (default) |
|---|---|
| Database | `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASS`, `DB_NAME`, `DB_CONNECT_TIMEOUT` (5 s), `DB_CONNECT_ATTEMPTS` (2) |
| Circuit breaker | `CIRCUIT_BREAKER_ENABLED` (`0` disables), `CIRCUIT_BREAKER_FAILURE_THRESHOLD` (5), `CIRCUIT_BREAKER_FAILURE_WINDOW` (60 s), `CIRCUIT_BREAKER_RESET_TIMEOUT` (30 s), `CIRCUIT_BREAKER_STATE_DIR` (system temp directory) |
| Redis | `REDIS_HOST`, `REDIS_PORT` (6379), `REDIS_PASSWORD`, `CACHE_ENABLED` (`0` disables), `CACHE_TTL` (60 s) |
| RabbitMQ | `RABBITMQ_HOST`, `RABBITMQ_PORT` (5672), `RABBITMQ_USER`, `RABBITMQ_PASS`, `RABBITMQ_VHOST` (`/`) |
| Legacy note encryption | `LEGACY_CRYPTO_KEY` (none) |
| Composer | `MEDCARE_VENDOR_DIR` (`vendor/`) |

## 3. Database Access (`config/db.php`)

- Use **PDO** through the shared helpers. Do not open separate connections.
- The connection uses `ERRMODE_EXCEPTION`, `FETCH_ASSOC`, `EMULATE_PREPARES => false`, multi-statements disabled and `utf8mb4`. Do not weaken these.
- The session runs with `sql_mode = 'NO_ENGINE_SUBSTITUTION'` (non-strict) because legacy writes rely on values such as `'0000-00-00'`. The database will not reject all invalid data, so validate input in PHP.
- Pass every value as a bound parameter (`?` or named). Never interpolate variables into SQL.

```php
db_query('SELECT ... WHERE tenant_id = ? AND id = ?', [$tenantId, $id]);
```

| Helper | Use |
|---|---|
| `db_connect()` | Shared connection; throws `RuntimeException` on failure or open circuit |
| `db_query()` | Prepare and execute with bound parameters |
| `db_fetch_all()` / `db_fetch_one()` | Read results |
| `db_transaction()` | Run work atomically |
| `db_last_insert_id()` / `db_affected_rows()` | Write results |
| `db_escape()` | **Deprecated**: legacy callers only. Never use in new code |

- **Error contract**: Outside a transaction, a failed `db_query()` is logged and returns `false`; callers **must** check for it. `db_fetch_all()` and `db_fetch_one()` turn `false` into `[]` and `null`, so check the statement first when a failure must be distinguished from an empty result. Inside a transaction, the `PDOException` is rethrown.
- **Never retry queries.** Writes such as payments are not safe to repeat. Only connecting is retried, and only on transient errors (`db_is_transient_error()`).

## 4. Multi-Tenant Guard

- Every repository method MUST accept an explicit `int $tenantId` and enforce `tenant_id = :tenant_id`.
- Put parentheses around any `OR` clauses.
- The tenant scope also applies to cache keys (section 7).

```sql
WHERE tenant_id = :tenant_id AND (first_name LIKE :first OR last_name LIKE :last)
```

## 5. Transactions

Multi-table writes (e.g. recording a payment and updating an invoice) MUST go through `db_transaction()`, which commits on success and rolls back on any `Throwable`.

```php
db_transaction(function (PDO $pdo) use ($tenantId, $invoiceId): void {
    // db_query() calls here throw on failure, which triggers the rollback.
});
```

Invalidate caches and publish events **after** the transaction has committed, never inside it.

## 6. Resiliency (`config/CircuitBreaker.php`)

- Guard each external dependency with `CircuitBreaker::forService($name)`. Names must match `^[a-z0-9_-]+$` and must never contain tenant, patient or payment data. Existing names: `database`, `redis`, `rabbitmq`.
- Set explicit, short timeouts on every network client.
- Prefer `$breaker->call($operation, $fallback)`; `$operation` must throw on failure. Without a fallback, an open circuit throws `CircuitOpenException`.
- When using `allowRequest()` directly, report the outcome with `recordSuccess()` or `recordFailure()`.
- Use `CircuitBreaker::retry()` only for operations that are safe to repeat, such as opening a connection. Never for payment writes or other non-idempotent work.
- The breaker **fails open**: if its state cannot be read or written, calls are allowed. Do not rely on it as a security control.

## 7. Caching (`config/redis.php`)

- The cache is optional. Every feature MUST work correctly when Redis is disabled or unavailable.
- Read through `cache_remember($tenantId, $namespace, $filters, $loader)`:
  - `$filters` must include everything that changes the result, apart from the tenant.
  - `$loader` returns `null` on failure; failures are never cached.
  - Values are stored as JSON, so cache only arrays that survive a JSON round trip.
- After a committed write, call `cache_invalidate($tenantId, $namespace)`. If it returns `false`, entries may stay stale for up to `CACHE_TTL` seconds.
- Do not build keys by hand. The format is `medcare:{database}:t{tenantId}:{namespace}:v{version}:{hash}`; filter values are hashed so search terms do not appear in key names.
- Never cache `national_id` or card data. Cached rows may contain patient names and contact details, so treat Redis as holding PII.

## 8. Messaging (`config/rabbitmq.php`)

- Publish with `queue_publish($event, $payload)` after the database write is committed. It never throws and returns `true` only when the broker confirms the message; check the result if delivery matters.
- A failed publish is **not retried**, because the broker may already hold the message. Consumers can use the message `id` to detect duplicates.
- Payloads carry identifiers, amounts and status codes only. Never publish card data, `national_id`, names, contact details or submitted free text.
- Use the `EVENT_*` and `QUEUE_*` constants. Current events: `patient.created`, `payment.recorded`. A new event must also be added to the bindings in `rabbitmq_declare_topology()`.
- Exchanges and queues are durable and messages persistent. Rejected messages are dead-lettered to `medcare.audit.dead`. The consumer is `workers/queue_worker.php`.
- Callers of `rabbitmq_connect()` must close the connection. Use a heartbeat only for long-running consumers.

## 9. Security & Compliance

- Use `password_hash()` / `password_verify()` instead of `md5()`.
- Use `preg_match()` instead of `ereg()` / `eregi()`.
- Redact PII (`national_id`, `email`, `phone`) and payment card data before logging.
- Do not log SQL text or driver, broker or cache exception messages: they can contain PII, card data or connection details. Log the operation with an error code or exception class.
- Do not chain connection exceptions into errors that may reach output.

## 10. Testing

- Write PHPUnit tests for all bug fixes and refactored services.
- Never claim tests passed without actual CLI execution output.

| Command | Runs |
|---|---|
| `composer test` | Full PHPUnit suite |
| `composer test:baseline` | `tests/BaselineInvoiceHelperTest.php` |
| `composer test:regression` | `tests/PatientSearchRegressionTest.php` |

## 11. Small Reviewable Changes

Separate PHP 8 compatibility fixes from optional structural refactors.

## 12. Legacy Note Encryption

`LEGACY_CRYPTO_KEY` is read from the environment and is needed only by `encrypt_note_legacy()`, which throws if it is unset. The legacy format has a static key, a static IV and no authentication. Do not use it for new data.
