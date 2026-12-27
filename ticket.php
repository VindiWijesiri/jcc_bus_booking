<?php
require_once __DIR__ . '/includes/bootstrap.php';

$token = trim($_GET['token'] ?? '');
$booking = $token !== '' ? BookingModel::findByToken($token) : null;
if (!$booking) {
    http_response_code(404);
    $pageTitle = 'Ticket Not Found';
    require __DIR__ . '/includes/header.php';
    echo '<div class="container py-5"><div class="alert alert-danger" data-no-popup>Invalid or missing electronic ticket token.</div></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$verifyUrl = QrController::verificationUrl($booking['qr_token']);
$seatList = implode(', ', array_column($booking['seats'], 'seat_number'));
$pageTitle = 'E-Ticket ' . $booking['booking_ref'];
require __DIR__ . '/includes/header.php';
?>
<div class="container py-5">
    <div class="text-center mb-3 no-print">
        <button onclick="window.print()" class="btn btn-jcc-navy me-2"><i class="fa-solid fa-print me-1"></i>Print / Save PDF Ticket</button>
        <a href="<?= e(url('my-bookings.php?ref=' . urlencode($booking['booking_ref']) . '&phone=' . urlencode($booking['contact_phone']))) ?>" class="btn btn-outline-primary">Manage Booking</a>
    </div>

    <div class="eticket-card">
        <div class="eticket-header d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div class="d-flex align-items-center gap-3">
                <div class="bg-white rounded-3 px-3 py-2 shadow-sm">
                    <img src="<?= e(url('assets/images/jcc-logo-light.jpg')) ?>" alt="<?= e(COMPANY_NAME) ?>" style="height:44px;width:auto;display:block">
                </div>
            </div>
            <div class="text-end">
                <div class="small text-warning fw-bold">ELECTRONIC PASSENGER TICKET</div>
                <div class="fs-4 fw-bold"><?= e($booking['booking_ref']) ?></div>
            </div>
        </div>
        <div class="p-4 p-md-5">
            <?php if ((int)$booking['is_demo'] === 1): ?>
                <div class="alert alert-warning py-2 small"><strong>DEMO TICKET:</strong> Generated from demonstration seed data.</div>
            <?php endif; ?>
            <div class="row g-4 align-items-center">
                <div class="col-md-8">
                    <div class="row g-3">
                        <div class="col-sm-6">
                            <div class="small text-muted">Service Name</div>
                            <div class="fw-bold"><?= e($booking['service_name']) ?></div>
                        </div>
                        <div class="col-sm-6">
                            <div class="small text-muted">Bus Registration</div>
                            <div class="fw-bold"><?= e($booking['registration_no']) ?></div>
                        </div>
                        <div class="col-sm-6">
                            <div class="small text-muted">Passenger Name</div>
                            <div class="fw-bold"><?= e($booking['contact_name']) ?></div>
                        </div>
                        <div class="col-sm-6">
                            <div class="small text-muted">Contact Number</div>
                            <div class="fw-bold"><?= e($booking['contact_phone']) ?></div>
                        </div>
                        <div class="col-sm-6">
                            <div class="small text-muted">Boarding Stop</div>
                            <div class="fw-bold text-primary"><?= e($booking['boarding_stop']) ?></div>
                        </div>
                        <div class="col-sm-6">
                            <div class="small text-muted">Destination Stop</div>
                            <div class="fw-bold text-primary"><?= e($booking['destination_stop']) ?></div>
                        </div>
                        <div class="col-sm-4">
                            <div class="small text-muted">Journey Date</div>
                            <div class="fw-bold"><?= e(format_date($booking['travel_date'])) ?></div>
                        </div>
                        <div class="col-sm-4">
                            <div class="small text-muted">Departure Time</div>
                            <div class="fw-bold"><?= e(format_time($booking['departure_time'])) ?></div>
                        </div>
                        <div class="col-sm-4">
                            <div class="small text-muted">Seat Number(s)</div>
                            <div class="fw-bold fs-5 text-dark"><?= e($seatList) ?></div>
                        </div>
                        <div class="col-sm-6">
                            <div class="small text-muted">Total Fare</div>
                            <div class="fw-bold fs-4 text-primary tabular-nums">LKR <?= e(format_money($booking['total_fare'])) ?></div>
                        </div>
                        <div class="col-sm-6">
                            <div class="small text-muted">Booking / Payment Status</div>
                            <span class="badge bg-<?= $booking['booking_status'] === 'confirmed' ? 'success' : ($booking['booking_status'] === 'cancelled' ? 'danger' : 'warning text-dark') ?> fs-6"><?= e(strtoupper($booking['booking_status'])) ?></span>
                            <span class="badge bg-<?= $booking['payment_status'] === 'paid' ? 'success' : 'secondary' ?> fs-6 ms-1"><?= e(strtoupper($booking['payment_status'])) ?></span>
                        </div>
                    </div>
                </div>
                <div class="col-md-4 text-center border-start">
                    <div id="ticketQr" class="d-inline-block p-2 border rounded bg-white"></div>
                    <div class="small text-muted mt-2">Scan to verify e-ticket</div>
                    <div class="fw-semibold small text-break mt-1"><?= e($booking['booking_ref']) ?></div>
                </div>
            </div>
            <hr class="my-4">
            <div class="d-flex flex-wrap justify-content-between small text-muted gap-2">
                <span>Please arrive 15 minutes before departure.</span>
                <span>Support: <?= e(get_setting('company_phone', COMPANY_PHONE)) ?> | www.jcc.lk</span>
            </div>
        </div>
    </div>
</div>
<?php
$verifyUrlJs = json_encode($verifyUrl);
$extraScripts = <<<HTML
<script src="https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.min.js"></script>
<script>
(function(){
    if (typeof qrcode !== 'function') return;
    var qr = qrcode(0, 'M');
    qr.addData({$verifyUrlJs});
    qr.make();
    document.getElementById('ticketQr').innerHTML = qr.createSvgTag(4, 2);
})();
</script>
HTML;
require __DIR__ . '/includes/footer.php';
?>
