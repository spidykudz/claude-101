<?php
/**
 * MedCare CRM - API Communication Links (PHP 8.3+)
 *
 * Connects the API routes of routes/routes.php to the business classes.
 *
 * Each handler receives
 *     array{params: array<string, int>, query: array, body: array}
 * and returns
 *     array{0: int, 1: array}     HTTP status and JSON payload.
 *
 * Handlers of protected routes run only after the gateway has verified the token.
 * The tenant and the user come from that token (current_tenant_id(),
 * current_user_id()), never from the request.
 *
 * PCI DSS / PII: responses never contain national_id, insurance policy numbers,
 * clinical text or card data. Card numbers are never read from a request.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../classes/PatientManager.php';
require_once __DIR__ . '/../classes/BillingManager.php';
require_once __DIR__ . '/../classes/AppointmentManager.php';
require_once __DIR__ . '/../classes/ReportManager.php';

const API_PATIENT_STATUSES = ['', '0', 'active', 'pending', 'inactive', 'archived'];

// Columns of a single patient that may leave the application.
const API_PATIENT_FIELDS = [
    'id', 'tenant_id', 'mrn', 'first_name', 'last_name', 'dob', 'gender',
    'phone', 'email', 'address', 'insurance_provider', 'status', 'created_at', 'updated_at',
];

const API_INVOICE_FIELDS = [
    'id', 'tenant_id', 'invoice_no', 'patient_id', 'appointment_id', 'mrn', 'first_name', 'last_name',
    'subtotal', 'discount_percent', 'insurance_coverage', 'tax_amount', 'total_due', 'amount_paid',
    'payment_method', 'status', 'issued_date', 'paid_at',
];

const API_MAX_AMOUNT = 99999999.99; // DECIMAL(10,2)

// ---------------------------------------------------------------- Health

function api_health(array $request): array
{
    $payload = ['status' => 'ok'];

    // As in public/health.php: circuit states are shown inside the container only.
    if (in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
        foreach (['database', 'redis', 'rabbitmq'] as $service) {
            $payload['circuits'][$service] = CircuitBreaker::forService($service)->state();
        }
    }

    return [200, $payload];
}

// ---------------------------------------------------------------- Authentication

/** The one route that is called without a token: it issues one. */
function api_auth_login(array $request): array
{
    $username = $request['body']['username'] ?? null;
    $password = $request['body']['password'] ?? null;

    if (!is_string($username) || $username === '' || !is_string($password) || $password === '') {
        return api_error(422, 'validation_failed', 'username and password are required.');
    }

    // A token sent along with the login must not survive a failed attempt.
    unset($_COOKIE[JWT_COOKIE_NAME]);

    if (!authenticate_user($username, $password)) {
        return api_error(401, 'invalid_credentials', 'Invalid clinic credentials.');
    }

    // authenticate_user() has issued the token and set it as the cookie.
    $token  = (string) jwt_cookie_token();
    $claims = jwt_verify($token) ?? [];

    return [200, [
        'token_type'   => 'Bearer',
        'access_token' => $token,
        'expires_in'   => max(0, (int) ($claims['exp'] ?? 0) - time()),
        'user'         => api_current_user(),
    ]];
}

/**
 * Clears the cookie. Tokens are stateless: a copy held by an API client stays
 * valid until it expires.
 */
function api_auth_logout(array $request): array
{
    logout_user();

    return [200, ['status' => 'logged_out']];
}

function api_auth_me(array $request): array
{
    return [200, ['user' => api_current_user()]];
}

// ---------------------------------------------------------------- Patients

function api_patients_list(array $request): array
{
    $status = api_string($request['query'], 'status');

    if (!in_array($status, API_PATIENT_STATUSES, true)) {
        return api_error(422, 'validation_failed', 'Unknown status.');
    }

    $manager = new PatientManager(current_tenant_id());

    return [200, ['data' => $manager->searchPatients(api_string($request['query'], 'q'), $status)]];
}

function api_patients_show(array $request): array
{
    $patient = (new PatientManager(current_tenant_id()))->getPatientById($request['params']['id']);

    // A patient of another clinic is reported as missing.
    if ($patient === null) {
        return api_error(404, 'not_found', 'Patient not found.');
    }

    return [200, ['data' => api_only($patient, API_PATIENT_FIELDS)]];
}

function api_patients_create(array $request): array
{
    // The non-strict sql_mode would accept missing values as empty strings.
    foreach (['mrn', 'first_name', 'last_name'] as $field) {
        if (trim(api_string($request['body'], $field)) === '') {
            return api_error(422, 'validation_failed', $field . ' is required.');
        }
    }

    $result = (new PatientManager(current_tenant_id()))->createPatient($request['body']);

    return isset($result['error'])
        ? api_error(422, 'patient_rejected', $result['error'])
        : [201, ['data' => $result]];
}

// ---------------------------------------------------------------- Appointments

function api_appointments_list(array $request): array
{
    $status = api_string($request['query'], 'status');

    if ($status !== '' && !in_array($status, AppointmentManager::STATUSES, true)) {
        return api_error(422, 'validation_failed', 'Unknown status.');
    }

    $appointments = (new AppointmentManager(current_tenant_id()))->listAppointments($status);

    return $appointments === null
        ? api_error(500, 'query_failed', 'Appointments could not be loaded.')
        : [200, ['data' => $appointments]];
}

function api_appointments_create(array $request): array
{
    $result = (new AppointmentManager(current_tenant_id()))->schedule($request['body']);

    return isset($result['error'])
        ? api_error(422, 'appointment_rejected', $result['error'])
        : [201, ['data' => $result]];
}

// ---------------------------------------------------------------- Billing

function api_invoices_list(array $request): array
{
    $billing  = new BillingManager(current_tenant_id());
    $invoices = $billing->listInvoices(api_string($request['query'], 'status'));

    return [200, ['data' => array_map(
        static fn (array $invoice): array => api_only($invoice, API_INVOICE_FIELDS),
        $invoices
    )]];
}

/** Calculation only; nothing is stored. The maths is that of the billing page (MED-103). */
function api_invoices_preview(array $request): array
{
    $values = [];

    foreach (['discount_percent', 'subtotal', 'insurance_coverage'] as $field) {
        $value = $request['body'][$field] ?? 0;

        // The bound also keeps the results finite, so that they can be encoded as JSON.
        if (!is_numeric($value) || abs((float) $value) > API_MAX_AMOUNT) {
            return api_error(422, 'validation_failed', $field . ' must be a number.');
        }

        $values[$field] = (float) $value;
    }

    return [200, ['data' => calculate_invoice_total(
        $values['discount_percent'],
        $values['subtotal'],
        $values['insurance_coverage']
    )]];
}

/** PCI DSS: any submitted card number is deliberately not read. */
function api_payments_create(array $request): array
{
    $amount = $request['body']['amount'] ?? null;
    $method = api_string($request['body'], 'payment_method');

    // BillingManager does not validate these yet (MED-103), so the API does.
    if (!is_numeric($amount) || !is_finite((float) $amount)
        || round((float) $amount, 2) <= 0 || (float) $amount > API_MAX_AMOUNT) {
        return api_error(422, 'validation_failed', 'amount must be a positive number.');
    }

    if (preg_match('/^[a-z_]{1,32}$/D', $method) !== 1) {
        return api_error(422, 'validation_failed', 'payment_method must be a code such as "cash" or "card".');
    }

    $result = (new BillingManager(current_tenant_id()))->recordPayment(
        $request['params']['id'],
        round((float) $amount, 2),
        $method,
        current_user_id()
    );

    if (!isset($result['error'])) {
        return [201, ['data' => $result]];
    }

    return $result['error'] === 'Invoice not found'
        ? api_error(404, 'not_found', $result['error'])
        : api_error(500, 'payment_failed', $result['error']);
}

// ---------------------------------------------------------------- Reports

function api_reports_revenue(array $request): array
{
    $from = api_string($request['query'], 'from');
    $to   = api_string($request['query'], 'to');

    if (($from === '') !== ($to === '')) {
        return api_error(422, 'validation_failed', 'Give both from and to, or neither.');
    }

    foreach ([$from, $to] as $date) {
        if ($date !== '' && (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts) !== 1
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]))) {
            return api_error(422, 'validation_failed', 'Dates must be given as YYYY-MM-DD.');
        }
    }

    $report = (new ReportManager(current_tenant_id()))->revenueByDoctor($from, $to);

    return $report === null
        ? api_error(500, 'query_failed', 'The report could not be generated.')
        : [200, ['data' => $report]];
}

// ---------------------------------------------------------------- Helpers

/** @return array{0: int, 1: array{error: array{code: string, message: string}}} */
function api_error(int $status, string $code, string $message): array
{
    return [$status, ['error' => ['code' => $code, 'message' => $message]]];
}

/** Reads one request value as a string. Missing and non-string values become ''. */
function api_string(array $source, string $key): string
{
    return is_string($source[$key] ?? null) ? $source[$key] : '';
}

/**
 * Keeps only the listed keys.
 *
 * @param array<string, mixed> $row
 * @param list<string>         $fields
 *
 * @return array<string, mixed>
 */
function api_only(array $row, array $fields): array
{
    return array_intersect_key($row, array_flip($fields));
}

/** @return array{id: int, tenant_id: int, full_name: string, role: string} */
function api_current_user(): array
{
    return [
        'id'        => current_user_id(),
        'tenant_id' => current_tenant_id(),
        'full_name' => current_user_name(),
        'role'      => current_user_role(),
    ];
}
