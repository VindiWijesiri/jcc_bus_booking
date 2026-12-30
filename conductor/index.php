<?php
/**
 * JCC.LK - Dedicated Real-Time Bus Conductor Portal (Mobile-First)
 * Shows live seat layout, booked passengers, cash-to-collect, check-in toggles,
 * and automatic real-time AJAX updates with instant alerts on new bookings!
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_permission('conductor.portal');

$me = current_user();
$isSuper = is_super_admin();

if ($isSuper) {
    $myBuses = BusModel::allBuses(false);
} else {
    $stmt = db()->prepare(
        'SELECT b.* FROM buses b
         INNER JOIN conductor_bus_assignments cba ON cba.bus_id = b.id
         WHERE cba.user_id = ?
         ORDER BY b.id ASC'
    );
    $stmt->execute([(int)$me['id']]);
    $myBuses = $stmt->fetchAll();
}

$selectedBusId = isset($_GET['bus_id']) ? (int)$_GET['bus_id'] : (int)($myBuses[0]['id'] ?? 0);
$allowedIds = array_map(static fn($b) => (int)$b['id'], $myBuses);
if ($myBuses && !in_array($selectedBusId, $allowedIds, true)) {
    $selectedBusId = (int)$myBuses[0]['id'];
}

$schedules = $selectedBusId ? BusModel::busSchedules($selectedBusId, true) : [];
$selectedDate = (isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date'])) ? $_GET['date'] : date('Y-m-d');
$selectedSched = !empty($_GET['schedule_id']) ? (int)$_GET['schedule_id'] : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title>Conductor Live Seat Portal – JCC Express</title>
    <script>(function(){try{var t=localStorage.getItem('jcc_theme')||'light';document.documentElement.setAttribute('data-theme',t);document.documentElement.setAttribute('data-bs-theme',t);}catch(e){}})();</script>
    <link rel="icon" type="image/png" sizes="32x32" href="<?= e(url('assets/images/favicon-32.png')) ?>">
    <link rel="icon" type="image/png" sizes="256x256" href="<?= e(url('assets/images/favicon.png')) ?>">
    <link rel="apple-touch-icon" href="<?= e(url('assets/images/favicon.png')) ?>">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
    <link href="<?= e(url('assets/css/theme-dark.css?v=2')) ?>" rel="stylesheet">
    <link href="<?= e(url('assets/css/popup.css?v=1')) ?>" rel="stylesheet">
    <style>
        body { background: #F1F5F9; }
        .cond-header { background: linear-gradient(135deg,#071528,#0B1F3A 65%,#1D4ED8); color:#fff; border-bottom:3px solid #D4A017; }
        .live-dot { width:10px;height:10px;border-radius:50%;background:#22C55E;display:inline-block;box-shadow:0 0 0 0 rgba(34,197,94,.7);animation:pulseLive 1.8s infinite; }
        @keyframes pulseLive { 0%{box-shadow:0 0 0 0 rgba(34,197,94,.7)} 70%{box-shadow:0 0 0 8px rgba(34,197,94,0)} 100%{box-shadow:0 0 0 0 rgba(34,197,94,0)} }
        .seat-btn.boarded { background:#16A34A; border-color:#14532D; color:#fff; }
        .stat-pill { background:#fff;border-radius:12px;padding:.75rem;border:1px solid #E2E8F0;text-align:center; }
        .stat-pill .num { font-size:1.35rem;font-weight:800;line-height:1.1; }
    </style>
</head>
<body>
<header class="cond-header py-3 sticky-top shadow-sm">
    <div class="container d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-2">
            <div class="bg-white rounded-3 px-2 py-1 shadow-sm">
                <img src="<?= e(url('assets/images/jcc-logo.png')) ?>" alt="<?= e(COMPANY_NAME) ?>" style="height:32px;width:auto;display:block">
            </div>
            <div class="d-none d-sm-block border-start ps-2 ms-1 border-secondary">
                <div class="fw-bold small lh-1">Conductor Live Portal</div>
                <div class="small text-warning" style="font-size:.72rem"><?= e($me['full_name']) ?></div>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <div class="jcc-controls notranslate" translate="no">
                <div class="dropdown">
                    <button type="button" class="jcc-lang-drop-btn" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Select Language">
                        <i class="fa-solid fa-globe"></i><span data-lang-current>EN</span><i class="fa-solid fa-chevron-down" style="font-size:.6rem"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end jcc-lang-menu">
                        <li><button type="button" class="dropdown-item is-active" data-lang="en"><span>English</span><i class="fa-solid fa-check jcc-lang-check"></i></button></li>
                        <li><button type="button" class="dropdown-item" data-lang="si"><span>සිංහල</span><i class="fa-solid fa-check jcc-lang-check"></i></button></li>
                        <li><button type="button" class="dropdown-item" data-lang="ta"><span>தமிழ்</span><i class="fa-solid fa-check jcc-lang-check"></i></button></li>
                    </ul>
                </div>
                <button type="button" class="jcc-theme-btn" data-theme-toggle aria-label="Toggle dark mode"><i class="fa-solid fa-moon"></i></button>
            </div>
            <span class="badge bg-dark bg-opacity-50 px-2 py-2 small"><span class="live-dot me-1"></span><span id="liveStatus">Live</span> &bull; <span id="syncTime">--:--</span></span>
            <a href="<?= e(url('conductor/ticket-issue.php?bus_id=' . $selectedBusId)) ?>" class="btn btn-sm btn-warning fw-bold"><i class="fa-solid fa-receipt me-1"></i>Issue Ticket</a>
            <a href="<?= e(url('conductor/maintenance-expense.php?bus_id=' . $selectedBusId)) ?>" class="btn btn-sm btn-outline-light" title="Non-Operating / Maintenance Expense"><i class="fa-solid fa-screwdriver-wrench me-1"></i>Maint.</a>
            <?php if ($isSuper): ?>
                <a href="<?= e(url('admin/dashboard/index.php')) ?>" class="btn btn-sm btn-outline-light">ERP</a>
            <?php endif; ?>
            <a href="<?= e(url('logout.php')) ?>" class="btn btn-sm btn-outline-warning fw-bold"><i class="fa-solid fa-right-from-bracket"></i></a>
        </div>
    </div>
</header>

<main class="container py-3">
    <?php if (!$myBuses): ?>
        <div class="alert alert-warning mt-4">
            <i class="fa-solid fa-triangle-exclamation me-2"></i>
            No bus has been assigned to your conductor account yet. Please contact the JCC Admin Dashboard to assign your bus.
        </div>
    <?php else: ?>
        <!-- Bus / Date / Schedule Filter -->
        <div class="card border-0 shadow-sm rounded-4 mb-3">
            <div class="card-body py-3">
                <form method="get" class="row g-2 align-items-end">
                    <div class="col-md-4 col-12">
                        <label class="form-label small fw-semibold mb-1">Assigned Bus</label>
                        <select name="bus_id" id="busSelect" class="form-select form-select-sm" onchange="this.form.submit()">
                            <?php foreach ($myBuses as $b): ?>
                                <option value="<?= (int)$b['id'] ?>" <?= (int)$b['id']===$selectedBusId?'selected':'' ?>>
                                    <?= e($b['bus_code'] . ' – ' . $b['registration_no'] . ' (' . $b['service_name'] . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4 col-7">
                        <label class="form-label small fw-semibold mb-1">Schedule / Trip</label>
                        <select name="schedule_id" id="schedSelect" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="0">All Trips Today</option>
                            <?php foreach ($schedules as $sc): ?>
                                <option value="<?= (int)$sc['id'] ?>" <?= (int)$sc['id']===$selectedSched?'selected':'' ?>>
                                    <?= e($sc['schedule_name'] . ' (' . format_time($sc['departure_time']) . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3 col-5">
                        <label class="form-label small fw-semibold mb-1">Date</label>
                        <input type="date" name="date" id="dateInput" class="form-control form-control-sm" value="<?= e($selectedDate) ?>" onchange="this.form.submit()">
                    </div>
                    <div class="col-md-1 col-12">
                        <button type="button" id="manualRefresh" class="btn btn-primary btn-sm w-100" title="Refresh Now"><i class="fa-solid fa-rotate"></i></button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Live Update Toast Alert -->
        <div id="liveAlert" class="alert alert-success py-2 small d-none shadow-sm"><i class="fa-solid fa-bell me-1"></i><span id="liveAlertText">Seat map updated!</span></div>

        <!-- KPI Strip -->
        <div class="row g-2 mb-3">
            <div class="col-4 col-md-2"><div class="stat-pill"><div class="num text-success" id="stAvail">-</div><div class="small text-muted">Available</div></div></div>
            <div class="col-4 col-md-2"><div class="stat-pill"><div class="num text-danger" id="stConf">-</div><div class="small text-muted">Paid/Conf.</div></div></div>
            <div class="col-4 col-md-2"><div class="stat-pill"><div class="num text-warning" id="stCash">-</div><div class="small text-muted">Cash Pending</div></div></div>
            <div class="col-4 col-md-2"><div class="stat-pill"><div class="num text-info" id="stLock">-</div><div class="small text-muted">Card Lock</div></div></div>
            <div class="col-4 col-md-2"><div class="stat-pill"><div class="num text-primary" id="stBoard">-</div><div class="small text-muted">Boarded</div></div></div>
            <div class="col-4 col-md-2"><div class="stat-pill"><div class="num text-dark tabular-nums" style="font-size:1.05rem" id="stCollect">LKR 0</div><div class="small text-muted">To Collect</div></div></div>
        </div>

        <div class="row g-3">
            <!-- Visual Seat Map -->
            <div class="col-lg-5">
                <div class="card border-0 shadow-sm rounded-4 h-100">
                    <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center">
                        <strong class="small" style="color:#0B1F3A"><i class="fa-solid fa-chair me-1 text-primary"></i>Live Seat Map</strong>
                        <span class="small text-muted">Auto-syncs every 6s</span>
                    </div>
                    <div class="card-body">
                        <div class="d-flex flex-wrap gap-2 justify-content-center small mb-3">
                            <span><span class="seat-legend-box bg-white align-middle me-1"></span>Free</span>
                            <span><span class="seat-legend-box align-middle me-1" style="background:#DC2626;border-color:#991B1B"></span>Paid</span>
                            <span><span class="seat-legend-box align-middle me-1" style="background:#FED7AA;border-color:#EA580C"></span>Cash</span>
                            <span><span class="seat-legend-box align-middle me-1" style="background:#FEF3C7;border-color:#F59E0B"></span>Lock</span>
                            <span><span class="seat-legend-box align-middle me-1" style="background:#16A34A;border-color:#14532D"></span>Boarded</span>
                        </div>
                        <div class="seat-map-wrapper" id="liveSeatMap">
                            <div class="text-center text-muted py-4 small">Loading live seat map...</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Passenger Manifest -->
            <div class="col-lg-7">
                <div class="card border-0 shadow-sm rounded-4 h-100">
                    <div class="card-header bg-white border-bottom d-flex justify-content-between align-items-center">
                        <strong class="small" style="color:#0B1F3A"><i class="fa-solid fa-users me-1 text-warning"></i>Booked Passengers (<span id="paxCount">0</span>)</strong>
                        <span class="small text-muted">Tap Check-In or Collect Cash</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr><th>Seat</th><th>Passenger</th><th>Route</th><th>Payment</th><th>Actions</th></tr>
                            </thead>
                            <tbody id="manifestBody">
                                <tr><td colspan="5" class="text-center py-4 text-muted small">Loading manifest...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</main>

<div id="google_translate_element" aria-hidden="true"></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(url('assets/js/theme-lang.js')) ?>"></script>
<script src="<?= e(url('assets/js/preserve-scroll.js?v=1')) ?>"></script>
<script src="<?= e(url('assets/js/popup.js?v=1')) ?>"></script>
<script src="https://translate.google.com/translate_a/element.js?cb=googleTranslateElementInit" async defer></script>
<?php if ($myBuses): ?>
<script>
(function(){
    const apiUrl = <?= json_encode(url('api/conductor-live.php')) ?>;
    const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
    const busId = <?= $selectedBusId ?>;
    const schedId = <?= $selectedSched ?>;
    const dateVal = <?= json_encode($selectedDate) ?>;
    let lastHash = null;

    function esc(s){ const d = document.createElement('div'); d.textContent = s ?? ''; return d.innerHTML; }

    function renderSeats(bus, seats){
        const rows = {};
        seats.forEach(s => { (rows[s.row_number] = rows[s.row_number] || []).push(s); });
        const rowKeys = Object.keys(rows).map(Number).sort((a,b)=>a-b);
        const maxRow = rowKeys[rowKeys.length - 1];
        let html = '<div class="seat-driver-bar"><span><i class="fa-solid fa-door-open me-1"></i>Entry</span><span><i class="fa-solid fa-dharmachakra me-1"></i>Driver</span></div>';
        rowKeys.forEach(rk => {
            const rSeats = rows[rk];
            const isBack = rSeats.length >= 5 && rk === maxRow;
            html += '<div class="seat-row">';
            rSeats.forEach((s, idx) => {
                if (!isBack && idx === 2) html += '<div class="seat-aisle"></div>';
                const tip = s.passenger_name ? `${s.seat_number}: ${s.passenger_name} (${s.boarding_stop} → ${s.destination}) [${s.status.toUpperCase()}]` : `Seat ${s.seat_number}: Available`;
                html += `<button type="button" class="seat-btn ${esc(s.status)}" title="${esc(tip)}">${esc(s.seat_number)}</button>`;
            });
            html += '</div>';
        });
        document.getElementById('liveSeatMap').innerHTML = html;
    }

    function renderManifest(list){
        document.getElementById('paxCount').textContent = list.length;
        const tbody = document.getElementById('manifestBody');
        if (!list.length) {
            tbody.innerHTML = '<tr><td colspan="5" class="text-center py-4 text-muted small">No seats booked yet for this trip/date.</td></tr>';
            return;
        }
        let html = '';
        list.forEach(r => {
            const paid = r.payment_status === 'paid';
            const boarded = Number(r.is_boarded) === 1;
            const payBadge = paid
                ? '<span class="badge bg-success">PAID</span>'
                : `<span class="badge bg-warning text-dark">CASH LKR ${Number(r.total_fare).toLocaleString('en-US')}</span>`;
            const boardBtn = `<button class="btn btn-sm ${boarded?'btn-success':'btn-outline-success'} py-0 px-2" onclick="toggleBoard(${r.booking_seat_id})">${boarded?'<i class="fa-solid fa-check"></i> In':'Check In'}</button>`;
            const cashBtn = !paid ? `<button class="btn btn-sm btn-primary py-0 px-2 ms-1" onclick="collectCash(${r.booking_id}, '${esc(r.booking_ref)}')">Collect</button>` : '';
            html += `<tr>
                <td><span class="badge bg-dark fs-6">${esc(r.seat_number)}</span></td>
                <td class="small">
                    <div class="fw-bold">${esc(r.contact_name)}</div>
                    <a href="tel:${esc(r.contact_phone)}" class="text-primary text-decoration-none"><i class="fa-solid fa-phone me-1"></i>${esc(r.contact_phone)}</a>
                    <div class="text-muted" style="font-size:.7rem">${esc(r.booking_ref)}</div>
                </td>
                <td class="small">${esc(r.boarding_stop)} → ${esc(r.destination_stop)}</td>
                <td class="small">${payBadge}</td>
                <td class="text-nowrap">${boardBtn}${cashBtn}</td>
            </tr>`;
        });
        tbody.innerHTML = html;
    }

    async function sync(){
        try {
            const qs = `?bus_id=${busId}&schedule_id=${schedId}&date=${encodeURIComponent(dateVal)}`;
            const res = await fetch(apiUrl + qs, { headers:{ 'Accept':'application/json' } });
            const data = await res.json();
            if (!data.ok) return;
            document.getElementById('syncTime').textContent = data.synced_at;
            document.getElementById('stAvail').textContent = data.stats.available;
            document.getElementById('stConf').textContent = data.stats.confirmed;
            document.getElementById('stCash').textContent = data.stats.reserved_cash;
            document.getElementById('stLock').textContent = data.stats.locked;
            document.getElementById('stBoard').textContent = data.stats.boarded;
            document.getElementById('stCollect').textContent = 'LKR ' + Number(data.stats.cash_to_collect).toLocaleString('en-US', {maximumFractionDigits:0});

            if (lastHash !== null && lastHash !== data.change_hash) {
                const box = document.getElementById('liveAlert');
                document.getElementById('liveAlertText').textContent = 'Live update detected at ' + data.synced_at + ' — seat map refreshed!';
                box.classList.remove('d-none');
                setTimeout(() => box.classList.add('d-none'), 4500);
            }
            lastHash = data.change_hash;
            renderSeats(data.bus, data.seats);
            renderManifest(data.manifest);
        } catch (e) {
            document.getElementById('liveStatus').textContent = 'Offline';
        }
    }

    window.toggleBoard = async function(seatRowId){
        const fd = new FormData();
        fd.append('csrf_token', csrfToken);
        fd.append('action', 'toggle_boarded');
        fd.append('booking_seat_id', seatRowId);
        await fetch(apiUrl, { method:'POST', body:fd });
        sync();
    };

    window.collectCash = async function(bookingId, ref){
        if (!confirm(`Confirm cash collected for booking ${ref}? This marks booking PAID/CONFIRMED and sends confirmation SMS via Text.lk.`)) return;
        const fd = new FormData();
        fd.append('csrf_token', csrfToken);
        fd.append('action', 'collect_cash');
        fd.append('booking_id', bookingId);
        const r = await fetch(apiUrl, { method:'POST', body:fd });
        const d = await r.json();
        alert(d.ok ? (d.message + (d.sms_status === 'sent' ? ' (SMS sent via Text.lk!)' : '')) : (d.error || 'Error'));
        sync();
    };

    document.getElementById('manualRefresh')?.addEventListener('click', sync);
    sync();
    setInterval(sync, 6000);
})();
</script>
<?php endif; ?>
</body>
</html>
