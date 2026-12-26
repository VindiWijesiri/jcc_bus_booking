<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('documents.manage');

$pageTitle = 'Attachments & Documents';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    try {
        $file = handle_upload('doc_file', 'documents');
        db()->prepare('INSERT INTO documents (category, title, entity_type, entity_id, document_no, issue_date, expiry_date, file_path, notes, uploaded_by) VALUES (?,?,?,?,?,?,?,?,?,?)')
            ->execute([
                $_POST['category'] ?? 'other', trim($_POST['title']), $_POST['entity_type'] ?? 'company',
                !empty($_POST['entity_id']) ? (int)$_POST['entity_id'] : null, trim($_POST['document_no'] ?? '') ?: null,
                trim($_POST['issue_date'] ?? '') ?: null, trim($_POST['expiry_date'] ?? '') ?: null, $file,
                trim($_POST['notes'] ?? '') ?: null, current_user()['id']
            ]);
        audit_log('upload_document', 'documents', db()->lastInsertId(), null, ['title' => $_POST['title']]);
        set_flash('success', 'Document uploaded and saved.');
        redirect('admin/documents/index.php');
    } catch (Throwable $e) { set_flash('danger', $e->getMessage()); }
}
$docs = db()->query('SELECT * FROM documents ORDER BY created_at DESC')->fetchAll();
require dirname(__DIR__) . '/includes/header.php';
?>
<div class="d-flex justify-content-end mb-3"><button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#docModal"><i class="fa-solid fa-plus me-1"></i>Upload Document</button></div>
<div class="erp-panel">
    <div class="erp-panel-header"><h6>Document Repository</h6></div>
    <div class="table-responsive"><table class="table table-erp table-hover mb-0">
        <thead><tr><th>Title</th><th>Category</th><th>Doc No.</th><th>Issued</th><th>Expiry</th><th>Status</th><th>File</th></tr></thead>
        <tbody>
            <?php foreach ($docs as $d): $al = doc_expiry_status($d['expiry_date']); ?>
                <tr>
                    <td class="fw-semibold"><?= e($d['title']) ?></td>
                    <td><?= e(ucwords(str_replace('_',' ',$d['category']))) ?></td>
                    <td><?= e($d['document_no'] ?: '—') ?></td>
                    <td><?= e(format_date($d['issue_date'])) ?></td>
                    <td><?= e(format_date($d['expiry_date'])) ?></td>
                    <td><span class="badge bg-<?= e($al['class']) ?>"><?= e($al['label']) ?></span></td>
                    <td><?php if ($d['file_path']): ?><a href="<?= e(url($d['file_path'])) ?>" target="_blank" class="btn btn-sm btn-light border"><i class="fa-solid fa-file-arrow-down"></i></a><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$docs): ?><tr><td colspan="7" class="text-center py-4 text-muted">No documents uploaded yet.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>
<div class="modal fade" id="docModal" tabindex="-1"><div class="modal-dialog"><form method="post" enctype="multipart/form-data" class="modal-content">
    <?= csrf_field() ?>
    <div class="modal-header"><h5 class="modal-title fw-bold">Upload Document</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-12"><label class="form-label small fw-semibold">Title *</label><input type="text" name="title" class="form-control" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Category</label>
            <select name="category" class="form-select">
                <option value="bus_registration">Bus Registration</option><option value="ntc_permit">NTC Permit</option><option value="revenue_licence">Revenue Licence</option>
                <option value="insurance">Insurance</option><option value="fitness">Fitness Certificate</option><option value="driver_licence">Driver Licence</option>
                <option value="conductor_licence">Conductor Licence</option><option value="employee_doc">Employee Document</option><option value="financial_doc">Financial Document</option><option value="other">Other</option>
            </select>
        </div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Entity Type</label><select name="entity_type" class="form-select"><option value="bus">Bus</option><option value="staff">Staff</option><option value="company">Company</option><option value="finance">Finance</option></select></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Document No.</label><input type="text" name="document_no" class="form-control"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Entity ID (Bus/Staff #)</label><input type="number" name="entity_id" class="form-control"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Issue Date</label><input type="date" name="issue_date" class="form-control"></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Expiry Date</label><input type="date" name="expiry_date" class="form-control"></div>
        <div class="col-12"><label class="form-label small fw-semibold">File (PDF/JPG/PNG)</label><input type="file" name="doc_file" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.webp"></div>
    </div>
    <div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary fw-bold" type="submit">Upload</button></div>
</form></div></div>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
