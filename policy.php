<?php
require_once __DIR__ . '/includes/bootstrap.php';
$map = [
    'terms'   => ['key' => 'policy_terms',   'title' => 'Terms & Conditions'],
    'privacy' => ['key' => 'policy_privacy', 'title' => 'Privacy Policy'],
    'refund'  => ['key' => 'policy_refund',  'title' => 'Cancellation & Refund Policy'],
    'baggage' => ['key' => 'policy_baggage', 'title' => 'Passenger Baggage Policy'],
];
$type = strtolower(trim($_GET['type'] ?? 'terms'));
$policy = $map[$type] ?? $map['terms'];
$pageTitle = $policy['title'] . ' – ' . COMPANY_NAME;
$body = get_content($policy['key'], '');
require __DIR__ . '/includes/header.php';
?>
<div class="jcc-page-header">
    <div class="container">
        <h1><?= e($policy['title']) ?></h1>
        <p class="mb-0 opacity-75"><?= e(COMPANY_NAME) ?></p>
    </div>
</div>
<div class="container py-5">
    <div class="row g-4">
        <div class="col-lg-3">
            <div class="jcc-card-static p-3 sticky-top" style="top:90px">
                <div class="list-group list-group-flush mb-2">
                    <?php foreach ($map as $k => $v): ?>
                        <a href="<?= e(url('policy.php?type=' . $k)) ?>" class="list-group-item list-group-item-action border-0 rounded <?= $type === $k ? 'active bg-primary text-white' : '' ?>"><?= e($v['title']) ?></a>
                    <?php endforeach; ?>
                </div>
                <?php if ($type === 'terms'): ?>
                    <hr class="my-2">
                    <div class="small fw-bold px-2 mb-1 text-muted">Jump to Part</div>
                    <div class="list-group list-group-flush small">
                        <a href="#part-a" class="list-group-item list-group-item-action border-0 py-1">Part A – General Terms</a>
                        <a href="#part-b" class="list-group-item list-group-item-action border-0 py-1">Part B – Division Rules</a>
                        <a href="#part-c" class="list-group-item list-group-item-action border-0 py-1">Part C – Website &amp; Security</a>
                        <a href="#part-d" class="list-group-item list-group-item-action border-0 py-1">Part D – Express Transport</a>
                        <a href="#part-e" class="list-group-item list-group-item-action border-0 py-1">Part E – Online Payments</a>
                        <a href="#part-f" class="list-group-item list-group-item-action border-0 py-1">Part F – Cancellations &amp; Refunds</a>
                        <a href="#part-g" class="list-group-item list-group-item-action border-0 py-1">Part G – Safety &amp; Insurance</a>
                        <a href="#part-h" class="list-group-item list-group-item-action border-0 py-1">Part H – Private Hire</a>
                        <a href="#part-i" class="list-group-item list-group-item-action border-0 py-1">Part I – Booking System</a>
                        <a href="#part-j" class="list-group-item list-group-item-action border-0 py-1">Part J – Legal &amp; Complaints</a>
                        <a href="#part-k" class="list-group-item list-group-item-action border-0 py-1">Part K – Contact Info</a>
                        <a href="#part-l" class="list-group-item list-group-item-action border-0 py-1">Part L – Acknowledgement</a>
                    </div>
                    <button type="button" onclick="window.print()" class="btn btn-sm btn-outline-dark w-100 mt-3 no-print"><i class="fa-solid fa-print me-1"></i>Print Terms</button>
                <?php endif; ?>
            </div>
        </div>
        <div class="col-lg-9">
            <div class="jcc-card-static p-4 p-lg-5">
                <?php if ($type === 'terms'): ?>
                    <?php require __DIR__ . '/includes/terms_content.php'; ?>
                <?php else: ?>
                    <h3 class="fw-bold mb-3" style="color:var(--jcc-navy)"><?= e($policy['title']) ?></h3>
                    <div class="text-muted lh-lg"><?= nl2br(e($body)) ?></div>
                    <hr class="my-4">
                    <p class="small text-muted mb-0">For clarifications, contact <?= e(COMPANY_NAME) ?> at <?= e(COMPANY_PHONE) ?> or visit <?= e(COMPANY_ADDRESS) ?></p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
