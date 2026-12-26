<?php
/**
 * JCC.LK - Dedicated Jayathissa Lanka Express Sub-Navigation
 */
$cp = basename($_SERVER['PHP_SELF'] ?? '');
?>
<div class="express-subnav no-print">
    <div class="container">
        <div class="d-flex align-items-center overflow-auto py-1 gap-1">
            <a href="<?= e(url('express.php')) ?>" class="nav-link <?= $cp === 'express.php' ? 'active' : '' ?>"><i class="fa-solid fa-bus me-1"></i>Express Home</a>
            <a href="<?= e(url('search.php')) ?>" class="nav-link <?= $cp === 'search.php' ? 'active' : '' ?>">Search Buses</a>
            <a href="<?= e(url('routes.php')) ?>" class="nav-link <?= $cp === 'routes.php' ? 'active' : '' ?>">Routes &amp; Schedules</a>
            <a href="<?= e(url('fares.php')) ?>" class="nav-link <?= $cp === 'fares.php' ? 'active' : '' ?>">Bus Fares</a>
            <a href="<?= e(url('booking.php')) ?>" class="nav-link <?= $cp === 'booking.php' ? 'active' : '' ?>">Online Seat Booking</a>
            <a href="<?= e(url('my-bookings.php')) ?>" class="nav-link <?= $cp === 'my-bookings.php' ? 'active' : '' ?>">My Bookings</a>
            <a href="<?= e(url('fleet.php')) ?>" class="nav-link <?= $cp === 'fleet.php' ? 'active' : '' ?>">Our Fleet</a>
            <a href="<?= e(url('special-hire.php')) ?>" class="nav-link <?= $cp === 'special-hire.php' ? 'active' : '' ?>">Special Hire</a>
            <a href="<?= e(url('faq.php')) ?>" class="nav-link <?= $cp === 'faq.php' ? 'active' : '' ?>">FAQ</a>
        </div>
    </div>
</div>
