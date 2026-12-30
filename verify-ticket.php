<?php
/**
 * JCC.LK - Public QR Verification for Conductor-Issued 80mm Thermal Tickets
 */
require_once __DIR__ . '/includes/bootstrap.php';

$token = trim($_GET['token'] ?? '');
$ticket = null;
if ($token !== '') {
    $stmt = db()->prepare(
        'SELECT ct.*, b.registration_no, b.bus_code, b.service_name
         FROM conductor_tickets ct
         JOIN buses b ON b.id = ct.bus_id
         WHERE ct.qr_token = ? LIMIT 1'
    );
    $stmt->execute([$token]);
    $ticket = $stmt->fetch();
}

$pageTitle = $ticket ? ('Verified Ticket #' . $ticket['ticket_ref'] . ' – ' . EXPRESS_NAME) : ('Ticket Verification – ' . EXPRESS_NAME);
require __DIR__ . '/includes/header.php';
?>
<link href="<?= e(url('assets/css/about.css?v=10')) ?>" rel="stylesheet">
<section class="jcc-about-band-alt" style="min-height:65vh;padding:3.5rem 0">
    <div class="container">
        <?php if (!$ticket): ?>
            <div class="jcc-exp-panel p-5 text-center mx-auto" style="max-width:540px">
                <div class="jcc-value-icon mx-auto mb-3" style="color:#DC2626;background:rgba(220,38,38,.12);border-color:rgba(220,38,38,.3)"><i class="fa-solid fa-circle-xmark"></i></div>
                <h3 class="fw-bold mb-2">Ticket Not Found</h3>
                <p class="text-muted mb-4">This QR verification code is invalid or missing. Please contact our transport hotline if you need assistance.</p>
                <a href="<?= e(url('express.php')) ?>" class="btn btn-jcc-navy px-4">Go to Express Home</a>
            </div>
        <?php else:
            $totalPax = (int)$ticket['pax_full'] + (int)$ticket['pax_half'];
            $isPaid = ($ticket['payment_status'] === 'paid' || $ticket['payment_status'] === 'free');
        ?>
            <div class="jcc-exp-schedule-card mx-auto" style="max-width:600px">
                <div class="jcc-exp-bus-head text-center py-4">
                    <div class="mb-2">
                        <span class="badge bg-<?= $isPaid ? 'success' : 'warning text-dark' ?> fs-6 px-3 py-2 rounded-pill">
                            <i class="fa-solid fa-<?= $isPaid ? 'circle-check' : 'clock' ?> me-1"></i>
                            OFFICIAL TICKET &bull; <?= e(strtoupper($ticket['payment_status'])) ?>
                        </span>
                    </div>
                    <h3 class="fw-bold mb-1" style="font-family:var(--jcc-display);color:#fff"><?= e($ticket['boarding_en']) ?> → <?= e($ticket['destination_en']) ?></h3>
                    <?php if (!empty($ticket['boarding_si']) || !empty($ticket['destination_si'])): ?>
                        <div class="small" style="color:rgba(245,197,66,.95)"><?= e($ticket['boarding_si'] ?: $ticket['boarding_en']) ?> → <?= e($ticket['destination_si'] ?: $ticket['destination_en']) ?></div>
                    <?php endif; ?>
                </div>
                <div class="p-4">
                    <div class="jcc-exp-spec-grid mb-3">
                        <div class="jcc-exp-spec-item"><small>Coach No</small><strong><?= e($ticket['registration_no']) ?></strong></div>
                        <div class="jcc-exp-spec-item"><small>Reference</small><strong><?= e($ticket['ticket_ref']) ?></strong></div>
                        <div class="jcc-exp-spec-item"><small>Issued Date &amp; Time</small><strong><?= e(date('d M Y, H:i:s', strtotime($ticket['issued_at']))) ?></strong></div>
                        <div class="jcc-exp-spec-item"><small>Passengers</small><strong><?= $totalPax ?> PAX (<?= e(ucfirst($ticket['fare_type'])) ?>)</strong></div>
                        <div class="jcc-exp-spec-item"><small>Authorized Conductor</small><strong><?= e($ticket['conductor_name']) ?></strong></div>
                        <div class="jcc-exp-spec-item"><small>Payment</small><strong><?= e(strtoupper($ticket['payment_method'])) ?> / <?= e(strtoupper($ticket['payment_status'])) ?></strong></div>
                    </div>
                    <div class="jcc-exp-fare-box">
                        <div>
                            <small>Total Fare Paid</small>
                            <div class="jcc-exp-fare-amt tabular-nums">Rs. <?= e(number_format((float)$ticket['total_fare'], 2)) ?></div>
                        </div>
                        <span class="badge bg-warning text-dark px-3 py-2"><?= e($ticket['terminal_code']) ?></span>
                    </div>
                    <div class="text-center small text-muted mt-3">
                        Issued by <strong><?= e(COMPANY_NAME) ?></strong> &bull; Hotline: <strong><?= e(get_setting('company_phone', COMPANY_PHONE)) ?></strong>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
