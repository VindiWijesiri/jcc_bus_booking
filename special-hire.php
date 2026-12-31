<?php
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Special Bus Hire – ' . EXPRESS_NAME;
$showExpressNav = true;
$buses = BusModel::allBuses(false);
$sitePhone = get_setting('company_phone', COMPANY_PHONE);
$siteAddress = get_setting('company_address', COMPANY_ADDRESS);
$submittedRef = null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $name = trim($_POST['customer_name'] ?? '');
    $mobile = trim($_POST['mobile'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $journeyDate = trim($_POST['journey_date'] ?? '');
    $returnDate = trim($_POST['return_date'] ?? '') ?: null;
    $pickup = trim($_POST['pickup_location'] ?? '');
    $destination = trim($_POST['destination'] ?? '');
    $pax = max(1, (int)($_POST['passenger_count'] ?? 1));
    $vehicle = trim($_POST['required_vehicle'] ?? '');
    $desc = trim($_POST['journey_description'] ?? '');
    $req = trim($_POST['additional_requirements'] ?? '');

    if ($name === '' || $mobile === '' || $journeyDate === '' || $pickup === '' || $destination === '') {
        $error = 'Please fill in all required fields marked with *.';
    } else {
        $ref = generate_ref('HIRE');
        $stmt = db()->prepare(
            'INSERT INTO special_hire_enquiries
             (enquiry_ref, customer_name, mobile, email, journey_date, return_date, pickup_location, destination, passenger_count, required_vehicle, journey_description, additional_requirements)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$ref, $name, $mobile, $email ?: null, $journeyDate, $returnDate, $pickup, $destination, $pax, $vehicle ?: null, $desc ?: null, $req ?: null]);
        $id = (int)db()->lastInsertId();
        add_notification('info', 'New Special Hire Enquiry ' . $ref, "$name requested a bus from $pickup to $destination on $journeyDate ($pax pax).", 'admin/bookings/special-hire.php');
        audit_log('create_special_hire', 'special_hire', $id, null, ['ref' => $ref, 'customer' => $name]);
        $submittedRef = $ref;
    }
}

$hireOccasions = [
    ['Weddings & Events', 'Coordinated group transport with punctual arrival and comfortable seating.', 'fa-solid fa-heart'],
    ['Pilgrimages & Tours', 'Reliable island-wide travel led by experienced long-distance drivers.', 'fa-solid fa-map-location-dot'],
    ['Corporate & Schools', 'Safe, formal charter quotations tailored for organisations and excursions.', 'fa-solid fa-building-user'],
];

require __DIR__ . '/includes/header.php';
?>
<link href="<?= e(url('assets/css/about.css?v=8')) ?>" rel="stylesheet">

<!-- FULL-BLEED CUSTOM BANNER HERO -->
<section class="jcc-about-hero">
    <div class="jcc-about-hero-bg" aria-hidden="true">
        <img src="<?= e(url('assets/images/special-hire-banner.jpg')) ?>" alt="Special Bus Hire & Private Charter">
        <div class="jcc-about-hero-scrim"></div>
    </div>
    <div class="container jcc-about-hero-inner">
        <span class="jcc-about-eyebrow">
            <span class="jcc-intro-badge-dot"></span>Private Charter Services
        </span>
        <h1>Special Bus Hire</h1>
        <p class="jcc-about-hero-lead">Request a private Jayathissa Lanka Express coach for weddings, pilgrimages, school tours, corporate trips, or special events across Sri Lanka.</p>
        <div class="d-flex flex-wrap gap-2">
            <a href="#hireForm" class="btn btn-jcc-gold px-4">
                <i class="fa-solid fa-paper-plane me-2"></i>Request a Quotation
            </a>
            <a href="<?= e(url('fleet.php')) ?>" class="btn btn-jcc-ghost px-4">
                <i class="fa-solid fa-bus me-2"></i>Inspect Our Coaches
            </a>
        </div>
        <div class="jcc-about-hero-meta">
            <span><i class="fa-solid fa-users"></i>49, 54 &amp; 59-Seat Coaches</span>
            <span><i class="fa-solid fa-file-invoice"></i>Formal Quotations</span>
            <span><i class="fa-solid fa-phone"></i><?= e($sitePhone) ?></span>
        </div>
    </div>
</section>

<!-- QUICK OCCASION CARDS -->
<section class="jcc-about-band" style="padding:3rem 0 2.5rem">
    <div class="container">
        <div class="row g-4">
            <?php foreach ($hireOccasions as $occ): ?>
                <div class="col-md-4">
                    <div class="jcc-value-card">
                        <div class="jcc-value-icon"><i class="<?= e($occ[2]) ?>"></i></div>
                        <h4><?= e($occ[0]) ?></h4>
                        <p><?= e($occ[1]) ?></p>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- ENQUIRY FORM & INFO SIDEBAR -->
<section class="jcc-about-band-alt" id="hireForm">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-8">
                <?php if ($submittedRef): ?>
                    <div class="jcc-exp-panel jcc-exp-panel-gold p-5 text-center border-success">
                        <div class="jcc-value-icon mx-auto mb-3" style="width:68px;height:68px;font-size:1.75rem;color:#16A34A;background:rgba(22,163,74,.12);border-color:rgba(22,163,74,.3)"><i class="fa-solid fa-circle-check"></i></div>
                        <h3 class="fw-bold mb-2" style="color:var(--jcc-navy);font-family:var(--jcc-display)">Enquiry Submitted Successfully!</h3>
                        <p class="text-muted mb-2">Your private hire reference number is:</p>
                        <div class="fs-3 fw-bold text-primary mb-3"><?= e($submittedRef) ?></div>
                        <p class="small text-muted mb-4 mx-auto" style="max-width:30rem">Our transport team will review your requirements and contact you shortly with a customised formal quotation.</p>
                        <a href="<?= e(url('special-hire.php')) ?>" class="btn btn-jcc-navy px-4">Submit Another Enquiry</a>
                    </div>
                <?php else: ?>
                    <div class="jcc-exp-panel jcc-exp-panel-gold">
                        <div class="jcc-exp-panel-head">
                            <div>
                                <h4 class="mb-0"><i class="fa-solid fa-van-shuttle text-warning me-2"></i>Private Coach Enquiry Form</h4>
                                <small class="text-muted">All enquiries are routed directly to our transport operations desk.</small>
                            </div>
                        </div>
                        <?php if ($error): ?><div class="alert alert-danger rounded-3"><?= e($error) ?></div><?php endif; ?>
                        <form method="post" class="row g-3">
                            <?= csrf_field() ?>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Customer Name *</label>
                                <input type="text" name="customer_name" class="form-control" required value="<?= e($_POST['customer_name'] ?? '') ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Mobile Number *</label>
                                <input type="tel" name="mobile" class="form-control" required placeholder="07X XXX XXXX" value="<?= e($_POST['mobile'] ?? '') ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Email Address</label>
                                <input type="email" name="email" class="form-control" value="<?= e($_POST['email'] ?? '') ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold">Journey Date *</label>
                                <input type="date" name="journey_date" class="form-control" required min="<?= date('Y-m-d') ?>" value="<?= e($_POST['journey_date'] ?? '') ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold">Return Date</label>
                                <input type="date" name="return_date" class="form-control" min="<?= date('Y-m-d') ?>" value="<?= e($_POST['return_date'] ?? '') ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Pickup Location *</label>
                                <input type="text" name="pickup_location" class="form-control" required value="<?= e($_POST['pickup_location'] ?? '') ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Destination *</label>
                                <input type="text" name="destination" class="form-control" required value="<?= e($_POST['destination'] ?? '') ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Passenger Count *</label>
                                <input type="number" name="passenger_count" class="form-control" required min="1" max="200" value="<?= e($_POST['passenger_count'] ?? '40') ?>">
                            </div>
                            <div class="col-md-8">
                                <label class="form-label small fw-semibold">Preferred Vehicle</label>
                                <select name="required_vehicle" class="form-select">
                                    <option value="">Any suitable coach</option>
                                    <?php foreach ($buses as $b):
                                        $vNo = bus_short_reg($b['registration_no'] ?? '', $b['bus_code'] ?? '');
                                        $vLabel = 'JAYATHISSA LANKA EXPRESS – ' . $vNo;
                                    ?>
                                        <option value="<?= e($vLabel . ' (' . $b['seat_capacity'] . ' Seats)') ?>"><?= e($vLabel) ?> — <?= e($b['vehicle_type']) ?> (<?= (int)$b['seat_capacity'] ?> seats)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold">Journey Description</label>
                                <textarea name="journey_description" class="form-control" rows="3" placeholder="Outline your route, stops, and schedule..."><?= e($_POST['journey_description'] ?? '') ?></textarea>
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-semibold">Additional Requirements</label>
                                <textarea name="additional_requirements" class="form-control" rows="2" placeholder="A/C preference, luggage needs, overnight stays..."><?= e($_POST['additional_requirements'] ?? '') ?></textarea>
                            </div>
                            <div class="col-12 pt-2">
                                <button type="submit" class="btn btn-jcc-gold btn-lg px-5 fw-bold"><i class="fa-solid fa-paper-plane me-2"></i>Submit Hire Enquiry</button>
                            </div>
                        </form>
                    </div>
                <?php endif; ?>
            </div>

            <div class="col-lg-4">
                <div class="jcc-exp-side-card">
                    <div class="jcc-exp-side-head">
                        <h5><i class="fa-solid fa-shield-halved text-warning me-2"></i>Why Hire With Us?</h5>
                    </div>
                    <div class="p-4">
                        <ul class="list-unstyled d-grid gap-3 small mb-4">
                            <li class="d-flex gap-2"><i class="fa-solid fa-circle-check text-success mt-1"></i><span>Modern 49, 54 &amp; 59-seat coaches</span></li>
                            <li class="d-flex gap-2"><i class="fa-solid fa-circle-check text-success mt-1"></i><span>Experienced, licensed drivers &amp; conductors</span></li>
                            <li class="d-flex gap-2"><i class="fa-solid fa-circle-check text-success mt-1"></i><span>Transparent formal quotations</span></li>
                            <li class="d-flex gap-2"><i class="fa-solid fa-circle-check text-success mt-1"></i><span>Island-wide trip coordination &amp; support</span></li>
                        </ul>
                        <div class="jcc-dossier-rows px-0 pt-2 border-top">
                            <div class="jcc-dossier-row px-0">
                                <i class="fa-solid fa-phone"></i>
                                <div>
                                    <small>Direct Hotline</small>
                                    <a href="tel:<?= e(clean_phone($sitePhone)) ?>"><?= e($sitePhone) ?></a>
                                </div>
                            </div>
                            <div class="jcc-dossier-row px-0">
                                <i class="fa-solid fa-location-dot"></i>
                                <div>
                                    <small>Head Office</small>
                                    <strong><?= e($siteAddress) ?></strong>
                                </div>
                            </div>
                        </div>
                        <a href="<?= e(url('contact.php')) ?>" class="btn btn-outline-secondary btn-sm w-100 mt-3 fw-semibold">Contact Support Team</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
