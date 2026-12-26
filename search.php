<?php
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Search Buses – ' . EXPRESS_NAME;
$showExpressNav = true;

$from = trim($_GET['from'] ?? '');
$to = trim($_GET['to'] ?? '');
$date = trim($_GET['date'] ?? date('Y-m-d'));
$passengers = max(1, min(10, (int)($_GET['passengers'] ?? 1)));
$stops = BusModel::allSearchableStops();
$results = [];
$searched = false;

if ($from !== '' && $to !== '') {
    $searched = true;
    $results = BusModel::searchAvailableBuses($from, $to, $date, $passengers);
}

require __DIR__ . '/includes/header.php';
?>
<div class="jcc-page-header">
    <div class="container">
        <h1>Search Buses</h1>
        <p class="mb-0 opacity-75">Find available Jayathissa Lanka Express services, live seat counts, and exact stage-calculated fares.</p>
    </div>
</div>

<div class="container py-4">
    <div class="jcc-card-static p-4 mb-4">
        <form method="get" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Boarding Stop</label>
                <input list="searchStops" name="from" class="form-control" value="<?= e($from) ?>" placeholder="e.g. Siripura" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Destination Stop</label>
                <input list="searchStops" name="to" class="form-control" value="<?= e($to) ?>" placeholder="e.g. Mahiyanganaya" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold">Travel Date</label>
                <input type="date" name="date" class="form-control" value="<?= e($date) ?>" min="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="col-md-1 col-5">
                <label class="form-label small fw-semibold">Seats</label>
                <input type="number" name="passengers" class="form-control" value="<?= $passengers ?>" min="1" max="10" required>
            </div>
            <div class="col-md-2 col-7">
                <button type="submit" class="btn btn-jcc-navy w-100"><i class="fa-solid fa-magnifying-glass me-1"></i>Search</button>
            </div>
        </form>
        <datalist id="searchStops">
            <?php foreach ($stops as $st): ?>
                <option value="<?= e($st['stop_name_en']) ?>"><?= e($st['stop_name_si'] ?? '') ?></option>
            <?php endforeach; ?>
        </datalist>
    </div>

    <?php if ($searched): ?>
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="fw-bold mb-0"><?= count($results) ?> Service(s) Found: <?= e($from) ?> → <?= e($to) ?></h5>
            <span class="badge bg-primary-subtle text-primary fs-6"><?= e(format_date($date)) ?></span>
        </div>

        <?php if (!$results): ?>
            <div class="jcc-card-static p-5 text-center">
                <i class="fa-solid fa-bus-simple fa-3x text-muted mb-3"></i>
                <h5>No direct scheduled buses matched your stop selection</h5>
                <p class="text-muted">Try exact stop names from our <a href="<?= e(url('fares.php')) ?>">Bus Fares table</a> or browse <a href="<?= e(url('routes.php')) ?>">Routes &amp; Schedules</a>.</p>
            </div>
        <?php else: ?>
            <div class="d-grid gap-3">
                <?php foreach ($results as $r): ?>
                    <div class="jcc-card p-4">
                        <div class="row align-items-center g-3">
                            <div class="col-lg-4">
                                <span class="badge bg-primary-subtle text-primary mb-1"><?= e($r['bus_code']) ?></span>
                                <span class="badge bg-light text-dark border mb-1"><?= e($r['registration_no']) ?></span>
                                <h5 class="fw-bold mb-1" style="color:var(--jcc-navy)"><?= e($r['service_name']) ?></h5>
                                <div class="small text-muted"><?= e($r['vehicle_type']) ?> &bull; <?= e($r['schedule_name']) ?></div>
                            </div>
                            <div class="col-lg-3">
                                <div class="d-flex align-items-center gap-3">
                                    <div>
                                        <div class="fw-bold fs-5"><?= e(format_time($r['departure_time'])) ?></div>
                                        <div class="small text-muted"><?= e($r['from_stage']['stop_name_en']) ?></div>
                                    </div>
                                    <i class="fa-solid fa-arrow-right text-warning"></i>
                                    <div>
                                        <div class="fw-bold fs-5"><?= e(format_time($r['arrival_time'])) ?></div>
                                        <div class="small text-muted"><?= e($r['to_stage']['stop_name_en']) ?></div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-lg-2 text-lg-center">
                                <div class="small text-muted">Available Seats</div>
                                <div class="fw-bold fs-5 <?= $r['available_seats'] >= $passengers ? 'text-success' : 'text-danger' ?>"><?= $r['available_seats'] ?> / <?= $r['seat_capacity'] ?></div>
                            </div>
                            <div class="col-lg-3 text-lg-end">
                                <div class="small text-muted">Fare per Seat: <strong>LKR <?= e(format_money($r['fare_per_seat'])) ?></strong></div>
                                <div class="fs-4 fw-bold text-primary tabular-nums mb-2">LKR <?= e(format_money($r['total_fare'])) ?></div>
                                <?php if ($r['available_seats'] >= $passengers): ?>
                                    <a href="<?= e(url('booking.php?bus_id=' . $r['bus_id'] . '&schedule_id=' . $r['schedule_id'] . '&from_stage=' . $r['from_stage']['id'] . '&to_stage=' . $r['to_stage']['id'] . '&date=' . urlencode($date) . '&passengers=' . $passengers)) ?>" class="btn btn-jcc-gold w-100">
                                        <i class="fa-solid fa-chair me-1"></i>Select Seats
                                    </a>
                                <?php else: ?>
                                    <button class="btn btn-secondary w-100" disabled>Insufficient Seats</button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <div class="alert alert-info">Enter your boarding stop, destination stop, and travel date above to view available services and fares.</div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
