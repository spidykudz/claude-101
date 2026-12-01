# Task 1: PCI DSS and PII Audit

Static review; nothing was run. Paths are relative to `training/`. No sensitive values are reproduced.

## Confirmed: Written to Disk in Plain Text

| # | Location | Data | How | Severity | Redaction rule |
| --- | --- | --- | --- | --- | --- |
| 1 | `includes/helpers.php:88-92` | Any context passed in | `json_encode` appended to the log, unfiltered; errors suppressed | High | Redact inside the logger (see bonus spec) |
| 2 | `classes/PatientManager.php:105` | National ID, DOB, name, contacts, address, insurer, policy number | Whole `$_POST` payload logged (`public/patients.php:21`) | High | Log patient ID only |
| 3 | `classes/BillingManager.php:89-94` | Card input, possibly a full card number | `card_input` logged raw (`public/billing.php:21`) | High | Never log card input |
| 4 | `config/db.php:41` | Anything in a failed query, including patient fields and password hash | Full SQL and driver message sent to `error_log` | High | Log an error code and query label |
| 5 | `classes/PatientManager.php:98-102` | National ID, address, policy number | Stored unencrypted in the database | Medium | Restrict access; decide on field encryption |
| 6 | `includes/auth.php:26-30` | Staff username and full name | Stored in the PHP session | Low | Keep only IDs and role where possible |

## Confirmed: Already Present in Logs and Fixtures

| # | Location | Data | Severity | Redaction rule |
| --- | --- | --- | --- | --- |
| 7 | `logs/app.log:3` | National ID, phone, name, MRN | High | Purge or mask the entry |
| 8 | `logs/app.log:1` | Card input (test-labelled value) | Medium | Remove the field |
| 9 | `logs/app.log:4` | Patient surname as search keyword | Medium | Drop search terms |
| 10 | `logs/app.log:5` | Invoice SQL with amount and tenant ID | Low | Drop SQL values |
| 11 | `database/seed.sql`, `database/seed_tables.sql`, `database/seed_php8_tables.sql` | Patient identifiers, contacts, clinical notes, password hashes | Medium | Mask before sharing. The seed files describe the data as synthetic |

`logs/app.log` is tracked in Git, so entries 7 to 10 are in the repository.

## Confirmed: Other Output Exposure

| # | Location | Exposure | Severity |
| --- | --- | --- | --- |
| 12 | `config/db.php:25`, `config/db.php:29` | Database error text sent to the browser | Medium |
| 13 | `public/index.php:49-50` | Administrator credentials pre-filled in the login page | Medium |
| 14 | `training.md:47` | Database server root password committed in plain text | High |

## Hypotheses (Not Verified)

- `config/config.php:8` enables error display. On PHP 8.3 the first database call during login (`includes/auth.php:14`) would fail, and the stack trace may show the password.
- Search terms in `GET` requests (`public/patients.php:65`) are likely recorded in web server access logs.
- The log path (`config/config.php:21`) would be web-accessible if a server used the project root as document root.

## Three Rules Before Sharing Logs or Fixtures with Claude

1. **Mask first.** Replace national IDs, DOB, names, contacts, addresses, policy numbers, clinical notes, card data, passwords and hashes with placeholders. Check the masked copy before sharing.
2. **Share the minimum.** Send only the lines or columns the question needs. Never send `.env`, credential files or database dumps.
3. **Use fake fixtures.** Build test data from obviously invented values; never copy from a live or shared database.
