<?php
/**
 * PatientManager (PHP 8.3+, PDO / MariaDB)
 *
 * Every query is scoped to the tenant given to the constructor.
 * All values are passed as bound parameters.
 * Search results are cached in Redis; new patients are published to RabbitMQ.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/redis.php';
require_once __DIR__ . '/../config/rabbitmq.php';
require_once __DIR__ . '/../includes/helpers.php';

class PatientManager
{
    private const array GENDERS = ['M', 'F', 'O'];
    private const string CACHE_NAMESPACE = 'patients';

    public function __construct(private readonly int $tenantId)
    {
    }

    /**
     * Search patients by keyword and optional status filter.
     *
     * MED-101: The keyword OR conditions must stay inside parentheses so that
     *   "tenant_id = ?" applies to every one of them. Without the parentheses,
     *   rows from other tenants are returned.
     *
     * @param string|null     $keyword Matches part of first or last name, or the exact MRN.
     * @param string|int|null $status  null, '', '0' and 0 mean "all statuses".
     *
     * @return list<array<string, mixed>> Empty if nothing matches or the query fails.
     */
    public function searchPatients(?string $keyword = '', string|int|null $status = ''): array
    {
        $keyword = (string) $keyword;
        $status  = (string) $status;

        $sql = 'SELECT id, tenant_id, mrn, first_name, last_name, dob, gender, phone, email, insurance_provider, status '
             . 'FROM patients WHERE tenant_id = ?';
        $params = [$this->tenantId];

        if ($keyword !== '') {
            // "%" and "_" typed by the user still act as wildcards, as in the legacy search.
            $pattern = '%' . $keyword . '%';
            $sql .= ' AND (first_name LIKE ? OR last_name LIKE ? OR mrn = ?)';
            array_push($params, $pattern, $pattern, $keyword);
        }

        // MED-101: Strict string comparison. '0' is sent by legacy bookmarks.
        if ($status !== '' && $status !== '0') {
            $sql .= ' AND status = ?';
            $params[] = $status;
        }

        $sql .= ' ORDER BY last_name ASC, first_name ASC';

        // The selected columns exclude national_id, which must never be cached.
        $patients = cache_remember(
            $this->tenantId,
            self::CACHE_NAMESPACE,
            ['keyword' => $keyword, 'status' => $status],
            static function () use ($sql, $params): ?array {
                $statement = db_query($sql, $params);

                // Null keeps a failed query out of the cache.
                return $statement === false ? null : db_fetch_all($statement);
            }
        ) ?? [];

        return array_map(
            static fn (array $patient): array => $patient + [
                'full_name' => $patient['first_name'] . ' ' . $patient['last_name'],
            ],
            $patients
        );
    }

    /**
     * Returns the full patient row, including sensitive columns such as national_id.
     * Do not log or print the result unredacted. Deliberately not cached.
     *
     * @return array<string, mixed>|null Null if the patient does not exist in this tenant.
     */
    public function getPatientById(int|string $patientId): ?array
    {
        return db_fetch_one(db_query(
            'SELECT * FROM patients WHERE id = ? AND tenant_id = ? LIMIT 1',
            [(int) $patientId, $this->tenantId]
        ));
    }

    /**
     * Creates an active patient in this tenant. Any tenant_id or status in $data is ignored.
     *
     * @param array<string, mixed> $data
     *
     * @return array{id: int}|array{error: string}
     */
    public function createPatient(array $data): array
    {
        $email = $this->field($data, 'email');
        $phone = $this->field($data, 'phone');

        if ($email !== '' && !validate_email_legacy($email)) {
            return ['error' => 'Invalid email format'];
        }
        if ($phone !== '' && !validate_phone_legacy($phone)) {
            return ['error' => 'Invalid phone format'];
        }

        // An unknown date of birth is stored as NULL, not as the legacy '0000-00-00'.
        $dob = $this->field($data, 'dob');
        if ($dob === '' || $dob === '0000-00-00') {
            $dob = null;
        } elseif (!$this->isValidDate($dob)) {
            return ['error' => 'Invalid date of birth'];
        }

        // The non-strict sql_mode would silently store an invalid ENUM value as ''.
        $gender = $this->field($data, 'gender') ?: 'O';
        if (!in_array($gender, self::GENDERS, true)) {
            return ['error' => 'Invalid gender'];
        }

        $statement = db_query(
            'INSERT INTO patients '
            . '(tenant_id, mrn, first_name, last_name, dob, gender, national_id, phone, email, address, insurance_provider, insurance_policy_no, status) '
            . "VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')",
            [
                $this->tenantId,
                $this->field($data, 'mrn'),
                $this->field($data, 'first_name'),
                $this->field($data, 'last_name'),
                $dob,
                $gender,
                $this->field($data, 'national_id'),
                $phone,
                $email,
                $this->field($data, 'address'),
                $this->field($data, 'insurance_provider'),
                $this->field($data, 'insurance_policy_no'),
            ]
        );

        if ($statement === false) {
            return ['error' => 'Failed to create patient'];
        }

        $newId = db_last_insert_id();

        cache_invalidate($this->tenantId, self::CACHE_NAMESPACE);

        // PCI DSS / PII: log and publish identifiers only, never the submitted data.
        $context = ['patient_id' => $newId, 'tenant_id' => $this->tenantId];
        log_crm_event('info', 'Patient created', $context);

        if (!queue_publish(EVENT_PATIENT_CREATED, $context)) {
            log_crm_event('warning', 'Patient event not queued', $context);
        }

        return ['id' => $newId];
    }

    /**
     * Reads one input field as a trimmed string. Missing and non-scalar values become ''.
     *
     * @param array<string, mixed> $data
     */
    private function field(array $data, string $key): string
    {
        $value = $data[$key] ?? '';

        return is_scalar($value) ? sanitize_input((string) $value) : '';
    }

    private function isValidDate(string $date): bool
    {
        return preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/D', $date, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }
}
