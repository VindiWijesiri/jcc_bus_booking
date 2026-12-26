<?php
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'About Us – ' . COMPANY_NAME;
$coreValues = [
    ['Trust and Integrity', 'We build lasting relationships through transparent conduct and honest commitments.', 'fa-solid fa-handshake'],
    ['Customer Commitment', 'Every division places individuals, families, and organisations at the heart of its decisions.', 'fa-solid fa-heart'],
    ['Quality and Reliability', 'Practical products and dependable services engineered for everyday Sri Lankan needs.', 'fa-solid fa-award'],
    ['Innovation and Technology', 'Modern digital platforms like www.jcc.lk streamline service delivery and convenience.', 'fa-solid fa-microchip'],
    ['Professionalism', 'Trained staff, disciplined operations, and courteous customer service across every sector.', 'fa-solid fa-user-tie'],
    ['Continuous Development', 'Ongoing expansion of capabilities, fleet standards, and community opportunities.', 'fa-solid fa-chart-line'],
];
require __DIR__ . '/includes/header.php';
?>
<div class="jcc-page-header">
    <div class="container">
        <h1>About Us</h1>
        <p class="mb-0 opacity-75"><?= e(COMPANY_NAME) ?> — <?= e(COMPANY_TAGLINE) ?></p>
    </div>
</div>
<div class="container py-5">
    <div class="row g-4 mb-5">
        <div class="col-lg-7">
            <div class="jcc-card-static p-4 p-lg-5 h-100">
                <span class="section-eyebrow">Who We Are</span>
                <h2 class="section-title mb-3"><?= e(COMPANY_NAME) ?></h2>
                <p class="text-muted"><?= e(get_content('company_intro')) ?></p>
                <p class="text-muted mb-0"><?= e(get_content('who_we_are')) ?></p>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="d-grid gap-4 h-100">
                <div class="jcc-card-static p-4 border-start border-4 border-primary">
                    <h5 class="fw-bold text-primary"><i class="fa-solid fa-eye me-2"></i>Our Vision</h5>
                    <p class="text-muted mb-0"><?= e(get_content('vision')) ?></p>
                </div>
                <div class="jcc-card-static p-4 border-start border-4 border-warning">
                    <h5 class="fw-bold text-dark"><i class="fa-solid fa-bullseye text-warning me-2"></i>Our Mission</h5>
                    <p class="text-muted mb-0"><?= e(get_content('mission')) ?></p>
                </div>
            </div>
        </div>
    </div>

    <div class="text-center mb-4">
        <span class="section-eyebrow">What Guides Us</span>
        <h2 class="section-title">Our Core Values</h2>
    </div>
    <div class="row g-4 mb-5">
        <?php foreach ($coreValues as $val): ?>
            <div class="col-md-6 col-lg-4">
                <div class="jcc-card p-4 h-100">
                    <div class="division-icon"><i class="<?= e($val[2]) ?>"></i></div>
                    <h5 class="fw-bold" style="color:var(--jcc-navy)"><?= e($val[0]) ?></h5>
                    <p class="small text-muted mb-0"><?= e($val[1]) ?></p>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="jcc-card-static p-4 p-lg-5 text-white" style="background:linear-gradient(135deg,#071528,#1D4ED8)">
        <div class="row align-items-center g-4">
            <div class="col-lg-8">
                <span class="badge bg-warning text-dark mb-2">Digital Transformation</span>
                <h3 class="fw-bold mb-2">Connected Corporate Platform — www.jcc.lk</h3>
                <p class="mb-0 opacity-85"><?= e(get_content('digital_transformation')) ?></p>
            </div>
            <div class="col-lg-4 text-lg-end">
                <a href="<?= e(url('divisions.php')) ?>" class="btn btn-jcc-gold btn-lg">Explore Divisions</a>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
