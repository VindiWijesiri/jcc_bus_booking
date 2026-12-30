<?php
/**
 * JCC.LK - Fleet GPS Reports & Daily Running Hours Console
 * Sleek dark report interface modelled after Traccar / LankaGPS Reports:
 * Combined, Route, Events, Trips, Stops, Summary (Bus-by-Bus & Date-Wise),
 * Chart, Replay, and Logs.
 */
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('gps.view');

$pageTitle = 'GPS Reports & Daily Running Hours';
$initType   = strtolower(trim((string)($_GET['type'] ?? 'trips')));
$initBus    = trim((string)($_GET['bus_id'] ?? '1'));
$initPeriod = strtolower(trim((string)($_GET['period'] ?? 'yesterday')));
$initFrom   = trim((string)($_GET['from'] ?? date('Y-m-d', strtotime('-1 day'))));
$initTo     = trim((string)($_GET['to'] ?? date('Y-m-d', strtotime('-1 day'))));
$devices    = GpsReportService::getDevices(false);

$validTypes = ['combined', 'route', 'events', 'trips', 'stops', 'summary', 'chart', 'replay', 'logs'];
if (!in_array($initType, $validTypes, true)) {
    $initType = 'trips';
}

$extraHead = '<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<style>
/* Traccar / LankaGPS Sleek Dark Reports Console */
.trc-shell {
    display: flex;
    min-height: 760px;
    background: #141414;
    border-radius: 14px;
    overflow: hidden;
    border: 1px solid #2A2A2A;
    box-shadow: 0 18px 44px rgba(0, 0, 0, .28);
    color: #E5E7EB;
    font-family: "Inter", system-ui, sans-serif;
}
.trc-aside {
    width: 225px;
    flex-shrink: 0;
    background: #1A1A1A;
    border-right: 1px solid #2D2D2D;
    display: flex;
    flex-direction: column;
}
.trc-aside-head {
    display: flex;
    align-items: center;
    gap: .65rem;
    padding: 1rem 1.15rem;
    font-size: 1rem;
    font-weight: 700;
    color: #FFFFFF;
    border-bottom: 1px solid #2A2A2A;
}
.trc-aside-head a {
    color: #CBD5E1;
    text-decoration: none;
    width: 28px; height: 28px;
    border-radius: 6px;
    display: inline-flex; align-items: center; justify-content: center;
}
.trc-aside-head a:hover { background: #2D2D2D; color: #F5C542; }
.trc-nav { list-style: none; margin: 0; padding: .5rem 0; }
.trc-nav button {
    width: 100%;
    background: transparent;
    border: 0;
    color: #D1D5DB;
    text-align: left;
    padding: .72rem 1.2rem;
    display: flex;
    align-items: center;
    gap: .85rem;
    font-size: .88rem;
    font-weight: 500;
    cursor: pointer;
    transition: background .15s, color .15s;
}
.trc-nav button i { width: 18px; text-align: center; font-size: .95rem; color: #9CA3AF; }
.trc-nav button:hover { background: #242424; color: #FFFFFF; }
.trc-nav button.is-active {
    background: #2C2C2C;
    color: #FFFFFF;
    font-weight: 600;
    border-left: 3px solid #A3E635;
}
.trc-nav button.is-active i { color: #FFFFFF; }
.trc-nav-sep { height: 1px; background: #2A2A2A; margin: .45rem 1rem; }

.trc-main { flex: 1; min-width: 0; display: flex; flex-direction: column; background: #141414; }
.trc-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-end;
    gap: .65rem;
    padding: .85rem 1.1rem;
    background: #1B1B1B;
    border-bottom: 1px solid #2D2D2D;
}
.trc-field { display: flex; flex-direction: column; gap: .2rem; flex: 1; min-width: 165px; }
.trc-field.trc-sm { flex: 0 0 140px; min-width: 130px; }
.trc-field label {
    font-size: .68rem;
    color: #9CA3AF;
    text-transform: uppercase;
    letter-spacing: .5px;
    font-weight: 600;
    margin: 0;
}
.trc-ctrl {
    background: #141414;
    border: 1px solid #3F3F46;
    color: #F3F4F6;
    border-radius: 6px;
    padding: .46rem .72rem;
    font-size: .85rem;
    height: 38px;
    outline: none;
    width: 100%;
}
.trc-ctrl:focus { border-color: #A3E635; box-shadow: 0 0 0 2px rgba(163, 230, 53, .16); }
.trc-col-btn {
    background: #141414; border: 1px solid #3F3F46; color: #F3F4F6;
    border-radius: 6px; padding: .46rem .72rem; font-size: .83rem; height: 38px;
    text-align: left; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    width: 100%; display: flex; justify-content: space-between; align-items: center;
}
.trc-col-menu {
    background: #1E1E1E; border: 1px solid #3F3F46; color: #F3F4F6;
    min-width: 240px; padding: .5rem .75rem;
}
.trc-col-menu label { display: flex; align-items: center; gap: .5rem; font-size: .82rem; padding: .25rem 0; cursor: pointer; color: #E5E7EB; }
.trc-show-group { display: flex; align-items: stretch; height: 38px; }
.trc-btn-show {
    background: rgba(132, 204, 22, .06);
    border: 1px solid #84CC16;
    color: #A3E635;
    font-weight: 700;
    font-size: .78rem;
    letter-spacing: .9px;
    padding: 0 2.1rem;
    border-radius: 6px 0 0 6px;
    cursor: pointer;
    transition: background .15s, color .15s;
}
.trc-btn-show:hover { background: #84CC16; color: #111827; }
.trc-btn-drop {
    background: rgba(132, 204, 22, .06);
    border: 1px solid #84CC16;
    border-left: 0;
    color: #A3E635;
    padding: 0 .65rem;
    border-radius: 0 6px 6px 0;
    cursor: pointer;
}
.trc-btn-drop:hover { background: #84CC16; color: #111827; }

.trc-kpis {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: .6rem;
    padding: .85rem 1.1rem;
    border-bottom: 1px solid #262626;
    background: #171717;
}
.trc-kpi {
    background: #1E1E1E;
    border: 1px solid #2D2D2D;
    border-radius: 8px;
    padding: .65rem .85rem;
}
.trc-kpi small { display: block; color: #9CA3AF; font-size: .68rem; text-transform: uppercase; letter-spacing: .4px; }
.trc-kpi strong { display: block; font-size: 1.08rem; color: #FFFFFF; margin-top: .15rem; font-variant-numeric: tabular-nums; }
.trc-kpi strong.lime { color: #A3E635; }
.trc-kpi strong.amber { color: #F5C542; }
.trc-kpi strong.sky { color: #38BDF8; }

.trc-body { flex: 1; padding: 0; overflow: auto; }
.trc-table {
    width: 100%;
    border-collapse: collapse;
    font-size: .85rem;
    color: #E5E7EB;
}
.trc-table thead th {
    position: sticky; top: 0; z-index: 2;
    background: #181818;
    color: #D1D5DB;
    font-weight: 600;
    font-size: .78rem;
    padding: .78rem .95rem;
    border-bottom: 1px solid #303030;
    white-space: nowrap;
}
.trc-table tbody td {
    padding: .78rem .95rem;
    border-bottom: 1px solid #262626;
    color: #E5E7EB;
    vertical-align: middle;
}
.trc-table tbody tr:hover { background: #1E1E1E; }
.trc-table tfoot td {
    background: #1A1A1A;
    border-top: 2px solid #3F3F46;
    padding: .75rem .95rem;
    font-weight: 700;
    color: #A3E635;
}
.trc-pin-btn {
    background: transparent; border: 0; color: #9CA3AF; padding: 0;
    cursor: pointer; font-size: .95rem; transition: color .15s;
}
.trc-pin-btn:hover { color: #A3E635; }
.trc-subhead {
    padding: .75rem 1.1rem;
    background: #191919;
    border-top: 1px solid #2C2C2C;
    border-bottom: 1px solid #2C2C2C;
    font-size: .78rem;
    font-weight: 700;
    color: #F5C542;
    text-transform: uppercase;
    letter-spacing: .6px;
}
.trc-replay-bar {
    display: flex; flex-wrap: wrap; align-items: center; gap: .75rem;
    padding: .75rem 1.1rem; background: #1B1B1B; border-bottom: 1px solid #2D2D2D;
}
.trc-badge-src {
    font-size: .68rem; font-weight: 700; padding: .2rem .55rem; border-radius: 999px;
    background: rgba(163, 230, 53, .14); color: #A3E635; border: 1px solid rgba(163, 230, 53, .3);
}
.trc-badge-src.local {
    background: rgba(56, 189, 248, .14); color: #38BDF8; border-color: rgba(56, 189, 248, .3);
}
@media (max-width: 991.98px) {
    .trc-shell { flex-direction: column; }
    .trc-aside { width: 100%; border-right: 0; border-bottom: 1px solid #2D2D2D; }
    .trc-nav { display: flex; overflow-x: auto; padding: .35rem .5rem; gap: .25rem; }
    .trc-nav button { width: auto; white-space: nowrap; padding: .5rem .8rem; border-radius: 6px; border-left: 0 !important; }
    .trc-nav-sep { display: none; }
}
@media print {
    .erp-sidebar, .erp-topbar, .trc-aside, .trc-toolbar, .trc-replay-bar { display: none !important; }
    .erp-main, .erp-content { margin: 0 !important; padding: 0 !important; }
    .trc-shell, .trc-main, .trc-table { background: #fff !important; color: #000 !important; border: 0 !important; }
    .trc-table th, .trc-table td { color: #000 !important; border-bottom: 1px solid #ccc !important; }
}
</style>';

require dirname(__DIR__) . '/includes/header.php';
?>
<div class="trc-shell" id="trcShell">
    <!-- Left Reports Navigation (Matches Traccar / LankaGPS Photo) -->
    <aside class="trc-aside">
        <div class="trc-aside-head">
            <a href="<?= e(url('admin/settings/gps.php')) ?>" title="Back to Live GPS"><i class="fa-solid fa-arrow-left"></i></a>
            <span>Reports</span>
        </div>
        <ul class="trc-nav" id="trcNav">
            <li><button type="button" data-type="combined"><i class="fa-solid fa-star"></i><span>Combined</span></button></li>
            <li><button type="button" data-type="route"><i class="fa-solid fa-chart-line"></i><span>Route</span></button></li>
            <li><button type="button" data-type="events"><i class="fa-solid fa-bell"></i><span>Events</span></button></li>
            <li><button type="button" data-type="trips"><i class="fa-regular fa-circle-play"></i><span>Trips</span></button></li>
            <li><button type="button" data-type="stops"><i class="fa-regular fa-circle-pause"></i><span>Stops</span></button></li>
            <li><button type="button" data-type="summary"><i class="fa-solid fa-list"></i><span>Summary</span></button></li>
            <li><button type="button" data-type="chart"><i class="fa-solid fa-arrow-trend-up"></i><span>Chart</span></button></li>
            <li><button type="button" data-type="replay"><i class="fa-solid fa-route"></i><span>Replay</span></button></li>
            <div class="trc-nav-sep"></div>
            <li><button type="button" data-type="logs"><i class="fa-solid fa-bars"></i><span>Logs</span></button></li>
        </ul>
        <div class="mt-auto p-3 border-top border-secondary border-opacity-25 d-none d-lg-block">
            <div class="small text-secondary mb-1" style="font-size:.68rem">DATA SOURCE</div>
            <div class="small text-light" id="trcSourceInfo">Ready</div>
            <a href="<?= e(url('admin/dashboard/index.php')) ?>" class="btn btn-sm btn-outline-secondary w-100 mt-2 text-light" style="font-size:.74rem"><i class="fa-solid fa-gauge-high me-1"></i>Back to Dashboard</a>
        </div>
    </aside>

    <!-- Main Reports Workspace -->
    <section class="trc-main">
        <div class="trc-toolbar">
            <div class="trc-field">
                <label for="trcDevice">Device</label>
                <select id="trcDevice" class="trc-ctrl">
                    <option value="all" <?= $initBus === 'all' ? 'selected' : '' ?>>All Tracked Buses</option>
                    <?php foreach ($devices as $d): ?>
                        <option value="<?= (int)$d['id'] ?>" <?= $initBus === (string)$d['id'] ? 'selected' : '' ?>>
                            <?= e($d['short_reg']) ?> (<?= e($d['provider'] === 'lankagps' ? 'Live Traccar' : ($d['provider'] === 'ktrack' ? 'KainGlobe' : 'No GPS')) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="trc-field">
                <label for="trcPeriod">Period</label>
                <select id="trcPeriod" class="trc-ctrl">
                    <option value="today" <?= $initPeriod === 'today' ? 'selected' : '' ?>>Today</option>
                    <option value="yesterday" <?= $initPeriod === 'yesterday' ? 'selected' : '' ?>>Yesterday</option>
                    <option value="week" <?= $initPeriod === 'week' ? 'selected' : '' ?>>This Week</option>
                    <option value="prev_week" <?= $initPeriod === 'prev_week' ? 'selected' : '' ?>>Previous Week</option>
                    <option value="month" <?= $initPeriod === 'month' ? 'selected' : '' ?>>This Month</option>
                    <option value="custom" <?= $initPeriod === 'custom' ? 'selected' : '' ?>>Custom Range</option>
                </select>
            </div>
            <div class="trc-field trc-sm trc-custom-col <?= $initPeriod === 'custom' ? '' : 'd-none' ?>">
                <label for="trcFrom">From Date</label>
                <input type="date" id="trcFrom" class="trc-ctrl" value="<?= e($initFrom) ?>">
            </div>
            <div class="trc-field trc-sm trc-custom-col <?= $initPeriod === 'custom' ? '' : 'd-none' ?>">
                <label for="trcTo">To Date</label>
                <input type="date" id="trcTo" class="trc-ctrl" value="<?= e($initTo) ?>">
            </div>
            <div class="trc-field">
                <label>Columns</label>
                <div class="dropdown">
                    <button type="button" class="trc-col-btn" data-bs-toggle="dropdown" data-bs-auto-close="outside" id="trcColBtn">
                        <span id="trcColSummary">Start Time, End Time, Distance, Average Sp...</span>
                        <i class="fa-solid fa-caret-down ms-2 text-secondary"></i>
                    </button>
                    <div class="dropdown-menu dropdown-menu-dark trc-col-menu" id="trcColMenu"></div>
                </div>
            </div>
            <div class="trc-show-group">
                <button type="button" class="trc-btn-show" id="trcShowBtn">SHOW</button>
                <div class="btn-group">
                    <button type="button" class="trc-btn-drop dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-label="More actions"></button>
                    <ul class="dropdown-menu dropdown-menu-end dropdown-menu-dark">
                        <li><button type="button" class="dropdown-item" id="trcForceRefresh"><i class="fa-solid fa-rotate me-2 text-warning"></i>Force Refresh (Live API)</button></li>
                        <li><button type="button" class="dropdown-item" id="trcExportCsv"><i class="fa-solid fa-file-csv me-2 text-success"></i>Export CSV</button></li>
                        <li><button type="button" class="dropdown-item" onclick="window.print()"><i class="fa-solid fa-print me-2 text-info"></i>Print Report</button></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="<?= e(url('admin/settings/gps.php')) ?>"><i class="fa-solid fa-map-location-dot me-2 text-primary"></i>Open Live Map</a></li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Totals KPI Strip -->
        <div class="trc-kpis" id="trcKpis">
            <div class="trc-kpi"><small>Total Distance</small><strong class="lime" id="kDist">0.00 km</strong></div>
            <div class="trc-kpi"><small>Running Hours</small><strong id="kRun">0h 0m</strong></div>
            <div class="trc-kpi"><small>Total Stop Time</small><strong class="amber" id="kStop">0h 0m</strong></div>
            <div class="trc-kpi"><small>Average Speed</small><strong class="sky" id="kAvg">0.00 km/h</strong></div>
            <div class="trc-kpi"><small>Max Speed</small><strong id="kMax">0.00 km/h</strong></div>
            <div class="trc-kpi"><small>Trips / Stops</small><strong id="kCnt">0 / 0</strong></div>
        </div>

        <!-- Dynamic Content Body -->
        <div class="trc-body" id="trcBody">
            <div class="p-5 text-center text-secondary">
                <i class="fa-solid fa-spinner fa-spin fa-2x mb-3"></i>
                <div>Loading GPS report...</div>
            </div>
        </div>
    </section>
</div>

<!-- Pin Preview Modal -->
<div class="modal fade" id="trcMapModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content bg-dark text-light border-secondary">
            <div class="modal-header border-secondary py-2">
                <h6 class="modal-title fw-bold" id="trcMapModalTitle">Location Preview</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <div id="trcModalMap" style="height:400px;width:100%"></div>
            </div>
        </div>
    </div>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
(() => {
    const API_URL = <?= json_encode(url('api/gps-reports.php')) ?>;
    const COL_DEFS = {
        trips: [
            { key: 'device', label: 'Device', on: false },
            { key: 'start_time_fmt', label: 'Start Time', on: true },
            { key: 'end_time_fmt', label: 'End Time', on: true },
            { key: 'distance_km', label: 'Distance', on: true },
            { key: 'avg_speed_kmh', label: 'Average Speed', on: true },
            { key: 'max_speed_kmh', label: 'Max Speed', on: false },
            { key: 'duration_fmt', label: 'Duration', on: false },
            { key: 'start_address', label: 'Start Address', on: false },
            { key: 'end_address', label: 'End Address', on: false },
        ],
        stops: [
            { key: 'device', label: 'Device', on: false },
            { key: 'start_time_fmt', label: 'Start Time', on: true },
            { key: 'end_time_fmt', label: 'End Time', on: true },
            { key: 'duration_fmt', label: 'Stop Duration', on: true },
            { key: 'engine_fmt', label: 'Engine Hours', on: true },
            { key: 'address', label: 'Address / Location', on: true },
        ],
        summary: [
            { key: 'device', label: 'Device', on: true },
            { key: 'distance_km', label: 'Distance', on: true },
            { key: 'running_fmt', label: 'Running Hours', on: true },
            { key: 'stop_fmt', label: 'Total Stop Time', on: true },
            { key: 'trips_count', label: 'Trips', on: true },
            { key: 'avg_speed_kmh', label: 'Average Speed', on: true },
            { key: 'max_speed_kmh', label: 'Max Speed', on: true },
        ],
        events: [
            { key: 'device', label: 'Device', on: true },
            { key: 'time_fmt', label: 'Event Time', on: true },
            { key: 'type', label: 'Type', on: true },
            { key: 'details', label: 'Attributes', on: true },
        ],
        logs: [
            { key: 'device', label: 'Device', on: false },
            { key: 'time_fmt', label: 'Time', on: true },
            { key: 'speed_kmh', label: 'Speed', on: true },
            { key: 'status', label: 'Status', on: true },
            { key: 'satellites', label: 'Satellites', on: true },
            { key: 'address', label: 'Coordinates / Address', on: true },
        ],
    };

    let activeType = <?= json_encode($initType) ?>;
    let lastData = null;
    let chartInst = [];
    let replayMap = null, replayTimer = null, replayIdx = 0, replayMarker = null, replayPoints = [];
    let modalMap = null, modalMarker = null;

    function esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    }
    function colStorageKey(t) { return 'jcc_gpsr_cols_' + (COL_DEFS[t] ? t : 'trips'); }
    function getCols(t) {
        const defs = COL_DEFS[t] || COL_DEFS.trips;
        try {
            const saved = JSON.parse(localStorage.getItem(colStorageKey(t)) || 'null');
            if (Array.isArray(saved) && saved.length) {
                return defs.map(d => ({ ...d, on: saved.includes(d.key) }));
            }
        } catch (e) {}
        return defs.map(d => ({ ...d }));
    }
    function renderColDropdown() {
        const t = COL_DEFS[activeType] ? activeType : 'trips';
        const cols = getCols(t);
        const menu = document.getElementById('trcColMenu');
        menu.innerHTML = cols.map(c =>
            `<label><input type="checkbox" class="form-check-input m-0" data-col="${esc(c.key)}" ${c.on ? 'checked' : ''}><span>${esc(c.label)}</span></label>`
        ).join('');
        const activeLabels = cols.filter(c => c.on).map(c => c.label).join(', ');
        document.getElementById('trcColSummary').textContent = activeLabels || 'Select Columns';
        menu.querySelectorAll('input[type="checkbox"]').forEach(chk => {
            chk.addEventListener('change', () => {
                const picked = Array.from(menu.querySelectorAll('input:checked')).map(i => i.dataset.col);
                if (!picked.length) { chk.checked = true; return; }
                localStorage.setItem(colStorageKey(t), JSON.stringify(picked));
                document.getElementById('trcColSummary').textContent = getCols(t).filter(c => c.on).map(c => c.label).join(', ');
                if (lastData) renderReport(lastData);
            });
        });
    }

    function setActiveNav(t) {
        activeType = t;
        document.querySelectorAll('#trcNav button').forEach(b => b.classList.toggle('is-active', b.dataset.type === t));
        renderColDropdown();
    }

    function buildQuery(extra = {}) {
        const p = new URLSearchParams({
            type: activeType,
            bus_id: document.getElementById('trcDevice').value,
            period: document.getElementById('trcPeriod').value,
            from: document.getElementById('trcFrom').value,
            to: document.getElementById('trcTo').value,
            ...extra,
        });
        return p.toString();
    }

    async function loadReport(force = false) {
        stopReplay();
        destroyCharts();
        const body = document.getElementById('trcBody');
        body.innerHTML = '<div class="p-5 text-center text-secondary"><i class="fa-solid fa-spinner fa-spin fa-2x mb-3"></i><div>Fetching real GPS telemetry...</div></div>';
        try {
            const url = API_URL + '?' + buildQuery(force ? { force: '1' } : {});
            const res = await fetch(url, { credentials: 'same-origin' });
            const data = await res.json();
            if (!data || !data.ok) throw new Error(data?.error || 'Failed to load report');
            lastData = data;
            updateKpis(data);
            renderReport(data);
            history.replaceState(null, '', '?' + buildQuery());
        } catch (err) {
            body.innerHTML = `<div class="p-5 text-center text-danger"><i class="fa-solid fa-triangle-exclamation fa-2x mb-2"></i><div>${esc(err.message)}</div></div>`;
        }
    }

    function updateKpis(d) {
        const t = d.totals || {};
        document.getElementById('kDist').textContent = Number(t.distance_km || 0).toFixed(2) + ' km';
        document.getElementById('kRun').textContent = t.running_fmt || '0h 0m';
        document.getElementById('kStop').textContent = t.stop_fmt || '0h 0m';
        document.getElementById('kAvg').textContent = Number(t.avg_speed_kmh || 0).toFixed(2) + ' km/h';
        document.getElementById('kMax').textContent = Number(t.max_speed_kmh || 0).toFixed(2) + ' km/h';
        document.getElementById('kCnt').textContent = `${t.trips_count || 0} / ${t.stops_count || 0}`;
        const srcs = [...new Set((d.bus_summaries || []).map(b => b.provider_label))];
        document.getElementById('trcSourceInfo').innerHTML = srcs.map(s => `<span class="trc-badge-src ${s.includes('Traccar') ? '' : 'local'}">${esc(s)}</span>`).join(' ') || 'No GPS';
    }

    function destroyCharts() {
        chartInst.forEach(c => c.destroy());
        chartInst = [];
    }
    function stopReplay() {
        if (replayTimer) { clearInterval(replayTimer); replayTimer = null; }
        const btn = document.getElementById('rpPlayBtn');
        if (btn) btn.innerHTML = '<i class="fa-solid fa-play"></i> Play';
    }

    function formatCell(row, key) {
        const v = row[key];
        if (key === 'distance_km') return Number(v || 0).toFixed(2) + ' km';
        if (key === 'avg_speed_kmh' || key === 'max_speed_kmh' || key === 'speed_kmh') return Number(v || 0).toFixed(2) + ' km/h';
        return esc(v ?? '—');
    }

    function buildTable(rows, cols, pinCb, footRow = null, emptyMsg = 'No records found for this device and period.') {
        if (!rows || !rows.length) {
            return `<div class="p-5 text-center text-secondary"><i class="fa-regular fa-folder-open fa-2x mb-2 opacity-50"></i><div>${esc(emptyMsg)}</div></div>`;
        }
        const activeCols = cols.filter(c => c.on);
        let h = '<div class="table-responsive"><table class="trc-table"><thead><tr><th style="width:38px"></th>';
        activeCols.forEach(c => h += `<th>${esc(c.label)}</th>`);
        h += '</tr></thead><tbody>';
        rows.forEach((r, idx) => {
            const hasPin = pinCb && pinCb(r);
            h += `<tr><td class="text-center">${hasPin ? `<button type="button" class="trc-pin-btn" data-pin-idx="${idx}" title="Show on map"><i class="fa-solid fa-location-crosshairs"></i></button>` : ''}</td>`;
            activeCols.forEach(c => h += `<td>${formatCell(r, c.key)}</td>`);
            h += '</tr>';
        });
        h += '</tbody>';
        if (footRow) {
            h += '<tfoot><tr><td></td>';
            activeCols.forEach(c => h += `<td>${footRow[c.key] ?? ''}</td>`);
            h += '</tr></tfoot>';
        }
        h += '</table></div>';
        return h;
    }

    function wirePins(container, rows, latKey, lngKey, titleFn) {
        container.querySelectorAll('.trc-pin-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const r = rows[Number(btn.dataset.pinIdx)];
                if (!r) return;
                const lat = parseFloat(r[latKey]);
                const lng = parseFloat(r[lngKey]);
                if (isNaN(lat) || isNaN(lng)) return;
                document.getElementById('trcMapModalTitle').textContent = titleFn(r);
                const mdl = bootstrap.Modal.getOrCreateInstance(document.getElementById('trcMapModal'));
                mdl.show();
                setTimeout(() => {
                    if (!modalMap) {
                        modalMap = L.map('trcModalMap').setView([lat, lng], 14);
                        L.tileLayer('https://mt1.google.com/vt/lyrs=m&x={x}&y={y}&z={z}', { maxZoom: 20, attribution: 'Google Maps' }).addTo(modalMap);
                    }
                    modalMap.invalidateSize();
                    modalMap.setView([lat, lng], 15);
                    if (modalMarker) modalMarker.remove();
                    modalMarker = L.marker([lat, lng]).addTo(modalMap).bindPopup(titleFn(r)).openPopup();
                }, 260);
            });
        });
    }

    function warningsHtml(d) {
        if (!d.warnings || !d.warnings.length) return '';
        return `<div class="px-3 py-2 bg-warning bg-opacity-10 border-bottom border-warning border-opacity-25 text-warning small"><i class="fa-solid fa-triangle-exclamation me-1"></i>${d.warnings.map(esc).join(' &bull; ')}</div>`;
    }

    function renderReport(d) {
        const body = document.getElementById('trcBody');
        const warn = warningsHtml(d);

        if (activeType === 'trips') {
            const cols = getCols('trips');
            const foot = {
                start_time_fmt: `TOTAL (${d.totals.trips_count} trips)`,
                distance_km: `${Number(d.totals.distance_km).toFixed(2)} km`,
                avg_speed_kmh: `${Number(d.totals.avg_speed_kmh).toFixed(2)} km/h`,
                max_speed_kmh: `${Number(d.totals.max_speed_kmh).toFixed(2)} km/h`,
                duration_fmt: d.totals.running_fmt,
            };
            body.innerHTML = warn + buildTable(d.trips, cols, r => r.start_lat && r.start_lng, foot);
            wirePins(body, d.trips, 'start_lat', 'start_lng', r => `${r.device} Trip Start — ${r.start_time_fmt} (${r.distance_km} km)`);
        } else if (activeType === 'stops') {
            const cols = getCols('stops');
            const foot = { start_time_fmt: `TOTAL STOP TIME (${d.totals.stops_count} stops)`, duration_fmt: d.totals.stop_fmt };
            let dailyHtml = '<div class="trc-subhead"><i class="fa-solid fa-calendar-day me-2"></i>Date-Wise Stop Time Breakdown</div>';
            dailyHtml += buildTable(d.daily_rows, [
                { key: 'date', label: 'Date', on: true },
                { key: 'device', label: 'Device', on: true },
                { key: 'stops_count', label: 'Stop Count', on: true },
                { key: 'stop_fmt', label: 'Total Stop Time', on: true },
                { key: 'running_fmt', label: 'Running Hours', on: true },
                { key: 'distance_km', label: 'Distance', on: true },
            ], null, null, 'No daily stop totals available.');
            body.innerHTML = warn + buildTable(d.stops, cols, r => r.lat && r.lng, foot) + dailyHtml;
            wirePins(body, d.stops, 'lat', 'lng', r => `${r.device} Stop — ${r.duration_fmt} (${r.address})`);
        } else if (activeType === 'summary') {
            const busCols = [
                { key: 'short_reg', label: 'Bus / Device', on: true },
                { key: 'provider_label', label: 'Provider', on: true },
                { key: 'distance_km', label: 'Total Distance', on: true },
                { key: 'running_fmt', label: 'Running Hours', on: true },
                { key: 'stop_fmt', label: 'Total Stop Time', on: true },
                { key: 'trips_count', label: 'Trips', on: true },
                { key: 'avg_speed_kmh', label: 'Avg Speed', on: true },
                { key: 'max_speed_kmh', label: 'Max Speed', on: true },
            ];
            let h = warn + '<div class="trc-subhead"><i class="fa-solid fa-bus me-2"></i>Bus-by-Bus Fleet Summary (' + esc(d.range.label) + ')</div>';
            h += buildTable(d.bus_summaries, busCols, null, {
                short_reg: 'FLEET TOTAL',
                distance_km: Number(d.totals.distance_km).toFixed(2) + ' km',
                running_fmt: d.totals.running_fmt,
                stop_fmt: d.totals.stop_fmt,
                trips_count: d.totals.trips_count,
                avg_speed_kmh: Number(d.totals.avg_speed_kmh).toFixed(2) + ' km/h',
                max_speed_kmh: Number(d.totals.max_speed_kmh).toFixed(2) + ' km/h',
            });
            h += '<div class="trc-subhead"><i class="fa-solid fa-calendar-week me-2"></i>Date-Wise Breakdown (KM, Running Hours &amp; Stop Time)</div>';
            h += buildTable(d.daily_rows, [
                { key: 'date', label: 'Date', on: true },
                ...getCols('summary'),
            ], null, null, 'No daily activity found for this period.');
            body.innerHTML = h;
        } else if (activeType === 'combined') {
            let h = warn + '<div class="trc-subhead"><i class="fa-solid fa-bus me-2"></i>Bus-by-Bus Summary</div>';
            h += buildTable(d.bus_summaries, [
                { key: 'short_reg', label: 'Bus', on: true },
                { key: 'distance_km', label: 'Distance', on: true },
                { key: 'running_fmt', label: 'Running Hours', on: true },
                { key: 'stop_fmt', label: 'Stop Time', on: true },
                { key: 'trips_count', label: 'Trips', on: true },
                { key: 'avg_speed_kmh', label: 'Avg Speed', on: true },
            ]);
            h += '<div class="trc-subhead"><i class="fa-regular fa-circle-play me-2"></i>Trips (' + d.trips.length + ')</div>';
            h += buildTable(d.trips, getCols('trips'), r => r.start_lat && r.start_lng);
            h += '<div class="trc-subhead"><i class="fa-regular fa-circle-pause me-2"></i>Stops (' + d.stops.length + ')</div>';
            h += buildTable(d.stops, getCols('stops'), r => r.lat && r.lng);
            h += '<div class="trc-subhead"><i class="fa-solid fa-bell me-2"></i>Recent Events (' + d.events.length + ')</div>';
            h += buildTable(d.events.slice(0, 30), getCols('events'), null, null, 'No events recorded in this period.');
            body.innerHTML = h;
        } else if (activeType === 'events') {
            body.innerHTML = warn + buildTable(d.events, getCols('events'), null, null, 'No device events recorded in this period.');
        } else if (activeType === 'logs') {
            body.innerHTML = warn + buildTable(d.route, getCols('logs'), r => r.lat && r.lng, null, 'No raw GPS log points found.');
            wirePins(body, d.route, 'lat', 'lng', r => `${r.device || ''} • ${r.time_fmt} • ${r.speed_kmh} km/h`);
        } else if (activeType === 'chart') {
            body.innerHTML = warn + `<div class="p-3 row g-3">
                <div class="col-lg-6"><div class="trc-kpi p-3"><div class="small text-secondary mb-2 fw-bold">DAILY DISTANCE (KM)</div><div style="height:260px"><canvas id="chDist"></canvas></div></div></div>
                <div class="col-lg-6"><div class="trc-kpi p-3"><div class="small text-secondary mb-2 fw-bold">RUNNING vs STOP HOURS BY DATE</div><div style="height:260px"><canvas id="chHrs"></canvas></div></div></div>
                <div class="col-12"><div class="trc-kpi p-3"><div class="small text-secondary mb-2 fw-bold">SPEED PROFILE (KM/H)</div><div style="height:250px"><canvas id="chSpd"></canvas></div></div></div>
            </div>`;
            const days = [...(d.daily_rows || [])].reverse();
            chartInst.push(new Chart(document.getElementById('chDist'), {
                type: 'bar',
                data: {
                    labels: days.map(x => `${x.date} (${x.device})`),
                    datasets: [{ label: 'Distance (km)', data: days.map(x => x.distance_km), backgroundColor: '#84CC16', borderRadius: 6, maxBarThickness: 44 }],
                },
                options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { labels: { color: '#D1D5DB' } } }, scales: { x: { ticks: { color: '#9CA3AF' }, grid: { color: '#262626' } }, y: { ticks: { color: '#9CA3AF' }, grid: { color: '#262626' } } } },
            }));
            chartInst.push(new Chart(document.getElementById('chHrs'), {
                type: 'bar',
                data: {
                    labels: days.map(x => `${x.date} (${x.device})`),
                    datasets: [
                        { label: 'Running Hours', data: days.map(x => +(x.running_sec / 3600).toFixed(2)), backgroundColor: '#38BDF8', borderRadius: 6 },
                        { label: 'Stop Hours', data: days.map(x => +(x.stop_sec / 3600).toFixed(2)), backgroundColor: '#F5C542', borderRadius: 6 },
                    ],
                },
                options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { labels: { color: '#D1D5DB' } } }, scales: { x: { ticks: { color: '#9CA3AF' }, grid: { color: '#262626' } }, y: { ticks: { color: '#9CA3AF' }, grid: { color: '#262626' } } } },
            }));
            const rpts = (d.route || []).filter((_, i) => i % Math.max(1, Math.floor((d.route || []).length / 120)) === 0);
            chartInst.push(new Chart(document.getElementById('chSpd'), {
                type: 'line',
                data: {
                    labels: rpts.map(x => (x.time || '').slice(11, 16)),
                    datasets: [{ label: 'Speed (km/h)', data: rpts.map(x => x.speed_kmh), borderColor: '#A3E635', backgroundColor: 'rgba(163,230,53,.14)', fill: true, tension: .35, pointRadius: 0 }],
                },
                options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { labels: { color: '#D1D5DB' } } }, scales: { x: { ticks: { color: '#9CA3AF', maxTicksLimit: 14 }, grid: { color: '#262626' } }, y: { ticks: { color: '#9CA3AF' }, grid: { color: '#262626' } } } },
            }));
        } else if (activeType === 'route' || activeType === 'replay') {
            replayPoints = (d.route || []).filter(p => p.lat && p.lng);
            if (!replayPoints.length) {
                body.innerHTML = warn + '<div class="p-5 text-center text-secondary"><i class="fa-solid fa-route fa-2x mb-2 opacity-50"></i><div>No route track points available for this device and date range.</div></div>';
                return;
            }
            const controls = activeType === 'replay' ? `<div class="trc-replay-bar">
                <button type="button" class="btn btn-sm btn-success fw-bold" id="rpPlayBtn"><i class="fa-solid fa-play"></i> Play</button>
                <button type="button" class="btn btn-sm btn-outline-light" id="rpResetBtn"><i class="fa-solid fa-backward-step"></i></button>
                <select id="rpSpeed" class="form-select form-select-sm bg-dark text-light border-secondary" style="width:82px">
                    <option value="250">1x</option><option value="120" selected>2x</option><option value="50">5x</option><option value="20">10x</option>
                </select>
                <input type="range" class="form-range flex-grow-1" id="rpRange" min="0" max="${replayPoints.length - 1}" value="0">
                <span class="small text-warning fw-semibold" id="rpStatus">${esc(replayPoints[0].time_fmt)} &bull; ${replayPoints[0].speed_kmh} km/h</span>
            </div>` : '';
            body.innerHTML = warn + controls + '<div id="trcRouteMap" style="height:540px;width:100%"></div>';
            setTimeout(() => {
                replayMap = L.map('trcRouteMap').setView([replayPoints[0].lat, replayPoints[0].lng], 11);
                L.tileLayer('https://mt1.google.com/vt/lyrs=m&x={x}&y={y}&z={z}', { maxZoom: 20, attribution: 'Google Maps' }).addTo(replayMap);
                const coords = replayPoints.map(p => [p.lat, p.lng]);
                const poly = L.polyline(coords, { color: '#84CC16', weight: 4, opacity: .9 }).addTo(replayMap);
                L.circleMarker(coords[0], { radius: 7, color: '#fff', fillColor: '#22C55E', fillOpacity: 1 }).addTo(replayMap).bindPopup('Start: ' + replayPoints[0].time_fmt);
                L.circleMarker(coords[coords.length - 1], { radius: 7, color: '#fff', fillColor: '#EF4444', fillOpacity: 1 }).addTo(replayMap).bindPopup('End: ' + replayPoints[replayPoints.length - 1].time_fmt);
                replayMap.fitBounds(poly.getBounds(), { padding: [30, 30] });

                if (activeType === 'replay') {
                    replayIdx = 0;
                    replayMarker = L.circleMarker(coords[0], { radius: 9, color: '#071528', weight: 2, fillColor: '#F5C542', fillOpacity: 1 }).addTo(replayMap);
                    const updatePt = (i) => {
                        const pt = replayPoints[i];
                        if (!pt) return;
                        replayMarker.setLatLng([pt.lat, pt.lng]);
                        document.getElementById('rpRange').value = i;
                        document.getElementById('rpStatus').textContent = `${pt.time_fmt} • ${pt.speed_kmh} km/h`;
                    };
                    document.getElementById('rpRange').addEventListener('input', e => { replayIdx = +e.target.value; updatePt(replayIdx); });
                    document.getElementById('rpResetBtn').addEventListener('click', () => { stopReplay(); replayIdx = 0; updatePt(0); });
                    document.getElementById('rpPlayBtn').addEventListener('click', () => {
                        if (replayTimer) { stopReplay(); return; }
                        document.getElementById('rpPlayBtn').innerHTML = '<i class="fa-solid fa-pause"></i> Pause';
                        const stepMs = +document.getElementById('rpSpeed').value;
                        replayTimer = setInterval(() => {
                            if (replayIdx >= replayPoints.length - 1) { stopReplay(); return; }
                            replayIdx++;
                            updatePt(replayIdx);
                        }, stepMs);
                    });
                }
            }, 80);
        }
    }

    // Wire events
    document.querySelectorAll('#trcNav button').forEach(btn => {
        btn.addEventListener('click', () => { setActiveNav(btn.dataset.type); loadReport(false); });
    });
    document.getElementById('trcPeriod').addEventListener('change', e => {
        document.querySelectorAll('.trc-custom-col').forEach(el => el.classList.toggle('d-none', e.target.value !== 'custom'));
    });
    document.getElementById('trcShowBtn').addEventListener('click', () => loadReport(false));
    document.getElementById('trcForceRefresh').addEventListener('click', () => loadReport(true));
    document.getElementById('trcExportCsv').addEventListener('click', () => {
        window.location.href = API_URL + '?' + buildQuery({ format: 'csv' });
    });

    setActiveNav(activeType);
    loadReport(false);
})();
</script>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
