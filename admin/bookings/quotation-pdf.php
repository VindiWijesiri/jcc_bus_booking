<?php
/**
 * JCC.LK - Executive A4 Printable Quotation / Final Statement PDF
 * Pixel-faithful match to the Jayathissa Lanka Enterprises Pvt Ltd quotation layout.
 */
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_login();
if (!has_permission('bookings.view') && !is_super_admin()) {
    http_response_code(403);
    exit('Access denied.');
}

$id = (int)($_GET['id'] ?? 0);
$stmt = db()->prepare(
    'SELECT e.*, b.service_name, b.registration_no, b.seat_capacity, b.vehicle_type
     FROM special_hire_enquiries e
     LEFT JOIN buses b ON b.id = e.bus_id
     WHERE e.id = ? LIMIT 1'
);
$stmt->execute([$id]);
$q = $stmt->fetch();
if (!$q) {
    http_response_code(404);
    exit('Quotation not found.');
}

// Pure-PHP LKR Amount to Words converter
function lkr_words_int(int $n): string
{
    $ones = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine',
        'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen',
        'Seventeen', 'Eighteen', 'Nineteen'];
    $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
    if ($n < 20) return $ones[$n];
    if ($n < 100) return $tens[intdiv($n, 10)] . ($n % 10 ? ' ' . $ones[$n % 10] : '');
    if ($n < 1000) return $ones[intdiv($n, 100)] . ' Hundred' . ($n % 100 ? ' ' . lkr_words_int($n % 100) : '');
    if ($n < 1000000) return lkr_words_int(intdiv($n, 1000)) . ' Thousand' . ($n % 1000 ? ' ' . lkr_words_int($n % 1000) : '');
    if ($n < 1000000000) return lkr_words_int(intdiv($n, 1000000)) . ' Million' . ($n % 1000000 ? ' ' . lkr_words_int($n % 1000000) : '');
    return number_format($n);
}
function amount_to_words_lkr(float $amount): string
{
    $amount = max(0, round($amount, 2));
    $rupees = (int)floor($amount);
    $cents = (int)round(($amount - $rupees) * 100);
    $txt = $rupees === 0 ? 'Zero Rupees' : (lkr_words_int($rupees) . ' Rupees');
    if ($cents > 0) $txt .= ' and ' . lkr_words_int($cents) . ' Cents';
    return $txt . ' Only';
}

// Compute vehicle label & route
$vehicleLabel = $q['required_vehicle']
    ?: (!empty($q['seat_capacity']) ? ($q['seat_capacity'] . ' Seats ' . ($q['vehicle_type'] ?: 'Coach')) : ($q['service_name'] ?: 'Passenger Coach'));
$via = trim((string)($q['via_route'] ?? ''));
$routeFull = $q['pickup_location'] . ' to ' . $q['destination'] . ($via !== '' ? " (via $via)" : '');
$routeShort = $q['pickup_location'] . ' to ' . $q['destination'] . ($via !== '' ? " via $via" : '');
$dateDisp = format_date($q['journey_date'], 'd M Y') . (!empty($q['return_date']) ? ' – ' . format_date($q['return_date'], 'd M Y') : '');

// Meters & rates
$startM = $q['start_meter_km'] !== null ? (float)$q['start_meter_km'] : null;
$endM   = $q['end_meter_km'] !== null ? (float)$q['end_meter_km'] : null;
$journeyKm = $q['journey_total_km'] !== null ? (float)$q['journey_total_km']
    : (($startM !== null && $endM !== null && $endM >= $startM) ? ($endM - $startM) : 0.0);
$stdRate = $q['standard_rate_km'] !== null ? (float)$q['standard_rate_km'] : 0.0;
$spcRate = $q['special_rate_km'] !== null ? (float)$q['special_rate_km'] : 0.0;

// Expressway tolls
$tolls = [];
if (!empty($q['expressway_json'])) {
    $decoded = json_decode((string)$q['expressway_json'], true);
    if (is_array($decoded)) $tolls = $decoded;
}
$tollTotal = array_sum(array_map(static fn($t) => (float)($t['amount'] ?? 0), $tolls));

// Parking
$parkDays = (int)($q['parking_days'] ?? 0);
$parkRate = (float)($q['parking_rate'] ?? 0);
$parkTotal = round($parkDays * $parkRate, 2);

// Pricing breakdown
$hireAmt = ($journeyKm > 0 && $spcRate > 0) ? round($journeyKm * $spcRate, 2)
    : max(0.0, round((float)($q['quoted_amount'] ?? 0) - $tollTotal - $parkTotal, 2));
$grandTotal = ($journeyKm > 0 && $spcRate > 0) ? round($hireAmt + $tollTotal + $parkTotal, 2) : (float)($q['quoted_amount'] ?? 0);
$advancePaid = (float)($q['paid_amount'] ?? $q['advance_amount'] ?? 0);
$balanceDue = max(0.0, round($grandTotal - $advancePaid, 2));

$statusText = match ($q['quotation_status']) {
    'completed' => 'Journey completed – final',
    'converted' => 'Converted to operation',
    'confirmed' => 'Confirmed booking',
    'cancelled' => 'Cancelled',
    'approved'  => 'Approved quotation',
    default     => ucfirst((string)$q['quotation_status']),
};
if (($q['payment_status'] ?? '') === 'paid_full' && $balanceDue <= 0.009) {
    $statusText = 'Full payment successful – final';
}

$bankName    = get_setting('quote_bank_name', 'Seylan Bank');
$bankHolder  = get_setting('quote_bank_holder', 'N.A.P.C.M Jayathissa');
$bankBranch  = get_setting('quote_bank_branch', 'Dehiattakandiya');
$bankAccount = get_setting('quote_bank_account', '029013278860120');
$hotline     = get_setting('quote_hotline', '0774370039 / 0784370039');
$address     = get_setting('quote_address', 'No. 367, Muruthagaspitiya, Dehiattakandiya, Sri Lanka 32150');
$qtNo        = 'JLE/QT/' . date('Y/m', strtotime($q['created_at'] ?: 'now')) . '-' . str_pad((string)$q['id'], 2, '0', STR_PAD_LEFT);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Quotation <?= e($qtNo) ?> – JAYATHISSA LANKA ENTERPRISES PVT LTD</title>
    <link rel="icon" type="image/png" sizes="32x32" href="<?= e(url('assets/images/favicon-32.png')) ?>">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        @page { size: A4 portrait; margin: 0; }
        * { box-sizing: border-box; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
        body {
            margin: 0;
            background: #CBD5E1;
            font-family: 'Inter', Arial, sans-serif;
            color: #1E293B;
            font-size: 11px;
        }
        .no-print {
            background: #071528;
            color: #fff;
            padding: 10px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .no-print a, .no-print button {
            background: #F5C542;
            color: #071528;
            border: 0;
            border-radius: 7px;
            padding: 7px 16px;
            font-weight: 800;
            font-size: 12px;
            cursor: pointer;
            text-decoration: none;
            margin-left: 8px;
        }
        .no-print a { background: #1E293B; color: #fff; }
        .sheet {
            width: 210mm;
            min-height: 297mm;
            background: #FFFFFF;
            margin: 14px auto;
            position: relative;
            display: flex;
            flex-direction: column;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            overflow: hidden;
        }
        /* Slanted Deep Navy -> Royal Blue Header */
        .qt-header {
            background: linear-gradient(115deg, #0D2B5C 0%, #1651A8 62%, #1B63CC 100%);
            color: #FFFFFF;
            padding: 18px 28px 28px;
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            clip-path: polygon(0 0, 100% 0, 100% 76%, 0 100%);
            min-height: 112px;
        }
        .qt-brand { display: flex; align-items: center; gap: 14px; }
        .qt-logo-box {
            width: 56px; height: 56px; border-radius: 10px;
            background: #FFFFFF; display: flex; align-items: center; justify-content: center;
            padding: 6px; flex-shrink: 0; box-shadow: 0 3px 10px rgba(0,0,0,0.18);
        }
        .qt-logo-box img { max-width: 100%; max-height: 100%; object-fit: contain; }
        .qt-co-name { font-size: 17px; font-weight: 800; letter-spacing: 0.3px; margin-bottom: 2px; }
        .qt-co-meta { font-size: 9.5px; line-height: 1.45; opacity: 0.92; }
        .qt-right { text-align: right; }
        .qt-word { font-size: 27px; font-weight: 800; letter-spacing: 1px; line-height: 1; margin-bottom: 5px; }
        .qt-meta-line { font-size: 10px; line-height: 1.45; opacity: 0.95; }

        .qt-body { padding: 4px 28px 18px; flex: 1; }
        .qt-title-bar {
            display: flex; justify-content: space-between; align-items: flex-end;
            border-bottom: 2px solid #0D2B5C; padding-bottom: 6px; margin-bottom: 14px;
        }
        .qt-title-bar h2 { margin: 0; font-size: 12.5px; font-weight: 800; color: #0D2B5C; letter-spacing: 0.4px; text-transform: uppercase; }
        .qt-rates { text-align: right; font-size: 9.5px; line-height: 1.4; }
        .qt-rates .std { color: #64748B; text-decoration: line-through; }
        .qt-rates .spc { color: #1651A8; font-weight: 800; font-size: 10.5px; }

        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-bottom: 14px; }
        .soft-card {
            background: #F4F7FC;
            border: 1px solid #DDE5F2;
            border-radius: 6px;
            padding: 11px 14px;
        }
        .card-title { font-size: 9.5px; font-weight: 800; color: #0D2B5C; letter-spacing: 0.6px; text-transform: uppercase; margin: 0 0 8px; }
        .kv { display: grid; grid-template-columns: 78px 1fr; gap: 4px 10px; font-size: 10px; margin-bottom: 4px; }
        .kv .k { color: #64748B; font-weight: 600; text-transform: uppercase; font-size: 8.8px; }
        .kv .v { color: #0F172A; font-weight: 600; }

        .trip-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px 18px; margin-bottom: 10px; }
        .trip-field { display: flex; align-items: center; gap: 10px; }
        .trip-field .lbl { font-size: 8.8px; font-weight: 700; color: #64748B; width: 50px; text-transform: uppercase; }
        .trip-field .val { flex: 1; background: #FFFFFF; border: 1px solid #E2E8F0; border-radius: 4px; padding: 5px 9px; font-size: 10px; font-weight: 600; }
        .meter-strip {
            display: grid; grid-template-columns: 1fr 1fr 1fr; text-align: center;
            border-top: 1px solid #DDE5F2; padding-top: 8px; margin-top: 4px;
        }
        .meter-strip small { display: block; font-size: 8.2px; color: #64748B; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; }
        .meter-strip strong { font-size: 12px; color: #0D2B5C; font-weight: 800; }

        /* Expressway Table */
        .toll-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; font-size: 10px; border: 1px solid #DDE5F2; }
        .toll-table thead th { background: #E9EFF9; color: #0D2B5C; font-size: 8.6px; font-weight: 800; text-transform: uppercase; padding: 6px 10px; text-align: left; }
        .toll-table td { padding: 6px 10px; border-top: 1px solid #EDF2F7; }
        .toll-table .num, .toll-table th.num { text-align: right; font-variant-numeric: tabular-nums; }
        .toll-table .tot-row td { background: #F4F7FC; font-weight: 800; color: #0D2B5C; }

        /* Main Pricing Table */
        .price-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; font-size: 10.5px; }
        .price-table thead th {
            background: #0D2B5C; color: #FFFFFF; font-size: 9px; font-weight: 700;
            text-transform: uppercase; letter-spacing: 0.4px; padding: 8px 11px; text-align: left;
        }
        .price-table tbody td { padding: 10px 11px; border-bottom: 1px solid #E2E8F0; vertical-align: top; }
        .price-table .num, .price-table th.num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .sub-note { font-size: 8.8px; color: #64748B; margin-top: 2px; }
        .sum-row td { border-bottom: 1px solid #E2E8F0; padding: 7px 11px; font-weight: 800; font-size: 10.5px; }
        .sum-lbl { text-align: right; color: #0D2B5C; text-transform: uppercase; }
        .bal-row {
            display: flex; justify-content: space-between; align-items: center;
            border-top: 2px solid #0D2B5C; padding-top: 8px; margin-top: 2px;
        }
        .bal-row .lbl { font-size: 11px; font-weight: 800; color: #0D2B5C; text-transform: uppercase; }
        .bal-pill {
            background: #1651A8; color: #FFFFFF; font-size: 13.5px; font-weight: 800;
            padding: 7px 20px; border-radius: 5px; font-variant-numeric: tabular-nums;
        }
        .bal-pill.is-paid { background: #059669; }
        .words-line { font-size: 9.5px; color: #475569; margin: 10px 0 14px; }
        .words-line strong { color: #0F172A; }

        /* Terms & Bank */
        .terms-list { margin: 0; padding-left: 16px; font-size: 9px; color: #475569; line-height: 1.55; }
        .terms-list li { margin-bottom: 3px; }
        .bank-kv { display: grid; grid-template-columns: 82px 1fr; gap: 5px 10px; font-size: 10px; }
        .bank-kv .k { font-size: 8.8px; font-weight: 700; color: #64748B; text-transform: uppercase; }
        .bank-kv .v { font-weight: 700; color: #0F172A; }

        /* Signatures */
        .sig-row {
            display: grid; grid-template-columns: 1fr 1fr; gap: 40px;
            padding: 0 28px 18px; margin-top: auto;
        }
        .sig-box { border-top: 1px solid #94A3B8; padding-top: 5px; }
        .sig-box .co { font-size: 9.5px; font-weight: 800; color: #0D2B5C; text-transform: uppercase; }
        .sig-box .sub { font-size: 8.5px; color: #64748B; }

        /* Bottom Navy Bar */
        .qt-footer {
            background: #0D2B5C; color: #FFFFFF; padding: 9px 28px;
            display: flex; justify-content: space-between; font-size: 8.6px; opacity: 0.98;
        }
        @media print {
            body { background: #FFFFFF; }
            .no-print { display: none !important; }
            .sheet { margin: 0; box-shadow: none; width: 210mm; height: 297mm; }
        }
    </style>
</head>
<body>
<div class="no-print">
    <div><strong>Quotation PDF Preview</strong> — <?= e($qtNo) ?> (<?= e($q['customer_name']) ?>)</div>
    <div>
        <a href="<?= e(url('admin/bookings/special-hire.php')) ?>">&larr; Back to Quotations</a>
        <button onclick="window.print()">Print / Save as PDF</button>
    </div>
</div>

<div class="sheet">
    <!-- HEADER -->
    <div class="qt-header">
        <div class="qt-brand">
            <div class="qt-logo-box"><img src="<?= e(url('assets/images/favicon.png')) ?>" alt="JCC Logo"></div>
            <div>
                <div class="qt-co-name">JAYATHISSA LANKA ENTERPRISES PVT LTD</div>
                <div class="qt-co-meta">
                    Bus Hire &amp; Passenger Transport Services<br>
                    <?= e($address) ?><br>
                    Hotline: <?= e($hotline) ?>
                </div>
            </div>
        </div>
        <div class="qt-right">
            <div class="qt-word">QUOTATION</div>
            <div class="qt-meta-line">
                <strong>No: <?= e($qtNo) ?></strong><br>
                Date: <?= e(date('d M Y')) ?><br>
                Status: <?= e($statusText) ?>
            </div>
        </div>
    </div>

    <div class="qt-body">
        <!-- TITLE BAR -->
        <div class="qt-title-bar">
            <h2>QUOTATION FOR <?= e(strtoupper($vehicleLabel)) ?></h2>
            <?php if ($stdRate > 0 || $spcRate > 0): ?>
                <div class="qt-rates">
                    <?php if ($stdRate > 0): ?><div class="std">Standard rate: Rs. <?= e(number_format($stdRate, 2)) ?> per km</div><?php endif; ?>
                    <?php if ($spcRate > 0): ?><div class="spc">Special rate for you: Rs. <?= e(number_format($spcRate, 2)) ?> per km</div><?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- QUOTED TO | HIRE SUMMARY -->
        <div class="grid-2">
            <div class="soft-card">
                <div class="card-title">Quoted To</div>
                <div class="kv"><div class="k">Name</div><div class="v"><?= e($q['customer_name'] ?: '—') ?></div></div>
                <div class="kv"><div class="k">Contact</div><div class="v"><?= e($q['mobile'] ?: '—') ?></div></div>
                <div class="kv"><div class="k">Purpose</div><div class="v"><?= e($q['purpose'] ?: '—') ?></div></div>
            </div>
            <div class="soft-card">
                <div class="card-title">Hire Summary</div>
                <div class="kv"><div class="k">Route</div><div class="v"><?= e($routeFull) ?></div></div>
                <div class="kv"><div class="k">Date</div><div class="v"><?= e($dateDisp) ?></div></div>
                <div class="kv"><div class="k">Parking</div><div class="v"><?= $parkRate > 0 ? ('Rs. ' . e(number_format($parkRate, 2)) . ' per day / night') : '—' ?></div></div>
            </div>
        </div>

        <!-- TRIP REQUIREMENT -->
        <div class="soft-card" style="margin-bottom:14px">
            <div class="card-title">Trip Requirement</div>
            <div class="trip-grid">
                <div class="trip-field"><span class="lbl">From</span><span class="val"><?= e($q['pickup_location']) ?></span></div>
                <div class="trip-field"><span class="lbl">To</span><span class="val"><?= e($q['destination']) ?></span></div>
                <div class="trip-field"><span class="lbl">Via</span><span class="val"><?= e($via !== '' ? $via : 'Direct') ?></span></div>
                <div class="trip-field"><span class="lbl">Vehicle</span><span class="val"><?= e($vehicleLabel) ?></span></div>
            </div>
            <?php if ($startM !== null || $endM !== null || $journeyKm > 0): ?>
                <div class="meter-strip">
                    <div><small>Start Meter</small><strong><?= $startM !== null ? e(number_format($startM, 0)) . ' km' : '—' ?></strong></div>
                    <div><small>End Meter</small><strong><?= $endM !== null ? e(number_format($endM, 0)) . ' km' : '—' ?></strong></div>
                    <div><small>Journey Total</small><strong><?= $journeyKm > 0 ? e(number_format($journeyKm, 0)) . ' km' : '—' ?></strong></div>
                </div>
            <?php endif; ?>
        </div>

        <!-- EXPRESSWAY TOLLS TABLE -->
        <?php if ($tolls): ?>
            <table class="toll-table">
                <thead>
                    <tr><th style="width:32px">#</th><th>Expressway Route</th><th style="width:120px">Date</th><th class="num" style="width:120px">Amount (Rs.)</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($tolls as $idx => $tl): ?>
                        <tr>
                            <td><?= $idx + 1 ?></td>
                            <td><?= e($tl['route'] ?? '') ?></td>
                            <td style="color:#64748B"><?= e(!empty($tl['date']) ? format_date($tl['date'], 'd M Y') : '—') ?></td>
                            <td class="num"><?= e(number_format((float)($tl['amount'] ?? 0), 2)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="tot-row">
                        <td colspan="3">TOTAL EXPRESSWAY FEE</td>
                        <td class="num"><?= e(number_format($tollTotal, 2)) ?></td>
                    </tr>
                </tbody>
            </table>
        <?php endif; ?>

        <!-- MAIN PRICING TABLE -->
        <table class="price-table">
            <thead>
                <tr><th>Description</th><th class="num" style="width:90px">Unit</th><th class="num" style="width:105px">Rate (Rs.)</th><th class="num" style="width:120px">Amount (Rs.)</th></tr>
            </thead>
            <tbody>
                <tr>
                    <td>
                        <strong>Bus hire – <?= e($routeShort) ?></strong>
                        <div class="sub-note"><?= e($vehicleLabel) ?><?= $spcRate > 0 ? ' · Rs. ' . e(number_format($spcRate, 2)) . ' per km' : '' ?></div>
                    </td>
                    <td class="num"><?= $journeyKm > 0 ? e(number_format($journeyKm, 0)) . ' km' : '1 trip' ?></td>
                    <td class="num"><?= $spcRate > 0 ? e(number_format($spcRate, 2)) : '—' ?></td>
                    <td class="num"><strong><?= e(number_format($hireAmt, 2)) ?></strong></td>
                </tr>
                <?php if ($tolls): ?>
                    <tr>
                        <td>Highway entrance charges</td>
                        <td class="num"><?= count($tolls) ?> receipt<?= count($tolls) === 1 ? '' : 's' ?></td>
                        <td class="num">—</td>
                        <td class="num"><strong><?= e(number_format($tollTotal, 2)) ?></strong></td>
                    </tr>
                <?php endif; ?>
                <?php if ($parkDays > 0 && $parkRate > 0): ?>
                    <tr>
                        <td>One day / night parking</td>
                        <td class="num"><?= $parkDays ?></td>
                        <td class="num"><?= e(number_format($parkRate, 2)) ?></td>
                        <td class="num"><strong><?= e(number_format($parkTotal, 2)) ?></strong></td>
                    </tr>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr class="sum-row"><td colspan="3" class="sum-lbl">TOTAL</td><td class="num"><?= e(number_format($grandTotal, 2)) ?></td></tr>
                <tr class="sum-row"><td colspan="3" class="sum-lbl">LESS: ADVANCE PAID</td><td class="num">(<?= e(number_format($advancePaid, 2)) ?>)</td></tr>
            </tfoot>
        </table>

        <div class="bal-row">
            <span class="lbl"><?= $balanceDue <= 0.009 ? 'BALANCE PAYABLE (FULL PAYMENT SUCCESSFUL)' : 'BALANCE PAYABLE' ?></span>
            <span class="bal-pill <?= $balanceDue <= 0.009 ? 'is-paid' : '' ?>">Rs. <?= e(number_format($balanceDue, 2)) ?></span>
        </div>

        <div class="words-line"><strong>Balance in words:</strong> <?= e(amount_to_words_lkr($balanceDue)) ?></div>

        <!-- TERMS & BANK DETAILS -->
        <div class="grid-2" style="margin-top:8px">
            <div>
                <div class="card-title">Terms &amp; Conditions</div>
                <ol class="terms-list">
                    <li>This quotation / statement covers the journey scheduled for <?= e($dateDisp) ?>.</li>
                    <?php if ($startM !== null && $endM !== null): ?>
                        <li>Charges are based on the actual meter readings (<?= e(number_format($startM, 0)) ?> km to <?= e(number_format($endM, 0)) ?> km)<?= $tolls ? ' and the expressway receipts submitted with this statement' : '' ?>.</li>
                    <?php else: ?>
                        <li>Final charges are subject to actual mileage, expressway tolls, and agreed parking charges where applicable.</li>
                    <?php endif; ?>
                    <li>The advance of Rs. <?= e(number_format($advancePaid, 2)) ?> has been received; the balance of Rs. <?= e(number_format($balanceDue, 2)) ?> is <?= $balanceDue <= 0.009 ? 'settled in full.' : 'payable on receipt of this statement.' ?></li>
                    <li>Payment to be made to the <?= e($bankName) ?> account shown alongside and the deposit slip forwarded to us.</li>
                </ol>
            </div>
            <div class="soft-card">
                <div class="card-title">Balance Payment – Bank Details</div>
                <div class="bank-kv">
                    <div class="k">Bank</div><div class="v"><?= e($bankName) ?></div>
                    <div class="k">Holder</div><div class="v"><?= e($bankHolder) ?></div>
                    <div class="k">Branch</div><div class="v"><?= e($bankBranch) ?></div>
                    <div class="k">Account No.</div><div class="v"><?= e($bankAccount) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- SIGNATURES -->
    <div class="sig-row">
        <div class="sig-box">
            <div class="co">For Jayathissa Lanka Enterprises (Pvt) Ltd</div>
            <div class="sub">Authorised signature &amp; date</div>
        </div>
        <div class="sig-box">
            <div class="co">Accepted by Customer</div>
            <div class="sub">Signature &amp; date</div>
        </div>
    </div>

    <!-- FOOTER BAR -->
    <div class="qt-footer">
        <strong>JAYATHISSA LANKA ENTERPRISES PVT LTD</strong>
        <span><?= e($address) ?></span>
        <span>Hotline: <?= e($hotline) ?></span>
    </div>
</div>
</body>
</html>
