<?php
/**
 * JCC.LK - Exact 80mm Bold Thermal Receipt Print View
 * Matches the official Jayathissa Lanka Intercity Express thermal ticket layout.
 * Works with USB 80mm printers, Android Thermal Print Services, RawBT & Web Bluetooth.
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_login();
if (!has_permission('conductor.portal') && !has_permission('bookings.view') && !is_super_admin()) {
    http_response_code(403);
    exit('Access denied.');
}

$ref = trim($_GET['ref'] ?? '');
$stmt = db()->prepare(
    'SELECT ct.*, b.registration_no, b.bus_code, b.service_name
     FROM conductor_tickets ct
     JOIN buses b ON b.id = ct.bus_id
     WHERE ct.ticket_ref = ? LIMIT 1'
);
$stmt->execute([$ref]);
$ticket = $stmt->fetch();
if (!$ticket) {
    http_response_code(404);
    exit('Ticket not found.');
}

$verifyUrl = rtrim(BASE_URL, '/') . '/verify-ticket.php?token=' . urlencode($ticket['qr_token']);
$coachShort = preg_replace('/^EP\s*[–-]\s*/iu', '', (string)$ticket['registration_no']);
$coachShort = preg_replace('/([A-Z]+)\s+(\d+)/i', '$1 - $2', trim((string)$coachShort));
$issuedTs = strtotime((string)$ticket['issued_at']) ?: time();
$dateShort = date('d-m-y', $issuedTs);
$timeShort = date('H:i:s', $issuedTs);
$supportPhone = get_setting('company_phone', COMPANY_PHONE);
$totalPax = (int)$ticket['pax_full'] + (int)$ticket['pax_half'];
$autoPrint = isset($_GET['autoprint']) && $_GET['autoprint'] === '1';

$ticketPayload = [
    'ticket_ref'      => $ticket['ticket_ref'],
    'coach_no'        => $coachShort,
    'registration_no' => $ticket['registration_no'],
    'conductor_name'  => $ticket['conductor_name'],
    'terminal_code'   => $ticket['terminal_code'],
    'boarding_en'     => $ticket['boarding_en'],
    'boarding_si'     => $ticket['boarding_si'],
    'destination_en'  => $ticket['destination_en'],
    'destination_si'  => $ticket['destination_si'],
    'fare_type'       => $ticket['fare_type'],
    'pax_full'        => (int)$ticket['pax_full'],
    'pax_half'        => (int)$ticket['pax_half'],
    'seat_note'       => $ticket['seat_note'],
    'unit_fare'       => (float)$ticket['unit_fare'],
    'luggage_amount'  => (float)$ticket['luggage_amount'],
    'total_fare'      => (float)$ticket['total_fare'],
    'payment_method'  => $ticket['payment_method'],
    'payment_status'  => $ticket['payment_status'],
    'date_short'      => $dateShort,
    'time_short'      => $timeShort,
    'verify_url'      => $verifyUrl,
    'support_phone'   => $supportPhone,
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>80mm Ticket #<?= e($ticket['ticket_ref']) ?> – JCC Express</title>
    <link rel="icon" type="image/png" sizes="32x32" href="<?= e(url('assets/images/favicon-32.png')) ?>">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@700;800;900&family=Noto+Sans+Sinhala:wght@700;800&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 18px 10px 40px;
            background: #E2E8F0;
            font-family: 'Inter', Arial, sans-serif;
            color: #000000;
            display: flex;
            flex-direction: column;
            align-items: center;
        }
        .toolbar {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            justify-content: center;
            margin-bottom: 16px;
            max-width: 440px;
        }
        .toolbar button, .toolbar a {
            border: 0;
            border-radius: 10px;
            padding: 9px 14px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-print { background: #0B1F3A; color: #F5C542; }
        .btn-rawbt { background: #16A34A; color: #FFFFFF; }
        .btn-ble   { background: #1D4ED8; color: #FFFFFF; }
        .btn-png   { background: #475569; color: #FFFFFF; }
        .btn-back  { background: #FFFFFF; color: #0B1F3A; border: 1px solid #CBD5E1 !important; }

        /* Exact 80mm Bold Thermal Receipt */
        .receipt {
            width: 80mm;
            max-width: 100%;
            background: #FFFFFF;
            color: #000000;
            padding: 3mm 3.5mm 6mm;
            box-shadow: 0 12px 34px rgba(0, 0, 0, 0.22);
            font-weight: 700;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .r-frame {
            border: 2.2px solid #000000;
        }
        .r-head {
            text-align: center;
            padding: 8px 6px 6px;
            border-bottom: 1.5px solid #000000;
        }
        .r-brand {
            font-size: 20px;
            font-weight: 900;
            letter-spacing: 0.4px;
            line-height: 1.1;
        }
        .r-sub {
            font-size: 9.5px;
            font-weight: 800;
            letter-spacing: 0.9px;
            margin-top: 3px;
        }
        .r-coach-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 5px 8px;
        }
        .r-coach-row small {
            font-size: 10px;
            font-weight: 800;
        }
        .r-coach-row strong {
            font-size: 18px;
            font-weight: 900;
            letter-spacing: 0.6px;
        }
        .r-banner {
            background: #000000;
            color: #FFFFFF;
            text-align: center;
            font-size: 11px;
            font-weight: 900;
            letter-spacing: 0.8px;
            padding: 5px 4px;
        }
        .r-meta {
            padding: 8px 2px 6px;
            font-size: 10px;
            line-height: 1.55;
            border-bottom: 1.5px dashed #000000;
        }
        .r-meta-row {
            display: flex;
            justify-content: space-between;
            gap: 8px;
        }
        .r-meta-row span:first-child { font-weight: 700; }
        .r-meta-row strong { font-weight: 900; text-align: right; }
        .r-route {
            text-align: center;
            padding: 10px 2px 9px;
            border-bottom: 2px solid #000000;
        }
        .r-route-en {
            font-size: 14px;
            font-weight: 900;
            line-height: 1.25;
        }
        .r-route-si {
            font-family: 'Noto Sans Sinhala', sans-serif;
            font-size: 13px;
            font-weight: 800;
            line-height: 1.35;
            margin-top: 2px;
        }
        .r-pax {
            font-size: 9.5px;
            font-weight: 800;
            letter-spacing: 0.3px;
            margin-top: 5px;
        }
        .r-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            border-bottom: 2px solid #000000;
        }
        .r-cell {
            padding: 6px 5px;
        }
        .r-cell:nth-child(odd) {
            border-right: 1.5px dashed #000000;
        }
        .r-cell:nth-child(1), .r-cell:nth-child(2) {
            border-bottom: 1.5px dashed #000000;
        }
        .r-cell small {
            display: block;
            font-size: 8.5px;
            font-weight: 800;
            letter-spacing: 0.4px;
        }
        .r-cell strong {
            display: block;
            font-size: 12px;
            font-weight: 900;
            margin-top: 1px;
        }
        .r-lines {
            padding: 7px 2px;
            border-bottom: 1.5px dashed #000000;
            font-size: 10.5px;
            font-weight: 800;
        }
        .r-line {
            display: flex;
            justify-content: space-between;
            margin: 2px 0;
        }
        .r-total {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            padding: 8px 2px 9px;
            border-bottom: 2px solid #000000;
        }
        .r-total-lbl {
            font-size: 14px;
            font-weight: 900;
        }
        .r-total-amt {
            font-size: 21px;
            font-weight: 900;
        }
        .r-total-amt small {
            font-size: 12px;
            font-weight: 800;
            margin-right: 2px;
        }
        .r-qr {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 2px;
            border-bottom: 1.5px dashed #000000;
        }
        .r-qr-box {
            width: 78px;
            height: 78px;
            flex-shrink: 0;
        }
        .r-qr-box svg {
            width: 100%;
            height: 100%;
            display: block;
        }
        .r-qr-text strong {
            display: block;
            font-size: 11px;
            font-weight: 900;
            margin-bottom: 2px;
        }
        .r-qr-text span {
            display: block;
            font-size: 9.5px;
            font-weight: 700;
            line-height: 1.35;
        }
        .r-care {
            text-align: center;
            padding: 8px 2px;
            border-bottom: 1.5px dashed #000000;
        }
        .r-care small {
            display: block;
            font-size: 8.5px;
            font-weight: 800;
            letter-spacing: 0.6px;
        }
        .r-care strong {
            display: block;
            font-size: 17px;
            font-weight: 900;
            letter-spacing: 0.8px;
            margin-top: 2px;
        }
        .r-foot {
            text-align: center;
            padding-top: 7px;
        }
        .r-foot div:first-child {
            font-size: 9.5px;
            font-weight: 800;
        }
        .r-foot div:last-child {
            font-size: 10.5px;
            font-weight: 900;
            letter-spacing: 0.6px;
            margin-top: 3px;
        }

        @page {
            size: 80mm auto;
            margin: 0mm;
        }
        @media print {
            body {
                background: #FFFFFF !important;
                padding: 0 !important;
                margin: 0 !important;
            }
            .toolbar { display: none !important; }
            .receipt {
                width: 80mm !important;
                box-shadow: none !important;
                padding: 2mm 3mm 4mm !important;
            }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" class="btn-print" onclick="window.print()"><i class="fa-solid fa-print"></i>Print 80mm</button>
        <button type="button" class="btn-rawbt" onclick="JCCThermal.printRawBT(window.TICKET_DATA)"><i class="fa-brands fa-bluetooth-b"></i>RawBT Android</button>
        <button type="button" class="btn-ble" onclick="doBlePrint()"><i class="fa-solid fa-print"></i>Web Bluetooth</button>
        <button type="button" class="btn-png" onclick="JCCThermal.downloadPng(window.TICKET_DATA)"><i class="fa-solid fa-download"></i>PNG</button>
        <a href="<?= e(url('conductor/ticket-issue.php?bus_id=' . (int)$ticket['bus_id'])) ?>" class="btn-back"><i class="fa-solid fa-arrow-left"></i>POS</a>
    </div>

    <div class="receipt" id="receipt80mm">
        <div class="r-frame">
            <div class="r-head">
                <div class="r-brand">JAYATHISSA LANKA</div>
                <div class="r-sub">INTERCITY EXPRESS &bull; SRI LANKA</div>
            </div>
            <div class="r-coach-row">
                <small>COACH NO</small>
                <strong><?= e($coachShort) ?></strong>
            </div>
            <div class="r-banner">OFFICIAL E-TICKET &bull; <?= e($ticket['payment_status'] === 'free' ? 'PASS' : strtoupper($ticket['payment_status'])) ?></div>
        </div>

        <div class="r-meta">
            <div class="r-meta-row"><span>ISSUED BY</span><strong>Jayathissa Lanka Ent. (Pvt) Ltd</strong></div>
            <div class="r-meta-row"><span>AUTHORIZED</span><strong><?= e($ticket['conductor_name']) ?></strong></div>
            <div class="r-meta-row"><span>TERMINAL</span><strong><?= e($ticket['terminal_code']) ?></strong></div>
        </div>

        <div class="r-route">
            <div class="r-route-en"><?= e($ticket['boarding_en']) ?> &rarr; <?= e($ticket['destination_en']) ?></div>
            <?php if (!empty($ticket['boarding_si']) || !empty($ticket['destination_si'])): ?>
                <div class="r-route-si"><?= e($ticket['boarding_si'] ?: $ticket['boarding_en']) ?> &rarr; <?= e($ticket['destination_si'] ?: $ticket['destination_en']) ?></div>
            <?php endif; ?>
            <div class="r-pax">
                PASSENGERS: <?= $totalPax ?> PAX &bull; <?= e(strtoupper($ticket['fare_type'])) ?> FARE<?= !empty($ticket['seat_note']) ? ' &bull; SEAT ' . e($ticket['seat_note']) : '' ?>
            </div>
        </div>

        <div class="r-grid">
            <div class="r-cell"><small>REFERENCE</small><strong><?= e($ticket['ticket_ref']) ?></strong></div>
            <div class="r-cell"><small>PAYMENT</small><strong><?= e(strtoupper($ticket['payment_method'])) ?> / <?= e(strtoupper($ticket['payment_status'])) ?></strong></div>
            <div class="r-cell"><small>DATE</small><strong><?= e($dateShort) ?></strong></div>
            <div class="r-cell"><small>TIME</small><strong><?= e($timeShort) ?></strong></div>
        </div>

        <div class="r-lines">
            <?php if ((int)$ticket['pax_full'] > 0): ?>
                <div class="r-line">
                    <span>TICKET (<?= (int)$ticket['pax_full'] ?> PAX)</span>
                    <span><?= e(number_format((float)$ticket['unit_fare'] * (int)$ticket['pax_full'], 2)) ?></span>
                </div>
            <?php endif; ?>
            <?php if ((int)$ticket['pax_half'] > 0): ?>
                <div class="r-line">
                    <span>HALF / CHILD (<?= (int)$ticket['pax_half'] ?> PAX)</span>
                    <span><?= e(number_format(((float)$ticket['unit_fare'] * 0.5) * (int)$ticket['pax_half'], 2)) ?></span>
                </div>
            <?php endif; ?>
            <?php if ((float)$ticket['luggage_amount'] > 0): ?>
                <div class="r-line">
                    <span>LUGGAGE / BAGGAGE</span>
                    <span><?= e(number_format((float)$ticket['luggage_amount'], 2)) ?></span>
                </div>
            <?php endif; ?>
        </div>

        <div class="r-total">
            <span class="r-total-lbl">TOTAL FARE</span>
            <span class="r-total-amt"><small>Rs.</small><?= e(number_format((float)$ticket['total_fare'], 2)) ?></span>
        </div>

        <div class="r-qr">
            <div class="r-qr-box" id="qrSvgBox"></div>
            <div class="r-qr-text">
                <strong>TICKET VERIFICATION</strong>
                <span>Issued by Jayathissa Lanka.<br>Retain until arrival.</span>
            </div>
        </div>

        <div class="r-care">
            <small>24/7 CUSTOMER CARE</small>
            <strong><?= e($supportPhone) ?></strong>
        </div>

        <div class="r-foot">
            <div>www.jcc.lk &bull; info@jcc.lk</div>
            <div>THANK YOU FOR TRAVELLING</div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.min.js"></script>
    <script src="<?= e(url('assets/js/thermal-print.js?v=1')) ?>"></script>
    <script>
        window.TICKET_DATA = <?= json_encode($ticketPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        (function(){
            if (typeof qrcode === 'function') {
                var qr = qrcode(0, 'M');
                qr.addData(window.TICKET_DATA.verify_url);
                qr.make();
                document.getElementById('qrSvgBox').innerHTML = qr.createSvgTag(4, 0);
            }
            if (<?= $autoPrint ? 'true' : 'false' ?>) {
                setTimeout(function(){ window.print(); }, 450);
            }
        })();
        async function doBlePrint() {
            try {
                var name = await JCCThermal.printWebBluetooth(window.TICKET_DATA);
                alert('Printed cleanly to ' + name + '!');
            } catch (e) {
                alert(e.message || 'Bluetooth print failed.');
            }
        }
    </script>
</body>
</html>
