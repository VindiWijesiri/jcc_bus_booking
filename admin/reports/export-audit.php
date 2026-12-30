<?php
/**
 * JCC.LK - Super Admin Audited Financial Export Hub
 * Logs every sensitive financial download in `audit_export_logs` with user,
 * report type, unique report ref, format, terminal ID, IP & timestamp.
 */
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
if (!is_super_admin() && !has_permission('reports.view') && !has_permission('finance.view') && !has_permission('audit.view')) {
    http_response_code(403);
    exit('Access denied.');
}

$type = strtolower(trim((string)($_GET['type'] ?? 'reconciliation')));
$format = strtolower(trim((string)($_GET['format'] ?? 'csv')));
$vendorId = !empty($_GET['vendor_id']) ? (int)$_GET['vendor_id'] : 0;
$terminalId = isset($_GET['terminal_id']) ? preg_replace('/[^a-zA-Z0-9_\-:]/', '', (string)$_GET['terminal_id']) : null;

$ref = VendorModel::logExport($type, $format, $_GET, $terminalId);

function sendCsv(string $filename, array $headers, array $rows): never
{
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, $headers);
    foreach ($rows as $row) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

switch ($type) {
    case 'reconciliation':
        $deposits = db()->query(
            'SELECT bd.deposit_ref, bd.deposit_date, ba.bank_name, ba.account_number, bd.amount,
                    bd.slip_number, bd.reconciliation_status, bd.verified_at, bd.notes
             FROM bank_deposits bd
             LEFT JOIN bank_accounts ba ON ba.id = bd.bank_account_id
             ORDER BY bd.deposit_date DESC, bd.id DESC'
        )->fetchAll();
        $bankEntries = db()->query(
            'SELECT bl.entry_ref, bl.entry_date, ba.bank_name, bl.direction, bl.amount, bl.cheque_no, bl.source_module, bl.description
             FROM bank_ledger_entries bl
             LEFT JOIN bank_accounts ba ON ba.id = bl.bank_account_id
             ORDER BY bl.entry_date DESC, bl.id DESC'
        )->fetchAll();
        if ($format === 'pdf') {
            $totDep = array_sum(array_map(static fn($r) => (float)$r['amount'], $deposits));
            $totOut = array_sum(array_map(static fn($r) => $r['direction']==='out'?(float)$r['amount']:0, $bankEntries));
            ?>
            <!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Financial Reconciliation PDF – <?= e($ref) ?></title>
            <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Sinhala:wght@400;700&display=swap" rel="stylesheet">
            <style>
                @page { size: A4; margin: 12mm; }
                body { font-family: Arial, 'Noto Sans Sinhala', sans-serif; font-size: 11px; color: #111; }
                .no-print { background:#0B1F3A;color:#fff;padding:10px 14px;display:flex;justify-content:space-between;margin-bottom:12px; }
                .no-print button { background:#F5C542;border:0;padding:6px 14px;font-weight:700;border-radius:6px;cursor:pointer; }
                h1 { font-size:16px;margin:0;color:#0B1F3A; }
                table { width:100%;border-collapse:collapse;margin-top:8px;font-size:10px; }
                th, td { border:1px solid #CBD5E1;padding:5px 7px;text-align:left; }
                th { background:#F1F5F9; }
                .num { text-align:right; }
                @media print { .no-print { display:none!important; } }
            </style></head><body>
            <div class="no-print"><span>Report Ref: <strong><?= e($ref) ?></strong> (Audit Logged)</span><button onclick="window.print()">Print / Save PDF</button></div>
            <h1><?= e(COMPANY_NAME) ?> — Financial Reconciliation Report</h1>
            <div>Report Ref: <strong><?= e($ref) ?></strong> &bull; Generated: <?= date('d M Y H:i:s') ?> &bull; Issued By: <?= e(current_user()['full_name'] ?? 'Admin') ?></div>
            <p><strong>Total Bank Deposits:</strong> LKR <?= e(format_money($totDep)) ?> &bull; <strong>Total Bank Ledger Outflows:</strong> LKR <?= e(format_money($totOut)) ?></p>
            <h3>Bank Deposits</h3>
            <table><thead><tr><th>Ref</th><th>Date</th><th>Bank</th><th>Slip #</th><th class="num">Amount (LKR)</th><th>Status</th></tr></thead><tbody>
                <?php foreach ($deposits as $d): ?>
                    <tr><td><?= e($d['deposit_ref']) ?></td><td><?= e($d['deposit_date']) ?></td><td><?= e($d['bank_name']) ?></td><td><?= e($d['slip_number'] ?: '—') ?></td><td class="num"><?= e(format_money($d['amount'])) ?></td><td><?= e(strtoupper($d['reconciliation_status'])) ?></td></tr>
                <?php endforeach; ?>
            </tbody></table>
            <h3>Bank Ledger Outflows (Maintenance / Cleared Cheques)</h3>
            <table><thead><tr><th>Ref</th><th>Date</th><th>Bank</th><th>Cheque #</th><th>Description</th><th class="num">Amount (LKR)</th></tr></thead><tbody>
                <?php foreach ($bankEntries as $b): ?>
                    <tr><td><?= e($b['entry_ref']) ?></td><td><?= e($b['entry_date']) ?></td><td><?= e($b['bank_name']) ?></td><td><?= e($b['cheque_no'] ?: '—') ?></td><td><?= e($b['description']) ?></td><td class="num"><?= e(format_money($b['amount'])) ?></td></tr>
                <?php endforeach; ?>
            </tbody></table>
            </body></html>
            <?php
            exit;
        }
        $csvRows = [];
        foreach ($deposits as $d) {
            $csvRows[] = ['BANK DEPOSIT', $d['deposit_ref'], $d['deposit_date'], $d['bank_name'], $d['account_number'], 'IN', number_format((float)$d['amount'], 2, '.', ''), $d['slip_number'], strtoupper($d['reconciliation_status']), $d['notes']];
        }
        foreach ($bankEntries as $b) {
            $csvRows[] = ['BANK LEDGER', $b['entry_ref'], $b['entry_date'], $b['bank_name'], '', strtoupper($b['direction']), number_format((float)$b['amount'], 2, '.', ''), $b['cheque_no'], 'POSTED', $b['description']];
        }
        sendCsv("jcc-financial-reconciliation-$ref.csv", ['Type','Ref','Date','Bank','Account','Direction','Amount (LKR)','Slip/Cheque #','Status','Notes/Description'], $csvRows);

    case 'fleet_expenses':
        $rows = db()->query(
            'SELECT e.expense_ref, e.expense_date, c.name AS cat, b.registration_no, e.description, e.payment_method, e.vendor, e.amount, e.status
             FROM expenses e JOIN expense_categories c ON c.id = e.category_id LEFT JOIN buses b ON b.id = e.bus_id
             ORDER BY e.expense_date DESC, e.id DESC'
        )->fetchAll();
        sendCsv("jcc-fleet-expenses-$ref.csv", ['Ref','Date','Category','Vehicle','Description','Method','Vendor','Amount (LKR)','Status'],
            array_map(static fn($r) => [$r['expense_ref'],$r['expense_date'],$r['cat'],$r['registration_no']?:'General',$r['description'],strtoupper($r['payment_method']),$r['vendor'],number_format((float)$r['amount'],2,'.',''),strtoupper($r['status'])], $rows));

    case 'supplier_credit_ledger':
        $rows = db()->query(
            'SELECT sp.payable_ref, sp.supplier_name, b.registration_no, sp.due_date, sp.original_amount, sp.paid_amount, sp.balance_amount, sp.status, sp.notes, sp.created_at
             FROM supplier_payables sp LEFT JOIN buses b ON b.id = sp.bus_id ORDER BY sp.id DESC'
        )->fetchAll();
        sendCsv("jcc-supplier-credit-ledger-$ref.csv", ['Payable Ref','Supplier','Vehicle','Due Date','Original (LKR)','Paid (LKR)','Balance (LKR)','Status','Notes','Created At'],
            array_map(static fn($r) => [$r['payable_ref'],$r['supplier_name'],$r['registration_no'],$r['due_date'],number_format((float)$r['original_amount'],2,'.',''),number_format((float)$r['paid_amount'],2,'.',''),number_format((float)$r['balance_amount'],2,'.',''),strtoupper($r['status']),$r['notes'],$r['created_at']], $rows));

    case 'vendor_ledger':
        $l = VendorModel::getMiniLedger($vendorId);
        if (!$l) { http_response_code(404); exit('Vendor not found.'); }
        $csvRows = [];
        foreach ($l['transactions'] as $tx) {
            $csvRows[] = ['MAINTENANCE TX', $tx['expense_ref'], $tx['expense_date'], $tx['vehicle_reg'], $tx['sub_category'], $tx['funding_source'], number_format((float)$tx['amount'], 2, '.', ''), $tx['sync_status']];
        }
        foreach ($l['cheques'] as $cp) {
            $csvRows[] = ['CHEQUE', '#'.$cp['cheque_number'], $cp['issue_date'], $cp['registration_no'], $cp['bank_branch'], 'CHEQUE', number_format((float)$cp['amount'], 2, '.', ''), strtoupper($cp['cheque_status'])];
        }
        sendCsv("jcc-vendor-ledger-{$l['vendor']['vendor_code']}-$ref.csv", ['Type','Ref','Date','Vehicle','Detail','Method','Amount (LKR)','Status'], $csvRows);

    case 'cheque_history':
        $rows = db()->query(
            'SELECT cp.cheque_number, cp.issue_date, cp.payee_name, cp.bank_branch, b.registration_no, cp.amount, cp.cheque_status, cp.cleared_at, cp.notes
             FROM cheque_payments cp LEFT JOIN buses b ON b.id = cp.bus_id ORDER BY cp.issue_date DESC, cp.id DESC'
        )->fetchAll();
        sendCsv("jcc-cheque-history-$ref.csv", ['Cheque #','Issue Date','Payee','Bank/Branch','Vehicle','Amount (LKR)','Status','Cleared At','Notes'],
            array_map(static fn($r) => [$r['cheque_number'],$r['issue_date'],$r['payee_name'],$r['bank_branch'],$r['registration_no'],number_format((float)$r['amount'],2,'.',''),strtoupper($r['cheque_status']),$r['cleared_at'],$r['notes']], $rows));

    case 'export_logs':
        $rows = db()->query('SELECT report_ref, report_type, export_format, user_name, terminal_id, ip_address, created_at FROM audit_export_logs ORDER BY id DESC LIMIT 500')->fetchAll();
        sendCsv("jcc-export-audit-log-$ref.csv", ['Report Ref','Report Type','Format','User','Terminal ID','IP Address','Timestamp'],
            array_map(static fn($r) => [$r['report_ref'],$r['report_type'],strtoupper($r['export_format']),$r['user_name'],$r['terminal_id'],$r['ip_address'],$r['created_at']], $rows));

    default:
        http_response_code(400);
        exit('Unknown export type.');
}
