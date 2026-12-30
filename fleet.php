<?php
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Our Fleet – ' . EXPRESS_NAME;
$showExpressNav = true;
$buses = BusModel::allBuses(false);
$totalSeats = array_sum(array_map(fn($b) => (int)$b['seat_capacity'], $buses));
$activeBuses = count(array_filter($buses, fn($b) => ($b['status'] ?? '') === 'active'));
$acBuses = count(array_filter($buses, fn($b) => !empty($b['is_ac'])));

require __DIR__ . '/includes/header.php';
?>
<link href="<?= e(url('assets/css/about.css?v=8')) ?>" rel="stylesheet">

<!-- FULL-BLEED CUSTOM BANNER HERO -->
<section class="jcc-about-hero">
    <div class="jcc-about-hero-bg" aria-hidden="true">
        <img src="<?= e(url('assets/images/fleet-banner.jpg')) ?>" alt="Jayathissa Lanka Express Fleet">
        <div class="jcc-about-hero-scrim"></div>
    </div>
    <div class="container jcc-about-hero-inner">
        <span class="jcc-about-eyebrow">
            <span class="jcc-intro-badge-dot"></span>Modern Coach Directory
        </span>
        <h1>Our Fleet</h1>
        <p class="jcc-about-hero-lead">Independent, well-maintained coaches serving regional and inter-provincial routes across Sri Lanka — tap any coach photo to view full size.</p>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= e(url('booking.php')) ?>" class="btn btn-jcc-gold px-4">
                <i class="fa-solid fa-ticket me-2"></i>Book Seats Online
            </a>
            <a href="<?= e(url('special-hire.php')) ?>" class="btn btn-jcc-ghost px-4">
                <i class="fa-solid fa-van-shuttle me-2"></i>Hire a Private Coach
            </a>
        </div>
        <div class="jcc-about-hero-meta">
            <span><i class="fa-solid fa-bus"></i><?= count($buses) ?> Registered Coaches (<?= $activeBuses ?> Active)</span>
            <span><i class="fa-solid fa-chair"></i><?= $totalSeats ?> Total Seats</span>
            <span><i class="fa-solid fa-snowflake"></i><?= $acBuses ?> Full A/C Coach Coming Soon</span>
        </div>
    </div>
</section>

<!-- FLEET GRID -->
<section class="jcc-about-band-alt">
    <div class="container">
        <div class="jcc-v2-head text-center">
            <span class="jcc-intro-badge"><span class="jcc-intro-badge-dot"></span>Coach Profiles</span>
            <h2 class="section-title display-heading mb-2">Every Vehicle. Independently Managed.</h2>
            <p class="jcc-lede mx-auto mb-0">Each coach carries its own registration number, NTC permit, seating layout, fare structure, and maintenance log.</p>
        </div>

        <div class="row g-4">
            <?php foreach ($buses as $bus):
                $hasPhoto = !empty($bus['photo_path']) && is_file(ROOT_PATH . '/' . $bus['photo_path']);
                $photoUrl = $hasPhoto ? url($bus['photo_path']) : '';
            ?>
                <div class="col-lg-6">
                    <article class="jcc-exp-fleet-card">
                        <div class="bus-photo-frame" style="height:290px<?= $hasPhoto ? ';cursor:zoom-in' : '' ?>"
                             <?php if ($hasPhoto): ?>data-bs-toggle="modal" data-bs-target="#photoModal" data-src="<?= e($photoUrl) ?>" data-title="<?= e($bus['service_name'] . ' — ' . $bus['registration_no']) ?>"<?php endif; ?>>
                            <?php if ($hasPhoto): ?>
                                <img src="<?= e($photoUrl) ?>" alt="<?= e($bus['service_name']) ?>" loading="lazy" decoding="async">
                            <?php else: ?>
                                <div class="w-100 h-100 d-flex flex-column align-items-center justify-content-center text-white opacity-85">
                                    <i class="fa-solid fa-bus fa-4x mb-2 text-warning"></i>
                                    <span class="fw-semibold"><?= e($bus['registration_no']) ?></span>
                                    <span class="small opacity-75">Photo upload pending (JPG/PNG)</span>
                                </div>
                            <?php endif; ?>
                            <div class="bus-photo-scrim"></div>
                            <div class="bus-photo-overlay-top">
                                <span class="badge bg-warning text-dark shadow-sm"><?= e($bus['bus_code']) ?></span>
                                <div class="d-flex gap-1 align-items-center">
                                    <?php if ($hasPhoto): ?>
                                        <span class="badge bg-dark bg-opacity-75"><i class="fa-solid fa-expand me-1"></i>View</span>
                                    <?php endif; ?>
                                    <?php if ($bus['status'] === 'coming_soon'): ?>
                                        <span class="badge badge-coming-soon shadow-sm">COMING SOON</span>
                                    <?php elseif ($bus['status'] === 'maintenance'): ?>
                                        <span class="badge bg-danger shadow-sm">MAINTENANCE</span>
                                    <?php else: ?>
                                        <span class="badge bg-success shadow-sm">ACTIVE</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="bus-photo-overlay-bottom">
                                <h3 class="fw-bold mb-0"><?= e($bus['service_name']) ?></h3>
                                <div class="fw-semibold text-warning"><?= e($bus['registration_no']) ?></div>
                            </div>
                        </div>

                        <div class="px-3 pt-3">
                            <?php $stickerCompact = false; require __DIR__ . '/includes/route_sticker.php'; ?>
                        </div>

                        <div class="p-4 flex-grow-1 d-flex flex-column">
                            <div class="jcc-exp-spec-grid mb-3">
                                <div class="jcc-exp-spec-item"><small>Vehicle Type</small><strong><?= e($bus['vehicle_type']) ?></strong></div>
                                <div class="jcc-exp-spec-item"><small>Seating Capacity</small><strong><?= (int)$bus['seat_capacity'] ?> Passengers</strong></div>
                                <div class="jcc-exp-spec-item"><small>Air Conditioning</small><strong><?= $bus['is_ac'] ? 'Full A/C Coach' : 'Standard Non-A/C' ?></strong></div>
                                <div class="jcc-exp-spec-item"><small>NTC Permit</small><strong><?= e($bus['ntc_permit_no'] ?: '—') ?></strong></div>
                            </div>
                            <p class="small mb-2"><i class="fa-solid fa-route text-warning me-2"></i><strong><?= e($bus['main_route_label']) ?></strong></p>
                            <p class="small text-muted mb-3"><?= e($bus['description']) ?></p>
                            <?php if ($bus['amenities']): ?>
                                <div class="d-flex flex-wrap gap-1 mb-3">
                                    <?php foreach (explode(',', $bus['amenities']) as $am): ?>
                                        <span class="badge bg-light text-dark border fw-normal"><i class="fa-solid fa-check text-success me-1"></i><?= e(trim($am)) ?></span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            <div class="mt-auto d-flex flex-wrap gap-2 pt-3 border-top">
                                <?php if ($bus['status'] === 'coming_soon'): ?>
                                    <a href="<?= e(url('contact.php?subject=' . urlencode('Inquiry: ' . $bus['service_name']))) ?>" class="btn btn-outline-warning text-dark btn-sm fw-semibold">Get Launch Updates</a>
                                <?php else: ?>
                                    <a href="<?= e(url('booking.php?bus_id=' . (int)$bus['id'])) ?>" class="btn btn-jcc-gold btn-sm fw-bold">Book Seats</a>
                                    <a href="<?= e(url('fares.php?bus_id=' . (int)$bus['id'])) ?>" class="btn btn-outline-primary btn-sm fw-semibold">Fare Table</a>
                                    <a href="<?= e(url('routes.php#bus-' . (int)$bus['id'])) ?>" class="btn btn-outline-secondary btn-sm fw-semibold">Schedule</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Full-Size Bus Photo Lightbox Modal -->
<div class="modal fade" id="photoModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content bg-dark border-0 rounded-4 overflow-hidden">
            <div class="modal-header border-0 text-white py-2 px-3">
                <h6 class="modal-title fw-bold mb-0" id="photoModalTitle"></h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0 text-center bg-black">
                <img id="photoModalImg" src="" alt="" class="img-fluid" style="max-height:80vh;object-fit:contain">
            </div>
        </div>
    </div>
</div>
<?php
$extraScripts = <<<'JS'
<script>
document.getElementById('photoModal')?.addEventListener('show.bs.modal', function(e){
    const el = e.relatedTarget;
    if (!el) return;
    document.getElementById('photoModalTitle').textContent = el.dataset.title || '';
    document.getElementById('photoModalImg').src = el.dataset.src || '';
});
</script>
JS;
require __DIR__ . '/includes/footer.php';
?>
