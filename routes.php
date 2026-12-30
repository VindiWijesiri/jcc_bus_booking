<?php
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Routes & Schedules – ' . EXPRESS_NAME;
$showExpressNav = true;
$buses = BusModel::allBuses(false);
$routesByBus = [];
$totalStopsCount = 0;
foreach (BusModel::allRoutes(true) as $rt) {
    $rt['stops'] = BusModel::routeStops((int)$rt['id']);
    $totalStopsCount += count($rt['stops']);
    $routesByBus[(int)$rt['bus_id']][] = $rt;
}
$allScheds = BusModel::busSchedules(null, true);

require __DIR__ . '/includes/header.php';
?>
<link href="<?= e(url('assets/css/about.css?v=time1')) ?>" rel="stylesheet">

<!-- FULL-BLEED CUSTOM BANNER HERO -->
<section class="jcc-about-hero">
    <div class="jcc-about-hero-bg" aria-hidden="true">
        <img src="<?= e(url('assets/images/routes-banner.jpg')) ?>" alt="Routes and Schedules">
        <div class="jcc-about-hero-scrim"></div>
    </div>
    <div class="container jcc-about-hero-inner">
        <span class="jcc-about-eyebrow">
            <span class="jcc-intro-badge-dot"></span>Official Network Timetables
        </span>
        <h1>Routes &amp; Schedules</h1>
        <p class="jcc-about-hero-lead">Independent route sequences and daily departure/arrival timings maintained separately for every Jayathissa Lanka Express coach.</p>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= e(url('booking.php')) ?>" class="btn btn-jcc-gold px-4">
                <i class="fa-solid fa-ticket me-2"></i>Book a Seat
            </a>
            <a href="<?= e(url('fares.php')) ?>" class="btn btn-jcc-ghost px-4">
                <i class="fa-solid fa-tags me-2"></i>View Fare Tables
            </a>
        </div>
        <div class="jcc-about-hero-meta">
            <span><i class="fa-solid fa-bus"></i><?= count($buses) ?> Independent Bus Profiles</span>
            <span><i class="fa-solid fa-clock"></i><?= count($allScheds) ?> Scheduled Trips</span>
            <span><i class="fa-solid fa-map-pin"></i><?= $totalStopsCount ?> Mapped Stops</span>
        </div>
    </div>
</section>

<!-- BUS JUMP PILLS & TIMETABLES -->
<section class="jcc-about-band-alt">
    <div class="container">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
            <div>
                <span class="jcc-intro-badge mb-2"><span class="jcc-intro-badge-dot"></span>Quick Jump</span>
                <h2 class="section-title display-heading mb-0">Select a Bus Schedule</h2>
            </div>
            <div class="jcc-exp-bus-tabs">
                <?php foreach ($buses as $b): ?>
                    <a href="#bus-<?= (int)$b['id'] ?>" class="jcc-exp-bus-tab">
                        <strong><?= e($b['bus_code']) ?></strong>
                        <span><?= e($b['registration_no']) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="d-grid gap-4">
            <?php foreach ($buses as $bus):
                $busId = (int)$bus['id'];
                $schedules = BusModel::busSchedules($busId, true);
                $busRoutes = $routesByBus[$busId] ?? [];
            ?>
                <article class="jcc-exp-schedule-card" id="bus-<?= $busId ?>">
                    <div class="jcc-exp-bus-head d-flex flex-wrap justify-content-between align-items-center gap-3">
                        <div>
                            <div class="d-flex flex-wrap gap-1 mb-2">
                                <span class="badge bg-warning text-dark"><?= e($bus['bus_code']) ?></span>
                                <span class="badge bg-light text-dark"><?= e($bus['registration_no']) ?></span>
                                <?php if ($bus['ntc_permit_no']): ?>
                                    <span class="badge bg-info text-dark">NTC: <?= e($bus['ntc_permit_no']) ?></span>
                                <?php endif; ?>
                            </div>
                            <h3 class="fw-bold mb-1" style="font-family:var(--jcc-display);font-size:1.3rem;color:#fff"><?= e($bus['service_name']) ?></h3>
                            <div class="small" style="color:rgba(226,232,240,.85)"><i class="fa-solid fa-route text-warning me-1"></i><?= e($bus['main_route_label']) ?></div>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <?php if ($bus['status'] === 'coming_soon'): ?>
                                <span class="badge badge-coming-soon fs-6 px-3 py-2">COMING SOON</span>
                            <?php else: ?>
                                <a href="<?= e(url('fares.php?bus_id=' . $busId)) ?>" class="btn btn-jcc-ghost btn-sm px-3">Fare Table</a>
                                <a href="<?= e(url('booking.php?bus_id=' . $busId)) ?>" class="btn btn-jcc-gold btn-sm px-3 fw-bold">Book This Bus</a>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="p-4">
                        <div class="mb-4" style="max-width:640px">
                            <?php $stickerCompact = false; require __DIR__ . '/includes/route_sticker.php'; ?>
                        </div>
                        <?php if ($schedules): ?>
                            <div class="row g-4 mb-4">
                                <?php foreach ($schedules as $sch): ?>
                                    <div class="col-lg-6">
                                        <div class="jcc-exp-timetable-box">
                                            <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
                                                <h6 class="fw-bold mb-0" style="color:var(--jcc-navy);font-family:var(--jcc-display)"><i class="fa-solid fa-clock text-warning me-2"></i><?= e($sch['schedule_name']) ?></h6>
                                                <span class="badge bg-dark"><?= e($sch['operating_days']) ?></span>
                                            </div>
                                            <div class="table-responsive">
                                                <table class="table table-sm table-striped mb-0 align-middle">
                                                    <thead><tr><th>Stop</th><th class="text-end">Time</th><th>Note</th></tr></thead>
                                                    <tbody>
                                                        <?php foreach ($sch['stop_times'] as $st): ?>
                                                            <tr>
                                                                <td class="fw-semibold"><?= e($st['stop_name']) ?></td>
                                                                <td class="text-end tabular-nums fw-bold text-primary jcc-time-cell"><?= e(format_time($st['stop_time'])) ?></td>
                                                                <td class="small text-muted"><?= e($st['time_note'] ?? '') ?></td>
                                                            </tr>
                                                        <?php endforeach; ?>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-warning mb-4 rounded-3"><i class="fa-solid fa-clock me-2"></i>Official schedule for this upcoming expressway service will be published once approved.</div>
                        <?php endif; ?>

                        <?php foreach ($busRoutes as $rt): ?>
                            <?php if ($rt['stops']): ?>
                                <div class="pt-3 border-top">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                        <h6 class="fw-bold mb-0" style="color:var(--jcc-navy)">
                                            <i class="fa-solid fa-map-pin text-warning me-2"></i>Stop Sequence: <?= e($rt['route_name']) ?> (<?= count($rt['stops']) ?> Stops)
                                        </h6>
                                        <span class="small text-muted"><span class="badge bg-primary me-1">&nbsp;</span>Timing Point</span>
                                    </div>
                                    <div class="d-flex flex-wrap gap-2">
                                        <?php foreach ($rt['stops'] as $stop): ?>
                                            <span class="jcc-exp-stop-chip<?= $stop['is_timing_point'] ? ' is-timing' : '' ?>">
                                                <strong><?= (int)$stop['stop_order'] ?>.</strong>
                                                <span><?= e($stop['stop_name_en']) ?></span>
                                                <?php if ($stop['stop_name_si']): ?>
                                                    <span class="opacity-75">(<?= e($stop['stop_name_si']) ?>)</span>
                                                <?php endif; ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- TRAVEL NOTE BAND -->
<section class="jcc-about-band" style="padding:3rem 0">
    <div class="container">
        <div class="jcc-welcome-frame">
            <aside class="jcc-welcome-rail">
                <p>Boarding Advisory</p>
                <h2>Arrive 15 Mins Early</h2>
                <span>Check Live Updates</span>
            </aside>
            <div class="jcc-welcome-body">
                <h3>Timetable &amp; Journey Notice</h3>
                <p>Published departure times are scheduled timings. Actual arrival times may vary due to traffic, weather, road conditions, or operational requirements. Please arrive at your designated boarding stop at least 15 minutes prior to departure.</p>
                <div class="d-flex flex-wrap gap-2 pt-1">
                    <a href="tel:<?= e(clean_phone(get_setting('company_phone', COMPANY_PHONE))) ?>" class="btn btn-jcc-navy btn-sm px-3"><i class="fa-solid fa-phone me-1"></i><?= e(get_setting('company_phone', COMPANY_PHONE)) ?></a>
                    <a href="<?= e(url('faq.php')) ?>" class="btn btn-outline-secondary btn-sm px-3">Read Travel FAQs</a>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
