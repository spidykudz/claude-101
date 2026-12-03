# MED-101: Fix Record

**Ticket:** Patient search leaks other clinics' patients and ignores the "Pending" status filter.

**Status:** code changed, **not yet run or tested**.

## Summary

Two conditions in `PatientManager::searchPatients()` were corrected. No other application code was changed for this ticket, and no new feature or business rule was added.

## Bug 1: Cross-Tenant Leak

**Cause:** `AND` binds more tightly than `OR`. Without parentheses, the surname and MRN conditions matched rows from any tenant.

**Fix** (`classes/PatientManager.php:38`):

```diff
- $sql .= " AND first_name LIKE '%" . $safe . "%' OR last_name LIKE '%" . $safe . "%' OR mrn = '" . $safe . "'";
+ $sql .= " AND (first_name LIKE '%" . $safe . "%' OR last_name LIKE '%" . $safe . "%' OR mrn = '" . $safe . "')";
```

The query now has this shape, so the tenant and status filters apply to every match:

```sql
WHERE tenant_id = ? AND (first_name LIKE ? OR last_name LIKE ? OR mrn = ?) AND status = ?
```

(`?` marks the values; the code still builds the string by concatenation.)

## Bug 2: Status Filter Ignored

**Cause:** on PHP 5.6, `'pending' != 0` is false because the text is converted to the number 0. The filter was therefore never added for `pending`, `active` or `inactive`.

**Fix** (`classes/PatientManager.php:45`):

```diff
- if ($status != '' && $status != 0) {
+ if ((string)$status !== '' && (string)$status !== '0') {
```

Comparing strings gives the same decision on PHP 5.6 and PHP 8.x. The `(string)` cast matters because `public/patients.php:31` passes `null` when the URL has no `status`; a bare `!== ''` would then filter on an empty status and return nothing.

| `status` received | Filter applied |
| --- | --- |
| Missing (`null`) | No |
| `''` | No |
| `'0'` or `0` | No |
| `'pending'`, `'active'`, `'inactive'` | Yes |

**Behaviour change to note:** an unrecognised value such as `?status=abc` used to return all patients on PHP 5.6. It now returns none. The same applies to variants such as `00` or `0.0`.

Comments in `classes/PatientManager.php` that described the bugs were updated to match.

## Files Reviewed

| File | Result |
| --- | --- |
| `classes/PatientManager.php` | Changed |
| `public/patients.php` | No change needed; it is the only caller of `searchPatients()` found, and passes the session tenant ID |
| `config/config.php` | No change needed for this ticket |
| `logs/app.log` | Line 4 records the leak. Not modified |
| `docs/architecture.md` | The fix follows its tenant isolation rule (line 23) |

## How to Test

Not executed. Run on the legacy app (`http://localhost:8056`), signed in as `admin_sunrise`. Expected results assume the database matches `database/seed_tables.sql`.

| # | URL | Expected |
| --- | --- | --- |
| 1 | `/patients.php?q=Chua` | `MRN-1001` only |
| 2 | `/patients.php?status=pending` | `MRN-1003` only |
| 3 | `/patients.php?q=Chua&status=pending` | No rows |
| 4 | `/patients.php?q=Chua&status=active` | `MRN-1001` only |
| 5 | `/patients.php?q=MRN-2001` | No rows (belongs to another tenant) |
| 6 | `/patients.php?status=0` | All four tenant 1 patients |
| 7 | `/patients.php?status=` | All four tenant 1 patients |
| 8 | `/patients.php` | All four tenant 1 patients |

Also repeat test 1 signed in as `admin_harbor`: only `MRN-2001` should appear.

## Acceptance Criteria

| Criterion | State |
| --- | --- |
| `Chua` as tenant 1 returns only `MRN-1001` | Addressed in code; awaiting test 1 |
| `status=pending` returns only `MRN-1003` | Addressed in code; awaiting test 2 |
| Identical behaviour on PHP 5.6 and 8.3 | **Not met.** The comparison is now version-independent, but the page cannot run on 8.3 yet |
| Automated regression tests | **Not met.** None were written |

## Outstanding

- **PHP 8.3 migration:** blocked by `mysql_*` calls (`config/db.php`), the PHP 4 constructor (`classes/PatientManager.php:21`) and `each()` (`classes/PatientManager.php:60`). These belong in a separate change.
- **Regression tests:** tests 1 to 8 can serve as the case list, with test 5 guarding the MRN branch.
- **Not part of this ticket:** the log still receives personal data (`classes/PatientManager.php:105`), and appointment scheduling does not check that the patient and doctor belong to the tenant (`public/appointments.php:23`).
