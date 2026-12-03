<?php
/**
 * ReportManager (PHP 8.3+, PDO / MariaDB)
 *
 * Used by the API (routes/api.php). It follows the query and totals of
 * public/reports.php, which is left unchanged: change both together.
 *
 * Voided invoices are excluded from all totals and doctor summaries.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

class ReportManager
{
    public function __construct(private readonly int $tenantId)
    {
    }

    /**
     * Revenue and invoices per doctor, highest billed first.
     * The date filter applies only when both ends are given.
     *
     * @return array{
     *     total_billed: float,
     *     total_collected: float,
     *     outstanding: float,
     *     doctors: list<array{doctor: string, billed: float, collected: float, invoices: list<string>}>
     * }|null Null if the query fails.
     */
    public function revenueByDoctor(string $from = '', string $to = ''): ?array
    {
        // Every joined table is matched on tenant_id, so no other clinic's rows can appear.
        $sql = 'SELECT i.invoice_no, i.status, i.total_due, i.amount_paid, u.full_name AS doctor_name '
             . 'FROM invoices i '
             . 'JOIN patients p ON p.id = i.patient_id AND p.tenant_id = i.tenant_id '
             . 'LEFT JOIN appointments a ON a.id = i.appointment_id AND a.tenant_id = i.tenant_id '
             . 'LEFT JOIN users u ON u.id = a.doctor_id AND u.tenant_id = i.tenant_id '
             . 'WHERE i.tenant_id = ?';
        $params = [$this->tenantId];

        if ($from !== '' && $to !== '') {
            $sql .= ' AND i.issued_date BETWEEN ? AND ?';
            array_push($params, $from, $to);
        }

        $sql .= ' ORDER BY i.issued_date DESC';

        $statement = db_query($sql, $params);

        if ($statement === false) {
            return null;
        }

        $doctors   = [];
        $billed    = 0.0;
        $collected = 0.0;

        foreach (db_fetch_all($statement) as $row) {
            if (!in_array($row['status'], ['paid', 'partial', 'unpaid'], true)) {
                continue;
            }

            $name = !empty($row['doctor_name']) ? $row['doctor_name'] : 'Unassigned';
            $doctors[$name] ??= ['doctor' => $name, 'billed' => 0.0, 'collected' => 0.0, 'invoices' => []];

            $doctors[$name]['billed']     += (float) $row['total_due'];
            $doctors[$name]['collected']  += (float) $row['amount_paid'];
            $doctors[$name]['invoices'][]  = $row['invoice_no'];
            $billed    += (float) $row['total_due'];
            $collected += (float) $row['amount_paid'];
        }

        $doctors = array_map(
            static fn (array $doctor): array => array_replace($doctor, [
                'billed'    => round($doctor['billed'], 2),
                'collected' => round($doctor['collected'], 2),
            ]),
            array_values($doctors)
        );

        usort($doctors, static fn (array $a, array $b): int => $b['billed'] <=> $a['billed']);

        return [
            'total_billed'    => round($billed, 2),
            'total_collected' => round($collected, 2),
            'outstanding'     => round($billed - $collected, 2),
            'doctors'         => $doctors,
        ];
    }
}
