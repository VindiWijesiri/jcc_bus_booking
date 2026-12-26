<?php
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = 'Contact Us – ' . COMPANY_NAME;
$sent = false;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');

    if ($name === '' || $phone === '' || $subject === '' || $message === '') {
        $error = 'Please complete all required fields.';
    } else {
        db()->prepare('INSERT INTO contact_enquiries (name, phone, email, subject, message) VALUES (?,?,?,?,?)')
            ->execute([$name, $phone, $email ?: null, $subject, $message]);
        add_notification('info', 'New Contact Message', "$name: $subject", 'admin/settings/website.php');
        $sent = true;
    }
}

require __DIR__ . '/includes/header.php';
?>
<div class="jcc-page-header">
    <div class="container">
        <h1>Contact Us</h1>
        <p class="mb-0 opacity-75">We are here to help with business enquiries, online bus bookings, and customer support.</p>
    </div>
</div>
<div class="container py-5">
    <div class="row g-4">
        <div class="col-lg-5">
            <div class="jcc-card-static p-4 h-100">
                <h4 class="fw-bold mb-3" style="color:var(--jcc-navy)"><?= e(get_setting('company_name', COMPANY_NAME)) ?></h4>
                <div class="d-grid gap-3">
                    <div class="d-flex gap-3">
                        <div class="division-icon mb-0 flex-shrink-0"><i class="fa-solid fa-location-dot"></i></div>
                        <div>
                            <div class="fw-bold">Company Address</div>
                            <div class="small text-muted"><?= e(get_setting('company_address', COMPANY_ADDRESS)) ?></div>
                        </div>
                    </div>
                    <div class="d-flex gap-3">
                        <div class="division-icon mb-0 flex-shrink-0"><i class="fa-solid fa-phone"></i></div>
                        <div>
                            <div class="fw-bold">Business &amp; Transport Contact</div>
                            <a href="tel:<?= e(clean_phone(get_setting('company_phone', COMPANY_PHONE))) ?>" class="text-primary fw-semibold"><?= e(get_setting('company_phone', COMPANY_PHONE)) ?></a>
                        </div>
                    </div>
                    <div class="d-flex gap-3">
                        <div class="division-icon mb-0 flex-shrink-0"><i class="fa-solid fa-envelope"></i></div>
                        <div>
                            <div class="fw-bold">Email Address</div>
                            <a href="mailto:<?= e(get_setting('company_email', COMPANY_EMAIL)) ?>" class="text-primary"><?= e(get_setting('company_email', COMPANY_EMAIL)) ?></a>
                        </div>
                    </div>
                    <div class="d-flex gap-3">
                        <div class="division-icon mb-0 flex-shrink-0"><i class="fa-solid fa-globe"></i></div>
                        <div>
                            <div class="fw-bold">Official Website</div>
                            <div class="small text-muted"><?= e(get_setting('website_url', 'https://www.jcc.lk')) ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="jcc-card-static p-4 p-lg-5">
                <h4 class="fw-bold mb-3" style="color:var(--jcc-navy)">Send Us a Message</h4>
                <?php if ($sent): ?>
                    <div class="alert alert-success"><i class="fa-solid fa-check-circle me-2"></i>Thank you! Your message has been saved and our team will contact you shortly.</div>
                <?php endif; ?>
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?= e($error) ?></div>
                <?php endif; ?>
                <form method="post" class="row g-3">
                    <?= csrf_field() ?>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Full Name *</label>
                        <input type="text" name="name" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Mobile Number *</label>
                        <input type="tel" name="phone" class="form-control" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Email</label>
                        <input type="email" name="email" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Subject *</label>
                        <input type="text" name="subject" class="form-control" required value="<?= e($_GET['subject'] ?? '') ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Message *</label>
                        <textarea name="message" class="form-control" rows="4" required></textarea>
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-jcc-gold px-5"><i class="fa-solid fa-paper-plane me-2"></i>Send Message</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
