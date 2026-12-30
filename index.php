<?php
require_once __DIR__ . '/includes/bootstrap.php';

$pageTitle = 'JCC.LK – JAYATHISSA LANKA ENTERPRISES (PVT) LTD.';
$divisions = db()->query('SELECT * FROM business_divisions WHERE is_active = 1 ORDER BY sort_order ASC, id ASC')->fetchAll();
$buses = BusModel::allBuses(false);
$stops = BusModel::allSearchableStops();
$defaultVideo = 'assets/videos/hero-banner.mp4';
$heroBanners = get_active_homepage_banners();
if (!$heroBanners && is_file(ROOT_PATH . '/' . $defaultVideo)) {
    $heroBanners = [[
        'video_path' => $defaultVideo,
        'poster_path' => '',
        'title' => 'Default banner',
    ]];
}
$heroRotationMs = max(5, (int)get_setting('hero_banner_rotation_seconds', '12')) * 1000;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_review') {
    require_csrf();
    $name = trim((string)($_POST['author_name'] ?? ''));
    $place = trim((string)($_POST['author_place'] ?? ''));
    $text = trim((string)($_POST['review_text'] ?? ''));
    $rating = (int)($_POST['rating'] ?? 5);
    $trap = trim((string)($_POST['company_website'] ?? ''));
    $last = (int)($_SESSION['last_review_at'] ?? 0);
    if ($trap !== '') {
        set_flash('success', 'Thank you. Your review has been added.');
        redirect('index.php#reviews');
    }
        if ($last > 0 && (time() - $last) < 45) {
        set_flash('error', 'Please wait a moment before sending another review.');
        redirect('index.php#write-review');
    }
    if (mb_strlen($name) < 2 || mb_strlen($name) > 80 || mb_strlen($text) < 8 || mb_strlen($text) > 600 || $rating < 1 || $rating > 5) {
        set_flash('error', 'Please add your name, a rating, and a short review.');
        redirect('index.php#write-review');
    }
    ensure_testimonials_table();
    db()->prepare('INSERT INTO testimonials (author_name, author_place, rating, review_text) VALUES (?,?,?,?)')
        ->execute([$name, mb_substr($place, 0, 80), $rating, $text]);
    $_SESSION['last_review_at'] = time();
    set_flash('success', 'Thank you. Your review is now on the homepage.');
    redirect('index.php#reviews');
}
$reviews = get_testimonials();

require __DIR__ . '/includes/header.php';
?>

<!-- MODERN LOGO PRELOADER (Homepage) -->
<div class="jcc-preloader no-print" id="jccPreloader" aria-hidden="true">
    <div class="jcc-preloader-bg"></div>
    <div class="jcc-preloader-core">
        <img src="<?= e(url('assets/images/jcc-logo-white.png')) ?>" alt="Jayathissa Lanka" class="jcc-preloader-logo">
        <p class="jcc-preloader-type"><span id="jccTypeText"></span><i aria-hidden="true"></i></p>
        <div class="jcc-preloader-bar"><span></span></div>
        <p class="jcc-preloader-tagline">Building Trust &bull; Creating Opportunities</p>
    </div>
</div>
<script>
(function () {
    var el = document.getElementById('jccPreloader');
    if (!el) return;
    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        el.remove();
        return;
    }
    var line = 'Welcome to <?= e(COMPANY_NAME) ?>';
    var target = document.getElementById('jccTypeText');
    var typed = false;
    var i = 0;
    function typeStep() {
        if (!target) { typed = true; return; }
        target.textContent = line.slice(0, i);
        if (i < line.length) {
            i += 1;
            setTimeout(typeStep, 42);
        } else {
            typed = true;
        }
    }
    typeStep();
    var closed = false;
    var watch = 0;
    function hideLoader() {
        if (closed || !typed) return;
        closed = true;
        if (watch) clearInterval(watch);
        el.classList.add('is-done');
        setTimeout(function () { el.remove(); }, 650);
    }
    window.addEventListener('load', function () {
        setTimeout(hideLoader, 400);
    });
    watch = setInterval(function () {
        if (document.readyState === 'complete') hideLoader();
    }, 200);
    setTimeout(function () { typed = true; hideLoader(); }, 4200);
})();
</script>

<!-- FULL-BLEED VIDEO HERO (Single-element iOS-safe autoplay & playlist) -->
<?php
$heroBannerUrls = array_values(array_map(static fn($b) => url((string)$b['video_path']), $heroBanners));
$firstBanner = $heroBanners[0] ?? null;
$firstPoster = '';
if ($firstBanner) {
    $pr = trim((string)($firstBanner['poster_path'] ?? ''));
    if ($pr !== '' && !str_contains($pr, 'uploads/fleet/') && is_file(ROOT_PATH . '/' . $pr)) {
        $firstPoster = url($pr);
    }
}
?>
<section class="jcc-hero-video" aria-label="Jayathissa Lanka homepage banner"
         data-banner-rotate="<?= count($heroBannerUrls) > 1 ? (int)$heroRotationMs : 0 ?>"
         data-banners="<?= e(json_encode($heroBannerUrls, JSON_UNESCAPED_SLASHES)) ?>">
    <div class="jcc-hero-media" aria-hidden="true">
        <?php if ($heroBannerUrls): ?>
            <video id="jccHeroVideo"
                   class="jcc-hero-video-el is-active"
                   src="<?= e($heroBannerUrls[0]) ?>"
                   autoplay
                   muted
                   <?= count($heroBannerUrls) === 1 ? 'loop' : '' ?>
                   playsinline
                   webkit-playsinline
                   x5-playsinline
                   disableRemotePlayback
                   preload="auto"<?= $firstPoster !== '' ? ' poster="' . e($firstPoster) . '"' : '' ?>></video>
            <script>
            (function(){
                var v = document.getElementById('jccHeroVideo');
                if (!v) return;
                v.muted = true;
                v.defaultMuted = true;
                v.volume = 0;
                v.playsInline = true;
                v.setAttribute('muted', '');
                v.setAttribute('playsinline', '');
                v.setAttribute('webkit-playsinline', '');
                var pr = v.play();
                if (pr && typeof pr.catch === 'function') pr.catch(function(){});
            })();
            </script>
        <?php endif; ?>
        <div class="jcc-hero-scrim"></div>
    </div>

    <div class="container jcc-hero-inner">
        <div class="jcc-hero-copy reveal-up">
            <p class="jcc-hero-kicker">Jayathissa Lanka Express</p>
            <h1 class="jcc-hero-brand">Jayathissa Lanka</h1>
            <p class="jcc-hero-title"><?= e(get_content('hero_title', COMPANY_TAGLINE)) ?></p>
            <p class="jcc-hero-line"><?= e(get_content('hero_subtitle', 'Book seats online for reliable passenger journeys across Sri Lanka.')) ?></p>
            <div class="jcc-hero-actions">
                <a href="<?= e(url('booking.php')) ?>" class="btn btn-jcc-gold jcc-hero-cta"><i class="fa-solid fa-ticket me-2"></i>Book a seat</a>
                <a href="<?= e(url('express.php')) ?>" class="btn btn-jcc-ghost jcc-hero-cta">View routes</a>
            </div>
            <p class="jcc-hero-meta">
                <span><i class="fa-solid fa-route"></i> Nuwaragala · Siripura · Mahiyanganaya · Kandy</span>
                <a href="tel:<?= e(clean_phone(get_setting('company_phone', COMPANY_PHONE))) ?>"><i class="fa-solid fa-phone"></i> <?= e(get_setting('company_phone', COMPANY_PHONE)) ?></a>
            </p>
        </div>
    </div>
    <?php if (count($heroBanners) > 1): ?>
        <div class="jcc-hero-dots" aria-label="Banner video switcher">
            <?php foreach ($heroBanners as $i => $banner): ?>
                <button type="button" class="jcc-hero-dot<?= $i === 0 ? ' is-active' : '' ?>" data-banner-dot="<?= (int)$i ?>" aria-label="Show banner <?= (int)($i + 1) ?>"></button>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<!-- BUS BOOKING SEARCH WIDGET -->
<section class="jcc-search-wrap jcc-reveal" id="quick-search">
    <div class="container">
        <form action="<?= e(url('search.php')) ?>" method="get" class="jcc-bookbar reveal-up">
            <div class="jcc-bookbar-top">
                <div>
                    <p class="jcc-bookbar-kicker">Online reservation</p>
                    <h2 class="jcc-bookbar-title">Find your next journey</h2>
                </div>
                <a class="jcc-bookbar-call" href="tel:<?= e(clean_phone(get_setting('company_phone', COMPANY_PHONE))) ?>">
                    <i class="fa-solid fa-phone"></i>
                    <?= e(get_setting('company_phone', COMPANY_PHONE)) ?>
                </a>
            </div>

            <div class="jcc-bookbar-row">
                <div class="jcc-stop" data-stop-dd>
                    <label class="jcc-book-cell">
                        <span>From</span>
                        <input type="text" name="from" placeholder="Boarding stop" required autocomplete="off">
                    </label>
                    <div class="jcc-stop-menu" hidden>
                        <?php foreach ($stops as $st): ?>
                            <button type="button" data-value="<?= e($st['stop_name_en']) ?>">
                                <strong><?= e($st['stop_name_en']) ?></strong>
                                <?php if (!empty($st['stop_name_si'])): ?><small><?= e($st['stop_name_si']) ?></small><?php endif; ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="jcc-stop" data-stop-dd>
                    <label class="jcc-book-cell">
                        <span>To</span>
                        <input type="text" name="to" placeholder="Destination" required autocomplete="off">
                    </label>
                    <div class="jcc-stop-menu" hidden>
                        <?php foreach ($stops as $st): ?>
                            <button type="button" data-value="<?= e($st['stop_name_en']) ?>">
                                <strong><?= e($st['stop_name_en']) ?></strong>
                                <?php if (!empty($st['stop_name_si'])): ?><small><?= e($st['stop_name_si']) ?></small><?php endif; ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
                <label class="jcc-book-cell">
                    <span>Date</span>
                    <input type="date" name="date" value="<?= date('Y-m-d') ?>" min="<?= date('Y-m-d') ?>" required>
                </label>
                <label class="jcc-book-cell jcc-book-cell-seats">
                    <span>Seats</span>
                    <input type="number" name="passengers" value="1" min="1" max="10" required>
                </label>
                <button type="submit" class="jcc-book-go">
                    Search
                    <i class="fa-solid fa-arrow-right"></i>
                </button>
            </div>

        </form>
    </div>
</section>

<!-- COMPANY INTRODUCTION -->
<section class="jcc-welcome jcc-reveal">
    <div class="container">
        <div class="jcc-welcome-frame">
            <aside class="jcc-welcome-rail">
                <p>Welcome</p>
                <h2>Jayathissa Lanka</h2>
                <ul>
                    <li><strong><?= count($divisions) ?></strong> Divisions</li>
                    <li><strong><?= count($buses) ?></strong> Coaches</li>
                    <li><strong>PV 00284276</strong> Registered</li>
                </ul>
                <span>Dehiattakandiya, Sri Lanka</span>
            </aside>
            <div class="jcc-welcome-body">
                <h3>Building Trust. Creating Opportunities. Connecting Businesses.</h3>
                <p><?= e(get_content('company_intro')) ?></p>
                <div class="jcc-welcome-pair">
                    <article>
                        <h4>Vision</h4>
                        <p><?= e(get_content('vision')) ?></p>
                    </article>
                    <article>
                        <h4>Mission</h4>
                        <p><?= e(get_content('mission')) ?></p>
                    </article>
                </div>
                <a href="<?= e(url('about.php')) ?>">Read the full company profile <i class="fa-solid fa-arrow-right"></i></a>
            </div>
        </div>
    </div>
</section>

<!-- BUSINESS DIVISIONS -->
<?php
$divisionPages = [
    1 => 'division.php?slug=electronics',
    2 => 'division.php?slug=super',
    3 => 'division.php?slug=ezymart',
    4 => 'division.php?slug=sindu',
    5 => 'division.php?slug=agro',
    6 => 'express.php',
    7 => 'division.php?slug=technologies',
    8 => 'division.php?slug=pay',
    9 => 'division.php?slug=fashion',
    10 => 'division.php?slug=spares',
    11 => 'division.php?slug=lubricants',
    12 => 'division.php?slug=mobile',
];
$divisionCards = [
    ['n'=>'01','cat'=>'Electronics','icon'=>'fa-solid fa-desktop','c1'=>'#8B6CFF','c2'=>'#6D4DFF','name'=>'JCC.LK','tag'=>'Buy • Sell • Repair','text'=>'Jayathissa Ceylon Company — your trusted destination for electronics, offering quality products, reliable repairs and professional technical services.','points'=>['Buying and selling new and used electronics','Mobile phones, computers and electronic accessories','Professional electronic repairs and maintenance','Certified technicians and genuine replacement parts','Technical support and after-sales service']],
    ['n'=>'02','cat'=>'Supermarket','icon'=>'fa-solid fa-basket-shopping','c1'=>'#34D399','c2'=>'#16A34A','name'=>'Jayathissa Lanka Super','tag'=>'Wholesale & Retail','text'=>'Your convenient destination for fresh groceries, food products and everyday household essentials at competitive wholesale and retail prices.','points'=>['Fresh vegetables, fruits and grocery items','Rice, flour, sugar and essential food products','Household and cleaning products','Personal care and daily essentials','Wholesale supplies for shops and businesses','Affordable retail shopping for families']],
    ['n'=>'03','cat'=>'Beauty & Cosmetics','icon'=>'fa-solid fa-wand-magic-sparkles','c1'=>'#F472B6','c2'=>'#EC4899','name'=>'EZYMART.LK','tag'=>'','text'=>'Your online destination for quality beauty, cosmetics and personal care products, bringing modern beauty essentials to customers across Sri Lanka.','points'=>['Skincare and facial care products','Makeup and cosmetic essentials','Hair care and styling products','Perfumes and fragrances','Personal hygiene products','Beauty accessories and lifestyle essentials']],
    ['n'=>'04','cat'=>'Music & Entertainment','icon'=>'fa-solid fa-music','c1'=>'#C084FC','c2'=>'#A855F7','name'=>'SINDU.LK','tag'=>'','text'=>'Your destination for musical instruments, professional audio equipment and entertainment essentials for musicians, artists, schools and music enthusiasts.','points'=>['Musical instruments and accessories','Speakers, amplifiers and sound systems','Microphones and audio recording equipment','DJ equipment and entertainment accessories','School music equipment and supplies','Professional audio solutions']],
    ['n'=>'05','cat'=>'Agriculture','icon'=>'fa-solid fa-seedling','c1'=>'#A3E635','c2'=>'#65A30D','name'=>'Jayathissa Lanka Agro','tag'=>'Agriculture • Fertilizers • Agro Supplies','text'=>'Supporting Sri Lankan agriculture with quality agricultural products, fertilizers and essential farming supplies for farmers, agricultural businesses and communities.','points'=>['Agricultural fertilizers and soil nutrients','Organic and inorganic fertilizers','Seeds and planting materials','Agricultural chemicals and crop protection products','Farming tools and equipment','Irrigation and agricultural accessories','Agricultural supplies for farmers and traders','Wholesale and retail agro product distribution']],
    ['n'=>'06','cat'=>'Transportation','icon'=>'fa-solid fa-bus','c1'=>'#60A5FA','c2'=>'#2563EB','name'=>'Jayathissa Lanka Express','tag'=>'Passenger Transport • Luxury Bus Hire • Special Hire','text'=>'Your trusted transportation partner, providing reliable daily passenger services and premium private transportation solutions throughout Sri Lanka.','points'=>['Daily passenger bus transportation','Luxury and premium coach services','Premium Ashok Leyland Viking bus services','Private luxury bus hire','Special hire and charter bus services','Wedding and event transportation','Corporate and group transportation','Private car and van hire','Long-distance and islandwide transportation'],'cta'=>'Visit Jayathissa Lanka Express'],
    ['n'=>'07','cat'=>'IT Solutions','icon'=>'fa-solid fa-laptop','c1'=>'#A78BFA','c2'=>'#7C3AED','name'=>'Jayathissa Lanka Technologies','tag'=>'','text'=>'Delivering innovative technology solutions, reliable IT equipment and digital services to support individuals, businesses and modern organizations.','points'=>['Desktop computers and laptops','Computer hardware and accessories','Printers, networking and IT equipment','Software installation and configuration','Website design and development','Business management systems','Technical support and IT maintenance','Digital transformation solutions']],
    ['n'=>'08','cat'=>'Digital Payments','icon'=>'fa-solid fa-credit-card','c1'=>'#FB923C','c2'=>'#EA580C','name'=>'Jayathissa Lanka Pay','tag'=>'Digital Payments • Utility Bills • Payment Centre','text'=>'Your convenient everyday digital payment centre, providing accessible and secure payment solutions for individuals, families and businesses.','points'=>['Mobile phone reloads and bill payments','Mobile and internet package payments','Electricity and water bill payments','Digital payment services','Everyday utility payment facilities','Merchant payment solutions','Convenient payment assistance','Daily transaction services']],
    ['n'=>'09','cat'=>'Fashion & Lifestyle','icon'=>'fa-solid fa-shirt','c1'=>'#FB7185','c2'=>'#E11D48','name'=>'Jayathissa Lanka Fashion & Lifestyle','tag'=>'','text'=>'Bringing together fashion, personal style and everyday lifestyle essentials with products designed for modern customers.','points'=>["Men's and women's fashion",'Clothing and accessories','Footwear and fashion essentials','Bags and lifestyle accessories','Everyday fashion products','Selected lifestyle and personal accessories']],
    ['n'=>'10','cat'=>'Vehicle Spare Parts','icon'=>'fa-solid fa-wrench','c1'=>'#94A3B8','c2'=>'#475569','name'=>'Jayathissa Lanka Spares','tag'=>'Heavy Vehicles • Modifications • Genuine Spare Parts','text'=>'Your trusted destination for heavy vehicle spare parts, genuine automotive components and professional vehicle modification products.','points'=>['Heavy vehicle spare parts and accessories','Genuine Ashok Leyland spare parts','Bus and truck body components','Vehicle lighting and electrical accessories','Interior and exterior vehicle accessories','Bus modification parts and equipment','Automotive fittings and accessories','Replacement components and maintenance supplies']],
    ['n'=>'11','cat'=>'Automotive Oils','icon'=>'fa-solid fa-oil-can','c1'=>'#FACC15','c2'=>'#CA8A04','name'=>'Jayathissa Lanka Lubricants','tag'=>'Engine Oils • Automotive Lubricants • Coolants','text'=>'Providing quality automotive lubricants and essential vehicle maintenance products for cars, buses, trucks, motorcycles and agricultural machinery.','points'=>['Engine oil — petrol and diesel','Brake oil and brake fluids','Gear oil and transmission oil','Coolants and radiator fluids','Hydraulic oil','Grease and industrial lubricants','Motorcycle engine oils','Heavy-duty commercial vehicle lubricants','Automotive maintenance fluids and accessories']],
    ['n'=>'12','cat'=>'Mobile Phones','icon'=>'fa-solid fa-mobile-screen','c1'=>'#2DD4BF','c2'=>'#0F766E','name'=>'Jayathissa Lanka Mobile','tag'=>'Brand New • Used • Buy & Sell','text'=>'Your destination for brand-new and carefully selected pre-owned smartphones at competitive prices, offering mobile technology for every budget.','points'=>['Brand-new Android smartphones','Brand-new Apple iPhones','Quality used Android phones','Pre-owned and used iPhones','Mobile phone buying and selling','Mobile accessories and chargers','Phone covers, screen protectors and cables','Competitive prices and affordable options']],
];
?>
<section class="jcc-folio jcc-reveal">
    <div class="container" data-division-swap>
        <header class="jcc-folio-head jcc-folio-head-row">
            <div>
                <p>Our Divisions</p>
                <h2>Twelve businesses, one company.</h2>
                <span>Twelve businesses serving Sri Lanka — from passenger transport and electronics to agriculture, fashion and digital payments.</span>
            </div>
            <div class="jcc-swap-controls">
                <button type="button" data-swap-prev aria-label="Previous division"><i class="fa-solid fa-arrow-left"></i></button>
                <p data-swap-count>01 / 12</p>
                <button type="button" data-swap-next aria-label="Next division"><i class="fa-solid fa-arrow-right"></i></button>
            </div>
        </header>
        <div class="jcc-swap">
            <div class="jcc-swap-nav" role="tablist" aria-label="Divisions">
                <?php foreach ($divisionCards as $i => $card): ?>
                    <button type="button" role="tab" data-swap-tab="<?= (int)$i ?>" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>">
                        <b><?= e($card['n']) ?></b>
                        <span><?= e($card['cat']) ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
            <div class="jcc-swap-stage">
                <?php foreach ($divisionCards as $i => $card):
                    $order = (int)$card['n'];
                    $href = url($divisionLinks[$order] ?? 'divisions.php');
                    $cta = ($card['cta'] ?? '') !== '' ? $card['cta'] : 'Open this division';
                ?>
                    <article class="jcc-folio-card<?= $i === 0 ? ' is-on' : '' ?>" style="--c1:<?= e($card['c1']) ?>;--c2:<?= e($card['c2']) ?>" role="tabpanel">
                        <aside class="jcc-folio-side">
                            <b><?= e($card['n']) ?></b>
                            <i class="<?= e($card['icon']) ?>"></i>
                            <small><?= e($card['cat']) ?></small>
                        </aside>
                        <div class="jcc-folio-main">
                            <h3><?= e($card['name']) ?></h3>
                            <?php if ($card['tag'] !== ''): ?><p class="jcc-folio-tag"><?= e($card['tag']) ?></p><?php endif; ?>
                            <p class="jcc-folio-text"><?= e($card['text']) ?></p>
                            <ul>
                                <?php foreach ($card['points'] as $point): ?>
                                    <li><?= e($point) ?></li>
                                <?php endforeach; ?>
                            </ul>
                            <?php if (!empty($card['cta'])): ?>
                                <a href="<?= e($href) ?>"><?= e($card['cta']) ?> <i class="fa-solid fa-arrow-right"></i></a>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</section>

<!-- FEATURED BUS SERVICES -->
<section class="jcc-fleet-v2 jcc-reveal">
    <div class="container">
        <div class="jcc-section-head-row mb-3">
            <div>
                <span class="jcc-intro-badge mb-2">
                    <span class="jcc-intro-badge-dot"></span>Jayathissa Lanka Express
                </span>
                <h2 class="section-title display-heading mb-1">Passenger fleet ready to board</h2>
                <p class="text-muted mb-0">Choose your coach, check live seats, and reserve online with instant QR e-tickets.</p>
            </div>
            <a href="<?= e(url('fleet.php')) ?>" class="btn btn-jcc-navy rounded-3 px-4">
                View Full Fleet <i class="fa-solid fa-arrow-right ms-2"></i>
            </a>
        </div>

        <div class="jcc-fleet-list">
            <?php foreach ($buses as $bus):
                $hasPhoto = !empty($bus['photo_path']) && is_file(ROOT_PATH . '/' . $bus['photo_path']);
                $isSoon = ($bus['status'] === 'coming_soon');
            ?>
                <article class="jcc-fleet-card-v2">
                    <div class="jcc-fleet-media">
                        <?php if ($hasPhoto): ?>
                            <img src="<?= e(url($bus['photo_path'])) ?>" alt="<?= e($bus['service_name']) ?>" loading="lazy" decoding="async">
                        <?php else: ?>
                            <div class="w-100 h-100 d-flex flex-column align-items-center justify-content-center text-white opacity-75">
                                <i class="fa-solid fa-bus fa-3x mb-2 text-warning"></i>
                                <span class="small fw-semibold"><?= e($bus['registration_no']) ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="jcc-fleet-body">
                        <div class="jcc-fleet-topline">
                            <h3><?= e($bus['service_name']) ?></h3>
                            <?php if ($isSoon): ?>
                                <span class="jcc-chip-status is-soon">Coming Soon</span>
                            <?php else: ?>
                                <span class="jcc-chip-status is-active"><span class="jcc-pulse-dot"></span>Active</span>
                            <?php endif; ?>
                        </div>
                        <p class="jcc-fleet-meta">
                            <span><?= e($bus['bus_code']) ?></span>
                            <span><?= e($bus['registration_no']) ?></span>
                            <?php if (!empty($bus['ntc_permit_no'])): ?>
                                <span>NTC <?= e($bus['ntc_permit_no']) ?></span>
                            <?php endif; ?>
                        </p>
                        <div class="jcc-fleet-route">
                            <i class="fa-solid fa-route"></i>
                            <span><?= e($bus['main_route_label']) ?></span>
                        </div>
                        <div class="jcc-fleet-foot">
                            <div class="jcc-fleet-specs">
                                <span><i class="fa-solid fa-chair"></i><?= (int)$bus['seat_capacity'] ?> Seats</span>
                                <span class="<?= $bus['is_ac'] ? 'is-ac' : '' ?>">
                                    <i class="fa-solid <?= $bus['is_ac'] ? 'fa-snowflake' : 'fa-wind' ?>"></i>
                                    <?= $bus['is_ac'] ? 'Full A/C Coach' : 'Non A/C' ?>
                                </span>
                                <span><i class="fa-solid fa-bus-simple"></i><?= e($bus['vehicle_type']) ?></span>
                            </div>
                            <div class="jcc-fleet-actions">
                                <?php if ($isSoon): ?>
                                    <a href="<?= e(url('fleet.php')) ?>" class="btn btn-outline-warning text-dark fw-bold rounded-3">
                                        Service Details <i class="fa-solid fa-arrow-right ms-1"></i>
                                    </a>
                                <?php else: ?>
                                    <a href="<?= e(url('booking.php?bus_id=' . (int)$bus['id'])) ?>" class="btn btn-jcc-gold">
                                        <i class="fa-solid fa-ticket me-1"></i>Book Seats
                                    </a>
                                    <a href="<?= e(url('routes.php#bus-' . (int)$bus['id'])) ?>" class="btn btn-outline-secondary rounded-3 fw-semibold">
                                        Timetable
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- REVIEWS -->
<section class="jcc-reviews jcc-reveal" id="reviews">
    <div class="container">
        <header class="jcc-reviews-head">
            <div>
                <p>Traveller reviews</p>
                <h2>What passengers say</h2>
            </div>
            <button type="button" class="btn btn-jcc-navy" data-review-open>Write a review</button>
        </header>
        <?php if ($reviews): ?>
            <div class="jcc-review-swap" data-review-swap>
                <div class="jcc-review-stage">
                    <?php foreach ($reviews as $i => $review): ?>
                        <article class="jcc-review-card<?= $i === 0 ? ' is-on' : '' ?>">
                            <div class="jcc-review-stars" aria-label="<?= (int)$review['rating'] ?> out of 5"><?= str_repeat('★', (int)$review['rating']) ?><?= str_repeat('☆', 5 - (int)$review['rating']) ?></div>
                            <blockquote><?= e($review['review_text']) ?></blockquote>
                            <footer>
                                <strong><?= e($review['author_name']) ?></strong>
                                <?php if ($review['author_place'] !== ''): ?><span><?= e($review['author_place']) ?></span><?php endif; ?>
                            </footer>
                        </article>
                    <?php endforeach; ?>
                </div>
                <?php if (count($reviews) > 1): ?>
                    <div class="jcc-review-controls">
                        <button type="button" data-review-prev aria-label="Previous review"><i class="fa-solid fa-arrow-left"></i></button>
                        <p data-review-count>01 / <?= str_pad((string)count($reviews), 2, '0', STR_PAD_LEFT) ?></p>
                        <button type="button" data-review-next aria-label="Next review"><i class="fa-solid fa-arrow-right"></i></button>
                    </div>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <p class="jcc-reviews-empty">No reviews yet. Be the first to share your journey.</p>
        <?php endif; ?>
    </div>
</section>

<div class="jcc-review-overlay" id="write-review" data-review-overlay hidden>
            <form class="jcc-review-form" method="post" action="<?= e(url('index.php')) ?>#reviews">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_review">
                <input class="jcc-review-trap" type="text" name="company_website" tabindex="-1" autocomplete="off">
                <div class="jcc-review-form-top">
                    <h3>Leave a review</h3>
                    <button type="button" data-review-close aria-label="Close">&times;</button>
                </div>
                <div class="jcc-review-fields">
                    <label>Name<input type="text" name="author_name" maxlength="80" required></label>
                    <label>Place<input type="text" name="author_place" maxlength="80" placeholder="Optional"></label>
                    <label>Rating
                        <select name="rating" required>
                            <option value="5">5 stars</option>
                            <option value="4">4 stars</option>
                            <option value="3">3 stars</option>
                            <option value="2">2 stars</option>
                            <option value="1">1 star</option>
                        </select>
                    </label>
                </div>
                <label>Review<textarea name="review_text" rows="4" maxlength="600" required></textarea></label>
            <button type="submit" class="btn btn-jcc-navy">Submit review</button>
        </form>
</div>

<!-- WHY CHOOSE US -->
<section class="jcc-why-v2 jcc-reveal">
    <div class="container">
        <div class="jcc-why-layout">
            <header>
                <p>Our Advantage</p>
                <h2>Why travellers choose Jayathissa Lanka</h2>
                <span>Built on dependable schedules, transparent fares, and modern online convenience.</span>
            </header>
            <div class="jcc-why-grid">
                <?php
                $reasons = [
                    ['fa-solid fa-shield-halved', 'Trust & Integrity', 'Transparent pricing, honest operations, and long-term community trust.'],
                    ['fa-solid fa-clock', 'Punctual Service', 'Structured daily schedules maintained independently across every route.'],
                    ['fa-solid fa-qrcode', 'Digital QR E-Tickets', 'Instant online reservations with verified QR tickets and self-service bookings.'],
                    ['fa-solid fa-headset', 'Dedicated Support', 'Care via 078 39 700 39 for bookings, luggage, and private bus hire.'],
                ];
                foreach ($reasons as $r):
                ?>
                    <article>
                        <i class="<?= $r[0] ?>"></i>
                        <div>
                            <h3><?= $r[1] ?></h3>
                            <p><?= $r[2] ?></p>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="jcc-cta-strip">
            <div>
                <h3>Ready to reserve your seat or hire a private coach?</h3>
                <p class="mb-0">Instant online seat selection with DirectPay card &amp; cash options + Text.lk SMS confirmation.</p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="<?= e(url('booking.php')) ?>" class="btn btn-jcc-gold px-4">
                    <i class="fa-solid fa-ticket me-2"></i>Book Online
                </a>
                <a href="tel:0783970039" class="btn btn-outline-light px-4 rounded-3 fw-semibold">
                    <i class="fa-solid fa-phone me-2"></i>078 39 700 39
                </a>
            </div>
        </div>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
