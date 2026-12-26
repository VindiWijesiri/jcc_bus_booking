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

require __DIR__ . '/includes/header.php';
?>
<div class="jcc-page-header">
    <div class="container">
        <h1>My Bookings</h1>
        <p class="mb-0 opacity-75">Verify your reservation to download your PDF ticket, check payment history, or request changes.</p>
    </div>
</div>
<div class="container py-5">
    <div class="jcc-card-static p-4 mb-4" style="max-width:760px;margin:0 auto">
        <form method="get" class="row g-3 align-items-end">
            <div class="col-md-5">
                <label class="form-label small fw-semibold">Booking Reference</label>
                <input type="text" name="ref" class="form-control" placeholder="e.g. JCC-DEMO-002" value="<?= e($ref) ?>" required>
            </div>
            <div class="col-md-5">
                <label class="form-label small fw-semibold">Registered Mobile Number</label>
                <input type="tel" name="phone" class="form-control" placeholder="e.g. 0770000002" value="<?= e($phone) ?>" required>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-jcc-navy w-100">Find</button>
            </div>
        </form>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger mx-auto" style="max-width:760px"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($booking): ?>
        <div class="jcc-card-static p-4 p-lg-5 mx-auto" style="max-width:860px">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4 border-bottom pb-3">
                <div>
                    <span class="badge bg-primary-subtle text-primary"><?= e($booking['booking_ref']) ?></span>
                    <h4 class="fw-bold mt-2 mb-1" style="color:var(--jcc-navy)"><?= e($booking['service_name']) ?></h4>
                    <div class="small text-muted"><?= e($booking['registration_no']) ?> &bull; <?= e($booking['boarding_stop']) ?> → <?= e($booking['destination_stop']) ?></div>
                </div>
                <div class="text-lg-end">
                    <span class="badge bg-<?= $booking['booking_status'] === 'confirmed' ? 'success' : ($booking['booking_status'] === 'cancelled' ? 'danger' : 'warning text-dark') ?> fs-6 text-uppercase"><?= e($booking['booking_status']) ?></span>
                    <div class="small mt-1">Payment: <strong class="text-uppercase"><?= e($booking['payment_status']) ?></strong></div>
                </div>
            </div>

            <div class="row g-3 small mb-4">
                <div class="col-sm-4"><span class="text-muted">Travel Date</span><br><strong><?= e(format_date($booking['travel_date'])) ?></strong></div>
                <div class="col-sm-4"><span class="text-muted">Departure Time</span><br><strong><?= e(format_time($booking['departure_time'])) ?></strong></div>
                <div class="col-sm-4"><span class="text-muted">Seats Reserved</span><br><strong><?= e(implode(', ', array_column($booking['seats'], 'seat_number'))) ?></strong></div>
                <div class="col-sm-4"><span class="text-muted">Passenger Name</span><br><strong><?= e($booking['contact_name']) ?></strong></div>
                <div class="col-sm-4"><span class="text-muted">Mobile</span><br><strong><?= e($booking['contact_phone']) ?></strong></div>
                <div class="col-sm-4"><span class="text-muted">Total Fare</span><br><strong class="text-primary fs-6">LKR <?= e(format_money($booking['total_fare'])) ?></strong></div>
            </div>

            <div class="d-flex flex-wrap gap-2 mb-4">
                <a href="<?= e(url('ticket.php?token=' . urlencode($booking['qr_token']))) ?>" class="btn btn-jcc-gold"><i class="fa-solid fa-qrcode me-1"></i>View / Print E-Ticket (PDF)</a>
            </div>

            <!-- Payment History -->
            <h6 class="fw-bold mb-2">Payment History</h6>
            <div class="table-responsive mb-4">
                <table class="table table-sm table-bordered">
                    <thead class="table-light"><tr><th>Payment Ref</th><th>Method</th><th>Amount (LKR)</th><th>Status</th><th>Date</th></tr></thead>
                    <tbody>
                        <?php foreach ($booking['payments'] as $pay): ?>
                            <tr>
                                <td><?= e($pay['payment_ref']) ?></td>
                                <td><?= e(ucwords(str_replace('_', ' ', $pay['payment_method']))) ?></td>
                                <td class="tabular-nums"><?= e(format_money($pay['amount'])) ?></td>
                                <td><span class="badge bg-<?= $pay['status'] === 'paid' ? 'success' : ($pay['status'] === 'failed' ? 'danger' : 'warning text-dark') ?>"><?= e(strtoupper($pay['status'])) ?></span></td>
                                <td><?= e(format_date($pay['paid_at'] ?: $pay['created_at'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$booking['payments']): ?><tr><td colspan="5" class="text-muted text-center">No payment transactions recorded.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Request Cancellation / Change -->
            <?php if ($booking['booking_status'] !== 'cancelled'): ?>
                <div class="p-3 rounded-3 bg-light border mb-3">
                    <h6 class="fw-bold mb-2">Request Cancellation, Date Change, or Seat Change</h6>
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
                            <button type="submit" class="btn btn-jcc-navy w-100">Submit</button>
                        </div>
                    </form>
                </div>
            <?php endif; ?>

            <?php if ($booking['requests']): ?>
                <h6 class="fw-bold mb-2">Submitted Requests</h6>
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
    <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
