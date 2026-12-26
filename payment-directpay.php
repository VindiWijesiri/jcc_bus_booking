<?php
/**
 * JCC.LK - DirectPay Card Payment Checkout Page
 * Hands off booking to the configured DirectPay Sri Lanka gateway (Sandbox or Live).
 * Booking is ONLY marked PAID after verified server callback (api/directpay-callback.php).
 */
require_once __DIR__ . '/includes/bootstrap.php';

$token = trim($_GET['token'] ?? '');
$booking = $token !== '' ? BookingModel::findByToken($token) : null;
if (!$booking) {
    http_response_code(404);
    exit('Booking not found.');
}
if ($booking['payment_status'] === 'paid' && $booking['booking_status'] === 'confirmed') {
    redirect('ticket.php?token=' . urlencode($booking['qr_token']));
}
if (!DirectPayController::isAvailable()) {
    set_flash('warning', 'DirectPay card gateway is not currently configured. Your booking is saved as Cash Pending.');
    redirect('ticket.php?token=' . urlencode($booking['qr_token']));
}

$dpPayload = DirectPayController::buildCheckoutPayload($booking);
$pageTitle = 'Pay by Card (DirectPay) – ' . $booking['booking_ref'];
require __DIR__ . '/includes/header.php';
?>
<div class="container py-5">
    <div class="jcc-card-static p-4 p-md-5 mx-auto" style="max-width:680px">
        <div class="d-flex justify-content-between align-items-center mb-3 border-bottom pb-3">
            <div>
                <span class="badge bg-primary-subtle text-primary"><?= e($booking['booking_ref']) ?></span>
                <span class="badge bg-<?= $dpPayload['mode']==='live'?'success':'warning text-dark' ?> ms-1"><?= e(strtoupper($dpPayload['mode'])) ?></span>
                <h4 class="fw-bold mt-2 mb-0" style="color:var(--jcc-navy)">Secure Card Payment — DirectPay</h4>
            </div>
            <i class="fa-solid fa-credit-card fa-2x text-primary"></i>
        </div>

        <div class="row g-2 small bg-light rounded p-3 mb-4 border">
            <div class="col-6"><span class="text-muted">Bus:</span><br><strong><?= e($booking['service_name']) ?> (<?= e($booking['registration_no']) ?>)</strong></div>
            <div class="col-6"><span class="text-muted">Date / Time:</span><br><strong><?= e(format_date($booking['travel_date'])) ?> &bull; <?= e(format_time($booking['departure_time'])) ?></strong></div>
            <div class="col-6"><span class="text-muted">Journey:</span><br><strong><?= e($booking['boarding_stop']) ?> → <?= e($booking['destination_stop']) ?></strong></div>
            <div class="col-6"><span class="text-muted">Seats:</span><br><strong><?= e(implode(', ', array_column($booking['seats'], 'seat_number'))) ?></strong></div>
            <div class="col-12 border-top pt-2 mt-2 d-flex justify-content-between align-items-center">
                <span class="fw-semibold">Amount Payable</span>
                <span class="fs-4 fw-bold text-primary tabular-nums">LKR <?= e(format_money($booking['total_fare'])) ?></span>
            </div>
        </div>

        <div id="card_container" class="mb-3"></div>
        <div id="dpStatus" class="alert alert-info small d-none"></div>

        <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center pt-2">
            <a href="<?= e(url('ticket.php?token=' . urlencode($booking['qr_token']))) ?>" class="btn btn-outline-secondary btn-sm">Pay Cash / View Ticket Instead</a>
            <button type="button" id="dpLaunchBtn" class="btn btn-jcc-gold fw-bold"><i class="fa-solid fa-lock me-1"></i>Launch DirectPay Checkout</button>
        </div>

        <p class="small text-muted mt-3 mb-0">
            <i class="fa-solid fa-shield-halved text-success me-1"></i>
            Processed securely by <strong>DirectPay Sri Lanka</strong>. Your booking status updates to <strong>Confirmed &amp; Paid</strong> and an SMS e-ticket is sent via <strong>Text.lk</strong> upon verified gateway confirmation.
        </p>
    </div>
</div>
<?php
$payloadJson = json_encode($dpPayload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
$sdkUrlEsc = e($dpPayload['sdkUrl']);
$extraScripts = <<<HTML
<script src="{$sdkUrlEsc}"></script>
<script>
(function(){
    const cfg = {$payloadJson};
    const statusBox = document.getElementById('dpStatus');
    const launchBtn = document.getElementById('dpLaunchBtn');
    function showMsg(type, msg){
        statusBox.className = 'alert alert-' + type + ' small';
        statusBox.textContent = msg;
    }
    function startDirectPay(){
        if (typeof DirectPayCardPayment === 'undefined') {
            showMsg('warning', 'DirectPay SDK could not be loaded (check internet connectivity or Sandbox/Live SDK URL in Admin → DirectPay & SMS Config). Your seat reservation remains saved as pending.');
            return;
        }
        try {
            DirectPayCardPayment.init({
                container: 'card_container',
                merchantId: cfg.merchantId,
                amount: cfg.amount,
                refCode: cfg.orderId,
                currency: cfg.currency,
                type: cfg.type,
                customerEmail: cfg.email,
                customerMobile: cfg.phone,
                description: cfg.description,
                debug: cfg.mode !== 'live',
                responseCallback: function(result){
                    showMsg('info', 'Payment submitted — verifying confirmation with server...');
                    setTimeout(() => { window.location.href = cfg.returnUrl; }, 2200);
                },
                errorCallback: function(err){
                    showMsg('danger', 'Card payment was cancelled or failed. You can retry or pay cash at boarding.');
                },
                logo: '',
                apiKey: cfg.apiKey
            });
            launchBtn.classList.add('d-none');
        } catch (e) {
            showMsg('danger', 'Could not initialize DirectPay: ' + e.message);
        }
    }
    launchBtn?.addEventListener('click', startDirectPay);
})();
</script>
HTML;
require __DIR__ . '/includes/footer.php';
?>
