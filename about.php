<?php
require_once __DIR__ . '/includes/bootstrap.php';

$pageTitle = 'About Us – ' . COMPANY_NAME;
$divisions = db()->query('SELECT * FROM business_divisions WHERE is_active = 1 ORDER BY sort_order ASC, id ASC')->fetchAll();
$buses = BusModel::allBuses(false);
$sitePhone = get_setting('company_phone', COMPANY_PHONE);
$siteAddress = get_setting('company_address', COMPANY_ADDRESS);

$coreValues = [
    ['Trust and Integrity', 'We build lasting relationships through transparent conduct, honest commitments, and accountable governance across every division.', 'fa-solid fa-handshake'],
    ['Customer Commitment', 'Every division places individuals, families, entrepreneurs, and organisations at the heart of its decisions and service design.', 'fa-solid fa-heart'],
    ['Quality and Reliability', 'Practical products and dependable services engineered for everyday Sri Lankan needs — backed by real support.', 'fa-solid fa-award'],
    ['Innovation and Technology', 'Modern digital platforms like www.jcc.lk streamline online reservations, payments, SMS alerts, and business operations.', 'fa-solid fa-microchip'],
    ['Professionalism', 'Trained staff, disciplined operations, verified safety records, and courteous customer service across every sector.', 'fa-solid fa-user-tie'],
    ['Continuous Development', 'Ongoing investment in fleet standards, technology, service quality, and sustainable opportunities for communities.', 'fa-solid fa-chart-line'],
];

$pillars = [
    ['01', 'Diversified Portfolio', '12 specialised business divisions united under one trusted Sri Lankan corporate identity.', false],
    ['02', 'Registered Entity', 'Incorporated private company (PV 00284276) headquartered in Dehiattakandiya, Sri Lanka.', true],
    ['03', 'Modern Fleet', '4 independent express coaches connecting regional & inter-provincial routes — plus upcoming Colombo A/C service.', false],
    ['04', 'Digital Ecosystem', 'Online seat reservations, QR e-tickets, DirectPay card gateway, Text.lk SMS alerts, and live ERP management.', true],
];

require __DIR__ . '/includes/header.php';
?>
<link href="<?= e(url('assets/css/about.css?v=7')) ?>" rel="stylesheet">

<!-- FULL-BLEED CUSTOM BANNER HERO -->
<section class="jcc-about-hero">
    <div class="jcc-about-hero-bg" aria-hidden="true">
        <img src="<?= e(url('assets/images/about-banner.jpg')) ?>" alt="Jayathissa Lanka Enterprises">
        <div class="jcc-about-hero-scrim"></div>
    </div>
    <div class="container jcc-about-hero-inner">
        <span class="jcc-about-eyebrow">
            <span class="jcc-intro-badge-dot"></span>About Jayathissa Lanka
        </span>
        <h1><?= e(COMPANY_NAME) ?></h1>
        <p class="jcc-about-hero-lead"><?= e(COMPANY_TAGLINE) ?> Serving individuals, families, entrepreneurs, and organisations across Sri Lanka through a growing portfolio of specialised business divisions.</p>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= e(url('divisions.php')) ?>" class="btn btn-jcc-gold px-4">
                <i class="fa-solid fa-grid-2 me-2"></i>Explore 12 Divisions
            </a>
            <a href="<?= e(url('booking.php')) ?>" class="btn btn-jcc-ghost px-4">
                <i class="fa-solid fa-ticket me-2"></i>Book Express Bus
            </a>
        </div>
        <div class="jcc-about-hero-meta">
            <span><i class="fa-solid fa-certificate"></i>Reg. No: PV 00284276</span>
            <span><i class="fa-solid fa-location-dot"></i><?= e($siteAddress) ?></span>
            <span><i class="fa-solid fa-phone"></i><?= e($sitePhone) ?></span>
        </div>
    </div>
</section>

<!-- COMPANY PROFILE (Matches Homepage .jcc-welcome-frame) -->
<section class="jcc-welcome">
    <div class="container">
        <div class="jcc-welcome-frame">
            <aside class="jcc-welcome-rail">
                <p>Corporate Profile</p>
                <h2>Jayathissa Lanka</h2>
                <ul>
                    <li><strong><?= count($divisions) ?></strong> Business Divisions</li>
                    <li><strong><?= count($buses) ?></strong> Express Coaches</li>
                    <li><strong>PV 00284276</strong> Company Reg. No.</li>
                    <li><strong>2026</strong> Digital Platform</li>
                </ul>
                <span>Dehiattakandiya, Sri Lanka</span>
            </aside>
            <div class="jcc-welcome-body">
                <h3>Who We Are</h3>
                <p><?= e(get_content('company_intro')) ?></p>
                <p style="color:#475569"><?= e(get_content('who_we_are')) ?></p>
                <div class="jcc-welcome-pair mt-3">
                    <article>
                        <h4>Vision</h4>
                        <p><?= e(get_content('vision')) ?></p>
                    </article>
                    <article>
                        <h4>Mission</h4>
                        <p><?= e(get_content('mission')) ?></p>
                    </article>
                </div>
                <div class="d-flex flex-wrap gap-3 align-items-center pt-1">
                    <a href="<?= e(url('express.php')) ?>" class="btn btn-jcc-navy btn-sm px-3">Jayathissa Lanka Express</a>
                    <a href="<?= e(url('policy.php?type=terms')) ?>" class="small fw-bold text-decoration-none">Master Terms &amp; Conditions <i class="fa-solid fa-arrow-right ms-1"></i></a>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- STRATEGIC PILLARS -->
<section class="jcc-about-band">
    <div class="container">
        <div class="jcc-v2-head text-center">
            <span class="jcc-intro-badge"><span class="jcc-intro-badge-dot"></span>At a Glance</span>
            <h2 class="section-title display-heading mb-2">One Network. Multiple Businesses. One Trusted Name.</h2>
            <p class="jcc-lede mx-auto mb-0">Built on strong local roots in Dehiattakandiya and powered by modern enterprise systems serving customers islandwide.</p>
        </div>
        <div class="jcc-pillar-row">
            <?php foreach ($pillars as $pl): ?>
                <article class="jcc-pillar<?= $pl[3] ? ' gold-top' : '' ?>">
                    <b><?= e($pl[0]) ?></b>
                    <h5><?= e($pl[1]) ?></h5>
                    <p><?= e($pl[2]) ?></p>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- CORE VALUES -->
<section class="jcc-about-band-alt">
    <div class="container">
        <div class="jcc-v2-head text-center">
            <span class="jcc-intro-badge"><span class="jcc-intro-badge-dot"></span>What Guides Us</span>
            <h2 class="section-title display-heading mb-2">Our Core Values</h2>
            <p class="jcc-lede mx-auto mb-0">Six principles that guide how every Jayathissa Lanka division serves customers, partners, and communities.</p>
        </div>
        <div class="row g-4">
            <?php foreach ($coreValues as $val): ?>
                <div class="col-md-6 col-lg-4">
                    <div class="jcc-value-card">
                        <div class="jcc-value-icon"><i class="<?= e($val[2]) ?>"></i></div>
                        <h4><?= e($val[0]) ?></h4>
                        <p><?= e($val[1]) ?></p>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- 12 BUSINESS DIVISIONS QUICK DIRECTORY -->
<section class="jcc-about-band">
    <div class="container">
        <div class="jcc-section-head-row mb-4">
            <div>
                <span class="jcc-intro-badge mb-2"><span class="jcc-intro-badge-dot"></span>Our Business Portfolio</span>
                <h2 class="section-title display-heading mb-1"><?= count($divisions) ?> Specialised Divisions</h2>
                <p class="text-muted mb-0">Each division focuses on its industry while upholding our shared standard of service and trust.</p>
            </div>
            <a href="<?= e(url('divisions.php')) ?>" class="btn btn-jcc-navy rounded-3 px-4">Full Divisions Page <i class="fa-solid fa-arrow-right ms-2"></i></a>
        </div>
        <div class="row g-3">
            <?php
            $divPalette = [
                1 => ['#8B6CFF','#6D4DFF','rgba(109,77,255,0.4)'], 2 => ['#34D399','#16A34A','rgba(22,163,74,0.4)'],
                3 => ['#F472B6','#EC4899','rgba(236,72,153,0.4)'], 4 => ['#C084FC','#9333EA','rgba(147,51,234,0.4)'],
                5 => ['#84CC16','#4D7C0F','rgba(77,124,15,0.4)'],  6 => ['#3B82F6','#1D4ED8','rgba(29,78,216,0.45)'],
                7 => ['#6366F1','#4338CA','rgba(67,56,202,0.4)'],  8 => ['#FB923C','#EA580C','rgba(234,88,12,0.4)'],
                9 => ['#FB7185','#E11D48','rgba(225,29,72,0.4)'],  10 => ['#64748B','#334155','rgba(51,65,85,0.4)'],
                11 => ['#FACC15','#CA8A04','rgba(202,138,4,0.4)'], 12 => ['#2DD4BF','#0F766E','rgba(15,118,110,0.4)'],
            ];
            foreach ($divisions as $div):
                $pal = $divPalette[(int)$div['sort_order']] ?? ['#3B82F6','#1D4ED8','rgba(29,78,216,0.4)'];
            ?>
                <div class="col-sm-6 col-lg-4 col-xl-3">
                    <a href="<?= e(url($div['link_url'] ?: 'divisions.php')) ?>" class="jcc-about-div-pill">
                        <span class="jcc-div-badge-sm" style="--div-c1:<?= e($pal[0]) ?>;--div-c2:<?= e($pal[1]) ?>;--div-glow:<?= e($pal[2]) ?>"><i class="<?= e($div['icon_class']) ?>"></i></span>
                        <div>
                            <strong><?= e($div['name']) ?></strong>
                            <span><?= e($div['tagline']) ?></span>
                        </div>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- EXPRESS FLEET SNAPSHOT -->
<section class="jcc-about-band-alt">
    <div class="container">
        <div class="jcc-section-head-row mb-4">
            <div>
                <span class="jcc-intro-badge mb-2"><span class="jcc-intro-badge-dot"></span>Passenger Transportation</span>
                <h2 class="section-title display-heading mb-1">Jayathissa Lanka Express Fleet</h2>
                <p class="text-muted mb-0">Four independent coach profiles serving daily regional, Kandy, and upcoming Colombo expressway routes.</p>
            </div>
            <a href="<?= e(url('fleet.php')) ?>" class="btn btn-outline-primary rounded-3 px-4 fw-semibold">View Full Fleet</a>
        </div>
        <div class="row g-4">
            <?php foreach ($buses as $bus):
                $hasPhoto = !empty($bus['photo_path']) && is_file(ROOT_PATH . '/' . $bus['photo_path']);
            ?>
                <div class="col-md-6 col-lg-3">
                    <div class="jcc-card overflow-hidden h-100 d-flex flex-column">
                        <div class="bus-photo-frame" style="height:170px">
                            <?php if ($hasPhoto): ?>
                                <img src="<?= e(url($bus['photo_path'])) ?>" alt="<?= e($bus['service_name']) ?>" loading="lazy" decoding="async">
                            <?php else: ?>
                                <div class="w-100 h-100 d-flex align-items-center justify-content-center text-white"><i class="fa-solid fa-bus fa-2x text-warning"></i></div>
                            <?php endif; ?>
                            <div class="bus-photo-scrim"></div>
                            <div class="bus-photo-overlay-top">
                                <span class="badge bg-warning text-dark"><?= e($bus['bus_code']) ?></span>
                                <span class="badge bg-<?= $bus['status']==='coming_soon'?'light text-dark':'success' ?>"><?= $bus['status']==='coming_soon'?'Soon':'Active' ?></span>
                            </div>
                            <div class="bus-photo-overlay-bottom small fw-bold"><?= e($bus['registration_no']) ?></div>
                        </div>
                        <div class="p-3 small flex-grow-1 d-flex flex-column">
                            <div class="fw-bold mb-1" style="color:var(--jcc-navy)"><?= e($bus['service_name']) ?></div>
                            <div class="text-muted mb-2 flex-grow-1"><?= e($bus['vehicle_type']) ?> &bull; <?= (int)$bus['seat_capacity'] ?> Seats</div>
                            <div class="text-muted" style="font-size:.78rem"><i class="fa-solid fa-route text-warning me-1"></i><?= e($bus['main_route_label']) ?></div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- DIGITAL TRANSFORMATION + CORPORATE DOSSIER -->
<section class="jcc-digital-band">
    <div class="container">
        <div class="row g-4 g-xl-5 align-items-center">
            <!-- Left: Digital Platform Capabilities -->
            <div class="col-lg-7">
                <span class="jcc-why-eyebrow mb-2">Digital Transformation</span>
                <h2 class="jcc-digital-heading">Connected Corporate Platform — www.jcc.lk</h2>
                <p class="jcc-digital-lead"><?= e(get_content('digital_transformation')) ?></p>

                <div class="jcc-cap-grid">
                    <div class="jcc-cap-card">
                        <span class="jcc-cap-icon"><i class="fa-solid fa-qrcode"></i></span>
                        <div>
                            <strong>Online Seats &amp; QR E-Tickets</strong>
                            <span>Interactive seat map selection with instant scannable electronic tickets.</span>
                        </div>
                    </div>
                    <div class="jcc-cap-card">
                        <span class="jcc-cap-icon"><i class="fa-solid fa-credit-card"></i></span>
                        <div>
                            <strong>DirectPay &amp; Cash Options</strong>
                            <span>Flexible card gateway verification and cash-on-boarding reservations.</span>
                        </div>
                    </div>
                    <div class="jcc-cap-card">
                        <span class="jcc-cap-icon"><i class="fa-solid fa-comment-sms"></i></span>
                        <div>
                            <strong>Text.lk SMS Confirmations</strong>
                            <span>Automated booking &amp; confirmation SMS dispatched directly to passengers.</span>
                        </div>
                    </div>
                    <div class="jcc-cap-card">
                        <span class="jcc-cap-icon"><i class="fa-solid fa-mobile-screen-button"></i></span>
                        <div>
                            <strong>Live Conductor Portal</strong>
                            <span>Real-time bus seat updates, boarding check-ins, and cash collection sync.</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right: Registered Company Identity Dossier Card -->
            <div class="col-lg-5">
                <div class="jcc-dossier">
                    <div class="jcc-dossier-head">
                        <div class="jcc-dossier-brand">
                            <img src="<?= e(url('assets/images/favicon.png')) ?>" alt="JCC">
                            <div>
                                <h4>Corporate Registry</h4>
                                <small>Official Company Details</small>
                            </div>
                        </div>
                        <span class="jcc-dossier-reg">PV 00284276</span>
                    </div>
                    <div class="jcc-dossier-rows">
                        <div class="jcc-dossier-row">
                            <i class="fa-solid fa-building"></i>
                            <div>
                                <small>Registered Entity</small>
                                <strong><?= e(COMPANY_NAME) ?></strong>
                            </div>
                        </div>
                        <div class="jcc-dossier-row">
                            <i class="fa-solid fa-location-dot"></i>
                            <div>
                                <small>Head Office</small>
                                <strong><?= e($siteAddress) ?></strong>
                            </div>
                        </div>
                        <div class="jcc-dossier-row">
                            <i class="fa-solid fa-phone"></i>
                            <div>
                                <small>Business &amp; Transport Hotline</small>
                                <a href="tel:<?= e(clean_phone($sitePhone)) ?>"><?= e($sitePhone) ?></a>
                            </div>
                        </div>
                        <div class="jcc-dossier-row">
                            <i class="fa-solid fa-envelope"></i>
                            <div>
                                <small>Official Email</small>
                                <a href="mailto:jayathissapvt@gmail.com">jayathissapvt@gmail.com</a>
                            </div>
                        </div>
                        <div class="jcc-dossier-row">
                            <i class="fa-solid fa-globe"></i>
                            <div>
                                <small>Official Website</small>
                                <a href="https://www.jcc.lk">www.jcc.lk</a>
                            </div>
                        </div>
                    </div>
                    <div class="jcc-dossier-actions">
                        <a href="<?= e(url('team.php')) ?>" class="btn btn-jcc-navy btn-sm flex-grow-1 fw-bold"><i class="fa-solid fa-people-group me-1"></i>Our Team</a>
                        <a href="<?= e(url('contact.php')) ?>" class="btn btn-jcc-gold btn-sm flex-grow-1 fw-bold">Contact Us</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
