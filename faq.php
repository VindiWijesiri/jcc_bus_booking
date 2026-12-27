<?php
require_once __DIR__ . '/includes/bootstrap.php';

$pageTitle = 'Frequently Asked Questions – ' . EXPRESS_NAME;
$rows = db()->query('SELECT * FROM faqs WHERE is_active = 1 ORDER BY sort_order ASC, id ASC')->fetchAll();
$grouped = [];
foreach ($rows as $r) {
    $grouped[$r['category']][] = $r;
}
$sitePhone = get_setting('company_phone', COMPANY_PHONE);
$siteAddress = get_setting('company_address', COMPANY_ADDRESS);

require __DIR__ . '/includes/header.php';
?>
<link href="<?= e(url('assets/css/about.css?v=7')) ?>" rel="stylesheet">

<!-- FULL-BLEED CUSTOM BANNER HERO -->
<section class="jcc-about-hero">
    <div class="jcc-about-hero-bg" aria-hidden="true">
        <img src="<?= e(url('assets/images/faq-banner.jpg')) ?>" alt="Customer Help Centre">
        <div class="jcc-about-hero-scrim"></div>
    </div>
    <div class="container jcc-about-hero-inner">
        <span class="jcc-about-eyebrow">
            <span class="jcc-intro-badge-dot"></span>Customer Help Centre
        </span>
        <h1>Frequently Asked Questions</h1>
        <p class="jcc-about-hero-lead">Clear answers on online bus reservations, fleet details, routes, timetables, fares, luggage tickets, payments, cancellations, safety, and private hire.</p>
        <div class="input-group" style="max-width:460px">
            <span class="input-group-text bg-white border-0"><i class="fa-solid fa-magnifying-glass text-primary"></i></span>
            <input type="text" id="faqSearch" class="form-control border-0 py-2" placeholder="Search all <?= count($rows) ?> questions...">
        </div>
        <div class="jcc-about-hero-meta">
            <span><i class="fa-solid fa-circle-question"></i><?= count($rows) ?> Questions</span>
            <span><i class="fa-solid fa-folder-open"></i><?= count($grouped) ?> Categories</span>
            <span><i class="fa-solid fa-phone"></i><?= e($sitePhone) ?></span>
        </div>
    </div>
</section>

<!-- FAQ CONTENT -->
<section class="jcc-about-band-alt">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-3">
                <div class="jcc-faq-sidebar sticky-top" style="top:92px">
                    <h6 class="fw-bold px-2 mb-2 small text-uppercase text-muted" style="letter-spacing:.08em">Categories (<?= count($grouped) ?>)</h6>
                    <div class="d-grid gap-1">
                        <?php foreach ($grouped as $cat => $items): ?>
                            <a href="#cat-<?= e(md5($cat)) ?>" class="jcc-faq-cat-link">
                                <span><?= e($cat) ?></span>
                                <b><?= count($items) ?></b>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <div class="col-lg-9">
                <?php foreach ($grouped as $cat => $items): $accId = 'acc-' . md5($cat); ?>
                    <div class="mb-4 faq-section" id="cat-<?= e(md5($cat)) ?>" style="scroll-margin-top:96px">
                        <h3 class="jcc-faq-heading"><i class="fa-solid fa-circle-question"></i><?= e($cat) ?></h3>
                        <div class="accordion jcc-faq-acc" id="<?= e($accId) ?>">
                            <?php foreach ($items as $idx => $faq): $cid = $accId . '-' . $idx; ?>
                                <div class="accordion-item faq-item">
                                    <h2 class="accordion-header">
                                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#<?= e($cid) ?>">
                                            <?= e($faq['question']) ?>
                                        </button>
                                    </h2>
                                    <div id="<?= e($cid) ?>" class="accordion-collapse collapse" data-bs-parent="#<?= e($accId) ?>">
                                        <div class="accordion-body"><?= nl2br(e($faq['answer'])) ?></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                <div id="faqNoMatch" class="alert alert-info d-none">No questions matched your search. Try another keyword or call <?= e($sitePhone) ?>.</div>
            </div>
        </div>
    </div>
</section>

<!-- HELP & CONTACT DOSSIER BAND -->
<section class="jcc-digital-band">
    <div class="container">
        <div class="row g-4 align-items-center">
            <div class="col-lg-7">
                <span class="jcc-why-eyebrow mb-2">Still Have a Question?</span>
                <h2 class="jcc-digital-heading">Contact Jayathissa Lanka Express</h2>
                <p class="jcc-digital-lead mb-0">Our support team assists with seat reservations, luggage enquiries, timetable changes, lost items, and private bus hire quotations.</p>
            </div>
            <div class="col-lg-5">
                <div class="jcc-dossier">
                    <div class="jcc-dossier-rows">
                        <div class="jcc-dossier-row">
                            <i class="fa-solid fa-phone"></i>
                            <div><small>Bus &amp; Transport Hotline</small><a href="tel:<?= e(clean_phone($sitePhone)) ?>"><?= e($sitePhone) ?></a></div>
                        </div>
                        <div class="jcc-dossier-row">
                            <i class="fa-solid fa-location-dot"></i>
                            <div><small>Address</small><strong><?= e($siteAddress) ?></strong></div>
                        </div>
                    </div>
                    <div class="jcc-dossier-actions">
                        <a href="<?= e(url('booking.php')) ?>" class="btn btn-jcc-gold btn-sm flex-grow-1 fw-bold">Book Bus Seat</a>
                        <a href="<?= e(url('contact.php')) ?>" class="btn btn-outline-secondary btn-sm flex-grow-1 fw-semibold">Message Support</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<?php
$extraScripts = <<<'JS'
<script>
document.getElementById('faqSearch')?.addEventListener('input', function(){
    const q = this.value.trim().toLowerCase();
    let totalVisible = 0;
    document.querySelectorAll('.faq-section').forEach(sec => {
        let visible = 0;
        sec.querySelectorAll('.faq-item').forEach(item => {
            const match = q === '' || item.textContent.toLowerCase().includes(q);
            item.classList.toggle('d-none', !match);
            if (match) visible++;
        });
        sec.classList.toggle('d-none', visible === 0);
        totalVisible += visible;
    });
    document.getElementById('faqNoMatch')?.classList.toggle('d-none', totalVisible > 0);
});
</script>
JS;
require __DIR__ . '/includes/footer.php';
?>
