<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('buses.view');

$pageTitle = 'Driver & Conductor Assignments';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && has_permission('buses.manage')) {
    require_csrf();
    $busId = (int)$_POST['bus_id'];
    $driverId = !empty($_POST['driver_id']) ? (int)$_POST['driver_id'] : null;
    $condId = !empty($_POST['conductor_id']) ? (int)$_POST['conductor_id'] : null;
    db()->prepare('UPDATE buses SET default_driver_id=?, default_conductor_id=? WHERE id=?')->execute([$driverId, $condId, $busId]);
    audit_log('assign_crew', 'buses', $busId, null, ['driver_id' => $driverId, 'conductor_id' => $condId]);
    set_flash('success', 'Crew assignment updated.');
    redirect('admin/buses/crew.php');
}

$buses = BusModel::allBuses(false);
$drivers = db()->query("SELECT id, full_name, phone, ntc_number, licence_expiry FROM staff WHERE staff_type='driver' ORDER BY full_name")->fetchAll();
$conductors = db()->query("SELECT id, full_name, phone, ntc_number, conductor_licence_expiry, licence_expiry FROM staff WHERE staff_type='conductor' ORDER BY full_name")->fetchAll();
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex justify-content-end mb-3">
    <a href="<?= e(url('admin/employees/index.php')) ?>" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-id-card me-1"></i>Manage Staff Photos, NTC, EPF/ETF &amp; Licences</a>
</div>
<div class="erp-panel mb-4">
    <div class="erp-panel-header"><h6>Default Bus Crew Assignments</h6></div>
    <div class="table-responsive">
        <table class="table table-erp mb-0">
            <thead><tr><th>Bus</th><th>Assigned Driver</th><th>Assigned Conductor</th><th>Save</th></tr></thead>
            <tbody>
                <?php foreach ($buses as $b): ?>
                    <tr>
                        <td><div class="fw-bold"><?= e($b['service_name']) ?></div><div class="small text-muted"><?= e($b['registration_no']) ?></div></td>
                        <td colspan="3">
                            <form method="post" class="row g-2 align-items-center">
                                <?= csrf_field() ?><input type="hidden" name="bus_id" value="<?= (int)$b['id'] ?>">
                                <div class="col-md-5"><select name="driver_id" class="form-select form-select-sm"><option value="">— Unassigned —</option><?php foreach ($drivers as $d): ?><option value="<?= (int)$d['id'] ?>" <?= (int)$b['default_driver_id']===(int)$d['id']?'selected':'' ?>><?= e($d['full_name']) ?></option><?php endforeach; ?></select></div>
                                <div class="col-md-5"><select name="conductor_id" class="form-select form-select-sm"><option value="">— Unassigned —</option><?php foreach ($conductors as $c): ?><option value="<?= (int)$c['id'] ?>" <?= (int)$b['default_conductor_id']===(int)$c['id']?'selected':'' ?>><?= e($c['full_name']) ?></option><?php endforeach; ?></select></div>
                                <div class="col-md-2"><?php if (has_permission('buses.manage')): ?><button class="btn btn-sm btn-primary w-100">Save</button><?php endif; ?></div>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
