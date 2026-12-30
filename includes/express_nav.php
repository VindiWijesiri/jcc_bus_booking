<?php
/**
 * JCC.LK - Dedicated Jayathissa Lanka Express Sub-Navigation
 * Desktop (>=992px): Horizontal bar
 * Mobile/Tablet (<992px): Sleek collapsible toggle menu
 */
$cp = basename($_SERVER['PHP_SELF'] ?? '');
$expItems = [
    ['express.php',      'Express Home',        'fa-solid fa-bus'],
    ['search.php',       'Search Buses',        'fa-solid fa-magnifying-glass'],
    ['routes.php',       'Routes & Schedules',  'fa-solid fa-route'],
    ['fares.php',        'Bus Fares',           'fa-solid fa-tags'],
    ['booking.php',      'Online Seat Booking', 'fa-solid fa-ticket'],
    ['my-bookings.php',  'My Bookings',         'fa-solid fa-bookmark'],
    ['fleet.php',        'Our Fleet',           'fa-solid fa-bus-simple'],
    ['track.php',        'Live Track',          'fa-solid fa-location-crosshairs'],
    ['special-hire.php', 'Special Hire',        'fa-solid fa-van-shuttle'],
    ['hire-car-van.php', 'Car / Van Hire',      'fa-solid fa-car-side'],
];
$activeLabel = 'Express Menu';
foreach ($expItems as $it) {
    if ($cp === $it[0]) {
        $activeLabel = $it[1];
        break;
    }
}
?>
<div class="express-subnav no-print">
    <div class="container">
        <!-- Mobile / Tablet Toggle Trigger -->
        <div class="d-flex d-lg-none align-items-center justify-content-between py-2">
            <span class="small fw-bold text-warning d-inline-flex align-items-center gap-2">
                <i class="fa-solid fa-bus"></i>
                <span><?= e($activeLabel) ?></span>
            </span>
            <button class="btn btn-sm express-toggle-btn" type="button" data-bs-toggle="collapse" data-bs-target="#expressSubnavCollapse" aria-expanded="false" aria-controls="expressSubnavCollapse">
                <span>Express Menu</span>
                <i class="fa-solid fa-chevron-down ms-1 express-chevron"></i>
            </button>
        </div>

        <!-- Links: Collapsed toggle on mobile, horizontal bar on desktop -->
        <div class="collapse d-lg-block" id="expressSubnavCollapse">
            <div class="express-subnav-links py-2 py-lg-1">
                <?php foreach ($expItems as $it): ?>
                    <a href="<?= e(url($it[0])) ?>" class="nav-link <?= $cp === $it[0] ? 'active' : '' ?>">
                        <i class="<?= e($it[2]) ?> me-1 d-lg-none opacity-75"></i><?= e($it[1]) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>
<style>
.express-toggle-btn {
    background: rgba(245, 197, 66, 0.14);
    border: 1px solid rgba(245, 197, 66, 0.45);
    color: #F5C542;
    font-size: 0.78rem;
    font-weight: 700;
    border-radius: 999px;
    padding: 0.3rem 0.85rem;
}
.express-toggle-btn:hover,
.express-toggle-btn:focus {
    background: #F5C542;
    color: #071528;
    border-color: #F5C542;
}
.express-chevron {
    font-size: 0.65rem;
    transition: transform 0.22s ease;
}
.express-toggle-btn[aria-expanded="true"] .express-chevron {
    transform: rotate(180deg);
}
.express-subnav-links {
    display: flex;
    flex-wrap: nowrap;
    align-items: center;
    gap: 0.2rem;
    overflow-x: auto;
}
@media (max-width: 991.98px) {
    .express-subnav-links {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 0.35rem;
        border-top: 1px solid rgba(255, 255, 255, 0.12);
        padding-top: 0.65rem !important;
        padding-bottom: 0.75rem !important;
    }
    .express-subnav-links .nav-link {
        background: rgba(255, 255, 255, 0.06);
        border: 1px solid rgba(255, 255, 255, 0.1);
        border-radius: 10px;
        padding: 0.55rem 0.7rem !important;
        font-size: 0.82rem;
        white-space: normal;
    }
    .express-subnav-links .nav-link.active {
        background: rgba(245, 197, 66, 0.2);
        border-color: rgba(245, 197, 66, 0.55);
        color: #F5C542 !important;
    }
}
@media (max-width: 399.98px) {
    .express-subnav-links {
        grid-template-columns: 1fr;
    }
}
</style>
