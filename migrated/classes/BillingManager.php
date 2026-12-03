<?php
/**
 * BillingManager (PHP 8.3+, PDO / MariaDB)
 *
 * Every query is scoped to the tenant given to the constructor.
 * All values are passed as bound parameters.
 * Invoice lists are cached in Redis; recorded payments are published to RabbitMQ.
 *
 * Open item (MED-103): payment amounts are not yet validated. Zero, negative,
 * non-numeric (read as 0) and overpaying amounts are accepted, as in the legacy code.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/redis.php';
require_once __DIR__ . '/../config/rabbitmq.php';
require_once __DIR__ . '/../includes/helpers.php';

class BillingManager
{
    private const string CACHE_NAMESPACE = 'invoices';

    public function __construct(private readonly int $tenantId)
    {
    }

    /**
     * Lists invoices with patient details, highest total_due first.
     *
     * @param string|null $status null and '' mean "all statuses".
     *
     * @return list<array<string, mixed>> Empty if nothing matches or the query fails.
     *                                    DECIMAL columns are returned as strings.
     */
    public function listInvoices(?string $status = null): array
    {
        $sql = 'SELECT i.*, p.first_name, p.last_name, p.mrn '
             . 'FROM invoices i '
             . 'JOIN patients p ON p.id = i.patient_id AND p.tenant_id = i.tenant_id '
             . 'WHERE i.tenant_id = ?';
        $params = [$this->tenantId];

        if ($status !== null && $status !== '') {
            $sql .= ' AND i.status = ?';
            $params[] = $status;
        }

        $invoices = cache_remember(
            $this->tenantId,
            self::CACHE_NAMESPACE,
            ['status' => (string) $status],
            static function () use ($sql, $params): ?array {
                $statement = db_query($sql, $params);

                // Null keeps a failed query out of the cache.
                return $statement === false ? null : db_fetch_all($statement);
            }
        ) ?? [];

        usort(
            $invoices,
            static fn (array $a, array $b): int => (float) $b['total_due'] <=> (float) $a['total_due']
        );

        return $invoices;
    }

    /**
     * Records a patient payment against an invoice.
     *
     * The payment insert and the invoice update run in one transaction, and the
     * invoice row is locked so that concurrent payments cannot overwrite each other.
     *
     * PCI DSS: card data is deliberately not accepted by this method.
     *
     * @return array{reference_no: string, new_paid: float, status: 'paid'|'partial'}|array{error: string}
     *
     * @throws RuntimeException if the database connection cannot be established.
     */
    public function recordPayment(
        int|string $invoiceId,
        int|float|string $amount,
        string $paymentMethod,
        int $recordedBy
    ): array {
        $invoiceId = (int) $invoiceId;
        $amount    = (float) $amount;
        $reference = 'PAY-' . date('YmdHis') . '-' . random_int(100, 999);

        try {
            $result = db_transaction(
                fn (): array => $this->applyPayment($invoiceId, $amount, $paymentMethod, $recordedBy, $reference)
            );
        } catch (PDOException $e) {
            // db_query() has already logged the SQLSTATE; the transaction is rolled back.
            return ['error' => 'Failed to record payment'];
        }

        if (!isset($result['error'])) {
            // The transaction is committed: cached invoice lists are now out of date.
            cache_invalidate($this->tenantId, self::CACHE_NAMESPACE);

            // PCI DSS / PII: log identifiers and the amount only, never submitted free text.
            $context = [
                'tenant_id'    => $this->tenantId,
                'invoice_id'   => $invoiceId,
                'amount'       => $amount,
                'reference_no' => $reference,
            ];
            log_crm_event('info', 'Payment recorded', $context);

            $published = queue_publish(
                EVENT_PAYMENT_RECORDED,
                $context + ['user_id' => $recordedBy, 'status' => $result['status']]
            );

            if (!$published) {
                log_crm_event('warning', 'Payment event not queued', $context);
            }
        }

        return $result;
    }

    /**
     * Counts line items. Null counts as zero.
     *
     * @param array<int|string, mixed>|Countable|null $items
     */
    public function countBillableItems(array|Countable|null $items = null): int
    {
        return count($items ?? []);
    }

    /**
     * The database work of recordPayment(). Must be called inside db_transaction(),
     * where a failing query throws instead of returning false.
     *
     * @return array{reference_no: string, new_paid: float, status: 'paid'|'partial'}|array{error: string}
     */
    private function applyPayment(
        int $invoiceId,
        float $amount,
        string $paymentMethod,
        int $recordedBy,
        string $reference
    ): array {
        $invoice = db_fetch_one(db_query(
            'SELECT amount_paid, total_due FROM invoices WHERE id = ? AND tenant_id = ? LIMIT 1 FOR UPDATE',
            [$invoiceId, $this->tenantId]
        ));

        if ($invoice === null) {
            return ['error' => 'Invoice not found'];
        }

        db_query(
            'INSERT INTO payments (tenant_id, invoice_id, amount, payment_method, reference_no, recorded_by) '
            . 'VALUES (?, ?, ?, ?, ?, ?)',
            [$this->tenantId, $invoiceId, $amount, $paymentMethod, $reference, $recordedBy]
        );

        $newPaid   = (float) $invoice['amount_paid'] + $amount;
        $newStatus = $newPaid >= (float) $invoice['total_due'] ? 'paid' : 'partial';

        db_query(
            "UPDATE invoices SET amount_paid = ?, status = ?, paid_at = IF(? = 'paid', NOW(), NULL) "
            . 'WHERE id = ? AND tenant_id = ?',
            [$newPaid, $newStatus, $newStatus, $invoiceId, $this->tenantId]
        );

        return [
            'reference_no' => $reference,
            'new_paid'     => $newPaid,
            'status'       => $newStatus,
        ];
    }
}
