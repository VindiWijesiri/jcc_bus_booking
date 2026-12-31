<?php
/**
 * JCC.LK - Upgraded Fuel Management
 * Supports Fuel Station Vendor Selector + Inline Quick-Add, Payment Type (Cash/Bank/Cheque/Credit/Card),
 * Partial/Credit Balances, Receipt Photo Upload, Optional Expense/Payable Sync,
 * Eye Icon (Previous Balance + Fuel History + View Receipt), Edit & Delete.
 */
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('maintenance.manage');

$pageTitle = 'Fuel Management';
$pdo = db();
$buses = BusModel::allBuses(false);
$vendors = $pdo->query('SELECT * FROM vendors WHERE is_active = 1 ORDER BY name ASC')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? 'save';
    try {
        if ($action === 'delete') {
            $id = (int)($_POST['record_id'] ?? 0);
            $st = $pdo->prepare('SELECT * FROM fuel_records WHERE id=? LIMIT 1');
            $st->execute([$id]);
            $cur = $st->fetch();
            if ($cur) {
                if (!empty($cur['synced_to_expenses']) && !is_super_admin()) {
                    throw new RuntimeException('Only Super Admin can delete fuel records synced to Expenses.');
                }
                if (!empty($cur['expense_id'])) {
                    $pdo->prepare("DELETE FROM cash_transactions WHERE source_module='expenses' AND source_id=?")->execute([(int)$cur['expense_id']]);
                    $pdo->prepare('DELETE FROM expenses WHERE id=?')->execute([(int)$cur['expense_id']]);
                }
                if (!empty($cur['payable_id'])) {
                    $pdo->prepare('DELETE FROM supplier_payables WHERE id=?')->execute([(int)$cur['payable_id']]);
                }
                $pdo->prepare('DELETE FROM fuel_records WHERE id=?')->execute([$id]);
                audit_log('delete_fuel', 'fuel_records', $id, $cur, null);
                set_flash('success', 'Fuel record deleted.');
            }
            redirect('admin/maintenance/fuel.php');
        }

        $fid = !empty($_POST['record_id']) ? (int)$_POST['record_id'] : 0;
        $busId = (int)($_POST['bus_id'] ?? 0);
        $fuelDate = trim($_POST['fuel_date'] ?? date('Y-m-d'));
        $rawFt = (string)($_POST['fuel_type'] ?? 'Auto Diesel');
        $fuelType = in_array($rawFt, ['Auto Diesel','Super Diesel','Petrol 92','Petrol 95','Other'], true) ? $rawFt : 'Auto Diesel';
        $litres = (float)($_POST['litres'] ?? 0);
        $unitPrice = parse_money($_POST['unit_price'] ?? 0);
        $totalCost = round($litres * $unitPrice, 2);
        if ($totalCost <= 0) throw new RuntimeException('Litres and Unit Price must produce a positive total cost.');
        $odo = ($_POST['odometer_km'] ?? '') !== '' ? (float)$_POST['odometer_km'] : null;

        $vendorId = !empty($_POST['vendor_id']) ? (int)$_POST['vendor_id'] : null;
        $station = trim($_POST['fuel_station'] ?? '') ?: null;
        if ($vendorId) {
            $vq = $pdo->prepare('SELECT name FROM vendors WHERE id=? LIMIT 1');
            $vq->execute([$vendorId]);
            $vn = $vq->fetchColumn();
            if ($vn) $station = (string)$vn;
        }
        $rawMethod = (string)($_POST['payment_method'] ?? 'cash');
        $payMethod = in_array($rawMethod, ['cash','bank','cheque','credit','card'], true) ? $rawMethod : 'cash';
        $payRef = mb_substr(trim($_POST['payment_ref'] ?? ''), 0, 80) ?: null;
        $paidRaw = trim((string)($_POST['paid_amount'] ?? ''));
        $paidAmt = $paidRaw === '' ? ($payMethod === 'credit' ? 0.0 : $totalCost) : max(0.0, parse_money($paidRaw));
        $paidAmt = min($paidAmt, $totalCost);
        $balDue = round($totalCost - $paidAmt, 2);
        $payStatus = $balDue <= 0.009 ? 'paid' : ($paidAmt > 0 ? 'partial' : 'unpaid');
        $notes = trim($_POST['notes'] ?? '') ?: null;
        $syncExp = !empty($_POST['sync_to_expenses']) ? 1 : 0;
        $receipt = handle_upload('receipt', 'receipts', ['jpg','jpeg','png','webp','pdf']);

        $pdo->beginTransaction();
        try {
            if ($fid > 0) {
                $curSt = $pdo->prepare('SELECT * FROM fuel_records WHERE id=? LIMIT 1');
                $curSt->execute([$fid]);
                $cur = $curSt->fetch();
                if (!$cur) throw new RuntimeException('Fuel record not found.');
                $finalRec = $receipt ?: $cur['receipt_path'];
                $pdo->prepare(
                    'UPDATE fuel_records SET bus_id=?, vendor_id=?, vendor_name=?, fuel_date=?, fuel_type=?, litres=?, unit_price=?,
                     total_cost=?, payment_method=?, payment_ref=?, paid_amount=?, balance_due=?, payment_status=?,
                     odometer_km=?, fuel_station=?, receipt_path=?, notes=? WHERE id=?'
                )->execute([
                    $busId, $vendorId, $station, $fuelDate, $fuelType, $litres, $unitPrice,
                    $totalCost, $payMethod, $payRef, $paidAmt, $balDue, $payStatus,
                    $odo, $station, $finalRec, $notes, $fid,
                ]);
                $alreadySynced = (int)$cur['synced_to_expenses'];
                $receipt = $finalRec;
            } else {
                $pdo->prepare(
                    'INSERT INTO fuel_records
                     (bus_id, vendor_id, vendor_name, fuel_date, fuel_type, litres, unit_price, total_cost,
                      payment_method, payment_ref, paid_amount, balance_due, payment_status,
                      odometer_km, fuel_station, receipt_path, notes, created_by)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
                )->execute([
                    $busId, $vendorId, $station, $fuelDate, $fuelType, $litres, $unitPrice, $totalCost,
                    $payMethod, $payRef, $paidAmt, $balDue, $payStatus,
                    $odo, $station, $receipt, $notes, current_user()['id'] ?? null,
                ]);
                $fid = (int)$pdo->lastInsertId();
                $alreadySynced = 0;
            }

            if ($syncExp && !$alreadySynced) {
                $catId = (int)($pdo->query("SELECT id FROM expense_categories WHERE slug='fuel' LIMIT 1")->fetchColumn() ?: 1);
                $expRef = 'FUL-' . date('ymd') . '-' . $fid;
                $em = in_array($payMethod, ['cash','bank','cheque','card'], true) ? $payMethod : 'bank';
                $pdo->prepare(
                    'INSERT INTO expenses (expense_ref, expense_date, category_id, bus_id, description, amount, payment_method, vendor, receipt_path, status, created_by, approved_by, is_demo)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,0)'
                )->execute([
                    $expRef, $fuelDate, $catId, $busId, "$fuelType — $litres L @ LKR " . format_money($unitPrice),
                    $totalCost, $em, $station, $receipt, 'approved', current_user()['id'] ?? null, current_user()['id'] ?? null,
                ]);
                $expId = (int)$pdo->lastInsertId();
                $payId = null;
                if ($payMethod === 'cash' && $paidAmt > 0) {
                    FinanceModel::recordCashTx('cash_expense', 'out', $paidAmt, $fuelDate, "Fuel: $litres L $fuelType ($station)", $busId, 'expenses', $expId);
                }
                if ($balDue > 0.009 || $payMethod === 'credit') {
                    $pdo->prepare(
                        'INSERT INTO supplier_payables (payable_ref, supplier_name, bus_id, vendor_id, source_module, source_id, original_amount, paid_amount, balance_amount, status, notes, created_by)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?)'
                    )->execute([
                        'PAY-' . $expRef, $station ?: 'Fuel Station', $busId, $vendorId, 'fuel_records', $fid,
                        $totalCost, $paidAmt, $balDue, $paidAmt > 0 ? 'partial' : 'open', "$fuelType $litres L", current_user()['id'] ?? null,
                    ]);
                    $payId = (int)$pdo->lastInsertId();
                }
                $pdo->prepare('UPDATE fuel_records SET synced_to_expenses=1, expense_id=?, payable_id=? WHERE id=?')
                    ->execute([$expId, $payId, $fid]);
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $ex;
        }
        audit_log($action === 'save' && !empty($_POST['record_id']) ? 'edit_fuel' : 'create_fuel', 'fuel_records', $fid, null, ['litres' => $litres, 'total' => $totalCost, 'station' => $station]);
        set_flash('success', 'Fuel record saved (Total: ' . format_money($totalCost, true) . ')' . ($syncExp && !$alreadySynced ? ' & synced to Expenses / Ledger.' : '.'));
        redirect('admin/maintenance/fuel.php');
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
}

$rows = $pdo->query(
    'SELECT f.*, b.bus_code, b.registration_no, o.operation_ref
     FROM fuel_records f
     INNER JOIN buses b ON b.id = f.bus_id
     LEFT JOIN daily_operations o ON o.id = f.operation_id
     ORDER BY f.fuel_date DESC, f.id DESC'
)->fetchAll();
$busTotals = array_map('normalize_bus_labels', $pdo->query('SELECT b.bus_code, b.registration_no, COALESCE(SUM(f.litres),0) AS litres, COALESCE(SUM(f.total_cost),0) AS cost FROM buses b LEFT JOIN fuel_records f ON f.bus_id = b.id GROUP BY b.id, b.bus_code, b.registration_no ORDER BY b.id ASC')->fetchAll());

require dirname(__DIR__) . '/includes/header.php';
?>
<div class="row g-3 mb-4">
    <?php foreach ($busTotals as $bt): ?>
        <div class="col-6 col-xl-3"><div class="kpi-card accent-amber"><div class="kpi-label"><?= e($bt['bus_code']) ?> Fuel</div><div class="kpi-value">LKR <?= e(format_money($bt['cost'])) ?></div><div class="small text-muted"><?= number_format((float)$bt['litres'], 2) ?> L total</div></div></div>
    <?php endforeach; ?>
</div>

<div class="d-flex justify-content-end gap-2 mb-3">
    <a href="<?= e(url('admin/finance/vendors.php?type=fuel_station')) ?>" class="btn btn-outline-dark btn-sm"><i class="fa-solid fa-store me-1"></i>Fuel Stations Ledger</a>
    <button class="btn btn-primary btn-sm fw-bold" id="btnNewFuel" data-bs-toggle="modal" data-bs-target="#fuelModal"><i class="fa-solid fa-plus me-1"></i>Add Fuel Entry</button>
</div>

<div class="erp-panel">
    <div class="erp-panel-header"><h6>Fuel Records</h6></div>
    <div class="table-responsive"><table class="table table-erp table-hover mb-0">
        <thead><tr><th>Date</th><th>Bus</th><th>Fuel / Qty</th><th>Station / Vendor</th><th>Payment</th><th class="text-end">Total / Balance</th><th>Receipt</th><th class="text-end">Actions</th></tr></thead>
        <tbody>
            <?php foreach ($rows as $r):
                $pSt = $r['payment_status'] ?? 'paid';
                $payload = array_merge($r, ['receipt_url' => $r['receipt_path'] ? url($r['receipt_path']) : '']);
            ?>
                <tr>
                    <td class="small text-nowrap">
                        <?= e(format_date($r['fuel_date'])) ?>
                        <?php if (!empty($r['operation_ref'])): ?>
                            <div><span class="badge bg-info-subtle text-dark" style="font-size:.64rem"><i class="fa-solid fa-rotate me-1"></i>Synced: <?= e($r['operation_ref']) ?></span></div>
                        <?php endif; ?>
                    </td>
                    <td class="small"><strong><?= e($r['bus_code']) ?></strong></td>
                    <td class="small"><div><?= e($r['fuel_type']) ?></div><span class="text-muted"><?= number_format((float)$r['litres'],2) ?> L @ <?= e(format_money($r['unit_price'])) ?></span></td>
                    <td class="small fw-semibold"><?= e($r['vendor_name'] ?: ($r['fuel_station'] ?: '—')) ?></td>
                    <td class="small">
                        <span class="badge bg-<?= $pSt==='paid'?'success':($pSt==='partial'?'warning text-dark':'danger') ?>"><?= e(strtoupper($pSt)) ?></span>
                        <div class="text-muted" style="font-size:.68rem"><?= e(strtoupper($r['payment_method'] ?? 'cash')) ?></div>
                    </td>
                    <td class="text-end tabular-nums">
                        <div class="fw-bold text-danger"><?= e(format_money($r['total_cost'])) ?></div>
                        <?php if ((float)($r['balance_due'] ?? 0) > 0): ?><div class="small text-warning fw-semibold" style="font-size:.7rem">Due: <?= e(format_money($r['balance_due'])) ?></div><?php endif; ?>
                    </td>
                    <td><?php if ($r['receipt_path']): ?><a href="<?= e(url($r['receipt_path'])) ?>" target="_blank" class="btn btn-sm btn-light border"><i class="fa-solid fa-paperclip"></i></a><?php endif; ?></td>
                    <td class="text-end text-nowrap">
                        <button type="button" class="btn btn-sm btn-outline-primary btn-fu-view" data-r='<?= e(json_encode($payload, JSON_HEX_APOS | JSON_HEX_QUOT)) ?>' title="View Details, Previous Balance &amp; Receipt"><i class="fa-solid fa-eye"></i></button>
                        <button type="button" class="btn btn-sm btn-outline-secondary btn-fu-edit" data-r='<?= e(json_encode($r, JSON_HEX_APOS | JSON_HEX_QUOT)) ?>' title="Edit"><i class="fa-solid fa-pen"></i></button>
                        <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="record_id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-outline-danger" title="Delete" data-confirm="Delete this fuel record?"><i class="fa-solid fa-trash"></i></button></form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="8" class="text-center py-4 text-muted">No fuel records yet.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>

<!-- Add / Edit Fuel Modal -->
<div class="modal fade" id="fuelModal" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-scrollable"><form method="post" enctype="multipart/form-data" class="modal-content" id="fuForm">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="record_id" id="fuId" value="">
    <div class="modal-header bg-light"><h5 class="modal-title fw-bold" id="fuTitle">Add Fuel Record</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-4"><label class="form-label small fw-bold">Bus *</label><select name="bus_id" id="fuBus" class="form-select"><?php foreach ($buses as $b): ?><option value="<?= (int)$b['id'] ?>"><?= e($b['bus_code'] . ' – ' . $b['registration_no']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-4"><label class="form-label small fw-bold">Fuel Date *</label><input type="date" name="fuel_date" id="fuDate" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
        <div class="col-md-4"><label class="form-label small fw-bold">Fuel Type</label><select name="fuel_type" id="fuType" class="form-select"><option>Auto Diesel</option><option>Super Diesel</option><option>Petrol 92</option><option>Petrol 95</option><option>Other</option></select></div>

        <div class="col-md-4"><label class="form-label small fw-bold">Litres *</label><input type="number" step="0.01" name="litres" id="fLitres" class="form-control" required></div>
        <div class="col-md-4"><label class="form-label small fw-bold">Unit Price (LKR) *</label><input type="text" name="unit_price" id="fPrice" class="form-control money-input" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Odometer (km)</label><input type="number" name="odometer_km" id="fuOdo" class="form-control"></div>
        <div class="col-12"><div class="p-2 bg-light rounded border text-end small">Total Cost: <strong class="text-primary fs-6" id="fTotal">LKR 0.00</strong></div></div>

        <div class="col-md-6">
            <label class="form-label small fw-bold">Fuel Station / Vendor</label>
            <div class="input-group">
                <select name="vendor_id" id="fuVendor" class="form-select vendor-sel">
                    <option value="">— Select Fuel Station —</option>
                    <?php foreach ($vendors as $v): ?><option value="<?= (int)$v['id'] ?>"><?= e($v['name'] . ' [' . (VendorModel::TYPES[$v['vendor_type']] ?? $v['vendor_type']) . ']') ?></option><?php endforeach; ?>
                </select>
                <button type="button" class="btn btn-warning fw-bold" data-bs-toggle="modal" data-bs-target="#qvModal"><i class="fa-solid fa-plus"></i> New</button>
            </div>
        </div>
        <div class="col-md-6"><div id="fuVendorHist" class="small p-2 border rounded bg-light h-100 text-muted">Select a fuel station to see previous balance &amp; fuel history.</div></div>

        <div class="col-md-4"><label class="form-label small fw-bold">Payment Type</label><select name="payment_method" id="fuPayM" class="form-select"><option value="cash">Cash</option><option value="bank">Bank Transfer</option><option value="cheque">Cheque</option><option value="credit">Credit / On Account</option><option value="card">Card</option></select></div>
        <div class="col-md-4"><label class="form-label small fw-bold">Paid Amount (LKR)</label><input type="text" name="paid_amount" id="fuPaid" class="form-control money-input" placeholder="Blank = full / 0 if credit"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Ref / Cheque No.</label><input type="text" name="payment_ref" id="fuPayRef" class="form-control"></div>

        <div class="col-md-6"><label class="form-label small fw-semibold">Manual Station Name (if unlisted)</label><input type="text" name="fuel_station" id="fuStation" class="form-control"></div>
        <div class="col-md-6"><label class="form-label small fw-bold">Receipt / Bill Photo</label><input type="file" name="receipt" class="form-control" accept=".jpg,.jpeg,.png,.webp,.pdf"></div>
        <div class="col-12"><label class="form-label small fw-semibold">Notes</label><input type="text" name="notes" id="fuNotes" class="form-control"></div>
        <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="sync_to_expenses" id="fuSync" value="1"><label class="form-check-label small fw-semibold" for="fuSync">Auto-sync to Expense Management / Cash Book / Supplier Payable Ledger</label></div></div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary fw-bold px-4" type="submit">Save Fuel</button></div>
</form></div></div>

<!-- Eye Icon View Details + Previous Balance + Fuel History + Receipt Modal -->
<div class="modal fade" id="fuViewModal" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header bg-light"><h5 class="modal-title fw-bold" id="fvTitle">Fuel Entry Details</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body" id="fvBody"></div>
</div></div></div>

<!-- Quick-Add Vendor Modal -->
<div class="modal fade" id="qvModal" tabindex="-1"><div class="modal-dialog modal-sm"><div class="modal-content">
    <div class="modal-header bg-warning bg-opacity-25"><h6 class="modal-title fw-bold">Quick-Add Fuel Station / Vendor</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-2">
        <div class="col-12"><label class="form-label small fw-bold">Station / Shop Name *</label><input type="text" id="qvName" class="form-control form-control-sm"></div>
        <div class="col-12"><label class="form-label small fw-bold">Category</label><select id="qvType" class="form-select form-select-sm"><?php foreach (VendorModel::TYPES as $tk => $tl): ?><option value="<?= e($tk) ?>" <?= $tk==='fuel_station'?'selected':'' ?>><?= e($tl) ?></option><?php endforeach; ?></select></div>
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

    function calcFuel() {
        const l = parseFloat(document.getElementById('fLitres')?.value || 0);
        const p = parseFloat(String(document.getElementById('fPrice')?.value || '0').replace(/,/g, '')) || 0;
        document.getElementById('fTotal').textContent = fm(l * p);
    }
    document.getElementById('fLitres')?.addEventListener('input', calcFuel);
    document.getElementById('fPrice')?.addEventListener('input', calcFuel);
    document.addEventListener('money:change', calcFuel);

    async function loadVendHist(vid, box) {
        if (!vid) { box.textContent = 'Select a fuel station to see previous balance & fuel history.'; return; }
        box.textContent = 'Loading history...';
        const d = await (await fetch(API + '?action=history&vendor_id=' + encodeURIComponent(vid), {credentials:'same-origin'})).json();
        if (!d.ok) { box.textContent = 'No history loaded.'; return; }
        box.innerHTML = '<strong>' + esc(d.vendor.name) + '</strong> — Prev Balance Due: <strong class="text-' + (d.outstanding_due>0?'danger':'success') + '">' + fm(d.outstanding_due) + '</strong><br>' +
            (d.history.slice(0,3).map(h => esc(h.dt||'—') + ' • ' + esc(h.kind) + ': ' + esc(h.title) + ' (' + fm(h.amount) + ')').join('<br>') || 'No prior purchases recorded.');
    }
    document.getElementById('fuVendor')?.addEventListener('change', function(){ loadVendHist(this.value, document.getElementById('fuVendorHist')); });

    document.getElementById('btnNewFuel')?.addEventListener('click', () => {
        document.getElementById('fuForm').reset(); document.getElementById('fuId').value = '';
        document.getElementById('fuTitle').textContent = 'Add Fuel Record';
        document.getElementById('fTotal').textContent = 'LKR 0.00';
        document.getElementById('fuVendorHist').textContent = 'Select a fuel station to see previous balance & fuel history.';
    });
    document.querySelectorAll('.btn-fu-edit').forEach(btn => btn.addEventListener('click', () => {
        const r = JSON.parse(btn.dataset.r);
        document.getElementById('fuId').value = r.id;
        document.getElementById('fuBus').value = r.bus_id;
        document.getElementById('fuDate').value = r.fuel_date;
        document.getElementById('fuType').value = r.fuel_type;
        document.getElementById('fLitres').value = r.litres;
        document.getElementById('fPrice').value = Number(r.unit_price||0).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
        document.getElementById('fuOdo').value = r.odometer_km || '';
        document.getElementById('fuVendor').value = r.vendor_id || '';
        document.getElementById('fuStation').value = r.fuel_station || '';
        document.getElementById('fuPayM').value = r.payment_method || 'cash';
        document.getElementById('fuPaid').value = Number(r.paid_amount||0).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
        document.getElementById('fuPayRef').value = r.payment_ref || '';
        document.getElementById('fuNotes').value = r.notes || '';
        document.getElementById('fuSync').checked = false;
        document.getElementById('fuTitle').textContent = 'Edit Fuel Record';
        calcFuel();
        if (r.vendor_id) loadVendHist(r.vendor_id, document.getElementById('fuVendorHist'));
        new bootstrap.Modal(document.getElementById('fuelModal')).show();
    }));

    document.querySelectorAll('.btn-fu-view').forEach(btn => btn.addEventListener('click', async () => {
        const r = JSON.parse(btn.dataset.r);
        document.getElementById('fvTitle').textContent = r.bus_code + ' — ' + r.fuel_type + ' (' + r.fuel_date + ')';
        document.getElementById('fvBody').innerHTML =
            '<div class="row g-2 small mb-3">' +
                '<div class="col-6"><strong>Station / Vendor:</strong> ' + esc(r.vendor_name || r.fuel_station || '—') + '</div>' +
                '<div class="col-6"><strong>Qty / Price:</strong> ' + r.litres + ' L @ ' + fm(r.unit_price) + '</div>' +
                '<div class="col-4"><strong>Total:</strong> <span class="text-danger fw-bold">' + fm(r.total_cost) + '</span></div>' +
                '<div class="col-4"><strong>Paid:</strong> <span class="text-success fw-bold">' + fm(r.paid_amount) + '</span></div>' +
                '<div class="col-4"><strong>Balance Due:</strong> <span class="text-warning fw-bold">' + fm(r.balance_due) + '</span></div>' +
                '<div class="col-12"><strong>Payment:</strong> ' + esc(String(r.payment_method||'cash').toUpperCase()) + ' (' + esc(String(r.payment_status||'paid').toUpperCase()) + ')</div>' +
            '</div>' +
            (r.receipt_url ? ('<div class="mb-3"><h6 class="small fw-bold text-primary">Receipt / Bill Photo</h6>' + (r.receipt_url.toLowerCase().endsWith('.pdf') ? '<a href="'+esc(r.receipt_url)+'" target="_blank" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-file-pdf me-1"></i>Open PDF</a>' : '<a href="'+esc(r.receipt_url)+'" target="_blank"><img src="'+esc(r.receipt_url)+'" style="max-width:100%;max-height:240px;border-radius:8px;border:1px solid #CBD5E1"></a>') + '</div>') : '') +
            '<div id="fvVendorBlock" class="small text-muted">Loading station previous balance &amp; history...</div>';
        new bootstrap.Modal(document.getElementById('fuViewModal')).show();
        if (r.vendor_id) {
            const d = await (await fetch(API + '?action=history&vendor_id=' + encodeURIComponent(r.vendor_id), {credentials:'same-origin'})).json();
            if (d.ok) {
                document.getElementById('fvVendorBlock').innerHTML =
                    '<h6 class="small fw-bold text-uppercase text-warning mt-2">Vendor Balance &amp; Purchase History (' + esc(d.vendor.name) + ')</h6>' +
                    '<div class="alert alert-light border py-2 mb-2">Total Credit: <strong>' + fm(d.total_credit) + '</strong> &bull; Paid: <strong class="text-success">' + fm(d.total_paid) + '</strong> &bull; Outstanding Balance: <strong class="text-danger">' + fm(d.outstanding_due) + '</strong></div>' +
                    '<table class="table table-sm table-bordered"><thead><tr><th>Date</th><th>Type</th><th>Item / Work</th><th class="text-end">Amount</th><th>Bill</th></tr></thead><tbody>' +
                    d.history.map(h => '<tr><td>'+esc(h.dt||'—')+'</td><td>'+esc(h.kind)+'</td><td>'+esc(h.title)+'</td><td class="text-end">'+fm(h.amount)+'</td><td>'+(h.file_url?'<a href="'+esc(h.file_url)+'" target="_blank">View</a>':'—')+'</td></tr>').join('') +
                    '</tbody></table>';
            }
        } else {
            document.getElementById('fvVendorBlock').textContent = 'No linked station/vendor profile on this entry.';
        }
    }));

    document.getElementById('qvSaveBtn')?.addEventListener('click', async () => {
        const name = document.getElementById('qvName').value.trim();
        if (!name) return alert('Enter station/vendor name.');
        const fd = new FormData(); fd.append('action','quick_add'); fd.append('csrf_token',CSRF);
        fd.append('name',name); fd.append('vendor_type',document.getElementById('qvType').value); fd.append('phone',document.getElementById('qvPhone').value.trim());
        const d = await (await fetch(API, {method:'POST',body:fd,credentials:'same-origin'})).json();
        if (!d.ok) return alert(d.error || 'Failed.');
        const sel = document.getElementById('fuVendor');
        if (!sel.querySelector('option[value="'+d.vendor.id+'"]')) {
            const opt = document.createElement('option'); opt.value = d.vendor.id; opt.textContent = d.vendor.name; sel.appendChild(opt);
        }
        sel.value = d.vendor.id;
        loadVendHist(d.vendor.id, document.getElementById('fuVendorHist'));
        bootstrap.Modal.getInstance(document.getElementById('qvModal'))?.hide();
    });
})();
</script>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
