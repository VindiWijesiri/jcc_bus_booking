<?php
/**
 * JCC.LK - Bus, Route, Stop, Schedule & Fare Model
 */

declare(strict_types=1);

class BusModel
{
    public static function allBuses(bool $onlyActive = false): array
    {
        $sql = 'SELECT b.*,
                       d.full_name AS driver_name,
                       c.full_name AS conductor_name
                FROM buses b
                LEFT JOIN staff d ON d.id = b.default_driver_id
                LEFT JOIN staff c ON c.id = b.default_conductor_id';
        if ($onlyActive) {
            $sql .= " WHERE b.status = 'active'";
        }
        $sql .= ' ORDER BY b.id ASC';
        return db()->query($sql)->fetchAll();
    }

    public static function findBus(int $id): ?array
    {
        $stmt = db()->prepare(
            'SELECT b.*, d.full_name AS driver_name, d.phone AS driver_phone,
                    c.full_name AS conductor_name, c.phone AS conductor_phone
             FROM buses b
             LEFT JOIN staff d ON d.id = b.default_driver_id
             LEFT JOIN staff c ON c.id = b.default_conductor_id
             WHERE b.id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public static function allRoutes(bool $onlyActive = false): array
    {
        $sql = 'SELECT r.*, b.bus_code, b.service_name, b.registration_no, b.status AS bus_status,
                       (SELECT COUNT(*) FROM route_stops rs WHERE rs.route_id = r.id) AS stop_count,
                       (SELECT COUNT(*) FROM fare_stages fs WHERE fs.route_id = r.id AND fs.is_active = 1) AS stage_count
                FROM routes r
                LEFT JOIN buses b ON b.id = r.bus_id';
        if ($onlyActive) {
            $sql .= ' WHERE r.is_active = 1';
        }
        $sql .= ' ORDER BY r.id ASC';
        return db()->query($sql)->fetchAll();
    }

    public static function routeStops(int $routeId): array
    {
        $stmt = db()->prepare('SELECT * FROM route_stops WHERE route_id = ? ORDER BY stop_order ASC, id ASC');
        $stmt->execute([$routeId]);
        return $stmt->fetchAll();
    }

    public static function busSchedules(?int $busId = null, bool $onlyActive = true): array
    {
        $sql = 'SELECT s.*, b.bus_code, b.service_name, b.registration_no, b.seat_capacity, b.status AS bus_status,
                       r.route_name, r.route_code
                FROM bus_schedules s
                INNER JOIN buses b ON b.id = s.bus_id
                INNER JOIN routes r ON r.id = s.route_id
                WHERE 1=1';
        $params = [];
        if ($busId !== null) {
            $sql .= ' AND s.bus_id = ?';
            $params[] = $busId;
        }
        if ($onlyActive) {
            $sql .= ' AND s.is_active = 1';
        }
        $sql .= ' ORDER BY s.bus_id ASC, s.departure_time ASC';
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $tStmt = db()->prepare('SELECT * FROM schedule_stop_times WHERE schedule_id = ? ORDER BY stop_order ASC, id ASC');
            $tStmt->execute([(int)$row['id']]);
            $row['stop_times'] = $tStmt->fetchAll();
        }
        return $rows;
    }

    public static function fareStages(int $busId, ?int $routeId = null): array
    {
        $sql = 'SELECT * FROM fare_stages WHERE bus_id = ? AND is_active = 1';
        $params = [$busId];
        if ($routeId !== null) {
            $sql .= ' AND route_id = ?';
            $params[] = $routeId;
        }
        $sql .= ' ORDER BY stage_order ASC, fare_amount ASC';
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Calculate exact fare using formula: Destination Fare Stage - Boarding Fare Stage.
     * Supports both directions (abs difference) while disallowing identical stops.
     */
    public static function calculateFare(int $busId, int $boardingStageId, int $destinationStageId): ?array
    {
        if ($boardingStageId === $destinationStageId) {
            return null;
        }
        $stmt = db()->prepare('SELECT * FROM fare_stages WHERE id IN (?, ?) AND bus_id = ? AND is_active = 1');
        $stmt->execute([$boardingStageId, $destinationStageId, $busId]);
        $rows = $stmt->fetchAll();
        if (count($rows) !== 2) {
            return null;
        }
        $byId = [];
        foreach ($rows as $r) {
            $byId[(int)$r['id']] = $r;
        }
        $from = $byId[$boardingStageId];
        $to = $byId[$destinationStageId];
        $fare = round(abs((float)$to['fare_amount'] - (float)$from['fare_amount']), 2);
        if ($fare <= 0) {
            return null;
        }
        return [
            'from'      => $from,
            'to'        => $to,
            'fare'      => $fare,
            'direction' => ((int)$to['stage_order'] > (int)$from['stage_order']) ? 'forward' : 'reverse',
        ];
    }

    /**
     * Distinct stop names across active fare stages for public search dropdowns.
     */
    public static function allSearchableStops(): array
    {
        $stmt = db()->query(
            "SELECT DISTINCT stop_name_en, MAX(stop_name_si) AS stop_name_si
             FROM fare_stages
             WHERE is_active = 1
             GROUP BY stop_name_en
             ORDER BY stop_name_en ASC"
        );
        return $stmt->fetchAll();
    }

    /**
     * Search active buses that serve both boarding & destination stops (in either direction).
     */
    public static function searchAvailableBuses(string $fromStop, string $toStop, string $travelDate, int $passengers = 1): array
    {
        $fromStop = trim($fromStop);
        $toStop = trim($toStop);
        if ($fromStop === '' || $toStop === '' || strcasecmp($fromStop, $toStop) === 0) {
            return [];
        }

        // Release expired locks first
        if (class_exists('BookingModel')) {
            BookingModel::releaseExpiredLocks();
        }

        $buses = self::allBuses(true);
        $results = [];

        foreach ($buses as $bus) {
            $busId = (int)$bus['id'];
            $fStmt = db()->prepare(
                'SELECT * FROM fare_stages
                 WHERE bus_id = ? AND is_active = 1
                   AND (LOWER(stop_name_en) = LOWER(?) OR LOWER(stop_name_en) LIKE LOWER(?))
                 ORDER BY stage_order ASC LIMIT 1'
            );

            $fStmt->execute([$busId, $fromStop, '%' . $fromStop . '%']);
            $fromStage = $fStmt->fetch();
            if (!$fromStage) {
                continue;
            }

            $fStmt->execute([$busId, $toStop, '%' . $toStop . '%']);
            $toStage = $fStmt->fetch();
            if (!$toStage || (int)$fromStage['id'] === (int)$toStage['id']) {
                continue;
            }

            $fare = round(abs((float)$toStage['fare_amount'] - (float)$fromStage['fare_amount']), 2);
            if ($fare <= 0) {
                continue;
            }

            $goingForward = ((int)$toStage['stage_order'] > (int)$fromStage['stage_order']);
            $schedules = self::busSchedules($busId, true);

            // Match direction smartly using fare stage order vs schedule direction
            // Bus 01 stages go Kandy(0)->Nuwaragala(656); outbound schedule is Nuwaragala->Kandy (reverse of stage order)
            foreach ($schedules as $sched) {
                $bookedStmt = db()->prepare(
                    "SELECT COUNT(*) FROM booking_seats
                     WHERE bus_id = ? AND schedule_id = ? AND travel_date = ?
                       AND seat_status IN ('locked','reserved','confirmed')"
                );
                $bookedStmt->execute([$busId, (int)$sched['id'], $travelDate]);
                $bookedCount = (int)$bookedStmt->fetchColumn();
                $availableSeats = max(0, (int)$bus['seat_capacity'] - $bookedCount);

                // Match direction hint
                $schedIsReverse = ($busId === 1 && $sched['direction'] === 'outbound')
                    || ($busId !== 1 && $sched['direction'] === 'inbound');
                if ($goingForward === $schedIsReverse) {
                    continue;
                }

                $results[] = [
                    'bus_id'          => $busId,
                    'bus_code'        => $bus['bus_code'],
                    'service_name'    => $bus['service_name'],
                    'registration_no' => $bus['registration_no'],
                    'ntc_permit_no'   => $bus['ntc_permit_no'],
                    'vehicle_type'    => $bus['vehicle_type'],
                    'seat_capacity'   => (int)$bus['seat_capacity'],
                    'available_seats' => $availableSeats,
                    'is_ac'           => (int)$bus['is_ac'],
                    'route_id'        => (int)$sched['route_id'],
                    'route_name'      => $sched['route_name'],
                    'schedule_id'     => (int)$sched['id'],
                    'schedule_name'   => $sched['schedule_name'],
                    'departure_time'  => $sched['departure_time'],
                    'arrival_time'    => $sched['arrival_time'],
                    'from_stage'      => $fromStage,
                    'to_stage'        => $toStage,
                    'fare_per_seat'   => $fare,
                    'total_fare'      => round($fare * max(1, $passengers), 2),
                ];
            }
        }

        usort($results, static fn($a, $b) => strcmp($a['departure_time'], $b['departure_time']));
        return $results;
    }

    /**
     * Generate seat layout automatically for a newly added bus.
     */
    public static function generateSeatsForBus(int $busId, int $capacity, string $layoutType = '2x3_54'): void
    {
        $pdo = db();
        $pdo->prepare('DELETE FROM bus_seats WHERE bus_id = ?')->execute([$busId]);
        $ins = $pdo->prepare(
            'INSERT INTO bus_seats (bus_id, seat_number, `row_number`, `col_position`, seat_type, is_bookable)
             VALUES (?, ?, ?, ?, ?, 1)'
        );
        $perRow = str_starts_with($layoutType, '2x2') ? 4 : 5;
        $backRow = ($perRow === 4) ? 5 : 6;
        $remaining = max(0, $capacity - $backRow);
        $seatNo = 1;
        $row = 1;
        while ($remaining > 0) {
            $take = min($perRow, $remaining);
            for ($col = 1; $col <= $take; $col++) {
                $type = ($col === 1 || $col === $perRow) ? 'window' : 'aisle';
                $ins->execute([$busId, (string)$seatNo, $row, $col, $type]);
                $seatNo++;
                $remaining--;
            }
            $row++;
        }
        $lastTake = min($backRow, $capacity - $seatNo + 1);
        for ($col = 1; $col <= $lastTake; $col++) {
            $ins->execute([$busId, (string)$seatNo, $row, $col, 'back']);
            $seatNo++;
        }
    }

    public static function busSeatsWithStatus(int $busId, ?int $scheduleId, string $travelDate): array
    {
        if (class_exists('BookingModel')) {
            BookingModel::releaseExpiredLocks();
        }

        $sStmt = db()->prepare('SELECT * FROM bus_seats WHERE bus_id = ? ORDER BY `row_number` ASC, `col_position` ASC');
        $sStmt->execute([$busId]);
        $seats = $sStmt->fetchAll();

        $taken = [];
        try {
            if ($scheduleId !== null && $scheduleId > 0) {
                $bStmt = db()->prepare(
                    "SELECT seat_number, seat_status
                     FROM booking_seats
                     WHERE bus_id = ? AND travel_date = ?
                       AND schedule_id = ?
                       AND seat_status IN ('locked','reserved','confirmed')"
                );
                $bStmt->execute([$busId, $travelDate, $scheduleId]);
            } else {
                $bStmt = db()->prepare(
                    "SELECT seat_number, seat_status
                     FROM booking_seats
                     WHERE bus_id = ? AND travel_date = ?
                       AND seat_status IN ('locked','reserved','confirmed')"
                );
                $bStmt->execute([$busId, $travelDate]);
            }
            foreach ($bStmt->fetchAll() as $row) {
                $taken[$row['seat_number']] = $row['seat_status'];
            }
        } catch (Throwable $e) {
            error_log('JCC busSeatsWithStatus error: ' . $e->getMessage());
        }

        foreach ($seats as &$seat) {
            $num = $seat['seat_number'];
            $seat['current_status'] = $taken[$num] ?? 'available';
        }
        return $seats;
    }
}
