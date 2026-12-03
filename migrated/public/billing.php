<?php
/**
 * MedCare CRM - Billing & Invoices Page (PHP 8.3)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../classes/BillingManager.php';

require_login();
$tenantId = current_tenant_id();
$billing  = new BillingManager($tenantId);
$notice   = '';

// Reads one request value as a string. Missing and array values become ''.
$input = static fn (array $source, string $key): string => is_string($source[$key] ?? null) ? $source[$key] : '';

$action = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' ? $input($_POST, 'action') : '';

if ($action === 'record_payment') {
    // PCI DSS: any submitted card number is deliberately not read.
    $result = $billing->recordPayment(
        $input($_POST, 'invoice_id'),
        $input($_POST, 'amount'),
        $input($_POST, 'payment_method'),
        current_user_id()
    );

    $notice = isset($result['error'])
        ? 'Payment error: ' . $result['error']
        : 'Payment recorded (' . $result['reference_no'] . '). New status: ' . $result['status'];
}

if ($action === 'preview_total') {
    $calculation = calculate_invoice_total(
        (float) $input($_POST, 'discount_percent'),
        (float) $input($_POST, 'subtotal'),
        (float) $input($_POST, 'insurance_coverage')
    );
    $notice = 'Preview Total Due: $' . number_format($calculation['total_due'], 2)
            . ' (Tax: $' . number_format($calculation['tax_amount'], 2) . ')';
}

$invoices = $billing->listInvoices($input($_GET, 'status'));

// Formats a DECIMAL column (returned by PDO as a string) with two decimal places.
$decimal = static fn (string|int|float|null $value): string => number_format((float) $value, 2);

$escape = static fn (string|int|null $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Billing - <?= $escape(APP_NAME) ?></title>
</head>
<body>
    <h1>Billing &amp; Invoices (Clinic Tenant #<?= $tenantId ?>)</h1>
    <p><a href="index.php">Home</a> | <a href="patients.php">Patients</a> | <a href="appointments.php">Appointments</a> | <a href="reports.php">Reports</a></p>

    <?php if ($notice !== ''): ?>
        <p><strong><?= $escape($notice) ?></strong></p>
    <?php endif; ?>

    <table border="1" cellpadding="6">
        <tr>
            <th>Invoice #</th>
            <th>MRN</th>
            <th>Patient</th>
            <th>Subtotal</th>
            <th>Discount %</th>
            <th>Insurance</th>
            <th>Tax</th>
            <th>Total Due</th>
            <th>Paid</th>
            <th>Status</th>
        </tr>
        <?php foreach ($invoices as $invoice): ?>
        <tr>
            <td><?= $escape($invoice['invoice_no']) ?></td>
            <td><?= $escape($invoice['mrn']) ?></td>
            <td><?= $escape($invoice['first_name'] . ' ' . $invoice['last_name']) ?></td>
            <td>$<?= $decimal($invoice['subtotal']) ?></td>
            <td><?= $decimal($invoice['discount_percent']) ?>%</td>
            <td>$<?= $decimal($invoice['insurance_coverage']) ?></td>
            <td>$<?= $decimal($invoice['tax_amount']) ?></td>
            <td>$<?= $decimal($invoice['total_due']) ?></td>
            <td>$<?= $decimal($invoice['amount_paid']) ?></td>
            <td><?= $escape($invoice['status']) ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
</body>
</html>
