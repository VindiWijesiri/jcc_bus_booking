<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('maintenance.manage');

$pageTitle = 'Tyre Management';
$buses = BusModel::allBuses(false);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    try {
        $cost = parse_money($_POST['cost'] ?? 0);
        $code = trim($_POST['tyre_code'] ?? '') ?: generate_ref('TYR');
        db()->prepare(
            'INSERT INTO tyre_records (tyre_code, bus_id, position, brand, serial_number, purchase_date, cost, installation_date, removal_date, mileage_km, condition_status, notes)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?)'
        )->execute([
            $code, (int)$_POST['bus_id'], trim($_POST['position']), trim($_POST['brand']),
            trim($_POST['serial_number'] ?? '') ?: null, trim($_POST['purchase_date'] ?? '') ?: null, $cost,
            trim($_POST['installation_date'] ?? '') ?: null, trim($_POST['removal_date'] ?? '') ?: null,
            (float)($_POST['mileage_km'] ?? 0), $_POST['condition_status'] ?? 'new', trim($_POST['notes'] ?? '') ?: null
        ]);
        audit_log('create_tyre', 'tyres', db()->lastInsertId(), null, ['code' => $code, 'cost' => $cost]);
        set_flash('success', "Tyre record $code added.");
        redirect('admin/maintenance/tyres.php');
    } catch (Throwable $e) { set_flash('danger', $e->getMessage()); }
}

$rows = db()->query('SELECT t.*, b.bus_code, b.registration_no FROM tyre_records t INNER JOIN buses b ON b.id = t.bus_id ORDER BY t.id DESC')->fetchAll();
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex justify-content-end mb-3"><button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#tyreModal"><i class="fa-solid fa-plus me-1"></i>Add Tyre Record</button></div>
<div class="erp-panel">
    <div class="erp-panel-header"><h6>Fleet Tyre Registry</h6></div>
    <div class="table-responsive"><table class="table table-erp table-hover mb-0">
        <thead><tr><th>Tyre ID</th><th>Bus</th><th>Position</th><th>Brand / Serial</th><th>Installed</th><th>Mileage (km)</th><th class="text-end">Cost (LKR)</th><th>Condition</th></tr></thead>
        <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td class="fw-bold"><?= e($r['tyre_code']) ?></td>
                    <td><?= e($r['bus_code']) ?> <span class="small text-muted">(<?= e($r['registration_no']) ?>)</span></td>
                    <td><?= e($r['position']) ?></td>
                    <td><?= e($r['brand']) ?> <span class="small text-muted"><?= e($r['serial_number'] ?: '') ?></span></td>
                    <td><?= e(format_date($r['installation_date'])) ?></td>
                    <td class="tabular-nums"><?= number_format((float)$r['mileage_km'], 0) ?></td>
                    <td class="text-end tabular-nums"><?= e(format_money($r['cost'])) ?></td>
                    <td><span class="badge bg-<?= in_array($r['condition_status'],['new','good'],true)?'success':($r['condition_status']==='fair'?'info':'warning text-dark') ?>"><?= e(strtoupper($r['condition_status'])) ?></span></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="8" class="text-center py-4 text-muted">No tyre records entered yet.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>
<div class="modal fade" id="tyreModal" tabindex="-1"><div class="modal-dialog modal-lg"><form method="post" class="modal-content">
    <?= csrf_field() ?>
    <div class="modal-header"><h5 class="modal-title fw-bold">Add Tyre Record</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-4"><label class="form-label small fw-semibold">Tyre ID</label><input type="text" name="tyre_code" class="form-control" placeholder="Auto if blank"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Bus *</label><select name="bus_id" class="form-select"><?php foreach ($buses as $b): ?><option value="<?= (int)$b['id'] ?>"><?= e($b['bus_code'] . ' – ' . $b['registration_no']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Position *</label><input type="text" name="position" class="form-control" placeholder="e.g. Front Left" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Brand *</label><input type="text" name="brand" class="form-control" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Serial No.</label><input type="text" name="serial_number" class="form-control"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Cost (LKR) *</label><input type="text" name="cost" class="form-control money-input" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Purchase Date</label><input type="date" name="purchase_date" class="form-control" value="<?= date('Y-m-d') ?>"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Install Date</label><input type="date" name="installation_date" class="form-control" value="<?= date('Y-m-d') ?>"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Condition</label><select name="condition_status" class="form-select"><option value="new">New</option><option value="good">Good</option><option value="fair">Fair</option><option value="worn">Worn</option><option value="replaced">Replaced</option></select></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Mileage (km)</label><input type="number" name="mileage_km" class="form-control" value="0"></div>
        <div class="col-md-8"><label class="form-label small fw-semibold">Notes</label><input type="text" name="notes" class="form-control"></div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary fw-bold" type="submit">Save Tyre</button></div>
</form></div></div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
