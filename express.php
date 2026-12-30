<?php
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Jayathissa Lanka Express – Reliable Journeys. Professional Service.';
$showExpressNav = true;
$buses = BusModel::allBuses(false);
$schedules = BusModel::busSchedules(null, true);
$stops = BusModel::allSearchableStops();
$sitePhone = get_setting('company_phone', COMPANY_PHONE);
$siteAddress = get_setting('company_address', COMPANY_ADDRESS);

$activeCount = count(array_filter($buses, fn($b) => ($b['status'] ?? '') === 'active'));
$expressHighlights = [
    ['01', 'Verified Fleet', 'Four independent coach profiles with dedicated routes, seat layouts, permits, and daily schedules.', false],
    ['02', 'Instant Seat Map', 'Live seat availability prevents double booking with automatic temporary holds and DB transactions.', true],
    ['03', 'Flexible Payments', 'Pay cash on boarding or via DirectPay card gateway, backed by automated Text.lk SMS alerts.', false],
    ['04', 'QR E-Tickets', 'Receive a verifiable electronic ticket instantly and manage changes anytime in My Bookings.', true],
];

require __DIR__ . '/includes/header.php';
?>
<link href="<?= e(url('assets/css/about.css?v=9')) ?>" rel="stylesheet">

<!-- FULL-BLEED CUSTOM BANNER HERO (Matches About Us) -->
<section class="jcc-about-hero">
    <div class="jcc-about-hero-bg" aria-hidden="true">
        <img src="<?= e(url('assets/images/express-banner.jpg')) ?>" alt="Jayathissa Lanka Express">
        <div class="jcc-about-hero-scrim"></div>
    </div>
    <div class="container jcc-about-hero-inner">
        <span class="jcc-about-eyebrow">
            <span class="jcc-intro-badge-dot"></span>Passenger Transportation Division
        </span>
        <h1><?= e(EXPRESS_NAME) ?></h1>
        <p class="jcc-about-hero-lead"><?= e(EXPRESS_TAGLINE) ?> Daily scheduled passenger services connecting Nuwaragala, Siripura, Ihala Yakkure, Dehiaththakandiya, Mahiyanganaya, Kandy, and our upcoming A/C Expressway Coach to Colombo.</p>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= e(url('booking.php')) ?>" class="btn btn-jcc-gold px-4">
                <i class="fa-solid fa-ticket me-2"></i>Reserve Your Seat
            </a>
            <a href="<?= e(url('routes.php')) ?>" class="btn btn-jcc-ghost px-4">
                <i class="fa-solid fa-clock me-2"></i>View Timetables
            </a>
        </div>
        <div class="jcc-about-hero-meta">
            <span><i class="fa-solid fa-bus"></i><?= $activeCount ?> Active Coaches &bull; <?= count($buses) ?> Total Fleet</span>
            <span><i class="fa-solid fa-clock"></i><?= count($schedules) ?> Daily Trips</span>
            <span><i class="fa-solid fa-phone"></i><?= e($sitePhone) ?></span>
        </div>
    </div>
</section>

<!-- QUICK SEARCH BAR (Overlapping Card) -->
<div class="container jcc-exp-search-float">
    <div class="jcc-exp-search-card">
        <form action="<?= e(url('search.php')) ?>" method="get" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-muted mb-1"><i class="fa-solid fa-location-dot text-warning me-1"></i>Departure Stop</label>
                <div class="jcc-stop" data-stop-dd>
                    <input type="text" name="from" class="form-control" placeholder="Select boarding stop" required autocomplete="off">
                    <div class="jcc-stop-menu" hidden>
                        <?php foreach ($stops as $st): ?>
                            <button type="button" data-value="<?= e($st['stop_name_en']) ?>">
                                <strong><?= e($st['stop_name_en']) ?></strong>
                                <?php if (!empty($st['stop_name_si'])): ?><small><?= e($st['stop_name_si']) ?></small><?php endif; ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-muted mb-1"><i class="fa-solid fa-flag-checkered text-primary me-1"></i>Destination Stop</label>
                <div class="jcc-stop" data-stop-dd>
                    <input type="text" name="to" class="form-control" placeholder="Select destination stop" required autocomplete="off">
                    <div class="jcc-stop-menu" hidden>
                        <?php foreach ($stops as $st): ?>
                            <button type="button" data-value="<?= e($st['stop_name_en']) ?>">
                                <strong><?= e($st['stop_name_en']) ?></strong>
                                <?php if (!empty($st['stop_name_si'])): ?><small><?= e($st['stop_name_si']) ?></small><?php endif; ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-muted mb-1"><i class="fa-solid fa-calendar-day text-warning me-1"></i>Journey Date</label>
                <input type="date" name="date" class="form-control" value="<?= date('Y-m-d') ?>" min="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="col-md-1 col-5">
                <label class="form-label small fw-semibold text-muted mb-1">Pax</label>
                <input type="number" name="passengers" class="form-control" value="1" min="1" max="10">
            </div>
            <div class="col-md-2 col-7">
                <button type="submit" class="btn btn-jcc-navy w-100 fw-semibold"><i class="fa-solid fa-magnifying-glass me-1"></i>Search</button>
            </div>
        </form>
        <datalist id="expStops">
            <?php foreach ($stops as $st): ?>
                <option value="<?= e($st['stop_name_en']) ?>"><?= e($st['stop_name_si'] ?? '') ?></option>
            <?php endforeach; ?>
        </datalist>
    </div>
</div>

<!-- DIVISION PROFILE (Matches About Us .jcc-welcome-frame) -->
<section class="jcc-welcome" style="padding-top:3.25rem">
    <div class="container">
        <div class="jcc-welcome-frame">
            <aside class="jcc-welcome-rail">
                <p>Transport Division</p>
                <h2>Express Network</h2>
                <ul>
                    <li><strong><?= count($buses) ?></strong> Independent Coaches</li>
                    <li><strong><?= count($schedules) ?></strong> Scheduled Journeys</li>
                    <li><strong><?= count($stops) ?>+</strong> Registered Stops</li>
                    <li><strong>NTC A11307</strong> Kandy Route Permit</li>
                </ul>
                <span>Dehiattakandiya, Sri Lanka</span>
            </aside>
            <div class="jcc-welcome-body">
                <h3>Reliable Passenger Transportation Across Sri Lanka</h3>
                <p>Jayathissa Lanka Express operates independent, well-maintained coaches across vital regional and inter-provincial corridors linking Nuwaragala, Siripura, Ihala Yakkure, Dehiaththakandiya, Mahiyanganaya, and Kandy — with our upcoming Full A/C Expressway Coach preparing to connect Dehiaththakandiya directly with Colombo.</p>
                <div class="jcc-welcome-pair mt-3">
                    <article>
                        <h4>Scheduled Services</h4>
                        <p>Every bus maintains its own timetable, fare stages, seating chart, and dedicated crew so departures remain dependable.</p>
                    </article>
                    <article>
                        <h4>Private Bus Hire</h4>
                        <p>Modern 49, 54, and 59-seat coaches available for weddings, pilgrimages, school excursions, and corporate travel.</p>
                    </article>
                </div>
                <div class="d-flex flex-wrap gap-3 align-items-center pt-1">
                    <a href="<?= e(url('special-hire.php')) ?>" class="btn btn-jcc-navy btn-sm px-3"><i class="fa-solid fa-van-shuttle me-1"></i>Request Special Hire</a>
                    <a href="<?= e(url('fares.php')) ?>" class="small fw-bold text-decoration-none">Browse Official Fare Stages <i class="fa-solid fa-arrow-right ms-1"></i></a>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- FLEET SHOWCASE -->
<section class="jcc-about-band-alt">
    <div class="container">
        <div class="jcc-section-head-row mb-4">
            <div>
                <span class="jcc-intro-badge mb-2"><span class="jcc-intro-badge-dot"></span>Active Fleet</span>
                <h2 class="section-title display-heading mb-1">Choose Your Express Coach</h2>
                <p class="text-muted mb-0">Independent bus profiles with separate timetables, fare tables, and seat reservations.</p>
            </div>
            <a href="<?= e(url('fleet.php')) ?>" class="btn btn-outline-primary rounded-3 px-4 fw-semibold">Full Fleet Details</a>
        </div>
        <div class="row g-4">
            <?php foreach ($buses as $bus):
                $hasPhoto = !empty($bus['photo_path']) && is_file(ROOT_PATH . '/' . $bus['photo_path']);
            ?>
                <div class="col-md-6">
                    <div class="jcc-exp-fleet-card">
                        <div class="bus-photo-frame" style="height:245px">
                            <?php if ($hasPhoto): ?>
                                <img src="<?= e(url($bus['photo_path'])) ?>" alt="<?= e($bus['service_name']) ?>" loading="lazy" decoding="async">
                            <?php else: ?>
                                <div class="w-100 h-100 d-flex flex-column align-items-center justify-content-center text-white opacity-75">
                                    <i class="fa-solid fa-bus fa-4x mb-2 text-warning"></i>
                                    <span class="fw-semibold"><?= e($bus['registration_no']) ?></span>
                                </div>
                            <?php endif; ?>
                            <div class="bus-photo-scrim"></div>
                            <div class="bus-photo-overlay-top">
                                <span class="badge bg-warning text-dark shadow-sm"><?= e($bus['bus_code']) ?></span>
                                <?php if ($bus['status'] === 'coming_soon'): ?>
                                    <span class="badge badge-coming-soon shadow-sm">COMING SOON</span>
                                <?php else: ?>
                                    <span class="badge bg-success shadow-sm">OPERATING DAILY</span>
                                <?php endif; ?>
                            </div>
                            <div class="bus-photo-overlay-bottom">
                                <h5 class="fw-bold mb-0"><?= e($bus['service_name']) ?></h5>
                                <div class="small text-warning fw-semibold"><?= e($bus['registration_no']) ?></div>
                            </div>
                        </div>
                        <div class="px-3 pt-3">
                            <?php $stickerCompact = true; require __DIR__ . '/includes/route_sticker.php'; ?>
                        </div>
                        <div class="p-4 flex-grow-1 d-flex flex-column">
                            <div class="jcc-exp-spec-grid mb-3">
                                <div class="jcc-exp-spec-item">
                                    <small>Vehicle Type</small>
                                    <strong><?= e($bus['vehicle_type']) ?></strong>
                                </div>
                                <div class="jcc-exp-spec-item">
                                    <small>Capacity<?= $bus['ntc_permit_no'] ? ' / Permit' : '' ?></small>
                                    <strong><?= (int)$bus['seat_capacity'] ?> Seats<?= $bus['ntc_permit_no'] ? ' &bull; ' . e($bus['ntc_permit_no']) : '' ?></strong>
                                </div>
                            </div>
                            <p class="small mb-2"><i class="fa-solid fa-route text-warning me-2"></i><strong><?= e($bus['main_route_label']) ?></strong></p>
                            <p class="small text-muted mb-3 flex-grow-1"><?= e($bus['description']) ?></p>
                            <div class="d-flex flex-wrap gap-2 pt-2 border-top">
                                <?php if ($bus['status'] === 'coming_soon'): ?>
                                    <a href="<?= e(url('contact.php?subject=' . urlencode('Launch Updates: ' . $bus['service_name']))) ?>" class="btn btn-outline-warning text-dark btn-sm fw-semibold">Notify Me on Launch</a>
                                <?php else: ?>
                                    <a href="<?= e(url('booking.php?bus_id=' . (int)$bus['id'])) ?>" class="btn btn-jcc-gold btn-sm fw-bold">Book Seats</a>
                                    <a href="<?= e(url('fares.php?bus_id=' . (int)$bus['id'])) ?>" class="btn btn-outline-primary btn-sm fw-semibold">Fare Stages</a>
                                    <a href="<?= e(url('routes.php#bus-' . (int)$bus['id'])) ?>" class="btn btn-outline-secondary btn-sm fw-semibold">Timetable</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- SERVICE PILLARS -->
<section class="jcc-about-band">
    <div class="container">
        <div class="jcc-v2-head text-center">
            <span class="jcc-intro-badge"><span class="jcc-intro-badge-dot"></span>Why Ride With Us</span>
            <h2 class="section-title display-heading mb-2">Built for Punctual, Comfortable Journeys</h2>
            <p class="jcc-lede mx-auto mb-0">From online seat selection to real-time conductor check-ins, every journey runs on one unified platform.</p>
        </div>
        <div class="jcc-pillar-row">
            <?php foreach ($expressHighlights as $pl): ?>
                <article class="jcc-pillar<?= $pl[3] ? ' gold-top' : '' ?>">
                    <b><?= e($pl[0]) ?></b>
                    <h5><?= e($pl[1]) ?></h5>
                    <p><?= e($pl[2]) ?></p>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- DIGITAL BOOKING CTA BAND -->
<section class="jcc-digital-band">
    <div class="container">
        <div class="row g-4 align-items-center">
            <div class="col-lg-7">
                <span class="jcc-why-eyebrow mb-2">Seamless Travel Tech</span>
                <h2 class="jcc-digital-heading">Reserve Online. Board With Your QR Ticket.</h2>
                <p class="jcc-digital-lead">Skip the queue with instant online reservations, verified stage-based fares, DirectPay card or cash options, and automated SMS confirmations.</p>
                <div class="jcc-cap-grid">
                    <div class="jcc-cap-card">
                        <span class="jcc-cap-icon"><i class="fa-solid fa-magnifying-glass"></i></span>
                        <div><strong>Search Any Stop Pair</strong><span>Automatic fare difference calculated from approved stages.</span></div>
                    </div>
                    <div class="jcc-cap-card">
                        <span class="jcc-cap-icon"><i class="fa-solid fa-qrcode"></i></span>
                        <div><strong>Instant QR Verification</strong><span>Download, print, or show your e-ticket directly on mobile.</span></div>
                    </div>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="jcc-dossier">
                    <div class="jcc-dossier-head">
                        <div class="jcc-dossier-brand">
                            <img src="<?= e(url('assets/images/favicon.png')) ?>" alt="JCC">
                            <div>
                                <h4>Passenger Support</h4>
                                <small>Bookings, Luggage &amp; Hire</small>
                            </div>
                        </div>
                        <span class="jcc-dossier-reg">EXPRESS</span>
                    </div>
                    <div class="jcc-dossier-rows">
                        <div class="jcc-dossier-row"><i class="fa-solid fa-phone"></i><div><small>Transport Hotline</small><a href="tel:<?= e(clean_phone($sitePhone)) ?>"><?= e($sitePhone) ?></a></div></div>
                        <div class="jcc-dossier-row"><i class="fa-solid fa-location-dot"></i><div><small>Head Office</small><strong><?= e($siteAddress) ?></strong></div></div>
                        <div class="jcc-dossier-row"><i class="fa-solid fa-bookmark"></i><div><small>Existing Ticket</small><a href="<?= e(url('my-bookings.php')) ?>">Manage My Bookings</a></div></div>
                    </div>
                    <div class="jcc-dossier-actions">
                        <a href="<?= e(url('booking.php')) ?>" class="btn btn-jcc-gold btn-sm flex-grow-1 fw-bold">Book Seats Now</a>
                        <a href="<?= e(url('faq.php')) ?>" class="btn btn-outline-secondary btn-sm flex-grow-1 fw-semibold">Read FAQs</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
