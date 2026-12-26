<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('buses.manage');

$pageTitle = 'Conductor Logins & Bus Access';
$conductorRoleId = (int)db()->query("SELECT id FROM roles WHERE slug = 'conductor' LIMIT 1")->fetchColumn();
$buses = BusModel::allBuses(false);
$conductorStaff = db()->query("SELECT id, full_name, phone, email, employee_code FROM staff WHERE staff_type = 'conductor' ORDER BY full_name ASC")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'create_login') {
            if ($conductorRoleId <= 0) {
                throw new RuntimeException('Conductor role not found. Please run database migration upgrade_conductor_directpay_sms.sql.');
            }
            $staffId = !empty($_POST['staff_id']) ? (int)$_POST['staff_id'] : null;
            $fullName = trim($_POST['full_name'] ?? '');
            $email = strtolower(trim($_POST['email'] ?? ''));
            $phone = trim($_POST['phone'] ?? '');
            $password = (string)($_POST['password'] ?? '');
            $busIds = array_filter(array_map('intval', $_POST['bus_ids'] ?? []));

            if ($fullName === '' || !valid_email($email) || strlen($password) < 6) {
                throw new RuntimeException('Please provide a full name, valid login email, and password (min 6 characters).');
            }
            if (!$busIds) {
                throw new RuntimeException('Please assign at least one bus to this conductor.');
            }

            $chk = db()->prepare('SELECT id FROM users WHERE LOWER(email) = ? LIMIT 1');
            $chk->execute([$email]);
            if ($chk->fetch()) {
                throw new RuntimeException('An account with email ' . $email . ' already exists.');
            }

            $pdo = db();
            $pdo->beginTransaction();
            $pdo->prepare(
                'INSERT INTO users (role_id, staff_id, full_name, email, phone, password_hash, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, 1)'
            )->execute([$conductorRoleId, $staffId, $fullName, $email, $phone ?: null, password_hash($password, PASSWORD_DEFAULT)]);
            $uid = (int)$pdo->lastInsertId();

            $insBus = $pdo->prepare('INSERT IGNORE INTO conductor_bus_assignments (user_id, bus_id, assigned_by) VALUES (?, ?, ?)');
            foreach ($busIds as $bid) {
                $insBus->execute([$uid, $bid, current_user()['id']]);
            }
            $pdo->commit();

            audit_log('create_conductor_login', 'users', $uid, null, ['email' => $email, 'buses' => $busIds]);
            set_flash('success', "Conductor login created for $fullName ($email). They can now sign in at login.php to access the Conductor Portal.");
            redirect('admin/buses/conductor-logins.php');
        }

        if ($action === 'update_buses') {
            $uid = (int)($_POST['user_id'] ?? 0);
            $busIds = array_filter(array_map('intval', $_POST['bus_ids'] ?? []));
            $pdo = db();
            $pdo->prepare('DELETE FROM conductor_bus_assignments WHERE user_id = ?')->execute([$uid]);
            $insBus = $pdo->prepare('INSERT IGNORE INTO conductor_bus_assignments (user_id, bus_id, assigned_by) VALUES (?, ?, ?)');
            foreach ($busIds as $bid) {
                $insBus->execute([$uid, $bid, current_user()['id']]);
            }
            audit_log('update_conductor_buses', 'users', $uid, null, ['buses' => $busIds]);
            set_flash('success', 'Assigned bus(es) updated.');
            redirect('admin/buses/conductor-logins.php');
        }

        if ($action === 'reset_password') {
            $uid = (int)($_POST['user_id'] ?? 0);
            $newPass = (string)($_POST['new_password'] ?? '');
            if (strlen($newPass) < 6) {
                throw new RuntimeException('Password must be at least 6 characters.');
            }
            db()->prepare('UPDATE users SET password_hash = ? WHERE id = ? AND role_id = ?')
                ->execute([password_hash($newPass, PASSWORD_DEFAULT), $uid, $conductorRoleId]);
            audit_log('reset_conductor_password', 'users', $uid);
            set_flash('success', 'Conductor password updated.');
            redirect('admin/buses/conductor-logins.php');
        }

        if ($action === 'toggle_active') {
            $uid = (int)($_POST['user_id'] ?? 0);
            db()->prepare('UPDATE users SET is_active = 1 - is_active WHERE id = ? AND role_id = ?')
                ->execute([$uid, $conductorRoleId]);
            audit_log('toggle_conductor_status', 'users', $uid);
            set_flash('success', 'Conductor login status updated.');
            redirect('admin/buses/conductor-logins.php');
        }
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        set_flash('danger', $e->getMessage());
    }
}

$conductors = db()->prepare(
    'SELECT u.*, st.employee_code,
            GROUP_CONCAT(b.id ORDER BY b.id SEPARATOR ",") AS bus_ids,
            GROUP_CONCAT(CONCAT(b.bus_code, " (", b.registration_no, ")") ORDER BY b.id SEPARATOR ", ") AS bus_labels
     FROM users u
     LEFT JOIN staff st ON st.id = u.staff_id
     LEFT JOIN conductor_bus_assignments cba ON cba.user_id = u.id
     LEFT JOIN buses b ON b.id = cba.bus_id
     WHERE u.role_id = ?
     GROUP BY u.id
     ORDER BY u.id DESC'
);
$conductors->execute([$conductorRoleId]);
$rows = $conductors->fetchAll();

require dirname(__DIR__) . '/includes/header.php';
?>
<div class="alert alert-info d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4 small">
    <div>
        <i class="fa-solid fa-mobile-screen-button me-2"></i>
        <strong>Separate Conductor Portal:</strong> Conductors log in at <code><?= e(url('login.php')) ?></code> and are redirected to a mobile-friendly real-time seat view showing <strong>only their assigned bus(es)</strong>.
    </div>
    <button class="btn btn-primary btn-sm fw-bold" data-bs-toggle="modal" data-bs-target="#newConductorModal">
        <i class="fa-solid fa-user-plus me-1"></i>Create Conductor Login
    </button>
</div>

<div class="erp-panel">
    <div class="erp-panel-header">
        <h6>Conductor Accounts (<?= count($rows) ?>)</h6>
        <a href="<?= e(url('conductor/index.php')) ?>" target="_blank" class="btn btn-sm btn-outline-primary">Preview Conductor Portal</a>
    </div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0">
            <thead>
                <tr>
                    <th>Conductor</th>
                    <th>Login Email / Phone</th>
                    <th>Assigned Bus(es)</th>
                    <th>Last Login</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td>
                            <div class="fw-bold"><?= e($r['full_name']) ?></div>
                            <div class="small text-muted"><?= e($r['employee_code'] ?: 'Direct Login') ?></div>
                        </td>
                        <td class="small">
                            <div class="fw-semibold text-primary"><?= e($r['email']) ?></div>
                            <div class="text-muted"><?= e($r['phone'] ?: '—') ?></div>
                        </td>
                        <td class="small">
                            <?= $r['bus_labels'] ? e($r['bus_labels']) : '<span class="text-danger">No bus assigned</span>' ?>
                        </td>
                        <td class="small text-muted"><?= $r['last_login_at'] ? e($r['last_login_at']) : 'Never' ?></td>
                        <td><span class="badge bg-<?= $r['is_active'] ? 'success' : 'secondary' ?>"><?= $r['is_active'] ? 'ACTIVE' : 'DISABLED' ?></span></td>
                        <td class="text-nowrap">
                            <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#assignBusModal"
                                    data-id="<?= (int)$r['id'] ?>" data-name="<?= e($r['full_name']) ?>" data-buses="<?= e($r['bus_ids'] ?? '') ?>">
                                <i class="fa-solid fa-bus"></i> Buses
                            </button>
                            <button class="btn btn-sm btn-outline-warning text-dark" data-bs-toggle="modal" data-bs-target="#resetPwModal"
                                    data-id="<?= (int)$r['id'] ?>" data-name="<?= e($r['full_name']) ?>">
                                <i class="fa-solid fa-key"></i>
                            </button>
                            <form method="post" class="d-inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle_active">
                                <input type="hidden" name="user_id" value="<?= (int)$r['id'] ?>">
                                <button class="btn btn-sm btn-outline-<?= $r['is_active'] ? 'danger' : 'success' ?>" title="Toggle Active">
                                    <i class="fa-solid fa-power-off"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rows): ?>
                    <tr><td colspan="6" class="text-center py-4 text-muted">No conductor logins created yet. Click <strong>Create Conductor Login</strong> above to add one.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Create Conductor Modal -->
<div class="modal fade" id="newConductorModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_login">
            <div class="modal-header bg-light"><h5 class="modal-title fw-bold">Create Conductor Login</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body row g-3">
                <div class="col-12">
                    <label class="form-label small fw-semibold">Link Existing Conductor Staff (Optional)</label>
                    <select name="staff_id" id="condStaffSelect" class="form-select">
                        <option value="">— Select to auto-fill details —</option>
                        <?php foreach ($conductorStaff as $cs): ?>
                            <option value="<?= (int)$cs['id'] ?>" data-name="<?= e($cs['full_name']) ?>" data-phone="<?= e($cs['phone']) ?>" data-email="<?= e($cs['email'] ?? '') ?>">
                                <?= e($cs['full_name'] . ' (' . $cs['employee_code'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Full Name *</label><input type="text" name="full_name" id="cName" class="form-control" required></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Phone</label><input type="tel" name="phone" id="cPhone" class="form-control" placeholder="07X XXX XXXX"></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Login Email *</label><input type="email" name="email" id="cEmail" class="form-control" placeholder="conductor1@jcc.lk" required></div>
                <div class="col-md-6"><label class="form-label small fw-semibold">Password * (min 6)</label><input type="password" name="password" class="form-control" minlength="6" required></div>
                <div class="col-12">
                    <label class="form-label small fw-semibold">Assign Bus(es) *</label>
                    <div class="border rounded p-2 bg-light d-grid gap-2">
                        <?php foreach ($buses as $b): ?>
                            <label class="form-check mb-0 small">
                                <input class="form-check-input" type="checkbox" name="bus_ids[]" value="<?= (int)$b['id'] ?>">
                                <strong><?= e($b['bus_code']) ?></strong> — <?= e($b['service_name']) ?> (<?= e($b['registration_no']) ?>)
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary fw-bold" type="submit">Create Login</button></div>
        </form>
    </div>
</div>

<!-- Assign Buses Modal -->
<div class="modal fade" id="assignBusModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <?= csrf_field() ?><input type="hidden" name="action" value="update_buses"><input type="hidden" name="user_id" id="abUid">
            <div class="modal-header"><h5 class="modal-title fw-bold">Assign Buses: <span id="abName"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body d-grid gap-2">
                <?php foreach ($buses as $b): ?>
                    <label class="form-check p-2 border rounded bg-light small mb-0">
                        <input class="form-check-input ab-chk" type="checkbox" name="bus_ids[]" value="<?= (int)$b['id'] ?>">
                        <strong><?= e($b['bus_code']) ?></strong> — <?= e($b['service_name']) ?> (<?= e($b['registration_no']) ?>)
                    </label>
                <?php endforeach; ?>
            </div>
            <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary fw-bold" type="submit">Save Assignments</button></div>
        </form>
    </div>
</div>

<!-- Reset Password Modal -->
<div class="modal fade" id="resetPwModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <?= csrf_field() ?><input type="hidden" name="action" value="reset_password"><input type="hidden" name="user_id" id="rpUid">
            <div class="modal-header"><h5 class="modal-title fw-bold">Reset Password: <span id="rpName"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <label class="form-label small fw-semibold">New Password (min 6 chars) *</label>
                <input type="password" name="new_password" class="form-control" minlength="6" required>
            </div>
            <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-warning fw-bold" type="submit">Update Password</button></div>
        </form>
    </div>
</div>

<?php
$extraScripts = <<<'JS'
<script>
document.getElementById('condStaffSelect')?.addEventListener('change', function(){
    const o = this.selectedOptions[0];
    if (!o || !o.value) return;
    document.getElementById('cName').value = o.dataset.name || '';
    document.getElementById('cPhone').value = o.dataset.phone || '';
    if (o.dataset.email) document.getElementById('cEmail').value = o.dataset.email;
});
document.getElementById('assignBusModal')?.addEventListener('show.bs.modal', function(e){
    const b = e.relatedTarget;
    document.getElementById('abUid').value = b.dataset.id;
    document.getElementById('abName').textContent = b.dataset.name;
    const assigned = (b.dataset.buses || '').split(',').filter(Boolean);
    document.querySelectorAll('.ab-chk').forEach(chk => { chk.checked = assigned.includes(chk.value); });
});
document.getElementById('resetPwModal')?.addEventListener('show.bs.modal', function(e){
    const b = e.relatedTarget;
    document.getElementById('rpUid').value = b.dataset.id;
    document.getElementById('rpName').textContent = b.dataset.name;
});
</script>
JS;
require dirname(__DIR__) . '/includes/footer.php';
?>
