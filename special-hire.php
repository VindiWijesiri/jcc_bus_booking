<?php
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Special Bus Hire – ' . EXPRESS_NAME;
$showExpressNav = true;
$buses = BusModel::allBuses(false);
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

require __DIR__ . '/includes/header.php';
?>
<div class="jcc-page-header">
    <div class="container">
        <h1>Special Bus Hire</h1>
        <p class="mb-0 opacity-75">Request a private coach for weddings, pilgrimages, school tours, corporate trips, or special events.</p>
    </div>
</div>
<div class="container py-5">
    <div class="row g-4">
        <div class="col-lg-8">
            <?php if ($submittedRef): ?>
                <div class="jcc-card-static p-5 text-center border-top border-4 border-success">
                    <i class="fa-solid fa-circle-check fa-4x text-success mb-3"></i>
                    <h3 class="fw-bold">Enquiry Submitted Successfully!</h3>
                    <p class="text-muted">Your reference number is:</p>
                    <div class="fs-3 fw-bold text-primary mb-3"><?= e($submittedRef) ?></div>
                    <p class="small text-muted mb-4">Our transport team will review your requirements and contact you shortly with a customised quotation.</p>
                    <a href="<?= e(url('special-hire.php')) ?>" class="btn btn-jcc-navy">Submit Another Enquiry</a>
                </div>
            <?php else: ?>
                <div class="jcc-card-static p-4 p-lg-5">
                    <h4 class="fw-bold mb-4" style="color:var(--jcc-navy)">Private Coach Enquiry Form</h4>
                    <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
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
                                <?php foreach ($buses as $b): ?>
                                    <option value="<?= e($b['service_name'] . ' (' . $b['seat_capacity'] . ' Seats)') ?>"><?= e($b['service_name']) ?> — <?= e($b['vehicle_type']) ?> (<?= (int)$b['seat_capacity'] ?> seats)</option>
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
                            <button type="submit" class="btn btn-jcc-gold btn-lg px-5"><i class="fa-solid fa-paper-plane me-2"></i>Submit Hire Enquiry</button>
                        </div>
                    </form>
                </div>
            <?php endif; ?>
        </div>
        <div class="col-lg-4">
            <div class="jcc-card-static p-4 bg-white">
                <h5 class="fw-bold mb-3" style="color:var(--jcc-navy)">Why Hire With Us?</h5>
                <ul class="list-unstyled d-grid gap-3 small mb-4">
                    <li><i class="fa-solid fa-check-circle text-success me-2"></i>Modern 49, 54 &amp; 59-seat coaches</li>
                    <li><i class="fa-solid fa-check-circle text-success me-2"></i>Experienced, licensed drivers &amp; conductors</li>
                    <li><i class="fa-solid fa-check-circle text-success me-2"></i>Transparent formal quotations</li>
                    <li><i class="fa-solid fa-check-circle text-success me-2"></i>Island-wide trip support</li>
                </ul>
                <div class="p-3 rounded-3 bg-light border">
                    <div class="small text-muted">Direct Hotline</div>
                    <div class="fs-5 fw-bold text-primary"><?= e(get_setting('company_phone', COMPANY_PHONE)) ?></div>
                    <div class="small text-muted mt-1"><?= e(get_setting('company_address', COMPANY_ADDRESS)) ?></div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
