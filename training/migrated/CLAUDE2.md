# MedCare CRM: Claude Project Instructions (Exercise 02)

All paths are relative to `training/`. The exercise calls this folder `training/`.

## Baseline and Target

| | Legacy | Target |
| --- | --- | --- |
| Runtime | PHP 5.6, `http://localhost:8056` | PHP 8.3, `http://localhost:8083` |
| Database | `medcare_legacy_XX` (`DB_NAME`) | `medcare_php8_XX` (`DB_NAME_MIGRATED` in `.env`) |
| DB access | `mysql_*` | PDO |
| DB user | `traineeXX`, never `root` | `traineeXX`, never `root` |

The database is remote; `docker-compose.yml` has no local database service. Migrated code belongs in `migrated/`.

## Multi-Tenant Isolation

- Every query on `patients`, `appointments`, `invoices`, `payments` and `audit_logs` is scoped to the authenticated `tenant_id`, including joined tables.
- Put parentheses around `OR` conditions.
- Repository methods take an explicit `int $tenantId`.
- The tenant ID comes from the session, never from request input.

## PCI DSS and PII

- Never put national IDs, DOB, clinical notes, contact details, card data, passwords or hashes into prompts, logs, test output or documents.
- Mask `logs/`, `database/seed*.sql` and `.env` before reading or sharing them.
- Never open or quote `database/trainees_credentials.csv`.
- Log record IDs, not record contents.

## Coding Standards

- PHP 8.3; `declare(strict_types=1);` on new or refactored classes.
- PDO with `ERRMODE_EXCEPTION`, `ATTR_EMULATE_PREPARES => false` and parameterised queries.
- Transactions for multi-table writes.
- `password_hash()` / `password_verify()`, and `preg_match()` in place of `ereg*`.
- PHPUnit tests for every bug fix and refactored service.
- Keep compatibility fixes separate from structural refactoring.

## Verification Rules for Claude

- Cite exact `file:line` and check it against the current file.
- Separate **Confirmed** (seen in the code) from **Hypothesis** (needs runtime or data to prove).
- State what cannot be verified and list missing requirements.
- Never claim tests or runtime behaviour passed without running them.
- Do not modify application code unless asked.

## Exercise 02 Records

- `migrated/day1-pci-audit.md`: Task 1
- `migrated/day1-trace-patients.md`: Task 3
- `migrated/day1-migration-preview.md`: Task 4
- `migrated/day1-bonus-billing.md`: Bonus
