<?php
/**
 * JCC.LK - Upgraded Garage & Repairs Management
 * Supports Vendor List (Garage, Fuel, Tyre, Engine Oil, Battery, Spare Parts),
 * Inline Quick-Add Vendor, Payment Type (Cash/Bank/Cheque/Credit/Card),
 * Partial/Credit Balances, Bill Attachments, Optional Expense/Payable Sync,
 * Eye Icon (Previous Balance + Purchase History + View Bill), Edit & Delete.
 */
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('maintenance.manage');

$pageTitle = 'Garage & Repairs';
$pdo = db();
$buses = BusModel::allBuses(false);
$vendors = $pdo->query('SELECT * FROM vendors WHERE is_active = 1 ORDER BY name ASC')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? 'save';
    try {
        if ($action === 'delete') {
            $id = (int)($_POST['record_id'] ?? 0);
            $st = $pdo->prepare('SELECT * FROM maintenance_records WHERE id=? LIMIT 1');
            $st->execute([$id]);
            $cur = $st->fetch();
            if ($cur) {
                if (!empty($cur['synced_to_expenses']) && !is_super_admin()) {
                    throw new RuntimeException('Only Super Admin can delete records synced to Expenses.');
                }
                if (!empty($cur['expense_id'])) {
                    $pdo->prepare("DELETE FROM cash_transactions WHERE source_module='expenses' AND source_id=?")->execute([(int)$cur['expense_id']]);
                    $pdo->prepare('DELETE FROM expenses WHERE id=?')->execute([(int)$cur['expense_id']]);
                }
                if (!empty($cur['payable_id'])) {
                    $pdo->prepare('DELETE FROM supplier_payables WHERE id=?')->execute([(int)$cur['payable_id']]);
                }
                $pdo->prepare('DELETE FROM maintenance_records WHERE id=?')->execute([$id]);
                audit_log('delete_maintenance', 'maintenance_records', $id, $cur, null);
                set_flash('success', 'Repair record deleted.');
            }
            redirect('admin/maintenance/garage.php');
        }

        $rid = !empty($_POST['record_id']) ? (int)$_POST['record_id'] : 0;
        $busId = (int)($_POST['bus_id'] ?? 0);
        $repairDate = trim($_POST['repair_date'] ?? date('Y-m-d'));
        $repairType = trim($_POST['repair_type'] ?? '');
        $desc = trim($_POST['description'] ?? '');
        $cost = parse_money($_POST['cost'] ?? 0);
        if ($cost <= 0) throw new RuntimeException('Cost must be greater than LKR 0.00.');
        if ($repairType === '') throw new RuntimeException('Repair Type is required.');

        $vendorId = !empty($_POST['vendor_id']) ? (int)$_POST['vendor_id'] : null;
        $vendorName = trim($_POST['garage_name'] ?? '') ?: null;
        if ($vendorId) {
            $vq = $pdo->prepare('SELECT name FROM vendors WHERE id=? LIMIT 1');
            $vq->execute([$vendorId]);
            $vn = $vq->fetchColumn();
            if ($vn) $vendorName = (string)$vn;
        }
        $mech = trim($_POST['mechanic_name'] ?? '') ?: null;
        $invNo = trim($_POST['invoice_no'] ?? '') ?: null;
        $nextSrv = trim($_POST['next_service_date'] ?? '') ?: null;
        $odo = ($_POST['odometer_km'] ?? '') !== '' ? (float)$_POST['odometer_km'] : null;
        $rawStatus = (string)($_POST['status'] ?? 'completed');
        $status = in_array($rawStatus, ['scheduled','in_progress','completed'], true) ? $rawStatus : 'completed';

        $rawMethod = (string)($_POST['payment_method'] ?? 'cash');
        $payMethod = in_array($rawMethod, ['cash','bank','cheque','credit','card'], true) ? $rawMethod : 'cash';
        $payRef = mb_substr(trim($_POST['payment_ref'] ?? ''), 0, 80) ?: null;
        $paidRaw = trim((string)($_POST['paid_amount'] ?? ''));
        $paidAmt = $paidRaw === '' ? ($payMethod === 'credit' ? 0.0 : $cost) : max(0.0, parse_money($paidRaw));
        $paidAmt = min($paidAmt, $cost);
        $balDue = round($cost - $paidAmt, 2);
        $payStatus = $balDue <= 0.009 ? 'paid' : ($paidAmt > 0 ? 'partial' : 'unpaid');
        $syncExp = !empty($_POST['sync_to_expenses']) ? 1 : 0;
        $invoicePath = handle_upload('invoice', 'receipts', ['jpg','jpeg','png','webp','pdf']);

        $pdo->beginTransaction();
        try {
            if ($rid > 0) {
                $curSt = $pdo->prepare('SELECT * FROM maintenance_records WHERE id=? LIMIT 1');
                $curSt->execute([$rid]);
                $cur = $curSt->fetch();
                if (!$cur) throw new RuntimeException('Record not found.');
                $finalInv = $invoicePath ?: $cur['invoice_path'];
                $pdo->prepare(
                    'UPDATE maintenance_records SET bus_id=?, vendor_id=?, vendor_name=?, repair_date=?, repair_type=?,
                     description=?, garage_name=?, mechanic_name=?, cost=?, payment_method=?, payment_ref=?,
                     paid_amount=?, balance_due=?, payment_status=?, invoice_no=?, invoice_path=?,
                     next_service_date=?, odometer_km=?, status=? WHERE id=?'
                )->execute([
                    $busId, $vendorId, $vendorName, $repairDate, $repairType,
                    $desc, $vendorName, $mech, $cost, $payMethod, $payRef,
                    $paidAmt, $balDue, $payStatus, $invNo, $finalInv,
                    $nextSrv, $odo, $status, $rid,
                ]);
                $alreadySynced = (int)$cur['synced_to_expenses'];
                $invoicePath = $finalInv;
            } else {
                $pdo->prepare(
                    'INSERT INTO maintenance_records
                     (bus_id, vendor_id, vendor_name, repair_date, repair_type, description, garage_name, mechanic_name,
                      cost, payment_method, payment_ref, paid_amount, balance_due, payment_status,
                      invoice_no, invoice_path, next_service_date, odometer_km, status, created_by)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
                )->execute([
                    $busId, $vendorId, $vendorName, $repairDate, $repairType, $desc, $vendorName, $mech,
                    $cost, $payMethod, $payRef, $paidAmt, $balDue, $payStatus,
                    $invNo, $invoicePath, $nextSrv, $odo, $status, current_user()['id'] ?? null,
                ]);
                $rid = (int)$pdo->lastInsertId();
                $alreadySynced = 0;
            }

            if ($syncExp && !$alreadySynced) {
                $catId = (int)($pdo->query("SELECT id FROM expense_categories WHERE slug='repairs' LIMIT 1")->fetchColumn() ?: 1);
                $expRef = 'GAR-' . date('ymd') . '-' . $rid;
                $em = in_array($payMethod, ['cash','bank','cheque','card'], true) ? $payMethod : 'bank';
                $pdo->prepare(
                    'INSERT INTO expenses (expense_ref, expense_date, category_id, bus_id, description, amount, payment_method, vendor, receipt_path, status, created_by, approved_by, is_demo)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,0)'
                )->execute([
                    $expRef, $repairDate, $catId, $busId, "Garage/Repair: $repairType — $desc",
                    $cost, $em, $vendorName, $invoicePath, 'approved', current_user()['id'] ?? null, current_user()['id'] ?? null,
                ]);
                $expId = (int)$pdo->lastInsertId();
                $payId = null;
                if ($payMethod === 'cash' && $paidAmt > 0) {
                    FinanceModel::recordCashTx('cash_expense', 'out', $paidAmt, $repairDate, "Garage: $repairType ($vendorName)", $busId, 'expenses', $expId);
                }
                if ($balDue > 0.009 || $payMethod === 'credit') {
                    $pdo->prepare(
                        'INSERT INTO supplier_payables (payable_ref, supplier_name, bus_id, vendor_id, source_module, source_id, original_amount, paid_amount, balance_amount, status, notes, created_by)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?)'
                    )->execute([
                        'PAY-' . $expRef, $vendorName ?: 'Garage / Workshop', $busId, $vendorId, 'maintenance_records', $rid,
                        $cost, $paidAmt, $balDue, $paidAmt > 0 ? 'partial' : 'open', "$repairType ($invNo)", current_user()['id'] ?? null,
                    ]);
                    $payId = (int)$pdo->lastInsertId();
                }
                $pdo->prepare('UPDATE maintenance_records SET synced_to_expenses=1, expense_id=?, payable_id=? WHERE id=?')
                    ->execute([$expId, $payId, $rid]);
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $ex;
        }
        audit_log($action === 'save' && !empty($_POST['record_id']) ? 'edit_maintenance' : 'create_maintenance', 'maintenance_records', $rid, null, ['type' => $repairType, 'cost' => $cost, 'vendor' => $vendorName]);
        set_flash('success', 'Garage / repair record saved' . ($syncExp && !$alreadySynced ? ' & synced to Expenses / Ledger.' : '.'));
        redirect('admin/maintenance/garage.php');
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
}

$rows = $pdo->query('SELECT m.*, b.bus_code, b.registration_no FROM maintenance_records m INNER JOIN buses b ON b.id = m.bus_id ORDER BY m.repair_date DESC, m.id DESC')->fetchAll();
$totCost = array_sum(array_map(static fn($r) => (float)$r['cost'], $rows));
$totDue  = array_sum(array_map(static fn($r) => (float)($r['balance_due'] ?? 0), $rows));
$totPaid = array_sum(array_map(static fn($r) => (float)($r['paid_amount'] ?? $r['cost']), $rows));

require dirname(__DIR__) . '/includes/header.php';
?>
<div class="row g-3 mb-4">
    <div class="col-4"><div class="kpi-card accent-red"><div class="kpi-label">Total Repairs Cost</div><div class="kpi-value fs-5">LKR <?= e(format_money($totCost)) ?></div></div></div>
    <div class="col-4"><div class="kpi-card accent-green"><div class="kpi-label">Total Paid</div><div class="kpi-value fs-5">LKR <?= e(format_money($totPaid)) ?></div></div></div>
    <div class="col-4"><div class="kpi-card accent-gold"><div class="kpi-label">Credit / Balance Due</div><div class="kpi-value fs-5">LKR <?= e(format_money($totDue)) ?></div></div></div>
</div>

<div class="d-flex justify-content-end gap-2 mb-3">
    <a href="<?= e(url('admin/finance/vendors.php')) ?>" class="btn btn-outline-dark btn-sm"><i class="fa-solid fa-store me-1"></i>Vendors &amp; Mini Ledger</a>
    <button class="btn btn-primary btn-sm fw-bold" id="btnNewGar" data-bs-toggle="modal" data-bs-target="#maintModal"><i class="fa-solid fa-plus me-1"></i>Log Repair / Service</button>
</div>

<div class="erp-panel">
    <div class="erp-panel-header"><h6>Garage &amp; Repairs History</h6></div>
    <div class="table-responsive"><table class="table table-erp table-hover mb-0">
        <thead><tr><th>Date</th><th>Bus</th><th>Repair Type</th><th>Vendor / Shop</th><th>Payment</th><th class="text-end">Cost / Balance</th><th>Status</th><th>Bill</th><th class="text-end">Actions</th></tr></thead>
        <tbody>
            <?php foreach ($rows as $r):
                $pSt = $r['payment_status'] ?? 'paid';
                $payload = array_merge($r, ['invoice_url' => $r['invoice_path'] ? url($r['invoice_path']) : '']);
            ?>
                <tr>
                    <td class="small text-nowrap"><?= e(format_date($r['repair_date'])) ?></td>
                    <td class="small"><strong><?= e($r['bus_code']) ?></strong><div class="text-muted"><?= e($r['registration_no']) ?></div></td>
                    <td class="small"><div class="fw-semibold"><?= e($r['repair_type']) ?></div><div class="text-muted text-truncate" style="max-width:190px"><?= e($r['description']) ?></div></td>
                    <td class="small"><strong><?= e($r['vendor_name'] ?: ($r['garage_name'] ?: '—')) ?></strong><?php if ($r['mechanic_name']): ?><div class="text-muted"><?= e($r['mechanic_name']) ?></div><?php endif; ?></td>
                    <td class="small">
                        <span class="badge bg-<?= $pSt==='paid'?'success':($pSt==='partial'?'warning text-dark':'danger') ?>"><?= e(strtoupper($pSt)) ?></span>
                        <div class="text-muted" style="font-size:.68rem"><?= e(strtoupper($r['payment_method'] ?? 'cash')) ?><?= !empty($r['payment_ref']) ? ' • ' . e($r['payment_ref']) : '' ?></div>
                    </td>
                    <td class="text-end tabular-nums">
                        <div class="fw-bold text-danger"><?= e(format_money($r['cost'])) ?></div>
                        <?php if ((float)($r['balance_due'] ?? 0) > 0): ?><div class="small text-warning fw-semibold" style="font-size:.7rem">Due: <?= e(format_money($r['balance_due'])) ?></div><?php endif; ?>
                    </td>
                    <td><span class="badge bg-<?= $r['status']==='completed'?'success':'warning text-dark' ?>"><?= e(strtoupper($r['status'])) ?></span></td>
                    <td><?php if ($r['invoice_path']): ?><a href="<?= e(url($r['invoice_path'])) ?>" target="_blank" class="btn btn-sm btn-light border" title="View Bill"><i class="fa-solid fa-paperclip"></i></a><?php endif; ?></td>
                    <td class="text-end text-nowrap">
                        <button type="button" class="btn btn-sm btn-outline-primary btn-gar-view" data-r='<?= e(json_encode($payload, JSON_HEX_APOS | JSON_HEX_QUOT)) ?>' title="View Details, Previous Balance &amp; Bill"><i class="fa-solid fa-eye"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-secondary btn-gar-edit" data-r='<?= e(json_encode($r, JSON_HEX_APOS | JSON_HEX_QUOT)) ?>' title="Edit"><i class="fa-solid fa-pen"></i></button>
                        <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="record_id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-outline-danger" title="Delete" data-confirm="Delete this repair record?"><i class="fa-solid fa-trash"></i></button></form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="9" class="text-center py-4 text-muted">No maintenance records logged yet.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>

<!-- Add / Edit Modal -->
<div class="modal fade" id="maintModal" tabindex="-1"><div class="modal-dialog modal-xl modal-dialog-scrollable"><form method="post" enctype="multipart/form-data" class="modal-content" id="garForm">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="record_id" id="grId" value="">
    <div class="modal-header bg-light"><h5 class="modal-title fw-bold" id="grTitle">Log Garage / Repair Record</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-4"><label class="form-label small fw-bold">Bus *</label><select name="bus_id" id="grBus" class="form-select"><?php foreach ($buses as $b): ?><option value="<?= (int)$b['id'] ?>"><?= e($b['bus_code'] . ' – ' . $b['registration_no']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-4"><label class="form-label small fw-bold">Repair Date *</label><input type="date" name="repair_date" id="grDate" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
        <div class="col-md-4"><label class="form-label small fw-bold">Repair Type *</label><input type="text" name="repair_type" id="grType" class="form-control" placeholder="e.g. Engine Oil, Battery, Liner, Service" required></div>

        <div class="col-md-6">
            <label class="form-label small fw-bold">Vendor / Garage / Shop (Tyre, Oil, Battery, etc.)</label>
            <div class="input-group">
                <select name="vendor_id" id="grVendor" class="form-select vendor-sel">
                    <option value="">— Select Vendor / Shop —</option>
                    <?php foreach ($vendors as $v): ?><option value="<?= (int)$v['id'] ?>"><?= e($v['name'] . ' [' . (VendorModel::TYPES[$v['vendor_type']] ?? $v['vendor_type']) . ']') ?></option><?php endforeach; ?>
                </select>
                <button type="button" class="btn btn-warning fw-bold" data-bs-toggle="modal" data-bs-target="#qvModal"><i class="fa-solid fa-plus"></i> New</button>
            </div>
        </div>
        <div class="col-md-6"><div id="grVendorHist" class="small p-2 border rounded bg-light h-100 text-muted">Select a vendor to view previous balance &amp; purchase history.</div></div>

        <div class="col-md-4"><label class="form-label small fw-semibold">Manual Shop Name (if unlisted)</label><input type="text" name="garage_name" id="grName" class="form-control"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Mechanic</label><input type="text" name="mechanic_name" id="grMech" class="form-control"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Invoice No.</label><input type="text" name="invoice_no" id="grInvNo" class="form-control"></div>

        <div class="col-md-3"><label class="form-label small fw-bold">Total Cost (LKR) *</label><input type="text" name="cost" id="grCost" class="form-control money-input fw-bold" required></div>
        <div class="col-md-3"><label class="form-label small fw-bold">Payment Type</label><select name="payment_method" id="grPayM" class="form-select"><option value="cash">Cash</option><option value="bank">Bank Transfer</option><option value="cheque">Cheque</option><option value="credit">Credit / On Account</option><option value="card">Card</option></select></div>
        <div class="col-md-3"><label class="form-label small fw-bold">Paid Amount (LKR)</label><input type="text" name="paid_amount" id="grPaid" class="form-control money-input" placeholder="Blank = full / 0 if credit"></div>
        <div class="col-md-3"><label class="form-label small fw-semibold">Ref / Cheque No.</label><input type="text" name="payment_ref" id="grPayRef" class="form-control"></div>

        <div class="col-md-3"><label class="form-label small fw-semibold">Odometer (km)</label><input type="number" name="odometer_km" id="grOdo" class="form-control"></div>
        <div class="col-md-3"><label class="form-label small fw-semibold">Next Service Date</label><input type="date" name="next_service_date" id="grNext" class="form-control"></div>
        <div class="col-md-3"><label class="form-label small fw-semibold">Status</label><select name="status" id="grStatus" class="form-select"><option value="completed">Completed</option><option value="in_progress">In Progress</option><option value="scheduled">Scheduled</option></select></div>
        <div class="col-md-3"><label class="form-label small fw-bold">Bill / Invoice Photo</label><input type="file" name="invoice" class="form-control" accept=".jpg,.jpeg,.png,.webp,.pdf"></div>
        <div class="col-12"><label class="form-label small fw-bold">Description *</label><textarea name="description" id="grDesc" class="form-control" rows="2" required></textarea></div>
        <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="sync_to_expenses" id="grSync" value="1"><label class="form-check-label small fw-semibold" for="grSync">Auto-sync to Expense Management / Cash Book / Supplier Payable Ledger</label></div></div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary fw-bold px-4" type="submit">Save Record</button></div>
</form></div></div>

<!-- Eye Icon View Details + Previous Balance + Purchase History + Bill Modal -->
<div class="modal fade" id="garViewModal" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header bg-light"><h5 class="modal-title fw-bold" id="gvTitle">Repair Details</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body" id="gvBody"></div>
</div></div></div>

<!-- Quick-Add Vendor Modal -->
<div class="modal fade" id="qvModal" tabindex="-1"><div class="modal-dialog modal-sm"><div class="modal-content">
    <div class="modal-header bg-warning bg-opacity-25"><h6 class="modal-title fw-bold">Quick-Add Vendor / Shop</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-2">
        <div class="col-12"><label class="form-label small fw-bold">Shop Name *</label><input type="text" id="qvName" class="form-control form-control-sm"></div>
        <div class="col-12"><label class="form-label small fw-bold">Category</label><select id="qvType" class="form-select form-select-sm"><?php foreach (VendorModel::TYPES as $tk => $tl): ?><option value="<?= e($tk) ?>" <?= $tk==='garage'?'selected':'' ?>><?= e($tl) ?></option><?php endforeach; ?></select></div>
        <div class="col-12"><label class="form-label small fw-bold">Phone</label><input type="text" id="qvPhone" class="form-control form-control-sm"></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-sm btn-primary fw-bold w-100" id="qvSaveBtn">Add &amp; Select</button></div>
</div></div></div>

<script>
(function(){
    const API = <?= json_encode(url('api/vendor-quick.php')) ?>;
    const CSRF = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const fm = v => 'LKR ' + Number(v||0).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
    const esc = s => String(s||'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

    async function loadVendHist(vid, box) {
        if (!vid) { box.textContent = 'Select a vendor to view previous balance & purchase history.'; return null; }
        box.textContent = 'Loading vendor history...';
        const r = await fetch(API + '?action=history&vendor_id=' + encodeURIComponent(vid), {credentials:'same-origin'});
        const d = await r.json();
        if (!d.ok) { box.textContent = 'No history loaded.'; return null; }
        box.innerHTML = '<strong>' + esc(d.vendor.name) + '</strong> — Prev Balance Due: <strong class="text-' + (d.outstanding_due>0?'danger':'success') + '">' + fm(d.outstanding_due) + '</strong><br>' +
            (d.history.slice(0,3).map(h => esc(h.dt||'—') + ' • ' + esc(h.kind) + ': ' + esc(h.title) + ' (' + fm(h.amount) + ')').join('<br>') || 'No prior purchases recorded.');
        return d;
    }
    document.getElementById('grVendor')?.addEventListener('change', function(){ loadVendHist(this.value, document.getElementById('grVendorHist')); });

    document.getElementById('btnNewGar')?.addEventListener('click', () => {
        document.getElementById('garForm').reset(); document.getElementById('grId').value = '';
        document.getElementById('grTitle').textContent = 'Log Garage / Repair Record';
        document.getElementById('grVendorHist').textContent = 'Select a vendor to view previous balance & purchase history.';
    });
    document.querySelectorAll('.btn-gar-edit').forEach(btn => btn.addEventListener('click', () => {
        const r = JSON.parse(btn.dataset.r);
        document.getElementById('grId').value = r.id;
        document.getElementById('grBus').value = r.bus_id;
        document.getElementById('grDate').value = r.repair_date;
        document.getElementById('grType').value = r.repair_type;
        document.getElementById('grVendor').value = r.vendor_id || '';
        document.getElementById('grName').value = r.garage_name || '';
        document.getElementById('grMech').value = r.mechanic_name || '';
        document.getElementById('grInvNo').value = r.invoice_no || '';
        document.getElementById('grCost').value = Number(r.cost||0).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
        document.getElementById('grPayM').value = r.payment_method || 'cash';
        document.getElementById('grPaid').value = Number(r.paid_amount||0).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
        document.getElementById('grPayRef').value = r.payment_ref || '';
        document.getElementById('grOdo').value = r.odometer_km || '';
        document.getElementById('grNext').value = r.next_service_date || '';
        document.getElementById('grStatus').value = r.status;
        document.getElementById('grDesc').value = r.description || '';
        document.getElementById('grSync').checked = false;
        document.getElementById('grTitle').textContent = 'Edit Repair — ' + r.repair_type;
        if (r.vendor_id) loadVendHist(r.vendor_id, document.getElementById('grVendorHist'));
        new bootstrap.Modal(document.getElementById('maintModal')).show();
    }));

    document.querySelectorAll('.btn-gar-view').forEach(btn => btn.addEventListener('click', async () => {
        const r = JSON.parse(btn.dataset.r);
        document.getElementById('gvTitle').textContent = r.repair_type + ' — ' + r.bus_code;
        const body = document.getElementById('gvBody');
        body.innerHTML =
            '<div class="row g-2 small mb-3">' +
                '<div class="col-6"><strong>Vendor / Shop:</strong> ' + esc(r.vendor_name || r.garage_name || '—') + '</div>' +
                '<div class="col-6"><strong>Date:</strong> ' + esc(r.repair_date) + '</div>' +
                '<div class="col-4"><strong>Cost:</strong> <span class="text-danger fw-bold">' + fm(r.cost) + '</span></div>' +
                '<div class="col-4"><strong>Paid:</strong> <span class="text-success fw-bold">' + fm(r.paid_amount) + '</span></div>' +
                '<div class="col-4"><strong>Balance Due:</strong> <span class="text-warning fw-bold">' + fm(r.balance_due) + '</span></div>' +
                '<div class="col-6"><strong>Payment:</strong> ' + esc(String(r.payment_method||'cash').toUpperCase()) + ' (' + esc(String(r.payment_status||'paid').toUpperCase()) + ')</div>' +
                '<div class="col-6"><strong>Invoice #:</strong> ' + esc(r.invoice_no||'—') + '</div>' +
                '<div class="col-12"><strong>Description:</strong> ' + esc(r.description||'—') + '</div>' +
            '</div>' +
            (r.invoice_url ? ('<div class="mb-3"><h6 class="small fw-bold text-primary">Bill / Attachment Photo</h6>' + (r.invoice_url.toLowerCase().endsWith('.pdf') ? '<a href="'+esc(r.invoice_url)+'" target="_blank" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-file-pdf me-1"></i>Open PDF</a>' : '<a href="'+esc(r.invoice_url)+'" target="_blank"><img src="'+esc(r.invoice_url)+'" style="max-width:100%;max-height:240px;border-radius:8px;border:1px solid #CBD5E1"></a>') + '</div>') : '') +
            '<div id="gvVendorBlock" class="small text-muted">Loading vendor previous balance &amp; purchase history...</div>';
        new bootstrap.Modal(document.getElementById('garViewModal')).show();
        if (r.vendor_id) {
            const res = await fetch(API + '?action=history&vendor_id=' + encodeURIComponent(r.vendor_id), {credentials:'same-origin'});
            const d = await res.json();
            if (d.ok) {
                document.getElementById('gvVendorBlock').innerHTML =
                    '<h6 class="small fw-bold text-uppercase text-warning mt-2">Vendor Balance &amp; Purchase History (' + esc(d.vendor.name) + ')</h6>' +
                    '<div class="alert alert-light border py-2 mb-2">Total Credit: <strong>' + fm(d.total_credit) + '</strong> &bull; Paid: <strong class="text-success">' + fm(d.total_paid) + '</strong> &bull; Outstanding Balance: <strong class="text-danger">' + fm(d.outstanding_due) + '</strong></div>' +
                    '<table class="table table-sm table-bordered"><thead><tr><th>Date</th><th>Type</th><th>Item / Work</th><th class="text-end">Amount</th><th>Bill</th></tr></thead><tbody>' +
                    d.history.map(h => '<tr><td>'+esc(h.dt||'—')+'</td><td>'+esc(h.kind)+'</td><td>'+esc(h.title)+'</td><td class="text-end">'+fm(h.amount)+'</td><td>'+(h.file_url?'<a href="'+esc(h.file_url)+'" target="_blank">View</a>':'—')+'</td></tr>').join('') +
                    '</tbody></table>';
            }
        } else {
            document.getElementById('gvVendorBlock').textContent = 'No linked vendor profile on this record.';
        }
    }));

    document.getElementById('qvSaveBtn')?.addEventListener('click', async () => {
        const name = document.getElementById('qvName').value.trim();
        if (!name) return alert('Enter shop name.');
        const fd = new FormData(); fd.append('action','quick_add'); fd.append('csrf_token',CSRF);
        fd.append('name',name); fd.append('vendor_type',document.getElementById('qvType').value); fd.append('phone',document.getElementById('qvPhone').value.trim());
        const d = await (await fetch(API, {method:'POST',body:fd,credentials:'same-origin'})).json();
        if (!d.ok) return alert(d.error || 'Failed.');
        const sel = document.getElementById('grVendor');
        if (!sel.querySelector('option[value="'+d.vendor.id+'"]')) {
            const opt = document.createElement('option'); opt.value = d.vendor.id; opt.textContent = d.vendor.name; sel.appendChild(opt);
        }
        sel.value = d.vendor.id;
        loadVendHist(d.vendor.id, document.getElementById('grVendorHist'));
        bootstrap.Modal.getInstance(document.getElementById('qvModal'))?.hide();
    });
})();
</script>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
