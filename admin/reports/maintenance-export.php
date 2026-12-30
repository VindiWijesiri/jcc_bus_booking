<?php
/**
 * JCC.LK - Non-Operating / Maintenance Expense Export (CSV & Photo-Embedded PDF Print)
 */
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
if (!has_permission('reports.view') && !has_permission('maintenance.manage') && !has_permission('finance.view') && !is_super_admin()) {
    http_response_code(403);
    exit('Access denied.');
}

$format = strtolower(trim((string)($_GET['format'] ?? 'pdf')));
$filters = [
    'bus_id'         => !empty($_GET['bus_id']) ? (int)$_GET['bus_id'] : 0,
    'sub_category'   => trim((string)($_GET['sub_category'] ?? '')),
    'date_from'      => trim((string)($_GET['date_from'] ?? '')),
    'date_to'        => trim((string)($_GET['date_to'] ?? '')),
    'funding_source' => trim((string)($_GET['funding_source'] ?? '')),
    'supplier'       => trim((string)($_GET['supplier'] ?? '')),
    'cheque_status'  => trim((string)($_GET['cheque_status'] ?? '')),
    'sync_status'    => trim((string)($_GET['sync_status'] ?? '')),
];
$rows = MaintenanceExpenseModel::filteredExpenses($filters);
$grandTotal = array_sum(array_map(static fn($r) => (float)$r['amount'], $rows));

// ===================== CSV EXPORT =====================
if ($format === 'csv') {
    $filename = 'jcc-maintenance-expenses-' . date('Ymd-His') . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo "\xEF\xBB\xBF"; // UTF-8 BOM for Excel
    $out = fopen('php://output', 'w');
    fputcsv($out, [
        'Expense Ref', 'Client Sync ID', 'Date', 'Time', 'Vehicle Reg', 'Bus Code',
        'Expense Category', 'Sub-Category', 'Description', 'Supplier / Payee',
        'Funding Source', 'Bank Account', 'Linked Trip Batch',
        'Cheque Number', 'Cheque Date', 'Cheque Bank/Branch', 'Cheque Status',
        'Payable Ref', 'Payable Balance (LKR)', 'Payable Status',
        'Amount (LKR)', 'Sync Status', 'Issued By', 'Authorized By', 'Terminal ID',
        'Item Photo URL', 'Bill Photo URL', 'Cheque Photo URL', 'Created At',
    ]);
    $baseUrl = rtrim(BASE_URL, '/') . '/';
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['expense_ref'], $r['client_tx_id'], $r['expense_date'], $r['expense_time'],
            $r['vehicle_reg'], $r['bus_code'], $r['expense_category'], $r['sub_category'],
            $r['description'], $r['supplier_payee'],
            MaintenanceExpenseModel::FUNDING_SOURCES[$r['funding_source']] ?? $r['funding_source'],
            $r['bank_name'] ? ($r['bank_name'] . ' ' . $r['account_number']) : '',
            $r['linked_trip_label'] ?: '',
            $r['cheque_number'] ?: '', $r['cheque_issue_date'] ?: '', $r['cheque_bank_branch'] ?: '',
            $r['cheque_status'] ? strtoupper((string)$r['cheque_status']) : '',
            $r['payable_ref'] ?: '', $r['payable_balance'] ?? '',
            $r['payable_status'] ? strtoupper((string)$r['payable_status']) : '',
            number_format((float)$r['amount'], 2, '.', ''),
            strtoupper((string)$r['sync_status']),
            $r['issued_by'], $r['authorized_by'], $r['terminal_id'],
            $r['item_photo_path'] ? $baseUrl . ltrim($r['item_photo_path'], '/') : '',
            $r['bill_photo_path'] ? $baseUrl . ltrim($r['bill_photo_path'], '/') : '',
            $r['cheque_photo_path'] ? $baseUrl . ltrim($r['cheque_photo_path'], '/') : '',
            $r['created_at'],
        ]);
    }
    fclose($out);
    exit;
}

// ===================== PRINTABLE PDF REPORT (WITH EMBEDDED PHOTOS) =====================
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Non-Operating / Maintenance Expense Report – <?= e(COMPANY_NAME) ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Sinhala:wght@400;700&display=swap" rel="stylesheet">
    <style>
        @page { size: A4 portrait; margin: 12mm; }
        * { box-sizing: border-box; }
        body { font-family: Arial, 'Noto Sans Sinhala', Helvetica, sans-serif; color: #111827; margin: 0; font-size: 11px; background: #fff; }
        .no-print { background: #0B1F3A; color: #fff; padding: 10px 16px; display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; }
        .no-print button { background: #F5C542; border: 0; padding: 7px 16px; font-weight: 700; border-radius: 6px; cursor: pointer; }
        .hdr { border-bottom: 3px solid #0B1F3A; padding-bottom: 10px; margin-bottom: 12px; display: flex; justify-content: space-between; align-items: flex-end; }
        .hdr h1 { margin: 0; font-size: 17px; color: #0B1F3A; }
        .hdr .meta { font-size: 10px; color: #475569; text-align: right; }
        .summary-bar { background: #F1F5F9; border: 1px solid #CBD5E1; border-radius: 6px; padding: 8px 12px; margin-bottom: 12px; display: flex; justify-content: space-between; font-weight: 700; }
        .exp-block { border: 1px solid #CBD5E1; border-radius: 6px; padding: 9px 11px; margin-bottom: 10px; page-break-inside: avoid; }
        .exp-top { display: flex; justify-content: space-between; border-bottom: 1px dashed #94A3B8; padding-bottom: 5px; margin-bottom: 6px; }
        .exp-ref { font-weight: 800; font-size: 12px; color: #0B1F3A; }
        .exp-amt { font-weight: 800; font-size: 13px; color: #B91C1C; }
        .grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 5px 12px; font-size: 10px; }
        .photos { display: flex; gap: 10px; margin-top: 8px; flex-wrap: wrap; }
        .photo-card { border: 1px solid #CBD5E1; padding: 4px; border-radius: 4px; text-align: center; width: 140px; }
        .photo-card img { max-width: 130px; max-height: 110px; object-fit: contain; display: block; margin: 0 auto 3px; }
        .photo-card span { font-size: 9px; font-weight: 700; color: #334155; }
        .audit { margin-top: 6px; padding-top: 4px; border-top: 1px dotted #CBD5E1; font-size: 9px; color: #475569; display: flex; justify-content: space-between; flex-wrap: wrap; gap: 6px; }
        @media print { .no-print { display: none !important; } }
    </style>
</head>
<body>
<div class="no-print">
    <div><strong>PDF / Print Preview</strong> — Includes attached Item, Bill/Invoice &amp; Cheque photos</div>
    <div>
        <button onclick="window.print()">Print / Save as PDF</button>
    </div>
</div>

<div class="hdr">
    <div>
        <h1><?= e(COMPANY_NAME) ?></h1>
        <div>Non-Operating Day / Maintenance Expense Report</div>
        <div style="font-size:10px;color:#475569"><?= e(COMPANY_ADDRESS) ?> &bull; Hotline: <?= e(COMPANY_PHONE) ?></div>
    </div>
    <div class="meta">
        <div>Generated: <?= date('d M Y, H:i') ?></div>
        <div>Period: <?= e($filters['date_from'] ?: 'All') ?> to <?= e($filters['date_to'] ?: 'All') ?></div>
        <?php if ($filters['funding_source']): ?><div>Funding: <?= e(MaintenanceExpenseModel::FUNDING_SOURCES[$filters['funding_source']] ?? $filters['funding_source']) ?></div><?php endif; ?>
    </div>
</div>

<div class="summary-bar">
    <span>Total Records: <?= count($rows) ?></span>
    <span>Grand Total: LKR <?= e(number_format($grandTotal, 2)) ?></span>
</div>

<?php foreach ($rows as $r):
    $photos = [];
    if (!empty($r['item_photo_path']))   $photos[] = ['Item / Spare Part Photo', $r['item_photo_path']];
    if (!empty($r['bill_photo_path']))   $photos[] = ['Bill / Invoice Photo', $r['bill_photo_path']];
    if (!empty($r['cheque_photo_path'])) $photos[] = ['Cheque Photo', $r['cheque_photo_path']];
?>
<div class="exp-block">
    <div class="exp-top">
        <div>
            <span class="exp-ref"><?= e($r['expense_ref']) ?></span>
            &bull; <?= e($r['sub_category']) ?>
            &bull; <strong><?= e($r['vehicle_reg']) ?></strong> (<?= e($r['bus_code']) ?>)
        </div>
        <div class="exp-amt">LKR <?= e(number_format((float)$r['amount'], 2)) ?></div>
    </div>
    <div class="grid">
        <div><strong>Date / Time:</strong> <?= e($r['expense_date']) ?> <?= e(substr((string)$r['expense_time'],0,5)) ?></div>
        <div><strong>Funding Source:</strong> <?= e(MaintenanceExpenseModel::FUNDING_SOURCES[$r['funding_source']] ?? $r['funding_source']) ?></div>
        <div><strong>Supplier / Payee:</strong> <?= e($r['supplier_payee'] ?: '—') ?></div>
        <?php if ($r['bank_name']): ?><div><strong>Bank:</strong> <?= e($r['bank_name'] . ' ' . $r['account_number']) ?></div><?php endif; ?>
        <?php if ($r['linked_trip_label']): ?><div><strong>Linked Trip:</strong> <?= e($r['linked_trip_label']) ?></div><?php endif; ?>
        <?php if ($r['cheque_number']): ?>
            <div><strong>Cheque #:</strong> <?= e($r['cheque_number']) ?> (<?= e(strtoupper((string)$r['cheque_status'])) ?>)</div>
            <div><strong>Cheque Date:</strong> <?= e($r['cheque_issue_date']) ?></div>
            <div><strong>Bank/Branch:</strong> <?= e($r['cheque_bank_branch']) ?></div>
        <?php endif; ?>
        <?php if ($r['payable_ref']): ?><div><strong>Payable:</strong> <?= e($r['payable_ref']) ?> (Bal: LKR <?= e(number_format((float)$r['payable_balance'],2)) ?>)</div><?php endif; ?>
        <div><strong>Sync Status:</strong> <?= e(strtoupper((string)$r['sync_status'])) ?></div>
    </div>
    <?php if ($r['description']): ?>
        <div style="margin-top:4px;font-size:10px"><strong>Description:</strong> <?= e($r['description']) ?></div>
    <?php endif; ?>
    <?php if ($photos): ?>
        <div class="photos">
            <?php foreach ($photos as [$lbl, $path]):
                $isPdf = str_ends_with(strtolower($path), '.pdf');
            ?>
                <div class="photo-card">
                    <?php if ($isPdf): ?>
                        <div style="padding:18px 4px;font-weight:700;color:#B91C1C">PDF ATTACHMENT</div>
                    <?php else: ?>
                        <img src="<?= e(url($path)) ?>" alt="<?= e($lbl) ?>">
                    <?php endif; ?>
                    <span><?= e($lbl) ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <div class="audit">
        <span><strong>Issued By:</strong> <?= e($r['issued_by']) ?></span>
        <span><strong>Authorized By:</strong> <?= e($r['authorized_by']) ?></span>
        <span><strong>Terminal:</strong> <?= e($r['terminal_id']) ?></span>
        <span><strong>Created:</strong> <?= e($r['created_at']) ?></span>
    </div>
</div>
<?php endforeach; ?>
<?php if (!$rows): ?>
    <div style="text-align:center;padding:30px;color:#64748B">No maintenance expenses match the selected filters.</div>
<?php endif; ?>
</body>
</html>
