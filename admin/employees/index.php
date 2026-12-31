<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('employees.view');

$pageTitle = 'Staff Management';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && has_permission('employees.manage')) {
    require_csrf();
    $action = $_POST['action'] ?? 'create';
    try {
        if ($action === 'delete' && !empty($_POST['staff_id'])) {
            $sid = (int)$_POST['staff_id'];
            $curStmt = db()->prepare('SELECT * FROM staff WHERE id=? LIMIT 1');
            $curStmt->execute([$sid]);
            $cur = $curStmt->fetch();
            if ($cur) {
                $depCnt = (int)db()->query("SELECT COUNT(*) FROM salaries WHERE staff_id=$sid")->fetchColumn()
                    + (int)db()->query("SELECT COUNT(*) FROM staff_advances WHERE staff_id=$sid")->fetchColumn()
                    + (int)db()->query("SELECT COUNT(*) FROM daily_operations WHERE driver_id=$sid OR conductor_id=$sid")->fetchColumn();
                if ($depCnt > 0) {
                    db()->prepare("UPDATE staff SET employment_status='resigned' WHERE id=?")->execute([$sid]);
                    audit_log('archive_staff', 'staff', $sid, ['status' => $cur['employment_status']], ['status' => 'resigned']);
                    set_flash('warning', "'{$cur['full_name']}' has linked payroll/trip history — marked as RESIGNED instead of permanent delete.");
                } else {
                    db()->prepare('DELETE FROM staff WHERE id=?')->execute([$sid]);
                    audit_log('delete_staff', 'staff', $sid, $cur, null);
                    set_flash('success', "Staff member '{$cur['full_name']}' deleted.");
                }
            }
            redirect('admin/employees/index.php');
        }
        $photo        = handle_upload('photo', 'staff', ['jpg','jpeg','png','webp']);
        $drvLicPhoto  = handle_upload('driver_license_photo', 'staff', ['jpg','jpeg','png','webp','pdf']);
        $condLicPhoto = handle_upload('conductor_license_photo', 'staff', ['jpg','jpeg','png','webp','pdf']);

        $fullName     = trim($_POST['full_name'] ?? '');
        if ($fullName === '') {
            throw new RuntimeException('Full name is required.');
        }
        $salary       = parse_money($_POST['basic_salary'] ?? 0);
        $rawSalMethod = (string)($_POST['salary_method'] ?? 'monthly');
        $salaryMethod = in_array($rawSalMethod, ['monthly','daily'], true) ? $rawSalMethod : 'monthly';
        $nic          = trim($_POST['nic'] ?? '') ?: null;
        $address      = trim($_POST['address'] ?? '') ?: null;
        $phone        = trim($_POST['phone'] ?? '');
        $email        = trim($_POST['email'] ?? '') ?: null;
        $position     = trim($_POST['position'] ?? '');
        $staffType    = $_POST['staff_type'] ?? 'operational_staff';
        $joiningDate  = trim($_POST['joining_date'] ?? '') ?: null;
        $licNumber    = trim($_POST['licence_number'] ?? '') ?: null;
        $licExpiry    = trim($_POST['licence_expiry'] ?? '') ?: null;
        $condLicExp   = trim($_POST['conductor_licence_expiry'] ?? '') ?: null;
        $ntcNumber    = trim($_POST['ntc_number'] ?? '') ?: null;
        $epfNumber    = trim($_POST['epf_number'] ?? '') ?: null;
        $etfNumber    = trim($_POST['etf_number'] ?? '') ?: null;
        $rawEmpStatus = (string)($_POST['employment_status'] ?? 'active');
        $empStatus    = in_array($rawEmpStatus, ['active','on_leave','suspended','resigned'], true) ? $rawEmpStatus : 'active';

        if ($action === 'update' && !empty($_POST['staff_id'])) {
            $sid = (int)$_POST['staff_id'];
            $curStmt = db()->prepare('SELECT * FROM staff WHERE id = ? LIMIT 1');
            $curStmt->execute([$sid]);
            $cur = $curStmt->fetch();
            if (!$cur) {
                throw new RuntimeException('Staff member not found.');
            }
            $finalPhoto   = $photo ?: $cur['photo_path'];
            $finalDrvLic  = $drvLicPhoto ?: ($cur['driver_license_photo'] ?? null);
            $finalCondLic = $condLicPhoto ?: ($cur['conductor_license_photo'] ?? null);

            db()->prepare(
                'UPDATE staff SET full_name=?, nic=?, address=?, phone=?, email=?, position=?, staff_type=?,
                 joining_date=?, basic_salary=?, salary_method=?, licence_number=?, licence_expiry=?,
                 conductor_licence_expiry=?, ntc_number=?, epf_number=?, etf_number=?, employment_status=?,
                 photo_path=?, driver_license_photo=?, conductor_license_photo=?
                 WHERE id=?'
            )->execute([
                $fullName, $nic, $address, $phone, $email, $position, $staffType,
                $joiningDate, $salary, $salaryMethod, $licNumber, $licExpiry,
                $condLicExp, $ntcNumber, $epfNumber, $etfNumber, $empStatus,
                $finalPhoto, $finalDrvLic, $finalCondLic, $sid,
            ]);
            audit_log('update_staff', 'staff', $sid, null, ['name' => $fullName, 'ntc' => $ntcNumber, 'salary_method' => $salaryMethod]);
            try { DocumentHub::syncToDocumentsTable(db(), current_user()['id'] ?? null); } catch (Throwable $e) {}
            set_flash('success', "Staff member '$fullName' updated successfully.");
            redirect('admin/employees/index.php');
        }

        $code = trim($_POST['employee_code'] ?? '') ?: generate_ref('EMP');
        db()->prepare(
            'INSERT INTO staff
             (employee_code, full_name, nic, address, phone, email, position, staff_type,
              joining_date, basic_salary, salary_method, licence_number, licence_expiry,
              conductor_licence_expiry, ntc_number, epf_number, etf_number, employment_status,
              photo_path, driver_license_photo, conductor_license_photo, is_demo)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,0)'
        )->execute([
            $code, $fullName, $nic, $address, $phone, $email, $position, $staffType,
            $joiningDate, $salary, $salaryMethod, $licNumber, $licExpiry,
            $condLicExp, $ntcNumber, $epfNumber, $etfNumber, $empStatus,
            $photo, $drvLicPhoto, $condLicPhoto,
        ]);
        audit_log('create_staff', 'staff', db()->lastInsertId(), null, ['code' => $code, 'name' => $fullName, 'ntc' => $ntcNumber]);
        try { DocumentHub::syncToDocumentsTable(db(), current_user()['id'] ?? null); } catch (Throwable $e) {}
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
        <button class="btn btn-primary btn-sm fw-bold" data-bs-toggle="modal" data-bs-target="#staffModal" id="btnAddStaff"><i class="fa-solid fa-user-plus me-1"></i>Add Staff Member</button>
    <?php endif; ?>
</div>
<div class="erp-panel">
    <div class="erp-panel-header"><h6>Employee Directory (<?= count($staff) ?>)</h6></div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0">
            <thead>
                <tr>
                    <th>Employee</th>
                    <th>Type / Position</th>
                    <th>Contact / Address</th>
                    <th>NIC / NTC / EPF / ETF</th>
                    <th>Licence &amp; Expiry</th>
                    <th>Documents</th>
                    <th class="text-end">Salary</th>
                    <th>Status</th>
                    <?php if (has_permission('employees.manage')): ?><th class="text-end">Edit</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($staff as $s):
                    $drvExpBadge = $s['licence_expiry'] ? doc_expiry_status($s['licence_expiry']) : null;
                    $condExpBadge = !empty($s['conductor_licence_expiry']) ? doc_expiry_status($s['conductor_licence_expiry']) : null;
                    $editData = [
                        'id'                       => (int)$s['id'],
                        'employee_code'            => $s['employee_code'],
                        'full_name'                => $s['full_name'],
                        'staff_type'               => $s['staff_type'],
                        'position'                 => $s['position'],
                        'basic_salary'             => (float)$s['basic_salary'],
                        'salary_method'            => $s['salary_method'] ?? 'monthly',
                        'phone'                    => $s['phone'],
                        'email'                    => $s['email'] ?? '',
                        'nic'                      => $s['nic'] ?? '',
                        'address'                  => $s['address'] ?? '',
                        'joining_date'             => $s['joining_date'] ?? '',
                        'licence_number'           => $s['licence_number'] ?? '',
                        'licence_expiry'           => $s['licence_expiry'] ?? '',
                        'conductor_licence_expiry' => $s['conductor_licence_expiry'] ?? '',
                        'ntc_number'               => $s['ntc_number'] ?? '',
                        'epf_number'               => $s['epf_number'] ?? '',
                        'etf_number'               => $s['etf_number'] ?? '',
                        'employment_status'        => $s['employment_status'],
                    ];
                ?>
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <?php if ($s['photo_path'] && is_file(ROOT_PATH . '/' . $s['photo_path'])): ?>
                                    <a href="<?= e(url($s['photo_path'])) ?>" target="_blank"><img src="<?= e(url($s['photo_path'])) ?>" class="rounded-circle object-fit-cover border" style="width:38px;height:38px"></a>
                                <?php else: ?>
                                    <div class="rounded-circle bg-primary-subtle text-primary fw-bold d-flex align-items-center justify-content-center" style="width:38px;height:38px"><?= e(strtoupper(substr($s['full_name'],0,1))) ?></div>
                                <?php endif; ?>
                                <div>
                                    <div class="fw-bold"><?= e($s['full_name']) ?> <?php if ($s['is_demo']): ?><span class="badge bg-warning text-dark">DEMO</span><?php endif; ?></div>
                                    <div class="small text-muted"><?= e($s['employee_code']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td><div><?= e($s['position']) ?></div><span class="badge bg-light text-dark border small"><?= e(ucwords(str_replace('_',' ',$s['staff_type']))) ?></span></td>
                        <td class="small">
                            <div><?= e($s['phone']) ?></div>
                            <?php if ($s['email']): ?><div class="text-muted"><?= e($s['email']) ?></div><?php endif; ?>
                            <?php if ($s['address']): ?><div class="text-muted text-truncate" style="max-width:170px" title="<?= e($s['address']) ?>"><i class="fa-solid fa-location-dot me-1"></i><?= e($s['address']) ?></div><?php endif; ?>
                        </td>
                        <td class="small">
                            <div><strong>NIC:</strong> <?= e($s['nic'] ?: '—') ?></div>
                            <?php if (!empty($s['ntc_number'])): ?><div><strong>NTC:</strong> <?= e($s['ntc_number']) ?></div><?php endif; ?>
                            <?php if (!empty($s['epf_number'])): ?><div><strong>EPF:</strong> <?= e($s['epf_number']) ?></div><?php endif; ?>
                            <?php if (!empty($s['etf_number'])): ?><div><strong>ETF:</strong> <?= e($s['etf_number']) ?></div><?php endif; ?>
                        </td>
                        <td class="small">
                            <?php if ($s['licence_number'] || $s['licence_expiry']): ?>
                                <div><strong>Drv:</strong> <?= e($s['licence_number'] ?: '—') ?></div>
                                <?php if ($drvExpBadge): ?><span class="badge bg-<?= $drvExpBadge['class'] ?>" style="font-size:.66rem">Exp: <?= e(format_date($s['licence_expiry'])) ?> (<?= e($drvExpBadge['label']) ?>)</span><?php endif; ?>
                            <?php endif; ?>
                            <?php if ($condExpBadge): ?>
                                <div class="mt-1"><strong>Cond:</strong> <span class="badge bg-<?= $condExpBadge['class'] ?>" style="font-size:.66rem">Exp: <?= e(format_date($s['conductor_licence_expiry'])) ?> (<?= e($condExpBadge['label']) ?>)</span></div>
                            <?php endif; ?>
                            <?php if (!$s['licence_number'] && !$s['licence_expiry'] && !$condExpBadge): ?>—<?php endif; ?>
                        </td>
                        <td class="text-nowrap small">
                            <?php if ($s['photo_path']): ?><a href="<?= e(url($s['photo_path'])) ?>" target="_blank" class="badge bg-light text-dark border text-decoration-none me-1" title="Staff Photo"><i class="fa-solid fa-user"></i> Photo</a><?php endif; ?>
                            <?php if (!empty($s['driver_license_photo'])): ?><a href="<?= e(url($s['driver_license_photo'])) ?>" target="_blank" class="badge bg-primary-subtle text-primary border text-decoration-none me-1" title="Driver License Photo"><i class="fa-solid fa-id-card"></i> Drv Lic</a><?php endif; ?>
                            <?php if (!empty($s['conductor_license_photo'])): ?><a href="<?= e(url($s['conductor_license_photo'])) ?>" target="_blank" class="badge bg-warning-subtle text-dark border text-decoration-none" title="Conductor License Photo"><i class="fa-solid fa-id-badge"></i> Cond Lic</a><?php endif; ?>
                        </td>
                        <td class="text-end tabular-nums">
                            <div class="fw-semibold">LKR <?= e(format_money($s['basic_salary'])) ?></div>
                            <span class="badge bg-<?= ($s['salary_method']??'monthly')==='daily'?'info text-dark':'secondary' ?>" style="font-size:.66rem"><?= e(strtoupper($s['salary_method'] ?? 'monthly')) ?></span>
                        </td>
                        <td><span class="badge bg-<?= $s['employment_status']==='active'?'success':'secondary' ?>"><?= e(strtoupper($s['employment_status'])) ?></span></td>
                        <?php if (has_permission('employees.manage')): ?>
                            <td class="text-end text-nowrap">
                                <button type="button" class="btn btn-sm btn-outline-primary btn-edit-staff" data-staff='<?= e(json_encode($editData, JSON_HEX_APOS | JSON_HEX_QUOT)) ?>' title="Edit Staff"><i class="fa-solid fa-pen"></i></button>
                                <form method="post" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="staff_id" value="<?= (int)$s['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Remove / Delete Staff" data-confirm="Remove staff member <?= e($s['full_name']) ?>?"><i class="fa-solid fa-trash"></i></button>
                                </form>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add / Edit Staff Modal -->
<div class="modal fade" id="staffModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <form method="post" enctype="multipart/form-data" class="modal-content" id="staffForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" id="sfAction" value="create">
            <input type="hidden" name="staff_id" id="sfId" value="">
            <div class="modal-header bg-light">
                <h5 class="modal-title fw-bold" id="sfTitle">Add Staff Member</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body row g-3">
                <div class="col-md-3"><label class="form-label small fw-semibold">Employee ID</label><input type="text" name="employee_code" id="sfCode" class="form-control" placeholder="Auto if blank"></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Full Name *</label><input type="text" name="full_name" id="sfName" class="form-control" required></div>
                <div class="col-md-3"><label class="form-label small fw-semibold">Status</label>
                    <select name="employment_status" id="sfStatus" class="form-select">
                        <option value="active">Active</option><option value="on_leave">On Leave</option><option value="suspended">Suspended</option><option value="resigned">Resigned</option>
                    </select>
                </div>

                <div class="col-md-3"><label class="form-label small fw-semibold">Staff Type *</label>
                    <select name="staff_type" id="sfType" class="form-select">
                        <option value="driver">Driver</option><option value="conductor">Conductor</option><option value="mechanic">Mechanic</option>
                        <option value="operational_staff">Operational Staff</option><option value="customer_support">Customer Support</option>
                        <option value="accountant">Accountant</option><option value="manager">Manager</option><option value="admin">Admin</option><option value="super_admin">Super Admin</option>
                    </select>
                </div>
                <div class="col-md-3"><label class="form-label small fw-semibold">Position *</label><input type="text" name="position" id="sfPos" class="form-control" required></div>
                <div class="col-md-3"><label class="form-label small fw-semibold">Basic Salary (LKR)</label><input type="text" name="basic_salary" id="sfSal" class="form-control money-input" value="0"></div>
                <div class="col-md-3"><label class="form-label small fw-semibold">Salary Method *</label>
                    <select name="salary_method" id="sfSalMethod" class="form-select fw-semibold">
                        <option value="monthly">Monthly Salary</option>
                        <option value="daily">Daily Salary</option>
                    </select>
                </div>

                <div class="col-md-3"><label class="form-label small fw-semibold">Phone *</label><input type="tel" name="phone" id="sfPhone" class="form-control" required></div>
                <div class="col-md-3"><label class="form-label small fw-semibold">Email</label><input type="email" name="email" id="sfEmail" class="form-control"></div>
                <div class="col-md-3"><label class="form-label small fw-semibold">NIC</label><input type="text" name="nic" id="sfNic" class="form-control"></div>
                <div class="col-md-3"><label class="form-label small fw-semibold">Joining Date</label><input type="date" name="joining_date" id="sfJoin" class="form-control" value="<?= date('Y-m-d') ?>"></div>

                <div class="col-12"><label class="form-label small fw-semibold">Address</label><input type="text" name="address" id="sfAddr" class="form-control" placeholder="Full residential address"></div>

                <div class="col-12"><hr class="my-1"><div class="small fw-bold text-primary text-uppercase"><i class="fa-solid fa-id-card me-1"></i>NTC, EPF/ETF &amp; Licence Details</div></div>
                <div class="col-md-4"><label class="form-label small fw-semibold">NTC Number</label><input type="text" name="ntc_number" id="sfNtc" class="form-control" placeholder="e.g. NTC-12345"></div>
                <div class="col-md-4"><label class="form-label small fw-semibold">EPF Number</label><input type="text" name="epf_number" id="sfEpf" class="form-control" placeholder="e.g. EPF-001"></div>
                <div class="col-md-4"><label class="form-label small fw-semibold">ETF Number</label><input type="text" name="etf_number" id="sfEtf" class="form-control" placeholder="e.g. ETF-001"></div>

                <div class="col-md-4"><label class="form-label small fw-semibold">Licence No. (Driver / Conductor)</label><input type="text" name="licence_number" id="sfLicNo" class="form-control"></div>
                <div class="col-md-4"><label class="form-label small fw-semibold">Driver Licence Expiry Date</label><input type="date" name="licence_expiry" id="sfLicExp" class="form-control"></div>
                <div class="col-md-4"><label class="form-label small fw-semibold">Conductor Licence Expiry Date</label><input type="date" name="conductor_licence_expiry" id="sfCondLicExp" class="form-control"></div>

                <div class="col-12"><hr class="my-1"><div class="small fw-bold text-warning text-uppercase"><i class="fa-solid fa-camera me-1"></i>Photos &amp; Licence Attachments</div></div>
                <div class="col-md-4"><label class="form-label small fw-semibold">Staff Photo</label><input type="file" name="photo" class="form-control" accept=".jpg,.jpeg,.png,.webp"></div>
                <div class="col-md-4"><label class="form-label small fw-semibold">Driver License Photo</label><input type="file" name="driver_license_photo" class="form-control" accept=".jpg,.jpeg,.png,.webp,.pdf"></div>
                <div class="col-md-4"><label class="form-label small fw-semibold">Conductor License Photo</label><input type="file" name="conductor_license_photo" class="form-control" accept=".jpg,.jpeg,.png,.webp,.pdf"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary fw-bold px-4" id="sfSaveBtn">Save Staff</button>
            </div>
        </form>
    </div>
</div>
<script>
document.getElementById('btnAddStaff')?.addEventListener('click', function () {
    document.getElementById('staffForm').reset();
    document.getElementById('sfAction').value = 'create';
    document.getElementById('sfId').value = '';
    document.getElementById('sfCode').readOnly = false;
    document.getElementById('sfTitle').textContent = 'Add Staff Member';
    document.getElementById('sfSaveBtn').textContent = 'Save Staff';
});
document.querySelectorAll('.btn-edit-staff').forEach(function (btn) {
    btn.addEventListener('click', function () {
        const d = JSON.parse(btn.dataset.staff);
        document.getElementById('staffForm').reset();
        document.getElementById('sfAction').value = 'update';
        document.getElementById('sfId').value = d.id;
        document.getElementById('sfCode').value = d.employee_code || '';
        document.getElementById('sfCode').readOnly = true;
        document.getElementById('sfName').value = d.full_name || '';
        document.getElementById('sfStatus').value = d.employment_status || 'active';
        document.getElementById('sfType').value = d.staff_type || 'driver';
        document.getElementById('sfPos').value = d.position || '';
        document.getElementById('sfSal').value = Number(d.basic_salary || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        document.getElementById('sfSalMethod').value = d.salary_method || 'monthly';
        document.getElementById('sfPhone').value = d.phone || '';
        document.getElementById('sfEmail').value = d.email || '';
        document.getElementById('sfNic').value = d.nic || '';
        document.getElementById('sfJoin').value = d.joining_date || '';
        document.getElementById('sfAddr').value = d.address || '';
        document.getElementById('sfNtc').value = d.ntc_number || '';
        document.getElementById('sfEpf').value = d.epf_number || '';
        document.getElementById('sfEtf').value = d.etf_number || '';
        document.getElementById('sfLicNo').value = d.licence_number || '';
        document.getElementById('sfLicExp').value = d.licence_expiry || '';
        document.getElementById('sfCondLicExp').value = d.conductor_licence_expiry || '';
        document.getElementById('sfTitle').textContent = 'Edit Staff Member — ' + d.full_name;
        document.getElementById('sfSaveBtn').textContent = 'Save Changes';
        new bootstrap.Modal(document.getElementById('staffModal')).show();
    });
});
</script>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
