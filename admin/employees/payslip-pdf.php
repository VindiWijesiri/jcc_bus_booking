<?php
/**
 * JCC.LK - Printable A4 Portrait Pay Slip & Complete Attendance Checker PDF
 * Supports single employee (?staff_id=X&month=YYYY-MM) AND batch (?month=YYYY-MM&all=1).
 * Official Corporate Branding: JAYATHISSA LANKA ENTERPRISES (PVT) LTD.
 */
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('employees.view');

$pdo = db();
$month = (isset($_GET['month']) && preg_match('/^\d{4}-\d{2}$/', (string)$_GET['month']))
    ? (string)$_GET['month']
    : date('Y-m');
$monthStart  = $month . '-01';
$daysInMonth = (int)date('t', strtotime($monthStart));
$monthEnd    = $month . '-' . str_pad((string)$daysInMonth, 2, '0', STR_PAD_LEFT);
$staffId     = (!empty($_GET['staff_id']) && ctype_digit((string)$_GET['staff_id'])) ? (int)$_GET['staff_id'] : 0;
$batchAll    = (isset($_GET['all']) && $_GET['all'] === '1') || $staffId === 0;
$showAllDays = isset($_GET['all_days']) && $_GET['all_days'] === '1';

if ($staffId > 0) {
    $stQ = $pdo->prepare('SELECT * FROM staff WHERE id = ? LIMIT 1');
    $stQ->execute([$staffId]);
    $staffList = $stQ->fetchAll();
} else {
    $staffList = $pdo->query("SELECT * FROM staff WHERE employment_status='active' ORDER BY (staff_type IN ('driver','conductor')) DESC, full_name ASC")->fetchAll();
}

if (!$staffList) {
    die('No staff records found for the requested pay slip.');
}

// Graceful check if migration tables exist
$tablesReady = true;
try {
    $pdo->query('SELECT 1 FROM staff_attendance LIMIT 1');
    $pdo->query('SELECT 1 FROM staff_payslips LIMIT 1');
} catch (Throwable $e) {
    $tablesReady = false;
}

audit_log('export_payslip_pdf', 'staff_payslips', $staffId ?: null, null, ['month' => $month, 'batch' => $batchAll, 'count' => count($staffList)]);

function ps_pdf_weight(string $status): float
{
    return match ($status) {
        'present'  => 1.0,
        'half_day' => 0.5,
        default    => 0.0,
    };
}

$slipsData = [];
foreach ($staffList as $st) {
    $sid = (int)$st['id'];
    $ps  = null;
    $attRows = [];
    $attByDay = [];
    $counts = ['present' => 0, 'half_day' => 0, 'absent' => 0, 'leave' => 0, 'off' => 0];
    $liveDays = 0.0;
    $liveEarned = 0.0;

    if ($tablesReady) {
        $psQ = $pdo->prepare('SELECT ps.*, u.full_name AS verified_by_name FROM staff_payslips ps LEFT JOIN users u ON u.id = ps.verified_by WHERE ps.staff_id = ? AND ps.pay_month = ? LIMIT 1');
        $psQ->execute([$sid, $month]);
        $ps = $psQ->fetch() ?: null;

        $attQ = $pdo->prepare(
            'SELECT a.*, b.bus_code, b.registration_no
             FROM staff_attendance a
             LEFT JOIN buses b ON b.id = a.bus_id
             WHERE a.staff_id = ? AND a.work_date BETWEEN ? AND ?
             ORDER BY a.work_date ASC'
        );
        $attQ->execute([$sid, $monthStart, $monthEnd]);
        $attRows = $attQ->fetchAll();
        foreach ($attRows as $ar) {
            $dn = (int)date('j', strtotime((string)$ar['work_date']));
            $attByDay[$dn] = $ar;
            $sk = (string)$ar['status'];
            if (isset($counts[$sk])) $counts[$sk]++;
            $w = ps_pdf_weight($sk);
            $liveDays += $w;
            $liveEarned += round($w * (float)$ar['daily_rate'], 2);
        }
    }

    $advQ = $pdo->prepare(
        "SELECT a.*, o.operation_ref
         FROM staff_advances a
         LEFT JOIN daily_operations o ON o.id = a.operation_id
         WHERE a.staff_id = ? AND DATE_FORMAT(a.advance_date, '%Y-%m') = ?
         ORDER BY a.advance_date ASC, a.id ASC"
    );
    $advQ->execute([$sid, $month]);
    $advItems = $advQ->fetchAll();
    $advIssued = 0.0; $advRepaid = 0.0; $advOwed = 0.0;
    foreach ($advItems as $av) {
        $advIssued += (float)$av['amount'];
        $advRepaid += (float)$av['repaid_amount'];
        $advOwed   += max(0.0, (float)$av['amount'] - (float)$av['repaid_amount']);
    }

    $sMethod = $ps ? (string)$ps['salary_method'] : (($st['salary_method'] ?? 'monthly') === 'daily' ? 'daily' : 'monthly');
    $rate    = $ps ? (float)$ps['rate_amount'] : (float)($st['basic_salary'] ?? 0);
    $wDays   = $ps ? (float)$ps['working_days'] : $liveDays;
    $gross   = $ps ? (float)$ps['gross_salary'] : (($sMethod === 'daily') ? round($rate * $wDays, 2) : round($rate, 2));
    $allow   = $ps ? (float)$ps['allowances'] : 0.0;
    $bonus   = $ps ? (float)$ps['bonus'] : 0.0;
    $advTot  = $ps ? (float)$ps['total_advances'] : round($advOwed, 2);
    $othDed  = $ps ? (float)$ps['other_deductions'] : 0.0;
    $totEarn = round($gross + $allow + $bonus, 2);
    $totDed  = round($advTot + $othDed, 2);
    $net     = $ps ? (float)$ps['net_payable'] : round($totEarn - $totDed, 2);
    $payMeth = $ps ? strtoupper((string)$ps['payment_method']) : 'CASH';
    $payRef  = $ps ? (string)($ps['payment_ref'] ?? '') : '';
    $status  = $ps ? strtoupper((string)$ps['payment_status']) : 'PREVIEW';
    $empTag  = preg_replace('/[^A-Z0-9]/', '', strtoupper((string)($st['employee_code'] ?: ('S' . $sid))));
    $slipRef = $ps ? (string)$ps['payslip_ref'] : ('PS-' . str_replace('-', '', $month) . '-' . substr($empTag, -5));

    $slipsData[] = compact(
        'st', 'ps', 'attRows', 'attByDay', 'counts', 'liveDays', 'liveEarned',
        'advItems', 'advIssued', 'advRepaid', 'advOwed',
        'sMethod', 'rate', 'wDays', 'gross', 'allow', 'bonus', 'advTot', 'othDed',
        'totEarn', 'totDed', 'net', 'payMeth', 'payRef', 'status', 'slipRef'
    );
}
$docTitle = count($slipsData) === 1
    ? ('PaySlip-' . $slipsData[0]['slipRef'])
    : ('PaySlips-Batch-' . $month);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title><?= e($docTitle) ?> — <?= e(COMPANY_SHORT) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Noto+Sans+Sinhala:wght@400;600;700&display=swap" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
<style>
@page { size: A4 portrait; margin: 9mm; }
* { box-sizing: border-box; }
body { font-family: 'Inter', 'Noto Sans Sinhala', sans-serif; margin: 0; background: #E2E8F0; color: #0F172A; font-size: 10px; line-height: 1.38; }
.toolbar { position: sticky; top: 0; z-index: 20; background: linear-gradient(135deg,#0B1F3A,#1D4ED8); color: #fff; padding: 10px 18px; display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 10px; box-shadow: 0 3px 12px rgba(0,0,0,.22); }
.toolbar a, .toolbar button { font-family: inherit; font-size: 12px; font-weight: 700; border: 0; border-radius: 7px; padding: 7px 14px; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; }
.btn-print { background: linear-gradient(135deg,#00A8E8,#2563EB); color: #fff; }
.btn-back { background: rgba(255,255,255,.15); color: #fff; }
.btn-toggle { background: #fff; color: #0B1F3A; }
.sheet { width: 192mm; min-height: 277mm; margin: 14px auto; background: #fff; padding: 10mm 11mm; box-shadow: 0 10px 30px rgba(15,23,42,.18); page-break-after: always; display: flex; flex-direction: column; }
.sheet:last-of-type { page-break-after: auto; }
.hdr { display: flex; justify-content: space-between; align-items: center; gap: 12px; background: linear-gradient(135deg,#0B1F3A 0%,#1D4ED8 65%,#00A8E8 100%); color: #fff; padding: 11px 14px; border-radius: 8px; margin-bottom: 10px; }
.hdr-left { display: flex; align-items: center; gap: 10px; }
.logo-box { background: #fff; border-radius: 7px; padding: 5px 8px; display: flex; align-items: center; justify-content: center; }
.logo-box img { max-height: 34px; width: auto; display: block; }
.hdr h1 { margin: 0; font-size: 13.5px; letter-spacing: .3px; color: #fff; }
.hdr small { display: block; font-size: 8.4px; color: #E0F2FE; margin-top: 2px; }
.hdr-right { text-align: right; }
.doc-tag { font-size: 11.5px; font-weight: 800; letter-spacing: .5px; text-transform: uppercase; color: #BAE6FD; }
.st-badge { display: inline-block; margin-top: 4px; padding: 2px 8px; border-radius: 20px; font-size: 8.5px; font-weight: 800; letter-spacing: .5px; background: rgba(255,255,255,.2); color: #fff; border: 1px solid rgba(255,255,255,.45); }
.st-badge.paid { background: #16A34A; border-color: #4ADE80; }
.st-badge.verified { background: #0284C7; border-color: #7DD3FC; }
.meta-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 6px; margin-bottom: 9px; border: 1px solid #CBD5E1; border-radius: 6px; padding: 7px 9px; background: #F8FAFC; }
.meta-item small { display: block; font-size: 7.5px; text-transform: uppercase; color: #64748B; font-weight: 700; letter-spacing: .3px; }
.meta-item strong { font-size: 9.8px; color: #0B1F3A; }
.formula-box { border: 1.5px solid #1D4ED8; background: linear-gradient(90deg, rgba(29,78,216,.07), rgba(0,168,232,.07)); border-radius: 7px; padding: 8px 12px; margin-bottom: 9px; display: flex; justify-content: space-between; align-items: center; gap: 10px; }
.formula-box .f-label { font-size: 7.8px; text-transform: uppercase; font-weight: 800; color: #1D4ED8; letter-spacing: .4px; }
.formula-box .f-val { font-size: 13.5px; font-weight: 800; color: #0B1F3A; margin-top: 2px; font-variant-numeric: tabular-nums; }
.day-stats { display: flex; gap: 6px; flex-wrap: wrap; }
.ds-pill { background: #fff; border: 1px solid #CBD5E1; border-radius: 5px; padding: 3px 7px; text-align: center; min-width: 44px; }
.ds-pill small { display: block; font-size: 6.8px; color: #64748B; font-weight: 700; text-transform: uppercase; }
.ds-pill strong { font-size: 10.5px; color: #0B1F3A; }
.ds-pill.tot { border-color: #1D4ED8; background: #1D4ED8; }
.ds-pill.tot small, .ds-pill.tot strong { color: #fff; }
.two-col { display: grid; grid-template-columns: 1fr 1fr; gap: 9px; margin-bottom: 8px; }
table { width: 100%; border-collapse: collapse; font-variant-numeric: tabular-nums; }
th, td { border: 1px solid #CBD5E1; padding: 4px 6px; }
th { background: #0B1F3A; color: #fff; font-size: 8px; text-transform: uppercase; letter-spacing: .3px; text-align: left; }
th.r, td.r { text-align: right; }
th.c, td.c { text-align: center; }
tr.tot-row td { background: #EFF6FF; font-weight: 800; color: #0B1F3A; }
.net-bar { background: linear-gradient(135deg,#0B1F3A 0%,#1D4ED8 65%,#00A8E8 100%); color: #fff; border-radius: 7px; padding: 9px 14px; display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; }
.net-bar small { font-size: 8.5px; color: #BAE6FD; text-transform: uppercase; font-weight: 700; letter-spacing: .4px; display: block; }
.net-bar .amt { font-size: 17px; font-weight: 800; font-variant-numeric: tabular-nums; }
.sec-t { font-size: 8.8px; font-weight: 800; text-transform: uppercase; color: #0B1F3A; letter-spacing: .4px; border-left: 3.5px solid #1D4ED8; padding-left: 6px; margin: 7px 0 4px; display: flex; justify-content: space-between; }
.cal-strip { display: grid; grid-template-columns: repeat(31, 1fr); gap: 1.5px; margin-bottom: 6px; }
.cal-cell { border: 1px solid #CBD5E1; border-radius: 2px; text-align: center; padding: 2px 0; font-size: 6.5px; background: #F8FAFC; }
.cal-cell b { display: block; font-size: 6px; color: #64748B; }
.cal-cell.st-present { background: #DCFCE7; border-color: #86EFAC; color: #166534; font-weight: 800; }
.cal-cell.st-half_day { background: #E0F2FE; border-color: #7DD3FC; color: #075985; font-weight: 800; }
.cal-cell.st-absent { background: #FEE2E2; border-color: #FCA5A5; color: #991B1B; font-weight: 800; }
.cal-cell.st-leave { background: #E2E8F0; color: #334155; font-weight: 700; }
.cal-cell.st-off { background: #F1F5F9; color: #64748B; }
.att-log td, .att-log th { padding: 2.5px 5px; font-size: 8.2px; }
.sig-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 18px; margin-top: auto; padding-top: 18px; }
.sig-box { border-top: 1px solid #334155; padding-top: 4px; text-align: center; font-size: 8.2px; }
.sig-box strong { display: block; color: #0B1F3A; }
.sig-box small { color: #64748B; font-size: 7.4px; }
.foot-meta { margin-top: 8px; padding-top: 5px; border-top: 1px dashed #CBD5E1; display: flex; justify-content: space-between; font-size: 7.3px; color: #64748B; }
@media print {
    body { background: #fff; }
    .no-print { display: none !important; }
    .sheet { margin: 0; box-shadow: none; width: auto; min-height: 277mm; padding: 2mm; }
}
</style>
</head>
<body>
<div class="toolbar no-print">
    <div>
        <strong><i class="fa-solid fa-file-invoice-dollar"></i> <?= e($docTitle) ?></strong>
        <span style="font-size:11px;opacity:.85;margin-left:8px"><?= count($slipsData) ?> slip(s) &bull; <?= e(date('F Y', strtotime($monthStart))) ?></span>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
        <a class="btn-back" href="<?= e(url('admin/employees/attendance.php?month=' . urlencode($month) . '&tab=payslips')) ?>"><i class="fa-solid fa-arrow-left"></i> Back</a>
        <a class="btn-toggle" href="<?= e(url('admin/employees/payslip-pdf.php?month=' . urlencode($month) . ($staffId ? '&staff_id=' . $staffId : '&all=1') . ($showAllDays ? '' : '&all_days=1'))) ?>">
            <i class="fa-solid fa-calendar-days"></i> <?= $showAllDays ? 'Show Worked Days Only' : 'Show Full 1–' . $daysInMonth . ' Log' ?>
        </a>
        <button type="button" class="btn-print" onclick="window.print()"><i class="fa-solid fa-print"></i> Print / Save PDF</button>
    </div>
</div>

<?php foreach ($slipsData as $s):
    $st = $s['st'];
    $wDaysFmt = rtrim(rtrim(number_format($s['wDays'], 2), '0'), '.');
    $stClass = strtolower($s['status']);
?>
<div class="sheet">
    <!-- Corporate Header -->
    <div class="hdr">
        <div class="hdr-left">
            <div class="logo-box"><img src="<?= e(url('assets/images/jcc-logo.png')) ?>" alt="JCC"></div>
            <div>
                <h1><?= e(COMPANY_NAME) ?></h1>
                <small>Reg No: PV 00284276 &bull; <?= e(COMPANY_ADDRESS) ?></small>
                <small>Hotline: <?= e(COMPANY_PHONE) ?> &bull; Email: <?= e(COMPANY_EMAIL) ?> &bull; www.jcc.lk</small>
            </div>
        </div>
        <div class="hdr-right">
            <div class="doc-tag">Pay Slip &amp; Checker</div>
            <div style="font-size:10px;font-weight:700"><?= e(date('F Y', strtotime($monthStart))) ?></div>
            <div style="font-size:8.4px;color:#E0F2FE">Ref: <?= e($s['slipRef']) ?></div>
            <span class="st-badge <?= e($stClass) ?>"><?= e($s['status']) ?></span>
        </div>
    </div>

    <!-- Employee & Payment Details -->
    <div class="meta-grid">
        <div class="meta-item"><small>Employee Name</small><strong><?= e($st['full_name']) ?></strong></div>
        <div class="meta-item"><small>Emp Code / Role</small><strong><?= e($st['employee_code']) ?> &bull; <?= e($st['position']) ?></strong></div>
        <div class="meta-item"><small>Salary Method</small><strong><?= e(strtoupper($s['sMethod'])) ?> (LKR <?= e(format_money($s['rate'])) ?>)</strong></div>
        <div class="meta-item"><small>Payment Type</small><strong><?= e($s['payMeth']) ?><?= $s['payRef'] ? ' • ' . e($s['payRef']) : '' ?></strong></div>
        <div class="meta-item"><small>NIC Number</small><strong><?= e($st['nic'] ?: '—') ?></strong></div>
        <div class="meta-item"><small>NTC / Licence No.</small><strong><?= e($st['ntc_number'] ?: ($st['licence_number'] ?: '—')) ?></strong></div>
        <div class="meta-item"><small>EPF / ETF No.</small><strong><?= e(($st['epf_number'] ?: '—') . ' / ' . ($st['etf_number'] ?: '—')) ?></strong></div>
        <div class="meta-item"><small>Phone / Generated</small><strong><?= e($st['phone'] ?: '—') ?> &bull; <?= date('d M Y') ?></strong></div>
    </div>

    <!-- Exact Salary Formula Box -->
    <div class="formula-box">
        <div>
            <div class="f-label">Salary Calculation Formula (Rate × Working Days)</div>
            <?php if ($s['sMethod'] === 'daily'): ?>
                <div class="f-val">LKR <?= e(format_money($s['rate'])) ?> &times; <?= e($wDaysFmt) ?> Working Day(s) = LKR <?= e(format_money($s['gross'])) ?></div>
            <?php else: ?>
                <div class="f-val">Monthly Basic: LKR <?= e(format_money($s['rate'])) ?> <span style="font-size:10px;font-weight:600;color:#475569">(&nbsp;<?= e($wDaysFmt) ?> Working Days Recorded &bull; Avg LKR <?= e(format_money($s['rate'] / 30)) ?>/day&nbsp;)</span></div>
            <?php endif; ?>
        </div>
        <div class="day-stats">
            <div class="ds-pill"><small>Pres</small><strong><?= $s['counts']['present'] ?></strong></div>
            <div class="ds-pill"><small>Half</small><strong><?= $s['counts']['half_day'] ?></strong></div>
            <div class="ds-pill"><small>Abs</small><strong><?= $s['counts']['absent'] ?></strong></div>
            <div class="ds-pill"><small>Leave</small><strong><?= $s['counts']['leave'] ?></strong></div>
            <div class="ds-pill tot"><small>Total</small><strong><?= e($wDaysFmt) ?>d</strong></div>
        </div>
    </div>

    <!-- Earnings & Deductions -->
    <div class="two-col">
        <table>
            <thead><tr><th>Earnings</th><th class="r">Amount (LKR)</th></tr></thead>
            <tbody>
                <tr>
                    <td><?= $s['sMethod'] === 'daily' ? ('Working Days Salary (' . e(format_money($s['rate'])) . ' × ' . e($wDaysFmt) . ')') : 'Basic Monthly Salary' ?></td>
                    <td class="r"><?= e(format_money($s['gross'])) ?></td>
                </tr>
                <tr><td>Allowances</td><td class="r"><?= e(format_money($s['allow'])) ?></td></tr>
                <tr><td>Bonus / Incentives</td><td class="r"><?= e(format_money($s['bonus'])) ?></td></tr>
                <tr class="tot-row"><td>TOTAL EARNINGS (GROSS)</td><td class="r"><?= e(format_money($s['totEarn'])) ?></td></tr>
            </tbody>
        </table>
        <table>
            <thead><tr><th>Deductions</th><th class="r">Amount (LKR)</th></tr></thead>
            <tbody>
                <tr><td>Salary Advances (<?= count($s['advItems']) ?> item<?= count($s['advItems']) === 1 ? '' : 's' ?>)</td><td class="r"><?= e(format_money($s['advTot'])) ?></td></tr>
                <tr><td>Other Deductions</td><td class="r"><?= e(format_money($s['othDed'])) ?></td></tr>
                <tr><td>&nbsp;</td><td class="r">&nbsp;</td></tr>
                <tr class="tot-row"><td>TOTAL DEDUCTIONS</td><td class="r"><?= e(format_money($s['totDed'])) ?></td></tr>
            </tbody>
        </table>
    </div>

    <!-- Net Payable Bar -->
    <div class="net-bar">
        <div>
            <small>Net Payable Amount (Total Earnings − Total Deductions)</small>
            <div style="font-size:9px;color:#E0F2FE">Payment Method: <strong><?= e($s['payMeth']) ?></strong><?= $s['payRef'] ? ' &bull; Ref: <strong>' . e($s['payRef']) . '</strong>' : '' ?><?= !empty($s['ps']['notes']) ? ' &bull; ' . e($s['ps']['notes']) : '' ?></div>
        </div>
        <div class="amt">LKR <?= e(format_money($s['net'])) ?></div>
    </div>

    <!-- Itemized Advances (One by One) -->
    <div class="sec-t">
        <span>Itemized Advances Taken (One by One)</span>
        <span>Total Issued: LKR <?= e(format_money($s['advIssued'])) ?> &bull; Outstanding: LKR <?= e(format_money($s['advOwed'])) ?></span>
    </div>
    <table style="margin-bottom:8px">
        <thead>
            <tr>
                <th class="c" style="width:24px">#</th>
                <th style="width:74px">Date</th>
                <th style="width:92px">Source</th>
                <th>Description / Reason</th>
                <th class="r" style="width:74px">Amount</th>
                <th class="r" style="width:66px">Repaid</th>
                <th class="r" style="width:72px">Balance</th>
                <th class="c" style="width:64px">Status</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$s['advItems']): ?>
                <tr><td colspan="8" class="c" style="color:#64748B;padding:6px">No salary advances recorded for <?= e(date('F Y', strtotime($monthStart))) ?>.</td></tr>
            <?php else: foreach ($s['advItems'] as $idx => $av):
                $bal = max(0.0, (float)$av['amount'] - (float)$av['repaid_amount']);
            ?>
                <tr>
                    <td class="c"><?= $idx + 1 ?></td>
                    <td><?= e($av['advance_date']) ?></td>
                    <td><?= ($av['source_type'] ?? 'manual') !== 'manual' ? ('Daily Op ' . e($av['operation_ref'] ?: '')) : 'Manual' ?></td>
                    <td><?= e($av['reason'] ?: '—') ?></td>
                    <td class="r"><?= e(format_money($av['amount'])) ?></td>
                    <td class="r"><?= e(format_money($av['repaid_amount'])) ?></td>
                    <td class="r"><strong><?= e(format_money($bal)) ?></strong></td>
                    <td class="c"><?= e(strtoupper($av['status'])) ?></td>
                </tr>
            <?php endforeach; ?>
                <tr class="tot-row">
                    <td colspan="4" class="r">TOTAL ADVANCES (<?= count($s['advItems']) ?>)</td>
                    <td class="r"><?= e(format_money($s['advIssued'])) ?></td>
                    <td class="r"><?= e(format_money($s['advRepaid'])) ?></td>
                    <td class="r"><?= e(format_money($s['advOwed'])) ?></td>
                    <td></td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <!-- Compact 1–31 Days Visual Strip -->
    <div class="sec-t">
        <span>1–<?= $daysInMonth ?> Days Attendance Strip &amp; Detailed Working Log (One by One)</span>
        <span>Total Working Days: <?= e($wDaysFmt) ?></span>
    </div>
    <div class="cal-strip">
        <?php for ($d = 1; $d <= 31; $d++):
            if ($d > $daysInMonth): ?>
                <div class="cal-cell" style="opacity:.25"><b>-</b>-</div>
            <?php else:
                $ac = $s['attByDay'][$d] ?? null;
                $ast = $ac ? (string)$ac['status'] : '';
                $albl = match ($ast) { 'present'=>'P', 'half_day'=>'H', 'absent'=>'A', 'leave'=>'L', 'off'=>'O', default=>'·' };
            ?>
                <div class="cal-cell <?= $ast ? 'st-' . e($ast) : '' ?>"><b><?= $d ?></b><?= $albl ?></div>
            <?php endif;
        endfor; ?>
    </div>

    <!-- Detailed Day-by-Day Attendance Log -->
    <table class="att-log">
        <thead>
            <tr>
                <th class="c" style="width:24px">#</th>
                <th style="width:94px">Date / Day</th>
                <th class="c" style="width:62px">Status</th>
                <th style="width:74px">Bus</th>
                <th style="width:68px">Source</th>
                <th class="c" style="width:38px">Day</th>
                <th class="r" style="width:76px">Earned (LKR)</th>
                <th>Notes</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $logEntries = [];
            if ($showAllDays) {
                for ($d = 1; $d <= $daysInMonth; $d++) {
                    $ds = $month . '-' . str_pad((string)$d, 2, '0', STR_PAD_LEFT);
                    $logEntries[] = $s['attByDay'][$d] ?? ['work_date' => $ds, 'status' => '—', 'bus_code' => '', 'source' => '', 'daily_rate' => 0, 'notes' => ''];
                }
            } else {
                $logEntries = $s['attRows'];
            }
            if (!$logEntries): ?>
                <tr><td colspan="8" class="c" style="color:#64748B;padding:6px">No attendance rows logged yet. Click "Auto-Sync Daily Jobs" in Attendance &amp; Pay Slips.</td></tr>
            <?php else:
                $sumW = 0.0; $sumE = 0.0;
                foreach ($logEntries as $idx => $ar):
                    $stStr = (string)$ar['status'];
                    $w = ps_pdf_weight($stStr);
                    $eAmt = round($w * (float)$ar['daily_rate'], 2);
                    $sumW += $w; $sumE += $eAmt;
            ?>
                <tr>
                    <td class="c"><?= $idx + 1 ?></td>
                    <td><?= e($ar['work_date']) ?> <span style="color:#64748B">(<?= e(date('D', strtotime((string)$ar['work_date']))) ?>)</span></td>
                    <td class="c"><strong><?= e($stStr === '—' ? '—' : strtoupper(str_replace('_', ' ', $stStr))) ?></strong></td>
                    <td><?= e($ar['bus_code'] ?: '—') ?></td>
                    <td><?= $ar['source'] === 'daily_ops' ? 'Daily Op' : ($ar['source'] === 'manual' ? 'Manual' : '—') ?></td>
                    <td class="c"><?= $w > 0 ? rtrim(rtrim(number_format($w, 2), '0'), '.') : '0' ?></td>
                    <td class="r"><?= $eAmt > 0 ? e(format_money($eAmt)) : '—' ?></td>
                    <td style="font-size:7.6px"><?= e($ar['notes'] ?: '—') ?></td>
                </tr>
            <?php endforeach; ?>
                <tr class="tot-row">
                    <td colspan="5" class="r">ATTENDANCE LOG TOTAL</td>
                    <td class="c"><?= rtrim(rtrim(number_format($sumW, 2), '0'), '.') ?></td>
                    <td class="r"><?= e(format_money($sumE)) ?></td>
                    <td><?= count($s['attRows']) ?> marked day(s)</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <!-- Signatures / Checker Block -->
    <div class="sig-grid">
        <div class="sig-box">
            <strong>Employee Signature</strong>
            <small><?= e($st['full_name']) ?> (<?= e($st['employee_code']) ?>)</small>
        </div>
        <div class="sig-box">
            <strong>Checked By (Accounts)</strong>
            <small><?= !empty($s['ps']['verified_by_name']) ? e($s['ps']['verified_by_name']) : 'Accounts & Payroll Checker' ?></small>
        </div>
        <div class="sig-box">
            <strong>Authorized By</strong>
            <small>N.A.P.C.M. Jayathissa &bull; <?= e(COMPANY_NAME) ?></small>
        </div>
    </div>
    <div class="foot-meta">
        <span>Issued By: <?= e(COMPANY_NAME) ?> (PV 00284276)</span>
        <span>Generated: <?= date('Y-m-d H:i:s') ?> Asia/Colombo &bull; System Verification Copy</span>
    </div>
</div>
<?php endforeach; ?>
</body>
</html>
