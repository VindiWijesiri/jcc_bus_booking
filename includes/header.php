<?php
/**
 * JCC.LK - Public Corporate Header
 */
$pageTitle = $pageTitle ?? (COMPANY_SHORT . ' – ' . COMPANY_NAME);
$currentPage = basename($_SERVER['PHP_SELF'] ?? 'index.php');
$announcement = trim(get_content('announcement_bar', ''));
$sitePhone = get_setting('company_phone', COMPANY_PHONE);
$siteLogo = get_setting('company_logo_path', '');
$isHome = $currentPage === 'index.php';
$logoSrc = ($siteLogo !== '' && is_file(ROOT_PATH . '/' . $siteLogo))
    ? url($siteLogo)
    : url('assets/images/jcc-logo.png');

// Per-page SEO metadata
$seoDescriptions = [
    'index.php'        => 'JAYATHISSA LANKA ENTERPRISES (PVT) LTD (jcc.lk) – Diversified Sri Lankan company spanning 12 divisions and Jayathissa Lanka Express online bus seat booking.',
    'about.php'        => 'About Jayathissa Lanka Enterprises (Pvt) Ltd (Reg. PV 00284276) in Dehiattakandiya, Sri Lanka – our vision, mission, core values, and 12 business divisions.',
    'divisions.php'    => 'Explore 12 specialised Jayathissa Lanka business divisions: electronics, retail, cosmetics, music, agriculture, IT, transport, fashion, spares, lubricants & mobile.',
    'express.php'      => 'Jayathissa Lanka Express – Reliable scheduled passenger buses across Nuwaragala, Siripura, Dehiaththakandiya, Mahiyanganaya, Kandy & soon Colombo.',
    'search.php'       => 'Search available Jayathissa Lanka Express buses, live seat counts, departure times, and official stage fares across Sri Lanka.',
    'routes.php'       => 'Official daily routes, stops, and timetables for Jayathissa Lanka Express buses (NC-7431, ND-3774, HW-9897 & upcoming Colombo A/C Coach).',
    'fares.php'        => 'Official English & Sinhala bus fare stage tables and interactive fare calculator for Jayathissa Lanka Express routes in LKR.',
    'booking.php'      => 'Book Jayathissa Lanka Express bus seats online with interactive seat selection, QR e-tickets, cash or DirectPay card payment, and SMS confirmation.',
    'my-bookings.php'  => 'View your Jayathissa Lanka Express bus reservation, download your QR e-ticket PDF, check payment history, or request changes.',
    'fleet.php'        => 'Browse the Jayathissa Lanka Express fleet – 49, 54 & 59-seat coaches with verified permits, photos, routes, and amenities.',
    'track.php'        => 'Track live GPS locations, speed, and route trails of Jayathissa Lanka Express buses in real time on Google Maps.',
    'special-hire.php' => 'Request private bus hire & special coach charter quotes for weddings, pilgrimages, school tours, and corporate travel across Sri Lanka.',
    'faq.php'          => '87 official FAQs covering Jayathissa Lanka Express online bookings, luggage tickets, cancellations, fares, fleet, and customer support.',
    'contact.php'      => 'Contact Jayathissa Lanka Enterprises (Pvt) Ltd in Dehiattakandiya, Sri Lanka – Hotline 078 39 700 39 & email support.',
    'policy.php'       => 'Official Master Terms & Conditions, Privacy Policy, Cancellation & Refund Policy, and Passenger Baggage Policy of Jayathissa Lanka Enterprises (Pvt) Ltd.',
];
$seoBanners = [
    'about.php'        => 'assets/images/about-banner.jpg',
    'divisions.php'    => 'assets/images/divisions-banner.jpg',
    'express.php'      => 'assets/images/express-banner.jpg',
    'search.php'       => 'assets/images/search-banner.jpg',
    'routes.php'       => 'assets/images/routes-banner.jpg',
    'fares.php'        => 'assets/images/fares-banner.jpg',
    'booking.php'      => 'assets/images/booking-banner.jpg',
    'my-bookings.php'  => 'assets/images/my-bookings-banner.jpg',
    'fleet.php'        => 'assets/images/fleet-banner.jpg',
    'track.php'        => 'assets/images/track-banner.jpg',
    'special-hire.php' => 'assets/images/special-hire-banner.jpg',
    'faq.php'          => 'assets/images/faq-banner.jpg',
    'contact.php'      => 'assets/images/contact-banner.jpg',
];
$metaDescription = $metaDescription ?? ($seoDescriptions[$currentPage] ?? $seoDescriptions['index.php']);
$canonicalPath = $isHome ? '' : $currentPage;
$canonicalUrl = 'https://www.jcc.lk/' . $canonicalPath;
$ogImagePath = $seoBanners[$currentPage] ?? 'assets/images/express-banner.jpg';
$ogImageUrl = 'https://www.jcc.lk/' . $ogImagePath;
$metaRobots = in_array($currentPage, ['ticket.php', 'payment-directpay.php'], true) ? 'noindex, nofollow' : 'index, follow';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle) ?></title>
    <meta name="description" content="<?= e($metaDescription) ?>">
    <meta name="keywords" content="Jayathissa Lanka, JCC.LK, Jayathissa Lanka Express, Sri Lanka bus booking, Dehiattakandiya bus, Kandy Mahiyanganaya bus, online seat reservation, live bus tracking">
    <meta name="robots" content="<?= e($metaRobots) ?>">
    <meta name="author" content="<?= e(COMPANY_NAME) ?>">
    <meta name="theme-color" content="#0B1F3A">
    <link rel="canonical" href="<?= e($canonicalUrl) ?>">
    <!-- Open Graph / Facebook / WhatsApp -->
    <meta property="og:type" content="website">
    <meta property="og:locale" content="en_LK">
    <meta property="og:site_name" content="<?= e(COMPANY_NAME) ?>">
    <meta property="og:title" content="<?= e($pageTitle) ?>">
    <meta property="og:description" content="<?= e($metaDescription) ?>">
    <meta property="og:url" content="<?= e($canonicalUrl) ?>">
    <meta property="og:image" content="<?= e($ogImageUrl) ?>">
    <!-- Twitter Card -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= e($pageTitle) ?>">
    <meta name="twitter:description" content="<?= e($metaDescription) ?>">
    <meta name="twitter:image" content="<?= e($ogImageUrl) ?>">
    <script type="application/ld+json"><?= json_encode([
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'Organization',
                'name' => COMPANY_NAME,
                'url' => 'https://www.jcc.lk',
                'logo' => 'https://www.jcc.lk/assets/images/jcc-logo.png',
                'telephone' => '+94783970039',
                'email' => 'jayathissapvt@gmail.com',
                'address' => [
                    '@type' => 'PostalAddress',
                    'streetAddress' => '367, Muruthagaspitiya',
                    'addressLocality' => 'Dehiattakandiya',
                    'addressCountry' => 'LK',
                ],
                'taxID' => 'PV 00284276',
            ],
            [
                '@type' => 'WebSite',
                'name' => 'JCC.LK – ' . COMPANY_NAME,
                'url' => 'https://www.jcc.lk',
            ],
        ],
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?></script>
    <script>(function(){try{var t=localStorage.getItem('jcc_theme')||'light';document.documentElement.setAttribute('data-theme',t);document.documentElement.setAttribute('data-bs-theme',t);}catch(e){}})();</script>
    <link rel="icon" type="image/png" sizes="32x32" href="<?= e(url('assets/images/favicon-32.png')) ?>">
    <link rel="icon" type="image/png" sizes="256x256" href="<?= e(url('assets/images/favicon.png')) ?>">
    <link rel="apple-touch-icon" href="<?= e(url('assets/images/favicon.png')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
    <link rel="preconnect" href="https://cdnjs.cloudflare.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=Sora:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="<?= e(url('assets/css/style.css?v=footerbold')) ?>" rel="stylesheet">
    <link href="<?= e(url('assets/css/theme-dark.css?v=5')) ?>" rel="stylesheet">
    <link href="<?= e(url('assets/css/popup.css?v=1')) ?>" rel="stylesheet">
</head>
<body class="<?= $isHome ? 'page-home' : 'page-inner' ?>">
<header class="jcc-site-header no-print<?= $isHome ? ' is-transparent' : '' ?>" id="jccSiteHeader">
    <?php if ($announcement !== ''): ?>
    <div class="jcc-announce" id="jccAnnounce">
        <div class="container jcc-announce-inner">
            <p><?= e($announcement) ?></p>
            <a href="tel:<?= e(clean_phone($sitePhone)) ?>" class="jcc-announce-phone d-none d-md-inline-flex">
                <i class="fa-solid fa-phone"></i><?= e($sitePhone) ?>
            </a>
        </div>
    </div>
    <?php endif; ?>

    <nav class="navbar navbar-expand-lg jcc-navbar">
        <div class="container">
            <a class="navbar-brand jcc-brand" href="<?= e(url('index.php')) ?>">
                <img src="<?= e($logoSrc) ?>" alt="<?= e(COMPANY_NAME) ?>" class="jcc-logo-img">
            </a>

            <div class="d-flex align-items-center gap-2 d-lg-none ms-auto">
                <div class="dropdown notranslate" translate="no">
                    <button type="button" class="jcc-lang-drop-btn" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Select Language">
                        <i class="fa-solid fa-globe"></i><span data-lang-current>EN</span><i class="fa-solid fa-chevron-down" style="font-size:.6rem"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end jcc-lang-menu">
                        <li><button type="button" class="dropdown-item is-active" data-lang="en"><span>English</span><i class="fa-solid fa-check jcc-lang-check"></i></button></li>
                        <li><button type="button" class="dropdown-item" data-lang="si"><span>සිංහල</span><i class="fa-solid fa-check jcc-lang-check"></i></button></li>
                        <li><button type="button" class="dropdown-item" data-lang="ta"><span>தமிழ்</span><i class="fa-solid fa-check jcc-lang-check"></i></button></li>
                    </ul>
                </div>
                <button type="button" class="jcc-theme-btn" data-theme-toggle aria-label="Toggle dark mode"><i class="fa-solid fa-moon"></i></button>
                <a class="btn btn-jcc-gold jcc-nav-book-sm" href="<?= e(url('booking.php')) ?>">Book</a>
                <button class="navbar-toggler jcc-nav-toggle" type="button" aria-controls="jccNavbar" aria-expanded="false" aria-label="Toggle navigation">
                    <span></span><span></span><span></span>
                </button>
            </div>

            <div class="collapse navbar-collapse" id="jccNavbar">
                <ul class="navbar-nav ms-auto align-items-lg-center jcc-nav-list">
                    <li class="nav-item"><a class="nav-link <?= $currentPage === 'index.php' ? 'active' : '' ?>" href="<?= e(url('index.php')) ?>">Home</a></li>
                    <li class="nav-item"><a class="nav-link <?= $currentPage === 'about.php' ? 'active' : '' ?>" href="<?= e(url('about.php')) ?>">About</a></li>
                    <li class="nav-item"><a class="nav-link <?= $currentPage === 'divisions.php' ? 'active' : '' ?>" href="<?= e(url('divisions.php')) ?>">Divisions</a></li>
                    <li class="nav-item"><a class="nav-link <?= in_array($currentPage, ['express.php','search.php','routes.php','fares.php','fleet.php','track.php','special-hire.php'], true) ? 'active' : '' ?>" href="<?= e(url('express.php')) ?>">Express</a></li>
                    <li class="nav-item"><a class="nav-link <?= $currentPage === 'my-bookings.php' ? 'active' : '' ?>" href="<?= e(url('my-bookings.php')) ?>">My Bookings</a></li>
                    <li class="nav-item"><a class="nav-link <?= $currentPage === 'faq.php' ? 'active' : '' ?>" href="<?= e(url('faq.php')) ?>">FAQ</a></li>
                    <li class="nav-item"><a class="nav-link <?= $currentPage === 'contact.php' ? 'active' : '' ?>" href="<?= e(url('contact.php')) ?>">Contact</a></li>
                    <li class="nav-item ms-lg-2 d-none d-lg-flex align-items-center">
                        <div class="jcc-controls notranslate" translate="no">
                            <div class="dropdown">
                                <button type="button" class="jcc-lang-drop-btn" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Select Language">
                                    <i class="fa-solid fa-globe"></i><span data-lang-current>EN</span><i class="fa-solid fa-chevron-down" style="font-size:.6rem"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end jcc-lang-menu">
                                    <li><button type="button" class="dropdown-item is-active" data-lang="en"><span>English</span><i class="fa-solid fa-check jcc-lang-check"></i></button></li>
                                    <li><button type="button" class="dropdown-item" data-lang="si"><span>සිංහල</span><i class="fa-solid fa-check jcc-lang-check"></i></button></li>
                                    <li><button type="button" class="dropdown-item" data-lang="ta"><span>தமிழ்</span><i class="fa-solid fa-check jcc-lang-check"></i></button></li>
                                </ul>
                            </div>
                            <button type="button" class="jcc-theme-btn" data-theme-toggle aria-label="Toggle dark mode"><i class="fa-solid fa-moon"></i></button>
                        </div>
                    </li>
                    <li class="nav-item jcc-nav-cta d-none d-lg-block">
                        <a class="btn btn-jcc-gold jcc-nav-book" href="<?= e(url('booking.php')) ?>"><i class="fa-solid fa-ticket me-1"></i>Book Seat</a>
                    </li>
                    <li class="nav-item d-lg-none">
                        <a class="nav-link jcc-nav-phone" href="tel:<?= e(clean_phone($sitePhone)) ?>"><i class="fa-solid fa-phone"></i><?= e($sitePhone) ?></a>
                    </li>
                    <li class="nav-item d-lg-none mt-2">
                        <a class="btn btn-jcc-gold w-100" href="<?= e(url('booking.php')) ?>"><i class="fa-solid fa-ticket me-1"></i>Book Seat</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
</header>
<div class="jcc-header-spacer<?= $isHome ? ' d-none' : '' ?>" aria-hidden="true"></div>
<?php if (!empty($showExpressNav)): ?>
    <?php require __DIR__ . '/express_nav.php'; ?>
<?php endif; ?>
<?php if ($flashes = render_flashes()): ?>
<div class="container mt-3 no-print"><?= $flashes ?></div>
<?php endif; ?>
