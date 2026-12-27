<?php
require_once __DIR__ . '/includes/bootstrap.php';

$pageTitle = 'Contact Us – ' . COMPANY_NAME;
$error = null;
$sitePhone = get_setting('company_phone', COMPANY_PHONE);
$siteAddress = get_setting('company_address', COMPANY_ADDRESS);
$siteEmail = 'jayathissapvt@gmail.com';
$fromEmail = 'info@jcc.lk';

$successPopup = null;
if (!empty($_SESSION['contact_success'])) {
    $successPopup = $_SESSION['contact_success'];
    unset($_SESSION['contact_success']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');

    if ($name === '' || $phone === '' || $subject === '' || $message === '') {
        $error = 'Please complete all required fields marked with *.';
    } else {
        db()->prepare('INSERT INTO contact_enquiries (name, phone, email, subject, message) VALUES (?,?,?,?,?)')
            ->execute([$name, $phone, $email ?: null, $subject, $message]);
        $enquiryId = (int)db()->lastInsertId();
        $refNo = 'MSG-' . str_pad((string)$enquiryId, 4, '0', STR_PAD_LEFT);

        // Build branded HTML email to jayathissapvt@gmail.com from info@jcc.lk
        $mailSubject = '[JCC.LK Enquiry ' . $refNo . '] ' . $subject;
        $mailHtml = '<!DOCTYPE html><html><body style="font-family:Segoe UI,Arial,sans-serif;background:#F4F6FA;padding:24px;margin:0;color:#1E293B">'
            . '<div style="max-width:600px;margin:0 auto;background:#FFFFFF;border-radius:12px;overflow:hidden;border:1px solid #E2E8F0">'
            . '<div style="background:#0B1F3A;color:#FFFFFF;padding:20px 24px;border-bottom:4px solid #D4A017">'
            . '<h2 style="margin:0;font-size:18px">New Customer Enquiry — ' . e($refNo) . '</h2>'
            . '<p style="margin:4px 0 0;font-size:12px;color:#F5C542">JAYATHISSA LANKA ENTERPRISES (PVT) LTD — www.jcc.lk</p>'
            . '</div>'
            . '<div style="padding:24px">'
            . '<table style="width:100%;border-collapse:collapse;font-size:14px">'
            . '<tr><td style="padding:8px 0;color:#64748B;width:140px"><strong>Reference:</strong></td><td style="padding:8px 0">' . e($refNo) . '</td></tr>'
            . '<tr><td style="padding:8px 0;color:#64748B"><strong>Full Name:</strong></td><td style="padding:8px 0">' . e($name) . '</td></tr>'
            . '<tr><td style="padding:8px 0;color:#64748B"><strong>Mobile:</strong></td><td style="padding:8px 0">' . e($phone) . '</td></tr>'
            . '<tr><td style="padding:8px 0;color:#64748B"><strong>Email:</strong></td><td style="padding:8px 0">' . e($email ?: 'Not provided') . '</td></tr>'
            . '<tr><td style="padding:8px 0;color:#64748B"><strong>Subject:</strong></td><td style="padding:8px 0"><strong>' . e($subject) . '</strong></td></tr>'
            . '<tr><td style="padding:8px 0;color:#64748B"><strong>Submitted:</strong></td><td style="padding:8px 0">' . date('d M Y, h:i A') . '</td></tr>'
            . '</table>'
            . '<div style="margin-top:16px;padding:16px;background:#F8FAFC;border-left:4px solid #D4A017;border-radius:6px;white-space:pre-line;font-size:14px;line-height:1.6">'
            . e($message)
            . '</div>'
            . '</div>'
            . '<div style="padding:14px 24px;background:#F1F5F9;font-size:12px;color:#64748B;text-align:center">'
            . 'Sent automatically from ' . e($fromEmail) . ' via www.jcc.lk Contact Form'
            . '</div></div></body></html>';

        $mailSent = MailController::send(
            $siteEmail,
            $mailSubject,
            $mailHtml,
            $fromEmail,
            'JCC.LK Website',
            $email !== '' ? $email : null
        );

        add_notification('info', 'New Contact Message ' . $refNo, "$name: $subject", 'admin/settings/website.php?tab=messages');
        audit_log('contact_enquiry', 'contact', $enquiryId, null, ['ref' => $refNo, 'email_sent' => $mailSent]);

        $_SESSION['contact_success'] = [
            'ref'       => $refNo,
            'name'      => $name,
            'subject'   => $subject,
            'mail_sent' => $mailSent,
        ];
        redirect('contact.php?sent=1');
    }
}

require __DIR__ . '/includes/header.php';
?>
<link href="<?= e(url('assets/css/about.css?v=7')) ?>" rel="stylesheet">

<!-- FULL-BLEED CUSTOM BANNER HERO -->
<section class="jcc-about-hero">
    <div class="jcc-about-hero-bg" aria-hidden="true">
        <img src="<?= e(url('assets/images/contact-banner.jpg')) ?>" alt="Contact Jayathissa Lanka Enterprises">
        <div class="jcc-about-hero-scrim"></div>
    </div>
    <div class="container jcc-about-hero-inner">
        <span class="jcc-about-eyebrow">
            <span class="jcc-intro-badge-dot"></span>Get In Touch
        </span>
        <h1>Contact Us</h1>
        <p class="jcc-about-hero-lead">Reach our Dehiattakandiya head office for business enquiries, online bus reservations, luggage assistance, complaints, and private coach hire quotations.</p>
        <div class="d-flex flex-wrap gap-2">
            <a href="tel:<?= e(clean_phone($sitePhone)) ?>" class="btn btn-jcc-gold px-4">
                <i class="fa-solid fa-phone me-2"></i>Call <?= e($sitePhone) ?>
            </a>
            <a href="<?= e(url('faq.php')) ?>" class="btn btn-jcc-ghost px-4">
                <i class="fa-solid fa-circle-question me-2"></i>Browse FAQ
            </a>
        </div>
        <div class="jcc-about-hero-meta">
            <span><i class="fa-solid fa-certificate"></i>Reg. No: PV 00284276</span>
            <span><i class="fa-solid fa-location-dot"></i><?= e($siteAddress) ?></span>
        </div>
    </div>
</section>

<!-- QUICK CONTACT STRIP -->
<section class="jcc-about-band-alt">
    <div class="container">
        <div class="jcc-quick-contact mb-4">
            <a href="tel:<?= e(clean_phone($sitePhone)) ?>" class="jcc-qc-item">
                <span class="jcc-qc-icon"><i class="fa-solid fa-phone"></i></span>
                <div>
                    <small>Business &amp; Transport Hotline</small>
                    <strong><?= e($sitePhone) ?></strong>
                </div>
            </a>
            <a href="mailto:<?= e($siteEmail) ?>" class="jcc-qc-item">
                <span class="jcc-qc-icon"><i class="fa-solid fa-envelope"></i></span>
                <div>
                    <small>Official Email</small>
                    <strong><?= e($siteEmail) ?></strong>
                </div>
            </a>
            <div class="jcc-qc-item">
                <span class="jcc-qc-icon"><i class="fa-solid fa-location-dot"></i></span>
                <div>
                    <small>Head Office</small>
                    <strong><?= e($siteAddress) ?></strong>
                </div>
            </div>
        </div>

        <div class="row g-4 align-items-start">
            <!-- Left: Contact Form -->
            <div class="col-lg-7">
                <div class="jcc-contact-card">
                    <span class="jcc-intro-badge mb-2"><span class="jcc-intro-badge-dot"></span>Send a Message</span>
                    <h2 class="section-title display-heading mb-1" style="font-size:1.5rem">Write to Our Team</h2>
                    <p class="small text-muted mb-4">Your message is saved directly in our system and routed to our customer support team.</p>

                    <?php if ($error): ?>
                        <div class="alert alert-danger"><?= e($error) ?></div>
                    <?php endif; ?>

                    <form method="post" class="row g-3">
                        <?= csrf_field() ?>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Full Name *</label>
                            <input type="text" name="name" class="form-control" required placeholder="Your full name">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Mobile Number *</label>
                            <input type="tel" name="phone" class="form-control" required placeholder="07X XXX XXXX">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Email Address</label>
                            <input type="email" name="email" class="form-control" placeholder="optional@email.com">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Subject *</label>
                            <input type="text" name="subject" class="form-control" required value="<?= e($_GET['subject'] ?? '') ?>" placeholder="Booking / Division / Hire">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold">Message *</label>
                            <textarea name="message" class="form-control" rows="4" required placeholder="How can we help you?"></textarea>
                        </div>
                        <div class="col-12 pt-1">
                            <button type="submit" class="btn btn-jcc-gold px-5 fw-bold"><i class="fa-solid fa-paper-plane me-2"></i>Send Message</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Right: Corporate Registry Dossier -->
            <div class="col-lg-5">
                <div class="jcc-dossier">
                    <div class="jcc-dossier-head">
                        <div class="jcc-dossier-brand">
                            <img src="<?= e(url('assets/images/favicon.png')) ?>" alt="JCC">
                            <div>
                                <h4>Corporate Registry</h4>
                                <small>Official Contact Info</small>
                            </div>
                        </div>
                        <span class="jcc-dossier-reg">PV 00284276</span>
                    </div>
                    <div class="jcc-dossier-rows">
                        <div class="jcc-dossier-row">
                            <i class="fa-solid fa-building"></i>
                            <div><small>Entity</small><strong><?= e(COMPANY_NAME) ?></strong></div>
                        </div>
                        <div class="jcc-dossier-row">
                            <i class="fa-solid fa-location-dot"></i>
                            <div><small>Address</small><strong><?= e($siteAddress) ?></strong></div>
                        </div>
                        <div class="jcc-dossier-row">
                            <i class="fa-solid fa-phone"></i>
                            <div><small>Bus &amp; Business Hotline</small><a href="tel:<?= e(clean_phone($sitePhone)) ?>"><?= e($sitePhone) ?></a></div>
                        </div>
                        <div class="jcc-dossier-row">
                            <i class="fa-solid fa-envelope"></i>
                            <div><small>Email</small><a href="mailto:<?= e($siteEmail) ?>"><?= e($siteEmail) ?></a></div>
                        </div>
                        <div class="jcc-dossier-row">
                            <i class="fa-solid fa-globe"></i>
                            <div><small>Website</small><a href="https://www.jcc.lk">www.jcc.lk</a></div>
                        </div>
                    </div>
                    <div class="jcc-dossier-actions">
                        <a href="<?= e(url('booking.php')) ?>" class="btn btn-jcc-gold btn-sm flex-grow-1 fw-bold">Book Bus Seat</a>
                        <a href="<?= e(url('special-hire.php')) ?>" class="btn btn-outline-secondary btn-sm flex-grow-1 fw-semibold">Special Hire</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<?php if ($successPopup): ?>
<!-- SUCCESS OVERLAY MODAL -->
<div class="jcc-success-overlay no-print" id="contactSuccessOverlay" role="dialog" aria-modal="true" aria-labelledby="csTitle">
    <div class="jcc-success-card">
        <div class="jcc-success-check"><i class="fa-solid fa-check"></i></div>
        <span class="badge bg-warning text-dark mb-2"><?= e($successPopup['ref']) ?></span>
        <h3 id="csTitle" class="fw-bold mb-2">Message Sent Successfully!</h3>
        <p class="small text-muted mb-3">
            Thank you, <strong><?= e($successPopup['name']) ?></strong>. Your enquiry regarding
            <strong><?= e($successPopup['subject']) ?></strong> has been saved and routed to
            <strong>jayathissapvt@gmail.com</strong>.
        </p>
        <div class="d-flex flex-wrap justify-content-center gap-2">
            <button type="button" class="btn btn-jcc-gold px-4 fw-bold" id="closeSuccessOverlay">Done</button>
            <a href="<?= e(url('index.php')) ?>" class="btn btn-outline-secondary px-4 fw-semibold">Back to Home</a>
        </div>
    </div>
</div>
<style>
.jcc-success-overlay {
    position: fixed;
    inset: 0;
    z-index: 99990;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 1.25rem;
    background: rgba(5, 9, 18, 0.72);
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
    animation: jccOvFade 0.25s ease both;
}
.jcc-success-card {
    max-width: 440px;
    width: 100%;
    background: #FFFFFF;
    color: #1E293B;
    border-radius: 22px;
    padding: 2.25rem 1.85rem;
    text-align: center;
    border-top: 4px solid #16A34A;
    box-shadow: 0 28px 70px rgba(0, 0, 0, 0.42);
    animation: jccOvPop 0.35s cubic-bezier(0.22, 1, 0.36, 1) both;
}
.jcc-success-check {
    width: 68px;
    height: 68px;
    border-radius: 50%;
    margin: 0 auto 1.1rem;
    background: linear-gradient(135deg, #22C55E, #15803D);
    color: #FFFFFF;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.9rem;
    box-shadow: 0 10px 26px rgba(22, 163, 74, 0.38);
}
html[data-theme="dark"] .jcc-success-card {
    background: #0E131D;
    color: #E5E7EB;
    border: 1px solid #263143;
    border-top: 4px solid #22C55E;
}
html[data-theme="dark"] .jcc-success-card h3 { color: #F8FAFC; }
@keyframes jccOvFade { from { opacity: 0; } to { opacity: 1; } }
@keyframes jccOvPop { from { opacity: 0; transform: scale(0.88) translateY(14px); } to { opacity: 1; transform: scale(1) translateY(0); } }
</style>
<script>
(function(){
    var ov = document.getElementById('contactSuccessOverlay');
    if (!ov) return;
    document.getElementById('closeSuccessOverlay')?.addEventListener('click', function(){ ov.remove(); });
    ov.addEventListener('click', function(e){ if (e.target === ov) ov.remove(); });
})();
</script>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
