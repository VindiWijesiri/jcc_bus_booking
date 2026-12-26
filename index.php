<?php
require_once __DIR__ . '/includes/bootstrap.php';

$pageTitle = 'JCC.LK – JAYATHISSA LANKA ENTERPRISES (PVT) LTD.';
$divisions = db()->query('SELECT * FROM business_divisions WHERE is_active = 1 ORDER BY sort_order ASC, id ASC')->fetchAll();
$buses = BusModel::allBuses(false);
$stops = BusModel::allSearchableStops();

require __DIR__ . '/includes/header.php';
?>

<!-- HERO BANNER -->
<section class="jcc-hero">
    <div class="container">
        <div class="row align-items-center g-5">
            <div class="col-lg-7">
                <span class="jcc-hero-badge mb-3"><i class="fa-solid fa-award"></i> JAYATHISSA LANKA ENTERPRISES (PVT) LTD.</span>
                <h1 class="mb-3"><?= e(get_content('hero_title', COMPANY_TAGLINE)) ?></h1>
                <p class="lead mb-4"><?= e(get_content('hero_subtitle')) ?></p>
                <div class="d-flex flex-wrap gap-3">
                    <a href="<?= e(url('booking.php')) ?>" class="btn btn-jcc-gold btn-lg"><i class="fa-solid fa-ticket me-2"></i>Book Bus Seat</a>
                    <a href="<?= e(url('express.php')) ?>" class="btn btn-outline-light btn-lg rounded-3 px-4"><i class="fa-solid fa-bus me-2"></i>Jayathissa Lanka Express</a>
                </div>
            </div>
            <div class="col-lg-5 d-none d-lg-block">
                <div class="p-4 rounded-4" style="background:rgba(255,255,255,0.07);border:1px solid rgba(255,255,255,0.16);backdrop-filter:blur(6px)">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <div class="p-3 rounded-3 bg-warning text-dark"><i class="fa-solid fa-bus-simple fa-lg"></i></div>
                        <div>
                            <div class="fw-bold text-white fs-5">Jayathissa Lanka Express</div>
                            <div class="small text-warning"><?= e(EXPRESS_TAGLINE) ?></div>
                        </div>
                    </div>
                    <div class="row g-3 text-center">
                        <div class="col-6">
                            <div class="p-3 rounded-3" style="background:rgba(7,21,40,0.65)">
                                <div class="fs-3 fw-bold text-warning"><?= count($divisions) ?></div>
                                <div class="small text-light opacity-75">Business Divisions</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="p-3 rounded-3" style="background:rgba(7,21,40,0.65)">
                                <div class="fs-3 fw-bold text-warning"><?= count($buses) ?></div>
                                <div class="small text-light opacity-75">Express Coaches</div>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="p-3 rounded-3 text-start d-flex justify-content-between align-items-center" style="background:rgba(7,21,40,0.65)">
                                <div>
                                    <div class="small text-warning fw-semibold">TRANSPORT HOTLINE</div>
                                    <div class="fw-bold fs-5 text-white"><?= e(get_setting('company_phone', COMPANY_PHONE)) ?></div>
                                </div>
                                <a href="<?= e(url('special-hire.php')) ?>" class="btn btn-sm btn-jcc-gold">Special Hire</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- BUS BOOKING SEARCH WIDGET -->
<div class="container">
    <div class="jcc-search-card">
        <div class="d-flex align-items-center gap-2 mb-3">
            <i class="fa-solid fa-magnifying-glass text-primary"></i>
            <h5 class="mb-0 fw-bold text-dark">Quick Bus Search &amp; Online Seat Reservation</h5>
        </div>
        <form action="<?= e(url('search.php')) ?>" method="get" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-muted">Boarding Stop</label>
                <input list="homeStopsList" name="from" class="form-control form-control-lg fs-6" placeholder="e.g. Siripura" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-muted">Destination Stop</label>
                <input list="homeStopsList" name="to" class="form-control form-control-lg fs-6" placeholder="e.g. Mahiyanganaya" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold text-muted">Travel Date</label>
                <input type="date" name="date" class="form-control form-control-lg fs-6" value="<?= date('Y-m-d') ?>" min="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="col-md-1 col-6">
                <label class="form-label small fw-semibold text-muted">Seats</label>
                <input type="number" name="passengers" class="form-control form-control-lg fs-6" value="1" min="1" max="10" required>
            </div>
            <div class="col-md-2 col-6">
                <button type="submit" class="btn btn-jcc-navy btn-lg w-100 fs-6"><i class="fa-solid fa-search me-1"></i>Search</button>
            </div>
        </form>
        <datalist id="homeStopsList">
            <?php foreach ($stops as $st): ?>
                <option value="<?= e($st['stop_name_en']) ?>"><?= e($st['stop_name_si'] ?? '') ?></option>
            <?php endforeach; ?>
        </datalist>
    </div>
</div>

<!-- COMPANY INTRODUCTION -->
<section class="py-5 mt-3">
    <div class="container">
        <div class="row align-items-center g-4">
            <div class="col-lg-6">
                <span class="section-eyebrow">Welcome to Jayathissa Lanka</span>
                <h2 class="section-title mb-3">Diversified Excellence Across Sri Lanka</h2>
                <p class="text-muted mb-3"><?= e(get_content('company_intro')) ?></p>
                <p class="text-muted mb-4"><?= e(get_content('who_we_are')) ?></p>
                <a href="<?= e(url('about.php')) ?>" class="btn btn-jcc-navy">Learn More About Us <i class="fa-solid fa-arrow-right ms-1"></i></a>
            </div>
            <div class="col-lg-6">
                <div class="row g-3">
                    <div class="col-sm-6">
                        <div class="jcc-card-static p-4 h-100 border-top border-4 border-primary">
                            <i class="fa-solid fa-eye text-primary fs-3 mb-2"></i>
                            <h5 class="fw-bold">Our Vision</h5>
                            <p class="small text-muted mb-0"><?= e(get_content('vision')) ?></p>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="jcc-card-static p-4 h-100 border-top border-4 border-warning">
                            <i class="fa-solid fa-bullseye text-warning fs-3 mb-2"></i>
                            <h5 class="fw-bold">Our Mission</h5>
                            <p class="small text-muted mb-0"><?= e(get_content('mission')) ?></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- BUSINESS DIVISIONS -->
<section class="py-5 bg-white">
    <div class="container">
        <div class="text-center mb-5">
            <span class="section-eyebrow">Business Portfolio</span>
            <h2 class="section-title">Our 12 Specialised Business Divisions</h2>
            <p class="text-muted mx-auto" style="max-width:650px">Bringing multiple sectors together under one trusted corporate identity — serving individuals, families, entrepreneurs, and organisations.</p>
        </div>
        <div class="row g-4">
            <?php foreach ($divisions as $div): ?>
                <div class="col-md-6 col-lg-3">
                    <div class="jcc-card division-card p-4 h-100 d-flex flex-column">
                        <div class="division-icon"><i class="<?= e($div['icon_class']) ?>"></i></div>
                        <h6 class="fw-bold mb-1" style="color:var(--jcc-navy)"><?= e($div['name']) ?></h6>
                        <div class="small fw-semibold text-warning mb-2"><?= e($div['tagline']) ?></div>
                        <p class="small text-muted mb-3 flex-grow-1"><?= e($div['description']) ?></p>
                        <a href="<?= e(url($div['link_url'] ?: 'divisions.php')) ?>" class="small fw-bold text-primary text-decoration-none">Explore <i class="fa-solid fa-arrow-right ms-1"></i></a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- FEATURED BUS SERVICES -->
<section class="py-5">
    <div class="container">
        <div class="d-flex flex-wrap justify-content-between align-items-end mb-4 gap-3">
            <div>
                <span class="section-eyebrow">Jayathissa Lanka Express</span>
                <h2 class="section-title mb-0">Our Passenger Fleet</h2>
            </div>
            <a href="<?= e(url('fleet.php')) ?>" class="btn btn-outline-primary rounded-3">View Full Fleet</a>
        </div>
        <div class="row g-4">
            <?php foreach ($buses as $bus): ?>
                <div class="col-md-6 col-lg-3">
                    <div class="jcc-card p-4 h-100 d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <span class="badge bg-primary-subtle text-primary"><?= e($bus['bus_code']) ?></span>
                            <?php if ($bus['status'] === 'coming_soon'): ?>
                                <span class="badge badge-coming-soon">COMING SOON</span>
                            <?php else: ?>
                                <span class="badge bg-success-subtle text-success">ACTIVE</span>
                            <?php endif; ?>
                        </div>
                        <h6 class="fw-bold mb-1" style="color:var(--jcc-navy)"><?= e($bus['service_name']) ?></h6>
                        <div class="small fw-semibold text-muted mb-2"><?= e($bus['registration_no']) ?></div>
                        <p class="small text-muted mb-3 flex-grow-1"><i class="fa-solid fa-route text-warning me-1"></i><?= e($bus['main_route_label']) ?></p>
                        <div class="d-flex justify-content-between small border-top pt-2 mb-3">
                            <span><i class="fa-solid fa-chair me-1 text-primary"></i><?= (int)$bus['seat_capacity'] ?> Seats</span>
                            <span><?= $bus['is_ac'] ? '<i class="fa-solid fa-snowflake me-1 text-info"></i>Full A/C' : 'Non A/C' ?></span>
                        </div>
                        <?php if ($bus['status'] === 'coming_soon'): ?>
                            <a href="<?= e(url('fleet.php')) ?>" class="btn btn-outline-warning btn-sm w-100 text-dark fw-semibold">Service Details</a>
                        <?php else: ?>
                            <a href="<?= e(url('booking.php?bus_id=' . (int)$bus['id'])) ?>" class="btn btn-jcc-gold btn-sm w-100">Book Seats</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- WHY CHOOSE US -->
<section class="py-5 bg-white">
    <div class="container">
        <div class="text-center mb-5">
            <span class="section-eyebrow">Our Advantage</span>
            <h2 class="section-title">Why Choose Jayathissa Lanka</h2>
        </div>
        <div class="row g-4">
            <?php
            $reasons = [
                ['fa-shield-check', 'fa-solid fa-shield-halved', 'Trust & Integrity', 'Registered private company built on transparent pricing, honest operations, and long-term community trust.'],
                ['fa-solid fa-clock', 'fa-solid fa-clock', 'Punctual Service', 'Structured daily bus schedules maintained independently across every route and vehicle.'],
                ['fa-solid fa-qrcode', 'fa-solid fa-qrcode', 'Digital QR E-Tickets', 'Instant online seat reservations with verified QR electronic tickets and My Bookings self-service.'],
                ['fa-solid fa-headset', 'fa-solid fa-headset', 'Dedicated Support', 'Responsive customer care via 078 39 700 39 for bookings, luggage queries, and private bus hire.'],
            ];
            foreach ($reasons as $r):
            ?>
                <div class="col-md-6 col-lg-3">
                    <div class="p-4 rounded-4 h-100" style="background:var(--jcc-bg);border:1px solid var(--jcc-border)">
                        <i class="<?= $r[1] ?> fa-2x text-warning mb-3"></i>
                        <h6 class="fw-bold" style="color:var(--jcc-navy)"><?= $r[2] ?></h6>
                        <p class="small text-muted mb-0"><?= $r[3] ?></p>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
