<?php
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Live Bus Tracking – ' . EXPRESS_NAME;
$showExpressNav = true;

// Load cached MySQL positions immediately for instant page render (<30ms);
// live external GPS sync runs right after load via background fetch('api/gps-live.php').
$positions = KtrackController::latestPositions(false);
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
$cfg = KtrackController::config();
$pollSec = min($cfg['cache_seconds'], LankaGpsController::config()['cache_seconds']);
$syncTimes = array_filter([get_setting('ktrack_last_sync', ''), get_setting('traccar_last_sync', '')]);
rsort($syncTimes);
$lastSyncDisplay = $syncTimes[0] ?? '';
$sitePhone = get_setting('company_phone', COMPANY_PHONE);
$trackedCount = count(array_filter($positions, fn($p) => $p['latitude'] !== null && $p['longitude'] !== null));

require __DIR__ . '/includes/header.php';
?>
<link href="<?= e(url('assets/css/about.css?v=10')) ?>" rel="stylesheet">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<style>
.jcc-track-pin {
    position: relative;
    width: 42px; height: 42px; border-radius: 50%;
    background: linear-gradient(135deg, #0B1F3A, #1D4ED8);
    border: 3px solid #F5C542;
    color: #F5C542;
    display: flex; align-items: center; justify-content: center;
    box-shadow: 0 8px 22px rgba(11, 31, 58, 0.45);
    font-size: 1rem;
}
.jcc-track-pin.is-moving {
    background: linear-gradient(135deg, #16A34A, #15803D);
    border-color: #FFFFFF; color: #FFFFFF;
}
.jcc-pin-arrow {
    position: absolute; top: -11px; left: 50%;
    width: 0; height: 0; margin-left: -6px;
    border-left: 6px solid transparent; border-right: 6px solid transparent;
    border-bottom: 10px solid #F5C542;
    transform-origin: 6px 32px;
    filter: drop-shadow(0 2px 2px rgba(0,0,0,0.35));
}
.jcc-track-pin.is-moving .jcc-pin-arrow { border-bottom-color: #16A34A; }
.jcc-pin-pulse {
    position: absolute; inset: -6px; border-radius: 50%;
    border: 2px solid rgba(22, 163, 74, 0.78);
    animation: jccPinRipple 1.6s ease-out infinite;
    pointer-events: none;
}
@keyframes jccPinRipple {
    0% { transform: scale(0.85); opacity: 0.95; }
    100% { transform: scale(1.7); opacity: 0; }
}
.jcc-live-dot {
    width: 9px; height: 9px; border-radius: 50%;
    background: #22C55E; display: inline-block;
    box-shadow: 0 0 0 0 rgba(34, 197, 94, 0.7);
    animation: jccLivePulse 1.8s infinite;
}
@keyframes jccLivePulse {
    0% { box-shadow: 0 0 0 0 rgba(34, 197, 94, 0.7); }
    70% { box-shadow: 0 0 0 9px rgba(34, 197, 94, 0); }
    100% { box-shadow: 0 0 0 0 rgba(34, 197, 94, 0); }
}
.jcc-track-card {
    background: #FFFFFF;
    border: 1px solid #E2E8F0;
    border-radius: 16px;
    padding: 1.05rem 1.1rem;
    transition: all 0.18s ease;
}
.jcc-track-card.is-clickable { cursor: pointer; }
.jcc-track-card.is-clickable:hover,
.jcc-track-card.is-selected {
    border-color: #D4A017;
    box-shadow: 0 10px 26px rgba(11, 31, 58, 0.1);
}
html[data-theme="dark"] .jcc-track-card {
    background: #141B29 !important;
    border-color: #263143 !important;
    color: #E5E7EB !important;
}
html[data-theme="dark"] .jcc-track-card.is-selected,
html[data-theme="dark"] .jcc-track-card.is-clickable:hover {
    border-color: #F5C542 !important;
}
.jcc-track-map {
    height: 500px;
    width: 100%;
    border-radius: 16px;
    overflow: hidden;
    background: #E2E8F0;
    border: 1px solid #E2E8F0;
}
@media (max-width: 767.98px) {
    .jcc-track-map { height: 370px; }
}
html[data-theme="dark"] .jcc-track-map { border-color: #263143; }
</style>

<!-- FULL-BLEED CUSTOM BANNER HERO (Matches About Us) -->
<section class="jcc-about-hero">
    <div class="jcc-about-hero-bg" aria-hidden="true">
        <img src="<?= e(url('assets/images/track-banner.jpg')) ?>" alt="Live Bus Tracking">
        <div class="jcc-about-hero-scrim"></div>
    </div>
    <div class="container jcc-about-hero-inner">
        <span class="jcc-about-eyebrow">
            <span class="jcc-live-dot"></span>Live GPS Location Tracking
        </span>
        <h1>Track Our Buses</h1>
        <p class="jcc-about-hero-lead">Check the real-time GPS location, last reported road address, and speed of GPS-enabled Jayathissa Lanka Express coaches before heading to your boarding stop.</p>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" id="trackRefreshBtn" class="btn btn-jcc-gold px-4">
                <i class="fa-solid fa-rotate me-2"></i>Refresh Location
            </button>
            <a href="<?= e(url('booking.php')) ?>" class="btn btn-jcc-ghost px-4">
                <i class="fa-solid fa-ticket me-2"></i>Book Seats Online
            </a>
        </div>
        <div class="jcc-about-hero-meta">
            <span><i class="fa-solid fa-satellite-dish"></i><?= $trackedCount ?> GPS-Linked Coach<?= $trackedCount === 1 ? '' : 'es' ?></span>
            <span><i class="fa-solid fa-clock"></i>Live auto-trace every <?= (int)$pollSec ?>s</span>
            <span><i class="fa-solid fa-phone"></i><?= e($sitePhone) ?></span>
        </div>
    </div>
</section>

<!-- LIVE MAP & FLEET STATUS -->
<section class="jcc-about-band-alt" style="padding-top:2.75rem;padding-bottom:4rem">
    <div class="container">
        <div class="row g-4">
            <!-- Left: Interactive Map -->
            <div class="col-lg-8">
                <div class="jcc-exp-panel jcc-exp-panel-gold h-100">
                    <div class="jcc-exp-panel-head">
                        <div>
                            <h4 class="mb-0 d-flex align-items-center gap-2">
                                <span class="jcc-live-dot"></span>Live Coach Location Map
                                <span class="badge bg-success-subtle text-success rounded-pill small fw-semibold" id="pubLiveCountdown" style="font-size:.7rem">Live</span>
                            </h4>
                            <small class="text-muted">Live Google Map &amp; route trail. Last checked: <strong id="pubSyncTime"><?= e($lastSyncDisplay ?: 'Just now') ?></strong></small>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <div class="btn-group btn-group-sm" role="group" aria-label="Map style">
                                <button type="button" class="btn btn-primary active" id="pubMapRoad">Road</button>
                                <button type="button" class="btn btn-outline-primary" id="pubMapSat">Satellite</button>
                            </div>
                            <button type="button" id="pubFollowBtn" class="btn btn-outline-secondary btn-sm rounded-pill px-3"><i class="fa-solid fa-crosshairs me-1"></i>Follow: OFF</button>
                            <button type="button" id="fitAllBtn" class="btn btn-outline-secondary btn-sm rounded-pill px-3"><i class="fa-solid fa-expand me-1"></i>Fit All</button>
                        </div>
                    </div>
                    <div id="pubGpsMap" class="jcc-track-map"></div>
                </div>
            </div>

            <!-- Right: Bus Selector Cards -->
            <div class="col-lg-4">
                <div class="jcc-exp-panel h-100">
                    <div class="jcc-exp-panel-head">
                        <h5 class="mb-0"><i class="fa-solid fa-bus text-warning me-2"></i>Express Fleet</h5>
                        <span class="badge bg-success-subtle text-success"><?= $trackedCount ?> Live</span>
                    </div>
                    <div class="d-grid gap-3" id="pubVehicleList">
                        <?php foreach ($positions as $p):
                            $has = $p['latitude'] !== null && $p['longitude'] !== null;
                            $moving = $has && (float)($p['speed_kmh'] ?? 0) > 2;
                        ?>
                            <div class="jcc-track-card<?= $has ? ' is-clickable is-selected' : '' ?>" id="busCard-<?= (int)$p['id'] ?>" <?= $has ? 'data-bus-id="' . (int)$p['id'] . '"' : '' ?>>
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                    <div>
                                        <span class="badge bg-warning text-dark me-1"><?= e($p['bus_code']) ?></span>
                                        <strong style="color:var(--jcc-navy)"><?= e($p['registration_no']) ?></strong>
                                    </div>
                                    <span class="badge bg-<?= $moving ? 'success' : ($has ? 'primary' : 'secondary') ?> js-bus-badge">
                                        <?= $moving ? 'Moving' : ($has ? 'GPS Active' : ($p['bus_status'] === 'coming_soon' ? 'Coming Soon' : 'No Signal')) ?>
                                    </span>
                                </div>
                                <div class="small fw-semibold mb-1"><?= e($p['service_name']) ?></div>
                                <div class="small text-muted mb-2"><i class="fa-solid fa-route text-warning me-1"></i><?= e($p['main_route_label']) ?></div>
                                <?php if ($has): ?>
                                    <div class="small p-2 rounded-3 bg-light border mb-2 js-bus-loc">
                                        <i class="fa-solid fa-location-dot text-danger me-1"></i><?= e($p['location_text'] ?: ($p['latitude'] . ', ' . $p['longitude'])) ?>
                                    </div>
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 small">
                                        <span class="text-muted js-bus-meta">
                                            <strong class="text-primary"><?= e($p['speed_kmh'] ?? '0') ?> km/h</strong>
                                            &bull; <i class="fa-regular fa-clock me-1"></i><?= e($p['recorded_at']) ?>
                                        </span>
                                        <a href="https://www.google.com/maps?q=<?= e($p['latitude']) ?>,<?= e($p['longitude']) ?>" target="_blank" rel="noopener" class="fw-bold text-decoration-none js-bus-gmap" onclick="event.stopPropagation()">Directions <i class="fa-solid fa-arrow-up-right-from-square" style="font-size:.65rem"></i></a>
                                    </div>
                                <?php else: ?>
                                    <div class="small text-muted fst-italic">Live GPS tracker not yet paired for this coach.</div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- HELPER NOTE -->
<section class="jcc-about-band" style="padding:3rem 0">
    <div class="container">
        <div class="jcc-welcome-frame">
            <aside class="jcc-welcome-rail">
                <p>Live Updates</p>
                <h2>Real Signals Only</h2>
                <span>No Simulated Pins</span>
            </aside>
            <div class="jcc-welcome-body">
                <h3>How Live Bus Tracking Works</h3>
                <p>Locations shown on this map are retrieved directly from verified onboard GPS hardware. Coaches that do not yet have an active GPS device paired are clearly labelled <strong>No Signal</strong>. Please arrive at your boarding stop at least 15 minutes before the scheduled departure time.</p>
                <div class="d-flex flex-wrap gap-2 pt-1">
                    <a href="tel:<?= e(clean_phone($sitePhone)) ?>" class="btn btn-jcc-navy btn-sm px-3"><i class="fa-solid fa-phone me-1"></i><?= e($sitePhone) ?></a>
                    <a href="<?= e(url('routes.php')) ?>" class="btn btn-outline-primary btn-sm px-3">View Timetables</a>
                </div>
            </div>
        </div>
    </div>
</section>

<?php
$posJson = json_encode($positions, JSON_UNESCAPED_UNICODE);
$liveUrl = url('api/gps-live.php');
$pollMs = max(10, (int)$pollSec) * 1000;
$extraScripts = <<<HTML
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
(function(){
    const map = L.map('pubGpsMap', { attributionControl: false }).setView([7.55, 80.95], 8);
    const roadLayer = L.tileLayer('https://mt{s}.google.com/vt/lyrs=m&x={x}&y={y}&z={z}', { subdomains: ['0','1','2','3'], maxZoom: 20 });
    const satLayer  = L.tileLayer('https://mt{s}.google.com/vt/lyrs=y&x={x}&y={y}&z={z}', { subdomains: ['0','1','2','3'], maxZoom: 20 });
    roadLayer.addTo(map);

    document.getElementById('pubMapRoad')?.addEventListener('click', function(){
        if (!map.hasLayer(roadLayer)) { map.removeLayer(satLayer); roadLayer.addTo(map); }
        this.className = 'btn btn-primary active';
        document.getElementById('pubMapSat').className = 'btn btn-outline-primary';
    });
    document.getElementById('pubMapSat')?.addEventListener('click', function(){
        if (!map.hasLayer(satLayer)) { map.removeLayer(roadLayer); satLayer.addTo(map); }
        this.className = 'btn btn-primary active';
        document.getElementById('pubMapRoad').className = 'btn btn-outline-primary';
    });

    const markers = {};
    const markerState = {};
    const trails = {};
    const trailHalos = {};
    const animTimers = {};
    let followBusId = null;

    setTimeout(() => map.invalidateSize(), 250);
    window.addEventListener('resize', () => map.invalidateSize());

    function esc(s){ const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML; }

    function formatAge(recordedAt){
        if (!recordedAt) return '';
        const ts = Date.parse(String(recordedAt).replace(' ', 'T'));
        if (isNaN(ts)) return recordedAt;
        const mins = Math.max(0, Math.round((Date.now() - ts) / 60000));
        if (mins < 1) return 'just now';
        if (mins < 60) return mins + ' min ago';
        const hrs = Math.round(mins / 60);
        return hrs < 24 ? (hrs + 'h ago') : (Math.round(hrs / 24) + 'd ago');
    }

    function makeIcon(isMoving, heading){
        const rot = (heading !== null && heading !== undefined && !isNaN(heading)) ? Math.round(Number(heading)) : 0;
        const arrow = (heading !== null && heading !== undefined && !isNaN(heading))
            ? '<span class="jcc-pin-arrow" style="transform:rotate(' + rot + 'deg)"></span>' : '';
        const pulse = isMoving ? '<span class="jcc-pin-pulse"></span>' : '';
        return L.divIcon({
            className: '',
            html: '<div class="jcc-track-pin' + (isMoving ? ' is-moving' : '') + '">' + pulse + arrow + '<i class="fa-solid fa-bus"></i></div>',
            iconSize: [42, 42],
            iconAnchor: [21, 21],
            popupAnchor: [0, -21]
        });
    }

    function animateMarker(id, marker, targetLL){
        if (animTimers[id]) cancelAnimationFrame(animTimers[id]);
        const start = marker.getLatLng();
        const dist = map.distance(start, targetLL);
        if (dist < 0.5 || dist > 35000) {
            marker.setLatLng(targetLL);
            if (followBusId === String(id)) map.panTo(targetLL, { animate: true });
            return;
        }
        const duration = 1800;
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

    const followBtn = document.getElementById('pubFollowBtn');
    function updateFollowBtn(){
        if (!followBtn) return;
        followBtn.innerHTML = followBusId
            ? '<i class="fa-solid fa-crosshairs me-1"></i>Follow: ON'
            : '<i class="fa-solid fa-crosshairs me-1"></i>Follow: OFF';
        followBtn.className = 'btn btn-sm rounded-pill px-3 ' + (followBusId ? 'btn-success' : 'btn-outline-secondary');
        document.querySelectorAll('.jcc-track-card').forEach(c => {
            c.classList.toggle('is-selected', followBusId !== null && String(c.dataset.busId) === String(followBusId));
        });
    }

    function focusBus(id, openPop){
        const sid = String(id);
        if (!markers[sid]) return;
        followBusId = sid;
        updateFollowBtn();
        map.setView(markers[sid].getLatLng(), 15, { animate: true });
        if (openPop) markers[sid].openPopup();
    }

    function fitAll(){
        const list = Object.values(markers);
        if (!list.length) return;
        followBusId = null;
        updateFollowBtn();
        if (list.length === 1) {
            map.setView(list[0].getLatLng(), 15, { animate: true });
            list[0].openPopup();
        } else {
            const grp = L.featureGroup(list);
            map.fitBounds(grp.getBounds(), { padding: [55, 55] });
        }
    }

    function render(list, initial){
        let firstMovingId = null;
        let firstGpsId = null;

        list.forEach(p => {
            if (p.latitude === null || p.longitude === null) return;
            const sid = String(p.id);
            const ll = [parseFloat(p.latitude), parseFloat(p.longitude)];
            const moving = parseFloat(p.speed_kmh || 0) > 2;
            const rot = (p.heading !== null && p.heading !== undefined && !isNaN(p.heading)) ? Math.round(Number(p.heading)) : 0;
            const color = moving ? '#16A34A' : '#1D4ED8';
            const ageLabel = formatAge(p.recorded_at);

            if (!firstGpsId) firstGpsId = sid;
            if (moving && !firstMovingId) firstMovingId = sid;

            const popup = '<div style="min-width:230px">'
                + '<strong>' + esc(p.service_name) + '</strong><br>'
                + '<span style="color:#64748B;font-size:12px">' + esc(p.registration_no) + '</span>'
                + (p.location_text ? '<div style="margin-top:6px;font-size:12px"><i class="fa-solid fa-location-dot" style="color:#DC2626"></i> ' + esc(p.location_text) + '</div>' : '')
                + '<div style="margin-top:6px;font-size:12px"><b>Speed:</b> ' + esc(p.speed_kmh ?? 0) + ' km/h &bull; <b>Status:</b> ' + (moving ? 'Moving' : 'Stopped / Last Signal') + '</div>'
                + '<div style="font-size:11px;color:#64748B;margin-top:3px">Fix: ' + esc(p.recorded_at) + (ageLabel ? ' (' + esc(ageLabel) + ')' : '') + '</div>'
                + '<a href="https://www.google.com/maps?q=' + ll[0] + ',' + ll[1] + '" target="_blank" rel="noopener" style="display:inline-block;margin-top:6px;font-size:12px;font-weight:700">Open in Google Maps &rarr;</a>'
                + '</div>';

            // Crisp haloed breadcrumb trail (clearly visible over Road & Satellite!)
            const trailPts = Array.isArray(p.trail) && p.trail.length ? p.trail.slice() : [ll];
            if (trailHalos[sid]) {
                trailHalos[sid].setLatLngs(trailPts);
            } else {
                trailHalos[sid] = L.polyline(trailPts, { color: '#FFFFFF', weight: 8, opacity: 0.9, lineJoin: 'round', lineCap: 'round' }).addTo(map);
            }
            if (trails[sid]) {
                trails[sid].setLatLngs(trailPts).setStyle({ color: color });
            } else {
                trails[sid] = L.polyline(trailPts, { color: color, weight: 4.5, opacity: 0.95, lineJoin: 'round', lineCap: 'round' }).addTo(map);
            }

            // Smoothly update marker WITHOUT tearing down DOM unless moving state changed
            if (markers[sid]) {
                const prev = markerState[sid] || {};
                if (prev.moving !== moving) {
                    markers[sid].setIcon(makeIcon(moving, rot));
                } else if (prev.rot !== rot) {
                    const arrowEl = markers[sid].getElement()?.querySelector('.jcc-pin-arrow');
                    if (arrowEl) arrowEl.style.transform = 'rotate(' + rot + 'deg)';
                }
                markers[sid].setPopupContent(popup);
                markerState[sid] = { moving: moving, rot: rot };
                animateMarker(sid, markers[sid], ll);
            } else {
                markers[sid] = L.marker(ll, { icon: makeIcon(moving, rot) }).addTo(map).bindPopup(popup);
                markerState[sid] = { moving: moving, rot: rot };
            }

            const card = document.getElementById('busCard-' + sid);
            if (card) {
                const locEl = card.querySelector('.js-bus-loc');
                if (locEl && p.location_text) locEl.innerHTML = '<i class="fa-solid fa-location-dot text-danger me-1"></i>' + esc(p.location_text);
                const metaEl = card.querySelector('.js-bus-meta');
                if (metaEl) metaEl.innerHTML = '<strong class="text-primary">' + esc(p.speed_kmh ?? 0) + ' km/h</strong> &bull; <i class="fa-regular fa-clock me-1"></i>' + esc(ageLabel || p.recorded_at);
                const gEl = card.querySelector('.js-bus-gmap');
                if (gEl) gEl.href = 'https://www.google.com/maps?q=' + ll[0] + ',' + ll[1];
                const bEl = card.querySelector('.js-bus-badge');
                if (bEl) {
                    bEl.className = 'badge js-bus-badge bg-' + (moving ? 'success' : 'primary');
                    bEl.textContent = moving ? 'Moving' : 'GPS Active';
                }
            }
        });

        // On first load, zoom straight into the actively moving bus so the live trail pops!
        if (initial) {
            const targetId = firstMovingId || firstGpsId;
            if (targetId) focusBus(targetId, true);
            else fitAll();
        }
    }

    render({$posJson}, true);

    followBtn?.addEventListener('click', () => {
        if (followBusId) {
            followBusId = null;
            updateFollowBtn();
        } else {
            const ids = Object.keys(markers);
            if (ids.length) focusBus(ids[0], true);
        }
    });

    document.querySelectorAll('[data-bus-id]').forEach(card => {
        card.addEventListener('click', () => focusBus(card.dataset.busId, true));
    });

    document.getElementById('fitAllBtn')?.addEventListener('click', fitAll);

    const pollSecs = Math.max(10, Math.round({$pollMs} / 1000));
    let countdown = pollSecs;
    const cdEl = document.getElementById('pubLiveCountdown');

    async function refresh(manual){
        const btn = document.getElementById('trackRefreshBtn');
        if (manual && btn) btn.disabled = true;
        if (cdEl) cdEl.textContent = 'Updating...';
        try {
            const r = await fetch('{$liveUrl}?t=' + Date.now(), { cache: 'no-store', headers: { 'Accept': 'application/json' } });
            const d = await r.json();
            if (d.ok && Array.isArray(d.vehicles)) {
                render(d.vehicles, false);
                const tEl = document.getElementById('pubSyncTime');
                if (tEl && d.synced_at) tEl.textContent = d.synced_at;
                if (manual && window.JCCPopup) JCCPopup.success('Bus locations & route trails updated.');
            }
        } catch (e) {
            if (cdEl) cdEl.textContent = 'Retrying...';
            if (manual && window.JCCPopup) JCCPopup.error('Could not refresh GPS feed right now. Please try again.');
        } finally {
            countdown = pollSecs;
            if (manual && btn) btn.disabled = false;
        }
    }

    document.getElementById('trackRefreshBtn')?.addEventListener('click', () => refresh(true));

    // Trigger non-blocking initial live sync right after page paint
    setTimeout(() => refresh(false), 180);

    // Visible 1s countdown + auto live polling every pollSecs
    setInterval(() => {
        countdown--;
        if (countdown <= 0) {
            countdown = pollSecs;
            refresh(false);
        } else if (cdEl) {
            cdEl.textContent = 'Live • ' + countdown + 's';
        }
    }, 1000);
})();
</script>
HTML;
require __DIR__ . '/includes/footer.php';
?>
