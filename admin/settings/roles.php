<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('roles.manage');

$pageTitle = 'Roles & Permissions';
$roles = db()->query('SELECT * FROM roles ORDER BY id ASC')->fetchAll();
$perms = db()->query('SELECT * FROM permissions ORDER BY module ASC, id ASC')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'add_role') {
        $name = trim($_POST['name'] ?? '');
        $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '_', $name));
        if ($name !== '') {
            db()->prepare('INSERT INTO roles (name, slug, description, is_system) VALUES (?,?,?,0)')->execute([$name, $slug, trim($_POST['description'] ?? '')]);
            audit_log('create_role', 'roles', db()->lastInsertId(), null, ['name' => $name]);
            set_flash('success', "Custom role '$name' created.");
        }
    } elseif ($action === 'save_perms') {
        $roleId = (int)$_POST['role_id'];
        $selected = $_POST['perms'] ?? [];
        db()->prepare('DELETE FROM role_permissions WHERE role_id=?')->execute([$roleId]);
        $ins = db()->prepare('INSERT INTO role_permissions (role_id, permission_id) VALUES (?,?)');
        foreach ($selected as $pid) $ins->execute([$roleId, (int)$pid]);
        audit_log('update_role_permissions', 'roles', $roleId, null, ['perms' => $selected]);
        set_flash('success', 'Role permissions updated.');
    }
    redirect('admin/settings/roles.php?role_id=' . (int)($_POST['role_id'] ?? 1));
}

$selectedRoleId = isset($_GET['role_id']) ? (int)$_GET['role_id'] : 2;
$rpStmt = db()->prepare('SELECT permission_id FROM role_permissions WHERE role_id=?');
$rpStmt->execute([$selectedRoleId]);
$activePermIds = array_map('intval', array_column($rpStmt->fetchAll(), 'permission_id'));
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="row g-4">
    <div class="col-lg-4">
        <div class="erp-panel mb-3">
            <div class="erp-panel-header"><h6>System &amp; Custom Roles</h6></div>
            <div class="list-group list-group-flush">
                <?php foreach ($roles as $r): ?>
                    <a href="?role_id=<?= (int)$r['id'] ?>" class="list-group-item list-group-item-action <?= (int)$r['id']===$selectedRoleId?'active':'' ?>">
                        <div class="fw-bold"><?= e($r['name']) ?></div>
                        <div class="small opacity-75"><?= e($r['description']) ?></div>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="erp-panel">
            <div class="erp-panel-header"><h6>Create Custom Role</h6></div>
            <div class="erp-panel-body">
                <form method="post" class="d-grid gap-2">
                    <?= csrf_field() ?><input type="hidden" name="action" value="add_role">
                    <input type="text" name="name" class="form-control form-control-sm" placeholder="Role Name" required>
                    <input type="text" name="description" class="form-control form-control-sm" placeholder="Description">
                    <button class="btn btn-primary btn-sm">Add Role</button>
                </form>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <div class="erp-panel">
            <div class="erp-panel-header"><h6>Permission Matrix</h6></div>
            <form method="post" class="erp-panel-body">
                <?= csrf_field() ?><input type="hidden" name="action" value="save_perms"><input type="hidden" name="role_id" value="<?= $selectedRoleId ?>">
                <div class="row g-2 mb-3">
                    <?php foreach ($perms as $p): ?>
                        <div class="col-md-6">
                            <label class="d-flex align-items-center gap-2 p-2 border rounded bg-light small">
                                <input class="form-check-input mt-0" type="checkbox" name="perms[]" value="<?= (int)$p['id'] ?>" <?= in_array((int)$p['id'], $activePermIds, true)?'checked':'' ?> <?= $selectedRoleId===1?'checked disabled':'' ?>>
                                <span><strong><?= e($p['name']) ?></strong> <span class="text-muted">(<?= e($p['slug']) ?>)</span></span>
                            </label>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php if ($selectedRoleId !== 1): ?>
                    <button class="btn btn-primary fw-bold">Save Permissions</button>
                <?php else: ?>
                    <div class="alert alert-info small mb-0">Super Admin always holds full unrestricted system access.</div>
                <?php endif; ?>
            </form>
        </div>
    </div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
