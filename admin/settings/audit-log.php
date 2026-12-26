<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('audit.view');

$pageTitle = 'Audit Log';
$module = trim($_GET['module'] ?? '');
$sql = 'SELECT * FROM audit_logs WHERE 1=1';
$params = [];
if ($module !== '') { $sql .= ' AND module = ?'; $params[] = $module; }
$sql .= ' ORDER BY created_at DESC, id DESC LIMIT 200';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();
$modules = db()->query('SELECT DISTINCT module FROM audit_logs ORDER BY module ASC')->fetchAll(PDO::FETCH_COLUMN);

require dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <form method="get" class="d-flex gap-2">
        <select name="module" class="form-select form-select-sm" onchange="this.form.submit()">
            <option value="">All Modules</option>
            <?php foreach ($modules as $m): ?><option value="<?= e($m) ?>" <?= $module===$m?'selected':'' ?>><?= e($m) ?></option><?php endforeach; ?>
        </select>
    </form>
    <span class="small text-muted">Immutable security &amp; financial audit trail</span>
</div>
<div class="erp-panel">
    <div class="erp-panel-header"><h6>Recent Activity (Latest 200)</h6></div>
    <div class="table-responsive"><table class="table table-erp table-sm table-hover mb-0">
        <thead><tr><th>Timestamp</th><th>User</th><th>Module</th><th>Action</th><th>Record</th><th>IP</th><th>Changes</th></tr></thead>
        <tbody>
            <?php foreach ($logs as $l): ?>
                <tr>
                    <td class="text-nowrap small"><?= e($l['created_at']) ?></td>
                    <td class="small fw-semibold"><?= e($l['user_name']) ?></td>
                    <td><span class="badge bg-light text-dark border"><?= e($l['module']) ?></span></td>
                    <td class="small fw-bold text-primary"><?= e($l['action']) ?></td>
                    <td class="small"><?= e($l['record_id'] ?: '—') ?></td>
                    <td class="small text-muted"><?= e($l['ip_address']) ?></td>
                    <td class="small text-break" style="max-width:260px">
                        <?php if ($l['old_value']): ?><div class="text-danger">Old: <?= e(substr($l['old_value'],0,120)) ?></div><?php endif; ?>
                        <?php if ($l['new_value']): ?><div class="text-success">New: <?= e(substr($l['new_value'],0,120)) ?></div><?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$logs): ?><tr><td colspan="7" class="text-center py-4 text-muted">No audit events recorded yet.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
