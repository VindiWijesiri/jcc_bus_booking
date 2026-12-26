<?php
/**
 * JCC.LK - Real GPS Tracking Endpoint
 * POST: Receives authenticated telemetry from a physical GPS tracker / gateway.
 * GET:  Returns latest REAL coordinates stored in gps_positions (never fabricated!).
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $configuredToken = get_setting('gps_webhook_token', '');
    $headerToken = $_SERVER['HTTP_X_GPS_TOKEN'] ?? ($_POST['token'] ?? '');
    if ($configuredToken === '' || $configuredToken === 'CHANGE_THIS_GPS_SECRET_TOKEN' || !hash_equals($configuredToken, (string)$headerToken)) {
        json_response(['ok' => false, 'error' => 'Unauthorized GPS device token. Configure gps_webhook_token in ERP Settings.'], 401);
    }

    $input = json_decode(file_get_contents('php://input') ?: '{}', true) ?: $_POST;
    $deviceId = trim((string)($input['device_id'] ?? ''));
    $busId = (int)($input['bus_id'] ?? 0);
    $lat = $input['latitude'] ?? $input['lat'] ?? null;
    $lng = $input['longitude'] ?? $input['lng'] ?? null;

    if (!is_numeric($lat) || !is_numeric($lng) || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
        json_response(['ok' => false, 'error' => 'Invalid latitude or longitude coordinates.'], 422);
    }

    if ($busId <= 0 && $deviceId !== '') {
        $stmt = db()->prepare('SELECT id FROM buses WHERE gps_device_id = ? LIMIT 1');
        $stmt->execute([$deviceId]);
        $busId = (int)$stmt->fetchColumn();
    }
    if ($busId <= 0) {
        json_response(['ok' => false, 'error' => 'Unknown bus or unregistered GPS device_id.'], 404);
    }

    db()->prepare(
        'INSERT INTO gps_positions (bus_id, device_id, latitude, longitude, speed_kmh, heading, journey_status, recorded_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $busId,
        $deviceId ?: null,
        (float)$lat,
        (float)$lng,
        isset($input['speed_kmh']) ? (float)$input['speed_kmh'] : null,
        isset($input['heading']) ? (float)$input['heading'] : null,
        substr(trim((string)($input['journey_status'] ?? 'moving')), 0, 60),
        $input['recorded_at'] ?? date('Y-m-d H:i:s'),
    ]);

    json_response(['ok' => true, 'message' => 'Telemetry recorded.']);
}

// GET latest actual positions per bus (returns NULL coords when no device has reported)
require_permission('gps.view');
$rows = db()->query(
    'SELECT b.id, b.bus_code, b.service_name, b.registration_no, b.gps_device_id, b.status AS bus_status,
            g.latitude, g.longitude, g.speed_kmh, g.heading, g.journey_status, g.recorded_at
     FROM buses b
     LEFT JOIN gps_positions g ON g.id = (
         SELECT g2.id FROM gps_positions g2 WHERE g2.bus_id = b.id ORDER BY g2.recorded_at DESC, g2.id DESC LIMIT 1
     )
     ORDER BY b.id ASC'
)->fetchAll();

json_response(['ok' => true, 'data' => $rows]);
