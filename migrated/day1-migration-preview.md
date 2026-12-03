# Task 4: Minimal Migration Preview

Goal: run `patients.php` and `PatientManager.php` on PHP 8.3 against `medcare_php8_XX` using PDO. Nothing has been edited. Based on `migrated/day1-trace-patients.md` and `docs/coding-standards.md`.

## A. Compatibility Changes

| # | Location | Change | Proof |
| --- | --- | --- | --- |
| A1 | `config/db.php:12-35` | PDO connection with host, port, database and `charset=utf8mb4`; `ERRMODE_EXCEPTION`; emulated prepares off | Connects as `traineeXX` |
| A2 | `config/db.php:33` | Drop the permissive `sql_mode` override | Invalid data is rejected |
| A3 | `config/db.php:37-69` | Replace the `mysql_*` helpers with prepared statements | No `mysql_` calls on the path |
| A4 | `classes/PatientManager.php:18-23` | `__construct()` with a typed property | Tenant ID is set |
| A5 | `classes/PatientManager.php:52` | Remove `last_query` or declare it | No deprecation |
| A6 | `classes/PatientManager.php:60` | Replace `each()` with `foreach` | Rows include `full_name` |
| A7 | `classes/PatientManager.php:68-76`, `classes/PatientManager.php:102-103` | PDO fetch and `lastInsertId()` | Lookup and create work |
| A8 | `classes/PatientManager.php:82` | Use `NULL`, not a zero date | Create without DOB succeeds |
| A9 | `includes/helpers.php:13`, `includes/helpers.php:23`, `includes/helpers.php:30` | Remove `get_magic_quotes_gpc()`; replace `eregi`/`ereg` with `preg_match` | Create path runs |
| A10 | `includes/helpers.php:56` | Reorder parameters and update the caller at `public/billing.php:31-35` | Totals unchanged |
| A11 | `public/patients.php:20`, `public/patients.php:30-31` | Default missing request keys with `??` | No warnings without parameters |
| A12 | `public/patients.php:93-95` | Handle null before `htmlspecialchars()` | No deprecation |
| A13 | `includes/auth.php:12-35` | PDO and `password_verify()`; the target seed uses bcrypt (`database/seed_php8_tables.sql:8`) | Login works against the target database |

## B. Fixes Required Before Release

These change behaviour, so commit them separately from A.

| # | Location | Change | Test |
| --- | --- | --- | --- |
| B1 | `classes/PatientManager.php:32-39` | `tenant_id = :tenant_id AND (… OR … OR …)` with bound parameters | Tenant 1 search never returns tenant 2 |
| B2 | `classes/PatientManager.php:45-47` | Compare status against an allowed list; empty or `'0'` means all | `pending` filters correctly with and without a keyword |
| B3 | `classes/PatientManager.php:105` | Log patient ID only | No PII in the log |
| B4 | `config/config.php:7-8` | Report all errors to the log; do not display them | Errors are not shown in the page |

A4 and B1 should ship together: fixing the constructor alone makes the leaking query run on PHP 8.3.

## C. Optional Structural Work (Later)

- Move SQL into a `PatientRepository` whose methods take `int $tenantId`.
- Extract creation, validation and statistics (`public/patients.php:20-44`) into a service.
- Separate the HTML template (`public/patients.php:46-101`).
- Add `declare(strict_types=1);` to the extracted classes, as the standards require.

## Constraints and Open Points

- **Shared files:** billing, reports and appointments also use `config/db.php`. Replace it in a `migrated/` copy, or keep the old functions until those pages are converted.
- **Serving the copy:** the containers serve `public/` only. Decide how `migrated/` will be served before building there.
- **Target data:** the target schema was read from the repository (`database/schema_php8_tables.sql:40`). The cloud database was not inspected.
- **Tests:** none were written or run. PHPUnit tests for B1 and B2 should fail on the current code first.
