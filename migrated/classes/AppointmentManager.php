<?php
/**
 * AppointmentManager (PHP 8.3+, PDO / MariaDB)
 *
 * Used by the API (routes/api.php). public/appointments.php is not migrated yet
 * and keeps its own SQL.
 *
 * Every query is scoped to the tenant given to the constructor, including joins.
 * All values are passed as bound parameters.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/helpers.php';

class AppointmentManager
{
    public const array STATUSES = ['scheduled', 'completed', 'cancelled', 'no_show'];
    private const array VISIT_TYPES = ['consultation', 'follow_up', 'lab_review', 'vaccination'];

    public function __construct(private readonly int $tenantId)
    {
    }

    /**
     * Lists appointments, newest first. Clinical text is not selected.
     *
     * @param string $status '' means "all statuses".
     *
     * @return list<array<string, mixed>>|null Null if the query fails.
     */
    public function listAppointments(string $status = ''): ?array
    {
        $sql = 'SELECT a.id, a.patient_id, a.doctor_id, a.appointment_date, a.duration_minutes, '
             . 'a.visit_type, a.status, a.consultation_fee, p.mrn, p.first_name, p.last_name, '
             . 'u.full_name AS doctor_name '
             . 'FROM appointments a '
             . 'JOIN patients p ON p.id = a.patient_id AND p.tenant_id = a.tenant_id '
             . 'JOIN users u ON u.id = a.doctor_id AND u.tenant_id = a.tenant_id '
             . 'WHERE a.tenant_id = ?';
        $params = [$this->tenantId];

        if ($status !== '') {
            $sql .= ' AND a.status = ?';
            $params[] = $status;
        }

        $sql .= ' ORDER BY a.appointment_date DESC';

        $statement = db_query($sql, $params);

        return $statement === false ? null : db_fetch_all($statement);
    }

    /**
     * Schedules an appointment. The patient and the doctor must belong to this tenant.
     * Any tenant_id or status in $data is ignored.
     *
     * @param array<string, mixed> $data
     *
     * @return array{id: int}|array{error: string}
     */
    public function schedule(array $data): array
    {
        $patientId = $this->positiveInt($data['patient_id'] ?? null);
        $doctorId  = $this->positiveInt($data['doctor_id'] ?? null);
        $date      = $this->dateTime($this->field($data, 'appointment_date'));
        $visitType = $this->field($data, 'visit_type') ?: 'consultation';
        $complaint = $this->field($data, 'chief_complaint');
        $fee       = $data['consultation_fee'] ?? 0;

        if ($patientId === null || $doctorId === null) {
            return ['error' => 'patient_id and doctor_id are required'];
        }
        if ($date === null) {
            return ['error' => 'Invalid appointment date'];
        }
        if (!in_array($visitType, self::VISIT_TYPES, true)) {
            return ['error' => 'Invalid visit type'];
        }
        if (mb_strlen($complaint) > 255) {
            return ['error' => 'Chief complaint is too long'];
        }
        if (!is_numeric($fee) || (float) $fee < 0 || (float) $fee > 99999999.99) {
            return ['error' => 'Invalid consultation fee'];
        }

        $patient = db_fetch_one(db_query(
            'SELECT id FROM patients WHERE id = ? AND tenant_id = ? LIMIT 1',
            [$patientId, $this->tenantId]
        ));

        if ($patient === null) {
            return ['error' => 'Patient not found'];
        }

        $doctor = db_fetch_one(db_query(
            "SELECT id FROM users WHERE id = ? AND tenant_id = ? AND role = 'doctor' AND is_active = 1 LIMIT 1",
            [$doctorId, $this->tenantId]
        ));

        if ($doctor === null) {
            return ['error' => 'Doctor not found'];
        }

        $statement = db_query(
            'INSERT INTO appointments '
            . '(tenant_id, patient_id, doctor_id, appointment_date, visit_type, status, chief_complaint, consultation_fee) '
            . "VALUES (?, ?, ?, ?, ?, 'scheduled', ?, ?)",
            [$this->tenantId, $patientId, $doctorId, $date, $visitType, $complaint, round((float) $fee, 2)]
        );

        if ($statement === false) {
            return ['error' => 'Could not schedule appointment'];
        }

        $newId = db_last_insert_id();

        // PCI DSS / PII: identifiers only, never the complaint.
        log_crm_event('info', 'Appointment scheduled', ['appointment_id' => $newId, 'tenant_id' => $this->tenantId]);

        return ['id' => $newId];
    }

    /** @param array<string, mixed> $data */
    private function field(array $data, string $key): string
    {
        $value = $data[$key] ?? '';

        return is_scalar($value) ? sanitize_input((string) $value) : '';
    }

    private function positiveInt(mixed $value): ?int
    {
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return is_bool($value) || $number === false ? null : $number;
    }

    /** Accepts "YYYY-MM-DD HH:MM[:SS]", with a space or "T". Returns the database form. */
    private function dateTime(string $value): ?string
    {
        $value = str_replace('T', ' ', $value);

        if (strlen($value) === 16) {
            $value .= ':00';
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value);

        // Formatting back rejects rolled-over values such as 31 February.
        return $date !== false && $date->format('Y-m-d H:i:s') === $value ? $value : null;
    }
}
