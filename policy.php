<?php
require_once __DIR__ . '/includes/bootstrap.php';

$map = [
    'terms' => [
        'key'      => 'policy_terms',
        'title'    => 'Terms & Conditions',
        'eyebrow'  => 'Master Legal Framework',
        'lead'     => 'Official terms governing access to www.jcc.lk, all 12 business divisions, online transactions, and Jayathissa Lanka Express passenger transport services.',
        'banner'   => 'assets/images/terms-banner.jpg',
        'icon'     => 'fa-solid fa-file-contract',
        'meta'     => ['Reg. No: PV 00284276', 'Effective: 21 Dec 2026', 'Parts A–L'],
    ],
    'privacy' => [
        'key'      => 'policy_privacy',
        'title'    => 'Privacy Policy',
        'eyebrow'  => 'Data Protection & Security',
        'lead'     => 'How Jayathissa Lanka Enterprises (Pvt) Ltd collects, protects, retains, and responsibly processes your personal information across our website and booking platform.',
        'banner'   => 'assets/images/privacy-banner.jpg',
        'icon'     => 'fa-solid fa-shield-halved',
        'meta'     => ['Sri Lanka PDPA Compliant', 'Secure Encryption', 'No Data Selling'],
    ],
    'refund' => [
        'key'      => 'policy_refund',
        'title'    => 'Cancellation & Refund Policy',
        'eyebrow'  => 'Reservations & Payments',
        'lead'     => 'Clear conditions covering seat booking cancellations, date or seat changes, service disruptions, payment verifications, and eligible refund processing.',
        'banner'   => 'assets/images/refund-banner.jpg',
        'icon'     => 'fa-solid fa-rotate-left',
        'meta'     => ['DirectPay & Cash Bookings', 'Transparent Rules', 'Support via Hotline'],
    ],
    'baggage' => [
        'key'      => 'policy_baggage',
        'title'    => 'Passenger Baggage Policy',
        'eyebrow'  => 'Safety & Luggage Handling',
        'lead'     => 'Guidelines for permitted luggage, baggage compartments, luggage tickets, fragile or valuable belongings, prohibited goods, and lost-item assistance.',
        'banner'   => 'assets/images/baggage-banner.jpg',
        'icon'     => 'fa-solid fa-suitcase-rolling',
        'meta'     => ['Safe Storage Rules', 'Luggage Tickets', 'Lost Property Desk'],
    ],
];

$type = strtolower(trim($_GET['type'] ?? 'terms'));
if (!isset($map[$type])) {
    $type = 'terms';
}
$policy = $map[$type];
$pageTitle = $policy['title'] . ' – ' . COMPANY_NAME;
$body = get_content($policy['key'], '');
$sitePhone = get_setting('company_phone', COMPANY_PHONE);
$siteAddress = get_setting('company_address', COMPANY_ADDRESS);
$siteEmail = 'jayathissapvt@gmail.com';

$termsParts = [
    ['#part-a', 'Part A – General Terms'],
    ['#part-b', 'Part B – Division Rules'],
    ['#part-c', 'Part C – Website & Security'],
    ['#part-d', 'Part D – Express Transport'],
    ['#part-e', 'Part E – Online Payments'],
    ['#part-f', 'Part F – Cancellations & Refunds'],
    ['#part-g', 'Part G – Safety & Insurance'],
    ['#part-h', 'Part H – Private Hire'],
    ['#part-i', 'Part I – Booking System'],
    ['#part-j', 'Part J – Legal & Complaints'],
    ['#part-k', 'Part K – Contact Info'],
    ['#part-l', 'Part L – Acknowledgement'],
];

require __DIR__ . '/includes/header.php';
?>
<link href="<?= e(url('assets/css/about.css?v=10')) ?>" rel="stylesheet">

<!-- FULL-BLEED CUSTOM BANNER HERO (Matches About Us) -->
<section class="jcc-about-hero no-print">
    <div class="jcc-about-hero-bg" aria-hidden="true">
        <img src="<?= e(url($policy['banner'])) ?>" alt="<?= e($policy['title']) ?>">
        <div class="jcc-about-hero-scrim"></div>
    </div>
    <div class="container jcc-about-hero-inner">
        <span class="jcc-about-eyebrow">
            <span class="jcc-intro-badge-dot"></span><?= e($policy['eyebrow']) ?>
        </span>
        <h1><?= e($policy['title']) ?></h1>
        <p class="jcc-about-hero-lead"><?= e($policy['lead']) ?></p>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" onclick="window.print()" class="btn btn-jcc-gold px-4">
                <i class="fa-solid fa-print me-2"></i>Print Document
            </button>
            <a href="<?= e(url('contact.php')) ?>" class="btn btn-jcc-ghost px-4">
                <i class="fa-solid fa-envelope me-2"></i>Ask Support
            </a>
        </div>
        <div class="jcc-about-hero-meta">
            <span><i class="fa-solid fa-building"></i><?= e($policy['meta'][0]) ?></span>
            <span><i class="fa-solid fa-shield-halved"></i><?= e($policy['meta'][1]) ?></span>
            <span><i class="fa-solid fa-circle-check"></i><?= e($policy['meta'][2]) ?></span>
        </div>
    </div>
</section>

<!-- POLICY CONTENT BAND -->
<section class="jcc-about-band-alt">
    <div class="container">
        <div class="row g-4">
            <!-- Left Sidebar: Policy Switcher + Jump Links -->
            <div class="col-lg-3 no-print">
                <div class="jcc-faq-sidebar sticky-top" style="top:92px">
                    <div class="small fw-bold text-uppercase text-muted px-2 mb-2" style="letter-spacing:.08em">Policies &amp; Legal</div>
                    <div class="d-grid gap-1 mb-2">
                        <?php foreach ($map as $k => $v): ?>
                            <a href="<?= e(url('policy.php?type=' . $k)) ?>" class="jcc-policy-nav-item<?= $type === $k ? ' is-active' : '' ?>" data-no-preserve-scroll>
                                <i class="<?= e($v['icon']) ?>"></i>
                                <span><?= e($v['title']) ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($type === 'terms'): ?>
                        <hr class="my-3 d-none d-lg-block">
                        <div class="small fw-bold text-uppercase text-muted px-2 mb-1 d-none d-lg-block" style="letter-spacing:.08em">Jump to Part</div>
                        <div class="d-none d-lg-grid gap-0">
                            <?php foreach ($termsParts as $tp): ?>
                                <a href="<?= e($tp[0]) ?>" class="jcc-policy-jump"><?= e($tp[1]) ?></a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <hr class="my-3 d-none d-lg-block">
                    <button type="button" onclick="window.print()" class="btn btn-outline-secondary btn-sm w-100 fw-semibold d-none d-lg-inline-flex align-items-center justify-content-center gap-2">
                        <i class="fa-solid fa-print"></i>Print <?= e($type === 'terms' ? 'Terms' : 'Policy') ?>
                    </button>
                </div>
            </div>

            <!-- Right Main Document Panel -->
            <div class="col-lg-9">
                <article class="jcc-exp-panel jcc-exp-panel-gold p-4 p-lg-5">
                    <?php if ($type === 'terms'): ?>
                        <?php require __DIR__ . '/includes/terms_content.php'; ?>
                    <?php else: ?>
                        <div class="jcc-exp-panel-head">
                            <div class="d-flex align-items-center gap-3">
                                <span class="jcc-cap-icon" style="width:46px;height:46px;border-radius:13px;background:rgba(212,160,23,.14);border:1px solid rgba(212,160,23,.38);color:#B45309;display:inline-flex;align-items:center;justify-content:center;font-size:1.15rem;flex-shrink:0">
                                    <i class="<?= e($policy['icon']) ?>"></i>
                                </span>
                                <div>
                                    <h3 class="mb-0" style="font-size:1.35rem"><?= e($policy['title']) ?></h3>
                                    <small class="text-muted"><?= e(COMPANY_NAME) ?> &bull; Reg. No: PV 00284276</small>
                                </div>
                            </div>
                        </div>

                        <div class="jcc-policy-prose">
                            <?= nl2br(e($body)) ?>
                        </div>

                        <div class="mt-4 pt-4 border-top d-flex flex-wrap justify-content-between align-items-center gap-3 small text-muted">
                            <span>For clarifications, contact <?= e(COMPANY_NAME) ?> on <strong><?= e($sitePhone) ?></strong> or <strong><?= e($siteEmail) ?></strong>.</span>
                            <a href="<?= e(url('policy.php?type=terms')) ?>" class="fw-bold text-decoration-none">Read Master Terms <i class="fa-solid fa-arrow-right ms-1"></i></a>
                        </div>
                    <?php endif; ?>
                </article>
            </div>
        </div>
    </div>
</section>

<!-- CORPORATE HELP STRIP (Matches About Us .jcc-welcome-frame) -->
<section class="jcc-about-band no-print" style="padding:3rem 0">
    <div class="container">
        <div class="jcc-welcome-frame">
            <aside class="jcc-welcome-rail">
                <p>Need Clarification?</p>
                <h2>Compliance Desk</h2>
                <span>Dehiattakandiya, Sri Lanka</span>
            </aside>
            <div class="jcc-welcome-body">
                <h3>Questions About Our Policies?</h3>
                <p>If you require further information regarding bookings, cancellations, privacy rights, luggage acceptance, or any business division condition, our team is ready to assist you.</p>
                <div class="d-flex flex-wrap gap-2 pt-1">
                    <a href="tel:<?= e(clean_phone($sitePhone)) ?>" class="btn btn-jcc-navy btn-sm px-3"><i class="fa-solid fa-phone me-1"></i><?= e($sitePhone) ?></a>
                    <a href="mailto:<?= e($siteEmail) ?>" class="btn btn-outline-primary btn-sm px-3"><i class="fa-solid fa-envelope me-1"></i><?= e($siteEmail) ?></a>
                    <a href="<?= e(url('faq.php')) ?>" class="btn btn-outline-secondary btn-sm px-3">Browse Official FAQs</a>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
