<?php
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Online Seat Booking – ' . EXPRESS_NAME;
$showExpressNav = true;

$activeBuses = BusModel::allBuses(true);
$selectedBusId = isset($_GET['bus_id']) ? (int)$_GET['bus_id'] : (int)($activeBuses[0]['id'] ?? 1);
$selectedBus = BusModel::findBus($selectedBusId);
if (!$selectedBus || $selectedBus['status'] !== 'active') {
    $selectedBus = $activeBuses[0] ?? null;
    $selectedBusId = $selectedBus ? (int)$selectedBus['id'] : 0;
}

$travelDate = (isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date'])) ? $_GET['date'] : date('Y-m-d');
$schedules = $selectedBus ? BusModel::busSchedules($selectedBusId, true) : [];
$selectedSchedId = isset($_GET['schedule_id']) ? (int)$_GET['schedule_id'] : (int)($schedules[0]['id'] ?? 0);
$stages = $selectedBus ? BusModel::fareStages($selectedBusId) : [];
$fromStageId = isset($_GET['from_stage']) ? (int)$_GET['from_stage'] : (int)($stages[0]['id'] ?? 0);
$toStageId = isset($_GET['to_stage']) ? (int)$_GET['to_stage'] : (int)($stages[count($stages) - 1]['id'] ?? 0);

$seats = $selectedBus ? BusModel::busSeatsWithStatus($selectedBusId, $selectedSchedId ?: null, $travelDate) : [];
$rows = [];
foreach ($seats as $s) {
    $rows[(int)$s['row_number']][] = $s;
}

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    try {
        if (empty($_POST['accept_terms'])) {
            throw new RuntimeException('Please tick the box to agree to the Terms & Conditions and Privacy Policy before proceeding.');
        }
        $seatList = array_filter(array_map('trim', explode(',', (string)($_POST['selected_seats'] ?? ''))));
        $chosenSched = null;
        foreach ($schedules as $sc) {
            if ((int)$sc['id'] === (int)($_POST['schedule_id'] ?? 0)) {
                $chosenSched = $sc;
                break;
            }
        }
        $payMethod = trim($_POST['payment_method'] ?? 'cash');
        if ($payMethod === 'card' && (!class_exists('DirectPayController') || !DirectPayController::isAvailable())) {
            $payMethod = 'cash';
        }
        $result = BookingModel::createBooking([
            'bus_id'               => (int)($_POST['bus_id'] ?? 0),
            'route_id'             => (int)($chosenSched['route_id'] ?? ($selectedBus['id'] ?? 1)),
            'schedule_id'          => (int)($_POST['schedule_id'] ?? 0) ?: null,
            'travel_date'          => trim($_POST['travel_date'] ?? date('Y-m-d')),
            'boarding_stage_id'    => (int)($_POST['boarding_stage_id'] ?? 0),
            'destination_stage_id' => (int)($_POST['destination_stage_id'] ?? 0),
            'departure_time'       => $chosenSched['departure_time'] ?? null,
            'contact_name'         => trim($_POST['contact_name'] ?? ''),
            'contact_phone'        => trim($_POST['contact_phone'] ?? ''),
            'contact_email'        => trim($_POST['contact_email'] ?? ''),
            'nic_passport'         => trim($_POST['nic_passport'] ?? ''),
            'emergency_contact'    => trim($_POST['emergency_contact'] ?? ''),
            'notes'                => trim($_POST['notes'] ?? ''),
            'payment_method'       => $payMethod,
        ], $seatList);

        if ($payMethod === 'card' && class_exists('DirectPayController') && DirectPayController::isAvailable()) {
            redirect('payment-directpay.php?token=' . urlencode($result['qr_token']));
        }

        // Send Text.lk SMS for successful cash reservation (logs gracefully if disabled)
        if (class_exists('SmsController')) {
            SmsController::sendBookingSms((int)$result['id'], 'pending');
        }

        set_flash('success', 'Booking created! Reference: ' . $result['booking_ref'] . '. Payment status is Cash Pending until collected/verified.');
        redirect('ticket.php?token=' . urlencode($result['qr_token']));
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$gatewayEnabled = class_exists('DirectPayController') && DirectPayController::isAvailable();
require __DIR__ . '/includes/header.php';
?>
<link href="<?= e(url('assets/css/about.css?v=8')) ?>" rel="stylesheet">

<!-- FULL-BLEED CUSTOM BANNER HERO -->
<section class="jcc-about-hero">
    <div class="jcc-about-hero-bg" aria-hidden="true">
        <img src="<?= e(url('assets/images/booking-banner.jpg')) ?>" alt="Online Seat Booking">
        <div class="jcc-about-hero-scrim"></div>
    </div>
    <div class="container jcc-about-hero-inner">
        <span class="jcc-about-eyebrow">
            <span class="jcc-intro-badge-dot"></span>Instant QR Reservations
        </span>
        <h1>Online Seat Booking</h1>
        <p class="jcc-about-hero-lead">Choose your active express coach, route stages, travel date, and preferred seats to generate your verified electronic QR ticket.</p>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= e(url('my-bookings.php')) ?>" class="btn btn-jcc-gold px-4">
                <i class="fa-solid fa-bookmark me-2"></i>My Bookings
            </a>
            <a href="<?= e(url('fares.php')) ?>" class="btn btn-jcc-ghost px-4">
                <i class="fa-solid fa-tags me-2"></i>Check Bus Fares
            </a>
        </div>
        <div class="jcc-about-hero-meta">
            <span><i class="fa-solid fa-chair"></i>Interactive Seat Map</span>
            <span><i class="fa-solid fa-credit-card"></i>Cash &amp; DirectPay Card</span>
            <span><i class="fa-solid fa-comment-sms"></i>Instant SMS Alerts</span>
        </div>
    </div>
</section>

<!-- BOOKING WORKSPACE -->
<section class="jcc-about-band-alt" style="padding-top:2.75rem;padding-bottom:4rem">
    <div class="container">
        <!-- Bus / Schedule / Date selector -->
        <div class="jcc-exp-panel jcc-exp-panel-gold mb-4">
            <form method="get" class="row g-3 align-items-end" id="busFilterForm">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold"><i class="fa-solid fa-bus text-warning me-1"></i>Select Active Bus</label>
                    <select name="bus_id" class="form-select" onchange="this.form.submit()">
                        <?php foreach ($activeBuses as $b):
                            $bShort = bus_short_reg($b['registration_no'] ?? '');
                            $bOptLabel = str_contains((string)$b['service_name'], $bShort)
                                ? $b['service_name']
                                : ($b['service_name'] . ' (' . $b['registration_no'] . ')');
                        ?>
                            <option value="<?= (int)$b['id'] ?>" <?= (int)$b['id'] === $selectedBusId ? 'selected' : '' ?>>
                                <?= e($bOptLabel) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold"><i class="fa-solid fa-clock text-primary me-1"></i>Journey Schedule</label>
                    <select name="schedule_id" class="form-select" onchange="this.form.submit()">
                        <?php foreach ($schedules as $sc): ?>
                            <option value="<?= (int)$sc['id'] ?>" <?= (int)$sc['id'] === $selectedSchedId ? 'selected' : '' ?>>
                                <?= e($sc['schedule_name']) ?> (<?= e(format_time($sc['departure_time'])) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold"><i class="fa-solid fa-calendar-day text-warning me-1"></i>Travel Date</label>
                    <input type="date" name="date" class="form-control" value="<?= e($travelDate) ?>" min="<?= date('Y-m-d') ?>" onchange="this.form.submit()">
                </div>
                <div class="col-md-1">
                    <button type="submit" class="btn btn-jcc-navy w-100" title="Refresh Seats"><i class="fa-solid fa-rotate"></i></button>
                </div>
            </form>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger rounded-3 mb-4"><i class="fa-solid fa-triangle-exclamation me-2"></i><?= e($error) ?></div>
        <?php endif; ?>

        <?php if ($selectedBus && $stages): ?>
        <form method="post" id="bookingForm">
            <?= csrf_field() ?>
            <input type="hidden" name="bus_id" value="<?= $selectedBusId ?>">
            <input type="hidden" name="schedule_id" value="<?= $selectedSchedId ?>">
            <input type="hidden" name="travel_date" value="<?= e($travelDate) ?>">
            <input type="hidden" name="selected_seats" id="selectedSeatsInput" value="">

            <div class="row g-4">
                <!-- LEFT: Seat Map -->
                <div class="col-lg-5">
                    <div class="jcc-exp-panel h-100">
                        <div class="jcc-exp-panel-head">
                            <div>
                                <h5 class="mb-0 d-flex align-items-center gap-2"><span class="jcc-exp-step-badge">1</span>Select Your Seats</h5>
                                <small class="text-muted"><?= e($selectedBus['service_name']) ?> &bull; <?= e($selectedBus['registration_no']) ?> &bull; <?= e(format_date($travelDate)) ?></small>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap gap-3 small mb-3 justify-content-center">
                            <span><span class="seat-legend-box bg-white align-middle me-1"></span>Available</span>
                            <span><span class="seat-legend-box align-middle me-1" style="background:#1D4ED8;border-color:#0B1F3A"></span>Selected</span>
                            <span><span class="seat-legend-box align-middle me-1" style="background:#FEF3C7;border-color:#F59E0B"></span>Locked</span>
                            <span><span class="seat-legend-box align-middle me-1" style="background:#FED7AA;border-color:#EA580C"></span>Reserved</span>
                            <span><span class="seat-legend-box align-middle me-1" style="background:#DC2626;border-color:#991B1B"></span>Confirmed</span>
                        </div>

                        <div class="seat-map-wrapper">
                            <div class="seat-driver-bar">
                                <span><i class="fa-solid fa-door-open me-1"></i>Entry</span>
                                <span class="seat-driver-mark">Driver <span class="seat-wheel" aria-hidden="true"><svg viewBox="0 0 64 64"><circle cx="32" cy="32" r="26" fill="currentColor" mask="url(#jccWheel)"/><mask id="jccWheel"><rect width="64" height="64" fill="#fff"/><circle cx="32" cy="32" r="15" fill="#000"/><rect x="28.5" y="6" width="7" height="24" rx="3.5" fill="#fff"/><path d="M32 30 L12 46 L18 52 L32 39 Z" fill="#fff"/><path d="M32 30 L52 46 L46 52 L32 39 Z" fill="#fff"/><circle cx="32" cy="32" r="5.5" fill="#fff"/></mask></svg></span></span>
                            </div>
                            <?php foreach ($rows as $rowNo => $rowSeats):
                                $isBackRow = count($rowSeats) >= 5 && $rowNo === max(array_keys($rows));
                                $splitAfter = (str_starts_with((string)($selectedBus['seat_layout_type'] ?? ''), '2x2')) ? 2 : 2;
                            ?>
                                <div class="seat-row">
                                    <?php foreach ($rowSeats as $idx => $seat):
                                        $st = $seat['current_status'];
                                        $disabled = $st !== 'available';
                                        if (!$isBackRow && $idx === $splitAfter):
                                    ?>
                                        <div class="seat-aisle"></div>
                                    <?php endif; ?>
                                        <button type="button"
                                                class="seat-btn <?= e($st) ?>"
                                                data-seat="<?= e($seat['seat_number']) ?>"
                                                <?= $disabled ? 'disabled title="' . ucfirst($st) . '"' : '' ?>>
                                            <?= e($seat['seat_number']) ?>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="text-center mt-3 p-2 rounded-3 bg-light border small">
                            Selected seats: <strong id="selectedSeatsLabel" class="text-primary">None</strong>
                        </div>
                    </div>
                </div>

                <!-- RIGHT: Route Stages, Passenger Info & Summary -->
                <div class="col-lg-7 d-grid gap-4 align-content-start">
                    <div class="jcc-exp-panel">
                        <div class="jcc-exp-panel-head">
                            <h5 class="mb-0 d-flex align-items-center gap-2"><span class="jcc-exp-step-badge">2</span>Route Stages &amp; Fare</h5>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Boarding Stop *</label>
                                <select name="boarding_stage_id" id="boardingStage" class="form-select" required>
                                    <?php foreach ($stages as $s): ?>
                                        <option value="<?= (int)$s['id'] ?>" data-fare="<?= (float)$s['fare_amount'] ?>" <?= (int)$s['id'] === $fromStageId ? 'selected' : '' ?>>
                                            <?= e($s['stop_name_en']) ?><?= $s['stop_name_si'] ? ' (' . e($s['stop_name_si']) . ')' : '' ?> — <?= e(format_money($s['fare_amount'])) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Destination Stop *</label>
                                <select name="destination_stage_id" id="destStage" class="form-select" required>
                                    <?php foreach ($stages as $s): ?>
                                        <option value="<?= (int)$s['id'] ?>" data-fare="<?= (float)$s['fare_amount'] ?>" <?= (int)$s['id'] === $toStageId ? 'selected' : '' ?>>
                                            <?= e($s['stop_name_en']) ?><?= $s['stop_name_si'] ? ' (' . e($s['stop_name_si']) . ')' : '' ?> — <?= e(format_money($s['fare_amount'])) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="jcc-exp-panel">
                        <div class="jcc-exp-panel-head">
                            <h5 class="mb-0 d-flex align-items-center gap-2"><span class="jcc-exp-step-badge">3</span>Passenger Details &amp; Payment</h5>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Full Name *</label>
                                <input type="text" name="contact_name" class="form-control" required value="<?= e($_POST['contact_name'] ?? '') ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Mobile Number *</label>
                                <input type="tel" name="contact_phone" class="form-control" required placeholder="07X XXX XXXX" value="<?= e($_POST['contact_phone'] ?? '') ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Email Address</label>
                                <input type="email" name="contact_email" class="form-control" value="<?= e($_POST['contact_email'] ?? '') ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">NIC / Passport No.</label>
                                <input type="text" name="nic_passport" class="form-control" value="<?= e($_POST['nic_passport'] ?? '') ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Emergency Contact</label>
                                <input type="text" name="emergency_contact" class="form-control" value="<?= e($_POST['emergency_contact'] ?? '') ?>">
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold d-block">Payment Method *</label>
                                <div class="row g-2">
                                    <div class="col-md-6">
                                        <label class="jcc-exp-pay-card">
                                            <input type="radio" class="form-check-input mt-1" name="payment_method" value="cash" checked>
                                            <span class="small">
                                                <strong class="d-block"><i class="fa-solid fa-money-bill-wave text-success me-1"></i>Cash Payment</strong>
                                                Pay cash to conductor on boarding or at counter. Instant seat reservation &amp; SMS ticket.
                                            </span>
                                        </label>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="jcc-exp-pay-card<?= $gatewayEnabled ? '' : ' is-disabled' ?>">
                                            <input type="radio" class="form-check-input mt-1" name="payment_method" value="card" <?= $gatewayEnabled ? '' : 'disabled' ?>>
                                            <span class="small">
                                                <strong class="d-block"><i class="fa-solid fa-credit-card text-primary me-1"></i>Card Payment (DirectPay)</strong>
                                                <?= $gatewayEnabled ? 'Visa / Mastercard via DirectPay Sri Lanka (' . e(strtoupper(DirectPayController::config()['mode'])) . '). Instant confirmation &amp; SMS.' : 'Currently disabled — configure DirectPay in Admin Dashboard.' ?>
                                            </span>
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold">Additional Notes</label>
                                <textarea name="notes" class="form-control" rows="2" placeholder="Optional pickup landmark or luggage note..."></textarea>
                            </div>
                        </div>
                    </div>

                    <div class="jcc-exp-panel jcc-exp-panel-gold">
                        <div class="p-3 bg-light border rounded-3 mb-3 small">
                            <div class="fw-bold mb-1" style="color:var(--jcc-navy)">Booking Terms Acceptance</div>
                            <p class="text-muted mb-2">By proceeding with this booking, I confirm that I have reviewed the journey details, passenger information, selected seats, fare, payment conditions, cancellation and refund policy, and Jayathissa Lanka Express Passenger Booking Terms &amp; Conditions.</p>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="accept_terms" value="1" id="acceptTermsChk" required>
                                <label class="form-check-label fw-semibold" for="acceptTermsChk">
                                    I agree to the applicable <a href="<?= e(url('policy.php?type=terms')) ?>" target="_blank">Terms &amp; Conditions</a> and <a href="<?= e(url('policy.php?type=privacy')) ?>" target="_blank">Privacy Policy</a>.
                                </label>
                            </div>
                        </div>

                        <div class="jcc-exp-fare-box flex-wrap mb-3">
                            <div>
                                <small>Fare per Seat: <span id="farePerSeat">LKR 0.00</span> &bull; Seats: <span id="seatCountLabel">0</span></small>
                                <div class="jcc-exp-fare-amt tabular-nums" id="totalFareLabel">LKR 0.00</div>
                            </div>
                            <button type="submit" class="btn btn-jcc-gold btn-lg px-4 fw-bold" id="confirmBookingBtn">
                                <i class="fa-solid fa-check-circle me-2"></i>Reserve &amp; Generate Ticket
                            </button>
                        </div>

                        <?php if (!$gatewayEnabled): ?>
                            <div class="small text-muted bg-light p-2 rounded border">
                                <i class="fa-solid fa-shield-halved text-primary me-1"></i>
                                <strong>Payment Policy:</strong> Online card gateway is currently disabled in settings. Your booking will be saved as <strong>Pending Payment</strong> and will only be marked <strong>Paid / Confirmed</strong> once payment is verified.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </form>
        <?php else: ?>
            <div class="alert alert-warning rounded-3">No active fare stages are available for the selected bus yet.</div>
        <?php endif; ?>
    </div>
</section>

<?php
$extraScripts = <<<'JS'
<script>
(function(){
    const selected = new Set();
    const seatsInput = document.getElementById('selectedSeatsInput');
    const seatsLabel = document.getElementById('selectedSeatsLabel');
    const countLabel = document.getElementById('seatCountLabel');
    const fareEl = document.getElementById('farePerSeat');
    const totalEl = document.getElementById('totalFareLabel');
    const fromEl = document.getElementById('boardingStage');
    const toEl = document.getElementById('destStage');
    const form = document.getElementById('bookingForm');

    function updateSummary(){
        const list = Array.from(selected).sort((a,b)=>Number(a)-Number(b));
        seatsInput.value = list.join(',');
        seatsLabel.textContent = list.length ? list.join(', ') : 'None';
        countLabel.textContent = list.length;
        const f1 = parseFloat(fromEl?.selectedOptions[0]?.dataset.fare || 0);
        const f2 = parseFloat(toEl?.selectedOptions[0]?.dataset.fare || 0);
        const perSeat = Math.abs(f2 - f1);
        fareEl.textContent = 'LKR ' + JCCMoney.formatFixed(perSeat);
        totalEl.textContent = 'LKR ' + JCCMoney.formatFixed(perSeat * list.length);
    }

    document.querySelectorAll('.seat-btn.available').forEach(btn => {
        btn.addEventListener('click', () => {
            const seat = btn.dataset.seat;
            if (selected.has(seat)) {
                selected.delete(seat);
                btn.classList.remove('selected');
            } else {
                if (selected.size >= 10) {
                    alert('Maximum 10 seats can be booked per reservation.');
                    return;
                }
                selected.add(seat);
                btn.classList.add('selected');
            }
            updateSummary();
        });
    });

    fromEl?.addEventListener('change', updateSummary);
    toEl?.addEventListener('change', updateSummary);
    form?.addEventListener('submit', function(e){
        if (selected.size === 0) {
            e.preventDefault();
            alert('Please select at least one available seat from the seat map.');
            return;
        }
        if (fromEl.value === toEl.value) {
            e.preventDefault();
            alert('Boarding stop and destination stop must be different.');
        }
    });
    updateSummary();
})();
</script>
JS;
require __DIR__ . '/includes/footer.php';
?>
