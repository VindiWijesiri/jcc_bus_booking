<?php
/**
 * JCC.LK - Cheque Payment Manager (Excel Ledger + 1–31 Days Matrix + PDF / CSV Export)
 * Unified hub for all company & vehicle cheques across Maintenance, Tyres, Garage, Fuel,
 * Vendors, and standalone cheque payments. Automatically syncs cleared cheques to Bank Ledger.
 */
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('finance.view');

$pageTitle = 'Cheque Payment Manager';
$pdo = db();
$canManage = has_permission('finance.manage') || is_super_admin();

$buses = BusModel::allBuses(false);
$vendors = $pdo->query('SELECT id, name AS vendor_name, vendor_type FROM vendors ORDER BY name')->fetchAll();
$bankAccounts = $pdo->query('SELECT id, bank_name, branch, account_number FROM bank_accounts WHERE is_active = 1 ORDER BY id')->fetchAll();

// Safe cheque photo uploader
function save_cheque_photo(array $file): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }
    if ((int)($file['size'] ?? 0) > 8 * 1024 * 1024) {
        throw new RuntimeException('Cheque photo must be 8 MB or smaller.');
    }
    $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'pdf'], true)) {
        throw new RuntimeException('Allowed cheque attachment types: JPG, PNG, WEBP, PDF.');
    }
    $dir = ROOT_PATH . '/uploads/cheques';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $name = 'chq_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $dest = $dir . '/' . $name;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        throw new RuntimeException('Failed to save uploaded cheque photo.');
    }
    return 'uploads/cheques/' . $name;
}

// Duplicate-safe Bank Ledger sync for cleared cheques
function sync_cheque_bank_ledger(PDO $pdo, array $chq): void
{
    $bankAccId = (int)($chq['bank_account_id'] ?? 0);
    if ($bankAccId <= 0) {
        $bankAccId = (int)$pdo->query('SELECT id FROM bank_accounts WHERE is_active=1 ORDER BY id LIMIT 1')->fetchColumn();
    }
    if ($bankAccId <= 0) {
        return;
    }
    $srcMod = (string)($chq['source_module'] ?: 'cheque_manager');
    $srcId = (int)($chq['source_id'] ?: $chq['id']);
    $chk = $pdo->prepare('SELECT id FROM bank_ledger_entries WHERE source_module = ? AND source_id = ? AND cheque_no = ? LIMIT 1');
    $chk->execute([$srcMod, $srcId, $chq['cheque_number']]);
    if ($chk->fetchColumn()) {
        return;
    }
    $entryDate = !empty($chq['cleared_at']) ? substr((string)$chq['cleared_at'], 0, 10) : date('Y-m-d');
    $ref = generate_ref('BL');
    $desc = 'Cheque Cleared: #' . $chq['cheque_number'] . ' — ' . $chq['payee_name'] . (!empty($chq['purpose']) ? ' (' . $chq['purpose'] . ')' : '');
    $pdo->prepare(
        'INSERT INTO bank_ledger_entries
         (entry_ref, bank_account_id, entry_date, direction, amount, bus_id, source_module, source_id, cheque_no, description, created_by)
         VALUES (?, ?, ?, "out", ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $ref, $bankAccId, $entryDate, (float)$chq['amount'], $chq['bus_id'] ?: null,
        $srcMod, $srcId, $chq['cheque_number'], mb_substr($desc, 0, 250), current_user()['id'] ?? null,
    ]);
}

// POST Handlers (Add / Edit / Mark Cleared / Delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canManage) {
    require_csrf();
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['cheque_id'] ?? 0);
    try {
        if ($action === 'save') {
            $chqNo    = mb_substr(trim((string)($_POST['cheque_number'] ?? '')), 0, 60);
            $issueDt  = trim((string)($_POST['issue_date'] ?? date('Y-m-d')));
            $dueDt    = trim((string)($_POST['due_date'] ?? '')) ?: null;
            $payee    = mb_substr(trim((string)($_POST['payee_name'] ?? '')), 0, 150);
            $bankBr   = mb_substr(trim((string)($_POST['bank_branch'] ?? '')), 0, 180);
            $purpose  = mb_substr(trim((string)($_POST['purpose'] ?? '')), 0, 180) ?: null;
            $bankAcc  = !empty($_POST['bank_account_id']) ? (int)$_POST['bank_account_id'] : null;
            $busId    = !empty($_POST['bus_id']) ? (int)$_POST['bus_id'] : null;
            $vendorId = !empty($_POST['vendor_id']) ? (int)$_POST['vendor_id'] : null;
            $amount   = round(max(0.0, parse_money($_POST['amount'] ?? 0)), 2);
            $rawSt    = (string)($_POST['cheque_status'] ?? 'issued');
            $status   = in_array($rawSt, ['issued', 'pending', 'cleared', 'bounced', 'cancelled'], true) ? $rawSt : 'issued';
            $notes    = mb_substr(trim((string)($_POST['notes'] ?? '')), 0, 255) ?: null;

            if ($chqNo === '' || $payee === '' || $bankBr === '' || $amount <= 0) {
                throw new RuntimeException('Cheque Number, Payee, Bank/Branch, and Amount (> 0) are required.');
            }
            if ($dueDt !== null && $dueDt < $issueDt) {
                throw new RuntimeException('Due / Post-Date cannot be earlier than the Issue Date.');
            }
            // Auto-link or auto-create vendor in Vendors & Mini Ledger directory
            if (!$vendorId && $payee !== '') {
                $vendorId = VendorModel::findOrCreateByName($payee, 'other', current_user()['id'] ?? null);
            }

            $newPhoto = (!empty($_FILES['cheque_photo']) && ($_FILES['cheque_photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE)
                ? save_cheque_photo($_FILES['cheque_photo'])
                : null;

            if ($id > 0) {
                $curSt = $pdo->prepare('SELECT * FROM cheque_payments WHERE id = ? LIMIT 1');
                $curSt->execute([$id]);
                $cur = $curSt->fetch();
                if (!$cur) {
                    throw new RuntimeException('Cheque record not found.');
                }
                if ($cur['cheque_status'] === 'cleared' && !is_super_admin() && $status !== 'cleared') {
                    throw new RuntimeException('Only a Super Admin can modify a cleared cheque status.');
                }
                $photoPath = $newPhoto ?: (string)$cur['cheque_photo_path'];
                $clearedAt = ($status === 'cleared')
                    ? ($cur['cleared_at'] ?: date('Y-m-d H:i:s'))
                    : null;

                $pdo->prepare(
                    'UPDATE cheque_payments
                     SET cheque_number=?, issue_date=?, due_date=?, payee_name=?, bank_branch=?, purpose=?,
                         bank_account_id=?, amount=?, cheque_status=?, cheque_photo_path=?, bus_id=?, vendor_id=?,
                         cleared_at=?, notes=?
                     WHERE id=?'
                )->execute([
                    $chqNo, $issueDt, $dueDt, $payee, $bankBr, $purpose,
                    $bankAcc, $amount, $status, $photoPath, $busId, $vendorId,
                    $clearedAt, $notes, $id,
                ]);
                if ($status === 'cleared') {
                    $updated = array_merge($cur, [
                        'id' => $id, 'cheque_number' => $chqNo, 'payee_name' => $payee,
                        'purpose' => $purpose, 'bank_account_id' => $bankAcc, 'amount' => $amount,
                        'bus_id' => $busId, 'cleared_at' => $clearedAt,
                    ]);
                    sync_cheque_bank_ledger($pdo, $updated);
                }
                audit_log('update_cheque', 'cheques', $id, $cur, ['cheque_number' => $chqNo, 'amount' => $amount, 'status' => $status]);
                set_flash('success', "Cheque #$chqNo updated successfully.");
            } else {
                $clearedAt = ($status === 'cleared') ? date('Y-m-d H:i:s') : null;
                $pdo->prepare(
                    'INSERT INTO cheque_payments
                     (cheque_number, issue_date, due_date, payee_name, bank_branch, purpose, bank_account_id,
                      amount, cheque_status, cheque_photo_path, bus_id, vendor_id, source_module, source_id,
                      cleared_at, notes, created_by)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,"cheque_manager",0,?,?,?)'
                )->execute([
                    $chqNo, $issueDt, $dueDt, $payee, $bankBr, $purpose, $bankAcc,
                    $amount, $status, $newPhoto ?? '', $busId, $vendorId,
                    $clearedAt, $notes, current_user()['id'] ?? null,
                ]);
                $newId = (int)$pdo->lastInsertId();
                $pdo->prepare('UPDATE cheque_payments SET source_id = ? WHERE id = ?')->execute([$newId, $newId]);

                if ($status === 'cleared') {
                    sync_cheque_bank_ledger($pdo, [
                        'id' => $newId, 'source_module' => 'cheque_manager', 'source_id' => $newId,
                        'cheque_number' => $chqNo, 'payee_name' => $payee, 'purpose' => $purpose,
                        'bank_account_id' => $bankAcc, 'amount' => $amount, 'bus_id' => $busId,
                        'cleared_at' => $clearedAt,
                    ]);
                }
                audit_log('create_cheque', 'cheques', $newId, null, ['cheque_number' => $chqNo, 'amount' => $amount, 'status' => $status]);
                set_flash('success', "Cheque #$chqNo (LKR " . format_money($amount) . ") added.");
            }
            redirect('admin/finance/cheques.php?' . http_build_query(array_filter([
                'month' => substr($issueDt, 0, 7),
                'view'  => $_POST['return_view'] ?? 'ledger',
            ])));
        }

        if ($action === 'mark_cleared' && $id > 0) {
            $curSt = $pdo->prepare('SELECT * FROM cheque_payments WHERE id = ? LIMIT 1');
            $curSt->execute([$id]);
            $cur = $curSt->fetch();
            if ($cur && $cur['cheque_status'] !== 'cleared') {
                $now = date('Y-m-d H:i:s');
                $pdo->prepare("UPDATE cheque_payments SET cheque_status='cleared', cleared_at=? WHERE id=?")->execute([$now, $id]);
                $cur['cleared_at'] = $now;
                sync_cheque_bank_ledger($pdo, $cur);
                // If linked to a fuel_records cheque payment, mark the fuel record paid!
                if (($cur['source_module'] ?? '') === 'fuel_records' && !empty($cur['source_id'])) {
                    $pdo->prepare("UPDATE fuel_records SET paid_amount = total_cost, balance_due = 0.00, payment_status = 'paid' WHERE id = ?")->execute([(int)$cur['source_id']]);
                }
                audit_log('clear_cheque', 'cheques', $id, ['status' => $cur['cheque_status']], ['status' => 'cleared']);
                set_flash('success', "Cheque #{$cur['cheque_number']} marked CLEARED and synced to Bank Ledger.");
            }
            redirect('admin/finance/cheques.php' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''));
        }

        if ($action === 'delete' && $id > 0) {
            $curSt = $pdo->prepare('SELECT * FROM cheque_payments WHERE id = ? LIMIT 1');
            $curSt->execute([$id]);
            $cur = $curSt->fetch();
            if ($cur) {
                if ($cur['cheque_status'] === 'cleared' && !is_super_admin()) {
                    throw new RuntimeException('Only a Super Admin can delete a cleared cheque.');
                }
                if ($cur['source_module'] === 'cheque_manager') {
                    $pdo->prepare('DELETE FROM bank_ledger_entries WHERE source_module="cheque_manager" AND source_id=?')->execute([$id]);
                }
                $pdo->prepare('DELETE FROM cheque_payments WHERE id = ?')->execute([$id]);
                audit_log('delete_cheque', 'cheques', $id, $cur, null);
                set_flash('success', "Cheque #{$cur['cheque_number']} deleted.");
            }
            redirect('admin/finance/cheques.php' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''));
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
}

// Filters
$month     = trim((string)($_GET['month'] ?? date('Y-m')));
if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
    $month = date('Y-m');
}
$daysInMonth = (int)date('t', strtotime($month . '-01'));
$startDate = trim((string)($_GET['start_date'] ?? ''));
$endDate   = trim((string)($_GET['end_date'] ?? ''));
$busFilter = trim((string)($_GET['bus_id'] ?? ''));
$venFilter = trim((string)($_GET['vendor_id'] ?? ''));
$stFilter  = trim((string)($_GET['status'] ?? ''));
$srcFilter = trim((string)($_GET['source'] ?? ''));
$search    = trim((string)($_GET['q'] ?? ''));
$rawView   = (string)($_GET['view'] ?? 'ledger');
$view      = in_array($rawView, ['ledger', 'matrix'], true) ? $rawView : 'ledger';
$rawGroup  = (string)($_GET['group'] ?? 'vehicle');
$groupBy   = in_array($rawGroup, ['vehicle', 'payee', 'bank'], true) ? $rawGroup : 'vehicle';

$where = [];
$params = [];
if ($startDate !== '' && $endDate !== '') {
    $where[] = 'c.issue_date BETWEEN ? AND ?';
    $params[] = $startDate;
    $params[] = $endDate;
} else {
    $where[] = 'DATE_FORMAT(c.issue_date, "%Y-%m") = ?';
    $params[] = $month;
}
if ($busFilter === 'general') {
    $where[] = 'c.bus_id IS NULL';
} elseif ($busFilter !== '' && ctype_digit($busFilter)) {
    $where[] = 'c.bus_id = ?';
    $params[] = (int)$busFilter;
}
if ($venFilter !== '' && ctype_digit($venFilter)) {
    $where[] = 'c.vendor_id = ?';
    $params[] = (int)$venFilter;
}
if ($stFilter !== '' && in_array($stFilter, ['issued', 'pending', 'cleared', 'bounced', 'cancelled'], true)) {
    $where[] = 'c.cheque_status = ?';
    $params[] = $stFilter;
}
if ($srcFilter !== '') {
    $where[] = 'c.source_module = ?';
    $params[] = $srcFilter;
}
if ($search !== '') {
    $where[] = '(c.cheque_number LIKE ? OR c.payee_name LIKE ? OR c.bank_branch LIKE ? OR c.purpose LIKE ?)';
    $lk = "%$search%";
    array_push($params, $lk, $lk, $lk, $lk);
}

$sql = 'SELECT c.*, b.bus_code, b.registration_no, v.name AS vendor_name, ba.bank_name AS acc_bank, ba.account_number AS acc_no
        FROM cheque_payments c
        LEFT JOIN buses b ON b.id = c.bus_id
        LEFT JOIN vendors v ON v.id = c.vendor_id
        LEFT JOIN bank_accounts ba ON ba.id = c.bank_account_id'
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
    . ' ORDER BY c.issue_date ASC, c.id ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Totals & 1–31 Day Matrix Builder
$kpiTotal = count($rows);
$kpiVal = 0.0;
$kpiCleared = 0.0;
$kpiPending = 0.0;
$kpiBounced = 0.0;
$matrixRows = [];
$dailyTotals = array_fill(1, $daysInMonth, 0.0);

foreach ($rows as $r) {
    $amt = (float)$r['amount'];
    $kpiVal += $amt;
    if ($r['cheque_status'] === 'cleared') $kpiCleared += $amt;
    elseif (in_array($r['cheque_status'], ['issued', 'pending'], true)) $kpiPending += $amt;
    else $kpiBounced += $amt;

    if ($groupBy === 'payee') {
        $gk = $r['payee_name'];
    } elseif ($groupBy === 'bank') {
        $gk = $r['bank_branch'];
    } else {
        $gk = $r['bus_code'] ? ($r['bus_code'] . ' (' . trim((string)preg_replace('/^EP\s*[–-]\s*/iu', '', (string)$r['registration_no'])) . ')') : 'General / Company';
    }
    if (!isset($matrixRows[$gk])) {
        $matrixRows[$gk] = ['label' => $gk, 'days' => array_fill(1, $daysInMonth, ['amt' => 0.0, 'cnt' => 0, 'refs' => []]), 'total' => 0.0];
    }
    $dNum = (int)date('j', strtotime((string)$r['issue_date']));
    if (substr((string)$r['issue_date'], 0, 7) === $month && $dNum >= 1 && $dNum <= $daysInMonth) {
        $matrixRows[$gk]['days'][$dNum]['amt'] += $amt;
        $matrixRows[$gk]['days'][$dNum]['cnt']++;
        $matrixRows[$gk]['days'][$dNum]['refs'][] = '#' . $r['cheque_number'] . ' (' . $r['payee_name'] . ' – ' . format_money($amt) . ')';
        $matrixRows[$gk]['total'] += $amt;
        $dailyTotals[$dNum] += $amt;
    }
}
ksort($matrixRows);

// CSV / Excel Export (Includes 1–31 Days Matrix + Complete Register below)
if (($_GET['export'] ?? '') === 'csv') {
    $fname = 'JCC_Cheque_Payments_' . $month . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $fname . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, [COMPANY_NAME . ' — Cheque Payment Manager Report (' . $month . ')']);
    fputcsv($out, []);
    $hdr = ['Group (' . ucfirst($groupBy) . ')'];
    for ($d = 1; $d <= $daysInMonth; $d++) $hdr[] = 'Day ' . $d;
    $hdr[] = 'Monthly Total (LKR)';
    fputcsv($out, $hdr);
    foreach ($matrixRows as $mr) {
        $line = [$mr['label']];
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $line[] = $mr['days'][$d]['amt'] > 0 ? number_format($mr['days'][$d]['amt'], 2, '.', '') : '';
        }
        $line[] = number_format($mr['total'], 2, '.', '');
        fputcsv($out, $line);
    }
    $totLine = ['DAILY TOTAL'];
    for ($d = 1; $d <= $daysInMonth; $d++) {
        $totLine[] = $dailyTotals[$d] > 0 ? number_format($dailyTotals[$d], 2, '.', '') : '';
    }
    $totLine[] = number_format(array_sum($dailyTotals), 2, '.', '');
    fputcsv($out, $totLine);
    fputcsv($out, []);
    fputcsv($out, ['COMPLETE CHEQUE PAYMENT REGISTER']);
    fputcsv($out, ['#', 'Issue Date', 'Due Date', 'Cheque No', 'Bank / Branch', 'Payee / Vendor', 'Vehicle', 'Purpose', 'Source', 'Status', 'Amount (LKR)', 'Cleared At', 'Notes']);
    foreach ($rows as $i => $r) {
        fputcsv($out, [
            $i + 1, $r['issue_date'], $r['due_date'] ?? '', $r['cheque_number'], $r['bank_branch'],
            $r['payee_name'], $r['bus_code'] ? ($r['bus_code'] . ' ' . $r['registration_no']) : 'General',
            $r['purpose'] ?? '', $r['source_module'], strtoupper($r['cheque_status']),
            number_format((float)$r['amount'], 2, '.', ''), $r['cleared_at'] ?? '', $r['notes'] ?? '',
        ]);
    }
    fclose($out);
    exit;
}

$filterQs = http_build_query(array_filter([
    'month'      => $month,
    'start_date' => $startDate,
    'end_date'   => $endDate,
    'bus_id'     => $busFilter,
    'vendor_id'  => $venFilter,
    'status'     => $stFilter,
    'source'     => $srcFilter,
    'q'          => $search,
    'group'      => $groupBy,
]));

$extraHead = '<style>
.excel-wrap { overflow-x: auto; border: 1px solid #CBD5E1; border-radius: 10px; background: #fff; }
.excel-grid { border-collapse: collapse; width: 100%; font-size: .8rem; font-variant-numeric: tabular-nums; }
.excel-grid th, .excel-grid td { border: 1px solid #CBD5E1; padding: .42rem .55rem; vertical-align: middle; }
.excel-grid thead th {
    background: linear-gradient(180deg, #0B1F3A 0%, #102C54 100%);
    color: #fff; font-weight: 700; font-size: .72rem; text-transform: uppercase;
    letter-spacing: .35px; position: sticky; top: 0; z-index: 2; white-space: nowrap;
}
.excel-grid thead th.day-col { min-width: 58px; text-align: center; padding: .35rem .25rem; }
.excel-grid thead th.day-sun { background: #7F1D1D !important; color: #FEE2E2; }
.excel-grid thead th.day-today { background: #B45309 !important; color: #FEF3C7; }
.excel-grid tbody tr:nth-child(even) { background: #F8FAFC; }
.excel-grid tbody tr:hover { background: #EFF6FF; }
.excel-grid td.sticky-col, .excel-grid th.sticky-col { position: sticky; left: 0; z-index: 3; min-width: 170px; background: #F1F5F9; font-weight: 700; color: #0B1F3A; }
.excel-grid thead th.sticky-col { background: #071528; color: #38BDF8; z-index: 4; }
.excel-grid td.has-val { background: #ECFDF5; color: #065F46; font-weight: 700; cursor: pointer; }
.excel-grid td.has-val:hover { background: #D1FAE5; }
.excel-grid tfoot td { background: #0B1F3A; color: #38BDF8; font-weight: 800; border-color: #1E3A5F; }
.excel-rownum { background: #F1F5F9 !important; color: #64748B; text-align: center; font-weight: 700; width: 34px; }
html[data-theme="dark"] .excel-wrap { background: #0E1420; border-color: #243044; }
html[data-theme="dark"] .excel-grid th, html[data-theme="dark"] .excel-grid td { border-color: #243044; color: #E2E8F0; }
html[data-theme="dark"] .excel-grid tbody tr:nth-child(even) { background: #121A2A; }
html[data-theme="dark"] .excel-grid tbody tr:hover { background: #172338; }
html[data-theme="dark"] .excel-grid td.sticky-col, html[data-theme="dark"] .excel-rownum { background: #141C2B !important; color: #F8FAFC; }
html[data-theme="dark"] .excel-grid td.has-val { background: rgba(16,185,129,.18); color: #6EE7B7; }
</style>';

require dirname(__DIR__) . '/includes/header.php';
?>
<!-- KPI STRIP -->
<div class="row g-3 mb-4">
    <div class="col-6 col-xl"><div class="kpi-card accent-navy"><div class="kpi-label">Total Cheques</div><div class="kpi-value fs-4"><?= $kpiTotal ?></div></div></div>
    <div class="col-6 col-xl"><div class="kpi-card accent-navy"><div class="kpi-label">Total Value</div><div class="kpi-value fs-5">LKR <?= e(format_money($kpiVal)) ?></div></div></div>
    <div class="col-6 col-xl"><div class="kpi-card accent-green"><div class="kpi-label">Cleared</div><div class="kpi-value fs-5 text-success">LKR <?= e(format_money($kpiCleared)) ?></div></div></div>
    <div class="col-6 col-xl"><div class="kpi-card accent-gold"><div class="kpi-label">Issued / Pending</div><div class="kpi-value fs-5 text-warning-emphasis">LKR <?= e(format_money($kpiPending)) ?></div></div></div>
    <div class="col-6 col-xl"><div class="kpi-card accent-red"><div class="kpi-label">Bounced / Cancelled</div><div class="kpi-value fs-5 text-danger">LKR <?= e(format_money($kpiBounced)) ?></div></div></div>
</div>

<!-- TOOLBAR & FILTERS -->
<div class="erp-panel mb-3">
    <div class="erp-panel-header flex-wrap gap-2">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <h6 class="mb-0"><i class="fa-solid fa-file-excel text-success me-2"></i>Cheque Payment Manager (Excel Format)</h6>
            <div class="btn-group btn-group-sm ms-2">
                <a href="<?= e(url('admin/finance/cheques.php?' . $filterQs . '&view=ledger')) ?>" class="btn <?= $view === 'ledger' ? 'btn-primary' : 'btn-outline-primary' ?>"><i class="fa-solid fa-table me-1"></i>Excel Register</a>
                <a href="<?= e(url('admin/finance/cheques.php?' . $filterQs . '&view=matrix')) ?>" class="btn <?= $view === 'matrix' ? 'btn-primary' : 'btn-outline-primary' ?>"><i class="fa-solid fa-calendar-days me-1"></i>1–31 Days Grid</a>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= e(url('admin/finance/cheques.php?' . $filterQs . '&export=csv')) ?>" class="btn btn-sm btn-success fw-semibold"><i class="fa-solid fa-file-excel me-1"></i>Export Excel/CSV</a>
            <a href="<?= e(url('admin/finance/cheques-pdf.php?' . $filterQs)) ?>" target="_blank" class="btn btn-sm btn-danger fw-semibold"><i class="fa-solid fa-file-pdf me-1"></i>Download PDF (1–31 Days)</a>
            <?php if ($canManage): ?>
                <button type="button" class="btn btn-sm btn-primary fw-bold" id="btnAddCheque" data-bs-toggle="modal" data-bs-target="#chqModal"><i class="fa-solid fa-plus me-1"></i>Add Cheque</button>
            <?php endif; ?>
        </div>
    </div>
    <div class="erp-panel-body py-3">
        <form method="get" class="row g-2 align-items-end">
            <input type="hidden" name="view" value="<?= e($view) ?>">
            <div class="col-6 col-md-2">
                <label class="form-label small fw-bold mb-1">Month (1–31)</label>
                <input type="month" name="month" class="form-control form-control-sm" value="<?= e($month) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-bold mb-1">Vehicle / Bus</label>
                <select name="bus_id" class="form-select form-select-sm">
                    <option value="">All Vehicles</option>
                    <option value="general" <?= $busFilter === 'general' ? 'selected' : '' ?>>General / Company</option>
                    <?php foreach ($buses as $b): ?>
                        <option value="<?= (int)$b['id'] ?>" <?= $busFilter === (string)$b['id'] ? 'selected' : '' ?>><?= e($b['bus_code'] . ' – ' . $b['registration_no']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-bold mb-1">Vendor / Payee</label>
                <select name="vendor_id" class="form-select form-select-sm">
                    <option value="">All Vendors</option>
                    <?php foreach ($vendors as $v): ?>
                        <option value="<?= (int)$v['id'] ?>" <?= $venFilter === (string)$v['id'] ? 'selected' : '' ?>><?= e($v['vendor_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-bold mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Status</option>
                    <?php foreach (['issued', 'pending', 'cleared', 'bounced', 'cancelled'] as $st): ?>
                        <option value="<?= $st ?>" <?= $stFilter === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-bold mb-1">Search</label>
                <input type="text" name="q" class="form-control form-control-sm" value="<?= e($search) ?>" placeholder="Cheque #, Payee, Bank">
            </div>
            <div class="col-6 col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1 fw-bold"><i class="fa-solid fa-filter me-1"></i>Filter</button>
                <a href="<?= e(url('admin/finance/cheques.php')) ?>" class="btn btn-outline-secondary btn-sm" title="Reset"><i class="fa-solid fa-rotate-left"></i></a>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-bold mb-1">Custom From</label>
                <input type="date" name="start_date" class="form-control form-control-sm" value="<?= e($startDate) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-bold mb-1">Custom To</label>
                <input type="date" name="end_date" class="form-control form-control-sm" value="<?= e($endDate) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-bold mb-1">Source Module</label>
                <select name="source" class="form-select form-select-sm">
                    <option value="">All Sources</option>
                    <option value="cheque_manager" <?= $srcFilter === 'cheque_manager' ? 'selected' : '' ?>>Cheque Manager</option>
                    <option value="maintenance_expenses" <?= $srcFilter === 'maintenance_expenses' ? 'selected' : '' ?>>Non-Op Maintenance</option>
                    <option value="tyres" <?= $srcFilter === 'tyres' ? 'selected' : '' ?>>Tyres / Dag</option>
                    <option value="garage" <?= $srcFilter === 'garage' ? 'selected' : '' ?>>Garage &amp; Repairs</option>
                    <option value="fuel" <?= $srcFilter === 'fuel' ? 'selected' : '' ?>>Fuel</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-bold mb-1">1–31 Group By</label>
                <select name="group" class="form-select form-select-sm">
                    <option value="vehicle" <?= $groupBy === 'vehicle' ? 'selected' : '' ?>>Vehicle / Bus</option>
                    <option value="payee" <?= $groupBy === 'payee' ? 'selected' : '' ?>>Payee / Vendor</option>
                    <option value="bank" <?= $groupBy === 'bank' ? 'selected' : '' ?>>Bank / Branch</option>
                </select>
            </div>
        </form>
    </div>
</div>

<!-- 1–31 DAYS EXCEL MATRIX -->
<?php if ($view === 'matrix'): ?>
<div class="erp-panel mb-4">
    <div class="erp-panel-header">
        <h6 class="mb-0"><i class="fa-solid fa-calendar-week text-warning me-2"></i>1–<?= $daysInMonth ?> Days Cheque Matrix — <?= e(date('F Y', strtotime($month . '-01'))) ?> (Grouped by <?= e(ucfirst($groupBy)) ?>)</h6>
        <span class="small text-muted">Hover or click any green cell to see cheque details</span>
    </div>
    <div class="excel-wrap">
        <table class="excel-grid">
            <thead>
                <tr>
                    <th class="sticky-col"><?= e(ucfirst($groupBy)) ?></th>
                    <?php for ($d = 1; $d <= $daysInMonth; $d++):
                        $dStr = sprintf('%s-%02d', $month, $d);
                        $isSun = date('N', strtotime($dStr)) === '7';
                        $isToday = ($dStr === date('Y-m-d'));
                    ?>
                        <th class="day-col <?= $isToday ? 'day-today' : ($isSun ? 'day-sun' : '') ?>"><?= $d ?><br><span style="font-size:.58rem;opacity:.75"><?= date('D', strtotime($dStr)) ?></span></th>
                    <?php endfor; ?>
                    <th class="text-end" style="min-width:105px">Month Total</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$matrixRows): ?>
                    <tr><td colspan="<?= $daysInMonth + 2 ?>" class="text-center py-4 text-muted">No cheques recorded for <?= e(date('F Y', strtotime($month . '-01'))) ?>.</td></tr>
                <?php else: foreach ($matrixRows as $mr): ?>
                    <tr>
                        <td class="sticky-col"><?= e($mr['label']) ?></td>
                        <?php for ($d = 1; $d <= $daysInMonth; $d++):
                            $cell = $mr['days'][$d];
                        ?>
                            <td class="text-end <?= $cell['amt'] > 0 ? 'has-val' : 'text-muted' ?>" <?= $cell['refs'] ? 'title="' . e(implode("\n", $cell['refs'])) . '"' : '' ?>>
                                <?= $cell['amt'] > 0 ? e(number_format($cell['amt'], 0)) : '' ?>
                            </td>
                        <?php endfor; ?>
                        <td class="text-end fw-bold bg-light text-primary"><?= e(format_money($mr['total'])) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td class="sticky-col" style="background:#071528;color:#F5C542">DAILY TOTAL (LKR)</td>
                    <?php for ($d = 1; $d <= $daysInMonth; $d++): ?>
                        <td class="text-end" style="font-size:.7rem"><?= $dailyTotals[$d] > 0 ? e(number_format($dailyTotals[$d], 0)) : '–' ?></td>
                    <?php endfor; ?>
                    <td class="text-end"><?= e(format_money(array_sum($dailyTotals))) ?></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- EXCEL LEDGER REGISTER (Always visible below Matrix too!) -->
<div class="erp-panel">
    <div class="erp-panel-header">
        <h6 class="mb-0"><i class="fa-solid fa-table-list text-primary me-2"></i>All Cheque Payments Register</h6>
        <span class="badge bg-primary-subtle text-primary"><?= count($rows) ?> record(s)</span>
    </div>
    <div class="excel-wrap">
        <table class="excel-grid">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Issue Date</th>
                    <th>Due Date</th>
                    <th>Cheque No</th>
                    <th>Bank / Branch</th>
                    <th>Payee / Vendor</th>
                    <th>Vehicle</th>
                    <th>Purpose / Source</th>
                    <th class="text-end">Amount (LKR)</th>
                    <th class="text-center">Status</th>
                    <th class="text-center">Photo</th>
                    <th class="text-center">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$rows): ?>
                    <tr><td colspan="12" class="text-center py-5 text-muted">No cheque payment records found matching these filters. Click <strong>+ Add Cheque</strong> to record one.</td></tr>
                <?php else: foreach ($rows as $idx => $r):
                    $stBadge = match ($r['cheque_status']) {
                        'cleared'   => 'bg-success',
                        'pending'   => 'bg-warning text-dark',
                        'bounced'   => 'bg-danger',
                        'cancelled' => 'bg-secondary',
                        default     => 'bg-primary',
                    };
                    $rJson = json_encode([
                        'id' => (int)$r['id'],
                        'cheque_number' => $r['cheque_number'],
                        'issue_date' => $r['issue_date'],
                        'due_date' => $r['due_date'] ?? '',
                        'payee_name' => $r['payee_name'],
                        'bank_branch' => $r['bank_branch'],
                        'purpose' => $r['purpose'] ?? '',
                        'bank_account_id' => $r['bank_account_id'] ?? '',
                        'bus_id' => $r['bus_id'] ?? '',
                        'vendor_id' => $r['vendor_id'] ?? '',
                        'amount' => format_money((float)$r['amount']),
                        'cheque_status' => $r['cheque_status'],
                        'cheque_photo_path' => $r['cheque_photo_path'] ? url($r['cheque_photo_path']) : '',
                        'notes' => $r['notes'] ?? '',
                        'source_module' => $r['source_module'],
                        'cleared_at' => $r['cleared_at'] ?? '',
                        'bus_label' => $r['bus_code'] ? ($r['bus_code'] . ' ' . $r['registration_no']) : 'General / Company',
                    ], JSON_HEX_APOS | JSON_HEX_QUOT);
                ?>
                    <tr>
                        <td class="excel-rownum"><?= $idx + 1 ?></td>
                        <td class="text-nowrap"><?= e($r['issue_date']) ?></td>
                        <td class="text-nowrap"><?= e($r['due_date'] ?: '—') ?></td>
                        <td class="fw-bold text-nowrap">#<?= e($r['cheque_number']) ?></td>
                        <td><?= e($r['bank_branch']) ?></td>
                        <td class="fw-semibold"><?= e($r['payee_name']) ?></td>
                        <td class="text-nowrap"><?= e($r['bus_code'] ? $r['bus_code'] : 'General') ?></td>
                        <td>
                            <div><?= e($r['purpose'] ?: '—') ?></div>
                            <span class="badge bg-light text-muted border" style="font-size:.64rem"><?= e(ucwords(str_replace('_', ' ', $r['source_module']))) ?></span>
                        </td>
                        <td class="text-end fw-bold text-nowrap"><?= e(format_money((float)$r['amount'])) ?></td>
                        <td class="text-center"><span class="badge <?= $stBadge ?>" style="font-size:.68rem"><?= strtoupper(e($r['cheque_status'])) ?></span></td>
                        <td class="text-center">
                            <?php if (!empty($r['cheque_photo_path'])): ?>
                                <a href="<?= e(url($r['cheque_photo_path'])) ?>" target="_blank" class="btn btn-sm btn-outline-info py-0 px-1" title="Open Photo"><i class="fa-solid fa-image"></i></a>
                            <?php else: ?>
                                <span class="text-muted small">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center text-nowrap">
                            <button type="button" class="btn btn-sm btn-outline-primary py-0 px-1 btn-chq-view" data-chq='<?= $rJson ?>' title="View Details"><i class="fa-solid fa-eye"></i></button>
                            <?php if ($canManage): ?>
                                <button type="button" class="btn btn-sm btn-outline-warning py-0 px-1 btn-chq-edit" data-chq='<?= $rJson ?>' title="Edit"><i class="fa-solid fa-pen"></i></button>
                                <?php if (in_array($r['cheque_status'], ['issued', 'pending'], true)): ?>
                                    <form method="post" class="d-inline" onsubmit="return confirm('Mark Cheque #<?= e($r['cheque_number']) ?> as CLEARED and sync to Bank Ledger?')">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="mark_cleared">
                                        <input type="hidden" name="cheque_id" value="<?= (int)$r['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-success py-0 px-1" title="Mark Cleared"><i class="fa-solid fa-check"></i></button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($r['cheque_status'] !== 'cleared' || is_super_admin()): ?>
                                    <form method="post" class="d-inline" onsubmit="return confirm('Delete Cheque #<?= e($r['cheque_number']) ?>?')">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="cheque_id" value="<?= (int)$r['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-1" title="Delete"><i class="fa-solid fa-trash"></i></button>
                                    </form>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
            <?php if ($rows): ?>
            <tfoot>
                <tr>
                    <td colspan="8" class="text-end">GRAND TOTAL (<?= count($rows) ?> CHEQUES)</td>
                    <td class="text-end">LKR <?= e(format_money($kpiVal)) ?></td>
                    <td colspan="3" class="small">Cleared: <?= e(format_money($kpiCleared)) ?> | Pending: <?= e(format_money($kpiPending)) ?></td>
                </tr>
            </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<!-- ADD / EDIT CHEQUE MODAL -->
<div class="modal fade" id="chqModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="post" enctype="multipart/form-data" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="cheque_id" id="chqId" value="0">
            <input type="hidden" name="return_view" value="<?= e($view) ?>">
            <div class="modal-header bg-dark text-white">
                <h6 class="modal-title fw-bold" id="chqModalTitle"><i class="fa-solid fa-money-check-dollar text-warning me-2"></i>Add Cheque Payment</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body row g-3">
                <div class="col-md-4">
                    <label class="form-label small fw-bold">Cheque Number *</label>
                    <input type="text" name="cheque_number" id="chqNo" class="form-control" required placeholder="e.g. 458921">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold">Issue Date *</label>
                    <input type="date" name="issue_date" id="chqIssue" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold">Due / Post-Date</label>
                    <input type="date" name="due_date" id="chqDue" class="form-control">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-bold">Select Vendor (Optional Auto-Fill)</label>
                    <select name="vendor_id" id="chqVendor" class="form-select">
                        <option value="">-- Select Vendor --</option>
                        <?php foreach ($vendors as $v): ?>
                            <option value="<?= (int)$v['id'] ?>" data-name="<?= e($v['vendor_name']) ?>"><?= e($v['vendor_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-bold">Payee / Given To *</label>
                    <input type="text" name="payee_name" id="chqPayee" class="form-control" required placeholder="Shop / Supplier / Person Name">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-bold">Company Bank Account</label>
                    <select name="bank_account_id" id="chqBankAcc" class="form-select">
                        <option value="">-- Select Bank Account --</option>
                        <?php foreach ($bankAccounts as $ba): ?>
                            <option value="<?= (int)$ba['id'] ?>" data-label="<?= e($ba['bank_name'] . ' – ' . $ba['branch']) ?>"><?= e($ba['bank_name'] . ' (' . $ba['account_number'] . ')') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-bold">Bank / Branch *</label>
                    <input type="text" name="bank_branch" id="chqBankBr" class="form-control" required placeholder="e.g. BOC – Dehiattakandiya">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold">Amount (LKR) *</label>
                    <input type="text" name="amount" id="chqAmount" class="form-control money-input fw-bold text-end" required placeholder="0.00">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold">Vehicle / Bus</label>
                    <select name="bus_id" id="chqBus" class="form-select">
                        <option value="">General / Company</option>
                        <?php foreach ($buses as $b): ?>
                            <option value="<?= (int)$b['id'] ?>"><?= e($b['bus_code'] . ' – ' . $b['registration_no']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold">Cheque Status *</label>
                    <select name="cheque_status" id="chqStatus" class="form-select">
                        <option value="issued">Issued</option>
                        <option value="pending">Pending</option>
                        <option value="cleared">Cleared (Sync Bank Ledger)</option>
                        <option value="bounced">Bounced</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-bold">Purpose / Description</label>
                    <input type="text" name="purpose" id="chqPurpose" class="form-control" placeholder="e.g. Tyre Retread, Engine Oil, Liner Replacement">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-bold">Cheque Photo / Scan (JPG, PNG, PDF)</label>
                    <input type="file" name="cheque_photo" class="form-control" accept="image/*,.pdf">
                </div>
                <div class="col-12">
                    <label class="form-label small fw-bold">Notes</label>
                    <input type="text" name="notes" id="chqNotes" class="form-control" placeholder="Optional remarks">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary fw-bold"><i class="fa-solid fa-save me-1"></i>Save Cheque</button>
            </div>
        </form>
    </div>
</div>

<!-- VIEW CHEQUE DETAILS MODAL -->
<div class="modal fade" id="chqViewModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h6 class="modal-title fw-bold" id="cvTitle">Cheque Details</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="cvBody"></div>
        </div>
    </div>
</div>

<script>
(() => {
    const resetForm = () => {
        document.getElementById('chqModalTitle').innerHTML = '<i class="fa-solid fa-money-check-dollar text-warning me-2"></i>Add Cheque Payment';
        document.getElementById('chqId').value = '0';
        document.getElementById('chqNo').value = '';
        document.getElementById('chqIssue').value = '<?= date('Y-m-d') ?>';
        document.getElementById('chqDue').value = '';
        document.getElementById('chqVendor').value = '';
        document.getElementById('chqPayee').value = '';
        document.getElementById('chqBankAcc').value = '';
        document.getElementById('chqBankBr').value = '';
        document.getElementById('chqAmount').value = '';
        document.getElementById('chqBus').value = '';
        document.getElementById('chqStatus').value = 'issued';
        document.getElementById('chqPurpose').value = '';
        document.getElementById('chqNotes').value = '';
    };
    document.getElementById('btnAddCheque')?.addEventListener('click', resetForm);
    document.getElementById('chqVendor')?.addEventListener('change', e => {
        const opt = e.target.selectedOptions[0];
        if (opt && opt.dataset.name && !document.getElementById('chqPayee').value) {
            document.getElementById('chqPayee').value = opt.dataset.name;
        }
    });
    document.getElementById('chqBankAcc')?.addEventListener('change', e => {
        const opt = e.target.selectedOptions[0];
        if (opt && opt.dataset.label) document.getElementById('chqBankBr').value = opt.dataset.label;
    });
    document.querySelectorAll('.btn-chq-edit').forEach(btn => {
        btn.addEventListener('click', () => {
            const c = JSON.parse(btn.dataset.chq);
            document.getElementById('chqModalTitle').innerHTML = '<i class="fa-solid fa-pen text-warning me-2"></i>Edit Cheque #' + c.cheque_number;
            document.getElementById('chqId').value = c.id;
            document.getElementById('chqNo').value = c.cheque_number;
            document.getElementById('chqIssue').value = c.issue_date;
            document.getElementById('chqDue').value = c.due_date || '';
            document.getElementById('chqVendor').value = c.vendor_id || '';
            document.getElementById('chqPayee').value = c.payee_name;
            document.getElementById('chqBankAcc').value = c.bank_account_id || '';
            document.getElementById('chqBankBr').value = c.bank_branch;
            document.getElementById('chqAmount').value = c.amount;
            document.getElementById('chqBus').value = c.bus_id || '';
            document.getElementById('chqStatus').value = c.cheque_status;
            document.getElementById('chqPurpose').value = c.purpose || '';
            document.getElementById('chqNotes').value = c.notes || '';
            bootstrap.Modal.getOrCreateInstance(document.getElementById('chqModal')).show();
        });
    });
    document.querySelectorAll('.btn-chq-view').forEach(btn => {
        btn.addEventListener('click', () => {
            const c = JSON.parse(btn.dataset.chq);
            document.getElementById('cvTitle').textContent = 'Cheque #' + c.cheque_number + ' — ' + c.payee_name;
            const photoHtml = c.cheque_photo_path
                ? `<div class="mt-3 text-center"><a href="${c.cheque_photo_path}" target="_blank"><img src="${c.cheque_photo_path}" class="img-fluid rounded border shadow-sm" style="max-height:320px" alt="Cheque Photo"></a></div>`
                : '<div class="mt-3 p-3 text-center bg-light rounded text-muted small">No cheque photo attached.</div>';
            document.getElementById('cvBody').innerHTML = `
                <div class="row g-2 small">
                    <div class="col-md-4"><strong>Cheque No:</strong> #${c.cheque_number}</div>
                    <div class="col-md-4"><strong>Issue Date:</strong> ${c.issue_date}</div>
                    <div class="col-md-4"><strong>Due Date:</strong> ${c.due_date || '—'}</div>
                    <div class="col-md-6"><strong>Payee:</strong> ${c.payee_name}</div>
                    <div class="col-md-6"><strong>Bank / Branch:</strong> ${c.bank_branch}</div>
                    <div class="col-md-4"><strong>Vehicle:</strong> ${c.bus_label}</div>
                    <div class="col-md-4"><strong>Amount:</strong> <span class="text-primary fw-bold">LKR ${c.amount}</span></div>
                    <div class="col-md-4"><strong>Status:</strong> <span class="badge bg-dark text-uppercase">${c.cheque_status}</span></div>
                    <div class="col-md-6"><strong>Purpose:</strong> ${c.purpose || '—'}</div>
                    <div class="col-md-6"><strong>Source:</strong> ${c.source_module}</div>
                    <div class="col-12"><strong>Notes:</strong> ${c.notes || '—'}</div>
                    ${c.cleared_at ? `<div class="col-12 text-success"><strong>Cleared At:</strong> ${c.cleared_at}</div>` : ''}
                </div>${photoHtml}`;
            bootstrap.Modal.getOrCreateInstance(document.getElementById('chqViewModal')).show();
        });
    });
})();
</script>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
