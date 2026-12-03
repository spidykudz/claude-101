# Bonus: Payment Trace and Redaction Specification

**Request:** `POST /billing.php` with `action=record_payment`. Static trace of PHP 5.6 behaviour; not executed.

The page has no payment form, so this request has to be crafted by hand.

## Flow

| Step | Location | What happens |
| --- | --- | --- |
| 1 | `public/billing.php:7-8` | Loads authentication and `BillingManager` |
| 2 | `public/billing.php:10-12`, `classes/BillingManager.php:20-22` | Checks login; builds the manager with the session tenant |
| 3 | `public/billing.php:15-22` | Passes POST values, user ID and optional card number |
| 4 | `classes/BillingManager.php:56-60` | Casts IDs and amount; escapes the method |
| 5 | `classes/BillingManager.php:62-67` | Loads the invoice, scoped by tenant |
| 6 | `classes/BillingManager.php:69` | Builds a reference from time and a random number |
| 7 | `classes/BillingManager.php:72-77` | Inserts the payment |
| 8 | `classes/BillingManager.php:80-86` | Computes the new total and status; updates the invoice |
| 9 | `classes/BillingManager.php:89-94`, `includes/helpers.php:88-92` | Logs the payment, including card input |
| 10 | `classes/BillingManager.php:96-100`, `public/billing.php:23-27` | Returns the result and builds the notice |
| 11 | `public/billing.php:40-41`, `classes/BillingManager.php:24-46` | Lists and sorts invoices |
| 12 | `public/billing.php:43-86` | Renders the page |

## Confirmed Findings

- **Not atomic:** no transaction around `classes/BillingManager.php:74` and `classes/BillingManager.php:86`.
- **Update result ignored** (`classes/BillingManager.php:86`): success is logged and returned even if the update fails.
- **No amount validation** (`classes/BillingManager.php:58`): zero, negative, non-numeric (becomes 0) and overpayments are accepted.
- **No invoice state check** (`classes/BillingManager.php:62-82`): paid or void invoices accept payments, and a void invoice's status is overwritten.
- **No method whitelist** (`classes/BillingManager.php:59`).
- **Unlocked read-then-write** (`classes/BillingManager.php:62`, `classes/BillingManager.php:80`).
- **No audit record** is inserted, although `classes/BillingManager.php:51` expects one.
- **Card input logged** (`classes/BillingManager.php:93`).
- **No CSRF token or role check** (`public/billing.php:15`).
- **Tenant scoping:** the invoice select and update are scoped; the patient join at `classes/BillingManager.php:27` is not.
- **PHP 8.3:** `mysql_*` calls (`classes/BillingManager.php:64`, `classes/BillingManager.php:67`); PHP 4 constructor (`classes/BillingManager.php:20`); `create_function()` (`classes/BillingManager.php:39`).

## Hypotheses

- Concurrent payments could lose an update to `amount_paid`.
- Floating-point addition could leave a fully paid invoice marked `partial`.
- The reference could repeat; the target schema shows no unique key on it (`database/schema_php8_tables.sql:121-128`).

## Missing Requirements

- Is overpayment ever allowed (credit balance)?
- Which payment methods and roles are permitted?
- What must an audit record contain?

## Specification: `redactSensitiveContext(array $context): array`

**Purpose:** return a copy of the context that is safe to log. Call it inside the logger, before `json_encode`.

| Rule | Behaviour |
| --- | --- |
| Allow-list | Keep only `patient_id`, `invoice_id`, `payment_id`, `user_id`, `tenant_id`, `amount`, `method`, `status` |
| Everything else | Replace the value with `[REDACTED]`; keep the key |
| Known sensitive keys | Always redacted, even if later allow-listed: `national_id`, `card_number`, `card_input`, `cvv`, `password`, `dob`, `email`, `phone`, `address`, `first_name`, `last_name`, `insurance_policy_no`, `clinical_notes`, `chief_complaint` |
| Key matching | Case-insensitive; treat `-` and `_` alike |
| Nested arrays | Recurse to depth 5; beyond that return `[REDACTED]`. A sensitive parent key redacts the whole value |
| Allowed values | Validate type and format: IDs are integers, `amount` is numeric, `method` and `status` come from fixed lists; otherwise redact |
| Objects and resources | Replace with `[REDACTED]` |
| Masking | No partial values, including card last four |
| Input | Never modified |

**Limits:** the function does not clean the log message string, `error_log()` calls or existing log files. Messages must be fixed text.

## Proposed Test Cases (Not Written or Run)

| Input | Expected |
| --- | --- |
| `['invoice_id' => 7, 'amount' => 10.5]` | Unchanged |
| `['card_input' => 'FAKE-CARD']` | `[REDACTED]` |
| `['Card-Number' => 'FAKE-CARD']` | `[REDACTED]` |
| `['payload' => ['national_id' => 'FAKE-ID']]` | Entire `payload` redacted (not allow-listed) |
| `['method' => 'FAKE-SECRET']` | `[REDACTED]` (not in the method list) |
| `['unknown_key' => 'anything']` | `[REDACTED]` |
| `[]` | `[]` |
