<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('documents.manage');

$pageTitle = 'Compliance & Expiry Alerts';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    require_csrf();
    $id = (int)($_POST['doc_id'] ?? 0);
    $st = $pdo->prepare('SELECT * FROM documents WHERE id=? LIMIT 1');
    $st->execute([$id]);
    $cur = $st->fetch();
    if ($cur) {
        if (!empty($cur['file_path'])) {
            $full = ROOT_PATH . '/' . ltrim($cur['file_path'], '/');
            if (is_file($full)) @unlink($full);
        }
        $pdo->prepare('DELETE FROM documents WHERE id=?')->execute([$id]);
        audit_log('delete_document', 'documents', $id, $cur, null);
        set_flash('success', "Document '{$cur['title']}' deleted.");
    }
    redirect('admin/documents/compliance.php');
}

$docs = $pdo->query('SELECT * FROM documents ORDER BY (expiry_date IS NULL) ASC, expiry_date ASC')->fetchAll();
$expired = $soon7 = $soon30 = $valid = 0;
foreach ($docs as &$d) {
    $d['alert'] = doc_expiry_status($d['expiry_date']);
    if ($d['alert']['code'] === 'expired') $expired++;
    elseif ($d['alert']['code'] === 'expiring_7') $soon7++;
    elseif ($d['alert']['code'] === 'expiring_30') $soon30++;
    else $valid++;
}
unset($d);
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3"><div class="kpi-card accent-red"><div class="kpi-label">Expired</div><div class="kpi-value text-danger"><?= $expired ?></div></div></div>
    <div class="col-6 col-md-3"><div class="kpi-card accent-amber"><div class="kpi-label">Expiring &le; 7 Days</div><div class="kpi-value"><?= $soon7 ?></div></div></div>
    <div class="col-6 col-md-3"><div class="kpi-card accent-gold"><div class="kpi-label">Expiring &le; 30 Days</div><div class="kpi-value"><?= $soon30 ?></div></div></div>
    <div class="col-6 col-md-3"><div class="kpi-card accent-green"><div class="kpi-label">Valid / Active</div><div class="kpi-value text-success"><?= $valid ?></div></div></div>
</div>
<div class="d-flex justify-content-end mb-3"><a href="<?= e(url('admin/documents/index.php')) ?>" class="btn btn-primary btn-sm fw-bold"><i class="fa-solid fa-upload me-1"></i>Upload / Manage Documents</a></div>
<div class="erp-panel">
    <div class="erp-panel-header"><h6>Compliance Expiry Tracker</h6></div>
    <div class="table-responsive"><table class="table table-erp table-hover mb-0">
        <thead><tr><th>Document Title</th><th>Category</th><th>Entity</th><th>Doc No.</th><th>Expiry Date</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
        <tbody>
            <?php foreach ($docs as $d): ?>
                <tr>
                    <td class="fw-semibold"><?= e($d['title']) ?></td>
                    <td><?= e(ucwords(str_replace('_',' ',$d['category']))) ?></td>
                    <td><?= e(ucfirst($d['entity_type'])) ?> <?= $d['entity_id'] ? '#' . (int)$d['entity_id'] : '' ?></td>
                    <td><?= e($d['document_no'] ?: '—') ?></td>
                    <td><?= e(format_date($d['expiry_date'])) ?></td>
                    <td><span class="badge bg-<?= e($d['alert']['class']) ?>"><?= e($d['alert']['label']) ?></span></td>
                    <td class="text-end text-nowrap">
                        <?php if ($d['file_path']): ?><a href="<?= e(url($d['file_path'])) ?>" target="_blank" class="btn btn-sm btn-light border" title="View / Download"><i class="fa-solid fa-eye"></i></a><?php endif; ?>
                        <a href="<?= e(url('admin/documents/index.php')) ?>" class="btn btn-sm btn-outline-secondary" title="Edit in Document Repository"><i class="fa-solid fa-pen"></i></a>
                        <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="doc_id" value="<?= (int)$d['id'] ?>"><button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Document" data-confirm="Delete compliance document <?= e($d['title']) ?>?"><i class="fa-solid fa-trash"></i></button></form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$docs): ?><tr><td colspan="7" class="text-center py-4 text-muted">No compliance documents uploaded yet.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
