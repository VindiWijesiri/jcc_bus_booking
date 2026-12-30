<?php
/**
 * JCC.LK - Dedicated Luxury Car / Van Hire Page
 * Toyota KDH (Silver) & Toyota C-HR (White) — Wedding, Airport, Wandana & Corporate Hire
 * Saves enquiries directly into `special_hire_enquiries` (Admin Quotations & PDF).
 */
require_once __DIR__ . '/includes/bootstrap.php';

$pageTitle = 'Car & Van Hire – Toyota KDH & C-HR | ' . COMPANY_SHORT;
$metaDescription = 'Luxury Toyota KDH (Silver) & Toyota C-HR (White) hire with driver across Sri Lanka — Wedding Hire, Airport Transfers, Wandana Tours & Corporate Travel by Jayathissa Lanka Enterprises.';
$submittedRef = null;
$formError = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $formError = 'Your session expired. Please refresh and submit again.';
    } else {
        $name     = mb_substr(trim((string)($_POST['customer_name'] ?? '')), 0, 150);
        $mobile   = mb_substr(trim((string)($_POST['mobile'] ?? '')), 0, 30);
        $email    = mb_substr(trim((string)($_POST['email'] ?? '')), 0, 150) ?: null;
        $vehicle  = mb_substr(trim((string)($_POST['required_vehicle'] ?? 'Toyota KDH (Silver)')), 0, 120);
        $service  = mb_substr(trim((string)($_POST['service_type'] ?? 'Wedding Hire')), 0, 80);
        $jDate    = trim((string)($_POST['journey_date'] ?? ''));
        $rDate    = trim((string)($_POST['return_date'] ?? '')) ?: null;
        $pickup   = mb_substr(trim((string)($_POST['pickup_location'] ?? '')), 0, 180);
        $dest     = mb_substr(trim((string)($_POST['destination'] ?? '')), 0, 180);
        $pax      = max(1, min(30, (int)($_POST['passenger_count'] ?? (str_contains($vehicle, 'C-HR') ? 4 : 10))));
        $notes    = trim((string)($_POST['additional_requirements'] ?? '')) ?: null;

        if ($name === '' || $mobile === '' || $jDate === '' || $pickup === '' || $dest === '') {
            $formError = 'Please complete all required fields marked with *.';
        } else {
            try {
                $ref = generate_ref('CVH');
                $desc = "$service — $vehicle ($pickup to $dest)";
                db()->prepare(
                    'INSERT INTO special_hire_enquiries
                     (enquiry_ref, customer_name, mobile, email, journey_date, return_date,
                      pickup_location, destination, passenger_count, required_vehicle,
                      purpose, journey_description, additional_requirements, quotation_status)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
                )->execute([
                    $ref, $name, $mobile, $email, $jDate, $rDate,
                    $pickup, $dest, $pax, $vehicle,
                    $service, $desc, $notes, 'new',
                ]);
                $enquiryId = (int)db()->lastInsertId();
                $submittedRef = $ref;
                add_notification(
                    'info',
                    "New Car/Van Hire $ref",
                    "$name requested $vehicle ($service) for $jDate ($pickup → $dest).",
                    'admin/bookings/special-hire.php'
                );
                audit_log('car_van_hire_enquiry', 'special_hire', $enquiryId, null, ['ref' => $ref, 'vehicle' => $vehicle, 'service' => $service]);
            } catch (Throwable $e) {
                $formError = 'Could not submit your request right now. Please call ' . COMPANY_PHONE . '.';
                error_log('Car/Van hire error: ' . $e->getMessage());
            }
        }
    }
}

$phoneClean = preg_replace('/[^0-9]/', '', COMPANY_PHONE);
$waNumber = str_starts_with($phoneClean, '0') ? ('94' . substr($phoneClean, 1)) : $phoneClean;

require __DIR__ . '/includes/header.php';
require __DIR__ . '/includes/express_nav.php';
?>
<link href="<?= e(url('assets/css/about.css?v=10')) ?>" rel="stylesheet">
<style>
/* Dedicated Luxury Car / Van Hire Theme — Deep Navy, Royal Blue & Gold */
.cvh-hero {
    position: relative;
    background: radial-gradient(circle at 18% 20%, rgba(29,78,216,.24), transparent 46%),
                radial-gradient(circle at 86% 75%, rgba(212,160,23,.18), transparent 42%),
                linear-gradient(135deg, #040D1A 0%, #071528 52%, #0B2447 100%);
    color: #fff;
    padding: 4.5rem 0 4rem;
    overflow: hidden;
    border-bottom: 3px solid #D4A017;
}
.cvh-eyebrow {
    display: inline-flex; align-items: center; gap: .5rem;
    padding: .38rem .95rem; border-radius: 999px;
    background: rgba(245,197,66,.14); border: 1px solid rgba(245,197,66,.4);
    color: #F5C542; font-size: .78rem; font-weight: 700; letter-spacing: .4px;
}
.cvh-hero h1 {
    font-family: var(--jcc-display, 'Inter', sans-serif);
    font-size: clamp(2.1rem, 4.4vw, 3.45rem);
    font-weight: 800; line-height: 1.08; letter-spacing: -.02em;
    color: #fff;
}
.cvh-hero h1 span { color: #F5C542; }
.cvh-btn-gold {
    background: linear-gradient(135deg, #F5C542, #D4A017);
    color: #071528; border: 0; font-weight: 800;
    border-radius: 999px; padding: .75rem 1.7rem;
    box-shadow: 0 10px 26px rgba(212,160,23,.32);
    transition: transform .2s ease, box-shadow .2s ease;
    text-decoration: none; display: inline-flex; align-items: center; gap: .45rem;
}
.cvh-btn-gold:hover { transform: translateY(-2px); box-shadow: 0 14px 32px rgba(212,160,23,.45); color: #071528; }
.cvh-btn-ghost {
    border: 1px solid rgba(255,255,255,.32); color: #fff; font-weight: 700;
    border-radius: 999px; padding: .75rem 1.55rem; background: rgba(255,255,255,.06);
    text-decoration: none; display: inline-flex; align-items: center; gap: .45rem;
    transition: background .2s ease, border-color .2s ease;
}
.cvh-btn-ghost:hover { background: rgba(255,255,255,.14); border-color: #F5C542; color: #F5C542; }
.cvh-stat-bar {
    display: flex; flex-wrap: wrap; gap: 2rem; margin-top: 2rem;
    padding-top: 1.5rem; border-top: 1px solid rgba(255,255,255,.12);
}
.cvh-stat-bar strong { display: block; font-size: 1.45rem; color: #F5C542; font-weight: 800; line-height: 1.1; }
.cvh-stat-bar small { color: rgba(226,232,240,.78); font-size: .78rem; }

.cvh-mini-card {
    background: #fff; border-radius: 20px; overflow: hidden;
    box-shadow: 0 22px 46px rgba(0,0,0,.38);
    border: 1px solid rgba(255,255,255,.18);
    transition: transform .25s ease;
}
.cvh-mini-card:hover { transform: translateY(-6px); }
.cvh-mini-img { position: relative; aspect-ratio: 4/3; overflow: hidden; background: #0B1F3A; }
.cvh-mini-img img { width: 100%; height: 100%; object-fit: cover; display: block; }
.cvh-mini-pill {
    position: absolute; top: 12px; left: 12px;
    background: rgba(7,21,40,.84); backdrop-filter: blur(6px);
    color: #F5C542; font-size: .68rem; font-weight: 700;
    padding: .28rem .7rem; border-radius: 999px; border: 1px solid rgba(245,197,66,.35);
}
.cvh-mini-body { padding: .95rem 1.1rem; color: #0B1F3A; }
.cvh-mini-body strong { display: block; font-size: 1.02rem; }
.cvh-mini-body small { color: #64748B; font-size: .76rem; }

.cvh-section { padding: 4.5rem 0; background: #F4F7FC; }
.cvh-section-white { padding: 4.5rem 0; background: #FFFFFF; }
.cvh-pill-lbl {
    display: inline-block; padding: .28rem .85rem; border-radius: 999px;
    background: rgba(29,78,216,.1); color: #1D4ED8; font-size: .7rem; font-weight: 800;
    letter-spacing: 1px; text-transform: uppercase; margin-bottom: .75rem;
}
.cvh-sec-title { font-family: var(--jcc-display, 'Inter', sans-serif); font-size: clamp(1.75rem, 3vw, 2.35rem); font-weight: 800; color: #0B1F3A; margin-bottom: .5rem; }

.cvh-fleet-card {
    background: #fff; border-radius: 22px; overflow: hidden;
    border: 1px solid #E2E8F0;
    box-shadow: 0 10px 34px rgba(11,31,58,.08);
    height: 100%; display: flex; flex-direction: column;
    transition: transform .25s ease, box-shadow .25s ease;
}
.cvh-fleet-card:hover { transform: translateY(-5px); box-shadow: 0 20px 44px rgba(11,31,58,.14); }
.cvh-fleet-media { position: relative; aspect-ratio: 16/10; overflow: hidden; background: #0B1F3A; }
.cvh-fleet-media img { width: 100%; height: 100%; object-fit: cover; transition: transform .5s ease; }
.cvh-fleet-card:hover .cvh-fleet-media img { transform: scale(1.04); }
.cvh-fleet-badges {
    position: absolute; bottom: 14px; left: 14px; display: flex; flex-wrap: wrap; gap: .4rem;
}
.cvh-fleet-badges span {
    font-size: .7rem; font-weight: 700; padding: .28rem .72rem; border-radius: 999px;
}
.cvh-b-blue { background: #1D4ED8; color: #fff; }
.cvh-b-white { background: #fff; color: #0B1F3A; }
.cvh-b-gold { background: #071528; color: #F5C542; border: 1px solid rgba(245,197,66,.45); }
.cvh-fleet-body { padding: 1.6rem; flex: 1; display: flex; flex-direction: column; }
.cvh-feat-grid { display: grid; grid-template-columns: 1fr 1fr; gap: .55rem 1rem; margin: 1rem 0 1.4rem; font-size: .86rem; color: #334155; }
.cvh-feat-grid i { color: #059669; margin-right: .4rem; }
.cvh-req-btn {
    margin-top: auto; width: 100%;
    background: linear-gradient(135deg, #0B1F3A 0%, #1D4ED8 100%);
    color: #fff; border: 0; border-radius: 12px; padding: .82rem 1rem;
    font-weight: 700; transition: transform .18s ease, box-shadow .18s ease;
}
.cvh-req-btn:hover { transform: translateY(-2px); box-shadow: 0 10px 24px rgba(29,78,216,.3); color: #F5C542; }

.cvh-srv-card {
    background: #fff; border: 1px solid #E2E8F0; border-radius: 18px;
    padding: 1.5rem; height: 100%;
    box-shadow: 0 6px 20px rgba(11,31,58,.05);
    transition: transform .2s ease, border-color .2s ease;
}
.cvh-srv-card:hover { transform: translateY(-4px); border-color: #D4A017; }
.cvh-srv-ico {
    width: 48px; height: 48px; border-radius: 14px;
    background: linear-gradient(135deg, #0B1F3A, #1D4ED8);
    color: #F5C542; display: flex; align-items: center; justify-content: center;
    font-size: 1.15rem; margin-bottom: 1rem;
}

.cvh-why-wrap {
    background: #fff; border-radius: 24px; padding: 2.2rem;
    border: 1px solid #E2E8F0; box-shadow: 0 10px 32px rgba(11,31,58,.07);
}
.cvh-why-item {
    border: 1px solid #E2E8F0; border-radius: 14px; padding: 1.1rem 1.2rem;
    background: #F8FAFC; height: 100%;
}
.cvh-why-item strong { display: block; color: #0B1F3A; font-size: .92rem; margin-bottom: .3rem; }
.cvh-why-item p { margin: 0; font-size: .8rem; color: #64748B; }
.cvh-why-item.is-featured {
    background: linear-gradient(135deg, #071528 0%, #0B2447 55%, #1D4ED8 100%);
    color: #fff; border-color: #D4A017;
}
.cvh-why-item.is-featured strong { color: #F5C542; }
.cvh-why-item.is-featured p { color: rgba(226,232,240,.88); }

.cvh-form-card {
    background: #fff; border-radius: 24px; padding: 2.4rem;
    border: 1px solid #E2E8F0; box-shadow: 0 18px 46px rgba(11,31,58,.1);
}
.cvh-submit-btn {
    background: linear-gradient(135deg, #0B1F3A 0%, #1D4ED8 100%);
    color: #fff; border: 0; border-radius: 12px; padding: .92rem 1.5rem;
    font-size: 1rem; font-weight: 800; width: 100%;
    box-shadow: 0 10px 24px rgba(11,31,58,.24);
    transition: transform .18s ease;
}
.cvh-submit-btn:hover { transform: translateY(-2px); color: #F5C542; }

/* Dark Theme Parity */
html[data-theme="dark"] .cvh-section,
html[data-theme="dark"] .cvh-section-white { background: #05080F !important; }
html[data-theme="dark"] .cvh-sec-title,
html[data-theme="dark"] .cvh-fleet-body h3,
html[data-theme="dark"] .cvh-srv-card h5,
html[data-theme="dark"] .cvh-why-wrap h3,
html[data-theme="dark"] .cvh-why-item:not(.is-featured) strong { color: #F8FAFC !important; }
html[data-theme="dark"] .cvh-fleet-card,
html[data-theme="dark"] .cvh-srv-card,
html[data-theme="dark"] .cvh-why-wrap,
html[data-theme="dark"] .cvh-form-card,
html[data-theme="dark"] .cvh-mini-body { background: #0E1420 !important; border-color: #1F2937 !important; color: #E2E8F0 !important; }
html[data-theme="dark"] .cvh-mini-body strong { color: #F8FAFC !important; }
html[data-theme="dark"] .cvh-why-item:not(.is-featured) { background: #141C2B !important; border-color: #243044 !important; }
html[data-theme="dark"] .cvh-feat-grid { color: #CBD5E1; }

@media (max-width: 575.98px) {
    .cvh-hero { padding: 3rem 0; }
    .cvh-feat-grid { grid-template-columns: 1fr; }
    .cvh-form-card, .cvh-why-wrap { padding: 1.4rem; }
}
</style>

<!-- HERO SPLIT WITH REAL WEDDING-DECORATED KDH & C-HR PHOTOS -->
<section class="cvh-hero">
    <div class="container">
        <div class="row align-items-center g-5">
            <div class="col-lg-6">
                <div class="cvh-eyebrow mb-3"><i class="fa-solid fa-sparkles"></i> Islandwide Service &bull; Full A/C &bull; With Our Driver</div>
                <h1 class="mb-3">Premium <span>Wedding, Airport</span> &amp; Car / Van Hire</h1>
                <p class="lead mb-4" style="color:rgba(226,232,240,.88);font-size:1.05rem">
                    Travel in total comfort, safety, and elegance across Sri Lanka with <strong><?= e(COMPANY_NAME) ?></strong>.
                    Chauffeur-driven luxury <strong>Toyota KDH (Silver)</strong> &amp; <strong>Toyota C-HR (White)</strong> — spotless, Full A/C, and ready for every special occasion.
                </p>
                <div class="d-flex flex-wrap gap-3">
                    <a href="#hire-request" class="cvh-btn-gold">Book Your Ride <i class="fa-solid fa-arrow-right"></i></a>
                    <a href="#premium-fleet" class="cvh-btn-ghost"><i class="fa-solid fa-car-side"></i> Explore Fleet</a>
                </div>
                <div class="cvh-stat-bar">
                    <div><strong>24/7</strong><small>Availability</small></div>
                    <div><strong>100%</strong><small>Full A/C Fleet</small></div>
                    <div><strong>Safe</strong><small>With Our Driver</small></div>
                    <div><strong>078 39 700 39</strong><small>Instant Booking Hotline</small></div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="row g-3 align-items-center">
                    <div class="col-6">
                        <div class="cvh-mini-card">
                            <div class="cvh-mini-img">
                                <img src="<?= e(url('assets/images/hire-kdh.jpg')) ?>" alt="Toyota KDH Silver decorated for wedding hire">
                                <span class="cvh-mini-pill">Spacious &amp; Full A/C</span>
                            </div>
                            <div class="cvh-mini-body">
                                <strong>Toyota KDH (Silver)</strong>
                                <small>Wandana Tours &bull; Airport &bull; Wedding</small>
                            </div>
                        </div>
                    </div>
                    <div class="col-6 mt-lg-5">
                        <div class="cvh-mini-card">
                            <div class="cvh-mini-img">
                                <img src="<?= e(url('assets/images/hire-chr.jpg')) ?>" alt="Toyota C-HR White wedding car hire">
                                <span class="cvh-mini-pill">VIP / Wedding Edition</span>
                            </div>
                            <div class="cvh-mini-body">
                                <strong>Toyota C-HR (White)</strong>
                                <small>Weddings &bull; VIP Airport &bull; Executive</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- OUR PREMIUM FLEET -->
<section class="cvh-section" id="premium-fleet">
    <div class="container">
        <div class="text-center mb-5">
            <div class="cvh-pill-lbl">Luxury Comfort</div>
            <h2 class="cvh-sec-title">Our Premium Fleet</h2>
            <p class="text-muted mx-auto" style="max-width:600px">Well-maintained, spotless vehicles equipped with Full A/C and driven by our experienced, courteous chauffeurs.</p>
        </div>

        <div class="row g-4">
            <div class="col-lg-6">
                <div class="cvh-fleet-card">
                    <div class="cvh-fleet-media">
                        <img src="<?= e(url('assets/images/hire-kdh.jpg')) ?>" alt="Toyota KDH Silver Van Hire Sri Lanka" loading="lazy">
                        <div class="cvh-fleet-badges">
                            <span class="cvh-b-blue">Full A/C</span>
                            <span class="cvh-b-white">With Driver</span>
                            <span class="cvh-b-gold">Spacious &amp; Luxury</span>
                        </div>
                    </div>
                    <div class="cvh-fleet-body">
                        <h3 class="fw-bold mb-2">Toyota KDH (Silver)</h3>
                        <p class="small text-muted mb-2"><strong class="text-primary">Ideal for:</strong> Wedding Hire, Wandana / Pilgrimage Tours, Airport Transfers, Family Trips, and Corporate Tours.</p>
                        <div class="cvh-feat-grid">
                            <div><i class="fa-solid fa-circle-check"></i>Dual / Full A/C</div>
                            <div><i class="fa-solid fa-circle-check"></i>Reclining Comfortable Seats</div>
                            <div><i class="fa-solid fa-circle-check"></i>Large Luggage Space</div>
                            <div><i class="fa-solid fa-circle-check"></i>Experienced Driver</div>
                            <div><i class="fa-solid fa-circle-check"></i>Neat &amp; Well-Maintained Interior</div>
                            <div><i class="fa-solid fa-circle-check"></i>Floral Decor Ready</div>
                        </div>
                        <button type="button" class="cvh-req-btn" data-select-vehicle="Toyota KDH (Silver) — Full A/C, With Driver">Request KDH <i class="fa-solid fa-arrow-right ms-1"></i></button>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="cvh-fleet-card">
                    <div class="cvh-fleet-media">
                        <img src="<?= e(url('assets/images/hire-chr.jpg')) ?>" alt="Toyota C-HR White Wedding Car Hire Sri Lanka" loading="lazy">
                        <div class="cvh-fleet-badges">
                            <span class="cvh-b-blue">Full A/C</span>
                            <span class="cvh-b-white">With Driver</span>
                            <span class="cvh-b-gold">VIP / Wedding Edition</span>
                        </div>
                    </div>
                    <div class="cvh-fleet-body">
                        <h3 class="fw-bold mb-2">Toyota C-HR (White)</h3>
                        <p class="small text-muted mb-2"><strong class="text-primary">Ideal for:</strong> Wedding Car Hire, VIP Airport Transfers, Executive Travel, and Special Occasions.</p>
                        <div class="cvh-feat-grid">
                            <div><i class="fa-solid fa-circle-check"></i>Full Climate Control A/C</div>
                            <div><i class="fa-solid fa-circle-check"></i>Stylish Luxury Interior</div>
                            <div><i class="fa-solid fa-circle-check"></i>Smooth &amp; Quiet Ride</div>
                            <div><i class="fa-solid fa-circle-check"></i>Professional Uniformed Driver</div>
                            <div><i class="fa-solid fa-circle-check"></i>Custom Floral Decoration Ready</div>
                            <div><i class="fa-solid fa-circle-check"></i>VIP Door-to-Door Service</div>
                        </div>
                        <button type="button" class="cvh-req-btn" data-select-vehicle="Toyota C-HR (White) — Full A/C, With Driver">Request C-HR <i class="fa-solid fa-arrow-right ms-1"></i></button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- OUR HIRE SERVICES -->
<section class="cvh-section-white">
    <div class="container">
        <div class="text-center mb-5">
            <div class="cvh-pill-lbl">What We Offer</div>
            <h2 class="cvh-sec-title">Our Hire Services</h2>
            <p class="text-muted mx-auto" style="max-width:600px">Tailored transport solutions designed for weddings, airport transfers, sacred pilgrimages, and corporate journeys.</p>
        </div>

        <div class="row g-4 mb-5">
            <div class="col-md-6 col-lg-3">
                <div class="cvh-srv-card">
                    <div class="cvh-srv-ico"><i class="fa-solid fa-heart"></i></div>
                    <h5 class="fw-bold mb-2">Wedding Hire</h5>
                    <p class="small text-muted mb-0">Floral-ready Toyota C-HR &amp; KDH with uniformed professional drivers to make your special day truly unforgettable.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-3">
                <div class="cvh-srv-card">
                    <div class="cvh-srv-ico"><i class="fa-solid fa-plane-departure"></i></div>
                    <h5 class="fw-bold mb-2">Airport Hire</h5>
                    <p class="small text-muted mb-0">Punctual Bandaranaike International Airport (BIA) pickups and drop-offs with generous luggage space and flight flexibility.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-3">
                <div class="cvh-srv-card">
                    <div class="cvh-srv-ico"><i class="fa-solid fa-dharmachakra"></i></div>
                    <h5 class="fw-bold mb-2">Wandana / Pilgrimage</h5>
                    <p class="small text-muted mb-0">Comfortable, peaceful long-distance sacred tours across Anuradhapura, Kataragama, Kandy, Sri Pada, and all of Sri Lanka.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-3">
                <div class="cvh-srv-card">
                    <div class="cvh-srv-ico"><i class="fa-solid fa-briefcase"></i></div>
                    <h5 class="fw-bold mb-2">Special &amp; Corporate</h5>
                    <p class="small text-muted mb-0">Reliable transport for family outings, executive meetings, VIP guests, and private events with transparent fair pricing.</p>
                </div>
            </div>
        </div>

        <!-- WHY JAYATHISSA LANKA BENTO -->
        <div class="cvh-why-wrap">
            <div class="row g-4 align-items-center">
                <div class="col-lg-4">
                    <div class="small fw-bold text-primary text-uppercase mb-2" style="letter-spacing:1px">Why Jayathissa Lanka</div>
                    <h3 class="fw-bold mb-2">Comfort &amp; Trust in Every Mile</h3>
                    <p class="small text-muted mb-0">We take pride in offering dependable, chauffeur-driven luxury transport tailored to Sri Lankan hospitality standards.</p>
                </div>
                <div class="col-lg-8">
                    <div class="row g-3">
                        <div class="col-md-4"><div class="cvh-why-item"><strong>01. Full A/C Vehicles</strong><p>Cool, fresh interiors for relaxed highway and city travel.</p></div></div>
                        <div class="col-md-4"><div class="cvh-why-item"><strong>02. With Our Driver</strong><p>Experienced, polite, and route-savvy professional drivers.</p></div></div>
                        <div class="col-md-4"><div class="cvh-why-item"><strong>03. On-Time &amp; 24/7</strong><p>Always ready for early airport runs and late-night events.</p></div></div>
                        <div class="col-md-5"><div class="cvh-why-item"><strong>04. Spotless Condition</strong><p>Regularly serviced, sanitized, and meticulously maintained.</p></div></div>
                        <div class="col-md-7"><div class="cvh-why-item is-featured"><strong>05. Transparent &amp; Fair Pricing</strong><p>No hidden fees — clear upfront quotes for packages, daily hires, and long-distance tours.</p></div></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- REQUEST A CAR / VAN HIRE FORM -->
<section class="cvh-section" id="hire-request">
    <div class="container">
        <div class="text-center mb-4">
            <div class="cvh-pill-lbl">Book Now</div>
            <h2 class="cvh-sec-title">Request a Special Hire</h2>
            <p class="text-muted">Fill out your trip details below and receive a fast confirmation &amp; quotation via phone or WhatsApp.</p>
        </div>

        <div class="cvh-form-card mx-auto" style="max-width:880px">
            <?php if ($submittedRef): ?>
                <div class="alert alert-success rounded-4 p-4 text-center mb-4">
                    <i class="fa-solid fa-circle-check fa-2x mb-2 text-success"></i>
                    <h4 class="fw-bold mb-1">Hire Request Received!</h4>
                    <p class="mb-2">Your reference number is <strong><?= e($submittedRef) ?></strong>. Our team will contact you shortly with a quotation.</p>
                    <a href="https://wa.me/<?= e($waNumber) ?>?text=<?= urlencode("Hello Jayathissa Lanka, my Car/Van Hire Ref is $submittedRef. Please send me the quotation.") ?>" target="_blank" class="btn btn-success btn-sm fw-bold rounded-pill px-4"><i class="fa-brands fa-whatsapp me-1"></i>Chat on WhatsApp</a>
                </div>
            <?php elseif ($formError): ?>
                <div class="alert alert-danger rounded-3 mb-4"><?= e($formError) ?></div>
            <?php endif; ?>

            <form method="post" class="row g-3" id="cvhForm">
                <?= csrf_field() ?>
                <div class="col-md-6">
                    <label class="form-label small fw-bold text-uppercase">Full Name *</label>
                    <input type="text" name="customer_name" class="form-control form-control-lg fs-6" placeholder="e.g. Kasun Perera" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-bold text-uppercase">Phone / WhatsApp Number *</label>
                    <input type="tel" name="mobile" class="form-control form-control-lg fs-6" placeholder="e.g. 077 123 4567" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-bold text-uppercase">Email (Optional)</label>
                    <input type="email" name="email" class="form-control" placeholder="e.g. you@example.com">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-bold text-uppercase">Select Vehicle *</label>
                    <select name="required_vehicle" id="cvhVehicle" class="form-select fw-semibold" required>
                        <option value="Toyota KDH (Silver) — Full A/C, With Driver">Toyota KDH (Silver) — Full A/C, With Driver</option>
                        <option value="Toyota C-HR (White) — Full A/C, With Driver">Toyota C-HR (White) — Full A/C, With Driver</option>
                        <option value="Both Vehicles (KDH + C-HR)">Both Vehicles (KDH + C-HR)</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold text-uppercase">Service Type *</label>
                    <select name="service_type" class="form-select" required>
                        <option value="Wedding Hire">Wedding Hire</option>
                        <option value="Airport Transfer">Airport Transfer</option>
                        <option value="Wandana / Pilgrimage Tour">Wandana / Pilgrimage Tour</option>
                        <option value="Special & Corporate Travel">Special &amp; Corporate Travel</option>
                        <option value="Family Trip / Other">Family Trip / Other</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold text-uppercase">Pickup Date *</label>
                    <input type="date" name="journey_date" class="form-control" min="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold text-uppercase">Return Date (Opt.)</label>
                    <input type="date" name="return_date" class="form-control" min="<?= date('Y-m-d') ?>">
                </div>
                <div class="col-md-5">
                    <label class="form-label small fw-bold text-uppercase">Pickup Location *</label>
                    <input type="text" name="pickup_location" class="form-control" placeholder="e.g. Dehiattakandiya" required>
                </div>
                <div class="col-md-5">
                    <label class="form-label small fw-bold text-uppercase">Destination / Route *</label>
                    <input type="text" name="destination" class="form-control" placeholder="e.g. BIA Airport / Kandy / Kataragama" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold text-uppercase">Passengers</label>
                    <input type="number" name="passenger_count" min="1" max="30" class="form-control" value="8">
                </div>
                <div class="col-12">
                    <label class="form-label small fw-bold text-uppercase">Special Notes / Requirements</label>
                    <textarea name="additional_requirements" class="form-control" rows="3" placeholder="Floral decoration preference, luggage details, pickup time, or stops..."></textarea>
                </div>
                <div class="col-12 mt-3">
                    <button type="submit" class="cvh-submit-btn">Submit Hire Request <i class="fa-regular fa-circle-check ms-1"></i></button>
                </div>
            </form>
        </div>
    </div>
</section>

<script>
document.querySelectorAll('[data-select-vehicle]').forEach(btn => {
    btn.addEventListener('click', () => {
        const sel = document.getElementById('cvhVehicle');
        if (sel) sel.value = btn.dataset.selectVehicle;
        document.getElementById('hire-request')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
});
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
