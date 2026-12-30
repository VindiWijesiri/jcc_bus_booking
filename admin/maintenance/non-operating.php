<?php
/**
 * JCC.LK - Non-Operating / Maintenance Expense Management (ERP Console)
 * Offline-first queue + mandatory funding source + cheque register + supplier payables
 * + photo evidence + immutable audit trail + admin photo-requirement toggle.
 */
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
if (!has_permission('maintenance.manage') && !has_permission('finance.view') && !is_super_admin()) {
    http_response_code(403);
    exit('Access denied.');
}

$pageTitle = 'Non-Operating / Maintenance Expenses';
$canManage = has_permission('maintenance.manage') || has_permission('finance.manage') || is_super_admin();
$canFinance = has_permission('finance.manage') || is_super_admin();
$canSettings = has_permission('settings.manage') || is_super_admin();

// Handle Admin Settings POST (Item Photo Mandatory vs Optional)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_maint_settings' && $canSettings) {
    require_csrf();
    $req = !empty($_POST['maint_item_photo_required']) ? '1' : '0';
    set_setting('maint_item_photo_required', $req, 'maintenance');
    audit_log('update_maint_settings', 'maintenance_expenses', 'settings', null, ['maint_item_photo_required' => $req]);
    set_flash('success', 'Maintenance expense settings updated. Item photo is now ' . ($req === '1' ? 'MANDATORY' : 'OPTIONAL') . '.');
    redirect('admin/maintenance/non-operating.php?tab=settings');
}

$tab = $_GET['tab'] ?? 'expenses';
$buses = BusModel::allBuses(false);
$banks = MaintenanceExpenseModel::bankBalances();
$trips = MaintenanceExpenseModel::eligibleTrips(80);
$itemPhotoRequired = MaintenanceExpenseModel::isItemPhotoRequired();

$expenses = MaintenanceExpenseModel::filteredExpenses([]);
$cheques = db()->query(
    'SELECT cp.*, b.bus_code, b.registration_no, ba.bank_name AS linked_bank_name, me.expense_ref
     FROM cheque_payments cp
     LEFT JOIN buses b ON b.id = cp.bus_id
     LEFT JOIN bank_accounts ba ON ba.id = cp.bank_account_id
     LEFT JOIN maintenance_expenses me ON me.cheque_id = cp.id
     ORDER BY cp.issue_date DESC, cp.id DESC'
)->fetchAll();
$payables = db()->query(
    'SELECT sp.*, b.bus_code, b.registration_no, me.expense_ref
     FROM supplier_payables sp
     LEFT JOIN buses b ON b.id = sp.bus_id
     LEFT JOIN maintenance_expenses me ON me.payable_id = sp.id
     ORDER BY (sp.status = "settled") ASC, sp.id DESC'
)->fetchAll();

// KPI aggregates
$kpis = [
    'total'    => 0.0,
    'bank'     => 0.0,
    'cash'     => 0.0,
    'trip'     => 0.0,
    'credit'   => 0.0,
    'cheque'   => 0.0,
    'pay_open' => 0.0,
    'chq_pend' => 0,
];
foreach ($expenses as $ex) {
    $amt = (float)$ex['amount'];
    $kpis['total'] += $amt;
    match ($ex['funding_source']) {
        'bank_account'          => $kpis['bank'] += $amt,
        'cash_in_hand'          => $kpis['cash'] += $amt,
        'previous_trip_revenue' => $kpis['trip'] += $amt,
        'credit_loan'           => $kpis['credit'] += $amt,
        'cheque'                => $kpis['cheque'] += $amt,
        default                 => null,
    };
}
foreach ($payables as $sp) {
    if ($sp['status'] !== 'settled') $kpis['pay_open'] += (float)$sp['balance_amount'];
}
foreach ($cheques as $cp) {
    if ($cp['cheque_status'] !== 'cleared') $kpis['chq_pend']++;
}

$extraHead = '<style>
.fund-card { border:2px solid #CBD5E1; border-radius:12px; padding:.65rem .75rem; cursor:pointer; transition:.15s; height:100%; background:#F8FAFC; }
.fund-card:hover { border-color:#1D4ED8; }
.fund-radio:checked + .fund-card { border-color:#0B1F3A; background:#EFF6FF; box-shadow:0 0 0 2px rgba(29,78,216,.2); }
.photo-thumb { width:44px; height:44px; object-fit:cover; border-radius:8px; border:1px solid #CBD5E1; cursor:pointer; }
.audit-strip { background:#F1F5F9; border:1px dashed #94A3B8; border-radius:10px; padding:.65rem .85rem; font-size:.78rem; }
html[data-theme="dark"] .fund-card { background:#111827; border-color:#2B3648; color:#E5E7EB; }
html[data-theme="dark"] .fund-radio:checked + .fund-card { background:#172554; border-color:#F5C542; }
html[data-theme="dark"] .audit-strip { background:#0F172A; border-color:#334155; color:#CBD5E1; }
</style>';

require dirname(__DIR__) . '/includes/header.php';
?>
<!-- Top Status & Action Bar -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="d-flex flex-wrap align-items-center gap-2">
        <span class="badge rounded-pill bg-success px-3 py-2" id="netStatusBadge"><i class="fa-solid fa-wifi me-1"></i>Online</span>
        <span class="badge rounded-pill bg-secondary px-3 py-2 d-none" id="queueCountBadge"><i class="fa-solid fa-cloud-arrow-up me-1"></i><span id="queueCountNum">0</span> Queued</span>
        <button type="button" class="btn btn-sm btn-outline-primary d-none" id="syncAllBtn"><i class="fa-solid fa-rotate me-1"></i>Sync All Pending</button>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(url('admin/reports/maintenance-expenses.php')) ?>" class="btn btn-sm btn-outline-dark"><i class="fa-solid fa-file-chart-column me-1"></i>Reports &amp; PDF/CSV</a>
        <?php if ($canManage): ?>
            <button type="button" class="btn btn-sm btn-warning fw-bold" data-bs-toggle="modal" data-bs-target="#newMaintExpModal">
                <i class="fa-solid fa-plus me-1"></i>Add Non-Op / Maint. Expense
            </button>
        <?php endif; ?>
    </div>
</div>

<!-- KPI Summary Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-2"><div class="kpi-card accent-red"><div class="kpi-label">Total Logged</div><div class="kpi-value fs-5">LKR <?= e(format_money($kpis['total'])) ?></div></div></div>
    <div class="col-6 col-xl-2"><div class="kpi-card"><div class="kpi-label">Bank Account</div><div class="kpi-value fs-5">LKR <?= e(format_money($kpis['bank'])) ?></div></div></div>
    <div class="col-6 col-xl-2"><div class="kpi-card accent-green"><div class="kpi-label">Cash + Trip Rev.</div><div class="kpi-value fs-5">LKR <?= e(format_money($kpis['cash'] + $kpis['trip'])) ?></div></div></div>
    <div class="col-6 col-xl-2"><div class="kpi-card accent-gold"><div class="kpi-label">Open Payables</div><div class="kpi-value fs-5">LKR <?= e(format_money($kpis['pay_open'])) ?></div></div></div>
    <div class="col-6 col-xl-2"><div class="kpi-card"><div class="kpi-label">Cheques Un-cleared</div><div class="kpi-value fs-5"><?= (int)$kpis['chq_pend'] ?></div></div></div>
    <div class="col-6 col-xl-2"><div class="kpi-card"><div class="kpi-label">Offline Queue</div><div class="kpi-value fs-5" id="kpiOfflineQueue">0</div></div></div>
</div>

<!-- Local Offline Queue Alert Container (injected dynamically by JS) -->
<div id="offlineQueuePanel" class="erp-panel mb-4 border-warning d-none">
    <div class="erp-panel-header bg-warning bg-opacity-10">
        <h6 class="mb-0 text-dark"><i class="fa-solid fa-hard-drive text-warning me-2"></i>Offline-First Local Sync Queue (Pending / Failed)</h6>
        <button type="button" class="btn btn-sm btn-warning fw-bold" id="retryAllBtn"><i class="fa-solid fa-rotate me-1"></i>Sync / Retry All</button>
    </div>
    <div class="table-responsive">
        <table class="table table-erp table-sm mb-0" data-no-enhance="1">
            <thead><tr><th>Created</th><th>Vehicle</th><th>Sub-Category</th><th>Funding</th><th class="text-end">Amount (LKR)</th><th>Sync Status</th><th class="text-end">Action</th></tr></thead>
            <tbody id="offlineQueueBody"></tbody>
        </table>
    </div>
</div>

<!-- Tabs -->
<ul class="nav nav-tabs mb-3">
    <li class="nav-item"><a class="nav-link <?= $tab==='expenses'?'active fw-bold':'' ?>" href="?tab=expenses"><i class="fa-solid fa-screwdriver-wrench me-1"></i>Expenses (<?= count($expenses) ?>)</a></li>
    <li class="nav-item"><a class="nav-link <?= $tab==='cheques'?'active fw-bold':'' ?>" href="?tab=cheques"><i class="fa-solid fa-money-check me-1"></i>Cheque Register (<?= count($cheques) ?>)</a></li>
    <li class="nav-item"><a class="nav-link <?= $tab==='payables'?'active fw-bold':'' ?>" href="?tab=payables"><i class="fa-solid fa-file-invoice-dollar me-1"></i>Supplier Payables (<?= count($payables) ?>)</a></li>
    <?php if ($canSettings): ?>
        <li class="nav-item"><a class="nav-link <?= $tab==='settings'?'active fw-bold':'' ?>" href="?tab=settings"><i class="fa-solid fa-sliders me-1"></i>Policy Settings</a></li>
    <?php endif; ?>
</ul>

<?php if ($tab === 'expenses'): ?>
<div class="erp-panel">
    <div class="erp-panel-header"><h6>Non-Operating Day / Maintenance Expense Log</h6></div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0">
            <thead>
                <tr>
                    <th>Ref / Date &amp; Time</th>
                    <th>Vehicle</th>
                    <th>Category &amp; Details</th>
                    <th>Funding Source</th>
                    <th>Supplier / Payee</th>
                    <th>Photos</th>
                    <th class="text-end">Amount (LKR)</th>
                    <th>Sync</th>
                    <th class="text-end">View</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($expenses as $r):
                    $fsLabel = MaintenanceExpenseModel::FUNDING_SOURCES[$r['funding_source']] ?? $r['funding_source'];
                    $fsBadge = match ($r['funding_source']) {
                        'bank_account'          => 'primary',
                        'previous_trip_revenue' => 'info text-dark',
                        'credit_loan'           => 'warning text-dark',
                        'cheque'                => 'dark',
                        default                 => 'success',
                    };
                ?>
                    <tr>
                        <td>
                            <div class="fw-bold"><?= e($r['expense_ref']) ?></div>
                            <div class="small text-muted"><?= e(format_date($r['expense_date'])) ?> &bull; <?= e(substr((string)$r['expense_time'], 0, 5)) ?></div>
                        </td>
                        <td><strong><?= e($r['bus_code']) ?></strong><div class="small text-muted"><?= e($r['vehicle_reg']) ?></div></td>
                        <td class="small">
                            <span class="fw-bold"><?= e($r['sub_category']) ?></span>
                            <?php if ($r['description']): ?><div class="text-muted text-truncate" style="max-width:210px"><?= e($r['description']) ?></div><?php endif; ?>
                        </td>
                        <td class="small">
                            <span class="badge bg-<?= $fsBadge ?>"><?= e($fsLabel) ?></span>
                            <?php if ($r['funding_source'] === 'bank_account' && $r['bank_name']): ?>
                                <div class="text-muted" style="font-size:.72rem"><?= e($r['bank_name']) ?></div>
                            <?php elseif ($r['funding_source'] === 'previous_trip_revenue' && $r['linked_trip_label']): ?>
                                <div class="text-muted" style="font-size:.72rem"><?= e($r['linked_trip_label']) ?></div>
                            <?php elseif ($r['funding_source'] === 'cheque' && $r['cheque_number']): ?>
                                <div class="text-muted" style="font-size:.72rem">#<?= e($r['cheque_number']) ?> (<?= e(strtoupper((string)$r['cheque_status'])) ?>)</div>
                            <?php elseif ($r['funding_source'] === 'credit_loan' && $r['payable_status']): ?>
                                <div class="text-muted" style="font-size:.72rem">Bal: <?= e(format_money($r['payable_balance'])) ?> (<?= e(strtoupper((string)$r['payable_status'])) ?>)</div>
                            <?php endif; ?>
                        </td>
                        <td class="small"><?= e($r['supplier_payee'] ?: '—') ?></td>
                        <td class="text-nowrap">
                            <?php if ($r['item_photo_path']): ?><a href="<?= e(url($r['item_photo_path'])) ?>" target="_blank" title="Item Photo" class="badge bg-light text-dark border text-decoration-none"><i class="fa-solid fa-box"></i></a><?php endif; ?>
                            <?php if ($r['bill_photo_path']): ?><a href="<?= e(url($r['bill_photo_path'])) ?>" target="_blank" title="Bill / Invoice" class="badge bg-light text-dark border text-decoration-none"><i class="fa-solid fa-file-invoice"></i></a><?php endif; ?>
                            <?php if ($r['cheque_photo_path']): ?><a href="<?= e(url($r['cheque_photo_path'])) ?>" target="_blank" title="Cheque Photo" class="badge bg-dark text-warning text-decoration-none"><i class="fa-solid fa-money-check"></i></a><?php endif; ?>
                            <?php if (!$r['item_photo_path'] && !$r['bill_photo_path'] && !$r['cheque_photo_path']): ?><span class="text-muted small">—</span><?php endif; ?>
                        </td>
                        <td class="text-end tabular-nums fw-bold text-danger"><?= e(format_money($r['amount'])) ?></td>
                        <td><span class="badge bg-<?= $r['sync_status']==='synced'?'success':($r['sync_status']==='failed'?'danger':'warning text-dark') ?>"><?= e(strtoupper($r['sync_status'])) ?></span></td>
                        <td class="text-end">
                            <button type="button" class="btn btn-sm btn-outline-primary btn-view-detail"
                                data-expense='<?= e(json_encode($r, JSON_HEX_APOS | JSON_HEX_QUOT)) ?>'
                                data-item-url="<?= e($r['item_photo_path'] ? url($r['item_photo_path']) : '') ?>"
                                data-bill-url="<?= e($r['bill_photo_path'] ? url($r['bill_photo_path']) : '') ?>"
                                data-cheque-url="<?= e($r['cheque_photo_path'] ? url($r['cheque_photo_path']) : '') ?>">
                                <i class="fa-solid fa-eye"></i>
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php elseif ($tab === 'cheques'): ?>
<div class="erp-panel">
    <div class="erp-panel-header"><h6>Cheque Payment Register</h6></div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0">
            <thead><tr><th>Cheque #</th><th>Issue Date</th><th>Payee</th><th>Bank / Branch</th><th>Expense Ref / Bus</th><th class="text-end">Amount (LKR)</th><th>Photo</th><th>Status</th><th class="text-end">Update</th></tr></thead>
            <tbody>
                <?php foreach ($cheques as $cp):
                    $stBadge = $cp['cheque_status']==='cleared' ? 'success' : ($cp['cheque_status']==='pending' ? 'warning text-dark' : 'primary');
                ?>
                    <tr>
                        <td class="fw-bold">#<?= e($cp['cheque_number']) ?></td>
                        <td class="small text-nowrap"><?= e(format_date($cp['issue_date'])) ?></td>
                        <td class="small fw-semibold"><?= e($cp['payee_name']) ?></td>
                        <td class="small"><?= e($cp['bank_branch']) ?><?php if ($cp['linked_bank_name']): ?><div class="text-muted" style="font-size:.7rem">Acct: <?= e($cp['linked_bank_name']) ?></div><?php endif; ?></td>
                        <td class="small"><strong><?= e($cp['expense_ref'] ?: '—') ?></strong><div class="text-muted"><?= e($cp['registration_no'] ?: '') ?></div></td>
                        <td class="text-end tabular-nums fw-bold"><?= e(format_money($cp['amount'])) ?></td>
                        <td><a href="<?= e(url($cp['cheque_photo_path'])) ?>" target="_blank" class="btn btn-sm btn-outline-dark"><i class="fa-solid fa-image"></i></a></td>
                        <td><span class="badge bg-<?= $stBadge ?>"><?= e(strtoupper($cp['cheque_status'])) ?></span></td>
                        <td class="text-end text-nowrap">
                            <?php if ($canManage): ?>
                                <button type="button" class="btn btn-sm btn-outline-primary btn-chq-status"
                                    data-id="<?= (int)$cp['id'] ?>"
                                    data-number="<?= e($cp['cheque_number']) ?>"
                                    data-status="<?= e($cp['cheque_status']) ?>"
                                    data-bank-id="<?= (int)($cp['bank_account_id'] ?? 0) ?>">
                                    <i class="fa-solid fa-pen"></i>
                                </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php elseif ($tab === 'payables'): ?>
<div class="erp-panel">
    <div class="erp-panel-header"><h6>Supplier Credit / Payable Ledger</h6></div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0">
            <thead><tr><th>Payable Ref</th><th>Supplier / Lender</th><th>Expense Ref / Bus</th><th>Due Date</th><th class="text-end">Original</th><th class="text-end">Paid</th><th class="text-end">Balance</th><th>Status</th><th class="text-end">Settle</th></tr></thead>
            <tbody>
                <?php foreach ($payables as $sp):
                    $pBadge = $sp['status']==='settled' ? 'success' : ($sp['status']==='partial' ? 'warning text-dark' : 'danger');
                ?>
                    <tr>
                        <td class="fw-bold"><?= e($sp['payable_ref']) ?></td>
                        <td class="fw-semibold small"><?= e($sp['supplier_name']) ?></td>
                        <td class="small"><strong><?= e($sp['expense_ref'] ?: '—') ?></strong><div class="text-muted"><?= e($sp['registration_no'] ?: '') ?></div></td>
                        <td class="small"><?= e($sp['due_date'] ? format_date($sp['due_date']) : '—') ?></td>
                        <td class="text-end tabular-nums"><?= e(format_money($sp['original_amount'])) ?></td>
                        <td class="text-end tabular-nums text-success"><?= e(format_money($sp['paid_amount'])) ?></td>
                        <td class="text-end tabular-nums fw-bold text-danger"><?= e(format_money($sp['balance_amount'])) ?></td>
                        <td><span class="badge bg-<?= $pBadge ?>"><?= e(strtoupper($sp['status'])) ?></span></td>
                        <td class="text-end">
                            <?php if ($canFinance && $sp['status'] !== 'settled'): ?>
                                <button type="button" class="btn btn-sm btn-success btn-settle-payable"
                                    data-id="<?= (int)$sp['id'] ?>"
                                    data-ref="<?= e($sp['payable_ref']) ?>"
                                    data-supplier="<?= e($sp['supplier_name']) ?>"
                                    data-balance="<?= (float)$sp['balance_amount'] ?>">
                                    <i class="fa-solid fa-money-bill-wave me-1"></i>Pay
                                </button>
                            <?php else: ?>
                                <span class="text-muted small">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php elseif ($tab === 'settings' && $canSettings): ?>
<div class="erp-panel" style="max-width:640px">
    <div class="erp-panel-header"><h6>Non-Operating / Maintenance Policy Settings</h6></div>
    <div class="erp-panel-body">
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_maint_settings">
            <div class="form-check form-switch mb-3">
                <input class="form-check-input" type="checkbox" role="switch" id="itemPhotoReq" name="maint_item_photo_required" value="1" <?= $itemPhotoRequired ? 'checked' : '' ?>>
                <label class="form-check-label fw-bold" for="itemPhotoReq">Require Item / Spare Part Photo Upload (Mandatory)</label>
                <div class="small text-muted">When enabled, staff and conductors must attach a photograph of the purchased spare part or item before saving any maintenance expense. Cheque Photo is always mandatory when Cheque is selected.</div>
            </div>
            <div class="audit-strip mb-3">
                <div><strong>Issued By (Locked):</strong> <?= e(get_setting('maint_issued_by_default', 'Jayathissa Lanka Enterprises (Pvt) Ltd.')) ?></div>
                <div><strong>Authorized By (Locked):</strong> <?= e(get_setting('maint_authorized_by_default', 'N.A.P.C.M. Jayathissa')) ?></div>
                <div class="text-muted mt-1">These accountability fields are automatically stamped on every record and cannot be edited by ordinary users.</div>
            </div>
            <button type="submit" class="btn btn-primary fw-bold"><i class="fa-solid fa-floppy-disk me-1"></i>Save Policy Settings</button>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- ==================== MODAL: NEW NON-OPERATING / MAINTENANCE EXPENSE ==================== -->
<div class="modal fade" id="newMaintExpModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <form id="maintExpForm" class="modal-content" novalidate>
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title fw-bold"><i class="fa-solid fa-screwdriver-wrench text-warning me-2"></i>New Non-Operating Day / Maintenance Expense</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">Expense Category</label>
                        <input type="text" class="form-control bg-light fw-bold" value="Non-Operating Day / Maintenance" readonly>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">Maintenance Type / Sub-Category *</label>
                        <select name="sub_category" class="form-select" required>
                            <?php foreach (MaintenanceExpenseModel::SUB_CATEGORIES as $sc): ?>
                                <option value="<?= e($sc) ?>"><?= e($sc) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">Linked Vehicle *</label>
                        <select name="bus_id" id="meBusId" class="form-select" required>
                            <?php foreach ($buses as $b): ?>
                                <option value="<?= (int)$b['id'] ?>" data-reg="<?= e($b['registration_no']) ?>"><?= e($b['bus_code'] . ' – ' . $b['registration_no']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-bold">Amount (LKR) *</label>
                        <input type="text" name="amount" class="form-control form-control-lg fw-bold money-input" placeholder="0.00" required inputmode="decimal">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">Transaction Date *</label>
                        <input type="date" name="expense_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold">Time *</label>
                        <input type="time" name="expense_time" class="form-control" value="<?= date('H:i') ?>" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">Supplier / Garage / Payee</label>
                        <input type="text" name="supplier_payee" id="meSupplier" class="form-control" placeholder="Shop or mechanic name">
                    </div>

                    <div class="col-12">
                        <label class="form-label small fw-bold">Description / Work Done</label>
                        <textarea name="description" class="form-control" rows="2" placeholder="e.g. Rear brake liner replacement and wheel bearing inspection on non-operating day"></textarea>
                    </div>

                    <!-- MANDATORY FUNDING SOURCE SELECTION -->
                    <div class="col-12">
                        <label class="form-label small fw-bold text-uppercase">Funding Source (Mandatory Selection) *</label>
                        <div class="row g-2">
                            <?php
                            $fsMeta = [
                                'cash_in_hand'          => ['fa-money-bill-wave', 'text-success', 'Cash in Hand', 'Physical cash drawer'],
                                'bank_account'          => ['fa-building-columns', 'text-primary', 'Bank Account', 'Direct bank ledger outflow'],
                                'previous_trip_revenue' => ['fa-bus', 'text-info', 'Previous Trip Revenue', 'Link to trip batch'],
                                'credit_loan'           => ['fa-handshake', 'text-warning', 'Credit / Loan', 'Supplier payable ledger'],
                                'cheque'                => ['fa-money-check', 'text-dark', 'Cheque', 'Mandatory cheque photo'],
                            ];
                            foreach ($fsMeta as $fk => [$icon, $color, $label, $hint]):
                            ?>
                                <div class="col-6 col-md">
                                    <input type="radio" class="d-none fund-radio" name="funding_source" id="fs_<?= $fk ?>" value="<?= $fk ?>" required>
                                    <label class="fund-card d-block" for="fs_<?= $fk ?>">
                                        <div class="fw-bold small"><i class="fa-solid <?= $icon ?> <?= $color ?> me-1"></i><?= e($label) ?></div>
                                        <div class="text-muted" style="font-size:.7rem"><?= e($hint) ?></div>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Conditional: Bank Account -->
                    <div class="col-md-6 d-none cond-box" data-for="bank_account">
                        <label class="form-label small fw-bold">Select Bank Account *</label>
                        <select name="bank_account_id" id="meBankSelect" class="form-select">
                            <option value="">— Choose Bank Account —</option>
                            <?php foreach ($banks as $ba): ?>
                                <option value="<?= (int)$ba['id'] ?>"><?= e($ba['bank_name'] . ' – ' . $ba['account_number'] . ' (Bal: LKR ' . format_money($ba['current_balance']) . ')') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Conditional: Previous Trip Revenue -->
                    <div class="col-md-8 d-none cond-box" data-for="previous_trip_revenue">
                        <label class="form-label small fw-bold">Link Previous Trip / Cash Drawer Batch *</label>
                        <select name="linked_operation_id" class="form-select">
                            <option value="">— Choose Operating Trip Batch —</option>
                            <?php foreach ($trips as $tr): ?>
                                <option value="<?= (int)$tr['id'] ?>"><?= e($tr['operation_ref'] . ' | ' . $tr['operation_date'] . ' | ' . $tr['bus_code'] . ' (' . $tr['trip_number'] . ') — Cash Rem: LKR ' . format_money($tr['cash_remaining'])) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (!$trips): ?><div class="form-text text-danger">No approved/submitted daily operations available yet.</div><?php endif; ?>
                    </div>

                    <!-- Conditional: Credit / Loan -->
                    <div class="col-md-4 d-none cond-box" data-for="credit_loan">
                        <label class="form-label small fw-bold">Payment Due Date (Optional)</label>
                        <input type="date" name="due_date" class="form-control">
                        <div class="form-text">Auto-posted to Supplier Credit / Payable Ledger.</div>
                    </div>

                    <!-- Conditional: Cheque Details -->
                    <div class="col-12 d-none cond-box" data-for="cheque">
                        <div class="border border-2 border-dark rounded-3 p-3 bg-light">
                            <h6 class="fw-bold mb-2"><i class="fa-solid fa-money-check text-warning me-2"></i>Mandatory Cheque Details</h6>
                            <div class="row g-2">
                                <div class="col-md-3"><label class="form-label small fw-bold">Cheque Number *</label><input type="text" name="cheque_number" class="form-control" placeholder="e.g. 458921"></div>
                                <div class="col-md-3"><label class="form-label small fw-bold">Cheque Issue Date *</label><input type="date" name="cheque_issue_date" class="form-control" value="<?= date('Y-m-d') ?>"></div>
                                <div class="col-md-3"><label class="form-label small fw-bold">Payee / Given To *</label><input type="text" name="cheque_payee" id="meChequePayee" class="form-control" placeholder="Supplier or Shop Name"></div>
                                <div class="col-md-3"><label class="form-label small fw-bold">Bank / Branch *</label><input type="text" name="cheque_bank_branch" class="form-control" placeholder="e.g. BOC Dehiattakandiya"></div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-bold">Cheque Status *</label>
                                    <select name="cheque_status" class="form-select">
                                        <option value="issued">Issued</option>
                                        <option value="pending">Pending</option>
                                        <option value="cleared">Cleared</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-bold">Company Bank Account (for Cleared Ledger)</label>
                                    <select name="cheque_bank_account_id" class="form-select">
                                        <option value="">— Optional —</option>
                                        <?php foreach ($banks as $ba): ?>
                                            <option value="<?= (int)$ba['id'] ?>"><?= e($ba['bank_name'] . ' – ' . $ba['account_number']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-5">
                                    <label class="form-label small fw-bold text-danger">Cheque Photo / Scan *</label>
                                    <input type="file" name="cheque_photo" id="meChequePhoto" class="form-control" accept="image/*,.pdf" capture="environment">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Photo Attachments -->
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Item / Spare Part Photo <?= $itemPhotoRequired ? '<span class="text-danger">* (Mandatory)</span>' : '<span class="text-muted">(Optional)</span>' ?></label>
                        <input type="file" name="item_photo" id="meItemPhoto" class="form-control" accept="image/*,.pdf" capture="environment">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Bill / Invoice Photo <span class="text-muted">(Recommended)</span></label>
                        <input type="file" name="bill_photo" id="meBillPhoto" class="form-control" accept="image/*,.pdf" capture="environment">
                    </div>

                    <!-- Read-only Audit Accountability -->
                    <div class="col-12">
                        <div class="audit-strip d-flex flex-wrap justify-content-between gap-2">
                            <span><strong>Issued By:</strong> Jayathissa Lanka Enterprises (Pvt) Ltd.</span>
                            <span><strong>Authorized By:</strong> N.A.P.C.M. Jayathissa</span>
                            <span><strong>Terminal ID:</strong> <code id="meTerminalDisplay">auto</code></span>
                            <span><strong>Sync Mode:</strong> Offline-First Queue</span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary fw-bold px-4" id="meSaveBtn"><i class="fa-solid fa-cloud-arrow-up me-1"></i>Save &amp; Sync Expense</button>
            </div>
        </form>
    </div>
</div>

<!-- ==================== MODAL: EXPENSE DETAILS & PHOTOS ==================== -->
<div class="modal fade" id="detailModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title fw-bold" id="detTitle">Expense Details</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body" id="detBody"></div>
        </div>
    </div>
</div>

<!-- ==================== MODAL: UPDATE CHEQUE STATUS ==================== -->
<div class="modal fade" id="chqModal" tabindex="-1">
    <div class="modal-dialog">
        <form id="chqForm" class="modal-content">
            <input type="hidden" name="cheque_id" id="chqId">
            <div class="modal-header"><h5 class="modal-title fw-bold">Update Cheque #<span id="chqNum"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body row g-3">
                <div class="col-12">
                    <label class="form-label small fw-bold">Status</label>
                    <select name="cheque_status" id="chqStatus" class="form-select">
                        <option value="issued">Issued</option>
                        <option value="pending">Pending</option>
                        <option value="cleared">Cleared (Posts Bank Outflow)</option>
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label small fw-bold">Company Bank Account</label>
                    <select name="bank_account_id" id="chqBankId" class="form-select">
                        <option value="">— Select Bank —</option>
                        <?php foreach ($banks as $ba): ?><option value="<?= (int)$ba['id'] ?>"><?= e($ba['bank_name'] . ' – ' . $ba['account_number']) ?></option><?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary fw-bold">Save Status</button></div>
        </form>
    </div>
</div>

<!-- ==================== MODAL: SETTLE SUPPLIER PAYABLE ==================== -->
<div class="modal fade" id="payModal" tabindex="-1">
    <div class="modal-dialog">
        <form id="payForm" class="modal-content">
            <input type="hidden" name="payable_id" id="payId">
            <div class="modal-header"><h5 class="modal-title fw-bold">Settle Payable <span id="payRef"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body row g-3">
                <div class="col-12"><div class="small text-muted">Supplier: <strong id="paySupplier"></strong> &bull; Remaining: <strong class="text-danger" id="payBalTxt"></strong></div></div>
                <div class="col-md-6"><label class="form-label small fw-bold">Payment Amount (LKR) *</label><input type="text" name="pay_amount" id="payAmt" class="form-control money-input" required></div>
                <div class="col-md-6"><label class="form-label small fw-bold">Date *</label><input type="date" name="pay_date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
                <div class="col-md-6"><label class="form-label small fw-bold">Paid From *</label><select name="pay_method" class="form-select"><option value="cash">Cash in Hand</option><option value="bank">Bank Account</option></select></div>
                <div class="col-md-6"><label class="form-label small fw-bold">Bank Account</label><select name="bank_account_id" class="form-select"><option value="">— If Bank —</option><?php foreach ($banks as $ba): ?><option value="<?= (int)$ba['id'] ?>"><?= e($ba['bank_name']) ?></option><?php endforeach; ?></select></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-success fw-bold">Record Payment</button></div>
        </form>
    </div>
</div>

<script src="<?= e(url('assets/js/maint-offline-sync.js?v=1')) ?>"></script>
<script>
(function(){
    const API_URL = <?= json_encode(url('api/maintenance-expense-sync.php')) ?>;
    const CSRF = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const ITEM_PHOTO_REQUIRED = <?= $itemPhotoRequired ? 'true' : 'false' ?>;
    const terminalId = JCCMaintSync.getTerminalId();
    const termDisp = document.getElementById('meTerminalDisplay');
    if (termDisp) termDisp.textContent = terminalId;

    // Online/Offline indicator
    function updateNetBadge() {
        const b = document.getElementById('netStatusBadge');
        if (!b) return;
        if (navigator.onLine) {
            b.className = 'badge rounded-pill bg-success px-3 py-2';
            b.innerHTML = '<i class="fa-solid fa-wifi me-1"></i>Online';
        } else {
            b.className = 'badge rounded-pill bg-danger px-3 py-2';
            b.innerHTML = '<i class="fa-solid fa-wifi-slash me-1"></i>Offline (Saving Locally)';
        }
    }
    updateNetBadge();
    window.addEventListener('online', () => {
        updateNetBadge();
        JCCMaintSync.syncAllPending(API_URL, CSRF, (r) => {
            renderQueue();
            if (r.synced > 0) window.location.reload();
        });
    });
    window.addEventListener('offline', updateNetBadge);

    // Conditional Funding Source fields
    function refreshCondFields() {
        const chosen = document.querySelector('input[name="funding_source"]:checked')?.value || '';
        document.querySelectorAll('.cond-box').forEach(el => {
            el.classList.toggle('d-none', el.getAttribute('data-for') !== chosen);
        });
    }
    document.querySelectorAll('input[name="funding_source"]').forEach(r => r.addEventListener('change', refreshCondFields));

    // Auto-copy supplier name to cheque payee if blank
    document.getElementById('meSupplier')?.addEventListener('blur', function() {
        const cp = document.getElementById('meChequePayee');
        if (cp && !cp.value.trim()) cp.value = this.value.trim();
    });

    // Render offline queue table
    async function renderQueue() {
        const items = await JCCMaintSync.getAllItems();
        const cnt = items.length;
        const badge = document.getElementById('queueCountBadge');
        const btnAll = document.getElementById('syncAllBtn');
        const panel = document.getElementById('offlineQueuePanel');
        const body = document.getElementById('offlineQueueBody');
        const kpi = document.getElementById('kpiOfflineQueue');
        if (kpi) kpi.textContent = String(cnt);
        if (document.getElementById('queueCountNum')) document.getElementById('queueCountNum').textContent = String(cnt);
        if (badge) badge.classList.toggle('d-none', cnt === 0);
        if (btnAll) btnAll.classList.toggle('d-none', cnt === 0);
        if (panel) panel.classList.toggle('d-none', cnt === 0);
        if (!body) return;
        body.innerHTML = '';
        items.forEach(it => {
            const tr = document.createElement('tr');
            const stClass = it.sync_status === 'failed' ? 'danger' : 'warning text-dark';
            tr.innerHTML =
                '<td class="small">' + (it.expense_date || '') + ' ' + (it.expense_time || '') + '</td>' +
                '<td class="small fw-bold">' + (it.vehicle_reg_label || ('Bus #' + it.bus_id)) + '</td>' +
                '<td class="small">' + (it.sub_category || '') + '</td>' +
                '<td class="small">' + (it.funding_source || '').replace(/_/g, ' ').toUpperCase() + '</td>' +
                '<td class="text-end fw-bold tabular-nums">' + (it.amount || '0') + '</td>' +
                '<td><span class="badge bg-' + stClass + '">' + (it.sync_status || 'pending').toUpperCase() + '</span>' +
                    (it.sync_error ? '<div class="small text-danger" style="font-size:.7rem">' + it.sync_error.replace(/</g,'&lt;') + '</div>' : '') + '</td>' +
                '<td class="text-end text-nowrap">' +
                    '<button type="button" class="btn btn-sm btn-primary btn-retry-one" data-id="' + it.client_tx_id + '"><i class="fa-solid fa-rotate me-1"></i>Retry Sync</button> ' +
                    '<button type="button" class="btn btn-sm btn-outline-danger btn-del-one" data-id="' + it.client_tx_id + '"><i class="fa-solid fa-trash"></i></button>' +
                '</td>';
            body.appendChild(tr);
        });
        body.querySelectorAll('.btn-retry-one').forEach(b => {
            b.addEventListener('click', async () => {
                b.disabled = true;
                b.textContent = 'Syncing...';
                const r = await JCCMaintSync.syncOne(b.dataset.id, API_URL, CSRF);
                if (r.ok) {
                    alert(r.message || 'Synchronized successfully!');
                    window.location.reload();
                } else {
                    alert('Sync failed: ' + (r.error || 'Unknown error'));
                    renderQueue();
                }
            });
        });
        body.querySelectorAll('.btn-del-one').forEach(b => {
            b.addEventListener('click', async () => {
                if (!confirm('Remove this unsynced local entry?')) return;
                await JCCMaintSync.deleteItem(b.dataset.id);
                renderQueue();
            });
        });
    }
    renderQueue();
    if (navigator.onLine) {
        JCCMaintSync.syncAllPending(API_URL, CSRF, (r) => { if (r.synced > 0) window.location.reload(); else renderQueue(); });
    }
    document.getElementById('syncAllBtn')?.addEventListener('click', async () => {
        const r = await JCCMaintSync.syncAllPending(API_URL, CSRF);
        if (r.synced > 0) window.location.reload(); else { alert('Synced: ' + r.synced + ', Failed: ' + r.failed); renderQueue(); }
    });
    document.getElementById('retryAllBtn')?.addEventListener('click', async () => {
        const r = await JCCMaintSync.syncAllPending(API_URL, CSRF);
        if (r.synced > 0) window.location.reload(); else { alert('Synced: ' + r.synced + ', Failed: ' + r.failed); renderQueue(); }
    });

    // Form Submit: Save locally FIRST in IndexedDB, then sync immediately if online!
    document.getElementById('maintExpForm')?.addEventListener('submit', async function (e) {
        e.preventDefault();
        const fd = new FormData(this);
        const fs = fd.get('funding_source') || '';
        const amtRaw = String(fd.get('amount') || '').replace(/,/g, '').trim();
        if (!amtRaw || parseFloat(amtRaw) <= 0) { alert('Please enter a valid expense amount.'); return; }
        if (!fs) { alert('Funding source selection is mandatory.'); return; }
        const itemFile = document.getElementById('meItemPhoto')?.files[0] || null;
        const billFile = document.getElementById('meBillPhoto')?.files[0] || null;
        const chqFile = document.getElementById('meChequePhoto')?.files[0] || null;

        if (ITEM_PHOTO_REQUIRED && !itemFile) { alert('Item / Spare Part photo is mandatory per Admin policy.'); return; }
        if (fs === 'cheque' && !chqFile) { alert('Cheque Photo upload is mandatory when Cheque is selected.'); return; }

        const btn = document.getElementById('meSaveBtn');
        btn.disabled = true;
        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i>Saving &amp; Syncing...';

        try {
            const selBus = document.getElementById('meBusId');
            const bankId = fs === 'cheque' ? (fd.get('cheque_bank_account_id') || '') : (fd.get('bank_account_id') || '');
            const itemObj = {
                client_tx_id: JCCMaintSync.genClientTxId(),
                bus_id: fd.get('bus_id'),
                vehicle_reg_label: selBus?.selectedOptions[0]?.textContent || '',
                sub_category: fd.get('sub_category'),
                description: fd.get('description'),
                supplier_payee: fd.get('supplier_payee'),
                amount: amtRaw,
                expense_date: fd.get('expense_date'),
                expense_time: fd.get('expense_time'),
                funding_source: fs,
                bank_account_id: bankId,
                linked_operation_id: fd.get('linked_operation_id') || '',
                due_date: fd.get('due_date') || '',
                cheque_number: fd.get('cheque_number') || '',
                cheque_issue_date: fd.get('cheque_issue_date') || '',
                cheque_payee: fd.get('cheque_payee') || '',
                cheque_bank_branch: fd.get('cheque_bank_branch') || '',
                cheque_status: fd.get('cheque_status') || 'issued',
                item_photo_b64: await JCCMaintSync.fileToBase64(itemFile),
                bill_photo_b64: await JCCMaintSync.fileToBase64(billFile),
                cheque_photo_b64: await JCCMaintSync.fileToBase64(chqFile),
                terminal_id: terminalId,
                sync_status: 'pending',
                sync_attempts: 0,
                created_at: new Date().toISOString(),
            };

            // Step 1: Always persist to local IndexedDB queue first
            await JCCMaintSync.putItem(itemObj);

            // Step 2: Sync with cloud & accounting modules immediately if online
            const r = await JCCMaintSync.syncOne(itemObj.client_tx_id, API_URL, CSRF);
            if (r.ok) {
                alert(r.message || 'Expense saved and synchronized across all accounting modules!');
                window.location.reload();
            } else {
                alert((r.offline ? 'Saved offline! Will auto-sync when online.\n' : 'Saved locally — sync failed (you can click Retry Sync):\n') + (r.error || ''));
                bootstrap.Modal.getInstance(document.getElementById('newMaintExpModal'))?.hide();
                this.reset();
                refreshCondFields();
                renderQueue();
            }
        } catch (err) {
            alert('Error: ' + (err.message || err));
        } finally {
            btn.disabled = false;
            btn.innerHTML = '<i class="fa-solid fa-cloud-arrow-up me-1"></i>Save &amp; Sync Expense';
        }
    });

    // View Details + Photos + Audit History
    document.querySelectorAll('.btn-view-detail').forEach(btn => {
        btn.addEventListener('click', async () => {
            const ex = JSON.parse(btn.dataset.expense);
            document.getElementById('detTitle').textContent = ex.expense_ref + ' — ' + ex.sub_category;
            let photosHtml = '';
            const ph = [
                ['Item / Spare Part Photo', btn.dataset.itemUrl],
                ['Bill / Invoice Photo', btn.dataset.billUrl],
                ['Cheque Photo', btn.dataset.chequeUrl],
            ].filter(x => x[1]);
            if (ph.length) {
                photosHtml = '<div class="row g-2 mt-2">' + ph.map(([lbl, u]) =>
                    '<div class="col-md-4"><div class="border rounded p-2 text-center">' +
                    '<div class="small fw-bold mb-1">' + lbl + '</div>' +
                    (u.toLowerCase().endsWith('.pdf')
                        ? '<a href="' + u + '" target="_blank" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-file-pdf me-1"></i>Open PDF</a>'
                        : '<a href="' + u + '" target="_blank"><img src="' + u + '" style="max-width:100%;max-height:180px;border-radius:6px"></a>') +
                    '</div></div>'
                ).join('') + '</div>';
            }
            const body = document.getElementById('detBody');
            body.innerHTML =
                '<div class="row g-2 small">' +
                    '<div class="col-6"><strong>Vehicle:</strong> ' + ex.vehicle_reg + '</div>' +
                    '<div class="col-6"><strong>Amount:</strong> <span class="text-danger fw-bold">LKR ' + Number(ex.amount).toLocaleString('en-US',{minimumFractionDigits:2}) + '</span></div>' +
                    '<div class="col-6"><strong>Date &amp; Time:</strong> ' + ex.expense_date + ' ' + ex.expense_time + '</div>' +
                    '<div class="col-6"><strong>Funding Source:</strong> ' + ex.funding_source.replace(/_/g,' ').toUpperCase() + '</div>' +
                    '<div class="col-6"><strong>Supplier / Payee:</strong> ' + (ex.supplier_payee || '—') + '</div>' +
                    '<div class="col-6"><strong>Sync Status:</strong> <span class="badge bg-success">' + ex.sync_status.toUpperCase() + '</span></div>' +
                    (ex.linked_trip_label ? '<div class="col-12"><strong>Linked Trip:</strong> ' + ex.linked_trip_label + '</div>' : '') +
                    (ex.cheque_number ? '<div class="col-12"><strong>Cheque:</strong> #' + ex.cheque_number + ' | ' + ex.cheque_bank_branch + ' | Status: ' + ex.cheque_status.toUpperCase() + '</div>' : '') +
                    '<div class="col-12"><strong>Description:</strong> ' + (ex.description || '—') + '</div>' +
                '</div>' +
                photosHtml +
                '<div class="audit-strip mt-3">' +
                    '<div><strong>Issued By:</strong> ' + ex.issued_by + '</div>' +
                    '<div><strong>Authorized By:</strong> ' + ex.authorized_by + '</div>' +
                    '<div><strong>Terminal ID:</strong> <code>' + ex.terminal_id + '</code> &bull; <strong>Created:</strong> ' + ex.created_at + '</div>' +
                    '<div><strong>Client Sync ID:</strong> <code>' + ex.client_tx_id + '</code></div>' +
                '</div>';
            new bootstrap.Modal(document.getElementById('detailModal')).show();
        });
    });

    // Cheque status modal
    document.querySelectorAll('.btn-chq-status').forEach(btn => {
        btn.addEventListener('click', () => {
            document.getElementById('chqId').value = btn.dataset.id;
            document.getElementById('chqNum').textContent = btn.dataset.number;
            document.getElementById('chqStatus').value = btn.dataset.status;
            document.getElementById('chqBankId').value = btn.dataset.bankId || '';
            new bootstrap.Modal(document.getElementById('chqModal')).show();
        });
    });
    document.getElementById('chqForm')?.addEventListener('submit', async function (e) {
        e.preventDefault();
        const fd = new FormData(this);
        fd.append('action', 'update_cheque_status');
        fd.append('csrf_token', CSRF);
        const res = await fetch(API_URL, { method: 'POST', body: fd, credentials: 'same-origin' });
        const d = await res.json();
        if (d.ok) { alert('Cheque status updated.'); window.location.reload(); }
        else alert('Error: ' + (d.error || 'Failed'));
    });

    // Payable settlement modal
    document.querySelectorAll('.btn-settle-payable').forEach(btn => {
        btn.addEventListener('click', () => {
            document.getElementById('payId').value = btn.dataset.id;
            document.getElementById('payRef').textContent = btn.dataset.ref;
            document.getElementById('paySupplier').textContent = btn.dataset.supplier;
            document.getElementById('payBalTxt').textContent = 'LKR ' + Number(btn.dataset.balance).toLocaleString('en-US',{minimumFractionDigits:2});
            document.getElementById('payAmt').value = Number(btn.dataset.balance).toLocaleString('en-US',{minimumFractionDigits:2});
            new bootstrap.Modal(document.getElementById('payModal')).show();
        });
    });
    document.getElementById('payForm')?.addEventListener('submit', async function (e) {
        e.preventDefault();
        const fd = new FormData(this);
        fd.append('action', 'settle_payable');
        fd.append('csrf_token', CSRF);
        const res = await fetch(API_URL, { method: 'POST', body: fd, credentials: 'same-origin' });
        const d = await res.json();
        if (d.ok) { alert('Payment recorded. Remaining balance: LKR ' + Number(d.new_balance).toLocaleString('en-US',{minimumFractionDigits:2})); window.location.reload(); }
        else alert('Error: ' + (d.error || 'Failed'));
    });
})();
</script>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
