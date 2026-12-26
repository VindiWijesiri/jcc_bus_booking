<?php
/**
 * JCC.LK - Public Corporate Footer
 */
$fAddr = get_setting('company_address', COMPANY_ADDRESS);
$fPhone = get_setting('company_phone', COMPANY_PHONE);
$fEmail = get_setting('company_email', COMPANY_EMAIL);
?>
<footer class="jcc-footer mt-5 no-print">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-4">
                <div class="d-inline-block bg-white rounded-3 px-3 py-2 mb-3 shadow-sm">
                    <img src="<?= e(url('assets/images/jcc-logo.png')) ?>" alt="<?= e(COMPANY_NAME) ?>" style="height:40px;width:auto;display:block">
                </div>
                <p class="small mb-2 fw-semibold text-white"><?= e(get_setting('company_name', COMPANY_NAME)) ?></p>
                <p class="small mb-3"><?= e(get_setting('company_tagline', COMPANY_TAGLINE)) ?></p>
                <p class="small mb-1"><i class="fa-solid fa-location-dot text-warning me-2"></i><?= e($fAddr) ?></p>
                <p class="small mb-1"><i class="fa-solid fa-phone text-warning me-2"></i><a href="tel:<?= e(clean_phone($fPhone)) ?>"><?= e($fPhone) ?></a></p>
                <p class="small mb-0"><i class="fa-solid fa-envelope text-warning me-2"></i><a href="mailto:<?= e($fEmail) ?>"><?= e($fEmail) ?></a></p>
            </div>
            <div class="col-6 col-lg-2">
                <h6>Corporate</h6>
                <ul class="list-unstyled d-grid gap-2">
                    <li><a href="<?= e(url('index.php')) ?>">Home</a></li>
                    <li><a href="<?= e(url('about.php')) ?>">About Us</a></li>
                    <li><a href="<?= e(url('divisions.php')) ?>">Business Divisions</a></li>
                    <li><a href="<?= e(url('contact.php')) ?>">Contact Us</a></li>
                    <li><a href="<?= e(url('faq.php')) ?>">FAQ</a></li>
                </ul>
            </div>
            <div class="col-6 col-lg-3">
                <h6>Jayathissa Lanka Express</h6>
                <ul class="list-unstyled d-grid gap-2">
                    <li><a href="<?= e(url('express.php')) ?>">Express Landing</a></li>
                    <li><a href="<?= e(url('search.php')) ?>">Search Buses</a></li>
                    <li><a href="<?= e(url('routes.php')) ?>">Routes &amp; Schedules</a></li>
                    <li><a href="<?= e(url('fares.php')) ?>">Bus Fares</a></li>
                    <li><a href="<?= e(url('booking.php')) ?>">Online Seat Booking</a></li>
                    <li><a href="<?= e(url('my-bookings.php')) ?>">My Bookings</a></li>
                    <li><a href="<?= e(url('fleet.php')) ?>">Our Fleet</a></li>
                    <li><a href="<?= e(url('special-hire.php')) ?>">Special Bus Hire</a></li>
                </ul>
            </div>
            <div class="col-lg-3">
                <h6>Policies &amp; Portal</h6>
                <ul class="list-unstyled d-grid gap-2">
                    <li><a href="<?= e(url('policy.php?type=terms')) ?>">Terms &amp; Conditions</a></li>
                    <li><a href="<?= e(url('policy.php?type=privacy')) ?>">Privacy Policy</a></li>
                    <li><a href="<?= e(url('policy.php?type=refund')) ?>">Cancellation &amp; Refund Policy</a></li>
                    <li><a href="<?= e(url('policy.php?type=baggage')) ?>">Passenger Baggage Policy</a></li>
                    <li class="pt-2"><a href="<?= e(url('login.php')) ?>" class="btn btn-outline-warning btn-sm"><i class="fa-solid fa-shield-halved me-1"></i>Admin ERP Portal</a></li>
                </ul>
            </div>
        </div>
        <div class="jcc-footer-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>&copy; <?= date('Y') ?> <?= e(COMPANY_NAME) ?> All rights reserved.</div>
            <div>Official Website: <a href="https://www.jcc.lk" class="text-warning">www.jcc.lk</a></div>
        </div>
    </div>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(url('assets/js/money-format.js')) ?>"></script>
<script src="<?= e(url('assets/js/main.js')) ?>"></script>
<?php if (!empty($extraScripts)): ?>
<?= $extraScripts ?>
<?php endif; ?>
</body>
</html>
