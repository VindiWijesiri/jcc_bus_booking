<?php
require_once __DIR__ . '/includes/bootstrap.php';

$pageTitle = 'Our Business Divisions – ' . COMPANY_NAME;
$divisions = db()->query('SELECT * FROM business_divisions WHERE is_active = 1 ORDER BY sort_order ASC, id ASC')->fetchAll();
$sitePhone = get_setting('company_phone', COMPANY_PHONE);
$siteAddress = get_setting('company_address', COMPANY_ADDRESS);

require __DIR__ . '/includes/header.php';
?>
<link href="<?= e(url('assets/css/about.css?v=7')) ?>" rel="stylesheet">

<!-- FULL-BLEED CUSTOM BANNER HERO -->
<section class="jcc-about-hero">
    <div class="jcc-about-hero-bg" aria-hidden="true">
        <img src="<?= e(url('assets/images/divisions-banner.jpg')) ?>" alt="Jayathissa Lanka Business Divisions">
        <div class="jcc-about-hero-scrim"></div>
    </div>
    <div class="container jcc-about-hero-inner">
        <span class="jcc-about-eyebrow">
            <span class="jcc-intro-badge-dot"></span>Business Portfolio
        </span>
        <h1>Our 12 Specialised Business Divisions</h1>
        <p class="jcc-about-hero-lead">From passenger transportation and electronics to retail, agriculture, IT, automotive care, and digital payments — united under one trusted Sri Lankan corporate identity.</p>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= e(url('express.php')) ?>" class="btn btn-jcc-gold px-4">
                <i class="fa-solid fa-bus me-2"></i>Jayathissa Lanka Express
            </a>
            <a href="<?= e(url('contact.php')) ?>" class="btn btn-jcc-ghost px-4">
                <i class="fa-solid fa-envelope me-2"></i>Make an Enquiry
            </a>
        </div>
        <div class="jcc-about-hero-meta">
            <span><i class="fa-solid fa-layer-group"></i><?= count($divisions) ?> Active Divisions</span>
            <span><i class="fa-solid fa-certificate"></i>Reg. No: PV 00284276</span>
            <span><i class="fa-solid fa-phone"></i><?= e($sitePhone) ?></span>
        </div>
    </div>
</section>

<!-- FILTERABLE DIVISIONS DIRECTORY -->
<section class="jcc-about-band-alt">
    <div class="container">
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
            <div>
                <span class="jcc-intro-badge mb-2"><span class="jcc-intro-badge-dot"></span>Directory</span>
                <h2 class="section-title display-heading mb-0">Explore Our Sectors</h2>
            </div>
            <div class="jcc-filter-bar" id="divFilterBar">
                <button type="button" class="jcc-filter-chip is-active" data-filter="all">All (<?= count($divisions) ?>)</button>
                <button type="button" class="jcc-filter-chip" data-filter="featured">Featured</button>
                <button type="button" class="jcc-filter-chip" data-filter="mobility">Transport &amp; Auto</button>
                <button type="button" class="jcc-filter-chip" data-filter="tech">Tech &amp; Digital</button>
                <button type="button" class="jcc-filter-chip" data-filter="retail">Retail &amp; Lifestyle</button>
            </div>
        </div>

        <div class="row g-3 g-lg-4" id="divisionsGrid">
            <?php
            $divPalette = [
                1  => ['#8B6CFF', '#6D4DFF', 'rgba(109,77,255,0.42)'],
                2  => ['#34D399', '#16A34A', 'rgba(22,163,74,0.42)'],
                3  => ['#F472B6', '#EC4899', 'rgba(236,72,153,0.42)'],
                4  => ['#C084FC', '#9333EA', 'rgba(147,51,234,0.42)'],
                5  => ['#84CC16', '#4D7C0F', 'rgba(77,124,15,0.42)'],
                6  => ['#3B82F6', '#1D4ED8', 'rgba(29,78,216,0.48)'],
                7  => ['#6366F1', '#4338CA', 'rgba(67,56,202,0.42)'],
                8  => ['#FB923C', '#EA580C', 'rgba(234,88,12,0.42)'],
                9  => ['#FB7185', '#E11D48', 'rgba(225,29,72,0.42)'],
                10 => ['#64748B', '#334155', 'rgba(51,65,85,0.42)'],
                11 => ['#FACC15', '#CA8A04', 'rgba(202,138,4,0.42)'],
                12 => ['#2DD4BF', '#0F766E', 'rgba(15,118,110,0.42)'],
            ];
            foreach ($divisions as $i => $div):
                $numLabel = str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT);
                $pal = $divPalette[(int)$div['sort_order']] ?? ['#3B82F6', '#1D4ED8', 'rgba(29,78,216,0.42)'];
                $lower = strtolower((string)$div['name'] . ' ' . (string)$div['tagline']);
                $isExpress = str_contains($lower, 'express');
                $group = 'retail';
                if (str_contains($lower, 'express') || str_contains($lower, 'spares') || str_contains($lower, 'lubricant')) {
                    $group = 'mobility';
                } elseif (str_contains($lower, 'jcc.lk') || str_contains($lower, 'technolog') || str_contains($lower, 'pay') || str_contains($lower, 'mobile')) {
                    $group = 'tech';
                }
                $featured = ((int)$div['is_featured'] === 1 || $isExpress) ? '1' : '0';
                $targetUrl = ($div['link_url'] && !str_contains($div['link_url'], 'divisions.php'))
                    ? url($div['link_url'])
                    : url('contact.php?subject=' . urlencode('Enquiry: ' . $div['name']));
                $ctaLabel = ($div['link_url'] && !str_contains($div['link_url'], 'divisions.php')) ? 'Open Division' : 'Make Enquiry';
            ?>
                <div class="col-md-6 col-lg-4 div-grid-item" data-group="<?= e($group) ?>" data-featured="<?= $featured ?>" id="<?= e(strtolower(preg_replace('/[^a-z0-9]+/i', '-', $div['name']))) ?>">
                    <a href="<?= e($targetUrl) ?>" class="jcc-div-card-v2<?= $isExpress ? ' is-express' : '' ?>" style="--div-c1:<?= e($pal[0]) ?>;--div-c2:<?= e($pal[1]) ?>;--div-glow:<?= e($pal[2]) ?>">
                        <div class="jcc-div-card-top">
                            <span class="jcc-div-icon-v2"><i class="<?= e($div['icon_class']) ?>"></i></span>
                            <?php if ($isExpress): ?>
                                <span class="jcc-div-pill-featured">Featured</span>
                            <?php else: ?>
                                <span class="jcc-div-num"><?= $numLabel ?></span>
                            <?php endif; ?>
                        </div>
                        <h3><?= e($div['name']) ?></h3>
                        <p class="jcc-div-tag-v2"><?= e($div['tagline']) ?></p>
                        <p class="jcc-div-desc-v2"><?= e($div['description']) ?></p>
                        <div class="jcc-div-footer">
                            <span><?= e($ctaLabel) ?></span>
                            <span class="jcc-div-arrow"><i class="fa-solid fa-arrow-right"></i></span>
                        </div>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- CORPORATE CTA BAND -->
<section class="jcc-digital-band">
    <div class="container">
        <div class="row g-4 align-items-center">
            <div class="col-lg-8">
                <span class="jcc-why-eyebrow mb-2">Partner With Us</span>
                <h2 class="jcc-digital-heading mb-2">One Corporate Group. Endless Possibilities.</h2>
                <p class="jcc-digital-lead mb-0">Looking for wholesale partnerships, IT systems, heavy vehicle spares, or private coach hire? Reach our Dehiattakandiya head office directly.</p>
            </div>
            <div class="col-lg-4 d-flex flex-wrap gap-2 justify-content-lg-end">
                <a href="tel:<?= e(clean_phone($sitePhone)) ?>" class="btn btn-jcc-gold px-4 fw-bold"><i class="fa-solid fa-phone me-2"></i><?= e($sitePhone) ?></a>
                <a href="<?= e(url('contact.php')) ?>" class="btn btn-jcc-ghost px-4">Contact Us</a>
            </div>
        </div>
    </div>
</section>

<?php
$extraScripts = <<<'JS'
<script>
document.querySelectorAll('#divFilterBar .jcc-filter-chip').forEach(btn => {
    btn.addEventListener('click', () => {
        document.querySelectorAll('#divFilterBar .jcc-filter-chip').forEach(b => b.classList.remove('is-active'));
        btn.classList.add('is-active');
        const f = btn.dataset.filter;
        document.querySelectorAll('.div-grid-item').forEach(item => {
            const show = f === 'all'
                || (f === 'featured' && item.dataset.featured === '1')
                || item.dataset.group === f;
            item.classList.toggle('d-none', !show);
        });
    });
});
</script>
JS;
require __DIR__ . '/includes/footer.php';
?>
