<?php
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Our Fleet – ' . EXPRESS_NAME;
$showExpressNav = true;
$buses = BusModel::allBuses(false);
require __DIR__ . '/includes/header.php';
?>
<div class="jcc-page-header">
    <div class="container">
        <h1>Our Fleet</h1>
        <p class="mb-0 opacity-75">Independent, well-maintained coaches serving regional and inter-provincial routes across Sri Lanka.</p>
    </div>
</div>
<div class="container py-5">
    <div class="row g-4">
        <?php foreach ($buses as $bus): ?>
            <div class="col-lg-6">
                <div class="jcc-card overflow-hidden h-100 d-flex flex-column">
                    <div class="p-4 text-white position-relative" style="background:linear-gradient(135deg,#071528,#1D4ED8);min-height:175px">
                        <?php if ($bus['photo_path'] && is_file(ROOT_PATH . '/' . $bus['photo_path'])): ?>
                            <img src="<?= e(url($bus['photo_path'])) ?>" alt="<?= e($bus['service_name']) ?>" class="position-absolute top-0 start-0 w-100 h-100 object-fit-cover opacity-50">
                        <?php endif; ?>
                        <div class="position-relative">
                            <div class="d-flex justify-content-between align-items-start">
                                <span class="badge bg-warning text-dark"><?= e($bus['bus_code']) ?></span>
                                <?php if ($bus['status'] === 'coming_soon'): ?>
                                    <span class="badge badge-coming-soon">COMING SOON</span>
                                <?php elseif ($bus['status'] === 'maintenance'): ?>
                                    <span class="badge bg-danger">MAINTENANCE</span>
                                <?php else: ?>
                                    <span class="badge bg-success">ACTIVE</span>
                                <?php endif; ?>
                            </div>
                            <h3 class="fw-bold mt-3 mb-1"><?= e($bus['service_name']) ?></h3>
                            <div class="fw-semibold text-warning"><?= e($bus['registration_no']) ?></div>
                        </div>
                    </div>
                    <div class="p-4 flex-grow-1 d-flex flex-column">
                        <div class="row g-2 small mb-3">
                            <div class="col-6"><span class="text-muted">Vehicle Type:</span><br><strong><?= e($bus['vehicle_type']) ?></strong></div>
                            <div class="col-6"><span class="text-muted">Seating Capacity:</span><br><strong><?= (int)$bus['seat_capacity'] ?> Passengers</strong></div>
                            <div class="col-6"><span class="text-muted">Air Conditioning:</span><br><strong><?= $bus['is_ac'] ? 'Full A/C Coach' : 'Standard Non-A/C' ?></strong></div>
                            <div class="col-6"><span class="text-muted">NTC Permit:</span><br><strong><?= e($bus['ntc_permit_no'] ?: '—') ?></strong></div>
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
                        <div class="mt-auto d-flex flex-wrap gap-2 pt-2 border-top">
                            <?php if ($bus['status'] === 'coming_soon'): ?>
                                <a href="<?= e(url('contact.php?subject=' . urlencode('Inquiry: ' . $bus['service_name']))) ?>" class="btn btn-outline-warning text-dark btn-sm">Get Launch Updates</a>
                            <?php else: ?>
                                <a href="<?= e(url('booking.php?bus_id=' . (int)$bus['id'])) ?>" class="btn btn-jcc-gold btn-sm">Book Seats</a>
                                <a href="<?= e(url('fares.php?bus_id=' . (int)$bus['id'])) ?>" class="btn btn-outline-primary btn-sm">Fare Table</a>
                                <a href="<?= e(url('routes.php#bus-' . (int)$bus['id'])) ?>" class="btn btn-outline-dark btn-sm">Schedule</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
