<?php
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Search Buses – ' . EXPRESS_NAME;
$showExpressNav = true;

$from = trim($_GET['from'] ?? '');
$to = trim($_GET['to'] ?? '');
$date = trim($_GET['date'] ?? date('Y-m-d'));
$passengers = max(1, min(10, (int)($_GET['passengers'] ?? 1)));
$stops = BusModel::allSearchableStops();
$buses = BusModel::allBuses(true);
$results = [];
$searched = false;

if ($from !== '' && $to !== '') {
    $searched = true;
    $results = BusModel::searchAvailableBuses($from, $to, $date, $passengers);
}

$popularPairs = [
    ['Siripura', 'Mahiyanganaya'],
    ['Dehiaththakandiya', 'Kandy'],
    ['Nuwaragala', 'Kandy'],
    ['Ihala Yakkure', 'Mahiyanganaya'],
    ['Siripura', 'Kandy'],
    ['Mahiyanganaya', 'Siripura'],
];

require __DIR__ . '/includes/header.php';
?>
<link href="<?= e(url('assets/css/about.css?v=8')) ?>" rel="stylesheet">

<!-- FULL-BLEED CUSTOM BANNER HERO -->
<section class="jcc-about-hero">
    <div class="jcc-about-hero-bg" aria-hidden="true">
        <img src="<?= e(url('assets/images/search-banner.jpg')) ?>" alt="Search Jayathissa Lanka Express Buses">
        <div class="jcc-about-hero-scrim"></div>
    </div>
    <div class="container jcc-about-hero-inner">
        <span class="jcc-about-eyebrow">
            <span class="jcc-intro-badge-dot"></span>Live Journey Finder
        </span>
        <h1>Search Buses</h1>
        <p class="jcc-about-hero-lead">Find available Jayathissa Lanka Express services, live seat counts, departure timings, and exact approved stage-calculated fares between any two stops.</p>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= e(url('routes.php')) ?>" class="btn btn-jcc-gold px-4">
                <i class="fa-solid fa-route me-2"></i>All Routes &amp; Schedules
            </a>
            <a href="<?= e(url('fares.php')) ?>" class="btn btn-jcc-ghost px-4">
                <i class="fa-solid fa-tags me-2"></i>Official Fare Tables
            </a>
        </div>
        <div class="jcc-about-hero-meta">
            <span><i class="fa-solid fa-bus"></i><?= count($buses) ?> Active Daily Coaches</span>
            <span><i class="fa-solid fa-location-dot"></i><?= count($stops) ?>+ Searchable Stops</span>
            <span><i class="fa-solid fa-shield-halved"></i>Real-Time Seat Availability</span>
        </div>
    </div>
</section>

<!-- SEARCH FORM BAND -->
<section class="jcc-about-band-alt" style="padding-top:2.75rem;padding-bottom:3.5rem">
    <div class="container">
        <div class="jcc-exp-panel jcc-exp-panel-gold mb-4">
            <div class="jcc-exp-panel-head">
                <div>
                    <h4 class="mb-0"><i class="fa-solid fa-magnifying-glass text-warning me-2"></i>Find Your Journey</h4>
                    <small class="text-muted">Enter your boarding stop, destination stop, travel date, and seat count.</small>
                </div>
                <?php if ($searched): ?>
                    <a href="<?= e(url('search.php')) ?>" class="btn btn-outline-secondary btn-sm rounded-pill px-3">Clear Search</a>
                <?php endif; ?>
            </div>
            <form method="get" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Boarding Stop *</label>
                    <div class="jcc-stop" data-stop-dd>
                        <input type="text" name="from" class="form-control" value="<?= e($from) ?>" placeholder="e.g. Siripura" required autocomplete="off">
                        <div class="jcc-stop-menu" hidden>
                            <?php foreach ($stops as $st): ?>
                                <button type="button" data-value="<?= e($st['stop_name_en']) ?>">
                                    <strong><?= e($st['stop_name_en']) ?></strong>
                                    <?php if (!empty($st['stop_name_si'])): ?><small><?= e($st['stop_name_si']) ?></small><?php endif; ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Destination Stop *</label>
                    <div class="jcc-stop" data-stop-dd>
                        <input type="text" name="to" class="form-control" value="<?= e($to) ?>" placeholder="e.g. Mahiyanganaya" required autocomplete="off">
                        <div class="jcc-stop-menu" hidden>
                            <?php foreach ($stops as $st): ?>
                                <button type="button" data-value="<?= e($st['stop_name_en']) ?>">
                                    <strong><?= e($st['stop_name_en']) ?></strong>
                                    <?php if (!empty($st['stop_name_si'])): ?><small><?= e($st['stop_name_si']) ?></small><?php endif; ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Travel Date *</label>
                    <input type="date" name="date" class="form-control" value="<?= e($date) ?>" min="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="col-md-1 col-5">
                    <label class="form-label small fw-semibold">Seats</label>
                    <input type="number" name="passengers" class="form-control" value="<?= $passengers ?>" min="1" max="10" required>
                </div>
                <div class="col-md-2 col-7">
                    <button type="submit" class="btn btn-jcc-navy w-100 fw-semibold"><i class="fa-solid fa-magnifying-glass me-1"></i>Search</button>
                </div>
            </form>
            <datalist id="searchStops">
                <?php foreach ($stops as $st): ?>
                    <option value="<?= e($st['stop_name_en']) ?>"><?= e($st['stop_name_si'] ?? '') ?></option>
                <?php endforeach; ?>
            </datalist>

            <div class="d-flex flex-wrap align-items-center gap-2 mt-3 pt-3 border-top">
                <span class="small fw-semibold text-muted me-1">Popular Routes:</span>
                <?php foreach ($popularPairs as $pp): ?>
                    <a href="<?= e(url('search.php?from=' . urlencode($pp[0]) . '&to=' . urlencode($pp[1]) . '&date=' . urlencode($date) . '&passengers=' . $passengers)) ?>" class="jcc-filter-chip text-decoration-none">
                        <?= e($pp[0]) ?> <i class="fa-solid fa-arrow-right mx-1 opacity-50" style="font-size:.65rem"></i> <?= e($pp[1]) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if ($searched): ?>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h4 class="fw-bold mb-0" style="color:var(--jcc-navy);font-family:var(--jcc-display)">
                        <?= count($results) ?> Service<?= count($results) === 1 ? '' : 's' ?> Found: <?= e($from) ?> <i class="fa-solid fa-arrow-right text-warning mx-1 fs-6"></i> <?= e($to) ?>
                    </h4>
                    <small class="text-muted">Showing live seat availability for <?= $passengers ?> passenger<?= $passengers > 1 ? 's' : '' ?>.</small>
                </div>
                <span class="badge bg-primary-subtle text-primary fs-6 px-3 py-2 rounded-pill"><i class="fa-regular fa-calendar me-1"></i><?= e(format_date($date)) ?></span>
            </div>

            <?php if (!$results): ?>
                <div class="jcc-exp-panel p-5 text-center">
                    <div class="jcc-value-icon mx-auto mb-3"><i class="fa-solid fa-bus-simple"></i></div>
                    <h4 class="fw-bold" style="color:var(--jcc-navy)">No Direct Scheduled Buses Matched</h4>
                    <p class="text-muted mb-4 mx-auto" style="max-width:34rem">Please double-check your boarding and destination stop names against our official fare stage tables, or browse active daily timetables.</p>
                    <div class="d-flex flex-wrap justify-content-center gap-2">
                        <a href="<?= e(url('fares.php')) ?>" class="btn btn-jcc-gold px-4">View Fare Tables</a>
                        <a href="<?= e(url('routes.php')) ?>" class="btn btn-outline-primary px-4">Browse Schedules</a>
                    </div>
                </div>
            <?php else: ?>
                <div class="d-grid gap-3">
                    <?php foreach ($results as $r): ?>
                        <div class="jcc-exp-result-card">
                            <div class="row align-items-center g-3">
                                <div class="col-lg-4">
                                    <div class="d-flex flex-wrap gap-1 mb-2">
                                        <span class="badge bg-warning text-dark"><?= e($r['bus_code']) ?></span>
                                        <span class="badge bg-light text-dark border"><?= e($r['registration_no']) ?></span>
                                    </div>
                                    <h5 class="fw-bold mb-1" style="color:var(--jcc-navy);font-family:var(--jcc-display)"><?= e($r['service_name']) ?></h5>
                                    <div class="small text-muted"><?= e($r['vehicle_type']) ?> &bull; <?= e($r['schedule_name']) ?></div>
                                </div>
                                <div class="col-lg-3">
                                    <div class="jcc-exp-time-track">
                                        <div>
                                            <div class="fw-bold fs-5" style="color:var(--jcc-navy)"><?= e(format_time($r['departure_time'])) ?></div>
                                            <div class="small text-muted"><?= e($r['from_stage']['stop_name_en']) ?></div>
                                        </div>
                                        <div class="jcc-exp-time-line"></div>
                                        <div class="text-end">
                                            <div class="fw-bold fs-5" style="color:var(--jcc-navy)"><?= e(format_time($r['arrival_time'])) ?></div>
                                            <div class="small text-muted"><?= e($r['to_stage']['stop_name_en']) ?></div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-lg-2 text-lg-center">
                                    <div class="small text-muted">Available Seats</div>
                                    <div class="fw-bold fs-5 <?= $r['available_seats'] >= $passengers ? 'text-success' : 'text-danger' ?>"><?= $r['available_seats'] ?> / <?= $r['seat_capacity'] ?></div>
                                    <span class="jcc-exp-fare-pill mt-1">LKR <?= e(format_money($r['fare_per_seat'])) ?> / seat</span>
                                </div>
                                <div class="col-lg-3 text-lg-end">
                                    <div class="small text-muted">Total for <?= $passengers ?> Seat<?= $passengers > 1 ? 's' : '' ?></div>
                                    <div class="fs-4 fw-bold text-primary tabular-nums mb-2">LKR <?= e(format_money($r['total_fare'])) ?></div>
                                    <?php if ($r['available_seats'] >= $passengers): ?>
                                        <a href="<?= e(url('booking.php?bus_id=' . $r['bus_id'] . '&schedule_id=' . $r['schedule_id'] . '&from_stage=' . $r['from_stage']['id'] . '&to_stage=' . $r['to_stage']['id'] . '&date=' . urlencode($date) . '&passengers=' . $passengers)) ?>" class="btn btn-jcc-gold w-100 fw-bold">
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
            <!-- How It Works Guide when landing fresh -->
            <div class="row g-3 mt-1">
                <div class="col-md-4">
                    <div class="jcc-exp-step">
                        <b>01</b>
                        <h5>Pick Your Route &amp; Date</h5>
                        <p>Type or pick any registered boarding and destination stop — or tap a popular route chip above.</p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="jcc-exp-step">
                        <b>02</b>
                        <h5>Compare Times &amp; Fares</h5>
                        <p>See live available seat counts and exact fares calculated directly from approved fare stages.</p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="jcc-exp-step">
                        <b>03</b>
                        <h5>Select Seats &amp; Get QR Ticket</h5>
                        <p>Choose your preferred seats on the interactive map, pay via cash or DirectPay, and board easily.</p>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
