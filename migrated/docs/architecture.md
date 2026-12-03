# MedCare CRM - Architecture Notes (PHP 8.3 Migration Target)

Last reviewed against the working tree: 2026-12-02. This review was done by reading the source. No code or tests were run. Paths are relative to `migrated/` unless they start with `training/`.

## 1. Overview

MedCare CRM is a multi-tenant clinic management application. The legacy system (`v5.7.2-legacy`, PHP 5.6, `mysql_*`) lives in `training/`. The migration target in `migrated/` runs on **PHP 8.3** with **PDO** against MariaDB / MySQL, with optional **Redis** caching, **RabbitMQ** events and file-based **circuit breakers**.

Each clinic is isolated by `tenant_id`, stored in `$_SESSION['tenant_id']` at login (`includes/auth.php:66-67`).

### Migration status

| Area | State |
|---|---|
| `config/`, `includes/`, `classes/`, `workers/`, `database/ConnectionFactory.php` | PHP 8.3, `declare(strict_types=1)` |
| `public/patients.php`, `public/billing.php`, `public/reports.php`, `public/health.php` | PHP 8.3, `declare(strict_types=1)` |
| `public/index.php` | Uses the migrated auth layer, but has no `strict_types` and still has a PHP 5.6 header |
| `public/appointments.php` | **Not migrated**: interpolated SQL through the deprecated `db_escape()` shim, no `strict_types` (see section 11) |

## 2. Runtime & Dependencies

Declared in `composer.json`:

| Item | Value |
|---|---|
| PHP | `^8.3`, Composer platform pinned to `8.3.0` |
| Extensions | `json`, `mbstring`, `openssl`, `pdo`, `pdo_mysql`, `sockets` |
| Packages | `php-amqplib/php-amqplib ^3.7`, `predis/predis ^3.8` |
| Dev packages | `phpunit/phpunit ^12.0` |
| Autoload | Classmap of `classes/` (`tests/` in development). The application loads its files with `require_once` |
| Scripts | `composer test`, `composer test:baseline`, `composer test:regression` |

Third-party code is loaded from `MEDCARE_VENDOR_DIR`, falling back to `vendor/` (`config/redis.php:27-34`, `config/rabbitmq.php:24-31`).

## 3. Containers (`docker-compose.yml`)

The database is hosted in the cloud; there is no local MySQL service.

| Service | Image / build | Port | Role |
|---|---|---|---|
| `php56-legacy` | `training/docker/Dockerfile.php56` | `8056` | Legacy application, legacy database (`DB_NAME`) |
| `php83-target` | `docker/Dockerfile.php83` | `8083` | Migrated web application, target database (`DB_NAME_MIGRATED`, injected as `DB_NAME`) |
| `php83-worker` | Same image as `php83-target` | none | Runs `workers/queue_worker.php` |
| `redis` | `redis:7-alpine` | not published | Cache only, no persistence, 128 MB, `volatile-lru` |
| `rabbitmq` | `rabbitmq:4-management-alpine` | `127.0.0.1:15672` (management UI) | Event broker with a persistent volume |

- Apache serves `public/` (`docker/Dockerfile.php83:34`). The image adds `pdo`, `pdo_mysql`, `mysqli`, `sockets` and `pcntl` (`docker/Dockerfile.php83:13`).
- **Pre-launch gate**: Apache starts only if `tests/tests.php` exits with code 0, with the circuit breaker disabled for that run (`docker-compose.yml:78`). A failing gate is retried up to 3 times (`docker-compose.yml:79`).
- The image health check calls `public/health.php` (`docker/Dockerfile.php83:55-56`). It is disabled for the worker.

## 4. Configuration (`config/`)

| File | Responsibility |
|---|---|
| `config.php` | Error reporting, timezone (`Asia/Singapore`), `APP_NAME`, `APP_VERSION` (`5.7.2`), `TAX_RATE` (0.09), `LOG_FILE`, settings from the environment |
| `db.php` | Shared PDO connection, query, fetch and transaction helpers |
| `CircuitBreaker.php` | Circuit breaker and bounded retry |
| `redis.php` | Optional tenant-scoped cache |
| `rabbitmq.php` | Queue topology and event publishing |

### Changes from the legacy configuration

| Concern | Legacy (`training/config/`) | Current (`config/`) |
|---|---|---|
| Error output | `E_ALL ^ E_NOTICE ^ E_DEPRECATED`, displayed on screen | `E_ALL`, logged only; exception arguments kept out of stack traces (`config/config.php:14-20`) |
| Constants | `define()` throughout | `const` for fixed values; `define()` with a `(string)` cast for environment values (`config/config.php:24-36`) |
| `APP_VERSION` | `5.7.2-legacy` | `5.7.2` |
| Legacy note key | Hard-coded in source | Read from `LEGACY_CRYPTO_KEY` (`config/config.php:36`) |
| Database API | `mysql_*` with a global `$db_conn` | PDO held in a function-static variable (`config/db.php:28-92`) |
| Character set | `utf8` | `utf8mb4` (`config/db.php:44`) |
| Connection failure | `die()` with the driver message | `RuntimeException` without connection details; timeout, retry and circuit breaker (`config/db.php:62-87`) |
| Query failure | Logs the driver message and full SQL | Logs SQLSTATE and driver code only; rethrows inside a transaction (`config/db.php:116-141`) |
| Transactions | None | `db_transaction()` (`config/db.php:173-190`) |
| New files | n/a | `CircuitBreaker.php`, `redis.php`, `rabbitmq.php` |

In git history, commit `72072a1` removed the hard-coded database fallback values from `training/config/config.php`. `migrated/` was untracked at the time of this review, so the right-hand column comes from comparing the two directory trees.

### Environment variables

| Area | Variables (default) |
|---|---|
| Database | `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASS`, `DB_NAME`, `DB_CONNECT_TIMEOUT` (5 s), `DB_CONNECT_ATTEMPTS` (2) |
| Circuit breaker | `CIRCUIT_BREAKER_ENABLED` (`0` disables), `CIRCUIT_BREAKER_FAILURE_THRESHOLD` (5), `CIRCUIT_BREAKER_FAILURE_WINDOW` (60 s), `CIRCUIT_BREAKER_RESET_TIMEOUT` (30 s), `CIRCUIT_BREAKER_STATE_DIR` (system temp directory) |
| Redis | `REDIS_HOST`, `REDIS_PORT` (6379), `REDIS_PASSWORD`, `CACHE_ENABLED` (`0` disables), `CACHE_TTL` (60 s) |
| RabbitMQ | `RABBITMQ_HOST`, `RABBITMQ_PORT` (5672), `RABBITMQ_USER`, `RABBITMQ_PASS`, `RABBITMQ_VHOST` (`/`) |
| Legacy note encryption | `LEGACY_CRYPTO_KEY` (none) |
| Composer | `MEDCARE_VENDOR_DIR` (`vendor/`) |

## 5. Entry Points

| File | Function | Data access |
|---|---|---|
| `public/index.php` | Login, logout, main menu | `authenticate_user()` |
| `public/patients.php` | Patient directory, search, inline creation | `PatientManager` |
| `public/appointments.php` | Appointment listing and scheduling | Inline SQL |
| `public/billing.php` | Invoice list, total preview, payment recording | `BillingManager` |
| `public/reports.php` | Revenue and doctor utilization report, CSV export; voided invoices excluded | Inline prepared SQL |
| `public/health.php` | Liveness check; circuit states shown to loopback requests only | None |
| `workers/queue_worker.php` | CLI consumer that writes `audit_logs` | Inline prepared SQL |
| `database/ConnectionFactory.php` | Loads `.env`, returns the shared PDO connection; CLI connection test | `db_connect()` |

## 6. Core Layers

### Authentication (`includes/auth.php`)
- Sessions use strict mode, `HttpOnly`, `SameSite=Lax`, and `Secure` under HTTPS (`includes/auth.php:15-22`).
- Passwords are verified with `password_verify()`; bcrypt cost 12 (`includes/auth.php:12-13`). Hashes are upgraded only through `password_needs_rehash()` after a successful login (`includes/auth.php:73-78`).
- The session ID is regenerated at login (`includes/auth.php:65`).
- The user lookup by username is the one query not scoped by tenant, because the tenant is unknown until login succeeds (`includes/auth.php:40-46`).
- Helpers: `require_login()`, `current_tenant_id()`, `current_user_id()`, `current_user_role()`.

### Helpers (`includes/helpers.php`)
- `sanitize_input()` (trim only), `validate_email_legacy()` and `validate_phone_legacy()` (`preg_match`), tag parsing and formatting.
- `calculate_invoice_total()`: legacy maths, intentionally unchanged (MED-103).
- `encrypt_note_legacy()`: OpenSSL AES-192-CBC reproducing the former `mcrypt` byte layout. Static key and IV, no authentication; not for new data.
- `log_crm_event()`: appends JSON context to `logs/app.log` without redaction.

### Business classes (`classes/`)
Both take `int $tenantId` in the constructor, scope their queries to it and bind all values.

| Class | Methods | Side effects |
|---|---|---|
| `PatientManager` | `searchPatients()`, `getPatientById()` (full row, never cached), `createPatient()` (validates email, phone, date of birth, gender; status forced to `active`) | Caches searches; on creation invalidates `patients` and publishes `patient.created` |
| `BillingManager` | `listInvoices()`, `recordPayment()`, `countBillableItems()` | Caches invoice lists; after a payment invalidates `invoices`, logs and publishes `payment.recorded` |

## 7. Request and Event Flows

### Payment recording

```text
billing.php
  -> BillingManager::recordPayment()
       db_transaction:
         SELECT invoice ... WHERE id AND tenant_id FOR UPDATE
         INSERT payments
         UPDATE invoices
       after commit:
         cache_invalidate(tenant, 'invoices')
         log_crm_event()
         queue_publish('payment.recorded')
  -> medcare.events -> medcare.audit -> queue_worker.php -> INSERT audit_logs
                                              rejected -> medcare.audit.dead
```

Source: `classes/BillingManager.php:81-178`. Card numbers are deliberately not read (`public/billing.php:22`).

### Patient creation
`patients.php` -> `PatientManager::createPatient()` -> insert -> cache invalidation -> `patient.created` event with identifiers only (`classes/PatientManager.php:104-167`).

## 8. Database

Tables (`database/schema_php8_tables.sql`, all InnoDB, `utf8mb4`): `tenants`, `users`, `patients`, `appointments`, `invoices`, `payments`, `audit_logs`.

- Connection options: exceptions, associative fetch, native prepares, multi-statements disabled (`config/db.php:54-60`).
- The session uses the non-strict `sql_mode = 'NO_ENGINE_SUBSTITUTION'` for legacy compatibility (`config/db.php:74-75`), so input must be validated in PHP.
- Outside a transaction, `db_query()` returns `false` on failure and callers must check it. Inside a transaction it throws.
- Only connecting is retried. Queries are never retried.
- Trainees use `traineeXX` with `medcare_legacy_XX` and `medcare_php8_XX`. `root` is never used.

## 9. Resiliency, Cache and Queue

| Dependency | Timeouts | Behaviour on failure |
|---|---|---|
| Database | Connect timeout 5 s, 2 attempts on transient errors | `RuntimeException`; circuit `database` |
| Redis | 0.5 s connect and read/write | Falls through to the database; circuit `redis` |
| RabbitMQ | 2 s connect, 3 s read/write and publisher confirm for web requests | `queue_publish()` returns `false`, never throws, no retry; circuit `rabbitmq` |

- **Circuit breaker** (`config/CircuitBreaker.php`): closed, open and half-open states kept in per-user files. It fails open if the state is inaccessible, so it is not a security control.
- **Cache keys**: `medcare:{database}:t{tenantId}:{namespace}:v{version}:{hash}`. Invalidation increments the version (`config/redis.php:170-201`). Cached patient rows contain PII (date of birth, phone, email), but not `national_id`.
- **Queue**: durable exchanges and queues, persistent messages, publisher confirms. Payloads carry identifiers, amounts and status codes only.
- **Worker**: dead-letters malformed or database-rejected messages; requeues on other failures and exits so it restarts (`workers/queue_worker.php:120-148`). Its duplicate check is sufficient for a single worker only (`workers/queue_worker.php:64-66`).

## 10. Testing

| File | Purpose |
|---|---|
| `tests/tests.php` | Pre-launch gate: platform check, baseline tests, connection test, regression tests |
| `tests/BaselineInvoiceHelperTest.php` | Pins current invoice maths; no database |
| `tests/PatientSearchRegressionTest.php` | Tenant isolation and status filtering (MED-101); only runs against `medcare_php8_XX` with a non-root user; setup is additive |
| `tests/bootstrap.php` | Loads `.env`, targets the PHP 8 database, disables the cache |
| `tests/Support/TestDatabase.php` | Test connection and synthetic fixtures; no current reference to it was found in the application or tests |

## 11. Compliance Boundaries and Open Items

### Required boundaries
1. **Multi-tenant isolation**: every query on `patients`, `appointments`, `invoices`, `payments` and `audit_logs` must be scoped to `tenant_id`, with parentheses around `OR` conditions.
2. **PCI DSS & PII**: `national_id`, date of birth, clinical notes, card data and other unredacted PII must never be logged or placed in AI prompts, embeddings or test output.
3. **Database integrity**: payment insert and invoice update must be atomic. Use prepared statements.
4. **Passwords**: `password_hash()` / `password_verify()` with bcrypt cost 12. No bulk resets or rewrites of stored hashes.

### Confirmed findings (from code reading)

| # | Finding | Location |
|---|---|---|
| 1 | Scheduling does not check that `patient_id` and `doctor_id` belong to the tenant | `public/appointments.php:23-26` |
| 2 | The appointment list joins `patients` and `users` without matching `tenant_id`; with finding 1, another clinic's patient name and MRN can be displayed | `public/appointments.php:36-40` |
| 3 | Appointment SQL is built by interpolation, not bound parameters | `public/appointments.php:18-47` |
| 4 | Payment amounts are not validated: zero, negative, non-numeric and overpayments are accepted (MED-103) | `classes/BillingManager.php:87-88`, `158-171` |
| 5 | `payment_method` is stored without an allow-list check | `classes/BillingManager.php:158-162` |
| 6 | GST is calculated before insurance is deducted, and `total_due` can be negative (MED-103; billing rule unconfirmed) | `includes/helpers.php:78-81` |
| 7 | `log_crm_event()` does not redact. The current calls in `classes/` pass identifiers, amounts and references only | `includes/helpers.php:131-136` |
| 8 | Forms carry no CSRF token, and logout is a plain GET | `public/index.php:11-15`, `48`; `public/patients.php:22`; `public/billing.php:19-28`; `public/appointments.php:15` |
| 9 | The login form is pre-filled with a username and password | `public/index.php:49-50` |
| 10 | The gate's extension check omits `sockets`, which `composer.json` requires | `tests/tests.php:56-59` |
| 11 | Outdated comments: PHP 5.6 headers, and a test docblock that says search tests error until migration | `public/index.php:3`, `public/appointments.php:3`, `tests/PatientSearchRegressionTest.php:17-20` |

### Hypotheses (not verified)
- Database traffic may be unencrypted: no PDO TLS options are set (`config/db.php:54-60`) although the database is cloud-hosted. Server or network settings were not checked.
- A database connection failure may surface as an unhandled `RuntimeException` on pages that do not catch it, for example `public/billing.php:23`.

### Missing requirements
- The billing rule for GST, insurance and negative totals (finance confirmation needed).
- Delivery guarantee for audit events: there is no outbox, so an event that fails to publish is only logged as a warning and no `audit_logs` row is written (`classes/PatientManager.php:162-164`, `classes/BillingManager.php:118-120`).
- Audit coverage beyond patient creation and payments (logins, appointments, record views).
- Role-based authorization: `current_user_role()` exists, but the pages only call `require_login()`.
- Login rate limiting or account lockout.
