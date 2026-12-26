<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('website.manage');

$pageTitle = 'Website Management (CMS)';
$tab = $_GET['tab'] ?? 'content';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'save_content') {
        $stmt = db()->prepare('UPDATE website_content SET content=?, updated_by=? WHERE content_key=?');
        foreach (($_POST['content'] ?? []) as $k => $v) {
            $stmt->execute([trim((string)$v), current_user()['id'], (string)$k]);
        }
        audit_log('update_cms_content', 'website');
        set_flash('success', 'Website content updated live.');
        redirect('admin/settings/website.php?tab=content');
    } elseif ($action === 'add_faq') {
        $maxOrd = (int)db()->query('SELECT COALESCE(MAX(sort_order),0)+1 FROM faqs')->fetchColumn();
        db()->prepare('INSERT INTO faqs (category, question, answer, sort_order) VALUES (?,?,?,?)')
            ->execute([trim($_POST['category']), trim($_POST['question']), trim($_POST['answer']), $maxOrd]);
        set_flash('success', 'FAQ added.');
        redirect('admin/settings/website.php?tab=faqs');
    } elseif ($action === 'delete_faq') {
        db()->prepare('DELETE FROM faqs WHERE id=?')->execute([(int)$_POST['faq_id']]);
        set_flash('success', 'FAQ deleted.');
        redirect('admin/settings/website.php?tab=faqs');
    } elseif ($action === 'save_division') {
        db()->prepare('UPDATE business_divisions SET name=?, tagline=?, description=? WHERE id=?')
            ->execute([trim($_POST['name']), trim($_POST['tagline']), trim($_POST['description']), (int)$_POST['division_id']]);
        set_flash('success', 'Business division updated.');
        redirect('admin/settings/website.php?tab=divisions');
    }
}

$contents = db()->query('SELECT * FROM website_content ORDER BY section ASC, id ASC')->fetchAll();
$faqs = db()->query('SELECT * FROM faqs ORDER BY sort_order ASC, id ASC')->fetchAll();
$divisions = db()->query('SELECT * FROM business_divisions ORDER BY sort_order ASC, id ASC')->fetchAll();
$messages = db()->query('SELECT * FROM contact_enquiries ORDER BY created_at DESC LIMIT 50')->fetchAll();
require dirname(__DIR__) . '/includes/header.php';
?>
<ul class="nav nav-tabs mb-4">
    <li class="nav-item"><a class="nav-link <?= $tab==='content'?'active':'' ?>" href="?tab=content">Pages &amp; Policies</a></li>
    <li class="nav-item"><a class="nav-link <?= $tab==='divisions'?'active':'' ?>" href="?tab=divisions">Business Divisions</a></li>
    <li class="nav-item"><a class="nav-link <?= $tab==='faqs'?'active':'' ?>" href="?tab=faqs">FAQs (Drag Reorder)</a></li>
    <li class="nav-item"><a class="nav-link <?= $tab==='messages'?'active':'' ?>" href="?tab=messages">Contact Messages (<?= count($messages) ?>)</a></li>
</ul>

<?php if ($tab === 'content'): ?>
<form method="post" class="erp-panel">
    <?= csrf_field() ?><input type="hidden" name="action" value="save_content">
    <div class="erp-panel-header"><h6>Editable Corporate Text, Announcements &amp; Policies</h6><button class="btn btn-primary btn-sm fw-bold">Save All Changes</button></div>
    <div class="erp-panel-body row g-3">
        <?php foreach ($contents as $c): ?>
            <div class="col-12">
                <label class="form-label small fw-bold"><?= e($c['title']) ?> <span class="badge bg-light text-dark border ms-1"><?= e($c['section']) ?></span></label>
                <textarea name="content[<?= e($c['content_key']) ?>]" class="form-control" rows="3"><?= e($c['content']) ?></textarea>
            </div>
        <?php endforeach; ?>
    </div>
</form>

<?php elseif ($tab === 'divisions'): ?>
<div class="row g-3">
    <?php foreach ($divisions as $d): ?>
        <div class="col-lg-6">
            <form method="post" class="erp-panel p-3 h-100">
                <?= csrf_field() ?><input type="hidden" name="action" value="save_division"><input type="hidden" name="division_id" value="<?= (int)$d['id'] ?>">
                <div class="mb-2"><label class="form-label small fw-semibold">Name</label><input type="text" name="name" class="form-control form-control-sm" value="<?= e($d['name']) ?>"></div>
                <div class="mb-2"><label class="form-label small fw-semibold">Tagline</label><input type="text" name="tagline" class="form-control form-control-sm" value="<?= e($d['tagline']) ?>"></div>
                <div class="mb-2"><label class="form-label small fw-semibold">Description</label><textarea name="description" class="form-control form-control-sm" rows="2"><?= e($d['description']) ?></textarea></div>
                <button class="btn btn-primary btn-sm">Update</button>
            </form>
        </div>
    <?php endforeach; ?>
</div>

<?php elseif ($tab === 'faqs'): ?>
<div class="erp-panel mb-4">
    <div class="erp-panel-header"><h6>Add FAQ</h6></div>
    <form method="post" class="erp-panel-body row g-2">
        <?= csrf_field() ?><input type="hidden" name="action" value="add_faq">
        <div class="col-md-4"><input type="text" name="category" class="form-control form-control-sm" placeholder="Category" required></div>
        <div class="col-md-8"><input type="text" name="question" class="form-control form-control-sm" placeholder="Question" required></div>
        <div class="col-md-10"><textarea name="answer" class="form-control form-control-sm" rows="2" placeholder="Answer" required></textarea></div>
        <div class="col-md-2 d-flex align-items-end"><button class="btn btn-primary btn-sm w-100">Add FAQ</button></div>
    </form>
</div>
<div class="erp-panel">
    <div class="erp-panel-header"><h6>Manage FAQs (Drag to Reorder)</h6></div>
    <div class="erp-panel-body" id="sortableFaqs">
        <?php foreach ($faqs as $f): ?>
            <div class="draggable-item" data-id="<?= (int)$f['id'] ?>">
                <div class="small">
                    <i class="fa-solid fa-grip-vertical text-muted me-2"></i>
                    <span class="badge bg-primary order-badge me-1"><?= (int)$f['sort_order'] ?></span>
                    <span class="badge bg-light text-dark border me-1"><?= e($f['category']) ?></span>
                    <strong><?= e($f['question']) ?></strong>
                </div>
                <form method="post" data-confirm="Delete FAQ?">
                    <?= csrf_field() ?><input type="hidden" name="action" value="delete_faq"><input type="hidden" name="faq_id" value="<?= (int)$f['id'] ?>">
                    <button class="btn btn-sm btn-outline-danger py-0 px-2"><i class="fa-solid fa-trash"></i></button>
                </form>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php $extraScripts = "<script>window.initSortableList(document.getElementById('sortableFaqs'), " . json_encode(url('api/reorder.php')) . ", { type:'faqs' });</script>"; ?>

<?php else: ?>
<div class="erp-panel">
    <div class="erp-panel-header"><h6>Customer Contact Enquiries</h6></div>
    <div class="table-responsive"><table class="table table-erp mb-0">
        <thead><tr><th>Date</th><th>Name / Phone</th><th>Subject</th><th>Message</th></tr></thead>
        <tbody>
            <?php foreach ($messages as $m): ?>
                <tr><td class="small text-nowrap"><?= e($m['created_at']) ?></td><td class="small"><strong><?= e($m['name']) ?></strong><br><?= e($m['phone']) ?></td><td class="small fw-semibold"><?= e($m['subject']) ?></td><td class="small"><?= e($m['message']) ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$messages): ?><tr><td colspan="4" class="text-center py-4 text-muted">No contact messages yet.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</div>
<?php endif; ?>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
