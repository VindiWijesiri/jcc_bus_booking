<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('gps.view');

$pageTitle = 'Bus GPS Tracking';
$canManage = has_permission('settings.manage') || is_super_admin();

// Save KainGlobe settings or trigger manual sync
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'save_ktrack' && $canManage) {
        $enabled = !empty($_POST['ktrack_enabled']) ? '1' : '0';
        $baseUrl = rtrim(trim((string)($_POST['ktrack_base_url'] ?? 'https://basic.ktrack.lk')), '/');
        $username = trim((string)($_POST['ktrack_username'] ?? ''));
        $password = (string)($_POST['ktrack_password'] ?? '');
        $cacheSec = max(10, min(300, (int)($_POST['ktrack_cache_seconds'] ?? 10)));

        $up = db()->prepare("INSERT INTO settings (setting_key, setting_value, setting_group) VALUES (?, ?, 'gps') ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        $up->execute(['ktrack_enabled', $enabled]);
        $up->execute(['ktrack_base_url', $baseUrl ?: 'https://basic.ktrack.lk']);
        $up->execute(['ktrack_username', $username]);
        $up->execute(['ktrack_cache_seconds', (string)$cacheSec]);
        if ($password !== '') {
            $up->execute(['ktrack_password', $password]);
            // Clear cached cookie so next sync logs in with updated credentials
            foreach ([ROOT_PATH . '/storage/cache/ktrack_session.cookie', sys_get_temp_dir() . '/jcc_ktrack_session.cookie'] as $cf) {
                if (is_file($cf)) @unlink($cf);
            }
        }
        audit_log('update_ktrack_settings', 'settings', null, null, ['enabled' => $enabled, 'username' => $username]);
        set_flash('success', 'KainGlobe (ktrack.lk) GPS settings saved successfully.');
        redirect('admin/settings/gps.php');
    } elseif ($action === 'save_traccar' && $canManage) {
        $enabled = !empty($_POST['traccar_enabled']) ? '1' : '0';
        $baseUrl = rtrim(trim((string)($_POST['traccar_base_url'] ?? 'https://server.lankagpssolutions.lk')), '/');
        $username = trim((string)($_POST['traccar_username'] ?? ''));
        $password = (string)($_POST['traccar_password'] ?? '');
        $cacheSec = max(10, min(300, (int)($_POST['traccar_cache_seconds'] ?? 10)));

        $up = db()->prepare("INSERT INTO settings (setting_key, setting_value, setting_group) VALUES (?, ?, 'gps') ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        $up->execute(['traccar_enabled', $enabled]);
        $up->execute(['traccar_base_url', $baseUrl ?: 'https://server.lankagpssolutions.lk']);
        $up->execute(['traccar_username', $username]);
        $up->execute(['traccar_cache_seconds', (string)$cacheSec]);
        if ($password !== '') {
            $up->execute(['traccar_password', $password]);
        }
        audit_log('update_traccar_settings', 'settings', null, null, ['enabled' => $enabled, 'username' => $username]);
        set_flash('success', 'LankaGPS (Traccar) settings saved successfully.');
        redirect('admin/settings/gps.php');
    } elseif ($action === 'sync_now') {
        $ktRes = KtrackController::sync(true);
        $lgRes = LankaGpsController::sync(true);
        $msgs = [];
        $hasErr = false;
        if (!empty($ktRes['ok'])) {
            $msgs[] = 'KainGlobe: ' . count($ktRes['vehicles'] ?? []) . ' vehicle(s) synced';
        } elseif (empty($ktRes['skipped'])) {
            $msgs[] = 'KainGlobe error: ' . ($ktRes['error'] ?? 'Unknown');
            $hasErr = true;
        }
        if (!empty($lgRes['ok'])) {
            $msgs[] = 'LankaGPS: ' . count($lgRes['vehicles'] ?? []) . ' vehicle(s) synced';
        } elseif (empty($lgRes['skipped'])) {
            $msgs[] = 'LankaGPS error: ' . ($lgRes['error'] ?? 'Unknown');
            $hasErr = true;
        }
        set_flash($hasErr ? 'warning' : 'success', implode(' • ', $msgs) ?: 'No GPS providers enabled.');
        redirect('admin/settings/gps.php');
    }
}

// Keep data fresh (cached by provider cache_seconds)
KtrackController::sync(false);
LankaGpsController::sync(false);
$cfg = KtrackController::config();
$tCfg = LankaGpsController::config();
$positions = KtrackController::latestPositions(true);
// Seed initial route trails (last 60 real points per bus)
$tStmt = db()->prepare(
    'SELECT latitude, longitude FROM (
        SELECT latitude, longitude, recorded_at, id FROM gps_positions WHERE bus_id = ? ORDER BY recorded_at DESC, id DESC LIMIT 60
     ) t ORDER BY recorded_at ASC, id ASC'
);
foreach ($positions as &$posRef) {
    $posRef['trail'] = [];
    if ($posRef['latitude'] !== null && $posRef['longitude'] !== null) {
        $tStmt->execute([(int)$posRef['id']]);
        foreach ($tStmt->fetchAll() as $pt) {
            $posRef['trail'][] = [(float)$pt['latitude'], (float)$pt['longitude']];
        }
    }
}
unset($posRef);
$history = db()->query(
    'SELECT g.*, b.bus_code, b.registration_no
     FROM gps_positions g
     JOIN buses b ON b.id = g.bus_id
     ORDER BY g.recorded_at DESC, g.id DESC
     LIMIT 100'
)->fetchAll();

$anyLive = false;
foreach ($positions as $p) {
    if ($p['latitude'] !== null && $p['longitude'] !== null) {
        $anyLive = true;
        break;
    }
}

$extraHead = '<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<style>
.jcc-bus-pin {
    position: relative;
    width: 40px; height: 40px; border-radius: 50%;
    background: linear-gradient(135deg, #0B1F3A, #1D4ED8);
    border: 3px solid #F5C542;
    color: #F5C542; display: flex; align-items: center; justify-content: center;
    box-shadow: 0 6px 18px rgba(11,31,58,0.45); font-size: 0.95rem;
}
.jcc-bus-pin.is-moving { background: linear-gradient(135deg, #16A34A, #15803D); border-color: #FFFFFF; color: #FFFFFF; }
.jcc-pin-arrow {
    position: absolute; top: -11px; left: 50%;
    width: 0; height: 0; margin-left: -6px;
    border-left: 6px solid transparent; border-right: 6px solid transparent;
    border-bottom: 10px solid #F5C542;
    transform-origin: 6px 31px;
    filter: drop-shadow(0 2px 2px rgba(0,0,0,0.35));
}
.jcc-bus-pin.is-moving .jcc-pin-arrow { border-bottom-color: #16A34A; }
.jcc-pin-pulse {
    position: absolute; inset: -6px; border-radius: 50%;
    border: 2px solid rgba(22, 163, 74, 0.75);
    animation: jccPinRipple 1.6s ease-out infinite;
    pointer-events: none;
}
@keyframes jccPinRipple {
    0% { transform: scale(0.85); opacity: 0.95; }
    100% { transform: scale(1.65); opacity: 0; }
}
</style>';

require dirname(__DIR__) . '/includes/header.php';
?>
<!-- Top Status & Quick Sync Bar -->
<div class="erp-panel mb-4">
    <div class="erp-panel-body py-3 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="fw-bold d-flex flex-wrap align-items-center gap-2" style="color:var(--erp-navy)">
                <i class="fa-solid fa-satellite-dish text-warning"></i>
                Live Fleet GPS Tracking
                <span class="badge bg-<?= $cfg['enabled'] ? 'success' : 'secondary' ?>">KainGlobe <?= $cfg['enabled'] ? 'ON' : 'OFF' ?></span>
                <span class="badge bg-<?= $tCfg['enabled'] ? 'success' : 'secondary' ?>">LankaGPS <?= $tCfg['enabled'] ? 'ON' : 'OFF' ?></span>
            </div>
            <div class="small text-muted mt-1">
                KainGlobe (ND-3774): <strong id="adminSyncTime"><?= e($cfg['last_sync'] ?: 'Never') ?></strong>
                &bull; LankaGPS (NC-7431): <strong><?= e($tCfg['last_sync'] ?: 'Never') ?></strong>
                &bull; Real hardware telemetry only
                <?php if ($cfg['last_error']): ?>
                    <span class="text-danger ms-2"><i class="fa-solid fa-triangle-exclamation me-1"></i>KainGlobe: <?= e($cfg['last_error']) ?></span>
                <?php endif; ?>
                <?php if ($tCfg['last_error']): ?>
                    <span class="text-danger ms-2"><i class="fa-solid fa-triangle-exclamation me-1"></i>LankaGPS: <?= e($tCfg['last_error']) ?></span>
                <?php endif; ?>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <form method="post" class="m-0">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="sync_now">
                <button type="submit" class="btn btn-primary btn-sm fw-semibold"><i class="fa-solid fa-rotate me-1"></i>Sync Live Now</button>
            </form>
            <a href="<?= e(url('admin/settings/gps-reports.php')) ?>" class="btn btn-dark btn-sm fw-semibold"><i class="fa-solid fa-eye me-1 text-warning"></i>Reports &amp; KM</a>
            <a href="<?= e(url('track.php')) ?>" target="_blank" class="btn btn-warning btn-sm fw-bold"><i class="fa-solid fa-arrow-up-right-from-square me-1"></i>Public Live Map</a>
        </div>
    </div>
</div>

<!-- Live Map & Vehicle List -->
<div class="row g-4 mb-4">
    <div class="col-lg-8">
        <div class="erp-panel h-100">
            <div class="erp-panel-header">
                <h6 class="d-flex align-items-center gap-2"><i class="fa-solid fa-map-location-dot text-primary"></i>Sri Lanka Live Google Map</h6>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <div class="btn-group btn-group-sm" role="group" aria-label="Map style">
                        <button type="button" class="btn btn-primary active" id="admMapRoad">Road</button>
                        <button type="button" class="btn btn-outline-primary" id="admMapSat">Satellite</button>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="admFollowBtn"><i class="fa-solid fa-crosshairs me-1"></i>Follow: OFF</button>
                    <span class="badge bg-<?= $anyLive ? 'success' : 'secondary' ?>" id="adminMapBadge"><?= $anyLive ? 'Live Trace' : 'No Signal' ?></span>
                </div>
            </div>
            <div id="gpsMap" style="height:470px;width:100%;background:#E2E8F0"></div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="erp-panel h-100">
            <div class="erp-panel-header">
                <h6><i class="fa-solid fa-bus text-warning me-2"></i>Vehicle Telemetry</h6>
            </div>
            <div class="list-group list-group-flush" id="adminVehicleList">
                <?php foreach ($positions as $p):
                    $has = $p['latitude'] !== null && $p['longitude'] !== null;
                    $moving = $has && (float)($p['speed_kmh'] ?? 0) > 2;
                ?>
                    <div class="list-group-item <?= $has ? 'list-group-item-action' : '' ?>" <?= $has ? 'style="cursor:pointer" data-focus-bus="' . (int)$p['id'] . '"' : '' ?>>
                        <div class="d-flex justify-content-between align-items-center gap-2">
                            <strong><?= e($p['bus_code']) ?> – <?= e($p['registration_no']) ?></strong>
                            <span class="badge bg-<?= $moving ? 'success' : ($has ? 'primary' : 'secondary') ?>">
                                <?= $moving ? 'Moving' : ($has ? e($p['device_status'] ?: 'GPS Linked') : 'No Signal') ?>
                            </span>
                        </div>
                        <div class="small text-muted"><?= e($p['service_name']) ?></div>
                        <?php if ($has): ?>
                            <?php if (!empty($p['location_text'])): ?>
                                <div class="small mt-1"><i class="fa-solid fa-location-dot text-danger me-1"></i><?= e($p['location_text']) ?></div>
                            <?php endif; ?>
                            <div class="small mt-1 tabular-nums">
                                <span class="me-2"><strong><?= e($p['latitude']) ?>, <?= e($p['longitude']) ?></strong></span>
                                <span class="badge bg-light text-dark border"><?= e($p['speed_kmh'] ?? '0') ?> km/h</span>
                                <?php if ($p['satellites'] !== null): ?>
                                    <span class="badge bg-light text-dark border"><i class="fa-solid fa-satellite me-1"></i><?= (int)$p['satellites'] ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="d-flex justify-content-between align-items-center mt-2">
                                <span class="text-muted" style="font-size:0.74rem"><i class="fa-regular fa-clock me-1"></i><?= e($p['recorded_at']) ?></span>
                                <div class="d-flex align-items-center gap-2">
                                    <a href="<?= e(url('admin/settings/gps-reports.php?bus_id=' . (int)$p['id'] . '&type=trips&period=yesterday')) ?>" class="btn btn-sm btn-outline-primary py-0 px-2" title="View Trips, KM, Running Hours &amp; Stops" onclick="event.stopPropagation()"><i class="fa-solid fa-eye"></i></a>
                                    <a href="https://www.google.com/maps?q=<?= e($p['latitude']) ?>,<?= e($p['longitude']) ?>" target="_blank" rel="noopener" class="small fw-semibold text-decoration-none" onclick="event.stopPropagation()">Google Maps <i class="fa-solid fa-arrow-up-right-from-square" style="font-size:.65rem"></i></a>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="small text-muted mt-1">Device / IMEI: <?= e($p['gps_device_id'] ?: 'Not paired yet') ?></div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<!-- Telemetry History Table (Auto-paginated by admin.js) -->
<div class="erp-panel mb-4">
    <div class="erp-panel-header">
        <h6><i class="fa-solid fa-clock-rotate-left text-primary me-2"></i>Recent GPS Position History</h6>
        <span class="small text-muted">Latest 100 recorded coordinates</span>
    </div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0">
            <thead>
                <tr>
                    <th>Bus</th>
                    <th>Recorded At</th>
                    <th>Location</th>
                    <th>Coordinates</th>
                    <th class="text-end">Speed</th>
                    <th>Status</th>
                    <th>Source</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($history as $h): ?>
                    <tr>
                        <td><strong><?= e($h['bus_code']) ?></strong><div class="small text-muted"><?= e($h['registration_no']) ?></div></td>
                        <td class="text-nowrap small"><?= e($h['recorded_at']) ?></td>
                        <td class="small"><?= e($h['location_text'] ?: '—') ?></td>
                        <td class="small tabular-nums">
                            <a href="https://www.google.com/maps?q=<?= e($h['latitude']) ?>,<?= e($h['longitude']) ?>" target="_blank" rel="noopener"><?= e($h['latitude']) ?>, <?= e($h['longitude']) ?></a>
                        </td>
                        <td class="text-end tabular-nums small"><?= e($h['speed_kmh'] ?? '0') ?> km/h</td>
                        <td><span class="badge bg-<?= ($h['journey_status'] ?? '') === 'moving' ? 'success' : 'secondary' ?>"><?= e(ucfirst($h['device_status'] ?: ($h['journey_status'] ?? 'Unknown'))) ?></span></td>
                        <td><span class="badge bg-primary-subtle text-primary text-uppercase" style="font-size:.66rem"><?= e($h['source'] ?? 'gps') ?></span></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$history): ?>
                    <tr><td colspan="7" class="text-center py-4 text-muted small">No GPS positions recorded yet.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($canManage): ?>
<!-- KainGlobe Account Configuration -->
<div class="erp-panel">
    <div class="erp-panel-header">
        <h6><i class="fa-solid fa-gear text-warning me-2"></i>KainGlobe (ktrack.lk) Account Settings</h6>
        <span class="small text-muted">Stored server-side only — never exposed to customers</span>
    </div>
    <div class="erp-panel-body">
        <form method="post" class="row g-3 align-items-end">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_ktrack">
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Portal Base URL</label>
                <input type="url" name="ktrack_base_url" class="form-control form-control-sm" value="<?= e($cfg['base_url']) ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">KainGlobe Username</label>
                <input type="text" name="ktrack_username" class="form-control form-control-sm" value="<?= e($cfg['username']) ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Password <span class="text-muted fw-normal">(blank to keep)</span></label>
                <input type="password" name="ktrack_password" class="form-control form-control-sm" placeholder="••••••••••••" autocomplete="new-password">
            </div>
            <div class="col-md-1 col-6">
                <label class="form-label small fw-semibold">Cache (s)</label>
                <input type="number" name="ktrack_cache_seconds" class="form-control form-control-sm" min="10" max="300" value="<?= (int)$cfg['cache_seconds'] ?>">
            </div>
            <div class="col-md-2 col-6">
                <div class="form-check form-switch mb-2">
                    <input class="form-check-input" type="checkbox" name="ktrack_enabled" value="1" id="ktEnabled" <?= $cfg['enabled'] ? 'checked' : '' ?>>
                    <label class="form-check-label small fw-semibold" for="ktEnabled">Auto Sync</label>
                </div>
                <button type="submit" class="btn btn-warning btn-sm w-100 fw-bold">Save Config</button>
            </div>
        </form>
        <div class="small text-muted mt-3">
            <i class="fa-solid fa-circle-info me-1"></i>
            Also supports direct physical hardware webhook: <code>POST <?= e(url('api/gps.php')) ?></code> (header <code>X-GPS-TOKEN</code>). Vehicles are matched automatically by IMEI or registration number.
        </div>
    </div>
</div>

<!-- LankaGPS Solutions (Traccar) Account Configuration -->
<div class="erp-panel mt-4">
    <div class="erp-panel-header">
        <h6><i class="fa-solid fa-tower-broadcast text-primary me-2"></i>LankaGPS Solutions (Traccar) Account Settings</h6>
        <span class="small text-muted">Tracks EP – NC 7431 (server-side only — never exposed publicly)</span>
    </div>
    <div class="erp-panel-body">
        <form method="post" class="row g-3 align-items-end">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_traccar">
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Traccar Server URL</label>
                <input type="url" name="traccar_base_url" class="form-control form-control-sm" value="<?= e($tCfg['base_url']) ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Username / Email</label>
                <input type="text" name="traccar_username" class="form-control form-control-sm" value="<?= e($tCfg['username']) ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Password <span class="text-muted fw-normal">(blank to keep)</span></label>
                <input type="password" name="traccar_password" class="form-control form-control-sm" placeholder="••••••••••••" autocomplete="new-password">
            </div>
            <div class="col-md-1 col-6">
                <label class="form-label small fw-semibold">Cache (s)</label>
                <input type="number" name="traccar_cache_seconds" class="form-control form-control-sm" min="10" max="300" value="<?= (int)$tCfg['cache_seconds'] ?>">
            </div>
            <div class="col-md-2 col-6">
                <div class="form-check form-switch mb-2">
                    <input class="form-check-input" type="checkbox" name="traccar_enabled" value="1" id="trEnabled" <?= $tCfg['enabled'] ? 'checked' : '' ?>>
                    <label class="form-check-label small fw-semibold" for="trEnabled">Auto Sync</label>
                </div>
                <button type="submit" class="btn btn-primary btn-sm w-100 fw-bold">Save Config</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php
$posJson = json_encode($positions, JSON_UNESCAPED_UNICODE);
$liveUrl = url('api/gps-live.php');
$pollMs = max(10, min((int)$cfg['cache_seconds'], (int)$tCfg['cache_seconds'])) * 1000;
$extraScripts = <<<HTML
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
(function(){
    const map = L.map('gpsMap', { attributionControl: false }).setView([7.55, 80.95], 8);
    const roadLayer = L.tileLayer('https://mt{s}.google.com/vt/lyrs=m&x={x}&y={y}&z={z}', { subdomains: ['0','1','2','3'], maxZoom: 20 });
    const satLayer  = L.tileLayer('https://mt{s}.google.com/vt/lyrs=y&x={x}&y={y}&z={z}', { subdomains: ['0','1','2','3'], maxZoom: 20 });
    roadLayer.addTo(map);

    document.getElementById('admMapRoad')?.addEventListener('click', function(){
        if (!map.hasLayer(roadLayer)) { map.removeLayer(satLayer); roadLayer.addTo(map); }
        this.className = 'btn btn-primary active';
        document.getElementById('admMapSat').className = 'btn btn-outline-primary';
    });
    document.getElementById('admMapSat')?.addEventListener('click', function(){
        if (!map.hasLayer(satLayer)) { map.removeLayer(roadLayer); satLayer.addTo(map); }
        this.className = 'btn btn-primary active';
        document.getElementById('admMapRoad').className = 'btn btn-outline-primary';
    });

    const markers = {};
    const trails = {};
    const animTimers = {};
    let followBusId = null;

    function esc(s){ const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML; }

    function makeIcon(isMoving, heading){
        const rot = (heading !== null && heading !== undefined && !isNaN(heading)) ? Number(heading) : 0;
        const arrow = (heading !== null && heading !== undefined && !isNaN(heading))
            ? '<span class="jcc-pin-arrow" style="transform:rotate(' + rot + 'deg)"></span>' : '';
        const pulse = isMoving ? '<span class="jcc-pin-pulse"></span>' : '';
        return L.divIcon({
            className: '',
            html: '<div class="jcc-bus-pin' + (isMoving ? ' is-moving' : '') + '">' + pulse + arrow + '<i class="fa-solid fa-bus"></i></div>',
            iconSize: [40, 40],
            iconAnchor: [20, 20],
            popupAnchor: [0, -20]
        });
    }

    function animateMarker(id, marker, targetLL){
        if (animTimers[id]) cancelAnimationFrame(animTimers[id]);
        const start = marker.getLatLng();
        const dist = map.distance(start, targetLL);
        if (dist < 1 || dist > 25000) {
            marker.setLatLng(targetLL);
            if (followBusId === String(id)) map.panTo(targetLL, { animate: true });
            return;
        }
        const duration = 1400;
        const t0 = performance.now();
        function step(now){
            const p = Math.min(1, (now - t0) / duration);
            const ease = 1 - Math.pow(1 - p, 3);
            const lat = start.lat + (targetLL[0] - start.lat) * ease;
            const lng = start.lng + (targetLL[1] - start.lng) * ease;
            marker.setLatLng([lat, lng]);
            if (followBusId === String(id)) map.panTo([lat, lng], { animate: false });
            if (p < 1) animTimers[id] = requestAnimationFrame(step);
        }
        animTimers[id] = requestAnimationFrame(step);
    }

    function renderMarkers(list, fit){
        const bounds = [];
        list.forEach(p => {
            if (p.latitude === null || p.longitude === null) return;
            const ll = [parseFloat(p.latitude), parseFloat(p.longitude)];
            const moving = parseFloat(p.speed_kmh || 0) > 2;
            const color = moving ? '#16A34A' : '#1D4ED8';
            const popup = '<div style="min-width:225px">'
                + '<strong>' + esc(p.service_name) + '</strong><br>'
                + '<span style="color:#64748B;font-size:12px">' + esc(p.registration_no) + '</span>'
                + (p.location_text ? '<div style="margin-top:6px;font-size:12px">' + esc(p.location_text) + '</div>' : '')
                + '<div style="margin-top:6px;font-size:12px"><b>Speed:</b> ' + esc(p.speed_kmh ?? 0) + ' km/h &bull; <b>Status:</b> ' + esc(p.device_status || p.journey_status || '—') + '</div>'
                + '<div style="font-size:11px;color:#64748B;margin-top:3px">Updated: ' + esc(p.recorded_at) + '</div>'
                + '<a href="https://www.google.com/maps?q=' + ll[0] + ',' + ll[1] + '" target="_blank" rel="noopener" style="display:inline-block;margin-top:6px;font-size:12px;font-weight:600">Open in Google Maps &rarr;</a>'
                + '</div>';

            // Draw/extend live breadcrumb route trail with bright halo
            const trailPts = Array.isArray(p.trail) && p.trail.length ? p.trail.slice() : [ll];
            if (trails[p.id]) {
                trails[p.id].setLatLngs(trailPts).setStyle({ color: color });
            } else {
                L.polyline(trailPts, { color: '#FFFFFF', weight: 7, opacity: 0.85, lineJoin: 'round' }).addTo(map);
                trails[p.id] = L.polyline(trailPts, { color: color, weight: 4, opacity: 0.92, lineJoin: 'round' }).addTo(map);
            }

            if (markers[p.id]) {
                const prev = markers[p.id]._jccState || {};
                const rot = (p.heading !== null && p.heading !== undefined && !isNaN(p.heading)) ? Math.round(Number(p.heading)) : 0;
                if (prev.moving !== moving) {
                    markers[p.id].setIcon(makeIcon(moving, rot));
                } else if (prev.rot !== rot) {
                    const arrowEl = markers[p.id].getElement()?.querySelector('.jcc-pin-arrow');
                    if (arrowEl) arrowEl.style.transform = 'rotate(' + rot + 'deg)';
                }
                markers[p.id]._jccState = { moving: moving, rot: rot };
                markers[p.id].setPopupContent(popup);
                animateMarker(p.id, markers[p.id], ll);
            } else {
                const rot = (p.heading !== null && p.heading !== undefined && !isNaN(p.heading)) ? Math.round(Number(p.heading)) : 0;
                markers[p.id] = L.marker(ll, { icon: makeIcon(moving, rot) }).addTo(map).bindPopup(popup);
                markers[p.id]._jccState = { moving: moving, rot: rot };
            }
            bounds.push(ll);
        });
        if (fit && bounds.length) {
            if (bounds.length === 1) {
                map.setView(bounds[0], 14);
                Object.values(markers)[0]?.openPopup();
            } else {
                map.fitBounds(bounds, { padding: [50, 50] });
            }
        }
    }

    renderMarkers({$posJson}, true);

    const followBtn = document.getElementById('admFollowBtn');
    function updateFollowBtn(){
        if (!followBtn) return;
        followBtn.innerHTML = followBusId
            ? '<i class="fa-solid fa-crosshairs me-1"></i>Follow: ON'
            : '<i class="fa-solid fa-crosshairs me-1"></i>Follow: OFF';
        followBtn.className = 'btn btn-sm ' + (followBusId ? 'btn-success' : 'btn-outline-secondary');
    }
    followBtn?.addEventListener('click', () => {
        if (followBusId) {
            followBusId = null;
        } else {
            const ids = Object.keys(markers);
            if (ids.length) {
                followBusId = ids[0];
                map.setView(markers[followBusId].getLatLng(), 15, { animate: true });
            }
        }
        updateFollowBtn();
    });

    document.querySelectorAll('[data-focus-bus]').forEach(el => {
        el.addEventListener('click', () => {
            const id = String(el.dataset.focusBus);
            followBusId = id;
            updateFollowBtn();
            if (markers[id]) {
                map.setView(markers[id].getLatLng(), 15, { animate: true });
                markers[id].openPopup();
            }
        });
    });

    // Real-time gliding update every poll cycle (no cache, no page refresh)
    setInterval(async () => {
        try {
            const r = await fetch('{$liveUrl}?t=' + Date.now(), { cache: 'no-store', headers: { 'Accept': 'application/json' } });
            const d = await r.json();
            if (d.ok && Array.isArray(d.vehicles)) {
                renderMarkers(d.vehicles, false);
                const tEl = document.getElementById('adminSyncTime');
                if (tEl && d.synced_at) tEl.textContent = d.synced_at;
            }
        } catch (e) {}
    }, {$pollMs});
})();
</script>
HTML;
require dirname(__DIR__) . '/includes/footer.php';
?>
