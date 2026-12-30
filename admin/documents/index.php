<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('documents.manage');

$pageTitle = 'Attachments & Documents';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? 'save';
    try {
        if ($action === 'delete') {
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
            redirect('admin/documents/index.php');
        }

        $docId = !empty($_POST['doc_id']) ? (int)$_POST['doc_id'] : 0;
        $title = trim($_POST['title'] ?? '');
        if ($title === '') throw new RuntimeException('Document title is required.');
        $cat = (string)($_POST['category'] ?? 'other');
        $entType = (string)($_POST['entity_type'] ?? 'company');
        $entId = !empty($_POST['entity_id']) ? (int)$_POST['entity_id'] : null;
        $docNo = trim($_POST['document_no'] ?? '') ?: null;
        $issueDate = trim($_POST['issue_date'] ?? '') ?: null;
        $expiryDate = trim($_POST['expiry_date'] ?? '') ?: null;
        $notes = trim($_POST['notes'] ?? '') ?: null;
        $file = handle_upload('doc_file', 'documents');

        if ($docId > 0) {
            $st = $pdo->prepare('SELECT * FROM documents WHERE id=? LIMIT 1');
            $st->execute([$docId]);
            $cur = $st->fetch();
            if (!$cur) throw new RuntimeException('Document not found.');
            $finalFile = $file ?: $cur['file_path'];
            $pdo->prepare(
                'UPDATE documents SET category=?, title=?, entity_type=?, entity_id=?, document_no=?, issue_date=?, expiry_date=?, file_path=?, notes=? WHERE id=?'
            )->execute([$cat, $title, $entType, $entId, $docNo, $issueDate, $expiryDate, $finalFile, $notes, $docId]);
            audit_log('edit_document', 'documents', $docId, ['title' => $cur['title']], ['title' => $title, 'expiry' => $expiryDate]);
            set_flash('success', "Document '$title' updated.");
        } else {
            $pdo->prepare(
                'INSERT INTO documents (category, title, entity_type, entity_id, document_no, issue_date, expiry_date, file_path, notes, uploaded_by)
                 VALUES (?,?,?,?,?,?,?,?,?,?)'
            )->execute([$cat, $title, $entType, $entId, $docNo, $issueDate, $expiryDate, $file, $notes, current_user()['id'] ?? null]);
            audit_log('upload_document', 'documents', $pdo->lastInsertId(), null, ['title' => $title]);
            set_flash('success', 'Document uploaded and saved.');
        }
        redirect('admin/documents/index.php');
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
}

$docs = $pdo->query('SELECT * FROM documents ORDER BY created_at DESC, id DESC')->fetchAll();
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex justify-content-end gap-2 mb-3">
    <a href="<?= e(url('admin/documents/compliance.php')) ?>" class="btn btn-outline-warning text-dark btn-sm"><i class="fa-solid fa-shield-halved me-1"></i>Expiry Alerts</a>
    <button class="btn btn-primary btn-sm fw-bold" id="btnNewDoc" data-bs-toggle="modal" data-bs-target="#docModal"><i class="fa-solid fa-plus me-1"></i>Upload Document</button>
</div>
<div class="erp-panel">
    <div class="erp-panel-header"><h6>Document Repository</h6></div>
    <div class="table-responsive"><table class="table table-erp table-hover mb-0">
        <thead><tr><th>Title</th><th>Category</th><th>Doc No.</th><th>Issued</th><th>Expiry</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
        <tbody>
            <?php foreach ($docs as $d):
                $al = doc_expiry_status($d['expiry_date']);
                $payload = array_merge($d, ['file_url' => $d['file_path'] ? url($d['file_path']) : '']);
            ?>
                <tr>
                    <td class="fw-semibold"><?= e($d['title']) ?></td>
                    <td><?= e(ucwords(str_replace('_',' ',$d['category']))) ?></td>
                    <td><?= e($d['document_no'] ?: '—') ?></td>
                    <td><?= e(format_date($d['issue_date'])) ?></td>
                    <td><?= e(format_date($d['expiry_date'])) ?></td>
                    <td><span class="badge bg-<?= e($al['class']) ?>"><?= e($al['label']) ?></span></td>
                    <td class="text-end text-nowrap">
                        <?php if ($d['file_path']): ?><a href="<?= e(url($d['file_path'])) ?>" target="_blank" class="btn btn-sm btn-light border" title="View file"><i class="fa-solid fa-file me-1"></i>File</a><?php endif; ?>
                        <button type="button" class="btn btn-sm btn-outline-primary btn-edit-doc" data-d='<?= e(json_encode($payload, JSON_HEX_APOS | JSON_HEX_QUOT)) ?>'>Edit</button>
                        <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="doc_id" value="<?= (int)$d['id'] ?>"><button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Delete <?= e($d['title']) ?>? This cannot be undone.">Delete</button></form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$docs): ?><tr><td colspan="7" class="text-center py-4 text-muted">No documents uploaded yet.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>

<div class="modal fade" id="docModal" tabindex="-1"><div class="modal-dialog"><form method="post" enctype="multipart/form-data" class="modal-content" id="docForm">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="doc_id" id="dmId" value="">
    <div class="modal-header bg-light"><h5 class="modal-title fw-bold" id="dmTitle">Upload Document</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-12"><label class="form-label small fw-semibold">Title *</label><input type="text" name="title" id="dmTit" class="form-control" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Category</label>
            <select name="category" id="dmCat" class="form-select">
                <option value="bus_registration">Bus Registration</option><option value="ntc_permit">NTC Permit</option><option value="revenue_licence">Revenue Licence</option>
                <option value="insurance">Insurance</option><option value="fitness">Fitness Certificate</option><option value="driver_licence">Driver Licence</option>
                <option value="conductor_licence">Conductor Licence</option><option value="employee_doc">Employee Document</option><option value="financial_doc">Financial Document</option><option value="other">Other</option>
            </select>
        </div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Entity Type</label><select name="entity_type" id="dmEnt" class="form-select"><option value="bus">Bus</option><option value="staff">Staff</option><option value="company">Company</option><option value="finance">Finance</option></select></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Document No.</label><input type="text" name="document_no" id="dmNo" class="form-control"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Entity ID (Bus/Staff #)</label><input type="number" name="entity_id" id="dmEntId" class="form-control"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Issue Date</label><input type="date" name="issue_date" id="dmIss" class="form-control"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Expiry Date</label><input type="date" name="expiry_date" id="dmExp" class="form-control"></div>
        <div class="col-12"><label class="form-label small fw-semibold">File (PDF/JPG/PNG) <span class="text-muted small">(leave empty on edit to keep existing)</span></label><input type="file" name="doc_file" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.webp"></div>
        <div class="col-12"><label class="form-label small fw-semibold">Notes</label><textarea name="notes" id="dmNotes" class="form-control" rows="2"></textarea></div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary fw-bold" id="dmSaveBtn" type="submit">Upload</button></div>
</form></div></div>
<script>
document.getElementById('btnNewDoc')?.addEventListener('click', () => {
    document.getElementById('docForm').reset(); document.getElementById('dmId').value = '';
    document.getElementById('dmTitle').textContent = 'Upload Document';
    document.getElementById('dmSaveBtn').textContent = 'Upload';
});
document.querySelectorAll('.btn-edit-doc').forEach(btn => btn.addEventListener('click', () => {
    const d = JSON.parse(btn.dataset.d);
    document.getElementById('dmId').value = d.id;
    document.getElementById('dmTit').value = d.title || '';
    document.getElementById('dmCat').value = d.category || 'other';
    document.getElementById('dmEnt').value = d.entity_type || 'company';
    document.getElementById('dmEntId').value = d.entity_id || '';
    document.getElementById('dmNo').value = d.document_no || '';
    document.getElementById('dmIss').value = d.issue_date || '';
    document.getElementById('dmExp').value = d.expiry_date || '';
    document.getElementById('dmNotes').value = d.notes || '';
    document.getElementById('dmTitle').textContent = 'Edit Document — ' + d.title;
    document.getElementById('dmSaveBtn').textContent = 'Save Changes';
    new bootstrap.Modal(document.getElementById('docModal')).show();
}));
</script>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
