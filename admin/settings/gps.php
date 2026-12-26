<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('gps.view');

$pageTitle = 'Bus GPS Tracking';
$extraHead = '<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">';
$positions = db()->query(
    'SELECT b.id, b.bus_code, b.service_name, b.registration_no, b.gps_device_id, b.status AS bus_status,
            g.latitude, g.longitude, g.speed_kmh, g.journey_status, g.recorded_at
     FROM buses b
     LEFT JOIN gps_positions g ON g.id = (
         SELECT g2.id FROM gps_positions g2 WHERE g2.bus_id = b.id ORDER BY g2.recorded_at DESC, g2.id DESC LIMIT 1
     )
     ORDER BY b.id ASC'
)->fetchAll();
$anyLive = false;
foreach ($positions as $p) {
    if ($p['latitude'] !== null && $p['longitude'] !== null) { $anyLive = true; break; }
}
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="alert alert-info small mb-3">
    <i class="fa-solid fa-satellite-dish me-2"></i>
    <strong>Live Hardware Integration Ready:</strong> This module displays <strong>only actual GPS coordinates</strong> reported by authorised physical tracking devices via <code>POST <?= e(url('api/gps.php')) ?></code> (header <code>X-GPS-TOKEN</code>). No fabricated positions are shown.
</div>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="erp-panel">
            <div class="erp-panel-header"><h6>Sri Lanka Fleet Map</h6><span class="badge bg-<?= $anyLive?'success':'secondary' ?>"><?= $anyLive?'Live Signal Active':'Awaiting Device Telemetry' ?></span></div>
            <div id="gpsMap" style="height:460px;width:100%;background:#E2E8F0"></div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="erp-panel">
            <div class="erp-panel-header"><h6>Vehicle Status</h6></div>
            <div class="list-group list-group-flush">
                <?php foreach ($positions as $p): ?>
                    <div class="list-group-item">
                        <div class="d-flex justify-content-between"><strong><?= e($p['bus_code']) ?> – <?= e($p['registration_no']) ?></strong><span class="badge bg-<?= $p['latitude']!==null?'success':'secondary' ?>"><?= $p['latitude']!==null?'GPS Linked':'No Signal' ?></span></div>
                        <div class="small text-muted"><?= e($p['service_name']) ?></div>
                        <?php if ($p['latitude'] !== null): ?>
                            <div class="small mt-1">Coords: <strong><?= e($p['latitude']) ?>, <?= e($p['longitude']) ?></strong></div>
                            <div class="small text-muted">Speed: <?= e($p['speed_kmh'] ?? '—') ?> km/h &bull; Updated: <?= e($p['recorded_at']) ?></div>
                        <?php else: ?>
                            <div class="small text-muted mt-1">Device ID: <?= e($p['gps_device_id'] ?: 'Not paired yet') ?></div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>
<?php
$posJson = json_encode($positions, JSON_UNESCAPED_UNICODE);
$extraScripts = <<<HTML
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
(function(){
    const map = L.map('gpsMap').setView([7.55, 80.95], 8);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution:'&copy; OpenStreetMap contributors' }).addTo(map);
    const list = {$posJson};
    const bounds = [];
    list.forEach(p => {
        if (p.latitude !== null && p.longitude !== null) {
            const ll = [parseFloat(p.latitude), parseFloat(p.longitude)];
            L.marker(ll).addTo(map).bindPopup('<b>'+p.service_name+'</b><br>'+p.registration_no+'<br>Updated: '+p.recorded_at);
            bounds.push(ll);
        }
    });
    if (bounds.length) map.fitBounds(bounds, {padding:[40,40]});
})();
</script>
HTML;
require dirname(__DIR__) . '/includes/footer.php';
?>
