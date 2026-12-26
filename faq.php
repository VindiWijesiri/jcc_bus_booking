<?php
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Frequently Asked Questions – ' . EXPRESS_NAME;
$showExpressNav = true;
$rows = db()->query('SELECT * FROM faqs WHERE is_active = 1 ORDER BY sort_order ASC, id ASC')->fetchAll();
$grouped = [];
foreach ($rows as $r) {
    $grouped[$r['category']][] = $r;
}
require __DIR__ . '/includes/header.php';
?>
<div class="jcc-page-header">
    <div class="container">
        <h1>Frequently Asked Questions</h1>
        <p class="mb-0 opacity-75">Official Customer Help Centre — <?= e(COMPANY_NAME) ?> &bull; <?= e(EXPRESS_NAME) ?></p>
    </div>
</div>
<div class="container py-5">
    <!-- Welcome & Quick Info -->
    <div class="jcc-card-static p-4 mb-4 border-top border-4 border-warning">
        <div class="row g-3 align-items-center">
            <div class="col-lg-8">
                <h5 class="fw-bold mb-1" style="color:var(--jcc-navy)">Welcome to the Official Customer Help Centre</h5>
                <p class="small text-muted mb-0">Find information about online bus reservations, vehicle details, routes, timetables, ticket fares, luggage facilities, baggage tickets, payments, cancellations, passenger safety, private bus hire and other transport services.</p>
            </div>
            <div class="col-lg-4">
                <div class="input-group">
                    <span class="input-group-text bg-white"><i class="fa-solid fa-magnifying-glass text-primary"></i></span>
                    <input type="text" id="faqSearch" class="form-control" placeholder="Search <?= count($rows) ?> questions...">
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-3">
            <div class="jcc-card-static p-3 sticky-top" style="top:90px">
                <h6 class="fw-bold px-2 mb-2" style="color:var(--jcc-navy)">Categories (<?= count($grouped) ?>)</h6>
                <div class="list-group list-group-flush small">
                    <?php foreach ($grouped as $cat => $items): ?>
                        <a href="#cat-<?= e(md5($cat)) ?>" class="list-group-item list-group-item-action border-0 rounded py-2 d-flex justify-content-between align-items-center gap-2">
                            <span><?= e($cat) ?></span>
                            <span class="badge bg-light text-dark border"><?= count($items) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <div class="col-lg-9">
            <?php foreach ($grouped as $cat => $items): $accId = 'acc-' . md5($cat); ?>
                <div class="mb-4 faq-section" id="cat-<?= e(md5($cat)) ?>">
                    <h4 class="fw-bold mb-3" style="color:var(--jcc-navy)"><i class="fa-solid fa-circle-question text-warning me-2"></i><?= e($cat) ?></h4>
                    <div class="accordion shadow-sm rounded-3 overflow-hidden" id="<?= e($accId) ?>">
                        <?php foreach ($items as $idx => $faq): $cid = $accId . '-' . $idx; ?>
                            <div class="accordion-item faq-item">
                                <h2 class="accordion-header">
                                    <button class="accordion-button collapsed fw-semibold" type="button" data-bs-toggle="collapse" data-bs-target="#<?= e($cid) ?>">
                                        <?= e($faq['question']) ?>
                                    </button>
                                </h2>
                                <div id="<?= e($cid) ?>" class="accordion-collapse collapse" data-bs-parent="#<?= e($accId) ?>">
                                    <div class="accordion-body text-muted"><?= nl2br(e($faq['answer'])) ?></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>

            <!-- Contact Jayathissa Lanka Express Card -->
            <div class="jcc-card-static p-4 p-lg-5 text-white mt-5" style="background:linear-gradient(135deg,#071528,#0B1F3A 60%,#1D4ED8);border-top:4px solid #D4A017">
                <div class="row g-4 align-items-center">
                    <div class="col-md-8">
                        <span class="badge bg-warning text-dark mb-2">CONTACT JAYATHISSA LANKA EXPRESS</span>
                        <h4 class="fw-bold mb-1"><?= e(COMPANY_NAME) ?></h4>
                        <p class="small text-warning fw-semibold mb-3"><?= e(EXPRESS_NAME) ?> — <?= e(EXPRESS_TAGLINE) ?></p>
                        <p class="small mb-1"><i class="fa-solid fa-phone text-warning me-2"></i><strong>Bus &amp; Transport Contact:</strong> 078 39 700 39</p>
                        <p class="small mb-1"><i class="fa-solid fa-globe text-warning me-2"></i><strong>Official Website:</strong> https://www.jcc.lk</p>
                        <p class="small mb-1"><i class="fa-solid fa-ticket text-warning me-2"></i><strong>Online Seat Reservations:</strong> https://www.jcc.lk/booking.php</p>
                        <p class="small mb-0"><i class="fa-solid fa-location-dot text-warning me-2"></i><strong>Address:</strong> 367, Muruthagaspitiya, Dehiattakandiya, Sri Lanka.</p>
                    </div>
                    <div class="col-md-4 text-md-end d-grid gap-2">
                        <a href="tel:0783970039" class="btn btn-jcc-gold fw-bold"><i class="fa-solid fa-phone me-1"></i>Call 078 39 700 39</a>
                        <a href="<?= e(url('booking.php')) ?>" class="btn btn-outline-light">Book Bus Seat</a>
                    </div>
                </div>
                <hr class="border-secondary my-3">
                <p class="small opacity-75 mb-0">Thank you for choosing Jayathissa Lanka Express. All journeys are subject to applicable transport regulations, approved service arrangements, seat availability and published company policies.</p>
            </div>
        </div>
    </div>
</div>
<?php
$extraScripts = <<<'JS'
<script>
document.getElementById('faqSearch')?.addEventListener('input', function(){
    const q = this.value.trim().toLowerCase();
    document.querySelectorAll('.faq-section').forEach(sec => {
        let visible = 0;
        sec.querySelectorAll('.faq-item').forEach(item => {
            const match = q === '' || item.textContent.toLowerCase().includes(q);
            item.classList.toggle('d-none', !match);
            if (match) visible++;
        });
        sec.classList.toggle('d-none', visible === 0);
    });
});
</script>
JS;
require __DIR__ . '/includes/footer.php';
?>
