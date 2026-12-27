<?php
/**
 * JCC.LK - Real-Time Conductor Portal API
 * Strictly scoped to buses assigned to the authenticated conductor (or all buses for Super Admin preview).
 * GET:  Returns live seat layout, booking manifest, KPIs, and change hash for real-time polling.
 * POST: Actions: toggle_boarded (check-in seat), collect_cash (mark booking paid & send Text.lk SMS).
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_permission('conductor.portal');

$me = current_user();
$isSuper = is_super_admin();

// Fetch allowed bus IDs strictly server-side
if ($isSuper) {
    $allowedBusIds = array_map('intval', array_column(BusModel::allBuses(false), 'id'));
} else {
    $stmt = db()->prepare('SELECT bus_id FROM conductor_bus_assignments WHERE user_id = ?');
    $stmt->execute([(int)$me['id']]);
    $allowedBusIds = array_map('intval', array_column($stmt->fetchAll(), 'bus_id'));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    $pdo = db();

    if ($action === 'toggle_boarded') {
        $seatRowId = (int)($_POST['booking_seat_id'] ?? 0);
        $st = $pdo->prepare(
            'SELECT bs.*, bk.bus_id AS bk_bus FROM booking_seats bs
             INNER JOIN bookings bk ON bk.id = bs.booking_id
             WHERE bs.id = ? LIMIT 1'
        );
        $st->execute([$seatRowId]);
        $row = $st->fetch();
        if (!$row || !in_array((int)$row['bus_id'], $allowedBusIds, true)) {
            json_response(['ok' => false, 'error' => 'Seat not found or not assigned to your bus.'], 403);
        }
        $newVal = ((int)$row['is_boarded'] === 1) ? 0 : 1;
        $pdo->prepare('UPDATE booking_seats SET is_boarded=?, boarded_at=?, boarded_by=? WHERE id=?')
            ->execute([$newVal, $newVal ? date('Y-m-d H:i:s') : null, $newVal ? (int)$me['id'] : null, $seatRowId]);
        audit_log('conductor_checkin', 'bookings', (int)$row['booking_id'], ['seat' => $row['seat_number'], 'boarded' => $row['is_boarded']], ['boarded' => $newVal]);
        json_response(['ok' => true, 'is_boarded' => $newVal]);
    }

    if ($action === 'collect_cash') {
        $bookingId = (int)($_POST['booking_id'] ?? 0);
        $st = $pdo->prepare('SELECT * FROM bookings WHERE id = ? LIMIT 1');
        $st->execute([$bookingId]);
        $bk = $st->fetch();
        if (!$bk || !in_array((int)$bk['bus_id'], $allowedBusIds, true)) {
            json_response(['ok' => false, 'error' => 'Booking not found or not assigned to your bus.'], 403);
        }
        if ($bk['booking_status'] === 'cancelled') {
            json_response(['ok' => false, 'error' => 'Cancelled booking cannot be collected.'], 422);
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE bookings SET booking_status='confirmed', payment_status='paid', lock_expires_at=NULL WHERE id=?")->execute([$bookingId]);
            $pdo->prepare("UPDATE booking_seats SET seat_status='confirmed', lock_expires_at=NULL WHERE booking_id=? AND seat_status IN ('locked','reserved')")->execute([$bookingId]);
            $pdo->prepare("UPDATE payments SET payment_method='cash', status='paid', verified_by=?, verified_at=NOW(), paid_at=NOW() WHERE booking_id=?")->execute([(int)$me['id'], $bookingId]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            json_response(['ok' => false, 'error' => $e->getMessage()], 500);
        }

        audit_log('conductor_collect_cash', 'bookings', $bookingId, ['payment_status' => $bk['payment_status']], ['payment_status' => 'paid', 'amount' => $bk['total_fare']]);
        $smsRes = SmsController::sendBookingSms($bookingId, 'confirmed');
        json_response([
            'ok' => true,
            'message' => 'Cash collected & booking confirmed!',
            'sms_status' => $smsRes['status'] ?? 'skipped',
        ]);
    }

    json_response(['ok' => false, 'error' => 'Invalid action'], 400);
}

// GET real-time seat map + passenger manifest
BookingModel::releaseExpiredLocks();
$busId = isset($_GET['bus_id']) ? (int)$_GET['bus_id'] : ($allowedBusIds[0] ?? 0);
$schedId = !empty($_GET['schedule_id']) ? (int)$_GET['schedule_id'] : null;
$travelDate = (isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date'])) ? $_GET['date'] : date('Y-m-d');

if (!$busId || !in_array($busId, $allowedBusIds, true)) {
    json_response(['ok' => false, 'error' => 'You are not assigned to this bus.'], 403);
}

$bus = BusModel::findBus($busId);
$sStmt = db()->prepare('SELECT * FROM bus_seats WHERE bus_id = ? ORDER BY `row_number` ASC, `col_position` ASC');
$sStmt->execute([$busId]);
$baseSeats = $sStmt->fetchAll();

$mSql = "SELECT bs.id AS booking_seat_id, bs.seat_number, bs.seat_status, bs.is_boarded, bs.boarded_at,
                bk.id AS booking_id, bk.booking_ref, bk.contact_name, bk.contact_phone,
                bk.boarding_stop, bk.destination_stop, bk.departure_time, bk.fare_per_seat,
                bk.total_fare, bk.booking_status, bk.payment_status, bk.schedule_id,
                p.payment_method
         FROM booking_seats bs
         INNER JOIN bookings bk ON bk.id = bs.booking_id
         LEFT JOIN payments p ON p.booking_id = bk.id
         WHERE bs.bus_id = ? AND bs.travel_date = ?
           AND bs.seat_status IN ('locked','reserved','confirmed')";
$mParams = [$busId, $travelDate];
if ($schedId) {
    $mSql .= ' AND bs.schedule_id = ?';
    $mParams[] = $schedId;
}
$mSql .= ' ORDER BY CAST(bs.seat_number AS UNSIGNED) ASC, bs.seat_number ASC';
$mStmt = db()->prepare($mSql);
$mStmt->execute($mParams);
$manifest = $mStmt->fetchAll();

$bySeat = [];
$confirmedCount = $pendingCount = $lockedCount = $boardedCount = 0;
$seenCashBookings = [];
$cashToCollect = 0.0;

foreach ($manifest as $row) {
    $bySeat[$row['seat_number']] = $row;
    if ($row['seat_status'] === 'confirmed') $confirmedCount++;
    elseif ($row['seat_status'] === 'reserved') $pendingCount++;
    elseif ($row['seat_status'] === 'locked') $lockedCount++;
    if ((int)$row['is_boarded'] === 1) $boardedCount++;
    if ($row['payment_status'] !== 'paid' && !isset($seenCashBookings[$row['booking_id']])) {
        $seenCashBookings[$row['booking_id']] = true;
        $cashToCollect += (float)$row['total_fare'];
    }
}

$seatsOut = [];
foreach ($baseSeats as $seat) {
    $info = $bySeat[$seat['seat_number']] ?? null;
    $seatsOut[] = [
        'seat_number'    => $seat['seat_number'],
        'row_number'     => (int)$seat['row_number'],
        'col_position'   => (int)$seat['col_position'],
        'status'         => $info ? ($info['is_boarded'] ? 'boarded' : $info['seat_status']) : 'available',
        'passenger_name' => $info['contact_name'] ?? null,
        'booking_ref'    => $info['booking_ref'] ?? null,
        'payment_status' => $info['payment_status'] ?? null,
        'boarding_stop'  => $info['boarding_stop'] ?? null,
        'destination'    => $info['destination_stop'] ?? null,
    ];
}

$bookedTotal = count($manifest);
$availableCount = max(0, (int)$bus['seat_capacity'] - $bookedTotal);
$signatureHash = md5(json_encode([$bookedTotal, $confirmedCount, $pendingCount, $lockedCount, $boardedCount, $cashToCollect, array_column($manifest, 'booking_seat_id')]));

json_response([
    'ok'             => true,
    'synced_at'      => date('h:i:s A'),
    'change_hash'    => $signatureHash,
    'bus'            => [
        'id'              => (int)$bus['id'],
        'bus_code'        => $bus['bus_code'],
        'service_name'    => $bus['service_name'],
        'registration_no' => $bus['registration_no'],
        'seat_capacity'   => (int)$bus['seat_capacity'],
        'seat_layout_type'=> $bus['seat_layout_type'],
    ],
    'stats'          => [
        'capacity'        => (int)$bus['seat_capacity'],
        'available'       => $availableCount,
        'booked_total'    => $bookedTotal,
        'confirmed'       => $confirmedCount,
        'reserved_cash'   => $pendingCount,
        'locked'          => $lockedCount,
        'boarded'         => $boardedCount,
        'cash_to_collect' => round($cashToCollect, 2),
    ],
    'seats'          => $seatsOut,
    'manifest'       => $manifest,
]);
