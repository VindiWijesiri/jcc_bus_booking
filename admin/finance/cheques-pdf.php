<?php
/**
 * JCC.LK - Cheque Payment Manager A4 Landscape PDF Report
 * Contains BOTH:
 *  1. Complete 1–31 Days Horizontal Excel Matrix (by Vehicle / Payee / Bank) + Daily Totals
 *  2. Full Cheque Payment Register Table below + Grand Totals + Signatures
 */
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('finance.view');

$pdo = db();
$month     = trim((string)($_GET['month'] ?? date('Y-m')));
if (!preg_match('/^\d{4}-\d{2}$/', $month)) $month = date('Y-m');
$daysInMonth = (int)date('t', strtotime($month . '-01'));
$startDate = trim((string)($_GET['start_date'] ?? ''));
$endDate   = trim((string)($_GET['end_date'] ?? ''));
$busFilter = trim((string)($_GET['bus_id'] ?? ''));
$venFilter = trim((string)($_GET['vendor_id'] ?? ''));
$stFilter  = trim((string)($_GET['status'] ?? ''));
$srcFilter = trim((string)($_GET['source'] ?? ''));
$search    = trim((string)($_GET['q'] ?? ''));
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

$st = $pdo->prepare(
    'SELECT c.*, b.bus_code, b.registration_no
     FROM cheque_payments c
     LEFT JOIN buses b ON b.id = c.bus_id'
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
    . ' ORDER BY c.issue_date ASC, c.id ASC'
);
$st->execute($params);
$rows = $st->fetchAll();

$totVal = 0.0; $totClr = 0.0; $totPen = 0.0; $totBnc = 0.0;
$matrix = [];
$dailyTot = array_fill(1, $daysInMonth, 0.0);

foreach ($rows as $r) {
    $amt = (float)$r['amount'];
    $totVal += $amt;
    if ($r['cheque_status'] === 'cleared') $totClr += $amt;
    elseif (in_array($r['cheque_status'], ['issued', 'pending'], true)) $totPen += $amt;
    else $totBnc += $amt;

    if ($groupBy === 'payee') $gk = $r['payee_name'];
    elseif ($groupBy === 'bank') $gk = $r['bank_branch'];
    else $gk = $r['bus_code'] ? ($r['bus_code'] . ' ' . trim((string)preg_replace('/^EP\s*[–-]\s*/iu', '', (string)$r['registration_no']))) : 'General';

    if (!isset($matrix[$gk])) {
        $matrix[$gk] = ['label' => $gk, 'days' => array_fill(1, $daysInMonth, 0.0), 'total' => 0.0];
    }
    $dn = (int)date('j', strtotime((string)$r['issue_date']));
    if (substr((string)$r['issue_date'], 0, 7) === $month && $dn >= 1 && $dn <= $daysInMonth) {
        $matrix[$gk]['days'][$dn] += $amt;
        $matrix[$gk]['total'] += $amt;
        $dailyTot[$dn] += $amt;
    }
}
ksort($matrix);
audit_log('export_cheque_pdf', 'cheques', null, null, ['month' => $month, 'rows' => count($rows)]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Cheque Payment Report – <?= e(date('F Y', strtotime($month . '-01'))) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700;800&family=Noto+Sans+Sinhala:wght@400;600;700&display=swap" rel="stylesheet">
<style>
@page { size: A4 landscape; margin: 8mm; }
* { box-sizing: border-box; }
body { font-family: 'Inter', 'Noto Sans Sinhala', sans-serif; margin: 0; color: #0F172A; background: #E2E8F0; font-size: 9.5px; }
.sheet { width: 281mm; min-height: 190mm; margin: 12px auto; background: #fff; padding: 10mm; box-shadow: 0 8px 30px rgba(0,0,0,.15); }
.hdr { display: flex; justify-content: space-between; align-items: center; border-bottom: 3px solid #D4A017; padding-bottom: 8px; margin-bottom: 10px; background: linear-gradient(135deg, #071528, #0B2447); color: #fff; padding: 10px 14px; border-radius: 6px; }
.hdr h1 { margin: 0; font-size: 15px; letter-spacing: .4px; color: #F5C542; }
.hdr small { color: #CBD5E1; font-size: 9px; }
.kpis { display: grid; grid-template-columns: repeat(5, 1fr); gap: 8px; margin-bottom: 10px; }
.kpi { border: 1px solid #CBD5E1; border-left: 4px solid #0B1F3A; border-radius: 4px; padding: 6px 8px; background: #F8FAFC; }
.kpi.g { border-left-color: #16A34A; } .kpi.y { border-left-color: #D4A017; } .kpi.r { border-left-color: #DC2626; }
.kpi small { display: block; font-size: 7.5px; text-transform: uppercase; color: #64748B; font-weight: 700; }
.kpi strong { font-size: 12px; color: #0B1F3A; }
.sec-t { font-size: 10px; font-weight: 800; color: #0B1F3A; text-transform: uppercase; letter-spacing: .5px; margin: 10px 0 4px; border-left: 4px solid #D4A017; padding-left: 6px; }
table { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-variant-numeric: tabular-nums; }
th, td { border: 1px solid #CBD5E1; padding: 3px 3px; }
.mx th { background: #0B1F3A; color: #fff; font-size: 7px; text-align: center; }
.mx th.sun { background: #7F1D1D; }
.mx td { font-size: 6.5px; text-align: right; }
.mx td.lbl { text-align: left; font-weight: 700; white-space: nowrap; background: #F1F5F9; font-size: 7px; }
.mx td.has { background: #ECFDF5; color: #065F46; font-weight: 700; }
.mx tfoot td { background: #0B1F3A; color: #F5C542; font-weight: 800; font-size: 6.5px; }
.reg th { background: #0B1F3A; color: #fff; font-size: 8px; text-align: left; }
.reg td { font-size: 8px; }
.reg tbody tr:nth-child(even) { background: #F8FAFC; }
.reg tfoot td { background: #0B1F3A; color: #F5C542; font-weight: 800; font-size: 8.5px; }
.st { font-size: 6.8px; font-weight: 700; padding: 1px 4px; border-radius: 3px; text-transform: uppercase; }
.st-cleared { background: #DCFCE7; color: #166534; }
.st-pending { background: #FEF3C7; color: #92400E; }
.st-issued  { background: #DBEAFE; color: #1E40AF; }
.st-bounced, .st-cancelled { background: #FEE2E2; color: #991B1B; }
.sigs { display: grid; grid-template-columns: repeat(3, 1fr); gap: 30px; margin-top: 22px; text-align: center; }
.sig-line { border-top: 1px solid #475569; padding-top: 4px; font-size: 8.5px; font-weight: 700; }
.noprint { text-align: center; padding: 10px; }
.noprint button { background: #0B1F3A; color: #F5C542; border: 0; padding: 8px 20px; border-radius: 6px; font-weight: 700; cursor: pointer; font-size: 12px; }
@media print {
    body { background: #fff; }
    .sheet { margin: 0; padding: 0; width: 100%; box-shadow: none; }
    .noprint { display: none; }
}
</style>
</head>
<body>
<div class="noprint">
    <button onclick="window.print()">Print / Save as PDF (A4 Landscape)</button>
</div>
<div class="sheet">
    <div class="hdr">
        <div>
            <h1><?= e(COMPANY_NAME) ?></h1>
            <small>Reg. PV 00284276 &bull; 367, Muruthagaspitiya, Dehiattakandiya, Sri Lanka &bull; Tel: <?= e(COMPANY_PHONE) ?></small>
        </div>
        <div style="text-align:right">
            <div style="font-size:13px;font-weight:800">CHEQUE PAYMENT REPORT (1–<?= $daysInMonth ?> DAYS)</div>
            <small>Period: <strong><?= e(date('F Y', strtotime($month . '-01'))) ?></strong> &bull; Generated: <?= date('d M Y H:i') ?></small>
        </div>
    </div>

    <div class="kpis">
        <div class="kpi"><small>Total Cheques</small><strong><?= count($rows) ?></strong></div>
        <div class="kpi"><small>Total Value</small><strong>LKR <?= e(format_money($totVal)) ?></strong></div>
        <div class="kpi g"><small>Cleared</small><strong>LKR <?= e(format_money($totClr)) ?></strong></div>
        <div class="kpi y"><small>Issued / Pending</small><strong>LKR <?= e(format_money($totPen)) ?></strong></div>
        <div class="kpi r"><small>Bounced / Cancelled</small><strong>LKR <?= e(format_money($totBnc)) ?></strong></div>
    </div>

    <!-- SECTION 1: 1–31 DAYS HORIZONTAL MATRIX -->
    <div class="sec-t">1. Monthly Cheque Distribution Matrix (Days 1–<?= $daysInMonth ?>, Grouped by <?= e(ucfirst($groupBy)) ?>)</div>
    <table class="mx">
        <thead>
            <tr>
                <th style="text-align:left;min-width:90px"><?= e(ucfirst($groupBy)) ?></th>
                <?php for ($d = 1; $d <= $daysInMonth; $d++):
                    $isSun = date('N', strtotime(sprintf('%s-%02d', $month, $d))) === '7';
                ?>
                    <th class="<?= $isSun ? 'sun' : '' ?>"><?= $d ?></th>
                <?php endfor; ?>
                <th style="min-width:56px">Total</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$matrix): ?>
                <tr><td colspan="<?= $daysInMonth + 2 ?>" style="text-align:center;padding:8px;color:#64748B">No cheque records for this month.</td></tr>
            <?php else: foreach ($matrix as $mr): ?>
                <tr>
                    <td class="lbl"><?= e($mr['label']) ?></td>
                    <?php for ($d = 1; $d <= $daysInMonth; $d++): ?>
                        <td class="<?= $mr['days'][$d] > 0 ? 'has' : '' ?>"><?= $mr['days'][$d] > 0 ? e(number_format($mr['days'][$d], 0)) : '' ?></td>
                    <?php endfor; ?>
                    <td style="font-weight:800;background:#F1F5F9"><?= e(number_format($mr['total'], 2)) ?></td>
                </tr>
            <?php endforeach; endif; ?>
        </tbody>
        <tfoot>
            <tr>
                <td style="text-align:left">DAILY TOTAL</td>
                <?php for ($d = 1; $d <= $daysInMonth; $d++): ?>
                    <td><?= $dailyTot[$d] > 0 ? e(number_format($dailyTot[$d], 0)) : '' ?></td>
                <?php endfor; ?>
                <td><?= e(number_format(array_sum($dailyTot), 2)) ?></td>
            </tr>
        </tfoot>
    </table>

    <!-- SECTION 2: ALL CHEQUE DATA BELOW -->
    <div class="sec-t">2. Complete Cheque Payment Ledger (All Records — <?= count($rows) ?> Entries)</div>
    <table class="reg">
        <thead>
            <tr>
                <th style="width:24px">#</th>
                <th style="width:68px">Issue Date</th>
                <th style="width:68px">Due Date</th>
                <th style="width:74px">Cheque No</th>
                <th>Bank / Branch</th>
                <th>Payee / Vendor</th>
                <th style="width:68px">Vehicle</th>
                <th>Purpose / Source</th>
                <th style="width:62px;text-align:center">Status</th>
                <th style="width:82px;text-align:right">Amount (LKR)</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="10" style="text-align:center;padding:12px;color:#64748B">No cheques matched the selected filters.</td></tr>
            <?php else: foreach ($rows as $i => $r): ?>
                <tr>
                    <td style="text-align:center"><?= $i + 1 ?></td>
                    <td><?= e($r['issue_date']) ?></td>
                    <td><?= e($r['due_date'] ?: '—') ?></td>
                    <td style="font-weight:700">#<?= e($r['cheque_number']) ?></td>
                    <td><?= e($r['bank_branch']) ?></td>
                    <td style="font-weight:600"><?= e($r['payee_name']) ?></td>
                    <td><?= e($r['bus_code'] ?: 'General') ?></td>
                    <td><?= e($r['purpose'] ?: ucwords(str_replace('_', ' ', $r['source_module']))) ?></td>
                    <td style="text-align:center"><span class="st st-<?= e($r['cheque_status']) ?>"><?= e($r['cheque_status']) ?></span></td>
                    <td style="text-align:right;font-weight:700"><?= e(format_money((float)$r['amount'])) ?></td>
                </tr>
            <?php endforeach; endif; ?>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="9" style="text-align:right">GRAND TOTAL (<?= count($rows) ?> CHEQUES)</td>
                <td style="text-align:right">LKR <?= e(format_money($totVal)) ?></td>
            </tr>
        </tfoot>
    </table>

    <div class="sigs">
        <div><div class="sig-line">Prepared By</div></div>
        <div><div class="sig-line">Checked By (Accounts)</div></div>
        <div><div class="sig-line">Authorized By — N.A.P.C.M. Jayathissa</div></div>
    </div>
</div>
</body>
</html>
