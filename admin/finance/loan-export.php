<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/loan_service.php';
require_permission('finance.view');

loan_refresh_statuses();
$format = $_GET['format'] ?? 'csv';
$id = (int)($_GET['id'] ?? 0);
$sql = 'SELECT l.*, ba.bank_name, ba.account_number FROM loans l LEFT JOIN bank_accounts ba ON ba.id = l.bank_account_id';
$params = [];
if ($id) {
    $sql .= ' WHERE l.id = ?';
    $params[] = $id;
}
$sql .= ' ORDER BY l.id ASC';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$loans = $stmt->fetchAll();
if (!$loans) {
    set_flash('danger', 'Nothing to export.');
    redirect('admin/finance/loans.php');
}

$rows = [];
foreach ($loans as $loan) {
    $payments = loan_payments((int)$loan['id']);
    $fig = loan_figures($loan, $payments);
    $rows[] = [$loan, $fig, $payments];
}

if ($format === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="jcc-loans-' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Reference', 'Provider', 'Type', 'From account', 'Principal', 'Rate', 'Interest type', 'Total interest', 'Total repayment', 'Installment', 'Term', 'Paid count', 'Remaining count', 'Amount paid', 'Outstanding', 'Start', 'End', 'Next due', 'Months left', 'Status']);
    foreach ($rows as [$loan, $fig]) {
        fputcsv($out, [
            $loan['loan_code'], $loan['lender'], $loan['provider_type'],
            trim(($loan['bank_name'] ?? '') . ' ' . ($loan['account_number'] ?? '')),
            $fig['principal'], $loan['interest_rate'], $loan['interest_type'], $fig['interest'], $fig['repayment'],
            $fig['installment'], $fig['term'], $fig['paid_count'], $fig['remaining_count'], $fig['amount_paid'],
            $fig['outstanding'], $loan['start_date'], $fig['final_date'], $fig['next_due'], $fig['months_left'], $loan['status'],
        ]);
    }
    if ($id && $rows[0][2]) {
        fputcsv($out, []);
        fputcsv($out, ['Installment', 'Payment date', 'Method', 'Reference', 'Principal', 'Interest', 'Total', 'Receipt']);
        foreach ($rows[0][2] as $p) {
            fputcsv($out, [$p['installment_no'], $p['payment_date'], $p['payment_method'], $p['reference'], $p['principal_portion'], $p['interest_portion'], $p['total_paid'], $p['receipt_path']]);
        }
    }
    fclose($out);
    exit;
}

header('Content-Type: text/html; charset=UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Loan report</title>
    <style>
        body { font-family: Arial, sans-serif; color: #0B1F3A; margin: 24px; }
        h1 { font-size: 20px; margin-bottom: 4px; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; font-size: 12px; }
        th, td { border: 1px solid #d6dbe3; padding: 6px 8px; text-align: left; }
        th { background: #0B1F3A; color: #fff; }
        .muted { color: #64748b; font-size: 12px; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <button class="no-print" onclick="window.print()">Save as PDF</button>
    <h1>Jayathissa Lanka — Loans &amp; Installments</h1>
    <div class="muted">Printed <?= e(date('Y-m-d H:i')) ?></div>
    <table>
        <thead>
            <tr><th>Reference</th><th>Provider</th><th>Installment</th><th>Outstanding</th><th>Next due</th><th>Left</th><th>Status</th></tr>
        </thead>
        <tbody>
            <?php foreach ($rows as [$loan, $fig, $payments]): ?>
                <tr>
                    <td><?= e($loan['loan_code']) ?></td>
                    <td><?= e($loan['lender']) ?></td>
                    <td><?= e(number_format($fig['installment'], 2)) ?></td>
                    <td><?= e(number_format($fig['outstanding'], 2)) ?></td>
                    <td><?= e($fig['next_due'] ?: '—') ?></td>
                    <td><?= (int)$fig['remaining_count'] ?></td>
                    <td><?= e($loan['status']) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php if ($id): [$loan, $fig, $payments] = $rows[0]; ?>
        <h2 style="font-size:16px;margin-top:24px">Payment history — <?= e($loan['loan_code']) ?></h2>
        <table>
            <thead><tr><th>#</th><th>Date</th><th>Method</th><th>Principal</th><th>Interest</th><th>Total</th></tr></thead>
            <tbody>
                <?php foreach ($payments as $p): ?>
                    <tr>
                        <td><?= (int)$p['installment_no'] ?></td>
                        <td><?= e($p['payment_date']) ?></td>
                        <td><?= e($p['payment_method']) ?></td>
                        <td><?= e(number_format((float)$p['principal_portion'], 2)) ?></td>
                        <td><?= e(number_format((float)$p['interest_portion'], 2)) ?></td>
                        <td><?= e(number_format((float)$p['total_paid'], 2)) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$payments): ?><tr><td colspan="6">No payments yet.</td></tr><?php endif; ?>
            </tbody>
        </table>
    <?php endif; ?>
</body>
</html>
