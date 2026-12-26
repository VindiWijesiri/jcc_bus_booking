<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('documents.manage');

$pageTitle = 'Compliance & Expiry Alerts';
$docs = db()->query('SELECT * FROM documents ORDER BY (expiry_date IS NULL) ASC, expiry_date ASC')->fetchAll();
$expired = $soon7 = $soon30 = $valid = 0;
foreach ($docs as &$d) {
    $d['alert'] = doc_expiry_status($d['expiry_date']);
    if ($d['alert']['code'] === 'expired') $expired++;
    elseif ($d['alert']['code'] === 'expiring_7') $soon7++;
    elseif ($d['alert']['code'] === 'expiring_30') $soon30++;
    else $valid++;
}
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3"><div class="kpi-card accent-red"><div class="kpi-label">Expired</div><div class="kpi-value text-danger"><?= $expired ?></div></div></div>
    <div class="col-6 col-md-3"><div class="kpi-card accent-amber"><div class="kpi-label">Expiring &le; 7 Days</div><div class="kpi-value"><?= $soon7 ?></div></div></div>
    <div class="col-6 col-md-3"><div class="kpi-card accent-gold"><div class="kpi-label">Expiring &le; 30 Days</div><div class="kpi-value"><?= $soon30 ?></div></div></div>
    <div class="col-6 col-md-3"><div class="kpi-card accent-green"><div class="kpi-label">Valid / Active</div><div class="kpi-value text-success"><?= $valid ?></div></div></div>
</div>
<div class="d-flex justify-content-end mb-3"><a href="<?= e(url('admin/documents/index.php')) ?>" class="btn btn-primary btn-sm"><i class="fa-solid fa-upload me-1"></i>Upload / Manage Documents</a></div>
<div class="erp-panel">
    <div class="erp-panel-header"><h6>Compliance Expiry Tracker</h6></div>
    <div class="table-responsive"><table class="table table-erp table-hover mb-0">
        <thead><tr><th>Document Title</th><th>Category</th><th>Entity</th><th>Doc No.</th><th>Expiry Date</th><th>Status</th><th>File</th></tr></thead>
        <tbody>
            <?php foreach ($docs as $d): ?>
                <tr>
                    <td class="fw-semibold"><?= e($d['title']) ?></td>
                    <td><?= e(ucwords(str_replace('_',' ',$d['category']))) ?></td>
                    <td><?= e(ucfirst($d['entity_type'])) ?> <?= $d['entity_id'] ? '#' . (int)$d['entity_id'] : '' ?></td>
                    <td><?= e($d['document_no'] ?: '—') ?></td>
                    <td><?= e(format_date($d['expiry_date'])) ?></td>
                    <td><span class="badge bg-<?= e($d['alert']['class']) ?>"><?= e($d['alert']['label']) ?></span></td>
                    <td><?php if ($d['file_path']): ?><a href="<?= e(url($d['file_path'])) ?>" target="_blank" class="btn btn-sm btn-light border"><i class="fa-solid fa-download"></i></a><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$docs): ?><tr><td colspan="7" class="text-center py-4 text-muted">No compliance documents uploaded yet.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
