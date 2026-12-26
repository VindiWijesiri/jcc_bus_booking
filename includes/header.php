<?php
/**
 * JCC.LK - Public Corporate Header
 */
$pageTitle = $pageTitle ?? (COMPANY_SHORT . ' – ' . COMPANY_NAME);
$currentPage = basename($_SERVER['PHP_SELF'] ?? 'index.php');
$announcement = trim(get_content('announcement_bar', ''));
$sitePhone = get_setting('company_phone', COMPANY_PHONE);
$siteLogo = get_setting('company_logo_path', '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <meta name="description" content="JAYATHISSA LANKA ENTERPRISES (PVT) LTD – Diversified Sri Lankan business organisation and Jayathissa Lanka Express passenger bus online seat booking.">
    <title><?= e($pageTitle) ?></title>
    <link rel="icon" type="image/png" href="<?= e(url('assets/images/jcc-logo.png')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body>
<?php if ($announcement !== ''): ?>
<div class="jcc-announcement no-print">
    <div class="container d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div><i class="fa-solid fa-bullhorn text-warning me-2"></i><?= e($announcement) ?></div>
        <div class="d-flex align-items-center gap-3">
            <a href="tel:<?= e(clean_phone($sitePhone)) ?>"><i class="fa-solid fa-phone me-1"></i><?= e($sitePhone) ?></a>
            <a href="<?= e(url('login.php')) ?>"><i class="fa-solid fa-lock me-1"></i>ERP Login</a>
        </div>
    </div>
</div>
<?php endif; ?>

<nav class="navbar navbar-expand-lg jcc-navbar sticky-top no-print">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center" href="<?= e(url('index.php')) ?>">
            <?php if ($siteLogo !== '' && is_file(ROOT_PATH . '/' . $siteLogo)): ?>
                <img src="<?= e(url($siteLogo)) ?>" alt="<?= e(COMPANY_NAME) ?>" class="jcc-logo-img">
            <?php else: ?>
                <img src="<?= e(url('assets/images/jcc-logo.png')) ?>" alt="<?= e(COMPANY_NAME) ?>" class="jcc-logo-img">
            <?php endif; ?>
        </a>
        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#jccNavbar">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="jccNavbar">
            <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-1">
                <li class="nav-item"><a class="nav-link <?= $currentPage === 'index.php' ? 'active' : '' ?>" href="<?= e(url('index.php')) ?>">Home</a></li>
                <li class="nav-item"><a class="nav-link <?= $currentPage === 'about.php' ? 'active' : '' ?>" href="<?= e(url('about.php')) ?>">About Us</a></li>
                <li class="nav-item"><a class="nav-link <?= $currentPage === 'divisions.php' ? 'active' : '' ?>" href="<?= e(url('divisions.php')) ?>">Divisions</a></li>
                <li class="nav-item"><a class="nav-link <?= in_array($currentPage, ['express.php','search.php','routes.php','fares.php','fleet.php','special-hire.php'], true) ? 'active' : '' ?>" href="<?= e(url('express.php')) ?>">Express Buses</a></li>
                <li class="nav-item"><a class="nav-link <?= $currentPage === 'my-bookings.php' ? 'active' : '' ?>" href="<?= e(url('my-bookings.php')) ?>">My Bookings</a></li>
                <li class="nav-item"><a class="nav-link <?= $currentPage === 'faq.php' ? 'active' : '' ?>" href="<?= e(url('faq.php')) ?>">FAQ</a></li>
                <li class="nav-item"><a class="nav-link <?= $currentPage === 'contact.php' ? 'active' : '' ?>" href="<?= e(url('contact.php')) ?>">Contact</a></li>
                <li class="nav-item ms-lg-2 mt-2 mt-lg-0">
                    <a class="btn btn-jcc-gold btn-sm px-3" href="<?= e(url('booking.php')) ?>"><i class="fa-solid fa-ticket me-1"></i>Book Seat</a>
                </li>
            </ul>
        </div>
    </div>
</nav>
<?php if (!empty($showExpressNav)): ?>
    <?php require __DIR__ . '/express_nav.php'; ?>
<?php endif; ?>
<?php if ($flashes = render_flashes()): ?>
<div class="container mt-3 no-print"><?= $flashes ?></div>
<?php endif; ?>
