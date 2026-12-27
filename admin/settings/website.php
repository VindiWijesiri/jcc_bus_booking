<?php
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('website.manage');

$pageTitle = 'Website Management (CMS)';
$tab = $_GET['tab'] ?? 'content';
ensure_homepage_banners_table();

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
    } elseif ($action === 'delete_review') {
        ensure_testimonials_table();
        $reviewId = (int)($_POST['review_id'] ?? 0);
        db()->prepare('DELETE FROM testimonials WHERE id=?')->execute([$reviewId]);
        audit_log('delete_testimonial', 'website', $reviewId);
        set_flash('success', 'Review deleted.');
        redirect('admin/settings/website.php?tab=reviews');
    } elseif ($action === 'save_division') {
        db()->prepare('UPDATE business_divisions SET name=?, tagline=?, description=? WHERE id=?')
            ->execute([trim($_POST['name']), trim($_POST['tagline']), trim($_POST['description']), (int)$_POST['division_id']]);
        set_flash('success', 'Business division updated.');
        redirect('admin/settings/website.php?tab=divisions');
    } elseif ($action === 'upload_banner') {
        try {
            $video = handle_upload('banner_video', 'banners', ['mp4', 'webm'], MAX_VIDEO_UPLOAD_BYTES);
            if (!$video) {
                throw new RuntimeException('Please choose an MP4 or WebM video file.');
            }
            $poster = handle_upload('banner_poster', 'banners', ['jpg', 'jpeg', 'png', 'webp']);
            $title = trim((string)($_POST['title'] ?? ''));
            if ($title === '') {
                $title = 'Banner ' . date('Y-m-d H:i');
            }
            $makeActive = !empty($_POST['make_active']);
            $maxOrd = (int)db()->query('SELECT COALESCE(MAX(sort_order),0)+1 FROM homepage_banners')->fetchColumn();
            if ($makeActive) {
                db()->exec('UPDATE homepage_banners SET is_active = 0');
            }
            db()->prepare(
                'INSERT INTO homepage_banners (title, video_path, poster_path, is_active, sort_order, created_by) VALUES (?,?,?,?,?,?)'
            )->execute([
                $title,
                $video,
                $poster,
                $makeActive ? 1 : 0,
                $maxOrd,
                current_user()['id'] ?? null,
            ]);
            // If this is the first banner, activate it automatically
            $count = (int)db()->query('SELECT COUNT(*) FROM homepage_banners')->fetchColumn();
            if ($count === 1) {
                db()->exec('UPDATE homepage_banners SET is_active = 1');
            }
            audit_log('upload_banner_video', 'website', null, null, ['path' => $video, 'title' => $title]);
            set_flash('success', 'Banner video uploaded' . ($makeActive || $count === 1 ? ' and set live on the homepage.' : '.'));
        } catch (Throwable $e) {
            set_flash('danger', $e->getMessage());
        }
        redirect('admin/settings/website.php?tab=banners');
    } elseif ($action === 'activate_banner') {
        $id = (int)($_POST['banner_id'] ?? 0);
        $exclusive = !empty($_POST['exclusive']);
        if ($id > 0) {
            if ($exclusive) {
                db()->exec('UPDATE homepage_banners SET is_active = 0');
                db()->prepare('UPDATE homepage_banners SET is_active = 1 WHERE id = ?')->execute([$id]);
                set_flash('success', 'Homepage banner swapped to the selected video.');
            } else {
                db()->prepare('UPDATE homepage_banners SET is_active = 1 WHERE id = ?')->execute([$id]);
                set_flash('success', 'Banner added to the live rotation.');
            }
            audit_log('activate_banner_video', 'website', $id);
        }
        redirect('admin/settings/website.php?tab=banners');
    } elseif ($action === 'deactivate_banner') {
        $id = (int)($_POST['banner_id'] ?? 0);
        if ($id > 0) {
            db()->prepare('UPDATE homepage_banners SET is_active = 0 WHERE id = ?')->execute([$id]);
            audit_log('deactivate_banner_video', 'website', $id);
            set_flash('success', 'Banner removed from the live homepage.');
        }
        redirect('admin/settings/website.php?tab=banners');
    } elseif ($action === 'delete_banner') {
        $id = (int)($_POST['banner_id'] ?? 0);
        $row = db()->prepare('SELECT * FROM homepage_banners WHERE id = ?');
        $row->execute([$id]);
        $banner = $row->fetch();
        if ($banner) {
            foreach (['video_path', 'poster_path'] as $col) {
                $rel = (string)($banner[$col] ?? '');
                if ($rel !== '' && is_file(ROOT_PATH . '/' . $rel)) {
                    @unlink(ROOT_PATH . '/' . $rel);
                }
            }
            db()->prepare('DELETE FROM homepage_banners WHERE id = ?')->execute([$id]);
            audit_log('delete_banner_video', 'website', $id, $banner);
            set_flash('success', 'Banner video deleted.');
        }
        redirect('admin/settings/website.php?tab=banners');
    } elseif ($action === 'save_banner_rotation') {
        $seconds = max(8, min(120, (int)($_POST['rotation_seconds'] ?? 18)));
        set_setting('hero_banner_rotation_seconds', (string)$seconds, 'website');
        set_flash('success', 'Banner swap interval saved (' . $seconds . 's).');
        redirect('admin/settings/website.php?tab=banners');
    }
}

$contents = db()->query('SELECT * FROM website_content ORDER BY section ASC, id ASC')->fetchAll();
$faqs = db()->query('SELECT * FROM faqs ORDER BY sort_order ASC, id ASC')->fetchAll();
$divisions = db()->query('SELECT * FROM business_divisions ORDER BY sort_order ASC, id ASC')->fetchAll();
$messages = db()->query('SELECT * FROM contact_enquiries ORDER BY created_at DESC LIMIT 50')->fetchAll();
$banners = db()->query('SELECT * FROM homepage_banners ORDER BY is_active DESC, sort_order ASC, id DESC')->fetchAll();
$rotationSeconds = (int)get_setting('hero_banner_rotation_seconds', '18');
require dirname(__DIR__) . '/includes/header.php';
?>
<ul class="nav nav-tabs mb-4">
    <li class="nav-item"><a class="nav-link <?= $tab==='content'?'active':'' ?>" href="?tab=content">Pages &amp; Policies</a></li>
    <li class="nav-item"><a class="nav-link <?= $tab==='banners'?'active':'' ?>" href="?tab=banners">Banner Videos</a></li>
    <li class="nav-item"><a class="nav-link <?= $tab==='divisions'?'active':'' ?>" href="?tab=divisions">Business Divisions</a></li>
    <li class="nav-item"><a class="nav-link <?= $tab==='faqs'?'active':'' ?>" href="?tab=faqs">FAQs (Drag Reorder)</a></li>
    <li class="nav-item"><a class="nav-link <?= $tab==='reviews'?'active':'' ?>" href="?tab=reviews">Reviews</a></li>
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

<?php elseif ($tab === 'banners'): ?>
<div class="row g-4">
    <div class="col-lg-5">
        <form method="post" enctype="multipart/form-data" class="erp-panel">
            <?= csrf_field() ?><input type="hidden" name="action" value="upload_banner">
            <div class="erp-panel-header"><h6><i class="fa-solid fa-cloud-arrow-up me-2 text-primary"></i>Upload Banner Video</h6></div>
            <div class="erp-panel-body row g-3">
                <div class="col-12">
                    <label class="form-label small fw-semibold">Title</label>
                    <input type="text" name="title" class="form-control" placeholder="e.g. Express Highway Sunset" maxlength="150">
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold">Video file (MP4 / WebM, max 50 MB)</label>
                    <input type="file" name="banner_video" class="form-control" accept="video/mp4,video/webm,.mp4,.webm" required>
                    <div class="form-text">Prefer short muted clips (10–30s) for fast homepage loading.</div>
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold">Poster image (optional)</label>
                    <input type="file" name="banner_poster" class="form-control" accept=".jpg,.jpeg,.png,.webp">
                </div>
                <div class="col-12">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="make_active" value="1" id="makeActive" checked>
                        <label class="form-check-label small" for="makeActive">Set as live homepage banner (swap now)</label>
                    </div>
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary fw-semibold"><i class="fa-solid fa-upload me-1"></i>Upload Video</button>
                </div>
            </div>
        </form>

        <form method="post" class="erp-panel mt-4">
            <?= csrf_field() ?><input type="hidden" name="action" value="save_banner_rotation">
            <div class="erp-panel-header"><h6><i class="fa-solid fa-rotate me-2 text-warning"></i>Auto-Swap Settings</h6></div>
            <div class="erp-panel-body row g-3 align-items-end">
                <div class="col-md-8">
                    <label class="form-label small fw-semibold">Seconds between live banners</label>
                    <input type="number" name="rotation_seconds" class="form-control" min="8" max="120" value="<?= (int)$rotationSeconds ?>">
                    <div class="form-text">Used when 2+ banners are marked Live.</div>
                </div>
                <div class="col-md-4">
                    <button class="btn btn-outline-primary w-100">Save</button>
                </div>
            </div>
        </form>
    </div>

    <div class="col-lg-7">
        <div class="erp-panel">
            <div class="erp-panel-header">
                <h6><i class="fa-solid fa-film me-2"></i>Banner Library</h6>
                <a href="<?= e(url('index.php')) ?>" target="_blank" class="btn btn-sm btn-outline-secondary">Preview Homepage</a>
            </div>
            <div class="erp-panel-body">
                <?php if (!$banners): ?>
                    <div class="text-center text-muted py-5">
                        <i class="fa-solid fa-video fa-2x mb-3 d-block opacity-50"></i>
                        No banner videos yet. Upload one to replace the default homepage clip.
                    </div>
                <?php else: ?>
                    <div class="row g-3">
                        <?php foreach ($banners as $b):
                            $videoOk = is_file(ROOT_PATH . '/' . $b['video_path']);
                            $poster = !empty($b['poster_path']) && is_file(ROOT_PATH . '/' . $b['poster_path'])
                                ? url($b['poster_path'])
                                : '';
                        ?>
                            <div class="col-12">
                                <div class="border rounded-3 p-3 <?= (int)$b['is_active'] === 1 ? 'border-success bg-success bg-opacity-10' : '' ?>">
                                    <div class="row g-3 align-items-center">
                                        <div class="col-md-5">
                                            <?php if ($videoOk): ?>
                                                <video class="w-100 rounded-2 bg-dark" style="max-height:160px;object-fit:cover" controls muted playsinline <?= $poster ? 'poster="' . e($poster) . '"' : '' ?>>
                                                    <source src="<?= e(url($b['video_path'])) ?>" type="<?= str_ends_with(strtolower($b['video_path']), '.webm') ? 'video/webm' : 'video/mp4' ?>">
                                                </video>
                                            <?php else: ?>
                                                <div class="bg-light rounded-2 text-muted small p-4 text-center">File missing on disk</div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="col-md-7">
                                            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                                <strong><?= e($b['title'] ?: 'Untitled banner') ?></strong>
                                                <?php if ((int)$b['is_active'] === 1): ?>
                                                    <span class="badge bg-success">LIVE</span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary">Library</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="small text-muted mb-3">Uploaded <?= e($b['created_at']) ?></div>
                                            <div class="d-flex flex-wrap gap-2">
                                                <?php if ((int)$b['is_active'] !== 1): ?>
                                                    <form method="post">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="action" value="activate_banner">
                                                        <input type="hidden" name="banner_id" value="<?= (int)$b['id'] ?>">
                                                        <input type="hidden" name="exclusive" value="1">
                                                        <button class="btn btn-sm btn-success"><i class="fa-solid fa-bolt me-1"></i>Swap Live</button>
                                                    </form>
                                                    <form method="post">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="action" value="activate_banner">
                                                        <input type="hidden" name="banner_id" value="<?= (int)$b['id'] ?>">
                                                        <button class="btn btn-sm btn-outline-success">Add to Rotation</button>
                                                    </form>
                                                <?php else: ?>
                                                    <form method="post">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="action" value="deactivate_banner">
                                                        <input type="hidden" name="banner_id" value="<?= (int)$b['id'] ?>">
                                                        <button class="btn btn-sm btn-outline-warning">Remove from Live</button>
                                                    </form>
                                                <?php endif; ?>
                                                <form method="post" data-confirm="Delete this banner video permanently?">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="delete_banner">
                                                    <input type="hidden" name="banner_id" value="<?= (int)$b['id'] ?>">
                                                    <button class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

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

<?php elseif ($tab === 'reviews'):
    ensure_testimonials_table();
    $reviewRows = db()->query('SELECT * FROM testimonials ORDER BY id DESC')->fetchAll();
?>
<div class="erp-panel">
    <div class="erp-panel-header"><h6>Homepage Reviews</h6></div>
    <div class="erp-panel-body">
        <?php if (!$reviewRows): ?>
            <p class="text-muted mb-0">No reviews yet. New reviews submitted on the homepage appear here.</p>
        <?php else: ?>
            <div class="d-grid gap-3">
                <?php foreach ($reviewRows as $review): ?>
                    <div class="d-flex justify-content-between gap-3 border rounded-3 p-3">
                        <div>
                            <strong><?= e($review['author_name']) ?></strong>
                            <span class="text-warning ms-2"><?= str_repeat('★', (int)$review['rating']) ?></span>
                            <?php if ($review['author_place'] !== ''): ?><div class="small text-muted"><?= e($review['author_place']) ?></div><?php endif; ?>
                            <p class="mb-0 mt-1"><?= e($review['review_text']) ?></p>
                            <div class="small text-muted mt-1"><?= e($review['created_at']) ?></div>
                        </div>
                        <form method="post" data-confirm="Delete this review?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete_review">
                            <input type="hidden" name="review_id" value="<?= (int)$review['id'] ?>">
                            <button class="btn btn-sm btn-outline-danger">Delete</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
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
