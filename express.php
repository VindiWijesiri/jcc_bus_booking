<?php
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Jayathissa Lanka Express – Reliable Journeys. Professional Service.';
$showExpressNav = true;
$buses = BusModel::allBuses(false);
$schedules = BusModel::busSchedules(null, true);
$stops = BusModel::allSearchableStops();
require __DIR__ . '/includes/header.php';
?>
<section class="jcc-hero">
    <div class="container">
        <div class="row align-items-center g-4">
            <div class="col-lg-8">
                <span class="jcc-hero-badge mb-3"><i class="fa-solid fa-bus"></i> Passenger Transportation Division</span>
                <h1 class="mb-2"><?= e(EXPRESS_NAME) ?></h1>
                <p class="fs-4 text-warning fw-semibold mb-3"><?= e(EXPRESS_TAGLINE) ?></p>
                <p class="lead mb-4">Daily scheduled passenger services connecting Nuwaragala, Siripura, Ihala Yakkure, Dehiaththakandiya, Mahiyanganaya, Kandy, and our upcoming A/C Expressway Coach to Colombo.</p>
                <div class="d-flex flex-wrap gap-3">
                    <a href="<?= e(url('booking.php')) ?>" class="btn btn-jcc-gold btn-lg"><i class="fa-solid fa-ticket me-2"></i>Reserve Your Seat</a>
                    <a href="<?= e(url('routes.php')) ?>" class="btn btn-outline-light btn-lg rounded-3"><i class="fa-solid fa-clock me-2"></i>View Timetables</a>
                    <a href="<?= e(url('special-hire.php')) ?>" class="btn btn-outline-warning btn-lg rounded-3"><i class="fa-solid fa-van-shuttle me-2"></i>Special Hire</a>
                </div>
            </div>
        </div>
    </div>
</section>

<div class="container">
    <div class="jcc-search-card">
        <form action="<?= e(url('search.php')) ?>" method="get" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-muted">Departure Stop</label>
                <input list="expStops" name="from" class="form-control" placeholder="Select boarding stop" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-muted">Destination Stop</label>
                <input list="expStops" name="to" class="form-control" placeholder="Select destination stop" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-muted">Journey Date</label>
                <input type="date" name="date" class="form-control" value="<?= date('Y-m-d') ?>" min="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="col-md-1 col-5">
                <label class="form-label small fw-semibold text-muted">Pax</label>
                <input type="number" name="passengers" class="form-control" value="1" min="1" max="10">
            </div>
            <div class="col-md-2 col-7">
                <button type="submit" class="btn btn-jcc-navy w-100"><i class="fa-solid fa-magnifying-glass me-1"></i>Search Buses</button>
            </div>
        </form>
        <datalist id="expStops">
            <?php foreach ($stops as $st): ?>
                <option value="<?= e($st['stop_name_en']) ?>"><?= e($st['stop_name_si'] ?? '') ?></option>
            <?php endforeach; ?>
        </datalist>
    </div>
</div>

<div class="container py-5">
    <div class="row g-4 mb-5">
        <?php foreach ($buses as $bus): ?>
            <div class="col-md-6">
                <div class="jcc-card p-4 h-100">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <div>
                            <span class="badge bg-primary-subtle text-primary me-1"><?= e($bus['bus_code']) ?></span>
                            <span class="badge bg-light text-dark border"><?= e($bus['registration_no']) ?></span>
                        </div>
                        <?php if ($bus['status'] === 'coming_soon'): ?>
                            <span class="badge badge-coming-soon">COMING SOON</span>
                        <?php else: ?>
                            <span class="badge bg-success-subtle text-success">OPERATING DAILY</span>
                        <?php endif; ?>
                    </div>
                    <h4 class="fw-bold mb-1" style="color:var(--jcc-navy)"><?= e($bus['service_name']) ?></h4>
                    <div class="small text-muted mb-2">
                        <i class="fa-solid fa-bus me-1"></i><?= e($bus['vehicle_type']) ?> &nbsp;|&nbsp;
                        <i class="fa-solid fa-chair me-1"></i><?= (int)$bus['seat_capacity'] ?> Seats
                        <?php if ($bus['ntc_permit_no']): ?>
                            &nbsp;|&nbsp; NTC Permit: <strong><?= e($bus['ntc_permit_no']) ?></strong>
                        <?php endif; ?>
                    </div>
                    <p class="small mb-3"><i class="fa-solid fa-route text-warning me-2"></i><strong><?= e($bus['main_route_label']) ?></strong></p>
                    <p class="small text-muted mb-3"><?= e($bus['description']) ?></p>
                    <div class="d-flex flex-wrap gap-2">
                        <?php if ($bus['status'] === 'coming_soon'): ?>
                            <span class="btn btn-outline-secondary btn-sm disabled">Fares &amp; Launch Soon</span>
                        <?php else: ?>
                            <a href="<?= e(url('booking.php?bus_id=' . (int)$bus['id'])) ?>" class="btn btn-jcc-gold btn-sm">Book Seats</a>
                            <a href="<?= e(url('fares.php?bus_id=' . (int)$bus['id'])) ?>" class="btn btn-outline-primary btn-sm">View Fare Stages</a>
                            <a href="<?= e(url('routes.php#bus-' . (int)$bus['id'])) ?>" class="btn btn-outline-dark btn-sm">Timetable</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
