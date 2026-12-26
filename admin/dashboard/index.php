<?php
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

require dirname(__DIR__) . '/includes/header.php';
?>

<?php if ($s['has_demo'] && !$filters['real_only']): ?>
<div class="alert alert-warning border-warning d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 shadow-sm">
    <div>
        <i class="fa-solid fa-flask me-2"></i><strong>DEMO DATA ACTIVE:</strong>
        Some seeded demonstration records are included for initial UI testing. All figures below are dynamically calculated from MySQL.
    </div>
    <div class="d-flex gap-2">
        <a href="?real_only=1" class="btn btn-sm btn-outline-dark">Show Real Data Only</a>
        <?php if (is_super_admin()): ?>
            <a href="<?= e(url('admin/settings/index.php#demo')) ?>" class="btn btn-sm btn-dark">Manage Demo Data</a>
        <?php endif; ?>
    </div>
</div>
<?php elseif ($filters['real_only']): ?>
<div class="alert alert-info d-flex justify-content-between align-items-center mb-3">
    <span><i class="fa-solid fa-filter me-2"></i>Showing <strong>Real Database Records Only</strong> (demo rows excluded).</span>
    <a href="<?= e(url('admin/dashboard/index.php')) ?>" class="btn btn-sm btn-outline-primary">Reset</a>
</div>
<?php endif; ?>

<!-- Quick Actions & Filters -->
<div class="erp-panel mb-4">
    <div class="erp-panel-body py-3">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-2 col-6">
                <label class="form-label small fw-semibold mb-1">Date Range</label>
                <select name="range" class="form-select form-select-sm" id="dashRange">
                    <option value="today" <?= $filters['range']==='today'?'selected':'' ?>>Today</option>
                    <option value="yesterday" <?= $filters['range']==='yesterday'?'selected':'' ?>>Yesterday</option>
                    <option value="week" <?= $filters['range']==='week'?'selected':'' ?>>This Week</option>
                    <option value="month" <?= $filters['range']==='month'?'selected':'' ?>>This Month</option>
                    <option value="custom" <?= $filters['range']==='custom'?'selected':'' ?>>Custom Range</option>
                </select>
            </div>
            <div class="col-md-2 col-6 custom-date-col <?= $filters['range']==='custom'?'':'d-none' ?>">
                <label class="form-label small fw-semibold mb-1">From</label>
                <input type="date" name="start_date" class="form-control form-control-sm" value="<?= e($s['range_start']) ?>">
            </div>
            <div class="col-md-2 col-6 custom-date-col <?= $filters['range']==='custom'?'':'d-none' ?>">
                <label class="form-label small fw-semibold mb-1">To</label>
                <input type="date" name="end_date" class="form-control form-control-sm" value="<?= e($s['range_end']) ?>">
            </div>
            <div class="col-md-2 col-6">
                <label class="form-label small fw-semibold mb-1">Bus</label>
                <select name="bus_id" class="form-select form-select-sm">
                    <option value="">All Buses</option>
                    <?php foreach ($buses as $b): ?>
                        <option value="<?= (int)$b['id'] ?>" <?= (string)$filters['bus_id']===(string)$b['id']?'selected':'' ?>><?= e($b['bus_code'] . ' - ' . $b['registration_no']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 col-6">
                <label class="form-label small fw-semibold mb-1">Route</label>
                <select name="route_id" class="form-select form-select-sm">
                    <option value="">All Routes</option>
                    <?php foreach ($routes as $rt): ?>
                        <option value="<?= (int)$rt['id'] ?>" <?= (string)$filters['route_id']===(string)$rt['id']?'selected':'' ?>><?= e($rt['route_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 col-12 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1"><i class="fa-solid fa-filter me-1"></i>Apply</button>
                <a href="<?= e(url('admin/operations/index.php?new=1')) ?>" class="btn btn-warning btn-sm fw-bold" title="New Operation"><i class="fa-solid fa-plus"></i></a>
            </div>
        </form>
    </div>
</div>

<!-- TODAY'S SUMMARY -->
<h6 class="text-uppercase fw-bold text-muted small mb-2">Today's Summary (<?= date('d M Y') ?>)</h6>
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-2">
        <div class="kpi-card accent-green">
            <div class="kpi-label">Today's Income</div>
            <div class="kpi-value">LKR <?= e(format_money($s['today_income'])) ?></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-2">
        <div class="kpi-card accent-red">
            <div class="kpi-label">Today's Expenses</div>
            <div class="kpi-value">LKR <?= e(format_money($s['today_expenses'])) ?></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-2">
        <div class="kpi-card accent-navy">
            <div class="kpi-label">Today's Net Profit</div>
            <div class="kpi-value">LKR <?= e(format_money($s['today_profit'])) ?></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-2">
        <div class="kpi-card accent-gold">
            <div class="kpi-label">Cash in Hand</div>
            <div class="kpi-value">LKR <?= e(format_money($s['cash_in_hand'])) ?></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-2">
        <div class="kpi-card">
            <div class="kpi-label">Trips Today</div>
            <div class="kpi-value"><?= (int)$s['today_trips'] ?></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-2">
        <div class="kpi-card accent-green">
            <div class="kpi-label">Completed Ops</div>
            <div class="kpi-value"><?= (int)$s['today_completed'] ?></div>
        </div>
    </div>
</div>

<!-- MONTHLY / FILTERED PERIOD SUMMARY -->
<h6 class="text-uppercase fw-bold text-muted small mb-2">Period Financial Summary (<?= e(format_date($s['range_start'])) ?> – <?= e(format_date($s['range_end'])) ?>)</h6>
<div class="row g-3 mb-4">
    <div class="col-md-6 col-xl-3">
        <div class="kpi-card accent-gold d-flex justify-content-between align-items-center">
            <div>
                <div class="kpi-label">Total Bank Deposits</div>
                <div class="kpi-value">LKR <?= e(format_money($s['total_bank_deposits'])) ?></div>
                <div class="small text-muted">Transfers only (not income)</div>
            </div>
            <div class="kpi-icon bg-warning-subtle text-dark"><i class="fa-solid fa-building-columns"></i></div>
        </div>
    </div>
    <div class="col-md-6 col-xl-3">
        <div class="kpi-card accent-green d-flex justify-content-between align-items-center">
            <div>
                <div class="kpi-label">Total Monthly Income</div>
                <div class="kpi-value">LKR <?= e(format_money($s['period_income'])) ?></div>
                <div class="small text-muted"><?= (int)$s['period_trips'] ?> operation(s)</div>
            </div>
            <div class="kpi-icon bg-success-subtle text-success"><i class="fa-solid fa-arrow-trend-up"></i></div>
        </div>
    </div>
    <div class="col-md-6 col-xl-3">
        <div class="kpi-card accent-red d-flex justify-content-between align-items-center">
            <div>
                <div class="kpi-label">Total Monthly Expenses</div>
                <div class="kpi-value">LKR <?= e(format_money($s['period_expenses'])) ?></div>
                <div class="small text-muted">Operating &amp; approved</div>
            </div>
            <div class="kpi-icon bg-danger-subtle text-danger"><i class="fa-solid fa-arrow-trend-down"></i></div>
        </div>
    </div>
    <div class="col-md-6 col-xl-3">
        <div class="kpi-card accent-navy d-flex justify-content-between align-items-center">
            <div>
                <div class="kpi-label">Monthly Net Profit</div>
                <div class="kpi-value">LKR <?= e(format_money($s['period_profit'])) ?></div>
                <div class="small text-muted">Income − Expenses</div>
            </div>
            <div class="kpi-icon bg-primary-subtle text-primary"><i class="fa-solid fa-sack-dollar"></i></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="kpi-card d-flex justify-content-between align-items-center">
            <div>
                <div class="kpi-label">Bank Balance</div>
                <div class="kpi-value">LKR <?= e(format_money($s['bank_balance'])) ?></div>
            </div>
            <div class="kpi-icon bg-primary-subtle text-primary"><i class="fa-solid fa-landmark"></i></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="kpi-card accent-red d-flex justify-content-between align-items-center">
            <div>
                <div class="kpi-label">Outstanding Loans</div>
                <div class="kpi-value">LKR <?= e(format_money($s['outstanding_loans'])) ?></div>
            </div>
            <div class="kpi-icon bg-danger-subtle text-danger"><i class="fa-solid fa-hand-holding-dollar"></i></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="kpi-card accent-amber d-flex justify-content-between align-items-center">
            <div>
                <div class="kpi-label">Pending Staff Payments</div>
                <div class="kpi-value">LKR <?= e(format_money($s['pending_staff_payments'])) ?></div>
            </div>
            <div class="kpi-icon bg-warning-subtle text-dark"><i class="fa-solid fa-users"></i></div>
        </div>
    </div>
</div>

<!-- BOOKINGS & DOCUMENT ALERTS -->
<div class="row g-3 mb-4">
    <div class="col-lg-7">
        <div class="erp-panel h-100">
            <div class="erp-panel-header">
                <h6><i class="fa-solid fa-ticket text-primary me-2"></i>Booking Summary</h6>
                <a href="<?= e(url('admin/bookings/index.php')) ?>" class="btn btn-sm btn-outline-primary">Manage</a>
            </div>
            <div class="erp-panel-body">
                <div class="row g-3 text-center">
                    <div class="col-3"><div class="p-3 bg-warning-subtle rounded-3"><div class="fs-3 fw-bold text-dark"><?= (int)$s['pending_bookings'] ?></div><div class="small fw-semibold">Pending</div></div></div>
                    <div class="col-3"><div class="p-3 bg-success-subtle rounded-3"><div class="fs-3 fw-bold text-success"><?= (int)$s['confirmed_bookings'] ?></div><div class="small fw-semibold">Confirmed</div></div></div>
                    <div class="col-3"><div class="p-3 bg-danger-subtle rounded-3"><div class="fs-3 fw-bold text-danger"><?= (int)$s['cancelled_bookings'] ?></div><div class="small fw-semibold">Cancelled</div></div></div>
                    <div class="col-3"><div class="p-3 bg-primary-subtle rounded-3"><div class="fs-3 fw-bold text-primary"><?= (int)$s['seats_reserved'] ?></div><div class="small fw-semibold">Seats Reserved</div></div></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="erp-panel h-100">
            <div class="erp-panel-header">
                <h6><i class="fa-solid fa-shield-halved text-warning me-2"></i>Document Alerts</h6>
                <a href="<?= e(url('admin/documents/compliance.php')) ?>" class="btn btn-sm btn-outline-warning text-dark">View All</a>
            </div>
            <div class="erp-panel-body">
                <div class="row g-3 text-center">
                    <div class="col-4"><div class="p-3 bg-danger-subtle rounded-3"><div class="fs-3 fw-bold text-danger"><?= (int)$s['docs_expired'] ?></div><div class="small fw-semibold">Expired</div></div></div>
                    <div class="col-4"><div class="p-3 bg-warning-subtle rounded-3"><div class="fs-3 fw-bold text-dark"><?= (int)$s['docs_expiring_7'] ?></div><div class="small fw-semibold">&le; 7 Days</div></div></div>
                    <div class="col-4"><div class="p-3 bg-info-subtle rounded-3"><div class="fs-3 fw-bold text-info"><?= (int)$s['docs_expiring_30'] ?></div><div class="small fw-semibold">&le; 30 Days</div></div></div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- 10 CHART.JS VISUALIZATIONS -->
<div class="row g-4">
    <div class="col-lg-6"><div class="erp-panel"><div class="erp-panel-header"><h6>Daily Income (LKR)</h6></div><div class="erp-panel-body"><canvas id="chartDailyIncome" height="220"></canvas></div></div></div>
    <div class="col-lg-6"><div class="erp-panel"><div class="erp-panel-header"><h6>Bank Deposit Summary (Transfers)</h6></div><div class="erp-panel-body"><canvas id="chartBankDeposits" height="220"></canvas></div></div></div>
    <div class="col-lg-6"><div class="erp-panel"><div class="erp-panel-header"><h6>Daily Expenses (LKR)</h6></div><div class="erp-panel-body"><canvas id="chartDailyExpense" height="220"></canvas></div></div></div>
    <div class="col-lg-6"><div class="erp-panel"><div class="erp-panel-header"><h6>Net Profit Trend (LKR)</h6></div><div class="erp-panel-body"><canvas id="chartProfitTrend" height="220"></canvas></div></div></div>
    <div class="col-lg-6"><div class="erp-panel"><div class="erp-panel-header"><h6>Monthly Income vs Expenses</h6></div><div class="erp-panel-body"><canvas id="chartMonthlyIE" height="220"></canvas></div></div></div>
    <div class="col-lg-6"><div class="erp-panel"><div class="erp-panel-header"><h6>Bus-wise Income (LKR)</h6></div><div class="erp-panel-body"><canvas id="chartBusIncome" height="220"></canvas></div></div></div>
    <div class="col-lg-6"><div class="erp-panel"><div class="erp-panel-header"><h6>Bus-wise Expenses (LKR)</h6></div><div class="erp-panel-body"><canvas id="chartBusExpense" height="220"></canvas></div></div></div>
    <div class="col-lg-6"><div class="erp-panel"><div class="erp-panel-header"><h6>Bus-wise Profit (LKR)</h6></div><div class="erp-panel-body"><canvas id="chartBusProfit" height="220"></canvas></div></div></div>
    <div class="col-lg-6"><div class="erp-panel"><div class="erp-panel-header"><h6>Fuel Expenses Trend (LKR)</h6></div><div class="erp-panel-body"><canvas id="chartFuel" height="220"></canvas></div></div></div>
    <div class="col-lg-6"><div class="erp-panel"><div class="erp-panel-header"><h6>Booking Statistics</h6></div><div class="erp-panel-body"><canvas id="chartBookings" height="220"></canvas></div></div></div>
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
    const lkrFmt = v => 'LKR ' + Number(v || 0).toLocaleString('en-US', {maximumFractionDigits:0});
    const baseOpts = { responsive:true, maintainAspectRatio:false, plugins:{ legend:{position:'bottom'}, tooltip:{callbacks:{label:c => c.dataset.label + ': ' + lkrFmt(c.parsed.y ?? c.parsed)}} }, scales:{ y:{beginAtZero:true} } };

    new Chart('chartDailyIncome', { type:'bar', data:{ labels:data.daily.labels, datasets:[{label:'Income', data:data.daily.income, backgroundColor:'#1D4ED8', borderRadius:6}] }, options:baseOpts });
    new Chart('chartBankDeposits', { type:'bar', data:{ labels:data.deposits.labels, datasets:[{label:'Bank Deposits', data:data.deposits.values, backgroundColor:'#D4A017', borderRadius:6}] }, options:baseOpts });
    new Chart('chartDailyExpense', { type:'bar', data:{ labels:data.daily.labels, datasets:[{label:'Expenses', data:data.daily.expense, backgroundColor:'#DC2626', borderRadius:6}] }, options:baseOpts });
    new Chart('chartProfitTrend', { type:'line', data:{ labels:data.daily.labels, datasets:[{label:'Net Profit', data:data.daily.profit, borderColor:'#16A34A', backgroundColor:'rgba(22,163,74,0.12)', fill:true, tension:0.3}] }, options:baseOpts });
    new Chart('chartMonthlyIE', { type:'bar', data:{ labels:data.monthly.labels, datasets:[{label:'Income', data:data.monthly.income, backgroundColor:'#1D4ED8'},{label:'Expenses', data:data.monthly.expense, backgroundColor:'#DC2626'}] }, options:baseOpts });
    new Chart('chartBusIncome', { type:'bar', data:{ labels:data.buswise.labels, datasets:[{label:'Income', data:data.buswise.income, backgroundColor:'#0B1F3A', borderRadius:6}] }, options:baseOpts });
    new Chart('chartBusExpense', { type:'bar', data:{ labels:data.buswise.labels, datasets:[{label:'Expenses', data:data.buswise.expense, backgroundColor:'#EA580C', borderRadius:6}] }, options:baseOpts });
    new Chart('chartBusProfit', { type:'bar', data:{ labels:data.buswise.labels, datasets:[{label:'Profit', data:data.buswise.profit, backgroundColor:'#16A34A', borderRadius:6}] }, options:baseOpts });
    new Chart('chartFuel', { type:'line', data:{ labels:data.fuel.labels, datasets:[{label:'Fuel Cost', data:data.fuel.values, borderColor:'#D97706', backgroundColor:'rgba(217,119,6,0.12)', fill:true, tension:0.3}] }, options:baseOpts });
    new Chart('chartBookings', { type:'doughnut', data:{ labels:data.bookings.labels, datasets:[{data:data.bookings.values, backgroundColor:['#F59E0B','#FCD34D','#FB923C','#16A34A','#DC2626']}] }, options:{ responsive:true, maintainAspectRatio:false, plugins:{ legend:{position:'bottom'} } } });
})();
</script>
HTML;
require dirname(__DIR__) . '/includes/footer.php';
?>
