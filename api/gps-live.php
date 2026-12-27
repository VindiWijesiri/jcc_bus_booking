<?php
/**
 * JCC.LK - Live GPS Telemetry Endpoint (Public + Admin Safe)
 * Syncs BOTH KainGlobe (ND-3774) and LankaGPS Traccar (NC-7431) server-side,
 * returns live position + recent route trail coordinates per bus,
 * and never exposes provider credentials or IMEIs publicly.
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$isAdmin = is_logged_in() && has_permission('gps.view');
$force = $isAdmin && isset($_GET['force']) && $_GET['force'] === '1';

$ktSync = KtrackController::sync($force);
$lgSync = LankaGpsController::sync($force);
$positions = KtrackController::latestPositions($isAdmin);

// Load recent breadcrumb trail per bus (last 60 real recorded points, oldest -> newest)
$trails = [];
$trailStmt = db()->prepare(
    'SELECT latitude, longitude FROM (
        SELECT latitude, longitude, recorded_at, id
        FROM gps_positions
        WHERE bus_id = ?
        ORDER BY recorded_at DESC, id DESC
        LIMIT 60
     ) t ORDER BY recorded_at ASC, id ASC'
);

$out = [];
foreach ($positions as $p) {
    $busId = (int)$p['id'];
    $hasCoords = $p['latitude'] !== null && $p['longitude'] !== null;
    $ageMinutes = $hasCoords && !empty($p['recorded_at'])
        ? max(0, (int)round((time() - (int)strtotime($p['recorded_at'])) / 60))
        : null;

    $busTrail = [];
    if ($hasCoords) {
        $trailStmt->execute([$busId]);
        foreach ($trailStmt->fetchAll() as $pt) {
            $busTrail[] = [(float)$pt['latitude'], (float)$pt['longitude']];
        }
    }

    $row = [
        'id'               => $busId,
        'bus_code'         => $p['bus_code'],
        'service_name'     => $p['service_name'],
        'registration_no'  => $p['registration_no'],
        'main_route_label' => $p['main_route_label'],
        'bus_status'       => $p['bus_status'],
        'has_gps'          => $hasCoords,
        'latitude'         => $hasCoords ? (float)$p['latitude'] : null,
        'longitude'        => $hasCoords ? (float)$p['longitude'] : null,
        'speed_kmh'        => $p['speed_kmh'] !== null ? (float)$p['speed_kmh'] : null,
        'heading'          => $p['heading'] !== null ? (float)$p['heading'] : null,
        'journey_status'   => $p['journey_status'] ?? 'offline',
        'location_text'    => $p['location_text'] ?? null,
        'satellites'       => $p['satellites'] !== null ? (int)$p['satellites'] : null,
        'device_status'    => $p['device_status'] ?? null,
        'recorded_at'      => $p['recorded_at'] ?? null,
        'age_minutes'      => $ageMinutes,
        'is_fresh'         => $ageMinutes !== null && $ageMinutes <= 15,
        'trail'            => $busTrail,
    ];
    if ($isAdmin) {
        $row['gps_device_id'] = $p['gps_device_id'] ?? null;
        $row['source'] = $p['source'] ?? null;
    }
    $out[] = $row;
}

$syncTimes = array_filter([
    get_setting('ktrack_last_sync', ''),
    get_setting('traccar_last_sync', ''),
]);
rsort($syncTimes);
$latestSync = $syncTimes[0] ?? '';

$pollSec = min(
    KtrackController::config()['cache_seconds'],
    LankaGpsController::config()['cache_seconds']
);

json_response([
    'ok'           => true,
    'synced_at'    => $latestSync,
    'sync_ok'      => (!empty($ktSync['ok']) || !empty($lgSync['ok'])),
    'providers'    => $isAdmin ? [
        'ktrack'   => ['ok' => !empty($ktSync['ok']), 'error' => $ktSync['error'] ?? get_setting('ktrack_last_error', ''), 'last_sync' => get_setting('ktrack_last_sync', '')],
        'lankagps' => ['ok' => !empty($lgSync['ok']), 'error' => $lgSync['error'] ?? get_setting('traccar_last_error', ''), 'last_sync' => get_setting('traccar_last_sync', '')],
    ] : null,
    'poll_seconds' => $pollSec,
    'vehicles'     => $out,
]);
