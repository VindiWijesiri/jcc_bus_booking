<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('maintenance.manage');

$pageTitle = 'Garage & Repairs';
$buses = BusModel::allBuses(false);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    try {
        $cost = parse_money($_POST['cost'] ?? 0);
        $invoicePath = handle_upload('invoice', 'receipts');
        db()->prepare(
            'INSERT INTO maintenance_records (bus_id, repair_date, repair_type, description, garage_name, mechanic_name, cost, invoice_no, invoice_path, next_service_date, odometer_km, status, created_by)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)'
        )->execute([
            (int)$_POST['bus_id'], trim($_POST['repair_date'] ?? date('Y-m-d')), trim($_POST['repair_type']),
            trim($_POST['description']), trim($_POST['garage_name'] ?? '') ?: null, trim($_POST['mechanic_name'] ?? '') ?: null,
            $cost, trim($_POST['invoice_no'] ?? '') ?: null, $invoicePath, trim($_POST['next_service_date'] ?? '') ?: null,
            $_POST['odometer_km'] !== '' ? (float)$_POST['odometer_km'] : null, $_POST['status'] ?? 'completed', current_user()['id']
        ]);
        audit_log('create_maintenance', 'maintenance', db()->lastInsertId(), null, ['bus_id' => $_POST['bus_id'], 'cost' => $cost]);
        set_flash('success', 'Maintenance record saved.');
        redirect('admin/maintenance/garage.php');
    } catch (Throwable $e) { set_flash('danger', $e->getMessage()); }
}

$rows = db()->query('SELECT m.*, b.bus_code, b.registration_no FROM maintenance_records m INNER JOIN buses b ON b.id = m.bus_id ORDER BY m.repair_date DESC, m.id DESC')->fetchAll();
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex justify-content-end mb-3"><button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#maintModal"><i class="fa-solid fa-plus me-1"></i>Log Repair / Service</button></div>
<div class="erp-panel">
    <div class="erp-panel-header"><h6>Maintenance History</h6></div>
    <div class="table-responsive"><table class="table table-erp table-hover mb-0">
        <thead><tr><th>Date</th><th>Bus</th><th>Repair Type</th><th>Garage / Mechanic</th><th>Next Service</th><th class="text-end">Cost (LKR)</th><th>Status</th><th>Inv.</th></tr></thead>
        <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td><?= e(format_date($r['repair_date'])) ?></td>
                    <td><strong><?= e($r['bus_code']) ?></strong> <div class="small text-muted"><?= e($r['registration_no']) ?></div></td>
                    <td><div class="fw-semibold"><?= e($r['repair_type']) ?></div><div class="small text-muted"><?= e($r['description']) ?></div></td>
                    <td class="small"><?= e($r['garage_name'] ?: '—') ?><br><?= e($r['mechanic_name'] ?: '') ?></td>
                    <td><?= e(format_date($r['next_service_date'])) ?></td>
                    <td class="text-end tabular-nums fw-bold text-danger"><?= e(format_money($r['cost'])) ?></td>
                    <td><span class="badge bg-<?= $r['status']==='completed'?'success':'warning text-dark' ?>"><?= e(strtoupper($r['status'])) ?></span></td>
                    <td><?php if ($r['invoice_path']): ?><a href="<?= e(url($r['invoice_path'])) ?>" target="_blank" class="btn btn-sm btn-light border"><i class="fa-solid fa-paperclip"></i></a><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="8" class="text-center py-4 text-muted">No maintenance records logged yet.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>
<div class="modal fade" id="maintModal" tabindex="-1"><div class="modal-dialog modal-lg"><form method="post" enctype="multipart/form-data" class="modal-content">
    <?= csrf_field() ?>
    <div class="modal-header"><h5 class="modal-title fw-bold">Log Garage / Repair Record</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-4"><label class="form-label small fw-semibold">Bus *</label><select name="bus_id" class="form-select"><?php foreach ($buses as $b): ?><option value="<?= (int)$b['id'] ?>"><?= e($b['bus_code'] . ' – ' . $b['registration_no']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Repair Date *</label><input type="date" name="repair_date" class="form-control" value="<?= date('Y-m-d') ?>" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Repair Type *</label><input type="text" name="repair_type" class="form-control" placeholder="e.g. Engine Service, Brake" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Garage</label><input type="text" name="garage_name" class="form-control"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Mechanic</label><input type="text" name="mechanic_name" class="form-control"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Cost (LKR) *</label><input type="text" name="cost" class="form-control money-input" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Invoice No.</label><input type="text" name="invoice_no" class="form-control"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Odometer (km)</label><input type="number" name="odometer_km" class="form-control"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Next Service Date</label><input type="date" name="next_service_date" class="form-control"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Status</label><select name="status" class="form-select"><option value="completed">Completed</option><option value="in_progress">In Progress</option><option value="scheduled">Scheduled</option></select></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Invoice File</label><input type="file" name="invoice" class="form-control" accept=".jpg,.jpeg,.png,.pdf"></div>
        <div class="col-12"><label class="form-label small fw-semibold">Description *</label><textarea name="description" class="form-control" rows="2" required></textarea></div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary fw-bold" type="submit">Save Record</button></div>
</form></div></div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
