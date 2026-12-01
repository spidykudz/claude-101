# Task 3: Request Trace, Patient Search

**Request:** `GET /patients.php?q=Chua&status=pending`, logged in as `admin_sunrise` (`tenant_id = 1`).
The exercise writes `/public/patients.php`; the containers serve `public/` as the web root.

Static trace of PHP 5.6 behaviour. The request was not executed.

## Flow

| Step | Location | What happens |
| --- | --- | --- |
| 1 | `public/patients.php:10` | Loads `includes/auth.php` |
| 2 | `includes/auth.php:6-8` | Starts the session |
| 3 | `includes/auth.php:10`, `config/db.php:8` | Loads the database wrapper and configuration |
| 4 | `config/config.php:7-8`, `config/config.php:15-19` | Sets error handling; reads DB settings from the environment |
| 5 | `public/patients.php:11`, `classes/PatientManager.php:14-15` | Loads the manager, wrapper and helpers |
| 6 | `public/patients.php:13`, `includes/auth.php:38-43` | `require_login()` checks `user_id` and `tenant_id`; redirects if missing |
| 7 | `public/patients.php:15`, `includes/auth.php:45-47` | `current_tenant_id()` returns the session value as an integer (1) |
| 8 | `public/patients.php:16`, `classes/PatientManager.php:21-23` | PHP 4 constructor stores the tenant ID |
| 9 | `public/patients.php:20` | POST branch skipped |
| 10 | `public/patients.php:30-31` | Reads `q` and `status` |
| 11 | `public/patients.php:33`, `classes/PatientManager.php:31-33` | `searchPatients()` builds the base query with the tenant filter |
| 12 | `classes/PatientManager.php:35-36`, `config/db.php:57-60` | Escapes the keyword; this opens the first connection |
| 13 | `config/db.php:12-35` | Connects, selects the database, sets charset and SQL mode |
| 14 | `classes/PatientManager.php:38` | Appends the keyword conditions without parentheses |
| 15 | `classes/PatientManager.php:45-47` | Status filter is **skipped** on PHP 5.6 |
| 16 | `classes/PatientManager.php:49-52` | Adds ordering; stores the SQL in `$this->last_query` |
| 17 | `classes/PatientManager.php:54-55`, `config/db.php:37-55` | Runs the query and fetches all rows |
| 18 | `classes/PatientManager.php:58-65` | Adds `full_name` using `each()` |
| 19 | `public/patients.php:36-44` | Counts active and pending rows |
| 20 | `public/patients.php:46-76` | Renders header, search form and counts |
| 21 | `public/patients.php:88-99` | Renders rows with `htmlspecialchars()`; tenant ID cast to integer |

## SQL Built on PHP 5.6

```sql
SELECT id, tenant_id, mrn, first_name, last_name, dob, gender, phone, email, insurance_provider, status
FROM patients WHERE tenant_id = 1
  AND first_name LIKE '%Chua%' OR last_name LIKE '%Chua%' OR mrn = 'Chua'
ORDER BY last_name ASC, first_name ASC
```

## Confirmed Observations

### Isolation and logic

1. **Cross-tenant leak** (`classes/PatientManager.php:38`). `AND` binds before `OR`, so the surname and MRN conditions ignore the tenant.
2. **Status filter ignored on PHP 5.6** (`classes/PatientManager.php:45`). `'pending' != 0` is false.
3. **PHP 8 changes the comparison but does not fix the search.** The filter at `classes/PatientManager.php:46` would be appended, but without parentheses it binds only to the `mrn` condition.
4. With the repository seed data (`database/seed_tables.sql:18`, `database/seed_tables.sql:22`), the query logic matches one tenant 1 patient and one tenant 2 patient (MRN-2001), both active. `logs/app.log:4` records a leak of this kind.

### PHP 8.3 incompatibilities on this path

| Location | Issue | Effect |
| --- | --- | --- |
| `config/db.php:23`, `config/db.php:28`, `config/db.php:32-33`, `config/db.php:39`, `config/db.php:51`, `config/db.php:59` | `mysql_*` removed | Fatal error |
| `classes/PatientManager.php:21` | PHP 4 constructor no longer runs | `tenant_id` stays null, giving invalid SQL |
| `classes/PatientManager.php:60` | `each()` removed | Fatal error |
| `classes/PatientManager.php:52` | Dynamic property | Deprecation (8.2) |
| `includes/helpers.php:56` | Optional parameter before required one | Deprecation when the file loads |
| `public/patients.php:93-95` | `htmlspecialchars()` may receive null (DOB, phone, insurer) | Deprecation (8.1) |
| `includes/auth.php:14`, `includes/auth.php:15-23` | Login uses `mysql_*` through the wrapper, plus MD5 | Cannot log in on 8.3 |

`config/config.php:7` hides deprecation messages.

### Security

- SQL is built by concatenation (`classes/PatientManager.php:38`, `classes/PatientManager.php:46`). Values are escaped, but `%` and `_` in the keyword still act as wildcards.
- Unsalted MD5 passwords (`includes/auth.php:15`).
- No session ID regeneration at login (`includes/auth.php:25-30`).
- The POST create action on this page has no CSRF token or role check (`public/patients.php:20-21`).
- Database errors can reach the browser (`config/db.php:25`, `config/db.php:29`).
- A failed query is logged with its SQL, and the page shows an empty list (`config/db.php:40-43`, `config/db.php:48-50`).

## Hypotheses

- On the live database the request returns two rows, Active 2 and Pending 0. The cloud data was not queried.
- On PHP 8.3 the first failure after a valid session would be at `config/db.php:23`. Reaching it needs an existing session, because login itself fails.

## Missing Requirements

- Should search include MRN as an exact match, a partial match, or not at all?
- Which roles may view patient phone and insurer details?
- What should an unrecognised `status` value do?

## Exercise Verification Checklist

For you to confirm by opening the cited lines:

- Authentication: steps 6 and 7.
- SQL construction: steps 11 to 16.
- PHP 8.3 and isolation issues: Confirmed Observations.
