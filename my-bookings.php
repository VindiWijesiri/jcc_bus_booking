<?php
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'My Bookings – ' . EXPRESS_NAME;
$showExpressNav = true;

$booking = null;
$error = null;
$ref = trim($_GET['ref'] ?? $_POST['booking_ref'] ?? '');
$phone = trim($_GET['phone'] ?? $_POST['contact_phone'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_request'])) {
    require_csrf();
    $reqBooking = BookingModel::findByRef($ref, $phone);
    if ($reqBooking) {
        $reqType = $_POST['request_type'] ?? 'cancellation';
        $details = trim($_POST['requested_details'] ?? '');
        if (in_array($reqType, ['cancellation', 'date_change', 'seat_change'], true) && $details !== '') {
            db()->prepare('INSERT INTO booking_requests (booking_id, request_type, requested_details) VALUES (?, ?, ?)')
                ->execute([(int)$reqBooking['id'], $reqType, $details]);
            add_notification('warning', 'Passenger Booking Request', $reqBooking['booking_ref'] . ' requested: ' . str_replace('_', ' ', $reqType), 'admin/bookings/index.php?search=' . urlencode($reqBooking['booking_ref']));
            audit_log('booking_request', 'bookings', (int)$reqBooking['id'], null, ['type' => $reqType, 'details' => $details]);
            set_flash('success', 'Your request has been submitted and is awaiting review by our team.');
        }
        $booking = BookingModel::findByRef($ref, $phone);
    } else {
        $error = 'Verification failed. Please check your booking reference and mobile number.';
    }
} elseif ($ref !== '' && $phone !== '') {
    $booking = BookingModel::findByRef($ref, $phone);
    if (!$booking) {
        $error = 'No matching booking found for that reference and mobile number.';
    }
}

$sitePhone = get_setting('company_phone', COMPANY_PHONE);
require __DIR__ . '/includes/header.php';
?>
<link href="<?= e(url('assets/css/about.css?v=8')) ?>" rel="stylesheet">

<!-- FULL-BLEED CUSTOM BANNER HERO -->
<section class="jcc-about-hero">
    <div class="jcc-about-hero-bg" aria-hidden="true">
        <img src="<?= e(url('assets/images/my-bookings-banner.jpg?v=2')) ?>" alt="My Bookings Portal" style="object-position:center 40%">
        <div class="jcc-about-hero-scrim"></div>
    </div>
    <div class="container jcc-about-hero-inner">
        <span class="jcc-about-eyebrow">
            <span class="jcc-intro-badge-dot"></span>Passenger Self-Service
        </span>
        <h1>My Bookings</h1>
        <p class="jcc-about-hero-lead">Retrieve your reservation securely with your booking reference and registered mobile number to download your QR e-ticket, inspect payment history, or request changes.</p>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= e(url('booking.php')) ?>" class="btn btn-jcc-gold px-4">
                <i class="fa-solid fa-ticket me-2"></i>New Seat Booking
            </a>
            <a href="<?= e(url('faq.php')) ?>" class="btn btn-jcc-ghost px-4">
                <i class="fa-solid fa-circle-question me-2"></i>Booking Help &amp; FAQ
            </a>
        </div>
        <div class="jcc-about-hero-meta">
            <span><i class="fa-solid fa-qrcode"></i>PDF &amp; Mobile E-Tickets</span>
            <span><i class="fa-solid fa-shield-halved"></i>Mobile-Verified Access</span>
            <span><i class="fa-solid fa-phone"></i><?= e($sitePhone) ?></span>
        </div>
    </div>
</section>

<!-- LOOKUP & RESULT BAND -->
<section class="jcc-about-band-alt" style="padding-top:3rem;padding-bottom:4.25rem">
    <div class="container">
        <div class="jcc-exp-panel jcc-exp-panel-gold mx-auto mb-4" style="max-width:820px">
            <div class="jcc-exp-panel-head">
                <div>
                    <h4 class="mb-0"><i class="fa-solid fa-magnifying-glass text-warning me-2"></i>Retrieve Your Reservation</h4>
                    <small class="text-muted">Enter the booking reference and mobile number used during checkout.</small>
                </div>
            </div>
            <form method="get" class="row g-3 align-items-end">
                <div class="col-md-5">
                    <label class="form-label small fw-semibold">Booking Reference *</label>
                    <input type="text" name="ref" class="form-control" placeholder="e.g. JCC-DEMO-002" value="<?= e($ref) ?>" required>
                </div>
                <div class="col-md-5">
                    <label class="form-label small fw-semibold">Registered Mobile Number *</label>
                    <input type="tel" name="phone" class="form-control" placeholder="e.g. 0770000002" value="<?= e($phone) ?>" required>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-jcc-navy w-100 fw-semibold">Find</button>
                </div>
            </form>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger rounded-3 mx-auto mb-4" style="max-width:820px"><i class="fa-solid fa-circle-exclamation me-2"></i><?= e($error) ?></div>
        <?php endif; ?>

        <?php if ($booking): ?>
            <div class="jcc-exp-schedule-card mx-auto" style="max-width:880px">
                <div class="jcc-exp-bus-head d-flex flex-wrap justify-content-between align-items-start gap-3">
                    <div>
                        <span class="badge bg-warning text-dark mb-2"><?= e($booking['booking_ref']) ?></span>
                        <h3 class="fw-bold mb-1" style="font-family:var(--jcc-display);font-size:1.25rem;color:#fff"><?= e($booking['service_name']) ?></h3>
                        <div class="small" style="color:rgba(226,232,240,.85)"><?= e($booking['registration_no']) ?> &bull; <?= e($booking['boarding_stop']) ?> → <?= e($booking['destination_stop']) ?></div>
                    </div>
                    <div class="text-lg-end">
                        <span class="badge bg-<?= $booking['booking_status'] === 'confirmed' ? 'success' : ($booking['booking_status'] === 'cancelled' ? 'danger' : 'warning text-dark') ?> fs-6 text-uppercase px-3 py-2"><?= e($booking['booking_status']) ?></span>
                        <div class="small mt-2" style="color:rgba(226,232,240,.85)">Payment: <strong class="text-uppercase text-warning"><?= e($booking['payment_status']) ?></strong></div>
                    </div>
                </div>

                <div class="p-4 p-lg-5">
                    <div class="jcc-exp-spec-grid mb-4" style="grid-template-columns:repeat(auto-fit,minmax(180px,1fr))">
                        <div class="jcc-exp-spec-item"><small>Travel Date</small><strong><?= e(format_date($booking['travel_date'])) ?></strong></div>
                        <div class="jcc-exp-spec-item"><small>Departure Time</small><strong><?= e(format_time($booking['departure_time'])) ?></strong></div>
                        <div class="jcc-exp-spec-item"><small>Seats Reserved</small><strong><?= e(implode(', ', array_column($booking['seats'], 'seat_number'))) ?></strong></div>
                        <div class="jcc-exp-spec-item"><small>Passenger Name</small><strong><?= e($booking['contact_name']) ?></strong></div>
                        <div class="jcc-exp-spec-item"><small>Mobile Number</small><strong><?= e($booking['contact_phone']) ?></strong></div>
                        <div class="jcc-exp-spec-item"><small>Total Fare</small><strong class="text-primary">LKR <?= e(format_money($booking['total_fare'])) ?></strong></div>
                    </div>

                    <div class="d-flex flex-wrap gap-2 mb-4">
                        <a href="<?= e(url('ticket.php?token=' . urlencode($booking['qr_token']))) ?>" class="btn btn-jcc-gold fw-bold px-4"><i class="fa-solid fa-qrcode me-2"></i>View / Print E-Ticket (PDF)</a>
                    </div>

                    <!-- Payment History -->
                    <h6 class="fw-bold mb-2" style="color:var(--jcc-navy);font-family:var(--jcc-display)">Payment History</h6>
                    <div class="table-responsive mb-4">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light"><tr><th>Payment Ref</th><th>Method</th><th class="text-end">Amount (LKR)</th><th>Status</th><th>Date</th></tr></thead>
                            <tbody>
                                <?php foreach ($booking['payments'] as $pay): ?>
                                    <tr>
                                        <td class="fw-semibold"><?= e($pay['payment_ref']) ?></td>
                                        <td><?= e(ucwords(str_replace('_', ' ', $pay['payment_method']))) ?></td>
                                        <td class="text-end tabular-nums"><?= e(format_money($pay['amount'])) ?></td>
                                        <td><span class="badge bg-<?= $pay['status'] === 'paid' ? 'success' : ($pay['status'] === 'failed' ? 'danger' : 'warning text-dark') ?>"><?= e(strtoupper($pay['status'])) ?></span></td>
                                        <td><?= e(format_date($pay['paid_at'] ?: $pay['created_at'])) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (!$booking['payments']): ?><tr><td colspan="5" class="text-muted text-center py-3">No payment transactions recorded.</td></tr><?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Request Cancellation / Change -->
                    <?php if ($booking['booking_status'] !== 'cancelled'): ?>
                        <div class="jcc-exp-timetable-box mb-3">
                            <h6 class="fw-bold mb-2" style="color:var(--jcc-navy)">Request Cancellation, Date Change, or Seat Change</h6>
                            <form method="post" class="row g-2">
                                <?= csrf_field() ?>
                                <input type="hidden" name="submit_request" value="1">
                                <input type="hidden" name="booking_ref" value="<?= e($booking['booking_ref']) ?>">
                                <input type="hidden" name="contact_phone" value="<?= e($phone) ?>">
                                <div class="col-md-4">
                                    <select name="request_type" class="form-select">
                                        <option value="cancellation">Cancellation Request</option>
                                        <option value="date_change">Date Change Request</option>
                                        <option value="seat_change">Seat Change Request</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <input type="text" name="requested_details" class="form-control" placeholder="State reason, new date, or requested seat..." required>
                                </div>
                                <div class="col-md-2">
                                    <button type="submit" class="btn btn-jcc-navy w-100 fw-semibold">Submit</button>
                                </div>
                            </form>
                        </div>
                    <?php endif; ?>

                    <?php if ($booking['requests']): ?>
                        <h6 class="fw-bold mb-2" style="color:var(--jcc-navy)">Submitted Requests</h6>
                        <ul class="list-group list-group-flush small">
                            <?php foreach ($booking['requests'] as $req): ?>
                                <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                                    <div><strong><?= e(ucwords(str_replace('_', ' ', $req['request_type']))) ?>:</strong> <?= e($req['requested_details']) ?></div>
                                    <span class="badge bg-<?= $req['status'] === 'approved' ? 'success' : ($req['status'] === 'rejected' ? 'danger' : 'warning text-dark') ?>"><?= e(strtoupper($req['status'])) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        <?php else: ?>
            <div class="row g-3 mx-auto" style="max-width:820px">
                <div class="col-md-4"><div class="jcc-exp-step"><b>01</b><h5>Find Your Ref</h5><p>Check your SMS confirmation or e-ticket email for your unique JCC booking reference.</p></div></div>
                <div class="col-md-4"><div class="jcc-exp-step"><b>02</b><h5>Download E-Ticket</h5><p>View or print your QR-verified ticket anytime before boarding your express coach.</p></div></div>
                <div class="col-md-4"><div class="jcc-exp-step"><b>03</b><h5>Request Changes</h5><p>Submit cancellation, date change, or seat modification requests directly to our team.</p></div></div>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
