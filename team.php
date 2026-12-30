<?php
/**
 * JCC.LK - Public "Our Team" Page
 * Displays leadership, drivers, conductors, operations, technical & support members
 * curated via Admin ERP -> Website -> Our Team Management.
 */
require_once __DIR__ . '/includes/bootstrap.php';

$pageTitle = 'Our Team – ' . COMPANY_NAME;
$metaDescription = 'Meet the leadership, experienced bus drivers, courteous conductors, and support staff behind Jayathissa Lanka Enterprises (Pvt) Ltd and Jayathissa Lanka Express.';

$catLabels = [
    'all'        => ['All Team', 'fa-solid fa-people-group'],
    'leadership' => ['Leadership', 'fa-solid fa-crown'],
    'driver'     => ['Drivers', 'fa-solid fa-id-card'],
    'conductor'  => ['Conductors', 'fa-solid fa-ticket'],
    'operations' => ['Operations', 'fa-solid fa-clipboard-check'],
    'technical'  => ['Technical', 'fa-solid fa-screwdriver-wrench'],
    'support'    => ['Support', 'fa-solid fa-headset'],
];

$members = [];
try {
    $members = db()->query(
        'SELECT t.*, b.bus_code, b.registration_no
         FROM team_members t
         LEFT JOIN buses b ON b.id = t.bus_id
         WHERE t.is_active = 1
         ORDER BY t.is_featured DESC, t.display_order ASC, t.category ASC, t.id ASC'
    )->fetchAll();
} catch (Throwable $e) {}

$catCounts = ['all' => count($members)];
foreach ($members as $m) {
    $c = (string)$m['category'];
    $catCounts[$c] = ($catCounts[$c] ?? 0) + 1;
}

require __DIR__ . '/includes/header.php';
?>
<link href="<?= e(url('assets/css/about.css?v=10')) ?>" rel="stylesheet">
<style>
.tm-filter-bar { display: flex; flex-wrap: wrap; gap: .5rem; justify-content: center; margin-bottom: 2.2rem; }
.tm-pill {
    border: 1px solid #CBD5E1; background: #fff; color: #0B1F3A;
    padding: .5rem 1.1rem; border-radius: 999px; font-size: .84rem; font-weight: 700;
    display: inline-flex; align-items: center; gap: .45rem; cursor: pointer;
    transition: all .18s ease;
}
.tm-pill:hover { border-color: #1D4ED8; color: #1D4ED8; }
.tm-pill.is-active { background: linear-gradient(135deg, #0B1F3A, #1D4ED8); border-color: #0B1F3A; color: #fff; }
.tm-pill.is-active i { color: #F5C542; }

.tm-card {
    background: #fff; border: 1px solid #E2E8F0; border-radius: 22px; overflow: hidden;
    height: 100%; display: flex; flex-direction: column;
    box-shadow: 0 10px 30px rgba(11,31,58,.07);
    transition: transform .22s ease, box-shadow .22s ease, border-color .22s ease;
}
.tm-card:hover { transform: translateY(-5px); box-shadow: 0 18px 40px rgba(29,78,216,.14); border-color: rgba(29,78,216,.4); }
.tm-photo-wrap {
    position: relative; aspect-ratio: 4/3.6; overflow: hidden;
    background: linear-gradient(135deg, #071528 0%, #0B2447 60%, #1D4ED8 100%);
    display: flex; align-items: center; justify-content: center;
}
.tm-photo-wrap img { width: 100%; height: 100%; object-fit: cover; object-position: top center; transition: transform .45s ease; }
.tm-card:hover .tm-photo-wrap img { transform: scale(1.04); }
.tm-initials { font-size: 2.8rem; font-weight: 800; color: #F5C542; letter-spacing: 2px; }
.tm-cat-badge {
    position: absolute; top: 12px; left: 12px;
    background: rgba(7,21,40,.85); backdrop-filter: blur(6px);
    color: #F5C542; font-size: .68rem; font-weight: 700; padding: .28rem .72rem;
    border-radius: 999px; border: 1px solid rgba(245,197,66,.35);
}
.tm-feat-badge {
    position: absolute; top: 12px; right: 12px;
    background: #F5C542; color: #071528; width: 28px; height: 28px;
    border-radius: 50%; display: flex; align-items: center; justify-content: center;
    font-size: .72rem; box-shadow: 0 4px 10px rgba(0,0,0,.25);
}
.tm-body { padding: 1.35rem 1.4rem; flex: 1; display: flex; flex-direction: column; }
.tm-body h4 { font-weight: 800; font-size: 1.08rem; color: #0B1F3A; margin-bottom: .18rem; }
.tm-role { font-size: .84rem; font-weight: 700; color: #1D4ED8; margin-bottom: .65rem; }
.tm-meta { display: flex; flex-wrap: wrap; gap: .4rem; margin-bottom: .75rem; }
.tm-meta span {
    font-size: .71rem; font-weight: 600; padding: .22rem .6rem; border-radius: 999px;
    background: #F1F5F9; color: #334155; border: 1px solid #E2E8F0;
}
.tm-bio { font-size: .84rem; color: #64748B; line-height: 1.55; flex: 1; margin-bottom: .9rem; }
.tm-foot { padding-top: .75rem; border-top: 1px solid #F1F5F9; display: flex; justify-content: space-between; align-items: center; font-size: .78rem; }

html[data-theme="dark"] .tm-card,
html[data-theme="dark"] .tm-pill:not(.is-active) { background: #0E1420 !important; border-color: #243044 !important; color: #E2E8F0 !important; }
html[data-theme="dark"] .tm-body h4 { color: #F8FAFC !important; }
html[data-theme="dark"] .tm-role { color: #60A5FA !important; }
html[data-theme="dark"] .tm-meta span { background: #141C2B !important; border-color: #243044 !important; color: #CBD5E1 !important; }
html[data-theme="dark"] .tm-foot { border-color: #1F2937 !important; }
</style>

<!-- FULL-BLEED BANNER HERO (Matches About Us) -->
<section class="jcc-about-hero">
    <div class="jcc-about-hero-bg" aria-hidden="true">
        <img src="<?= e(url('assets/images/about-banner.jpg')) ?>" alt="Jayathissa Lanka Team">
        <div class="jcc-about-hero-scrim"></div>
    </div>
    <div class="container jcc-about-hero-inner">
        <span class="jcc-about-eyebrow">
            <span class="jcc-intro-badge-dot"></span>People Behind Every Journey
        </span>
        <h1>Meet Our Team</h1>
        <p class="jcc-about-hero-lead">The dedicated leadership, experienced bus drivers, courteous conductors, technicians, and customer care specialists keeping <?= e(COMPANY_NAME) ?> moving safely across Sri Lanka every day.</p>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= e(url('booking.php')) ?>" class="btn btn-jcc-gold px-4"><i class="fa-solid fa-ticket me-2"></i>Book a Seat</a>
            <a href="<?= e(url('contact.php')) ?>" class="btn btn-jcc-ghost px-4"><i class="fa-solid fa-phone me-2"></i><?= e(COMPANY_PHONE) ?></a>
        </div>
        <div class="jcc-about-hero-meta">
            <span><i class="fa-solid fa-people-group"></i><?= count($members) ?> Team Member<?= count($members) === 1 ? '' : 's' ?></span>
            <span><i class="fa-solid fa-shield-halved"></i>Verified Professionals</span>
            <span><i class="fa-solid fa-location-dot"></i>Dehiattakandiya, Sri Lanka</span>
        </div>
    </div>
</section>

<section class="jcc-about-band-alt" style="padding:3.5rem 0 4.5rem">
    <div class="container">
        <div class="tm-filter-bar" id="tmFilters">
            <?php foreach ($catLabels as $ck => [$lbl, $ico]):
                $cnt = $catCounts[$ck] ?? 0;
                if ($ck !== 'all' && $cnt === 0) continue;
            ?>
                <button type="button" class="tm-pill <?= $ck === 'all' ? 'is-active' : '' ?>" data-cat="<?= e($ck) ?>">
                    <i class="<?= e($ico) ?>"></i><span><?= e($lbl) ?></span> <span class="opacity-75">(<?= $cnt ?>)</span>
                </button>
            <?php endforeach; ?>
        </div>

        <?php if (!$members): ?>
            <div class="text-center py-5 px-4 bg-white rounded-4 border shadow-sm mx-auto" style="max-width:620px">
                <i class="fa-solid fa-people-group fa-3x text-primary opacity-50 mb-3"></i>
                <h4 class="fw-bold mb-2">Team Profiles Coming Soon</h4>
                <p class="text-muted mb-3">Our leadership, experienced drivers, conductors, and support staff profiles are being updated through our ERP system. For immediate assistance, contact our team anytime.</p>
                <a href="tel:<?= e(clean_phone(COMPANY_PHONE)) ?>" class="btn btn-jcc-navy rounded-pill px-4"><i class="fa-solid fa-phone me-2"></i>Call <?= e(COMPANY_PHONE) ?></a>
            </div>
        <?php else: ?>
            <div class="row g-4" id="tmGrid">
                <?php foreach ($members as $m):
                    $hasPhoto = !empty($m['photo_path']) && is_file(ROOT_PATH . '/' . $m['photo_path']);
                    $initials = strtoupper(mb_substr(trim((string)$m['full_name']), 0, 2));
                    $catLbl = $catLabels[$m['category']][0] ?? ucfirst((string)$m['category']);
                    $tel = trim((string)($m['public_phone'] ?? ''));
                ?>
                    <div class="col-sm-6 col-lg-4 col-xl-3 tm-item" data-cat="<?= e($m['category']) ?>">
                        <article class="tm-card">
                            <div class="tm-photo-wrap">
                                <?php if ($hasPhoto): ?>
                                    <img src="<?= e(url($m['photo_path'])) ?>" alt="<?= e($m['full_name']) ?>" loading="lazy">
                                <?php else: ?>
                                    <div class="tm-initials"><?= e($initials) ?></div>
                                <?php endif; ?>
                                <span class="tm-cat-badge"><?= e($catLbl) ?></span>
                                <?php if ((int)$m['is_featured'] === 1): ?>
                                    <span class="tm-feat-badge" title="Featured Member"><i class="fa-solid fa-star"></i></span>
                                <?php endif; ?>
                            </div>
                            <div class="tm-body">
                                <h4><?= e($m['full_name']) ?></h4>
                                <div class="tm-role"><?= e($m['role_title']) ?></div>
                                <div class="tm-meta">
                                    <?php if (!empty($m['bus_code'])): ?>
                                        <span><i class="fa-solid fa-bus text-primary me-1"></i><?= e($m['bus_code']) ?></span>
                                    <?php endif; ?>
                                    <?php if ($m['experience_years'] !== null): ?>
                                        <span><i class="fa-solid fa-award text-warning me-1"></i><?= (int)$m['experience_years'] ?>+ yrs</span>
                                    <?php endif; ?>
                                    <?php if (!empty($m['languages'])): ?>
                                        <span><i class="fa-solid fa-language text-success me-1"></i><?= e($m['languages']) ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($m['bio'])): ?>
                                    <p class="tm-bio"><?= e($m['bio']) ?></p>
                                <?php endif; ?>
                                <div class="tm-foot">
                                    <span class="text-muted"><i class="fa-solid fa-circle-check text-success me-1"></i>Verified Staff</span>
                                    <?php if ($tel !== ''): ?>
                                        <a href="tel:<?= e(clean_phone($tel)) ?>" class="fw-bold text-primary text-decoration-none"><i class="fa-solid fa-phone me-1"></i><?= e($tel) ?></a>
                                    <?php else: ?>
                                        <a href="tel:<?= e(clean_phone(COMPANY_PHONE)) ?>" class="fw-semibold text-muted text-decoration-none"><i class="fa-solid fa-phone me-1"></i>Hotline</a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </article>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<script>
document.querySelectorAll('#tmFilters .tm-pill').forEach(btn => {
    btn.addEventListener('click', () => {
        const cat = btn.dataset.cat;
        document.querySelectorAll('#tmFilters .tm-pill').forEach(b => b.classList.toggle('is-active', b === btn));
        document.querySelectorAll('#tmGrid .tm-item').forEach(card => {
            card.style.display = (cat === 'all' || card.dataset.cat === cat) ? '' : 'none';
        });
    });
});
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
