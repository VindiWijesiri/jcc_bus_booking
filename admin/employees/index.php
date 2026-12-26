<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('employees.view');

$pageTitle = 'Staff Management';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && has_permission('employees.manage')) {
    require_csrf();
    try {
        $photo = handle_upload('photo', 'staff', ['jpg','jpeg','png','webp']);
        $code = trim($_POST['employee_code'] ?? '') ?: generate_ref('EMP');
        $salary = parse_money($_POST['basic_salary'] ?? 0);
        db()->prepare(
            'INSERT INTO staff (employee_code, full_name, nic, address, phone, email, position, staff_type, joining_date, basic_salary, licence_number, licence_expiry, employment_status, photo_path, is_demo)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,0)'
        )->execute([
            $code, trim($_POST['full_name'] ?? ''), trim($_POST['nic'] ?? '') ?: null, trim($_POST['address'] ?? '') ?: null,
            trim($_POST['phone'] ?? ''), trim($_POST['email'] ?? '') ?: null, trim($_POST['position'] ?? ''),
            $_POST['staff_type'] ?? 'operational_staff', trim($_POST['joining_date'] ?? '') ?: null, $salary,
            trim($_POST['licence_number'] ?? '') ?: null, trim($_POST['licence_expiry'] ?? '') ?: null,
            $_POST['employment_status'] ?? 'active', $photo
        ]);
        audit_log('create_staff', 'staff', db()->lastInsertId(), null, ['code' => $code, 'name' => $_POST['full_name'] ?? '']);
        set_flash('success', 'Staff member added successfully.');
        redirect('admin/employees/index.php');
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
}

$staff = db()->query('SELECT * FROM staff ORDER BY employment_status ASC, full_name ASC')->fetchAll();
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex justify-content-end mb-3">
    <?php if (has_permission('employees.manage')): ?>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#staffModal"><i class="fa-solid fa-user-plus me-1"></i>Add Staff Member</button>
    <?php endif; ?>
</div>
<div class="erp-panel">
    <div class="erp-panel-header"><h6>Employee Directory (<?= count($staff) ?>)</h6></div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0">
            <thead><tr><th>Employee</th><th>Type / Position</th><th>Contact</th><th>NIC / Licence</th><th class="text-end">Basic Salary</th><th>Status</th></tr></thead>
            <tbody>
                <?php foreach ($staff as $s): ?>
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <?php if ($s['photo_path'] && is_file(ROOT_PATH . '/' . $s['photo_path'])): ?>
                                    <img src="<?= e(url($s['photo_path'])) ?>" class="rounded-circle object-fit-cover" style="width:36px;height:36px">
                                <?php else: ?>
                                    <div class="rounded-circle bg-primary-subtle text-primary fw-bold d-flex align-items-center justify-content-center" style="width:36px;height:36px"><?= e(strtoupper(substr($s['full_name'],0,1))) ?></div>
                                <?php endif; ?>
                                <div>
                                    <div class="fw-bold"><?= e($s['full_name']) ?> <?php if ($s['is_demo']): ?><span class="badge bg-warning text-dark">DEMO</span><?php endif; ?></div>
                                    <div class="small text-muted"><?= e($s['employee_code']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td><div><?= e($s['position']) ?></div><span class="badge bg-light text-dark border small"><?= e(ucwords(str_replace('_',' ',$s['staff_type']))) ?></span></td>
                        <td class="small"><div><?= e($s['phone']) ?></div><div class="text-muted"><?= e($s['email'] ?: '') ?></div></td>
                        <td class="small"><div>NIC: <?= e($s['nic'] ?: '—') ?></div><?php if ($s['licence_number']): ?><div>Lic: <?= e($s['licence_number']) ?> (<?= e(format_date($s['licence_expiry'])) ?>)</div><?php endif; ?></td>
                        <td class="text-end tabular-nums fw-semibold">LKR <?= e(format_money($s['basic_salary'])) ?></td>
                        <td><span class="badge bg-<?= $s['employment_status']==='active'?'success':'secondary' ?>"><?= e(strtoupper($s['employment_status'])) ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="staffModal" tabindex="-1"><div class="modal-dialog modal-lg"><form method="post" enctype="multipart/form-data" class="modal-content">
    <?= csrf_field() ?>
    <div class="modal-header bg-light"><h5 class="modal-title fw-bold">Add Staff Member</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-md-4"><label class="form-label small fw-semibold">Employee ID</label><input type="text" name="employee_code" class="form-control" placeholder="Auto if blank"></div>
        <div class="col-md-8"><label class="form-label small fw-semibold">Full Name *</label><input type="text" name="full_name" class="form-control" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Staff Type *</label>
            <select name="staff_type" class="form-select">
                <option value="driver">Driver</option><option value="conductor">Conductor</option><option value="mechanic">Mechanic</option>
                <option value="operational_staff">Operational Staff</option><option value="customer_support">Customer Support</option>
                <option value="accountant">Accountant</option><option value="manager">Manager</option><option value="admin">Admin</option><option value="super_admin">Super Admin</option>
            </select>
        </div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Position *</label><input type="text" name="position" class="form-control" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Basic Salary (LKR)</label><input type="text" name="basic_salary" class="form-control money-input" value="0"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Phone *</label><input type="tel" name="phone" class="form-control" required></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Email</label><input type="email" name="email" class="form-control"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">NIC</label><input type="text" name="nic" class="form-control"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Joining Date</label><input type="date" name="joining_date" class="form-control" value="<?= date('Y-m-d') ?>"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Licence No.</label><input type="text" name="licence_number" class="form-control"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Licence Expiry</label><input type="date" name="licence_expiry" class="form-control"></div>
        <div class="col-md-8"><label class="form-label small fw-semibold">Address</label><input type="text" name="address" class="form-control"></div>
        <div class="col-md-4"><label class="form-label small fw-semibold">Photo</label><input type="file" name="photo" class="form-control" accept=".jpg,.jpeg,.png,.webp"></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary fw-bold">Save Staff</button></div>
</form></div></div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
