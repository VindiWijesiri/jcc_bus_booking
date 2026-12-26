<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('bookings.view');

$pageTitle = 'Bus Booking Management';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && has_permission('bookings.manage')) {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $bkId = (int)($_POST['booking_id'] ?? 0);
    if ($action === 'confirm_paid') {
        db()->prepare("UPDATE bookings SET booking_status='confirmed', payment_status='paid' WHERE id=?")->execute([$bkId]);
        db()->prepare("UPDATE booking_seats SET seat_status='confirmed', lock_expires_at=NULL WHERE booking_id=? AND seat_status IN ('locked','reserved')")->execute([$bkId]);
        db()->prepare("UPDATE payments SET status='paid', verified_by=?, verified_at=NOW(), paid_at=NOW() WHERE booking_id=?")->execute([current_user()['id'], $bkId]);
        $smsRes = SmsController::sendBookingSms($bkId, 'confirmed');
        audit_log('confirm_booking_paid', 'bookings', $bkId, null, ['sms_status' => $smsRes['status'] ?? 'n/a']);
        set_flash('success', 'Booking confirmed & payment verified as PAID.' . (($smsRes['ok'] ?? false) ? ' Confirmation SMS sent via Text.lk!' : ''));
    } elseif ($action === 'cancel') {
        db()->prepare("UPDATE bookings SET booking_status='cancelled' WHERE id=?")->execute([$bkId]);
        db()->prepare("UPDATE booking_seats SET seat_status='cancelled', lock_key=NULL WHERE booking_id=?")->execute([$bkId]);
        audit_log('cancel_booking', 'bookings', $bkId);
        set_flash('warning', 'Booking cancelled and seat(s) released.');
    } elseif ($action === 'handle_request') {
        $reqId = (int)($_POST['request_id'] ?? 0);
        $st = in_array($_POST['status'] ?? 'approved', ['approved','rejected'], true) ? $_POST['status'] : 'approved';
        db()->prepare('UPDATE booking_requests SET status=?, admin_response=?, handled_by=?, handled_at=NOW() WHERE id=?')
            ->execute([$st, trim($_POST['admin_response'] ?? ''), current_user()['id'], $reqId]);
        set_flash('success', "Request marked $st.");
    }
    redirect('admin/bookings/index.php');
}

BookingModel::releaseExpiredLocks();
$search = trim($_GET['search'] ?? '');
$sql = 'SELECT bk.*, b.bus_code, b.registration_no,
               GROUP_CONCAT(bs.seat_number ORDER BY CAST(bs.seat_number AS UNSIGNED) SEPARATOR ", ") AS seat_list
        FROM bookings bk
        INNER JOIN buses b ON b.id = bk.bus_id
        LEFT JOIN booking_seats bs ON bs.booking_id = bk.id
        WHERE 1=1';
$params = [];
if ($search !== '') {
    $sql .= ' AND (bk.booking_ref LIKE ? OR bk.contact_name LIKE ? OR bk.contact_phone LIKE ?)';
    $params = ["%$search%", "%$search%", "%$search%"];
}
$sql .= ' GROUP BY bk.id ORDER BY bk.created_at DESC LIMIT 100';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$bookings = $stmt->fetchAll();

$requests = db()->query("SELECT br.*, bk.booking_ref, bk.contact_name FROM booking_requests br INNER JOIN bookings bk ON bk.id = br.booking_id WHERE br.status='pending' ORDER BY br.created_at DESC")->fetchAll();
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <form method="get" class="d-flex gap-2">
        <input type="text" name="search" class="form-control form-control-sm" placeholder="Search ref, name or phone" value="<?= e($search) ?>">
        <button class="btn btn-primary btn-sm">Search</button>
    </form>
</div>

<?php if ($requests): ?>
<div class="erp-panel mb-4 border-warning">
    <div class="erp-panel-header bg-warning-subtle"><h6>Pending Passenger Change / Cancellation Requests (<?= count($requests) ?>)</h6></div>
    <div class="erp-panel-body p-2">
        <?php foreach ($requests as $rq): ?>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-2 border-bottom">
                <div class="small"><strong><?= e($rq['booking_ref']) ?></strong> (<?= e($rq['contact_name']) ?>) — <span class="badge bg-info text-dark"><?= e($rq['request_type']) ?></span>: <?= e($rq['requested_details']) ?></div>
                <form method="post" class="d-flex gap-1">
                    <?= csrf_field() ?><input type="hidden" name="action" value="handle_request"><input type="hidden" name="request_id" value="<?= (int)$rq['id'] ?>">
                    <button name="status" value="approved" class="btn btn-sm btn-success">Approve</button>
                    <button name="status" value="rejected" class="btn btn-sm btn-outline-danger">Reject</button>
                </form>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<div class="erp-panel">
    <div class="erp-panel-header"><h6>All Bus Reservations</h6></div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0">
            <thead><tr><th>Ref / Date</th><th>Bus &amp; Route</th><th>Passenger</th><th>Seats</th><th class="text-end">Total Fare</th><th>Status</th><th>Payment</th><th>Actions</th></tr></thead>
            <tbody>
                <?php foreach ($bookings as $bk): ?>
                    <tr>
                        <td><div class="fw-bold"><?= e($bk['booking_ref']) ?> <?php if ($bk['is_demo']): ?><span class="badge bg-warning text-dark">DEMO</span><?php endif; ?></div><div class="small text-muted"><?= e(format_date($bk['travel_date'])) ?> <?= e(format_time($bk['departure_time'])) ?></div></td>
                        <td class="small"><div class="fw-semibold"><?= e($bk['bus_code']) ?> (<?= e($bk['registration_no']) ?>)</div><div><?= e($bk['boarding_stop']) ?> → <?= e($bk['destination_stop']) ?></div></td>
                        <td class="small"><div class="fw-semibold"><?= e($bk['contact_name']) ?></div><div><?= e($bk['contact_phone']) ?></div></td>
                        <td><span class="badge bg-light text-dark border"><?= e($bk['seat_list']) ?></span></td>
                        <td class="text-end tabular-nums fw-bold text-primary"><?= e(format_money($bk['total_fare'])) ?></td>
                        <td><span class="badge bg-<?= $bk['booking_status']==='confirmed'?'success':($bk['booking_status']==='cancelled'?'danger':'warning text-dark') ?>"><?= e(strtoupper($bk['booking_status'])) ?></span></td>
                        <td><span class="badge bg-<?= $bk['payment_status']==='paid'?'success':'secondary' ?>"><?= e(strtoupper($bk['payment_status'])) ?></span></td>
                        <td class="text-nowrap">
                            <a href="<?= e(url('ticket.php?token=' . urlencode($bk['qr_token']))) ?>" target="_blank" class="btn btn-sm btn-light border" title="E-Ticket"><i class="fa-solid fa-qrcode"></i></a>
                            <?php if (has_permission('bookings.manage') && $bk['booking_status'] !== 'cancelled'): ?>
                                <form method="post" class="d-inline">
                                    <?= csrf_field() ?><input type="hidden" name="booking_id" value="<?= (int)$bk['id'] ?>">
                                    <?php if ($bk['payment_status'] !== 'paid'): ?>
                                        <button name="action" value="confirm_paid" class="btn btn-sm btn-success" data-confirm="Confirm payment verified & issue confirmed seat?" title="Verify Paid & Confirm"><i class="fa-solid fa-check"></i></button>
                                    <?php endif; ?>
                                    <button name="action" value="cancel" class="btn btn-sm btn-outline-danger" data-confirm="Cancel booking and release seats?" title="Cancel"><i class="fa-solid fa-xmark"></i></button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
