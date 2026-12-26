<?php
/**
 * JCC.LK - Transactional Booking & Seat Locking Model
 * Uses MySQL transactions + unique lock_key constraint to prevent double booking.
 */

declare(strict_types=1);

class BookingModel
{
    /**
     * Automatically expire temporarily locked seats past lock_expires_at.
     */
    public static function releaseExpiredLocks(): int
    {
        try {
            $pdo = db();
            $stmt = $pdo->prepare(
                "UPDATE booking_seats
                 SET seat_status = 'cancelled', lock_key = NULL
                 WHERE seat_status = 'locked' AND lock_expires_at IS NOT NULL AND lock_expires_at < NOW()"
            );
            $stmt->execute();
            $count = $stmt->rowCount();

            $pdo->prepare(
                "UPDATE bookings
                 SET booking_status = 'cancelled'
                 WHERE booking_status = 'locked' AND lock_expires_at IS NOT NULL AND lock_expires_at < NOW()"
            )->execute();

            return $count;
        } catch (Throwable $e) {
            return 0;
        }
    }

    /**
     * Create a booking transactionally with unique seat locks.
     */
    public static function createBooking(array $data, array $seatNumbers): array
    {
        self::releaseExpiredLocks();
        $pdo = db();

        $busId = (int)$data['bus_id'];
        $routeId = (int)$data['route_id'];
        $scheduleId = !empty($data['schedule_id']) ? (int)$data['schedule_id'] : null;
        $travelDate = (string)$data['travel_date'];
        $lockMinutes = max(5, (int)(get_setting('seat_lock_minutes', '15') ?: 15));

        $seatNumbers = array_values(array_unique(array_filter(array_map('trim', $seatNumbers))));
        if (!$seatNumbers) {
            throw new RuntimeException('Please select at least one seat.');
        }

        // Server-side fare verification (never trust client-submitted total!)
        $boardingStageId = (int)($data['boarding_stage_id'] ?? 0);
        $destStageId = (int)($data['destination_stage_id'] ?? 0);
        $calc = BusModel::calculateFare($busId, $boardingStageId, $destStageId);
        if (!$calc) {
            throw new RuntimeException('Invalid boarding or destination fare stage selected.');
        }

        $farePerSeat = (float)$calc['fare'];
        $totalFare = round($farePerSeat * count($seatNumbers), 2);
        $bookingRef = generate_ref('JCC');
        $qrToken = bin2hex(random_bytes(18));

        // Payment gateway check: Card (DirectPay) locks seats temporarily until verified callback;
        // Cash stays reserved pending conductor/counter collection. Never mark paid automatically!
        $isCardDirectPay = (($data['payment_method'] ?? 'cash') === 'card') && DirectPayController::isAvailable();
        $bookingStatus = $isCardDirectPay ? 'locked' : 'pending';
        $lockExpiresAt = date('Y-m-d H:i:s', strtotime('+' . $lockMinutes . ' minutes'));

        $pdo->beginTransaction();
        try {
            $insBooking = $pdo->prepare(
                'INSERT INTO bookings (
                    booking_ref, bus_id, route_id, schedule_id, travel_date,
                    boarding_stage_id, destination_stage_id, boarding_stop, destination_stop,
                    departure_time, passenger_count, fare_per_seat, total_fare,
                    contact_name, contact_phone, contact_email, nic_passport, emergency_contact,
                    notes, booking_status, payment_status, lock_expires_at, qr_token, created_by, is_demo
                ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,0)'
            );
            $insBooking->execute([
                $bookingRef,
                $busId,
                $routeId,
                $scheduleId,
                $travelDate,
                $boardingStageId,
                $destStageId,
                $calc['from']['stop_name_en'],
                $calc['to']['stop_name_en'],
                $data['departure_time'] ?? null,
                count($seatNumbers),
                $farePerSeat,
                $totalFare,
                trim((string)$data['contact_name']),
                trim((string)$data['contact_phone']),
                trim((string)($data['contact_email'] ?? '')) ?: null,
                trim((string)($data['nic_passport'] ?? '')) ?: null,
                trim((string)($data['emergency_contact'] ?? '')) ?: null,
                trim((string)($data['notes'] ?? '')) ?: null,
                $bookingStatus,
                'pending',
                $bookingStatus === 'locked' ? $lockExpiresAt : null,
                $qrToken,
                current_user()['id'] ?? null,
            ]);
            $bookingId = (int)$pdo->lastInsertId();

            $seatStatus = ($bookingStatus === 'locked') ? 'locked' : 'reserved';
            $insSeat = $pdo->prepare(
                'INSERT INTO booking_seats (booking_id, bus_id, schedule_id, travel_date, seat_number, seat_status, lock_key, lock_expires_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $insPax = $pdo->prepare(
                'INSERT INTO booking_passengers (booking_id, full_name, phone, nic_passport, seat_number)
                 VALUES (?, ?, ?, ?, ?)'
            );

            $paxNames = $data['passenger_names'] ?? [];
            foreach ($seatNumbers as $idx => $seatNo) {
                $lockKey = $busId . '|' . ($scheduleId ?? 0) . '|' . $travelDate . '|' . $seatNo;
                // Check if seat already active
                $chk = $pdo->prepare(
                    "SELECT id FROM booking_seats WHERE lock_key = ? AND seat_status IN ('locked','reserved','confirmed') LIMIT 1 FOR UPDATE"
                );
                $chk->execute([$lockKey]);
                if ($chk->fetch()) {
                    throw new RuntimeException('Seat ' . $seatNo . ' has just been reserved by another passenger. Please choose a different seat.');
                }

                $insSeat->execute([
                    $bookingId,
                    $busId,
                    $scheduleId,
                    $travelDate,
                    $seatNo,
                    $seatStatus,
                    $lockKey,
                    $seatStatus === 'locked' ? $lockExpiresAt : null,
                ]);

                $pName = trim((string)($paxNames[$idx] ?? $data['contact_name']));
                $insPax->execute([
                    $bookingId,
                    $pName !== '' ? $pName : trim((string)$data['contact_name']),
                    trim((string)$data['contact_phone']),
                    trim((string)($data['nic_passport'] ?? '')) ?: null,
                    $seatNo,
                ]);
            }

            // Create pending payment record (NEVER marked paid automatically!)
            $payRef = generate_ref('PAY');
            $pdo->prepare(
                'INSERT INTO payments (booking_id, payment_ref, gateway, amount, currency, payment_method, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $bookingId,
                $payRef,
                $gatewayMode === 'disabled' ? 'manual_pending' : get_setting('payment_gateway_name', 'gateway'),
                $totalFare,
                CURRENCY_CODE,
                in_array($data['payment_method'] ?? 'bank_transfer', ['card', 'bank_transfer', 'qr_pay', 'cash', 'gateway'], true)
                    ? $data['payment_method'] : 'bank_transfer',
                'pending',
            ]);

            $pdo->commit();

            audit_log('create_booking', 'bookings', $bookingId, null, [
                'ref'   => $bookingRef,
                'bus'   => $busId,
                'date'  => $travelDate,
                'seats' => $seatNumbers,
                'total' => $totalFare,
            ]);
            add_notification(
                'info',
                'New Bus Booking ' . $bookingRef,
                trim((string)$data['contact_name']) . ' reserved ' . count($seatNumbers) . ' seat(s) for ' . $travelDate . ' (' . format_money($totalFare, true) . ').',
                'admin/bookings/index.php?search=' . urlencode($bookingRef)
            );

            return [
                'id'           => $bookingId,
                'booking_ref'  => $bookingRef,
                'qr_token'     => $qrToken,
                'total_fare'   => $totalFare,
                'payment_ref'  => $payRef,
                'status'       => $bookingStatus,
            ];
        } catch (Throwable $e) {
            $pdo->rollBack();
            if ($e instanceof PDOException && (int)($e->errorInfo[1] ?? 0) === 1062) {
                throw new RuntimeException('One of the selected seats was just taken by another passenger. Please refresh the seat layout.');
            }
            throw $e;
        }
    }

    public static function findByRef(string $ref, ?string $phone = null): ?array
    {
        $sql = 'SELECT bk.*, b.service_name, b.registration_no, b.ntc_permit_no, b.vehicle_type, b.bus_code,
                       r.route_name, s.schedule_name
                FROM bookings bk
                INNER JOIN buses b ON b.id = bk.bus_id
                INNER JOIN routes r ON r.id = bk.route_id
                LEFT JOIN bus_schedules s ON s.id = bk.schedule_id
                WHERE bk.booking_ref = ?';
        $params = [trim($ref)];
        if ($phone !== null) {
            $cleanInput = preg_replace('/\D/', '', $phone);
            $sql .= " AND REPLACE(REPLACE(REPLACE(bk.contact_phone,' ',''),'-',''),'+','') LIKE ?";
            $params[] = '%' . substr($cleanInput, -9);
        }
        $sql .= ' LIMIT 1';
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $booking = $stmt->fetch();
        if (!$booking) {
            return null;
        }
        return self::hydrateBooking($booking);
    }

    public static function findByToken(string $token): ?array
    {
        $stmt = db()->prepare(
            'SELECT bk.*, b.service_name, b.registration_no, b.ntc_permit_no, b.vehicle_type, b.bus_code,
                    r.route_name, s.schedule_name
             FROM bookings bk
             INNER JOIN buses b ON b.id = bk.bus_id
             INNER JOIN routes r ON r.id = bk.route_id
             LEFT JOIN bus_schedules s ON s.id = bk.schedule_id
             WHERE bk.qr_token = ? LIMIT 1'
        );
        $stmt->execute([trim($token)]);
        $booking = $stmt->fetch();
        return $booking ? self::hydrateBooking($booking) : null;
    }

    private static function hydrateBooking(array $booking): array
    {
        $id = (int)$booking['id'];
        $sStmt = db()->prepare('SELECT * FROM booking_seats WHERE booking_id = ? ORDER BY seat_number ASC');
        $sStmt->execute([$id]);
        $booking['seats'] = $sStmt->fetchAll();

        $pStmt = db()->prepare('SELECT * FROM booking_passengers WHERE booking_id = ? ORDER BY id ASC');
        $pStmt->execute([$id]);
        $booking['passengers'] = $pStmt->fetchAll();

        $payStmt = db()->prepare('SELECT * FROM payments WHERE booking_id = ? ORDER BY id DESC');
        $payStmt->execute([$id]);
        $booking['payments'] = $payStmt->fetchAll();

        $rStmt = db()->prepare('SELECT * FROM booking_requests WHERE booking_id = ? ORDER BY id DESC');
        $rStmt->execute([$id]);
        $booking['requests'] = $rStmt->fetchAll();

        return $booking;
    }
}
