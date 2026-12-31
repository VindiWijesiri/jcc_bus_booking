<?php
/**
 * JCC.LK - Unified Attachments & Documents Repository
 * Auto-lists ALL documents & compliance records from across the entire system
 * (DL, NIC, NTC, NTC DL, EPF/ETF, Bus Permits, Revenue Licence, Insurance, Fitness,
 * Daily Ops Sheets/Slips, Fuel Receipts, Tyre/Dag Bills, Maintenance, Garage, Cheques,
 * Bank Deposits, Expenses, Cash Book, and Manual Repository uploads).
 */
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('documents.manage');

$pageTitle = 'Attachments & Documents';
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string)($_POST['action'] ?? 'save');
    try {
        if ($action === 'sync_all') {
            $res = DocumentHub::syncToDocumentsTable($pdo, current_user()['id'] ?? null);
            audit_log('sync_all_documents', 'documents', null, null, $res);
            set_flash('success', "All documents auto-synced: {$res['inserted']} added, {$res['updated']} updated ({$res['total_sources']} total checked). Manual uploads preserved.");
            redirect('admin/documents/index.php');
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
            redirect('admin/documents/index.php');
        }

        $docId      = !empty($_POST['doc_id']) ? (int)$_POST['doc_id'] : 0;
        $title      = trim((string)($_POST['title'] ?? ''));
        if ($title === '') throw new RuntimeException('Document title is required.');
        $cat        = (string)($_POST['category'] ?? 'other');
        $entType    = (string)($_POST['entity_type'] ?? 'company');
        $entId      = !empty($_POST['entity_id']) ? (int)$_POST['entity_id'] : null;
        $docNo      = trim((string)($_POST['document_no'] ?? '')) ?: null;
        $issueDate  = trim((string)($_POST['issue_date'] ?? '')) ?: null;
        $expiryDate = trim((string)($_POST['expiry_date'] ?? '')) ?: null;
        $notes      = trim((string)($_POST['notes'] ?? '')) ?: null;
        $file       = handle_upload('doc_file', 'documents');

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

// Auto-sync all system documents into `documents` table on view (manual uploads preserved)
try {
    DocumentHub::syncToDocumentsTable($pdo, current_user()['id'] ?? null);
} catch (Throwable $e) {}

$allDocs = DocumentHub::collectAll($pdo);

// Filters
$q          = trim((string)($_GET['q'] ?? ''));
$fCat       = trim((string)($_GET['cat'] ?? ''));
$fSource    = trim((string)($_GET['source'] ?? ''));
$fFile      = trim((string)($_GET['file'] ?? ''));
$fStatus    = trim((string)($_GET['status'] ?? ''));
$page       = max(1, (int)($_GET['page'] ?? 1));
$perPage    = 50;

// KPIs across ALL auto-listed documents
$kpiTotal     = count($allDocs);
$kpiStaffComp = 0;
$kpiBusComp   = 0;
$kpiWithFile  = 0;
$kpiAlerts    = 0;
$catOptions   = [];
$srcOptions   = [];
foreach ($allDocs as $d) {
    $catOptions[$d['category_key']] = $d['category_label'];
    $srcOptions[$d['source_key']]   = $d['source_label'];
    if ($d['source_key'] === 'staff') $kpiStaffComp++;
    if ($d['source_key'] === 'buses') $kpiBusComp++;
    if ($d['has_file']) $kpiWithFile++;
    if (in_array($d['alert']['code'], ['expired', 'expiring_7', 'expiring_30'], true)) $kpiAlerts++;
}
asort($catOptions);
asort($srcOptions);

// Apply filters
$filtered = array_values(array_filter($allDocs, static function (array $d) use ($q, $fCat, $fSource, $fFile, $fStatus): bool {
    if ($fCat !== '' && $d['category_key'] !== $fCat) return false;
    if ($fSource !== '' && $d['source_key'] !== $fSource) return false;
    if ($fFile === 'yes' && !$d['has_file']) return false;
    if ($fFile === 'no' && $d['has_file']) return false;
    if ($fStatus !== '') {
        if ($fStatus === 'alert' && !in_array($d['alert']['code'], ['expired', 'expiring_7', 'expiring_30'], true)) return false;
        if ($fStatus !== 'alert' && $d['alert']['code'] !== $fStatus) return false;
    }
    if ($q !== '') {
        $hay = strtolower($d['title'] . ' ' . $d['doc_no'] . ' ' . $d['entity_label'] . ' ' . $d['category_label'] . ' ' . $d['source_label'] . ' ' . ($d['file_path'] ?? '') . ' ' . $d['notes']);
        if (!str_contains($hay, strtolower($q))) return false;
    }
    return true;
}));

// Export CSV
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    audit_log('export_documents_csv', 'documents', null, null, ['rows' => count($filtered)]);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="JCC-All-Documents-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($out, [COMPANY_NAME . ' — All System Documents & Compliance Register']);
    fputcsv($out, ['Title', 'Category', 'Source Module', 'Entity', 'Doc No.', 'Issue Date', 'Expiry Date', 'Status', 'Has File', 'File Path', 'Notes']);
    foreach ($filtered as $d) {
        fputcsv($out, [
            $d['title'], $d['category_label'], $d['source_label'], $d['entity_label'],
            $d['doc_no'], $d['issue_date'] ?? '', $d['expiry_date'] ?? '',
            $d['alert']['label'], $d['has_file'] ? 'YES' : 'NO', $d['file_path'] ?? '', $d['notes'],
        ]);
    }
    fclose($out);
    exit;
}

$totalFiltered = count($filtered);
$totalPages    = max(1, (int)ceil($totalFiltered / $perPage));
$page          = min($page, $totalPages);
$pageRows      = array_slice($filtered, ($page - 1) * $perPage, $perPage);

$buildQs = static function (array $overrides = []) use ($q, $fCat, $fSource, $fFile, $fStatus): string {
    $p = array_merge(['q' => $q, 'cat' => $fCat, 'source' => $fSource, 'file' => $fFile, 'status' => $fStatus], $overrides);
    $p = array_filter($p, static fn($v) => $v !== '' && $v !== null);
    return $p ? ('?' . http_build_query($p)) : '';
};

$extraHead = '<style>
.jcc-doc-grad{background:linear-gradient(135deg,#00A8E8 0%,#1D4ED8 55%,#3730A3 100%);color:#fff!important;border:0;}
.jcc-doc-grad:hover{filter:brightness(1.08);color:#fff!important;}
.doc-cat-pill{font-size:.7rem;font-weight:700;padding:3px 7px;border-radius:6px;display:inline-block;white-space:nowrap;}
.doc-cat-dl{background:rgba(29,78,216,.12);color:#1D4ED8;}
.doc-cat-nic{background:rgba(15,118,110,.12);color:#0F766E;}
.doc-cat-ntc{background:rgba(2,132,199,.14);color:#0369A1;}
.doc-cat-fin{background:rgba(22,163,74,.12);color:#15803D;}
.doc-cat-def{background:rgba(100,116,139,.14);color:#334155;}
[data-theme="dark"] .doc-cat-dl{color:#60A5FA;}
[data-theme="dark"] .doc-cat-nic{color:#5EEAD4;}
[data-theme="dark"] .doc-cat-ntc{color:#38BDF8;}
[data-theme="dark"] .doc-cat-fin{color:#4ADE80;}
[data-theme="dark"] .doc-cat-def{color:#CBD5E1;}
</style>';

require dirname(__DIR__) . '/includes/header.php';
?>
<!-- KPI Summary Cards -->
<div class="row g-3 mb-3">
    <div class="col-6 col-md-4 col-xl">
        <div class="kpi-card">
            <div class="kpi-label">All Auto-Listed Docs</div>
            <div class="kpi-value fs-4"><?= $kpiTotal ?></div>
            <div class="small text-muted">Across all ERP modules</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl">
        <div class="kpi-card">
            <div class="kpi-label">Staff (DL / NIC / NTC)</div>
            <div class="kpi-value fs-4 text-primary"><?= $kpiStaffComp ?></div>
            <div class="small text-muted">Crew licences &amp; IDs</div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl">
        <div class="kpi-card">
            <div class="kpi-label">Bus Permits &amp; Docs</div>
            <div class="kpi-value fs-4" style="color:#0284C7"><?= $kpiBusComp ?></div>
            <div class="small text-muted">NTC, Ins., Fit., Rev.</div>
        </div>
    </div>
    <div class="col-6 col-md-6 col-xl">
        <div class="kpi-card accent-green">
            <div class="kpi-label">Files Ready to View</div>
            <div class="kpi-value fs-4 text-success"><?= $kpiWithFile ?></div>
            <div class="small text-muted">PDF / JPG / PNG scans</div>
        </div>
    </div>
    <div class="col-12 col-md-6 col-xl">
        <div class="kpi-card <?= $kpiAlerts > 0 ? 'accent-red' : 'accent-green' ?>">
            <div class="kpi-label">Expiry Alerts (&le;30d)</div>
            <div class="kpi-value fs-4 <?= $kpiAlerts > 0 ? 'text-danger' : 'text-success' ?>"><?= $kpiAlerts ?></div>
            <div class="small text-muted"><a href="<?= e(url('admin/documents/compliance.php')) ?>" class="text-decoration-none">Open tracker &rarr;</a></div>
        </div>
    </div>
</div>

<!-- Top Actions -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="small text-muted">
        <i class="fa-solid fa-wand-magic-sparkles text-primary me-1"></i>
        Auto-syncs <strong>DL, NIC, NTC, NTC DL, EPF/ETF, Bus Permits, Daily Ops Slips, Fuel, Tyres, Maintenance, Cheques, Bank Slips &amp; Manual Uploads</strong>.
    </div>
    <div class="d-flex flex-wrap gap-2">
        <form method="post" class="d-inline">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="sync_all">
            <button type="submit" class="btn btn-outline-primary btn-sm fw-semibold" title="Force re-sync all documents into DB"><i class="fa-solid fa-arrows-rotate me-1"></i>Sync All Now</button>
        </form>
        <a href="<?= e(url('admin/documents/compliance.php')) ?>" class="btn btn-outline-primary btn-sm fw-semibold"><i class="fa-solid fa-shield-halved me-1"></i>Expiry Alerts</a>
        <a href="<?= e(url('admin/documents/index.php' . $buildQs(['export' => 'csv']))) ?>" class="btn btn-success btn-sm fw-semibold"><i class="fa-solid fa-file-csv me-1"></i>Export CSV</a>
        <button class="btn jcc-doc-grad btn-sm fw-bold" id="btnNewDoc" data-bs-toggle="modal" data-bs-target="#docModal"><i class="fa-solid fa-plus me-1"></i>Upload Document</button>
    </div>
</div>

<!-- Filter Bar -->
<div class="erp-panel mb-3">
    <form method="get" class="p-3 row g-2 align-items-end">
        <div class="col-12 col-md-3">
            <label class="form-label small fw-semibold mb-1">Search</label>
            <input type="text" name="q" value="<?= e($q) ?>" class="form-control form-control-sm" placeholder="DL, NIC, NTC, name, bus, ref...">
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small fw-semibold mb-1">Category</label>
            <select name="cat" class="form-select form-select-sm">
                <option value="">All Categories</option>
                <?php foreach ($catOptions as $ck => $cl): ?>
                    <option value="<?= e($ck) ?>" <?= $fCat === $ck ? 'selected' : '' ?>><?= e($cl) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small fw-semibold mb-1">Source Module</label>
            <select name="source" class="form-select form-select-sm">
                <option value="">All Sources</option>
                <?php foreach ($srcOptions as $sk => $sl): ?>
                    <option value="<?= e($sk) ?>" <?= $fSource === $sk ? 'selected' : '' ?>><?= e($sl) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small fw-semibold mb-1">File Scan</label>
            <select name="file" class="form-select form-select-sm">
                <option value="">All Records</option>
                <option value="yes" <?= $fFile === 'yes' ? 'selected' : '' ?>>With Uploaded File</option>
                <option value="no" <?= $fFile === 'no' ? 'selected' : '' ?>>Record Only (No Scan)</option>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small fw-semibold mb-1">Expiry Status</label>
            <select name="status" class="form-select form-select-sm">
                <option value="">All Status</option>
                <option value="alert" <?= $fStatus === 'alert' ? 'selected' : '' ?>>All Alerts (&le;30d / Exp)</option>
                <option value="expired" <?= $fStatus === 'expired' ? 'selected' : '' ?>>Expired</option>
                <option value="expiring_7" <?= $fStatus === 'expiring_7' ? 'selected' : '' ?>>Expiring &le; 7 Days</option>
                <option value="expiring_30" <?= $fStatus === 'expiring_30' ? 'selected' : '' ?>>Expiring &le; 30 Days</option>
                <option value="valid" <?= $fStatus === 'valid' ? 'selected' : '' ?>>Valid</option>
            </select>
        </div>
        <div class="col-12 col-md-1 d-flex gap-1">
            <button type="submit" class="btn jcc-doc-grad btn-sm w-100 fw-semibold"><i class="fa-solid fa-filter"></i></button>
            <a href="<?= e(url('admin/documents/index.php')) ?>" class="btn btn-light border btn-sm" title="Reset"><i class="fa-solid fa-rotate-left"></i></a>
        </div>
    </form>
</div>

<!-- Quick Category Pills -->
<div class="d-flex flex-wrap gap-2 mb-3">
    <?php
    $quick = [
        ['', 'All (' . $kpiTotal . ')'],
        ['driver_licence', 'DL'],
        ['conductor_licence', 'NTC DL'],
        ['nic', 'NIC'],
        ['ntc_permit', 'NTC'],
        ['revenue_licence', 'Rev. Licence'],
        ['insurance', 'Insurance'],
        ['fitness', 'Fitness'],
        ['ops_doc', 'Daily Ops'],
        ['fuel_receipt', 'Fuel'],
        ['tyre_bill', 'Tyre / Dag'],
        ['maintenance_doc', 'Maintenance'],
        ['cheque_bank', 'Cheques & Bank'],
    ];
    foreach ($quick as $qp):
        $active = ($fCat === $qp[0]);
    ?>
        <a href="<?= e(url('admin/documents/index.php' . $buildQs(['cat' => $qp[0], 'page' => '']))) ?>"
           class="btn btn-sm rounded-pill <?= $active ? 'jcc-doc-grad fw-bold' : 'btn-light border' ?>"><?= e($qp[1]) ?></a>
    <?php endforeach; ?>
</div>

<!-- Auto-Listed Document Repository Table -->
<div class="erp-panel">
    <div class="erp-panel-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h6 class="mb-0"><i class="fa-solid fa-folder-open me-2 text-primary"></i>Document Repository (Showing <?= count($pageRows) ?> of <?= $totalFiltered ?>)</h6>
        <span class="small text-muted">Page <?= $page ?> of <?= $totalPages ?></span>
    </div>
    <div class="table-responsive">
        <table class="table table-erp table-hover mb-0">
            <thead>
                <tr>
                    <th>Title / Entity</th>
                    <th>Category</th>
                    <th>Source</th>
                    <th>Doc No.</th>
                    <th>Issued / Date</th>
                    <th>Expiry</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$pageRows): ?>
                    <tr><td colspan="8" class="text-center py-4 text-muted">No matching documents found. Try clearing filters or upload a document.</td></tr>
                <?php endif; ?>
                <?php foreach ($pageRows as $d):
                    $al = $d['alert'];
                    $pillCls = match ($d['category_key']) {
                        'driver_licence', 'conductor_licence' => 'doc-cat-dl',
                        'nic', 'employee_doc'                 => 'doc-cat-nic',
                        'ntc_permit', 'revenue_licence', 'insurance', 'fitness' => 'doc-cat-ntc',
                        'cheque_bank', 'financial_doc', 'fuel_receipt'          => 'doc-cat-fin',
                        default                               => 'doc-cat-def',
                    };
                ?>
                    <tr>
                        <td>
                            <div class="fw-semibold"><?= e($d['title']) ?></div>
                            <div class="small text-muted">
                                <?= e($d['entity_label']) ?>
                                <?php if (!$d['has_file'] && $d['notes']): ?> &bull; <span class="text-warning-emphasis"><?= e($d['notes']) ?></span><?php endif; ?>
                            </div>
                        </td>
                        <td><span class="doc-cat-pill <?= $pillCls ?>"><?= e($d['category_label']) ?></span></td>
                        <td class="small text-nowrap"><?= e($d['source_label']) ?></td>
                        <td class="small fw-semibold"><?= e($d['doc_no'] ?: '—') ?></td>
                        <td class="small text-nowrap"><?= $d['issue_date'] ? e(format_date($d['issue_date'])) : '—' ?></td>
                        <td class="small text-nowrap"><?= $d['expiry_date'] ? e(format_date($d['expiry_date'])) : '—' ?></td>
                        <td>
                            <?php if ($d['expiry_date']): ?>
                                <span class="badge bg-<?= e($al['class']) ?>"><?= e($al['label']) ?></span>
                            <?php elseif ($d['has_file']): ?>
                                <span class="badge bg-success-subtle text-success">File Ready</span>
                            <?php else: ?>
                                <span class="badge bg-light text-dark border">Recorded</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end text-nowrap">
                            <?php if ($d['has_file']): ?>
                                <a href="<?= e($d['file_url']) ?>" target="_blank" class="btn btn-sm btn-light border" title="View File"><i class="fa-solid fa-eye"></i></a>
                                <a href="<?= e($d['file_url']) ?>" download class="btn btn-sm btn-outline-primary" title="Download File"><i class="fa-solid fa-download"></i></a>
                            <?php endif; ?>
                            <?php if ($d['is_manual']): ?>
                                <button type="button" class="btn btn-sm btn-outline-primary btn-edit-doc" data-d='<?= e(json_encode($d['manual_payload'], JSON_HEX_APOS | JSON_HEX_QUOT)) ?>' title="Edit"><i class="fa-solid fa-pen"></i></button>
                                <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="doc_id" value="<?= (int)$d['manual_id'] ?>"><button type="submit" class="btn btn-sm btn-outline-danger" title="Delete" data-confirm="Delete <?= e($d['title']) ?>? This cannot be undone."><i class="fa-solid fa-trash"></i></button></form>
                            <?php elseif (!empty($d['manage_url'])): ?>
                                <a href="<?= e($d['manage_url']) ?>" class="btn btn-sm btn-outline-secondary" title="Open in <?= e($d['source_label']) ?>"><i class="fa-solid fa-arrow-up-right-from-square"></i></a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($totalPages > 1): ?>
        <div class="p-3 border-top d-flex justify-content-between align-items-center">
            <div class="small text-muted">Showing <?= (($page - 1) * $perPage) + 1 ?>–<?= min($page * $perPage, $totalFiltered) ?> of <?= $totalFiltered ?></div>
            <div class="d-flex gap-2">
                <?php if ($page > 1): ?><a href="<?= e(url('admin/documents/index.php' . $buildQs(['page' => $page - 1]))) ?>" class="btn btn-sm btn-outline-primary">&larr; Prev</a><?php endif; ?>
                <?php if ($page < $totalPages): ?><a href="<?= e(url('admin/documents/index.php' . $buildQs(['page' => $page + 1]))) ?>" class="btn btn-sm jcc-doc-grad">Next &rarr;</a><?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Upload / Edit Manual Document Modal -->
<div class="modal fade" id="docModal" tabindex="-1"><div class="modal-dialog"><form method="post" enctype="multipart/form-data" class="modal-content" id="docForm">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="doc_id" id="dmId" value="">
    <div class="modal-header jcc-doc-grad"><h5 class="modal-title fw-bold" id="dmTitle">Upload Document</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
    <div class="modal-body row g-3">
        <div class="col-12"><label class="form-label small fw-semibold">Title *</label><input type="text" name="title" id="dmTit" class="form-control" required></div>
        <div class="col-md-6"><label class="form-label small fw-semibold">Category</label>
            <select name="category" id="dmCat" class="form-select">
                <option value="bus_registration">Bus Registration</option><option value="ntc_permit">NTC Permit</option><option value="revenue_licence">Revenue Licence</option>
                <option value="insurance">Insurance</option><option value="fitness">Fitness Certificate</option><option value="driver_licence">Driver Licence (DL)</option>
                <option value="conductor_licence">Conductor Licence (NTC DL)</option><option value="employee_doc">Employee Document (NIC / EPF)</option><option value="financial_doc">Financial Document</option><option value="other">Other</option>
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
    <div class="modal-footer"><button class="btn btn-light border" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn jcc-doc-grad fw-bold" id="dmSaveBtn" type="submit">Upload</button></div>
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
