<?php
/**
 * JCC.LK - Monthly 1–31 Daily Income & Expense Register (Excel Format + Landscape PDF + CSV)
 * Matches the exact spreadsheet layout requested:
 * Date | Bus | Driver | Conductor | Up | Down | Collection | Fuel | Garage/Repair | Runner/Fees |
 * Parking/Term | Food/Meal | Driver Exp | Conductor Exp | Log Sheet | Other | Special Note |
 * Total Income | Total Expenses | Net Profit
 * Automatically highlights Non-Operating days ("BUS NOT RUNNING") in soft coral/peach!
 */
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('reports.view');

$pdo = db();
$buses = BusModel::allBuses(false);
$month = trim((string)($_GET['month'] ?? date('Y-m')));
if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
    $month = date('Y-m');
}
$busId = !empty($_GET['bus_id']) ? (int)$_GET['bus_id'] : (int)($buses[0]['id'] ?? 1);
$selectedBus = null;
foreach ($buses as $b) {
    if ((int)$b['id'] === $busId) { $selectedBus = $b; break; }
}
$isAllBuses = (($_GET['bus_id'] ?? '') === 'all');
$daysInMonth = (int)date('t', strtotime($month . '-01'));
$monthStart = $month . '-01';
$monthEnd = sprintf('%s-%02d', $month, $daysInMonth);
$monthTitle = strtoupper(date('F Y', strtotime($monthStart)));
$busTitle = $isAllBuses ? 'ALL BUSES' : trim((string)preg_replace('/^EP\s*[–-]\s*/iu', '', (string)($selectedBus['registration_no'] ?? ('BUS-' . $busId))));

// Fetch real daily operations for this month & bus (excluding soft-deleted rows)
$opWhere = 'o.operation_date BETWEEN ? AND ? AND (o.is_deleted = 0 OR o.is_deleted IS NULL)';
$opParams = [$monthStart, $monthEnd];
if (!$isAllBuses) {
    $opWhere .= ' AND o.bus_id = ?';
    $opParams[] = $busId;
}
$opsByDate = [];
try {
    $st = $pdo->prepare(
        "SELECT o.*, b.bus_code, b.registration_no,
                d.full_name AS driver_name, c.full_name AS conductor_name
         FROM daily_operations o
         INNER JOIN buses b ON b.id = o.bus_id
         LEFT JOIN staff d ON d.id = o.driver_id
         LEFT JOIN staff c ON c.id = o.conductor_id
         WHERE $opWhere
         ORDER BY o.operation_date ASC, o.id ASC"
    );
    $st->execute($opParams);
    $opRows = $st->fetchAll();
} catch (Throwable $e) {
    // Fallback if is_deleted migration hasn't been imported yet
    $opWhereFb = 'o.operation_date BETWEEN ? AND ?' . (!$isAllBuses ? ' AND o.bus_id = ?' : '');
    $st = $pdo->prepare(
        "SELECT o.*, b.bus_code, b.registration_no,
                d.full_name AS driver_name, c.full_name AS conductor_name
         FROM daily_operations o
         INNER JOIN buses b ON b.id = o.bus_id
         LEFT JOIN staff d ON d.id = o.driver_id
         LEFT JOIN staff c ON c.id = o.conductor_id
         WHERE $opWhereFb
         ORDER BY o.operation_date ASC, o.id ASC"
    );
    $st->execute($opParams);
    $opRows = $st->fetchAll();
}

// Preload additional expenses (`operation_expenses`) per operation
$extraExpByOp = [];
if ($opRows) {
    $oids = array_map(static fn($r) => (int)$r['id'], $opRows);
    $ph = implode(',', array_fill(0, count($oids), '?'));
    try {
        $eq = $pdo->prepare("SELECT operation_id, COALESCE(SUM(amount),0) AS tot, GROUP_CONCAT(CONCAT(description,' ',amount) SEPARATOR '; ') AS notes FROM operation_expenses WHERE operation_id IN ($ph) GROUP BY operation_id");
        $eq->execute($oids);
        foreach ($eq->fetchAll() as $er) {
            $extraExpByOp[(int)$er['operation_id']] = ['tot' => (float)$er['tot'], 'notes' => (string)$er['notes']];
        }
    } catch (Throwable $e) {}
}

foreach ($opRows as $o) {
    $opsByDate[(string)$o['operation_date']][] = $o;
}

// Also pull Non-Operating Maintenance expenses on each day so "BUS NOT RUNNING" days still show real repair costs!
$nonOpByDate = [];
try {
    $nw = 'expense_date BETWEEN ? AND ?' . (!$isAllBuses ? ' AND bus_id = ?' : '');
    $nq = $pdo->prepare("SELECT expense_date, COALESCE(SUM(amount),0) AS amt, GROUP_CONCAT(sub_category SEPARATOR ', ') AS cats FROM maintenance_expenses WHERE $nw GROUP BY expense_date");
    $nq->execute($opParams);
    foreach ($nq->fetchAll() as $nr) {
        $nonOpByDate[(string)$nr['expense_date']] = ['amt' => (float)$nr['amt'], 'cats' => (string)$nr['cats']];
    }
} catch (Throwable $e) {}

// Build complete 1..31 Day rows
$dayRows = [];
$totals = [
    'up' => 0.0, 'down' => 0.0, 'collection' => 0.0, 'fuel' => 0.0, 'garage' => 0.0,
    'runner' => 0.0, 'parking' => 0.0, 'food' => 0.0, 'driver' => 0.0, 'conductor' => 0.0,
    'logsheet' => 0.0, 'other' => 0.0, 'income' => 0.0, 'expense' => 0.0, 'profit' => 0.0,
];

for ($d = 1; $d <= $daysInMonth; $d++) {
    $dateStr = sprintf('%s-%02d', $month, $d);
    $dateDisp = date('n/j/Y', strtotime($dateStr));
    $dayOps = $opsByDate[$dateStr] ?? [];
    $nonOp = $nonOpByDate[$dateStr] ?? ['amt' => 0.0, 'cats' => ''];

    if (!$dayOps) {
        $gAmt = $nonOp['amt'];
        $note = $gAmt > 0 ? ('BUS NOT RUNNING – ' . $nonOp['cats']) : 'BUS NOT RUNNING – Non-Operating Day';
        $row = [
            'date_disp' => $dateDisp, 'date_iso' => $dateStr, 'bus' => $busTitle,
            'driver' => '—', 'conductor' => '—',
            'up' => 0.0, 'down' => 0.0, 'collection' => 0.0, 'fuel' => 0.0, 'garage' => $gAmt,
            'runner' => 0.0, 'parking' => 0.0, 'food' => 0.0, 'driver_exp' => 0.0, 'conductor_exp' => 0.0,
            'logsheet' => 0.0, 'other' => 0.0, 'note' => $note,
            'income' => 0.0, 'expense' => $gAmt, 'profit' => -$gAmt,
            'non_op' => true,
        ];
        $dayRows[] = $row;
        $totals['garage'] += $gAmt;
        $totals['expense'] += $gAmt;
        $totals['profit'] -= $gAmt;
        continue;
    }

    $up = 0.0; $dn = 0.0; $col = 0.0; $fuel = 0.0; $gar = $nonOp['amt'];
    $run = 0.0; $park = 0.0; $food = 0.0; $drvE = 0.0; $cndE = 0.0;
    $logE = 0.0; $othE = 0.0; $inc = 0.0; $exp = $nonOp['amt'];
    $driversSet = []; $condsSet = []; $busesSet = []; $notesSet = [];
    if ($nonOp['cats'] !== '') $notesSet[] = 'Non-Op: ' . $nonOp['cats'];

    foreach ($dayOps as $o) {
        $oid = (int)$o['id'];
        $tUp = (float)($o['ticket_income_up'] ?? 0);
        $tDn = (float)($o['ticket_income_down'] ?? 0);
        if ($tUp == 0.0 && $tDn == 0.0 && (float)$o['ticket_income'] > 0) {
            $tUp = (float)$o['ticket_income'];
        }
        $extra = $extraExpByOp[$oid]['tot'] ?? 0.0;
        $up   += $tUp;
        $dn   += $tDn;
        $col  += (float)($o['other_income'] ?? 0);
        $fuel += (float)($o['fuel_expense'] ?? 0);
        $gar  += (float)($o['maintenance_expense'] ?? 0);
        $run  += (float)($o['runner_fee'] ?? 0);
        $park += (float)($o['terminal_fee'] ?? 0);
        $food += (float)($o['foods_expense'] ?? 0);
        $drvE += (float)($o['driver_expense'] ?? 0);
        $cndE += (float)($o['conductor_expense'] ?? 0);
        $logE += (float)($o['log_sheet_fee'] ?? 0);
        $othE += (float)($o['other_expense'] ?? 0) + $extra;
        $inc  += (float)($o['total_income'] ?? 0);
        $exp  += (float)($o['total_expense'] ?? 0);
        if (!empty($o['driver_name'])) $driversSet[$o['driver_name']] = true;
        if (!empty($o['conductor_name'])) $condsSet[$o['conductor_name']] = true;
        $busesSet[trim((string)preg_replace('/^EP\s*[–-]\s*/iu', '', (string)$o['registration_no']))] = true;
        if (!empty($o['notes'])) $notesSet[] = trim((string)$o['notes']);
        if (!empty($extraExpByOp[$oid]['notes'])) $notesSet[] = $extraExpByOp[$oid]['notes'];
    }
    $prof = $inc - $exp;
    $dayRows[] = [
        'date_disp' => $dateDisp, 'date_iso' => $dateStr,
        'bus' => implode(', ', array_keys($busesSet)) ?: $busTitle,
        'driver' => implode(' / ', array_keys($driversSet)) ?: '—',
        'conductor' => implode(' / ', array_keys($condsSet)) ?: '—',
        'up' => $up, 'down' => $dn, 'collection' => $col, 'fuel' => $fuel, 'garage' => $gar,
        'runner' => $run, 'parking' => $park, 'food' => $food, 'driver_exp' => $drvE, 'conductor_exp' => $cndE,
        'logsheet' => $logE, 'other' => $othE, 'note' => implode(' | ', array_unique($notesSet)),
        'income' => $inc, 'expense' => $exp, 'profit' => $prof,
        'non_op' => false,
    ];
    $totals['up'] += $up; $totals['down'] += $dn; $totals['collection'] += $col;
    $totals['fuel'] += $fuel; $totals['garage'] += $gar; $totals['runner'] += $run;
    $totals['parking'] += $park; $totals['food'] += $food; $totals['driver'] += $drvE;
    $totals['conductor'] += $cndE; $totals['logsheet'] += $logE; $totals['other'] += $othE;
    $totals['income'] += $inc; $totals['expense'] += $exp; $totals['profit'] += $prof;
}

// Excel / CSV Export
$export = strtolower(trim((string)($_GET['export'] ?? '')));
if ($export === 'csv') {
    $fname = 'JCC_Daily_Register_' . preg_replace('/[^A-Za-z0-9]/', '', $busTitle) . '_' . $month . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $fname . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, [COMPANY_NAME]);
    fputcsv($out, ["$busTitle | $monthTitle | DAILY INCOME & EXPENSE REGISTER"]);
    fputcsv($out, ['Date', 'Date (YYYY-MM-DD)', 'Bus No', 'Driver Name', 'Conductor Name', 'Up (Rs.)', 'Down (Rs.)', 'Collection (Rs.)', 'Fuel (Rs.)', 'Garage / Repair (Rs.)', 'Runner / Fees (Rs.)', 'Parking Fees (Rs.)', 'Food / Meal / Tea (Rs.)', 'Driver Exp (Rs.)', 'Conductor Exp (Rs.)', 'Log Sheet (Rs.)', 'Other Amount (Rs.)', 'Special Note', 'Total Income (Rs.)', 'Total Expenses (Rs.)', 'Net Profit (Rs.)']);
    foreach ($dayRows as $r) {
        fputcsv($out, [
            $r['date_disp'], $r['date_iso'], $r['bus'], $r['driver'], $r['conductor'],
            number_format($r['up'], 2, '.', ''), number_format($r['down'], 2, '.', ''), number_format($r['collection'], 2, '.', ''),
            number_format($r['fuel'], 2, '.', ''), number_format($r['garage'], 2, '.', ''), number_format($r['runner'], 2, '.', ''),
            number_format($r['parking'], 2, '.', ''), number_format($r['food'], 2, '.', ''), number_format($r['driver_exp'], 2, '.', ''),
            number_format($r['conductor_exp'], 2, '.', ''), number_format($r['logsheet'], 2, '.', ''), number_format($r['other'], 2, '.', ''),
            $r['note'], number_format($r['income'], 2, '.', ''), number_format($r['expense'], 2, '.', ''), number_format($r['profit'], 2, '.', ''),
        ]);
    }
    fputcsv($out, [
        "$monthTitle TOTAL", '', '', '', '',
        number_format($totals['up'], 2, '.', ''), number_format($totals['down'], 2, '.', ''), number_format($totals['collection'], 2, '.', ''),
        number_format($totals['fuel'], 2, '.', ''), number_format($totals['garage'], 2, '.', ''), number_format($totals['runner'], 2, '.', ''),
        number_format($totals['parking'], 2, '.', ''), number_format($totals['food'], 2, '.', ''), number_format($totals['driver'], 2, '.', ''),
        number_format($totals['conductor'], 2, '.', ''), number_format($totals['logsheet'], 2, '.', ''), number_format($totals['other'], 2, '.', ''),
        '', number_format($totals['income'], 2, '.', ''), number_format($totals['expense'], 2, '.', ''), number_format($totals['profit'], 2, '.', ''),
    ]);
    fclose($out);
    exit;
}

$isPrint = ($export === 'print');
$pageTitle = 'Monthly Daily Income & Expense Register';
$extraHead = '<style>
.reg-banner { background: #0B3B4F; color: #FFFFFF; text-align: center; padding: .65rem 1rem; border-bottom: 2px solid #38BDF8; }
.reg-banner h5 { margin: 0; font-weight: 800; letter-spacing: .5px; font-size: 1rem; }
.reg-banner small { color: #BAE6FD; font-size: .74rem; letter-spacing: .4px; }
.reg-wrap { overflow-x: auto; border: 1px solid #94A3B8; border-radius: 10px; background: #fff; }
.reg-tbl { width: 100%; border-collapse: collapse; font-size: .73rem; font-variant-numeric: tabular-nums; }
.reg-tbl th, .reg-tbl td { border: 1px solid #CBD5E1; padding: .34rem .42rem; white-space: nowrap; vertical-align: middle; }
.reg-tbl thead th { background: #0F4C64; color: #FFFFFF; font-weight: 700; text-align: center; position: sticky; top: 0; z-index: 2; }
.reg-tbl tbody tr:nth-child(even):not(.is-nonop) { background: #F8FAFC; }
.reg-tbl tbody tr:hover:not(.is-nonop) { background: #EFF6FF; }
.reg-tbl tbody tr.is-nonop td { background: #FDE8E2 !important; color: #B91C1C !important; font-weight: 600; }
.reg-tbl td.num { text-align: right; }
.reg-tbl td.note-cell { white-space: normal; min-width: 140px; max-width: 220px; font-size: .7rem; }
.reg-tbl tfoot td { background: #072A38; color: #FFFFFF; font-weight: 800; font-size: .75rem; border-color: #0F4C64; }
.reg-tbl tfoot td.tot-prof { color: #38BDF8; }
html[data-theme="dark"] .reg-wrap { background: #0E1420; border-color: #243044; }
html[data-theme="dark"] .reg-tbl th, html[data-theme="dark"] .reg-tbl td { border-color: #243044; color: #E2E8F0; }
html[data-theme="dark"] .reg-tbl tbody tr:nth-child(even):not(.is-nonop) { background: #121A2A; }
html[data-theme="dark"] .reg-tbl tbody tr.is-nonop td { background: rgba(185,28,28,.22) !important; color: #FCA5A5 !important; }
@media print {
    @page { size: A4 landscape; margin: 6mm; }
    .erp-sidebar, .erp-topbar, .reg-controls { display: none !important; }
    .erp-main, .erp-content { margin: 0 !important; padding: 0 !important; }
    .reg-wrap { border: 0; overflow: visible; }
    .reg-tbl { font-size: 6.2px; }
    .reg-tbl th, .reg-tbl td { padding: 2px 3px; }
}
</style>';

if ($isPrint) {
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>' . e($busTitle . ' - ' . $monthTitle) . '</title>' . $extraHead . '</head><body onload="window.print()" style="margin:0;background:#fff">';
} else {
    require dirname(__DIR__) . '/includes/header.php';
}
$qs = http_build_query(['month' => $month, 'bus_id' => $isAllBuses ? 'all' : $busId]);
?>
<?php if (!$isPrint): ?>
<div class="erp-panel mb-3 reg-controls">
    <div class="erp-panel-body py-2 d-flex flex-wrap justify-content-between align-items-end gap-2">
        <form method="get" class="d-flex flex-wrap align-items-end gap-2">
            <div>
                <label class="form-label small fw-bold mb-1">Month</label>
                <input type="month" name="month" class="form-control form-control-sm" value="<?= e($month) ?>">
            </div>
            <div>
                <label class="form-label small fw-bold mb-1">Bus / Vehicle</label>
                <select name="bus_id" class="form-select form-select-sm">
                    <option value="all" <?= $isAllBuses ? 'selected' : '' ?>>All Buses Combined</option>
                    <?php foreach ($buses as $b): ?>
                        <option value="<?= (int)$b['id'] ?>" <?= (!$isAllBuses && $busId === (int)$b['id']) ? 'selected' : '' ?>><?= e($b['bus_code'] . ' – ' . $b['registration_no']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-sm btn-primary fw-bold"><i class="fa-solid fa-filter me-1"></i>Load Register</button>
        </form>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= e(url('admin/reports/monthly-register.php?' . $qs . '&export=csv')) ?>" class="btn btn-sm btn-success fw-semibold"><i class="fa-solid fa-file-excel me-1"></i>Export Excel / CSV</a>
            <a href="<?= e(url('admin/reports/monthly-register.php?' . $qs . '&export=print')) ?>" target="_blank" class="btn btn-sm btn-danger fw-semibold"><i class="fa-solid fa-file-pdf me-1"></i>Print / Save PDF</a>
            <a href="<?= e(url('admin/reports/index.php?report=monthly_pnl')) ?>" class="btn btn-sm btn-outline-secondary">Monthly P&amp;L</a>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="reg-wrap">
    <div class="reg-banner">
        <h5><?= e(COMPANY_NAME) ?></h5>
        <small><?= e($busTitle) ?> &nbsp;|&nbsp; <?= e($monthTitle) ?> &nbsp;|&nbsp; DAILY INCOME &amp; EXPENSE REGISTER (1–<?= $daysInMonth ?> DAYS)</small>
    </div>
    <table class="reg-tbl">
        <thead>
            <tr>
                <th>Date</th>
                <th>YYYY-MM-DD</th>
                <th>Bus No</th>
                <th>Driver Name</th>
                <th>Conductor Name</th>
                <th>Up (Rs.)</th>
                <th>Down (Rs.)</th>
                <th>Collection (Rs.)</th>
                <th>Fuel (Rs.)</th>
                <th>Garage / Repair</th>
                <th>Runner / Fees</th>
                <th>Parking Fees</th>
                <th>Food / Meal / Tea</th>
                <th>Driver Exp</th>
                <th>Conductor Exp</th>
                <th>Log Sheet</th>
                <th>Other Amt</th>
                <th>Special Note</th>
                <th>Total Income</th>
                <th>Total Expenses</th>
                <th>Net Profit</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($dayRows as $r): ?>
                <tr class="<?= $r['non_op'] ? 'is-nonop' : '' ?>">
                    <td><?= e($r['date_disp']) ?></td>
                    <td><?= e($r['date_iso']) ?></td>
                    <td class="fw-semibold"><?= e($r['bus']) ?></td>
                    <td><?= e($r['driver']) ?></td>
                    <td><?= e($r['conductor']) ?></td>
                    <td class="num"><?= e(format_money($r['up'])) ?></td>
                    <td class="num"><?= e(format_money($r['down'])) ?></td>
                    <td class="num"><?= e(format_money($r['collection'])) ?></td>
                    <td class="num"><?= e(format_money($r['fuel'])) ?></td>
                    <td class="num"><?= e(format_money($r['garage'])) ?></td>
                    <td class="num"><?= e(format_money($r['runner'])) ?></td>
                    <td class="num"><?= e(format_money($r['parking'])) ?></td>
                    <td class="num"><?= e(format_money($r['food'])) ?></td>
                    <td class="num"><?= e(format_money($r['driver_exp'])) ?></td>
                    <td class="num"><?= e(format_money($r['conductor_exp'])) ?></td>
                    <td class="num"><?= e(format_money($r['logsheet'])) ?></td>
                    <td class="num"><?= e(format_money($r['other'])) ?></td>
                    <td class="note-cell"><?= e($r['note']) ?></td>
                    <td class="num fw-bold"><?= e(format_money($r['income'])) ?></td>
                    <td class="num fw-bold"><?= e(format_money($r['expense'])) ?></td>
                    <td class="num fw-bold <?= $r['profit'] >= 0 ? 'text-primary' : 'text-danger' ?>"><?= e(format_money($r['profit'])) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="5"><?= e($monthTitle) ?> TOTAL</td>
                <td class="num"><?= e(format_money($totals['up'])) ?></td>
                <td class="num"><?= e(format_money($totals['down'])) ?></td>
                <td class="num"><?= e(format_money($totals['collection'])) ?></td>
                <td class="num"><?= e(format_money($totals['fuel'])) ?></td>
                <td class="num"><?= e(format_money($totals['garage'])) ?></td>
                <td class="num"><?= e(format_money($totals['runner'])) ?></td>
                <td class="num"><?= e(format_money($totals['parking'])) ?></td>
                <td class="num"><?= e(format_money($totals['food'])) ?></td>
                <td class="num"><?= e(format_money($totals['driver'])) ?></td>
                <td class="num"><?= e(format_money($totals['conductor'])) ?></td>
                <td class="num"><?= e(format_money($totals['logsheet'])) ?></td>
                <td class="num"><?= e(format_money($totals['other'])) ?></td>
                <td></td>
                <td class="num"><?= e(format_money($totals['income'])) ?></td>
                <td class="num"><?= e(format_money($totals['expense'])) ?></td>
                <td class="num tot-prof"><?= e(format_money($totals['profit'])) ?></td>
            </tr>
        </tfoot>
    </table>
</div>
<?php
if ($isPrint) {
    echo '</body></html>';
} else {
    require dirname(__DIR__) . '/includes/footer.php';
}
