<?php
/**
 * JCC.LK - Dedicated Non-Operating / Maintenance Expense Report
 * Filters by Vehicle Reg, Sub-Category, Date Range, Funding Source, Supplier/Payee,
 * Cheque Status, and Synchronization Status. Supports CSV & photo-embedded PDF export.
 */
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
if (!has_permission('reports.view') && !has_permission('maintenance.manage') && !has_permission('finance.view') && !is_super_admin()) {
    http_response_code(403);
    exit('Access denied.');
}

$pageTitle = 'Non-Operating / Maintenance Expense Report';
$buses = BusModel::allBuses(false);

$filters = [
    'bus_id'         => !empty($_GET['bus_id']) ? (int)$_GET['bus_id'] : 0,
    'sub_category'   => trim((string)($_GET['sub_category'] ?? '')),
    'date_from'      => trim((string)($_GET['date_from'] ?? date('Y-m-01'))),
    'date_to'        => trim((string)($_GET['date_to'] ?? date('Y-m-d'))),
    'funding_source' => trim((string)($_GET['funding_source'] ?? '')),
    'supplier'       => trim((string)($_GET['supplier'] ?? '')),
    'cheque_status'  => trim((string)($_GET['cheque_status'] ?? '')),
    'sync_status'    => trim((string)($_GET['sync_status'] ?? '')),
];

$rows = MaintenanceExpenseModel::filteredExpenses($filters);

$totals = [
    'all'                   => 0.0,
    'bank_account'          => 0.0,
    'cash_in_hand'          => 0.0,
    'previous_trip_revenue' => 0.0,
    'cheque'                => 0.0,
    'credit_loan'           => 0.0,
];
foreach ($rows as $r) {
    $a = (float)$r['amount'];
    $totals['all'] += $a;
    if (isset($totals[$r['funding_source']])) {
        $totals[$r['funding_source']] += $a;
    }
}

$exportQs = http_build_query(array_filter($filters, static fn($v) => $v !== '' && $v !== 0));
require dirname(__DIR__) . '/includes/header.php';
?>
<!-- Filter Panel -->
<div class="erp-panel mb-4">
    <div class="erp-panel-header">
        <h6><i class="fa-solid fa-filter text-primary me-2"></i>Filter Maintenance Expenses</h6>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= e(url('admin/reports/maintenance-export.php?format=csv&' . $exportQs)) ?>" class="btn btn-sm btn-success"><i class="fa-solid fa-file-csv me-1"></i>Export CSV</a>
            <a href="<?= e(url('admin/reports/maintenance-export.php?format=pdf&' . $exportQs)) ?>" target="_blank" class="btn btn-sm btn-danger"><i class="fa-solid fa-file-pdf me-1"></i>Export PDF (with Photos)</a>
            <a href="<?= e(url('admin/maintenance/non-operating.php')) ?>" class="btn btn-sm btn-warning fw-bold"><i class="fa-solid fa-plus me-1"></i>Add Expense</a>
        </div>
    </div>
    <div class="erp-panel-body">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Vehicle Registration</label>
                <select name="bus_id" class="form-select form-select-sm">
                    <option value="">All Vehicles</option>
                    <?php foreach ($buses as $b): ?>
                        <option value="<?= (int)$b['id'] ?>" <?= $filters['bus_id']===(int)$b['id']?'selected':'' ?>><?= e($b['bus_code'] . ' – ' . $b['registration_no']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Sub-Category</label>
                <select name="sub_category" class="form-select form-select-sm">
                    <option value="">All Types</option>
                    <?php foreach (MaintenanceExpenseModel::SUB_CATEGORIES as $sc): ?>
                        <option value="<?= e($sc) ?>" <?= $filters['sub_category']===$sc?'selected':'' ?>><?= e($sc) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">From Date</label>
                <input type="date" name="date_from" class="form-control form-control-sm" value="<?= e($filters['date_from']) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">To Date</label>
                <input type="date" name="date_to" class="form-control form-control-sm" value="<?= e($filters['date_to']) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Funding Source</label>
                <select name="funding_source" class="form-select form-select-sm">
                    <option value="">All Funding Sources</option>
                    <?php foreach (MaintenanceExpenseModel::FUNDING_SOURCES as $fk => $fl): ?>
                        <option value="<?= e($fk) ?>" <?= $filters['funding_source']===$fk?'selected':'' ?>><?= e($fl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Supplier / Payee</label>
                <input type="text" name="supplier" class="form-control form-control-sm" value="<?= e($filters['supplier']) ?>" placeholder="Search name...">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Cheque Status</label>
                <select name="cheque_status" class="form-select form-select-sm">
                    <option value="">Any Status</option>
                    <?php foreach (MaintenanceExpenseModel::CHEQUE_STATUSES as $ck => $cl): ?>
                        <option value="<?= e($ck) ?>" <?= $filters['cheque_status']===$ck?'selected':'' ?>><?= e($cl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Sync Status</label>
                <select name="sync_status" class="form-select form-select-sm">
                    <option value="">Any Sync</option>
                    <option value="synced" <?= $filters['sync_status']==='synced'?'selected':'' ?>>Synced</option>
                    <option value="pending" <?= $filters['sync_status']==='pending'?'selected':'' ?>>Pending</option>
                    <option value="failed" <?= $filters['sync_status']==='failed'?'selected':'' ?>>Failed</option>
                </select>
            </div>
            <div class="col-md-5 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1 fw-bold"><i class="fa-solid fa-magnifying-glass me-1"></i>Apply Filters</button>
                <a href="<?= e(url('admin/reports/maintenance-expenses.php')) ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>

        <!-- Funding Source Quick Filter Pills -->
        <div class="d-flex flex-wrap gap-2 mt-3 pt-2 border-top">
            <?php
            $basePill = $filters;
            unset($basePill['funding_source']);
            $bpStr = http_build_query(array_filter($basePill, static fn($v) => $v !== '' && $v !== 0));
            ?>
            <a href="?<?= e($bpStr) ?>" class="btn btn-sm rounded-pill <?= $filters['funding_source']===''?'btn-dark':'btn-outline-dark' ?>">All Sources</a>
            <?php foreach (MaintenanceExpenseModel::FUNDING_SOURCES as $fk => $fl): ?>
                <a href="?<?= e($bpStr . ($bpStr ? '&' : '') . 'funding_source=' . $fk) ?>" class="btn btn-sm rounded-pill <?= $filters['funding_source']===$fk?'btn-primary':'btn-outline-primary' ?>"><?= e($fl) ?></a>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- Funding Source Totals -->
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-2"><div class="kpi-card accent-red"><div class="kpi-label">Filtered Total (<?= count($rows) ?>)</div><div class="kpi-value fs-6">LKR <?= e(format_money($totals['all'])) ?></div></div></div>
    <div class="col-6 col-xl-2"><div class="kpi-card"><div class="kpi-label">Bank Account</div><div class="kpi-value fs-6">LKR <?= e(format_money($totals['bank_account'])) ?></div></div></div>
    <div class="col-6 col-xl-2"><div class="kpi-card accent-green"><div class="kpi-label">Cash in Hand</div><div class="kpi-value fs-6">LKR <?= e(format_money($totals['cash_in_hand'])) ?></div></div></div>
    <div class="col-6 col-xl-2"><div class="kpi-card"><div class="kpi-label">Prev. Trip Revenue</div><div class="kpi-value fs-6">LKR <?= e(format_money($totals['previous_trip_revenue'])) ?></div></div></div>
    <div class="col-6 col-xl-2"><div class="kpi-card accent-gold"><div class="kpi-label">Credit / Loan</div><div class="kpi-value fs-6">LKR <?= e(format_money($totals['credit_loan'])) ?></div></div></div>
    <div class="col-6 col-xl-2"><div class="kpi-card"><div class="kpi-label">Cheque</div><div class="kpi-value fs-6">LKR <?= e(format_money($totals['cheque'])) ?></div></div></div>
</div>

<!-- Funding Source Chart -->
<div class="erp-panel mb-4">
    <div class="erp-panel-header"><h6>Funding Source Breakdown</h6></div>
    <div class="erp-panel-body" style="height:220px">
        <canvas id="fundingChart"></canvas>
    </div>
</div>

<!-- Detailed Report Table -->
<div class="erp-panel">
    <div class="erp-panel-header"><h6>Detailed Maintenance Expense Records</h6></div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0">
            <thead>
                <tr>
                    <th>Ref / Date</th>
                    <th>Vehicle</th>
                    <th>Category / Description</th>
                    <th>Funding Source &amp; Trace</th>
                    <th>Supplier / Payee</th>
                    <th>Audit (Terminal / Auth)</th>
                    <th>Photos</th>
                    <th class="text-end">Amount (LKR)</th>
                    <th>Sync</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td class="small text-nowrap"><strong><?= e($r['expense_ref']) ?></strong><br><?= e($r['expense_date']) ?> <?= e(substr((string)$r['expense_time'],0,5)) ?></td>
                        <td class="small"><strong><?= e($r['bus_code']) ?></strong><br><?= e($r['vehicle_reg']) ?></td>
                        <td class="small"><strong><?= e($r['sub_category']) ?></strong><br><span class="text-muted"><?= e($r['description'] ?: '—') ?></span></td>
                        <td class="small">
                            <span class="fw-bold"><?= e(MaintenanceExpenseModel::FUNDING_SOURCES[$r['funding_source']] ?? $r['funding_source']) ?></span>
                            <?php if ($r['bank_name']): ?><div class="text-muted"><?= e($r['bank_name']) ?></div><?php endif; ?>
                            <?php if ($r['linked_trip_label']): ?><div class="text-muted"><?= e($r['linked_trip_label']) ?></div><?php endif; ?>
                            <?php if ($r['cheque_number']): ?><div class="text-muted">Chq #<?= e($r['cheque_number']) ?> (<?= e(strtoupper((string)$r['cheque_status'])) ?>)</div><?php endif; ?>
                            <?php if ($r['payable_ref']): ?><div class="text-muted">Payable: <?= e($r['payable_ref']) ?> (<?= e(strtoupper((string)$r['payable_status'])) ?>)</div><?php endif; ?>
                        </td>
                        <td class="small"><?= e($r['supplier_payee'] ?: '—') ?></td>
                        <td class="small" style="font-size:.72rem">
                            <div><code><?= e($r['terminal_id']) ?></code></div>
                            <div class="text-muted"><?= e($r['authorized_by']) ?></div>
                        </td>
                        <td class="text-nowrap">
                            <?php foreach ([['item_photo_path','Item'],['bill_photo_path','Bill'],['cheque_photo_path','Cheque']] as [$col,$lbl]):
                                if (!empty($r[$col])): ?>
                                    <a href="<?= e(url($r[$col])) ?>" target="_blank" title="<?= $lbl ?>">
                                        <img src="<?= e(url($r[$col])) ?>" alt="<?= $lbl ?>" style="width:32px;height:32px;object-fit:cover;border-radius:6px;border:1px solid #CBD5E1">
                                    </a>
                                <?php endif; endforeach; ?>
                        </td>
                        <td class="text-end tabular-nums fw-bold text-danger"><?= e(format_money($r['amount'])) ?></td>
                        <td><span class="badge bg-<?= $r['sync_status']==='synced'?'success':($r['sync_status']==='failed'?'danger':'warning text-dark') ?>"><?= e(strtoupper($r['sync_status'])) ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
new Chart(document.getElementById('fundingChart'), {
    type: 'bar',
    data: {
        labels: ['Bank Account', 'Cash in Hand', 'Prev. Trip Revenue', 'Credit / Loan', 'Cheque'],
        datasets: [{
            label: 'Total (LKR)',
            data: [
                <?= json_encode(round($totals['bank_account'], 2)) ?>,
                <?= json_encode(round($totals['cash_in_hand'], 2)) ?>,
                <?= json_encode(round($totals['previous_trip_revenue'], 2)) ?>,
                <?= json_encode(round($totals['credit_loan'], 2)) ?>,
                <?= json_encode(round($totals['cheque'], 2)) ?>
            ],
            backgroundColor: ['#1D4ED8', '#16A34A', '#0891B2', '#D4A017', '#1E293B'],
            borderRadius: 8
        }]
    },
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } }
});
</script>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
