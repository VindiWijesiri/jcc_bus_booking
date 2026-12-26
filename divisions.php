<?php
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Our Business Divisions – ' . COMPANY_NAME;
$divisions = db()->query('SELECT * FROM business_divisions WHERE is_active = 1 ORDER BY sort_order ASC, id ASC')->fetchAll();
require __DIR__ . '/includes/header.php';
?>
<div class="jcc-page-header">
    <div class="container">
        <h1>Our Business Divisions</h1>
        <p class="mb-0 opacity-75">A diversified portfolio serving individuals, families, entrepreneurs, and organisations across Sri Lanka.</p>
    </div>
</div>
<div class="container py-5">
    <div class="row g-4">
        <?php foreach ($divisions as $div): ?>
            <div class="col-md-6 col-lg-4" id="<?= e(strtolower(preg_replace('/[^a-z0-9]+/i', '-', $div['name']))) ?>">
                <div class="jcc-card division-card p-4 h-100 d-flex flex-column">
                    <div class="d-flex justify-content-between align-items-start">
                        <div class="division-icon"><i class="<?= e($div['icon_class']) ?>"></i></div>
                        <?php if ((int)$div['is_featured'] === 1): ?>
                            <span class="badge bg-warning-subtle text-dark border border-warning">Featured</span>
                        <?php endif; ?>
                    </div>
                    <h5 class="fw-bold mb-1" style="color:var(--jcc-navy)"><?= e($div['name']) ?></h5>
                    <div class="small fw-semibold text-warning mb-2"><?= e($div['tagline']) ?></div>
                    <p class="small text-muted flex-grow-1"><?= e($div['description']) ?></p>
                    <div class="pt-2 border-top d-flex justify-content-between align-items-center">
                        <?php if ($div['link_url'] && !str_contains($div['link_url'], 'divisions.php')): ?>
                            <a href="<?= e(url($div['link_url'])) ?>" class="btn btn-jcc-navy btn-sm">Open Division</a>
                        <?php else: ?>
                            <a href="<?= e(url('contact.php?subject=' . urlencode('Enquiry: ' . $div['name']))) ?>" class="btn btn-outline-primary btn-sm">Make Enquiry</a>
                        <?php endif; ?>
                        <span class="small text-muted"><i class="fa-solid fa-phone me-1"></i><?= e(get_setting('company_phone', COMPANY_PHONE)) ?></span>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
