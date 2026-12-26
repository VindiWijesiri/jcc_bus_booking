<?php
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Routes & Schedules – ' . EXPRESS_NAME;
$showExpressNav = true;
$buses = BusModel::allBuses(false);
$routesByBus = [];
foreach (BusModel::allRoutes(true) as $rt) {
    $rt['stops'] = BusModel::routeStops((int)$rt['id']);
    $routesByBus[(int)$rt['bus_id']][] = $rt;
}
require __DIR__ . '/includes/header.php';
?>
<div class="jcc-page-header">
    <div class="container">
        <h1>Routes &amp; Schedules</h1>
        <p class="mb-0 opacity-75">Independent route sequences and official daily departure/arrival timings for every Jayathissa Lanka Express bus.</p>
    </div>
</div>
<div class="container py-5">
    <?php foreach ($buses as $bus):
        $busId = (int)$bus['id'];
        $schedules = BusModel::busSchedules($busId, true);
        $busRoutes = $routesByBus[$busId] ?? [];
    ?>
        <div class="jcc-card-static mb-5 overflow-hidden" id="bus-<?= $busId ?>">
            <div class="p-4 text-white d-flex flex-wrap justify-content-between align-items-center gap-3" style="background:linear-gradient(135deg,#0B1F3A,#1D4ED8);border-bottom:3px solid var(--jcc-gold)">
                <div>
                    <span class="badge bg-warning text-dark me-2"><?= e($bus['bus_code']) ?></span>
                    <span class="badge bg-light text-dark"><?= e($bus['registration_no']) ?></span>
                    <?php if ($bus['ntc_permit_no']): ?>
                        <span class="badge bg-info text-dark ms-1">NTC: <?= e($bus['ntc_permit_no']) ?></span>
                    <?php endif; ?>
                    <h4 class="fw-bold mt-2 mb-1"><?= e($bus['service_name']) ?></h4>
                    <div class="small opacity-85"><i class="fa-solid fa-route text-warning me-1"></i><?= e($bus['main_route_label']) ?></div>
                </div>
                <div>
                    <?php if ($bus['status'] === 'coming_soon'): ?>
                        <span class="badge badge-coming-soon fs-6 px-3 py-2">COMING SOON</span>
                    <?php else: ?>
                        <a href="<?= e(url('booking.php?bus_id=' . $busId)) ?>" class="btn btn-jcc-gold">Book This Bus</a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="p-4">
                <?php if ($schedules): ?>
                    <div class="row g-4 mb-4">
                        <?php foreach ($schedules as $sch): ?>
                            <div class="col-lg-6">
                                <div class="border rounded-3 p-3 h-100 bg-light">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <h6 class="fw-bold mb-0 text-primary"><?= e($sch['schedule_name']) ?></h6>
                                        <span class="badge bg-dark"><?= e($sch['operating_days']) ?></span>
                                    </div>
                                    <div class="table-responsive">
                                        <table class="table table-sm table-striped mb-0">
                                            <thead><tr><th>Stop</th><th class="text-end">Time</th><th>Note</th></tr></thead>
                                            <tbody>
                                                <?php foreach ($sch['stop_times'] as $st): ?>
                                                    <tr>
                                                        <td class="fw-semibold"><?= e($st['stop_name']) ?></td>
                                                        <td class="text-end tabular-nums fw-bold text-primary"><?= e(format_time($st['stop_time'])) ?></td>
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
                    <div class="alert alert-warning mb-4"><i class="fa-solid fa-clock me-2"></i>Official schedule for this upcoming expressway service will be published once approved.</div>
                <?php endif; ?>

                <?php foreach ($busRoutes as $rt): ?>
                    <?php if ($rt['stops']): ?>
                        <h6 class="fw-bold mb-2" style="color:var(--jcc-navy)">
                            <i class="fa-solid fa-map-pin text-warning me-2"></i>Stop Sequence: <?= e($rt['route_name']) ?> (<?= count($rt['stops']) ?> Stops)
                        </h6>
                        <div class="d-flex flex-wrap gap-2">
                            <?php foreach ($rt['stops'] as $stop): ?>
                                <span class="badge <?= $stop['is_timing_point'] ? 'bg-primary text-white' : 'bg-white text-dark border' ?> px-2 py-2 fw-normal">
                                    <strong><?= (int)$stop['stop_order'] ?>.</strong> <?= e($stop['stop_name_en']) ?>
                                    <?php if ($stop['stop_name_si']): ?>
                                        <span class="opacity-75">(<?= e($stop['stop_name_si']) ?>)</span>
                                    <?php endif; ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
