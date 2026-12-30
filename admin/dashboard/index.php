<?php
/**
 * JCC.LK - Executive ERP Administration Dashboard
 * Deep Navy / Royal Blue / Champagne Gold Enterprise Theme
 * Every KPI card & tile redirects directly to its linked module with an Enter icon.
 */
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('dashboard.view');

$pageTitle = 'Dashboard Overview';
$buses = BusModel::allBuses(false);
$routes = BusModel::allRoutes(false);

$filters = [
    'range'      => $_GET['range'] ?? 'month',
    'start_date' => $_GET['start_date'] ?? null,
    'end_date'   => $_GET['end_date'] ?? null,
    'bus_id'     => $_GET['bus_id'] ?? null,
    'route_id'   => $_GET['route_id'] ?? null,
    'real_only'  => isset($_GET['real_only']) && $_GET['real_only'] === '1',
];

$s = FinanceModel::getDashboardSummary($filters);
$charts = FinanceModel::getChartData($filters);
$integrations = FinanceModel::getIntegrationStatuses();
$fleetGps = has_permission('gps.view')
    ? GpsReportService::getDashboardFleetMetrics(
        (string)$filters['range'],
        $filters['start_date'] ?: null,
        $filters['end_date'] ?: null,
        !empty($filters['bus_id']) ? (int)$filters['bus_id'] : null
    )
    : null;
$upcomingTrips = [];
try {
    $upcomingTrips = db()->query(
        "SELECT enquiry_ref, customer_name, journey_date, pickup_location, destination,
                quoted_amount, paid_amount, balance_amount, payment_status, quotation_status
         FROM special_hire_enquiries
         WHERE quotation_status IN ('confirmed','completed','approved')
         ORDER BY journey_date ASC, id DESC LIMIT 5"
    )->fetchAll();
} catch (Throwable $e) {}

require dirname(__DIR__) . '/includes/header.php';
?>

<!-- EXECUTIVE HEADER STRIP -->
<div class="dash-hero-strip mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
    <div>
        <div class="small text-uppercase fw-bold" style="color:#F5C542;letter-spacing:1.3px;font-size:.68rem">
            <i class="fa-solid fa-crown me-1"></i>Executive Fleet &amp; Financial Cockpit
        </div>
        <h4 class="mb-0 fw-bold text-white"><?= e(COMPANY_NAME) ?></h4>
        <div class="small opacity-75 mt-1">
            Reporting Period: <strong><?= e(format_date($s['range_start'])) ?> – <?= e(format_date($s['range_end'])) ?></strong>
            &bull; Timezone: <strong><?= e($s['timezone']) ?></strong>
            &bull; Click any card (<i class="fa-solid fa-arrow-right-to-bracket mx-1" style="color:#F5C542"></i>) to open its module
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(url('admin/operations/index.php?new=1')) ?>" class="btn btn-warning btn-sm fw-bold px-3">
            <i class="fa-solid fa-plus me-1"></i>New Daily Trip
        </a>
        <a href="<?= e(url('admin/maintenance/non-operating.php')) ?>" class="btn btn-outline-light btn-sm fw-semibold px-3">
            <i class="fa-solid fa-screwdriver-wrench me-1"></i>Non-Op Expense
        </a>
        <a href="<?= e(url('admin/finance/salaries.php')) ?>" class="btn btn-outline-light btn-sm fw-semibold px-3">
            <i class="fa-solid fa-money-check-dollar me-1"></i>Payroll
        </a>
    </div>
</div>

<!-- FILTER BAR -->
<div class="erp-panel mb-4 border-0 shadow-sm">
    <div class="erp-panel-body py-3">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-2 col-6">
                <label class="form-label small fw-bold mb-1 text-muted">Date Range</label>
                <select name="range" class="form-select form-select-sm" id="dashRange">
                    <option value="today" <?= $filters['range']==='today'?'selected':'' ?>>Today</option>
                    <option value="yesterday" <?= $filters['range']==='yesterday'?'selected':'' ?>>Yesterday</option>
                    <option value="week" <?= $filters['range']==='week'?'selected':'' ?>>This Week</option>
                    <option value="month" <?= $filters['range']==='month'?'selected':'' ?>>This Month</option>
                    <option value="custom" <?= $filters['range']==='custom'?'selected':'' ?>>Custom Range</option>
                </select>
            </div>
            <div class="col-md-2 col-6 custom-date-col <?= $filters['range']==='custom'?'':'d-none' ?>">
                <label class="form-label small fw-bold mb-1 text-muted">From</label>
                <input type="date" name="start_date" class="form-control form-control-sm" value="<?= e($s['range_start']) ?>">
            </div>
            <div class="col-md-2 col-6 custom-date-col <?= $filters['range']==='custom'?'':'d-none' ?>">
                <label class="form-label small fw-bold mb-1 text-muted">To</label>
                <input type="date" name="end_date" class="form-control form-control-sm" value="<?= e($s['range_end']) ?>">
            </div>
            <div class="col-md-3 col-6">
                <label class="form-label small fw-bold mb-1 text-muted">Bus / Vehicle</label>
                <select name="bus_id" class="form-select form-select-sm">
                    <option value="">All Buses</option>
                    <?php foreach ($buses as $b): ?>
                        <option value="<?= (int)$b['id'] ?>" <?= (string)$filters['bus_id']===(string)$b['id']?'selected':'' ?>><?= e($b['bus_code'] . ' - ' . $b['registration_no']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 col-6">
                <label class="form-label small fw-bold mb-1 text-muted">Route</label>
                <select name="route_id" class="form-select form-select-sm">
                    <option value="">All Routes</option>
                    <?php foreach ($routes as $rt): ?>
                        <option value="<?= (int)$rt['id'] ?>" <?= (string)$filters['route_id']===(string)$rt['id']?'selected':'' ?>><?= e($rt['route_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 col-12 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1 fw-bold"><i class="fa-solid fa-filter me-1"></i>Apply</button>
                <div class="dropdown">
                    <button type="button" class="btn btn-warning btn-sm fw-bold dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Quick Add Transaction">
                        <i class="fa-solid fa-plus"></i> Add
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow">
                        <li><h6 class="dropdown-header small text-uppercase">Quick Create</h6></li>
                        <li><a class="dropdown-item small" href="<?= e(url('admin/operations/index.php?new=1')) ?>"><i class="fa-solid fa-bus text-primary me-2"></i>Add New Trip / Operation</a></li>
                        <li><a class="dropdown-item small" href="<?= e(url('admin/bookings/index.php')) ?>"><i class="fa-solid fa-ticket text-success me-2"></i>Create Booking</a></li>
                        <li><a class="dropdown-item small" href="<?= e(url('admin/finance/expenses.php')) ?>"><i class="fa-solid fa-receipt text-danger me-2"></i>Record Expense</a></li>
                        <li><a class="dropdown-item small" href="<?= e(url('admin/maintenance/non-operating.php')) ?>"><i class="fa-solid fa-screwdriver-wrench text-warning me-2"></i>Add Maintenance Expense</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item small" href="<?= e(url('admin/finance/vendors.php')) ?>"><i class="fa-solid fa-store text-info me-2"></i>Add Vendor / Shop</a></li>
                    </ul>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- TODAY'S SUMMARY (ALL CLICKABLE WITH ENTER ICON) -->
<div class="dash-section-title">Today's Summary (<?= date('d M Y') ?>)</div>
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-2">
        <a href="<?= e(url('admin/operations/index.php')) ?>" class="kpi-card-link accent-green p-3">
            <div class="d-flex justify-content-between align-items-start mb-2">
                <div class="kpi-label mb-0">Today's Income</div>
                <span class="kpi-enter" title="Open Daily Operations"><i class="fa-solid fa-arrow-right-to-bracket"></i></span>
            </div>
            <div class="kpi-value text-success fs-5">LKR <?= e(format_money($s['today_income'])) ?></div>
        </a>
    </div>
    <div class="col-sm-6 col-xl-2">
        <a href="<?= e(url('admin/finance/expenses.php')) ?>" class="kpi-card-link accent-red p-3">
            <div class="d-flex justify-content-between align-items-start mb-2">
                <div class="kpi-label mb-0">Today's Expenses</div>
                <span class="kpi-enter" title="Open Expense Management"><i class="fa-solid fa-arrow-right-to-bracket"></i></span>
            </div>
            <div class="kpi-value text-danger fs-5">LKR <?= e(format_money($s['today_expenses'])) ?></div>
        </a>
    </div>
    <div class="col-sm-6 col-xl-2">
        <a href="<?= e(url('admin/finance/profit-loss.php')) ?>" class="kpi-card-link accent-navy p-3">
            <div class="d-flex justify-content-between align-items-start mb-2">
                <div class="kpi-label mb-0">Today's Net Profit</div>
                <span class="kpi-enter" title="Open Profit &amp; Loss"><i class="fa-solid fa-arrow-right-to-bracket"></i></span>
            </div>
            <div class="kpi-value text-primary fs-5">LKR <?= e(format_money($s['today_profit'])) ?></div>
        </a>
    </div>
    <div class="col-sm-6 col-xl-2">
        <a href="<?= e(url('admin/finance/cash-book.php')) ?>" class="kpi-card-link accent-gold p-3">
            <div class="d-flex justify-content-between align-items-start mb-2">
                <div class="kpi-label mb-0">Cash in Hand</div>
                <span class="kpi-enter" title="Open Cash Book"><i class="fa-solid fa-arrow-right-to-bracket"></i></span>
            </div>
            <div class="kpi-value fs-5">LKR <?= e(format_money($s['cash_in_hand'])) ?></div>
        </a>
    </div>
    <div class="col-sm-6 col-xl-2">
        <a href="<?= e(url('admin/operations/index.php')) ?>" class="kpi-card-link accent-indigo p-3">
            <div class="d-flex justify-content-between align-items-start mb-2">
                <div class="kpi-label mb-0">Trips Today</div>
                <span class="kpi-enter" title="View Trips"><i class="fa-solid fa-arrow-right-to-bracket"></i></span>
            </div>
            <div class="kpi-value fs-4"><?= (int)$s['today_trips'] ?></div>
        </a>
    </div>
    <div class="col-sm-6 col-xl-2">
        <a href="<?= e(url('admin/operations/index.php?tab=summary')) ?>" class="kpi-card-link accent-teal p-3">
            <div class="d-flex justify-content-between align-items-start mb-2">
                <div class="kpi-label mb-0">Completed Ops</div>
                <span class="kpi-enter" title="View Summary"><i class="fa-solid fa-arrow-right-to-bracket"></i></span>
            </div>
            <div class="kpi-value fs-4"><?= (int)$s['today_completed'] ?></div>
        </a>
    </div>
</div>

<!-- PERIOD FINANCIAL SUMMARY (INCL. TOTAL SALARY + CLICKABLE ENTER ICONS) -->
<div class="dash-section-title">Period Financial Summary (<?= e(format_date($s['range_start'])) ?> – <?= e(format_date($s['range_end'])) ?>)</div>
<div class="row g-3 mb-4">
    <div class="col-md-6 col-xl-3">
        <a href="<?= e(url('admin/operations/bank-deposits.php')) ?>" class="kpi-card-link accent-gold p-3">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="kpi-label">Total Bank Deposits</div>
                    <div class="kpi-value fs-5">LKR <?= e(format_money($s['total_bank_deposits'])) ?></div>
                    <div class="small text-muted" style="font-size:.73rem">Transfers only (not income)</div>
                    <div class="mt-1">
                        <?php if ($s['discrepancy_deposits'] > 0): ?>
                            <span class="badge bg-danger" style="font-size:.66rem">Discrepancy: <?= (int)$s['discrepancy_deposits'] ?></span>
                        <?php elseif ($s['unreconciled_deposits'] > 0): ?>
                            <span class="badge bg-warning text-dark" style="font-size:.66rem">Pending Rec: <?= (int)$s['unreconciled_deposits'] ?></span>
                        <?php elseif ($s['has_bank_data']): ?>
                            <span class="badge bg-success" style="font-size:.66rem">Reconciled</span>
                        <?php else: ?>
                            <span class="badge bg-secondary" style="font-size:.66rem">No Deposits Yet</span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="d-flex flex-column align-items-end gap-2">
                    <span class="kpi-enter"><i class="fa-solid fa-arrow-right-to-bracket"></i></span>
                    <div class="kpi-icon bg-warning-subtle text-dark" style="width:40px;height:40px"><i class="fa-solid fa-building-columns"></i></div>
                </div>
            </div>
        </a>
    </div>
    <div class="col-md-6 col-xl-3">
        <a href="<?= e(url('admin/operations/index.php?tab=summary')) ?>" class="kpi-card-link accent-green p-3">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="kpi-label">Total Monthly Income</div>
                    <div class="kpi-value text-success fs-5">LKR <?= e(format_money($s['period_income'])) ?></div>
                    <div class="small text-muted" style="font-size:.73rem"><?= (int)$s['period_trips'] ?> operation(s)</div>
                </div>
                <div class="d-flex flex-column align-items-end gap-2">
                    <span class="kpi-enter"><i class="fa-solid fa-arrow-right-to-bracket"></i></span>
                    <div class="kpi-icon bg-success-subtle text-success" style="width:40px;height:40px"><i class="fa-solid fa-arrow-trend-up"></i></div>
                </div>
            </div>
        </a>
    </div>
    <div class="col-md-6 col-xl-3">
        <a href="<?= e(url('admin/finance/expenses.php')) ?>" class="kpi-card-link accent-red p-3">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="kpi-label">Total Monthly Expenses</div>
                    <div class="kpi-value text-danger fs-5">LKR <?= e(format_money($s['period_expenses'])) ?></div>
                    <div class="small text-muted" style="font-size:.73rem">Operating &amp; approved</div>
                </div>
                <div class="d-flex flex-column align-items-end gap-2">
                    <span class="kpi-enter"><i class="fa-solid fa-arrow-right-to-bracket"></i></span>
                    <div class="kpi-icon bg-danger-subtle text-danger" style="width:40px;height:40px"><i class="fa-solid fa-arrow-trend-down"></i></div>
                </div>
            </div>
        </a>
    </div>
    <div class="col-md-6 col-xl-3">
        <a href="<?= e(url('admin/finance/profit-loss.php')) ?>" class="kpi-card-link accent-navy p-3">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="kpi-label">Monthly Net Profit</div>
                    <div class="kpi-value text-primary fs-5">LKR <?= e(format_money($s['period_profit'])) ?></div>
                    <div class="small text-muted" style="font-size:.73rem">Income &minus; Expenses</div>
                </div>
                <div class="d-flex flex-column align-items-end gap-2">
                    <span class="kpi-enter"><i class="fa-solid fa-arrow-right-to-bracket"></i></span>
                    <div class="kpi-icon bg-primary-subtle text-primary" style="width:40px;height:40px"><i class="fa-solid fa-sack-dollar"></i></div>
                </div>
            </div>
        </a>
    </div>

    <!-- Second Row: Bank Balance, Loans & Payables, TOTAL SALARY, Pending Staff Payments -->
    <div class="col-md-6 col-xl-3">
        <a href="<?= e(url('admin/operations/bank-deposits.php')) ?>" class="kpi-card-link accent-teal p-3">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="kpi-label">Bank Balance</div>
                    <div class="kpi-value fs-5">LKR <?= e(format_money($s['bank_balance'])) ?></div>
                    <div class="small text-muted mt-1" style="font-size:.7rem">
                        <?php if (!$s['has_bank_data']): ?>
                            <span class="badge bg-secondary me-1">No Bank Data</span>Zero deposits yet
                        <?php else: ?>
                            <span class="badge bg-success me-1">Synced</span>Rec: <?= e($s['last_bank_reconciled_at'] ? format_date($s['last_bank_reconciled_at']) : 'Pending') ?>
                        <?php endif; ?>
                        <?php if ($s['sync_failed_cnt'] > 0): ?><span class="badge bg-danger ms-1">Fail: <?= (int)$s['sync_failed_cnt'] ?></span><?php endif; ?>
                        <?php if ($s['sync_pending_cnt'] > 0): ?><span class="badge bg-warning text-dark ms-1">Sync: <?= (int)$s['sync_pending_cnt'] ?></span><?php endif; ?>
                    </div>
                </div>
                <span class="kpi-enter"><i class="fa-solid fa-arrow-right-to-bracket"></i></span>
            </div>
        </a>
    </div>
    <div class="col-md-6 col-xl-3">
        <a href="<?= e(url('admin/finance/loans.php')) ?>" class="kpi-card-link accent-red p-3">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="kpi-label">Loans &amp; Supplier Payables</div>
                    <div class="kpi-value fs-5">LKR <?= e(format_money($s['outstanding_loans'])) ?></div>
                    <div class="small text-muted mt-1" style="font-size:.72rem">Vendor Credit Due: <strong class="text-danger">LKR <?= e(format_money($s['open_payables_due'])) ?></strong></div>
                </div>
                <span class="kpi-enter"><i class="fa-solid fa-arrow-right-to-bracket"></i></span>
            </div>
        </a>
    </div>
    <div class="col-md-6 col-xl-3">
        <a href="<?= e(url('admin/finance/salaries.php?month=' . urlencode($s['salary_month']))) ?>" class="kpi-card-link accent-indigo p-3">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="kpi-label">Total Salary (<?= e($s['salary_month']) ?>)</div>
                    <div class="kpi-value fs-5" style="color:#4338CA">LKR <?= e(format_money($s['total_salary'])) ?></div>
                    <div class="small text-muted mt-1" style="font-size:.72rem">Advances Out: <strong>LKR <?= e(format_money($s['outstanding_advances'])) ?></strong></div>
                </div>
                <span class="kpi-enter"><i class="fa-solid fa-arrow-right-to-bracket"></i></span>
            </div>
        </a>
    </div>
    <div class="col-md-6 col-xl-3">
        <a href="<?= e(url('admin/finance/salaries.php?month=' . urlencode($s['salary_month']))) ?>" class="kpi-card-link accent-gold p-3">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="kpi-label">Pending Staff Payments</div>
                    <div class="kpi-value fs-5">LKR <?= e(format_money($s['pending_staff_payments'])) ?></div>
                    <div class="small text-muted mt-1" style="font-size:.72rem">Unpaid payroll balance</div>
                </div>
                <span class="kpi-enter"><i class="fa-solid fa-arrow-right-to-bracket"></i></span>
            </div>
        </a>
    </div>
</div>

<!-- BUS DAILY RUNNING HOURS & DISTANCE (GPS TELEMETRY) -->
<?php if ($fleetGps):
    $gpsRangeParam = http_build_query([
        'period' => $fleetGps['range']['period'],
        'from'   => $fleetGps['range']['start_date'],
        'to'     => $fleetGps['range']['end_date'],
    ]);
?>
<div class="erp-panel mb-4 border-0 shadow-sm">
    <div class="erp-panel-header flex-wrap gap-2">
        <div>
            <h6 class="mb-0"><i class="fa-solid fa-gauge-high text-primary me-2"></i>Bus Daily Running Hours, Total KM &amp; Stop Time</h6>
            <div class="small text-muted" style="font-size:.72rem">
                Real GPS telemetry &bull; Period: <strong><?= e($fleetGps['range']['label']) ?></strong> &bull; Click the <i class="fa-solid fa-eye text-primary mx-1"></i> icon to open detailed Trips, Stops, Route, Chart &amp; Replay reports
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= e(url('admin/settings/gps-reports.php?bus_id=all&type=summary&' . $gpsRangeParam)) ?>" class="btn btn-sm btn-dark fw-semibold">
                <i class="fa-solid fa-eye me-1 text-warning"></i>Open Reports Console
            </a>
            <a href="<?= e(url('admin/settings/gps.php')) ?>" class="btn btn-sm btn-outline-primary">
                <i class="fa-solid fa-map-location-dot me-1"></i>Live Map
            </a>
        </div>
    </div>
    <div class="erp-panel-body pb-2">
        <div class="row g-3 mb-3">
            <div class="col-6 col-md-3">
                <div class="rounded-3 p-3 bg-primary-subtle h-100">
                    <div class="small text-uppercase fw-bold text-primary" style="font-size:.68rem">Fleet Total Distance</div>
                    <div class="fs-5 fw-bold text-dark mt-1 tabular-nums"><?= number_format((float)$fleetGps['totals']['distance_km'], 2) ?> km</div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="rounded-3 p-3 bg-success-subtle h-100">
                    <div class="small text-uppercase fw-bold text-success" style="font-size:.68rem">Total Running Hours</div>
                    <div class="fs-5 fw-bold text-dark mt-1 tabular-nums"><?= e($fleetGps['totals']['running_fmt']) ?></div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="rounded-3 p-3 bg-warning-subtle h-100">
                    <div class="small text-uppercase fw-bold text-dark" style="font-size:.68rem">Total Stop Time</div>
                    <div class="fs-5 fw-bold text-dark mt-1 tabular-nums"><?= e($fleetGps['totals']['stop_fmt']) ?></div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="rounded-3 p-3 bg-info-subtle h-100">
                    <div class="small text-uppercase fw-bold text-info-emphasis" style="font-size:.68rem">Trips / Avg Speed</div>
                    <div class="fs-5 fw-bold text-dark mt-1 tabular-nums"><?= (int)$fleetGps['totals']['trips_count'] ?> trips &bull; <?= number_format((float)$fleetGps['totals']['avg_speed_kmh'], 1) ?> km/h</div>
                </div>
            </div>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0 align-middle">
            <thead>
                <tr>
                    <th>Bus / Vehicle</th>
                    <th>GPS Source</th>
                    <th class="text-end">Total KM</th>
                    <th class="text-end">Running Hours</th>
                    <th class="text-end">Total Stop Time</th>
                    <th class="text-center">Trips</th>
                    <th class="text-end">Avg Speed</th>
                    <th class="text-end">Max Speed</th>
                    <th class="text-center" style="width:90px">Details</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($fleetGps['buses'] as $gb): ?>
                    <tr>
                        <td>
                            <div class="fw-bold"><?= e($gb['bus_code']) ?> &bull; <?= e($gb['short_reg']) ?></div>
                            <div class="small text-muted"><?= e($gb['registration_no']) ?></div>
                        </td>
                        <td>
                            <?php if ($gb['provider'] === 'lankagps'): ?>
                                <span class="badge bg-success-subtle text-success border border-success-subtle"><i class="fa-solid fa-satellite-dish me-1"></i>Traccar Live</span>
                            <?php elseif ($gb['provider'] === 'ktrack'): ?>
                                <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle"><i class="fa-solid fa-location-dot me-1"></i>KainGlobe</span>
                            <?php else: ?>
                                <span class="badge bg-secondary-subtle text-secondary">No GPS</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end fw-bold tabular-nums text-primary"><?= number_format((float)$gb['distance_km'], 2) ?> km</td>
                        <td class="text-end fw-semibold tabular-nums text-success"><?= e($gb['running_fmt']) ?></td>
                        <td class="text-end tabular-nums text-warning-emphasis"><?= e($gb['stop_fmt']) ?></td>
                        <td class="text-center"><span class="badge bg-light text-dark border"><?= (int)$gb['trips_count'] ?></span></td>
                        <td class="text-end tabular-nums"><?= number_format((float)$gb['avg_speed_kmh'], 1) ?> km/h</td>
                        <td class="text-end tabular-nums"><?= number_format((float)$gb['max_speed_kmh'], 1) ?> km/h</td>
                        <td class="text-center">
                            <a href="<?= e(url('admin/settings/gps-reports.php?bus_id=' . (int)$gb['bus_id'] . '&type=trips&' . $gpsRangeParam)) ?>"
                               class="btn btn-sm btn-primary py-1 px-2" title="View detailed Trips, Stops, KM, Chart &amp; Replay">
                                <i class="fa-solid fa-eye"></i>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- BOOKINGS & DOCUMENT ALERTS -->
<div class="row g-3 mb-4">
    <div class="col-lg-7">
        <div class="erp-panel h-100 border-0 shadow-sm">
            <div class="erp-panel-header">
                <div>
                    <h6 class="mb-0"><i class="fa-solid fa-ticket text-primary me-2"></i>Booking Summary</h6>
                    <div class="small text-muted" style="font-size:.72rem">Period: <?= e(format_date($s['range_start'])) ?> – <?= e(format_date($s['range_end'])) ?> (<?= e($s['timezone']) ?>)</div>
                </div>
                <a href="<?= e(url('admin/bookings/index.php')) ?>" class="btn btn-sm btn-outline-primary">Manage <i class="fa-solid fa-arrow-right-to-bracket ms-1"></i></a>
            </div>
            <div class="erp-panel-body">
                <div class="row g-3 text-center">
                    <div class="col-3"><a href="<?= e(url('admin/bookings/index.php?status=pending')) ?>" class="dash-mini-tile bg-warning-subtle"><i class="fa-solid fa-arrow-up-right-from-square mini-enter"></i><div class="fs-3 fw-bold text-dark"><?= (int)$s['pending_bookings'] ?></div><div class="small fw-semibold">Pending</div></a></div>
                    <div class="col-3"><a href="<?= e(url('admin/bookings/index.php?status=confirmed')) ?>" class="dash-mini-tile bg-success-subtle"><i class="fa-solid fa-arrow-up-right-from-square mini-enter"></i><div class="fs-3 fw-bold text-success"><?= (int)$s['confirmed_bookings'] ?></div><div class="small fw-semibold">Confirmed</div></a></div>
                    <div class="col-3"><a href="<?= e(url('admin/bookings/index.php?status=cancelled')) ?>" class="dash-mini-tile bg-danger-subtle"><i class="fa-solid fa-arrow-up-right-from-square mini-enter"></i><div class="fs-3 fw-bold text-danger"><?= (int)$s['cancelled_bookings'] ?></div><div class="small fw-semibold">Cancelled</div></a></div>
                    <div class="col-3"><a href="<?= e(url('admin/bookings/index.php')) ?>" class="dash-mini-tile bg-primary-subtle"><i class="fa-solid fa-arrow-up-right-from-square mini-enter"></i><div class="fs-3 fw-bold text-primary"><?= (int)$s['seats_reserved'] ?></div><div class="small fw-semibold">Seats Reserved</div></a></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="erp-panel h-100 border-0 shadow-sm">
            <div class="erp-panel-header">
                <h6 class="mb-0"><i class="fa-solid fa-shield-halved text-warning me-2"></i>Document Alerts</h6>
                <a href="<?= e(url('admin/documents/compliance.php')) ?>" class="btn btn-sm btn-outline-warning text-dark">View All <i class="fa-solid fa-arrow-right-to-bracket ms-1"></i></a>
            </div>
            <div class="erp-panel-body">
                <div class="row g-3 text-center">
                    <div class="col-4"><a href="<?= e(url('admin/documents/compliance.php')) ?>" class="dash-mini-tile bg-danger-subtle"><i class="fa-solid fa-arrow-up-right-from-square mini-enter"></i><div class="fs-3 fw-bold text-danger"><?= (int)$s['docs_expired'] ?></div><div class="small fw-semibold">Expired</div></a></div>
                    <div class="col-4"><a href="<?= e(url('admin/documents/compliance.php')) ?>" class="dash-mini-tile bg-warning-subtle"><i class="fa-solid fa-arrow-up-right-from-square mini-enter"></i><div class="fs-3 fw-bold text-dark"><?= (int)$s['docs_expiring_7'] ?></div><div class="small fw-semibold">&le; 7 Days</div></a></div>
                    <div class="col-4"><a href="<?= e(url('admin/documents/compliance.php')) ?>" class="dash-mini-tile bg-info-subtle"><i class="fa-solid fa-arrow-up-right-from-square mini-enter"></i><div class="fs-3 fw-bold text-info"><?= (int)$s['docs_expiring_30'] ?></div><div class="small fw-semibold">&le; 30 Days</div></a></div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- LIVE INTEGRATION CONNECTION STATUS & SUPER ADMIN AUDIT HUB -->
<div class="row g-3 mb-4">
    <div class="col-lg-6">
        <div class="erp-panel h-100 border-0 shadow-sm">
            <div class="erp-panel-header">
                <h6 class="mb-0"><i class="fa-solid fa-signal text-success me-2"></i>Live Integration Connection Status</h6>
                <?php if (has_permission('settings.manage')): ?>
                    <a href="<?= e(url('admin/settings/integrations.php')) ?>" class="btn btn-sm btn-outline-secondary">Configure <i class="fa-solid fa-arrow-right-to-bracket ms-1"></i></a>
                <?php endif; ?>
            </div>
            <div class="erp-panel-body d-flex flex-column gap-2 small">
                <?php
                $dp = $integrations['directpay'];
                $sm = $integrations['sms'];
                $gp = $integrations['gps'];
                ?>
                <a href="<?= e(url('admin/settings/integrations.php')) ?>" class="d-flex justify-content-between align-items-center p-2 border rounded-3 text-decoration-none text-reset">
                    <div>
                        <div class="fw-bold"><i class="fa-solid fa-credit-card text-primary me-1"></i>DirectPay (<?= e(strtoupper($dp['mode'])) ?>)</div>
                        <div class="text-muted" style="font-size:.72rem">Last Tx: <?= e($dp['last_sync'] ?: 'None yet') ?><?= $dp['fail_cnt'] > 0 ? ' • Failed: ' . $dp['fail_cnt'] : '' ?><?= $dp['error'] ? ' • ' . e($dp['error']) : '' ?></div>
                    </div>
                    <span class="badge bg-<?= $dp['connected'] ? 'success' : ($dp['mode']==='disabled' ? 'secondary' : 'danger') ?>"><?= $dp['connected'] ? 'Connected' : ($dp['mode']==='disabled' ? 'Disabled' : 'Disconnected') ?></span>
                </a>
                <a href="<?= e(url('admin/settings/integrations.php')) ?>" class="d-flex justify-content-between align-items-center p-2 border rounded-3 text-decoration-none text-reset">
                    <div>
                        <div class="fw-bold"><i class="fa-solid fa-comment-sms text-info me-1"></i>SMS Gateway (<?= e(strtoupper($sm['provider'])) ?>)</div>
                        <div class="text-muted" style="font-size:.72rem">Last Sent: <?= e($sm['last_ok'] ?: 'None yet') ?><?= $sm['fail_cnt'] > 0 ? ' • Failed: ' . $sm['fail_cnt'] : '' ?><?= $sm['error'] ? ' • ' . e($sm['error']) : '' ?></div>
                    </div>
                    <span class="badge bg-<?= $sm['connected'] ? 'success' : 'secondary' ?>"><?= $sm['connected'] ? 'Connected' : 'Offline' ?></span>
                </a>
                <a href="<?= e(url('admin/settings/gps.php')) ?>" class="d-flex justify-content-between align-items-center p-2 border rounded-3 text-decoration-none text-reset">
                    <div>
                        <div class="fw-bold"><i class="fa-solid fa-location-crosshairs text-warning me-1"></i>Bus GPS Tracking (LankaGPS / KainGlobe)</div>
                        <div class="text-muted" style="font-size:.72rem">
                            LankaGPS: <?= e($gp['traccar_sync'] ?: 'No heartbeat') ?><?= $gp['traccar_error'] ? ' (Err)' : '' ?> &bull;
                            KainGlobe: <?= e($gp['ktrack_sync'] ?: 'No heartbeat') ?><?= $gp['ktrack_error'] ? ' (Err)' : '' ?>
                        </div>
                        <?php foreach ($gp['vehicles'] as $gv): ?>
                            <div class="text-muted" style="font-size:.7rem"><strong><?= e($gv['registration_no']) ?></strong>: <?= e($gv['location_text'] ?: 'Location pending') ?> (<?= e($gv['recorded_at']) ?>)</div>
                        <?php endforeach; ?>
                    </div>
                    <span class="badge bg-<?= ($gp['traccar_enabled'] || $gp['ktrack_enabled']) ? (($gp['traccar_error'] && $gp['ktrack_error']) ? 'danger' : 'success') : 'secondary' ?>">
                        <?= ($gp['traccar_enabled'] || $gp['ktrack_enabled']) ? 'Active' : 'Offline' ?>
                    </span>
                </a>
            </div>
        </div>
    </div>

    <?php if (is_super_admin() || has_permission('reports.view') || has_permission('audit.view')): ?>
    <div class="col-lg-6">
        <div class="erp-panel h-100 border-0 shadow-sm">
            <div class="erp-panel-header">
                <h6 class="mb-0"><i class="fa-solid fa-shield-halved text-warning me-2"></i>Export &amp; Audit Quick Actions</h6>
                <span class="badge bg-dark">Audit Logged</span>
            </div>
            <div class="erp-panel-body">
                <div class="row g-2">
                    <div class="col-6"><a href="<?= e(url('admin/reports/export-audit.php?type=reconciliation&format=csv')) ?>" class="btn btn-sm btn-outline-success w-100 text-start"><i class="fa-solid fa-file-csv me-2"></i>Reconciliation CSV</a></div>
                    <div class="col-6"><a href="<?= e(url('admin/reports/export-audit.php?type=reconciliation&format=pdf')) ?>" target="_blank" class="btn btn-sm btn-outline-danger w-100 text-start"><i class="fa-solid fa-file-pdf me-2"></i>Reconciliation PDF</a></div>
                    <div class="col-6"><a href="<?= e(url('admin/reports/export-audit.php?type=fleet_expenses&format=csv')) ?>" class="btn btn-sm btn-outline-primary w-100 text-start"><i class="fa-solid fa-receipt me-2"></i>Fleet Expenses CSV</a></div>
                    <div class="col-6"><a href="<?= e(url('admin/reports/export-audit.php?type=supplier_credit_ledger&format=csv')) ?>" class="btn btn-sm btn-outline-warning text-dark w-100 text-start"><i class="fa-solid fa-store me-2"></i>Supplier Credit CSV</a></div>
                    <div class="col-6"><a href="<?= e(url('admin/reports/export-audit.php?type=cheque_history&format=csv')) ?>" class="btn btn-sm btn-outline-dark w-100 text-start"><i class="fa-solid fa-money-check me-2"></i>Cheque History CSV</a></div>
                    <div class="col-6"><a href="<?= e(url('admin/reports/maintenance-expenses.php')) ?>" class="btn btn-sm btn-outline-danger w-100 text-start"><i class="fa-solid fa-screwdriver-wrench me-2"></i>Maint. Photo Report</a></div>
                    <div class="col-6"><a href="<?= e(url('admin/documents/index.php')) ?>" class="btn btn-sm btn-outline-secondary w-100 text-start"><i class="fa-solid fa-folder-open me-2"></i>Attachments &amp; Docs</a></div>
                    <div class="col-6"><a href="<?= e(url('admin/settings/audit-log.php')) ?>" class="btn btn-sm btn-outline-primary w-100 text-start"><i class="fa-solid fa-clock-rotate-left me-2"></i>Financial Audit Trail</a></div>
                    <div class="col-12"><a href="<?= e(url('admin/reports/export-audit.php?type=export_logs&format=csv')) ?>" class="btn btn-sm btn-light border w-100 text-start"><i class="fa-solid fa-list-check me-2"></i>Download Sensitive Export History Log (CSV)</a></div>
                </div>
                <div class="small text-muted mt-2" style="font-size:.7rem">Every sensitive download records user, report ref, format, terminal ID, IP, and timestamp.</div>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- 10 PREMIUM GRADIENT CHART.JS VISUALIZATIONS -->
<!-- UPCOMING CONFIRMED SPECIAL HIRE / TRIP QUOTATIONS -->
<div class="erp-panel mb-4 border-0 shadow-sm">
    <div class="erp-panel-header">
        <h6 class="mb-0"><i class="fa-solid fa-van-shuttle text-warning me-2"></i>Confirmed Trip Quotations &amp; Special Hire</h6>
        <a href="<?= e(url('admin/bookings/special-hire.php')) ?>" class="btn btn-sm btn-outline-primary">Manage Quotations <i class="fa-solid fa-arrow-right-to-bracket ms-1"></i></a>
    </div>
    <div class="table-responsive">
        <table class="table table-erp table-sm table-hover mb-0" data-no-datatable="1">
            <thead><tr><th>Ref</th><th>Trip Date</th><th>Customer</th><th>Route</th><th class="text-end">Quoted</th><th class="text-end">Paid</th><th class="text-end">Balance</th><th>Payment / Status</th></tr></thead>
            <tbody>
                <?php foreach ($upcomingTrips as $ut):
                    $ps = $ut['payment_status'] ?? 'unpaid';
                    $pCls = $ps==='paid_full' ? 'success' : ($ps==='advance_paid' ? 'info text-dark' : 'secondary');
                    $pLbl = $ps==='paid_full' ? 'FULL PAYMENT SUCCESSFUL' : ($ps==='advance_paid' ? 'ADVANCE PAID' : 'UNPAID');
                ?>
                    <tr>
                        <td class="fw-bold small"><?= e($ut['enquiry_ref']) ?></td>
                        <td class="small fw-semibold text-primary"><?= e(format_date($ut['journey_date'])) ?></td>
                        <td class="small"><?= e($ut['customer_name']) ?></td>
                        <td class="small"><?= e($ut['pickup_location']) ?> → <?= e($ut['destination']) ?></td>
                        <td class="text-end tabular-nums small"><?= e(format_money($ut['quoted_amount'] ?? 0)) ?></td>
                        <td class="text-end tabular-nums small text-success fw-semibold"><?= e(format_money($ut['paid_amount'] ?? 0)) ?></td>
                        <td class="text-end tabular-nums small fw-bold text-<?= (float)($ut['balance_amount']??0)>0?'danger':'muted' ?>"><?= e(format_money($ut['balance_amount'] ?? 0)) ?></td>
                        <td><span class="badge bg-<?= $pCls ?>" style="font-size:.64rem"><?= e($pLbl) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$upcomingTrips): ?><tr><td colspan="8" class="text-center py-3 text-muted small">No confirmed trip quotations yet. <a href="<?= e(url('admin/bookings/special-hire.php')) ?>">Add a trip quotation</a>.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="dash-section-title">Financial &amp; Operational Analytics</div>
<div class="row g-4">
    <div class="col-lg-6"><div class="erp-panel dash-chart-panel border-0 shadow-sm"><div class="erp-panel-header"><h6 class="mb-0"><i class="fa-solid fa-chart-column text-primary me-2"></i>Daily Income (LKR)</h6><a href="<?= e(url('admin/operations/index.php')) ?>" class="btn btn-sm btn-link p-0 text-decoration-none"><i class="fa-solid fa-arrow-right-to-bracket"></i></a></div><div class="erp-panel-body"><canvas id="chartDailyIncome"></canvas></div></div></div>
    <div class="col-lg-6"><div class="erp-panel dash-chart-panel border-0 shadow-sm"><div class="erp-panel-header"><h6 class="mb-0"><i class="fa-solid fa-building-columns text-warning me-2"></i>Bank Deposit Summary (Transfers)</h6><a href="<?= e(url('admin/operations/bank-deposits.php')) ?>" class="btn btn-sm btn-link p-0 text-decoration-none"><i class="fa-solid fa-arrow-right-to-bracket"></i></a></div><div class="erp-panel-body"><canvas id="chartBankDeposits"></canvas></div></div></div>
    <div class="col-lg-6"><div class="erp-panel dash-chart-panel border-0 shadow-sm"><div class="erp-panel-header"><h6 class="mb-0"><i class="fa-solid fa-arrow-trend-down text-danger me-2"></i>Daily Expenses (LKR)</h6><a href="<?= e(url('admin/finance/expenses.php')) ?>" class="btn btn-sm btn-link p-0 text-decoration-none"><i class="fa-solid fa-arrow-right-to-bracket"></i></a></div><div class="erp-panel-body"><canvas id="chartDailyExpense"></canvas></div></div></div>
    <div class="col-lg-6"><div class="erp-panel dash-chart-panel border-0 shadow-sm"><div class="erp-panel-header"><h6 class="mb-0"><i class="fa-solid fa-chart-line text-success me-2"></i>Net Profit Trend (LKR)</h6><a href="<?= e(url('admin/finance/profit-loss.php')) ?>" class="btn btn-sm btn-link p-0 text-decoration-none"><i class="fa-solid fa-arrow-right-to-bracket"></i></a></div><div class="erp-panel-body"><canvas id="chartProfitTrend"></canvas></div></div></div>
    <div class="col-lg-6"><div class="erp-panel dash-chart-panel border-0 shadow-sm"><div class="erp-panel-header"><h6 class="mb-0"><i class="fa-solid fa-scale-balanced text-primary me-2"></i>Monthly Income vs Expenses</h6><a href="<?= e(url('admin/reports/index.php?report=monthly_pnl')) ?>" class="btn btn-sm btn-link p-0 text-decoration-none"><i class="fa-solid fa-arrow-right-to-bracket"></i></a></div><div class="erp-panel-body"><canvas id="chartMonthlyIE"></canvas></div></div></div>
    <div class="col-lg-6"><div class="erp-panel dash-chart-panel border-0 shadow-sm"><div class="erp-panel-header"><h6 class="mb-0"><i class="fa-solid fa-bus text-dark me-2"></i>Bus-wise Income (LKR)</h6><a href="<?= e(url('admin/buses/index.php')) ?>" class="btn btn-sm btn-link p-0 text-decoration-none"><i class="fa-solid fa-arrow-right-to-bracket"></i></a></div><div class="erp-panel-body"><canvas id="chartBusIncome"></canvas></div></div></div>
    <div class="col-lg-6"><div class="erp-panel dash-chart-panel border-0 shadow-sm"><div class="erp-panel-header"><h6 class="mb-0"><i class="fa-solid fa-wrench text-warning me-2"></i>Bus-wise Expenses (LKR)</h6><a href="<?= e(url('admin/maintenance/non-operating.php')) ?>" class="btn btn-sm btn-link p-0 text-decoration-none"><i class="fa-solid fa-arrow-right-to-bracket"></i></a></div><div class="erp-panel-body"><canvas id="chartBusExpense"></canvas></div></div></div>
    <div class="col-lg-6"><div class="erp-panel dash-chart-panel border-0 shadow-sm"><div class="erp-panel-header"><h6 class="mb-0"><i class="fa-solid fa-sack-dollar text-success me-2"></i>Bus-wise Profit (LKR)</h6><a href="<?= e(url('admin/finance/profit-loss.php')) ?>" class="btn btn-sm btn-link p-0 text-decoration-none"><i class="fa-solid fa-arrow-right-to-bracket"></i></a></div><div class="erp-panel-body"><canvas id="chartBusProfit"></canvas></div></div></div>
    <div class="col-lg-6"><div class="erp-panel dash-chart-panel border-0 shadow-sm"><div class="erp-panel-header"><h6 class="mb-0"><i class="fa-solid fa-gas-pump text-warning me-2"></i>Fuel Expenses Trend (LKR)</h6><a href="<?= e(url('admin/maintenance/fuel.php')) ?>" class="btn btn-sm btn-link p-0 text-decoration-none"><i class="fa-solid fa-arrow-right-to-bracket"></i></a></div><div class="erp-panel-body"><canvas id="chartFuel"></canvas></div></div></div>
    <div class="col-lg-6"><div class="erp-panel dash-chart-panel border-0 shadow-sm"><div class="erp-panel-header"><h6 class="mb-0"><i class="fa-solid fa-chart-pie text-primary me-2"></i>Booking Statistics</h6><a href="<?= e(url('admin/bookings/index.php')) ?>" class="btn btn-sm btn-link p-0 text-decoration-none"><i class="fa-solid fa-arrow-right-to-bracket"></i></a></div><div class="erp-panel-body"><canvas id="chartBookings"></canvas></div></div></div>
</div>

<?php
$chartsJson = json_encode($charts, JSON_UNESCAPED_UNICODE);
$extraScripts = <<<HTML
<script>
document.getElementById('dashRange')?.addEventListener('change', function(){
    document.querySelectorAll('.custom-date-col').forEach(el => {
        el.classList.toggle('d-none', this.value !== 'custom');
    });
});
(function(){
    const data = {$chartsJson};
    const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
    const gridColor = isDark ? 'rgba(148,163,184,0.14)' : 'rgba(15,23,42,0.07)';
    const tickColor = isDark ? '#94A3B8' : '#64748B';
    const lkrFull = v => 'LKR ' + Number(v || 0).toLocaleString('en-US', {maximumFractionDigits:0});
    const lkrShort = v => v >= 1000000 ? (v/1000000).toFixed(1)+'M' : (v >= 1000 ? (v/1000).toFixed(0)+'k' : v);

    function makeGrad(canvasId, topColor, bottomColor) {
        const ctx = document.getElementById(canvasId)?.getContext('2d');
        if (!ctx) return topColor;
        const g = ctx.createLinearGradient(0, 0, 0, 240);
        g.addColorStop(0, topColor);
        g.addColorStop(1, bottomColor);
        return g;
    }

    const barOpts = {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, color: tickColor, font: { weight: '600', size: 11 } } },
            tooltip: { backgroundColor: '#071528', titleColor: '#F5C542', bodyColor: '#FFFFFF', padding: 11, cornerRadius: 10, callbacks: { label: c => ' ' + c.dataset.label + ': ' + lkrFull(c.parsed.y ?? c.parsed) } }
        },
        scales: {
            x: { grid: { display: false }, ticks: { color: tickColor, font: { size: 11, weight: '500' } } },
            y: { beginAtZero: true, border: { display: false }, grid: { color: gridColor, borderDash: [4,4] }, ticks: { color: tickColor, callback: lkrShort } }
        }
    };
    const barDs = (label, values, c1, c2, id) => ({
        label, data: values, backgroundColor: makeGrad(id, c1, c2),
        borderRadius: 8, borderSkipped: false, maxBarThickness: 44
    });

    new Chart('chartDailyIncome',  { type:'bar',  data:{ labels:data.daily.labels,    datasets:[barDs('Income', data.daily.income, '#2563EB', '#0B1F3A', 'chartDailyIncome')] }, options:barOpts });
    new Chart('chartBankDeposits', { type:'bar',  data:{ labels:data.deposits.labels, datasets:[barDs('Bank Deposits', data.deposits.values, '#F5C542', '#B45309', 'chartBankDeposits')] }, options:barOpts });
    new Chart('chartDailyExpense', { type:'bar',  data:{ labels:data.daily.labels,    datasets:[barDs('Expenses', data.daily.expense, '#EF4444', '#991B1B', 'chartDailyExpense')] }, options:barOpts });
    new Chart('chartProfitTrend',  { type:'line', data:{ labels:data.daily.labels,    datasets:[{ label:'Net Profit', data:data.daily.profit, borderColor:'#059669', backgroundColor:makeGrad('chartProfitTrend','rgba(16,185,129,0.28)','rgba(16,185,129,0.01)'), fill:true, tension:0.35, borderWidth:3, pointRadius:5, pointHoverRadius:7, pointBackgroundColor:'#059669', pointBorderColor:'#FFFFFF', pointBorderWidth:2 }] }, options:barOpts });
    new Chart('chartMonthlyIE',    { type:'bar',  data:{ labels:data.monthly.labels,  datasets:[barDs('Income', data.monthly.income, '#1D4ED8', '#0B1F3A', 'chartMonthlyIE'), barDs('Expenses', data.monthly.expense, '#EF4444', '#991B1B', 'chartMonthlyIE')] }, options:barOpts });
    new Chart('chartBusIncome',    { type:'bar',  data:{ labels:data.buswise.labels,  datasets:[barDs('Income', data.buswise.income, '#1E3A8A', '#071528', 'chartBusIncome')] }, options:barOpts });
    new Chart('chartBusExpense',   { type:'bar',  data:{ labels:data.buswise.labels,  datasets:[barDs('Expenses', data.buswise.expense, '#F97316', '#9A3412', 'chartBusExpense')] }, options:barOpts });
    new Chart('chartBusProfit',    { type:'bar',  data:{ labels:data.buswise.labels,  datasets:[barDs('Profit', data.buswise.profit, '#10B981', '#047857', 'chartBusProfit')] }, options:barOpts });
    new Chart('chartFuel',         { type:'line', data:{ labels:data.fuel.labels,     datasets:[{ label:'Fuel Cost', data:data.fuel.values, borderColor:'#D4A017', backgroundColor:makeGrad('chartFuel','rgba(212,160,23,0.3)','rgba(212,160,23,0.01)'), fill:true, tension:0.35, borderWidth:3, pointRadius:5, pointHoverRadius:7, pointBackgroundColor:'#D4A017', pointBorderColor:'#FFFFFF', pointBorderWidth:2 }] }, options:barOpts });
    new Chart('chartBookings',     { type:'doughnut', data:{ labels:data.bookings.labels, datasets:[{ data:data.bookings.values, backgroundColor:['#D4A017','#F5C542','#3B82F6','#059669','#DC2626'], borderWidth:0, hoverOffset:6 }] }, options:{ responsive:true, maintainAspectRatio:false, cutout:'68%', plugins:{ legend:{ position:'bottom', labels:{ usePointStyle:true, boxWidth:8, color:tickColor, font:{ weight:'600', size:11 } } }, tooltip:{ backgroundColor:'#071528', titleColor:'#F5C542', bodyColor:'#FFFFFF', cornerRadius:10 } } } });
})();
</script>
HTML;
require dirname(__DIR__) . '/includes/footer.php';
?>
