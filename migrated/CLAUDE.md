# MedCare CRM — Claude Project Instructions

## Project Context
- Legacy source: `training/` at the repository root (MedCare CRM `v5.7.2-legacy`, PHP 5.6, MySQL 5.7 / MariaDB 12).
- Migration target: `migrated/` running **PHP 8.3** with `declare(strict_types=1);` and **PDO**.
- Database: Each trainee uses `traineeXX` with `medcare_legacy_XX` (legacy) and `medcare_php8_XX` (target). Never use `root`.

## Non-Negotiable Security & Compliance Rules
1. **Multi-Tenant Isolation**: Every SQL query on `patients`, `appointments`, `invoices`, `payments`, and `audit_logs` MUST scope strictly to `tenant_id` with proper parentheses around `OR` conditions.
2. **PCI DSS & PII Protection**: Never include raw card numbers, `national_id`, or unredacted PII in prompts, logs, or test outputs. Fix any logger calls that dump raw payloads.
3. **Database Access**: Use PDO prepared statements (`PDO::ATTR_EMULATE_PREPARES => false`) and transactions (`beginTransaction` / `commit` / `rollBack`) for multi-table writes.
4. **Password Hashing**: Use `password_hash()` / `password_verify()` with bcrypt at cost 12 (`AUTH_HASH_ALGO` / `AUTH_HASH_OPTIONS` in `includes/auth.php`). Never use MD5 or SHA-1 for passwords. Do not bulk-reset or rewrite stored hashes; upgrade them only through `password_needs_rehash()` after a successful login.

## Engineering & Review Discipline
- Cite exact `file:line` references for all findings.
- Separate **Confirmed Findings** from **Hypotheses** and **Missing Requirements**.
- Keep PHP 8.3 compatibility fixes separate from structural refactoring commits.
- Never claim tests or static analysis passed unless you ran them and observed the output.