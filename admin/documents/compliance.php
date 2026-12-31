<?php
/**
 * JCC.LK - Auto-Aggregated Compliance & Expiry Alerts Tracker
 * Pulls expiry dates automatically from Staff (DL, Conductor NTC DL), Buses
 * (NTC Permit, Revenue Licence, Insurance, Fitness Certificate), and Manual Documents.
 */
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('documents.manage');

$pageTitle = 'Compliance & Expiry Alerts';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'sync_all') {
            $res = DocumentHub::syncToDocumentsTable($pdo, current_user()['id'] ?? null);
            audit_log('sync_all_documents', 'documents', null, null, $res);
            set_flash('success', "Compliance & documents synced: {$res['inserted']} added, {$res['updated']} updated. Manual entries preserved.");
            redirect('admin/documents/compliance.php');
        }
        if ($action === 'save_manual') {
            $title = trim((string)($_POST['title'] ?? ''));
            if ($title === '') throw new RuntimeException('Document title is required.');
            $cat        = (string)($_POST['category'] ?? 'other');
            $entType    = (string)($_POST['entity_type'] ?? 'company');
            $entId      = !empty($_POST['entity_id']) ? (int)$_POST['entity_id'] : null;
            $docNo      = trim((string)($_POST['document_no'] ?? '')) ?: null;
            $issueDate  = trim((string)($_POST['issue_date'] ?? '')) ?: null;
            $expiryDate = trim((string)($_POST['expiry_date'] ?? '')) ?: null;
            $notes      = trim((string)($_POST['notes'] ?? '')) ?: null;
            $file       = handle_upload('doc_file', 'documents');
            $pdo->prepare(
                'INSERT INTO documents (category, title, entity_type, entity_id, document_no, issue_date, expiry_date, file_path, notes, uploaded_by)
                 VALUES (?,?,?,?,?,?,?,?,?,?)'
            )->execute([$cat, $title, $entType, $entId, $docNo, $issueDate, $expiryDate, $file, $notes, current_user()['id'] ?? null]);
            audit_log('upload_document', 'documents', $pdo->lastInsertId(), null, ['title' => $title, 'source' => 'compliance']);
            set_flash('success', "Manual compliance document '$title' added.");
            redirect('admin/documents/compliance.php');
        }
        if ($action === 'delete') {
            $id = (int)($_POST['doc_id'] ?? 0);
            $st = $pdo->prepare('SELECT * FROM documents WHERE id=? LIMIT 1');
            $st->execute([$id]);
            $cur = $st->fetch();
            if ($cur) {
                if (!empty($cur['file_path'])) {
                    $full = ROOT_PATH . '/' . ltrim((string)$cur['file_path'], '/');
                    if (is_file($full)) @unlink($full);
                }
                $pdo->prepare('DELETE FROM documents WHERE id=?')->execute([$id]);
                audit_log('delete_document', 'documents', $id, $cur, null);
                set_flash('success', "Document '{$cur['title']}' deleted.");
            }
            redirect('admin/documents/compliance.php');
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
}

// Auto-sync all system documents into `documents` table on view (manual uploads preserved)
try {
    DocumentHub::syncToDocumentsTable($pdo, current_user()['id'] ?? null);
} catch (Throwable $e) {}

// Gather ALL documents with an expiry date OR staff/bus compliance records
$all = DocumentHub::collectAll($pdo);
$docs = array_values(array_filter($all, static function (array $d): bool {
    return $d['expiry_date'] !== null || in_array($d['category_key'], ['driver_licence', 'conductor_licence', 'ntc_permit', 'revenue_licence', 'insurance', 'fitness', 'nic'], true);
}));
usort($docs, static function (array $a, array $b): int {
    $ae = $a['expiry_date'] ?? '9999-12-31';
    $be = $b['expiry_date'] ?? '9999-12-31';
    return strcmp($ae, $be);
});

$expired = $soon7 = $soon30 = $valid = 0;
foreach ($docs as $d) {
    $code = $d['alert']['code'];
    if ($code === 'expired') $expired++;
    elseif ($code === 'expiring_7') $soon7++;
    elseif ($code === 'expiring_30') $soon30++;
    else $valid++;
}

require dirname(__DIR__) . '/includes/header.php';
?>
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3"><div class="kpi-card accent-red"><div class="kpi-label">Expired</div><div class="kpi-value text-danger"><?= $expired ?></div></div></div>
    <div class="col-6 col-md-3"><div class="kpi-card" style="border-top:3px solid #0284C7"><div class="kpi-label">Expiring &le; 7 Days</div><div class="kpi-value" style="color:#0284C7"><?= $soon7 ?></div></div></div>
    <div class="col-6 col-md-3"><div class="kpi-card" style="border-top:3px solid #1D4ED8"><div class="kpi-label">Expiring &le; 30 Days</div><div class="kpi-value text-primary"><?= $soon30 ?></div></div></div>
    <div class="col-6 col-md-3"><div class="kpi-card accent-green"><div class="kpi-label">Valid / Active</div><div class="kpi-value text-success"><?= $valid ?></div></div></div>
</div>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="small text-muted"><i class="fa-solid fa-wand-magic-sparkles text-primary me-1"></i>Auto-syncs Staff DL, Conductor NTC DL, NIC, NTC Permits, Revenue Licences, Insurance, Fitness &amp; keeps all manual uploads.</div>
    <div class="d-flex flex-wrap gap-2">
        <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="sync_all"><button type="submit" class="btn btn-sm btn-outline-primary fw-semibold"><i class="fa-solid fa-arrows-rotate me-1"></i>Sync All Now</button></form>
        <button type="button" class="btn btn-sm fw-bold text-white" style="background:linear-gradient(135deg,#00A8E8,#1D4ED8,#3730A3)" data-bs-toggle="modal" data-bs-target="#manualCompModal"><i class="fa-solid fa-plus me-1"></i>Add Manual Document</button>
        <a href="<?= e(url('admin/documents/index.php')) ?>" class="btn btn-sm btn-light border fw-semibold"><i class="fa-solid fa-folder-open me-1"></i>All Documents</a>
    </div>
</div>
<div class="erp-panel">
    <div class="erp-panel-header"><h6>Compliance Expiry Tracker (<?= count($docs) ?>)</h6></div>
    <div class="table-responsive"><table class="table table-erp table-hover mb-0">
        <thead><tr><th>Document Title</th><th>Category</th><th>Entity</th><th>Doc No.</th><th>Expiry Date</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
        <tbody>
            <?php foreach ($docs as $d): ?>
                <tr>
                    <td class="fw-semibold"><?= e($d['title']) ?><div class="small text-muted fw-normal"><?= e($d['source_label']) ?></div></td>
                    <td><?= e($d['category_label']) ?></td>
                    <td class="small"><?= e($d['entity_label']) ?></td>
                    <td class="small fw-semibold"><?= e($d['doc_no'] ?: '—') ?></td>
                    <td class="small text-nowrap"><?= $d['expiry_date'] ? e(format_date($d['expiry_date'])) : '—' ?></td>
                    <td>
                        <?php if ($d['expiry_date']): ?>
                            <span class="badge bg-<?= e($d['alert']['class']) ?>"><?= e($d['alert']['label']) ?></span>
                        <?php else: ?>
                            <span class="badge bg-light text-dark border">Recorded</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <?php if ($d['has_file']): ?><a href="<?= e($d['file_url']) ?>" target="_blank" class="btn btn-sm btn-light border" title="View / Download"><i class="fa-solid fa-eye"></i></a><?php endif; ?>
                        <?php if ($d['is_manual']): ?>
                            <a href="<?= e(url('admin/documents/index.php')) ?>" class="btn btn-sm btn-outline-secondary" title="Edit in Document Repository"><i class="fa-solid fa-pen"></i></a>
                            <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="doc_id" value="<?= (int)$d['manual_id'] ?>"><button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Document" data-confirm="Delete compliance document <?= e($d['title']) ?>?"><i class="fa-solid fa-trash"></i></button></form>
                        <?php elseif (!empty($d['manage_url'])): ?>
                            <a href="<?= e($d['manage_url']) ?>" class="btn btn-sm btn-outline-primary" title="Open in <?= e($d['source_label']) ?>"><i class="fa-solid fa-arrow-up-right-from-square"></i></a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$docs): ?><tr><td colspan="7" class="text-center py-4 text-muted">No compliance documents found yet.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>

<!-- Add Manual Compliance Document Modal -->
<div class="modal fade" id="manualCompModal" tabindex="-1"><div class="modal-dialog"><form method="post" enctype="multipart/form-data" class="modal-content">
    <?= csrf_field() ?><input type="hidden" name="action" value="save_manual">
    <div class="modal-header text-white" style="background:linear-gradient(135deg,#00A8E8,#1D4ED8,#3730A3)"><h5 class="modal-title fw-bold mb-0"><i class="fa-solid fa-plus me-2"></i>Add Manual Document</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-12"><label class="form-label small fw-semibold">Title *</label><input type="text" name="title" class="form-control" required placeholder="e.g. NTC Special Permit – NC 7431"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Category</label>
            <select name="category" class="form-select">
                <option value="driver_licence">Driver Licence (DL)</option><option value="conductor_licence">Conductor Licence (NTC DL)</option>
                <option value="ntc_permit">NTC Permit</option><option value="revenue_licence">Revenue Licence</option>
                <option value="bus_registration">Bus Registration</option><option value="insurance">Insurance</option>
                <option value="fitness">Fitness Certificate</option><option value="employee_doc">Employee Doc (NIC / EPF)</option>
                <option value="financial_doc">Financial Document</option><option value="other">Other</option>
            </select>
        </div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Entity Type</label><select name="entity_type" class="form-select"><option value="bus">Bus</option><option value="staff">Staff</option><option value="company">Company</option><option value="finance">Finance</option></select></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Document No.</label><input type="text" name="document_no" class="form-control"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Entity ID (Bus/Staff #)</label><input type="number" name="entity_id" class="form-control"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Issue Date</label><input type="date" name="issue_date" class="form-control"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Expiry Date</label><input type="date" name="expiry_date" class="form-control"></div>
        <div class="col-12"><label class="form-label small fw-semibold">File (PDF/JPG/PNG)</label><input type="file" name="doc_file" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.webp"></div>
        <div class="col-12"><label class="form-label small fw-semibold">Notes</label><textarea name="notes" class="form-control" rows="2"></textarea></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn fw-bold text-white" style="background:linear-gradient(135deg,#00A8E8,#1D4ED8,#3730A3)">Save Document</button></div>
</form></div></div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
