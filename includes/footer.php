<?php
/**
 * JCC.LK - Public Corporate Footer
 */
$fAddr = get_setting('company_address', COMPANY_ADDRESS);
$fPhone = get_setting('company_phone', COMPANY_PHONE);
$fEmail = get_setting('company_email', COMPANY_EMAIL);
?>
<footer class="jcc-footer no-print">
    <div class="jcc-footer-split">
        <aside class="jcc-footer-aside">
            <img src="<?= e(url('assets/images/jcc-logo-white.png')) ?>" alt="<?= e(COMPANY_NAME) ?>">
            <strong><?= e(get_setting('company_name', COMPANY_NAME)) ?></strong>
            <p><?= e(get_setting('company_tagline', COMPANY_TAGLINE)) ?></p>
            <ul>
                <li><i class="fa-solid fa-location-dot"></i><?= e($fAddr) ?></li>
                <li><i class="fa-solid fa-phone"></i><a href="tel:<?= e(clean_phone($fPhone)) ?>"><?= e($fPhone) ?></a></li>
                <li><i class="fa-solid fa-envelope"></i><a href="mailto:<?= e($fEmail) ?>"><?= e($fEmail) ?></a></li>
            </ul>
        </aside>
        <div class="jcc-footer-main">
            <div class="jcc-footer-cols">
                <div>
                    <h6>Corporate</h6>
                    <a href="<?= e(url('index.php')) ?>">Home</a>
                    <a href="<?= e(url('about.php')) ?>">About Us</a>
                    <a href="<?= e(url('team.php')) ?>">Our Team</a>
                    <a href="<?= e(url('divisions.php')) ?>">Business Divisions</a>
                    <a href="<?= e(url('contact.php')) ?>">Contact Us</a>
                    <a href="<?= e(url('faq.php')) ?>">FAQ</a>
                </div>
                <div>
                    <h6>Jayathissa Lanka Express</h6>
                    <a href="<?= e(url('express.php')) ?>">Express Landing</a>
                    <a href="<?= e(url('search.php')) ?>">Search Buses</a>
                    <a href="<?= e(url('routes.php')) ?>">Routes &amp; Schedules</a>
                    <a href="<?= e(url('fares.php')) ?>">Bus Fares</a>
                    <a href="<?= e(url('booking.php')) ?>">Online Seat Booking</a>
                    <a href="<?= e(url('my-bookings.php')) ?>">My Bookings</a>
                    <a href="<?= e(url('fleet.php')) ?>">Our Fleet</a>
                    <a href="<?= e(url('track.php')) ?>">Live Bus Tracking</a>
                    <a href="<?= e(url('special-hire.php')) ?>">Special Bus Hire</a>
                    <a href="<?= e(url('hire-car-van.php')) ?>">Car / Van Hire</a>
                </div>
                <div>
                    <h6>Policies &amp; Portal</h6>
                    <a href="<?= e(url('policy.php?type=terms')) ?>">Terms &amp; Conditions</a>
                    <a href="<?= e(url('policy.php?type=privacy')) ?>">Privacy Policy</a>
                    <a href="<?= e(url('policy.php?type=refund')) ?>">Cancellation &amp; Refund Policy</a>
                    <a href="<?= e(url('policy.php?type=baggage')) ?>">Passenger Baggage Policy</a>
                    <a class="jcc-footer-admin" href="<?= e(url('login.php')) ?>">Admin ERP Portal</a>
                </div>
            </div>
            <div class="jcc-footer-bottom">
                <span>&copy; <?= date('Y') ?> <?= e(COMPANY_NAME) ?> All rights reserved.</span>
                <span>Developed by <a href="https://www.facebook.com/chandilagroups/" target="_blank" rel="noopener">Chandila</a> &bull; <a href="https://www.jcc.lk">www.jcc.lk</a></span>
            </div>
        </div>
    </div>
</footer>
<?php
$waDigits = preg_replace('/\D+/', '', (string)$fPhone);
if (str_starts_with($waDigits, '0')) {
    $waDigits = '94' . substr($waDigits, 1);
}
?>
<?php if ($waDigits !== ''): ?>
<a class="jcc-wa-cat no-print" href="https://wa.me/c/<?= e($waDigits) ?>" target="_blank" rel="noopener">
    <i class="fa-brands fa-whatsapp" aria-hidden="true"></i>
    <span>View WhatsApp Catalogue</span>
</a>
<?php endif; ?>
<div class="jcc-float no-print">
    <button type="button" class="jcc-to-top" data-to-top aria-label="Back to top">
        <i class="fa-solid fa-arrow-up"></i>
    </button>
    <?php if ($waDigits !== ''): ?>
        <a class="jcc-wa" href="https://wa.me/<?= e($waDigits) ?>" target="_blank" rel="noopener" aria-label="Chat on WhatsApp">
            <i class="fa-brands fa-whatsapp"></i>
        </a>
    <?php endif; ?>
</div>
<div id="google_translate_element" aria-hidden="true"></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(url('assets/js/money-format.js')) ?>"></script>
<script src="<?= e(url('assets/js/main.js?v=ios5')) ?>" defer></script>
<script src="<?= e(url('assets/js/theme-lang.js')) ?>" defer></script>
<script src="<?= e(url('assets/js/scroll-reveal.js')) ?>" defer></script>
<script src="<?= e(url('assets/js/preserve-scroll.js?v=1')) ?>" defer></script>
<script src="<?= e(url('assets/js/popup.js?v=1')) ?>"></script>
<script src="https://translate.google.com/translate_a/element.js?cb=googleTranslateElementInit" async defer></script>
<?php if (!empty($extraScripts)): ?>
<?= $extraScripts ?>
<?php endif; ?>
</body>
</html>
