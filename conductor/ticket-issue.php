<?php
/**
 * JCC.LK - Conductor Onboard Ticket Issue POS (Auto Fare + 80mm Bold Bluetooth Thermal Printer)
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_permission('conductor.portal');

$me = current_user();
$isSuper = is_super_admin();

if ($isSuper) {
    $myBuses = BusModel::allBuses(false);
} else {
    $stmt = db()->prepare(
        'SELECT b.* FROM buses b
         INNER JOIN conductor_bus_assignments cba ON cba.bus_id = b.id
         WHERE cba.user_id = ?
         ORDER BY b.id ASC'
    );
    $stmt->execute([(int)$me['id']]);
    $myBuses = $stmt->fetchAll();
}

$selectedBusId = isset($_GET['bus_id']) ? (int)$_GET['bus_id'] : (int)($myBuses[0]['id'] ?? 0);
$allowedIds = array_map(static fn($b) => (int)$b['id'], $myBuses);
if ($myBuses && !in_array($selectedBusId, $allowedIds, true)) {
    $selectedBusId = (int)$myBuses[0]['id'];
}
$selectedBus = $selectedBusId ? BusModel::findBus($selectedBusId) : null;
$stages = $selectedBusId ? BusModel::fareStages($selectedBusId) : [];

// AJAX POST: Issue & persist a new thermal ticket
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'issue_ticket') {
    require_csrf();
    $busId = (int)($_POST['bus_id'] ?? 0);
    if (!$isSuper && !in_array($busId, $allowedIds, true)) {
        json_response(['ok' => false, 'error' => 'Not authorised for this bus.'], 403);
    }
    $bus = BusModel::findBus($busId);
    if (!$bus) {
        json_response(['ok' => false, 'error' => 'Invalid bus selected.'], 404);
    }

    $fromId = (int)($_POST['boarding_stage_id'] ?? 0);
    $toId = (int)($_POST['destination_stage_id'] ?? 0);
    $paxFull = max(0, min(60, (int)($_POST['pax_full'] ?? 1)));
    $paxHalf = max(0, min(60, (int)($_POST['pax_half'] ?? 0)));
    $luggage = max(0, (float)parse_money($_POST['luggage_amount'] ?? '0'));
    $seatNote = mb_substr(trim((string)($_POST['seat_note'] ?? '')), 0, 60);
    $payMethod = strtolower(trim((string)($_POST['payment_method'] ?? 'cash')));
    if (!in_array($payMethod, ['cash', 'card', 'qr', 'pass'], true)) {
        $payMethod = 'cash';
    }
    $cashReceivedRaw = trim((string)($_POST['cash_received'] ?? ''));
    $cashReceived = $cashReceivedRaw !== '' ? max(0, (float)parse_money($cashReceivedRaw)) : null;

    if ($fromId === $toId) {
        json_response(['ok' => false, 'error' => 'Boarding stop and destination stop must be different.'], 422);
    }
    if ($paxFull === 0 && $paxHalf === 0 && $luggage <= 0) {
        json_response(['ok' => false, 'error' => 'Enter at least 1 passenger or a luggage ticket amount.'], 422);
    }

    $sStmt = db()->prepare('SELECT * FROM fare_stages WHERE bus_id = ? AND id IN (?, ?)');
    $sStmt->execute([$busId, $fromId, $toId]);
    $found = [];
    foreach ($sStmt->fetchAll() as $st) {
        $found[(int)$st['id']] = $st;
    }
    if (!isset($found[$fromId], $found[$toId])) {
        json_response(['ok' => false, 'error' => 'Selected fare stages do not exist for this bus.'], 422);
    }
    $fromSt = $found[$fromId];
    $toSt = $found[$toId];

    // Server-side authoritative fare calculation
    $unitFare = abs((float)$toSt['fare_amount'] - (float)$fromSt['fare_amount']);
    $isPass = ($payMethod === 'pass');
    $fareType = $isPass ? 'pass' : ($paxFull === 0 && $paxHalf > 0 ? 'half' : ($luggage > 0 && $paxFull === 0 && $paxHalf === 0 ? 'special' : 'standard'));
    $totalFare = $isPass ? 0.00 : round(($unitFare * $paxFull) + ($unitFare * 0.5 * $paxHalf) + $luggage, 2);
    $payStatus = $isPass ? 'free' : 'paid';
    $balance = ($payMethod === 'cash' && $cashReceived !== null) ? round($cashReceived - $totalFare, 2) : null;

    // 12-digit receipt reference (matching thermal format e.g. 318685460900)
    $ref = date('ymdHis') . str_pad((string)random_int(0, 99), 2, '0', STR_PAD_LEFT);
    $ref = substr($ref, -12);
    $chk = db()->prepare('SELECT COUNT(*) FROM conductor_tickets WHERE ticket_ref = ?');
    $chk->execute([$ref]);
    if ((int)$chk->fetchColumn() > 0) {
        $ref = str_pad((string)random_int(100000000000, 999999999999), 12, '0', STR_PAD_LEFT);
    }

    $qrToken = bin2hex(random_bytes(16));
    $termCode = 'JCC-POS-' . str_pad((string)$busId, 2, '0', STR_PAD_LEFT);
    $issuedAt = date('Y-m-d H:i:s');
    $travelDate = date('Y-m-d');

    db()->prepare(
        'INSERT INTO conductor_tickets
         (ticket_ref, qr_token, bus_id, conductor_user_id, conductor_name, terminal_code,
          boarding_stage_id, destination_stage_id, boarding_en, boarding_si, destination_en, destination_si,
          fare_type, pax_full, pax_half, seat_note, unit_fare, luggage_amount, total_fare,
          cash_received, balance_amount, payment_method, payment_status, travel_date, issued_at)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
    )->execute([
        $ref, $qrToken, $busId, (int)$me['id'], (string)$me['full_name'], $termCode,
        $fromId, $toId, (string)$fromSt['stop_name_en'], $fromSt['stop_name_si'] ?? null,
        (string)$toSt['stop_name_en'], $toSt['stop_name_si'] ?? null,
        $fareType, $paxFull, $paxHalf, $seatNote !== '' ? $seatNote : null,
        $unitFare, $luggage, $totalFare,
        $cashReceived, $balance, $payMethod, $payStatus, $travelDate, $issuedAt,
    ]);

    $id = (int)db()->lastInsertId();
    audit_log('issue_conductor_ticket', 'conductor_tickets', $id, null, ['ref' => $ref, 'bus_id' => $busId, 'total' => $totalFare]);

    $coachShort = preg_replace('/^EP\s*[–-]\s*/iu', '', (string)$bus['registration_no']);
    $coachShort = preg_replace('/([A-Z]+)\s+(\d+)/i', '$1 - $2', trim((string)$coachShort));

    json_response([
        'ok' => true,
        'ticket' => [
            'id'              => $id,
            'ticket_ref'      => $ref,
            'coach_no'        => $coachShort,
            'registration_no' => $bus['registration_no'],
            'conductor_name'  => (string)$me['full_name'],
            'terminal_code'   => $termCode,
            'boarding_en'     => (string)$fromSt['stop_name_en'],
            'boarding_si'     => (string)($fromSt['stop_name_si'] ?? ''),
            'destination_en'  => (string)$toSt['stop_name_en'],
            'destination_si'  => (string)($toSt['stop_name_si'] ?? ''),
            'fare_type'       => $fareType,
            'pax_full'        => $paxFull,
            'pax_half'        => $paxHalf,
            'seat_note'       => $seatNote,
            'unit_fare'       => $unitFare,
            'luggage_amount'  => $luggage,
            'total_fare'      => $totalFare,
            'cash_received'   => $cashReceived,
            'balance_amount'  => $balance,
            'payment_method'  => $payMethod,
            'payment_status'  => $payStatus,
            'date_short'      => date('d-m-y', strtotime($issuedAt)),
            'time_short'      => date('H:i:s', strtotime($issuedAt)),
            'verify_url'      => rtrim(BASE_URL, '/') . '/verify-ticket.php?token=' . urlencode($qrToken),
            'print_url'       => url('conductor/ticket-print.php?ref=' . urlencode($ref)),
            'support_phone'   => get_setting('company_phone', COMPANY_PHONE),
        ],
    ]);
}

// Today's summary & recent issued tickets for selected bus
$today = date('Y-m-d');
$summary = ['cnt' => 0, 'pax' => 0, 'total' => 0.0];
$recent = [];
if ($selectedBusId) {
    $sumStmt = db()->prepare(
        'SELECT COUNT(*) AS cnt,
                COALESCE(SUM(pax_full + pax_half), 0) AS pax,
                COALESCE(SUM(total_fare), 0) AS total
         FROM conductor_tickets
         WHERE bus_id = ? AND travel_date = ?'
    );
    $sumStmt->execute([$selectedBusId, $today]);
    $summary = $sumStmt->fetch() ?: $summary;

    $recStmt = db()->prepare(
        'SELECT ct.*, b.registration_no
         FROM conductor_tickets ct
         JOIN buses b ON b.id = ct.bus_id
         WHERE ct.bus_id = ? AND ct.travel_date = ?
         ORDER BY ct.id DESC LIMIT 25'
    );
    $recStmt->execute([$selectedBusId, $today]);
    $recent = $recStmt->fetchAll();
}
$supportPhone = get_setting('company_phone', COMPANY_PHONE);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title>Conductor Ticket POS (80mm Thermal) – JCC Express</title>
    <script>(function(){try{var t=localStorage.getItem('jcc_theme')||'light';document.documentElement.setAttribute('data-theme',t);document.documentElement.setAttribute('data-bs-theme',t);}catch(e){}})();</script>
    <link rel="icon" type="image/png" sizes="32x32" href="<?= e(url('assets/images/favicon-32.png')) ?>">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@500;600;700;800;900&family=Noto+Sans+Sinhala:wght@600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
    <link href="<?= e(url('assets/css/theme-dark.css?v=5')) ?>" rel="stylesheet">
    <link href="<?= e(url('assets/css/popup.css?v=1')) ?>" rel="stylesheet">
    <style>
        body { background: #F1F5F9; font-family: 'Inter', sans-serif; }
        .pos-header { background: linear-gradient(135deg,#071528,#0B1F3A 65%,#1D4ED8); color:#fff; border-bottom:3px solid #D4A017; }
        .pos-card { background:#fff; border:1px solid #E2E8F0; border-radius:18px; box-shadow:0 6px 20px rgba(11,31,58,.06); }
        .pax-chip {
            min-width: 48px; height: 46px; border-radius: 12px; border: 2px solid #CBD5E1;
            background: #F8FAFC; color: #0B1F3A; font-weight: 800; font-size: 1.05rem; cursor: pointer;
        }
        .pax-chip.is-active { background: #0B1F3A; border-color: #D4A017; color: #F5C542; }
        .pay-chip {
            border-radius: 12px; border: 2px solid #CBD5E1; background: #F8FAFC;
            color: #0B1F3A; font-weight: 800; padding: .55rem .5rem; font-size: .82rem; cursor: pointer; width: 100%;
        }
        .pay-chip.is-active { background: #16A34A; border-color: #15803D; color: #FFFFFF; }
        .pos-total-box {
            background: linear-gradient(135deg, #071528, #0B1F3A);
            border: 2px solid #D4A017; color: #fff; border-radius: 16px; padding: 1rem 1.25rem;
        }
        .pos-total-amt { font-size: 2.15rem; font-weight: 900; color: #F5C542; line-height: 1.1; }
        .thermal-preview-canvas {
            width: 100%; max-width: 340px; height: auto; border: 1px solid #CBD5E1;
            border-radius: 6px; box-shadow: 0 8px 24px rgba(0,0,0,.15); background: #fff;
        }
        html[data-theme="dark"] .pos-card { background:#0E131D !important; border-color:#1F2937 !important; color:#E5E7EB !important; }
        html[data-theme="dark"] .pax-chip:not(.is-active),
        html[data-theme="dark"] .pay-chip:not(.is-active) { background:#141B29; border-color:#2B3648; color:#F1F5F9; }
    </style>
</head>
<body>
<header class="pos-header py-3 sticky-top shadow-sm">
    <div class="container d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-2">
            <a href="<?= e(url('conductor/index.php?bus_id=' . $selectedBusId)) ?>" class="btn btn-sm btn-outline-light"><i class="fa-solid fa-arrow-left"></i></a>
            <div>
                <div class="fw-bold lh-1"><i class="fa-solid fa-receipt text-warning me-1"></i>Ticket Issue POS (80mm)</div>
                <div class="small text-warning" style="font-size:.72rem"><?= e($me['full_name']) ?> &bull; Bluetooth Thermal Ready</div>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <button type="button" class="jcc-theme-btn" data-theme-toggle aria-label="Toggle dark mode"><i class="fa-solid fa-moon"></i></button>
            <a href="<?= e(url('conductor/index.php?bus_id=' . $selectedBusId)) ?>" class="btn btn-sm btn-warning fw-bold"><i class="fa-solid fa-chair me-1"></i>Seat Map</a>
        </div>
    </div>
</header>

<main class="container py-3">
    <?php if (!$myBuses): ?>
        <div class="alert alert-warning">No bus has been assigned to your account yet.</div>
    <?php else: ?>
        <!-- KPI Summary Strip -->
        <div class="row g-2 mb-3">
            <div class="col-4">
                <div class="pos-card p-2 text-center">
                    <div class="fs-5 fw-black text-primary" id="kpiTickets"><?= (int)$summary['cnt'] ?></div>
                    <div class="small text-muted fw-semibold" style="font-size:.7rem">Tickets Today</div>
                </div>
            </div>
            <div class="col-4">
                <div class="pos-card p-2 text-center">
                    <div class="fs-5 fw-black text-success" id="kpiPax"><?= (int)$summary['pax'] ?></div>
                    <div class="small text-muted fw-semibold" style="font-size:.7rem">Passengers</div>
                </div>
            </div>
            <div class="col-4">
                <div class="pos-card p-2 text-center">
                    <div class="fs-6 fw-black tabular-nums" id="kpiTotal" style="color:var(--jcc-navy)">Rs. <?= e(number_format((float)$summary['total'], 2)) ?></div>
                    <div class="small text-muted fw-semibold" style="font-size:.7rem">Collection</div>
                </div>
            </div>
        </div>

        <div class="row g-3">
            <!-- LEFT: Fast Thumb-Friendly POS Form -->
            <div class="col-lg-7">
                <div class="pos-card p-3 p-md-4">
                    <form id="posForm" method="post">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="issue_ticket">

                        <!-- Bus Switcher -->
                        <div class="mb-3">
                            <label class="form-label small fw-bold mb-1">Active Coach</label>
                            <select name="bus_id" class="form-select fw-bold" onchange="window.location='ticket-issue.php?bus_id='+this.value">
                                <?php foreach ($myBuses as $b): ?>
                                    <option value="<?= (int)$b['id'] ?>" <?= (int)$b['id'] === $selectedBusId ? 'selected' : '' ?>>
                                        <?= e($b['bus_code'] . ' – ' . $b['registration_no'] . ' (' . $b['service_name'] . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <?php if (!$stages): ?>
                            <div class="alert alert-warning mb-0">No fare stages configured for this bus yet. Add fare stages in Admin Dashboard first.</div>
                        <?php else: ?>
                            <!-- Boarding / Reverse / Destination -->
                            <div class="row g-2 align-items-end mb-3">
                                <div class="col-5">
                                    <label class="form-label small fw-bold mb-1"><i class="fa-solid fa-circle-dot text-success me-1"></i>From Stop</label>
                                    <select name="boarding_stage_id" id="posFrom" class="form-select fw-semibold" required>
                                        <?php foreach ($stages as $s): ?>
                                            <option value="<?= (int)$s['id'] ?>" data-fare="<?= (float)$s['fare_amount'] ?>" data-en="<?= e($s['stop_name_en']) ?>" data-si="<?= e($s['stop_name_si'] ?? '') ?>">
                                                <?= (int)$s['stage_order'] ?>. <?= e($s['stop_name_en']) ?><?= $s['stop_name_si'] ? ' – ' . e($s['stop_name_si']) : '' ?> (<?= e(number_format((float)$s['fare_amount'], 0)) ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-2 text-center">
                                    <button type="button" class="btn btn-outline-primary w-100 fw-bold" id="swapStopsBtn" title="Reverse route"><i class="fa-solid fa-right-left"></i></button>
                                </div>
                                <div class="col-5">
                                    <label class="form-label small fw-bold mb-1"><i class="fa-solid fa-location-dot text-danger me-1"></i>To Stop</label>
                                    <select name="destination_stage_id" id="posTo" class="form-select fw-semibold" required>
                                        <?php foreach ($stages as $idx => $s): ?>
                                            <option value="<?= (int)$s['id'] ?>" data-fare="<?= (float)$s['fare_amount'] ?>" data-en="<?= e($s['stop_name_en']) ?>" data-si="<?= e($s['stop_name_si'] ?? '') ?>" <?= $idx === count($stages) - 1 ? 'selected' : '' ?>>
                                                <?= (int)$s['stage_order'] ?>. <?= e($s['stop_name_en']) ?><?= $s['stop_name_si'] ? ' – ' . e($s['stop_name_si']) : '' ?> (<?= e(number_format((float)$s['fare_amount'], 0)) ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <!-- Quick Full Passenger Buttons -->
                            <div class="mb-3">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <label class="form-label small fw-bold mb-0">Full Passengers (Standard)</label>
                                    <span class="small text-muted">Unit: <strong id="unitFareLbl" class="text-primary">Rs. 0.00</strong></span>
                                </div>
                                <div class="d-flex flex-wrap gap-2 align-items-center">
                                    <?php foreach ([1,2,3,4,5,6] as $n): ?>
                                        <button type="button" class="pax-chip<?= $n === 1 ? ' is-active' : '' ?>" data-pax-btn="<?= $n ?>"><?= $n ?></button>
                                    <?php endforeach; ?>
                                    <div class="input-group" style="width:116px">
                                        <button class="btn btn-outline-secondary fw-bold" type="button" id="paxMinus">−</button>
                                        <input type="number" name="pax_full" id="paxFull" class="form-control text-center fw-bold" value="1" min="0" max="60">
                                        <button class="btn btn-outline-secondary fw-bold" type="button" id="paxPlus">+</button>
                                    </div>
                                </div>
                            </div>

                            <!-- Half/Child, Luggage, Seat -->
                            <div class="row g-2 mb-3">
                                <div class="col-4">
                                    <label class="form-label small fw-bold mb-1">Half (50%)</label>
                                    <input type="number" name="pax_half" id="paxHalf" class="form-control fw-bold" value="0" min="0" max="60">
                                </div>
                                <div class="col-4">
                                    <label class="form-label small fw-bold mb-1">Luggage (Rs.)</label>
                                    <input type="text" name="luggage_amount" id="luggageAmt" class="form-control fw-bold money-input" value="0" inputmode="decimal">
                                </div>
                                <div class="col-4">
                                    <label class="form-label small fw-bold mb-1">Seat / Note</label>
                                    <input type="text" name="seat_note" class="form-control" placeholder="e.g. 12">
                                </div>
                            </div>

                            <!-- Payment Method -->
                            <div class="mb-3">
                                <label class="form-label small fw-bold mb-1">Payment Method</label>
                                <input type="hidden" name="payment_method" id="payMethodInput" value="cash">
                                <div class="row g-2">
                                    <div class="col-3"><button type="button" class="pay-chip is-active" data-pay="cash">CASH</button></div>
                                    <div class="col-3"><button type="button" class="pay-chip" data-pay="card">CARD</button></div>
                                    <div class="col-3"><button type="button" class="pay-chip" data-pay="qr">QR</button></div>
                                    <div class="col-3"><button type="button" class="pay-chip" data-pay="pass">PASS</button></div>
                                </div>
                            </div>

                            <!-- Cash Received & Balance Auto-Calculator -->
                            <div class="p-3 rounded-3 bg-light border mb-3" id="cashCalcBox">
                                <div class="row g-2 align-items-center">
                                    <div class="col-6">
                                        <label class="form-label small fw-bold mb-1">Cash Received (Rs.)</label>
                                        <input type="text" name="cash_received" id="cashRec" class="form-control fw-bold money-input" placeholder="Optional" inputmode="decimal">
                                    </div>
                                    <div class="col-6 text-end">
                                        <div class="small text-muted fw-bold">BALANCE / CHANGE</div>
                                        <div class="fs-4 fw-black text-success tabular-nums" id="balanceLbl">Rs. 0.00</div>
                                    </div>
                                </div>
                                <div class="d-flex flex-wrap gap-1 mt-2">
                                    <button type="button" class="btn btn-sm btn-outline-dark py-0 px-2" data-cash-quick="exact">Exact</button>
                                    <button type="button" class="btn btn-sm btn-outline-dark py-0 px-2" data-cash-quick="500">500</button>
                                    <button type="button" class="btn btn-sm btn-outline-dark py-0 px-2" data-cash-quick="1000">1,000</button>
                                    <button type="button" class="btn btn-sm btn-outline-dark py-0 px-2" data-cash-quick="2000">2,000</button>
                                    <button type="button" class="btn btn-sm btn-outline-dark py-0 px-2" data-cash-quick="5000">5,000</button>
                                </div>
                            </div>

                            <!-- Live Total & Submit -->
                            <div class="pos-total-box mb-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <div>
                                    <div class="small text-uppercase fw-bold" style="color:rgba(226,232,240,.8)">Auto-Calculated Total</div>
                                    <div class="pos-total-amt tabular-nums" id="posTotalLbl">Rs. 0.00</div>
                                </div>
                                <div class="form-check form-switch text-white small mb-0">
                                    <input class="form-check-input" type="checkbox" id="autoRawbtChk">
                                    <label class="form-check-label" for="autoRawbtChk">Auto RawBT<br><span class="opacity-75" style="font-size:.68rem">Bluetooth print</span></label>
                                </div>
                            </div>

                            <button type="submit" class="btn btn-jcc-gold btn-lg w-100 fw-black py-3 rounded-4 shadow" id="issueBtn">
                                <i class="fa-solid fa-print me-2"></i>ISSUE &amp; PRINT 80MM TICKET
                            </button>
                        <?php endif; ?>
                    </form>
                </div>
            </div>

            <!-- RIGHT: Today's Issued Tickets Log -->
            <div class="col-lg-5">
                <div class="pos-card p-3 h-100">
                    <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-2">
                        <strong class="small" style="color:var(--jcc-navy)"><i class="fa-solid fa-clock-rotate-left text-warning me-1"></i>Today's Issued Tickets</strong>
                        <span class="badge bg-primary-subtle text-primary"><?= count($recent) ?> shown</span>
                    </div>
                    <div class="list-group list-group-flush" id="recentList" style="max-height:520px;overflow-y:auto">
                        <?php foreach ($recent as $rt): ?>
                            <div class="list-group-item px-0 py-2 d-flex justify-content-between align-items-center gap-2">
                                <div class="small">
                                    <div class="fw-bold"><?= e($rt['boarding_en']) ?> → <?= e($rt['destination_en']) ?></div>
                                    <div class="text-muted" style="font-size:.73rem">
                                        #<?= e($rt['ticket_ref']) ?> &bull; <?= (int)$rt['pax_full'] + (int)$rt['pax_half'] ?> pax &bull; <?= e(date('H:i', strtotime($rt['issued_at']))) ?>
                                    </div>
                                </div>
                                <div class="text-end text-nowrap">
                                    <div class="fw-black text-primary small">Rs. <?= e(number_format((float)$rt['total_fare'], 2)) ?></div>
                                    <a href="<?= e(url('conductor/ticket-print.php?ref=' . urlencode($rt['ticket_ref']))) ?>" target="_blank" class="btn btn-sm btn-outline-dark py-0 px-2" style="font-size:.7rem"><i class="fa-solid fa-print me-1"></i>80mm</a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        <?php if (!$recent): ?>
                            <div class="text-center text-muted py-4 small" id="emptyRecent">No tickets issued yet today.</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</main>

<!-- 80MM BOLD THERMAL RECEIPT PREVIEW & BLUETOOTH PRINT MODAL -->
<div class="modal fade" id="ticketModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 overflow-hidden">
            <div class="modal-header bg-dark text-white py-2 px-3">
                <h6 class="modal-title fw-bold mb-0"><i class="fa-solid fa-receipt text-warning me-2"></i>80mm Thermal Receipt Ready</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center bg-light">
                <canvas id="thermalPreviewCanvas" class="thermal-preview-canvas mb-3"></canvas>
                <div class="row g-2">
                    <div class="col-6">
                        <button type="button" class="btn btn-success w-100 fw-bold" id="btnRawBT">
                            <i class="fa-brands fa-bluetooth-b me-1"></i>RawBT Android
                        </button>
                    </div>
                    <div class="col-6">
                        <button type="button" class="btn btn-primary w-100 fw-bold" id="btnWebBle">
                            <i class="fa-solid fa-print me-1"></i>Web Bluetooth
                        </button>
                    </div>
                    <div class="col-6">
                        <a id="btnOpenPrint80" href="#" target="_blank" class="btn btn-dark w-100 fw-bold">
                            <i class="fa-solid fa-receipt me-1"></i>Print 80mm View
                        </a>
                    </div>
                    <div class="col-6">
                        <button type="button" class="btn btn-outline-secondary w-100 fw-bold" id="btnSavePng">
                            <i class="fa-solid fa-download me-1"></i>Save PNG
                        </button>
                    </div>
                </div>
                <div class="small text-muted mt-2">
                    Android Bluetooth tip: Install free <strong>RawBT</strong> app once and pair your 80mm printer for instant bold Sinhala &amp; QR printing.
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-jcc-gold w-100 fw-black" data-bs-dismiss="modal">Next Ticket &rarr;</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.min.js"></script>
<script src="<?= e(url('assets/js/money-format.js')) ?>"></script>
<script src="<?= e(url('assets/js/theme-lang.js')) ?>" defer></script>
<script src="<?= e(url('assets/js/popup.js?v=1')) ?>"></script>
<script src="<?= e(url('assets/js/thermal-print.js?v=1')) ?>"></script>
<script>
(function(){
    const fromEl = document.getElementById('posFrom');
    const toEl = document.getElementById('posTo');
    const paxFullEl = document.getElementById('paxFull');
    const paxHalfEl = document.getElementById('paxHalf');
    const luggageEl = document.getElementById('luggageAmt');
    const payInput = document.getElementById('payMethodInput');
    const cashRecEl = document.getElementById('cashRec');
    const unitLbl = document.getElementById('unitFareLbl');
    const totalLbl = document.getElementById('posTotalLbl');
    const balLbl = document.getElementById('balanceLbl');
    const form = document.getElementById('posForm');
    const autoChk = document.getElementById('autoRawbtChk');
    let currentTicket = null;
    let currentTotal = 0;

    if (autoChk) {
        autoChk.checked = localStorage.getItem('jcc_auto_rawbt') === '1';
        autoChk.addEventListener('change', () => localStorage.setItem('jcc_auto_rawbt', autoChk.checked ? '1' : '0'));
    }

    function num(v) {
        return parseFloat(String(v || '0').replace(/,/g, '')) || 0;
    }
    function rs(v) {
        return 'Rs. ' + Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function calc() {
        if (!fromEl || !toEl) return;
        const f = parseFloat(fromEl.selectedOptions[0]?.dataset.fare || 0);
        const t = parseFloat(toEl.selectedOptions[0]?.dataset.fare || 0);
        const unit = Math.abs(t - f);
        const full = Math.max(0, parseInt(paxFullEl?.value || '0', 10) || 0);
        const half = Math.max(0, parseInt(paxHalfEl?.value || '0', 10) || 0);
        const lug = Math.max(0, num(luggageEl?.value));
        const isPass = (payInput?.value === 'pass');
        currentTotal = isPass ? 0 : (unit * full) + (unit * 0.5 * half) + lug;

        if (unitLbl) unitLbl.textContent = rs(unit);
        if (totalLbl) totalLbl.textContent = rs(currentTotal);

        const rec = num(cashRecEl?.value);
        if (balLbl) {
            const diff = rec > 0 ? (rec - currentTotal) : 0;
            balLbl.textContent = rs(Math.max(0, diff));
            balLbl.className = 'fs-4 fw-black tabular-nums ' + (rec > 0 && diff < 0 ? 'text-danger' : 'text-success');
        }

        document.querySelectorAll('[data-pax-btn]').forEach(b => {
            b.classList.toggle('is-active', parseInt(b.dataset.paxBtn, 10) === full);
        });
    }

    document.querySelectorAll('[data-pax-btn]').forEach(b => {
        b.addEventListener('click', () => { paxFullEl.value = b.dataset.paxBtn; calc(); });
    });
    document.getElementById('paxMinus')?.addEventListener('click', () => {
        paxFullEl.value = Math.max(0, (parseInt(paxFullEl.value || '0', 10) || 0) - 1);
        calc();
    });
    document.getElementById('paxPlus')?.addEventListener('click', () => {
        paxFullEl.value = Math.min(60, (parseInt(paxFullEl.value || '0', 10) || 0) + 1);
        calc();
    });
    document.getElementById('swapStopsBtn')?.addEventListener('click', () => {
        const tmp = fromEl.selectedIndex;
        fromEl.selectedIndex = toEl.selectedIndex;
        toEl.selectedIndex = tmp;
        calc();
    });
    document.querySelectorAll('[data-pay]').forEach(btn => {
        btn.addEventListener('click', () => {
            payInput.value = btn.dataset.pay;
            document.querySelectorAll('[data-pay]').forEach(b => b.classList.toggle('is-active', b === btn));
            document.getElementById('cashCalcBox')?.classList.toggle('d-none', btn.dataset.pay !== 'cash');
            calc();
        });
    });
    document.querySelectorAll('[data-cash-quick]').forEach(btn => {
        btn.addEventListener('click', () => {
            const val = btn.dataset.cashQuick === 'exact' ? currentTotal : parseFloat(btn.dataset.cashQuick);
            cashRecEl.value = Number(val).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
            calc();
        });
    });

    [fromEl, toEl, paxFullEl, paxHalfEl, luggageEl, cashRecEl].forEach(el => {
        el?.addEventListener('input', calc);
        el?.addEventListener('change', calc);
    });
    calc();

    form?.addEventListener('submit', async function(e) {
        e.preventDefault();
        const btn = document.getElementById('issueBtn');
        btn.disabled = true;
        try {
            const fd = new FormData(form);
            fd.set('luggage_amount', String(num(luggageEl?.value)));
            fd.set('cash_received', cashRecEl?.value ? String(num(cashRecEl.value)) : '');
            const res = await fetch(window.location.href, { method: 'POST', body: fd });
            const d = await res.json();
            if (!d.ok) {
                JCCPopup.error(d.error || 'Could not issue ticket.');
                return;
            }
            currentTicket = d.ticket;

            // Render crisp 80mm bold receipt onto preview canvas
            const cv = document.getElementById('thermalPreviewCanvas');
            JCCThermal.renderCanvas(currentTicket, cv);
            document.getElementById('btnOpenPrint80').href = currentTicket.print_url;

            // Update KPIs + recent list live
            const kt = document.getElementById('kpiTickets');
            const kp = document.getElementById('kpiPax');
            const kTot = document.getElementById('kpiTotal');
            if (kt) kt.textContent = String((parseInt(kt.textContent || '0', 10) || 0) + 1);
            if (kp) kp.textContent = String((parseInt(kp.textContent || '0', 10) || 0) + currentTicket.pax_full + currentTicket.pax_half);
            if (kTot) {
                const prev = num(kTot.textContent.replace('Rs.', ''));
                kTot.textContent = rs(prev + currentTicket.total_fare);
            }
            document.getElementById('emptyRecent')?.remove();
            const listEl = document.getElementById('recentList');
            if (listEl) {
                const row = document.createElement('div');
                row.className = 'list-group-item px-0 py-2 d-flex justify-content-between align-items-center gap-2';
                row.innerHTML = '<div class="small"><div class="fw-bold"></div><div class="text-muted" style="font-size:.73rem"></div></div>'
                    + '<div class="text-end text-nowrap"><div class="fw-black text-primary small"></div><a target="_blank" class="btn btn-sm btn-outline-dark py-0 px-2" style="font-size:.7rem"><i class="fa-solid fa-print me-1"></i>80mm</a></div>';
                row.querySelector('.fw-bold').textContent = currentTicket.boarding_en + ' → ' + currentTicket.destination_en;
                row.querySelector('.text-muted').textContent = '#' + currentTicket.ticket_ref + ' • ' + (currentTicket.pax_full + currentTicket.pax_half) + ' pax • ' + currentTicket.time_short.slice(0, 5);
                row.querySelector('.text-primary').textContent = rs(currentTicket.total_fare);
                row.querySelector('a').href = currentTicket.print_url;
                listEl.prepend(row);
            }

            // Reset cash received & luggage for next passenger (keep boarding stop!)
            if (cashRecEl) cashRecEl.value = '';
            if (luggageEl) luggageEl.value = '0';
            if (paxHalfEl) paxHalfEl.value = '0';
            calc();

            const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('ticketModal'));
            modal.show();

            if (autoChk?.checked) {
                setTimeout(() => JCCThermal.printRawBT(currentTicket), 250);
            }
        } catch (err) {
            JCCPopup.error('Network error while issuing ticket.');
        } finally {
            btn.disabled = false;
        }
    });

    document.getElementById('btnRawBT')?.addEventListener('click', () => {
        if (currentTicket) JCCThermal.printRawBT(currentTicket);
    });
    document.getElementById('btnWebBle')?.addEventListener('click', async () => {
        if (!currentTicket) return;
        try {
            const name = await JCCThermal.printWebBluetooth(currentTicket);
            JCCPopup.success('Printed to ' + name + '!');
        } catch (err) {
            JCCPopup.error(err.message || 'Bluetooth printing failed.');
        }
    });
    document.getElementById('btnSavePng')?.addEventListener('click', () => {
        if (currentTicket) JCCThermal.downloadPng(currentTicket);
    });
})();
</script>
</body>
</html>
