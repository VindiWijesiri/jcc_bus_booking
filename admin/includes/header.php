<?php
/**
 * JCC.LK - ERP Administration Header & Topbar
 */
require_login();
$me = current_user();
$pageTitle = $pageTitle ?? 'Dashboard Overview';
$unreadCount = (int)db()->query('SELECT COUNT(*) FROM notifications WHERE is_read = 0')->fetchColumn();
$recentNotifs = db()->query('SELECT * FROM notifications ORDER BY is_read ASC, created_at DESC LIMIT 6')->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle) ?> – JCC ERP</title>
    <link rel="icon" type="image/png" href="<?= e(url('assets/images/jcc-logo.png')) ?>">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="<?= e(url('assets/css/admin.css')) ?>" rel="stylesheet">
    <?php if (!empty($extraHead)): ?><?= $extraHead ?><?php endif; ?>
</head>
<body>
<?php require __DIR__ . '/sidebar.php'; ?>
<div class="erp-main">
    <header class="erp-topbar d-flex justify-content-between align-items-center gap-3">
        <div class="d-flex align-items-center gap-3">
            <button class="btn btn-light border d-lg-none" type="button" id="sidebarToggle" aria-label="Menu">
                <i class="fa-solid fa-bars"></i>
            </button>
            <div>
                <h5 class="mb-0 fw-bold" style="color:var(--erp-navy)"><?= e($pageTitle) ?></h5>
                <div class="small text-muted d-none d-sm-block"><?= e(COMPANY_NAME) ?> &bull; <?= date('l, d M Y') ?> &bull; Currency: <strong>LKR</strong></div>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2 gap-md-3">
            <div class="dropdown">
                <button class="btn btn-light border position-relative" data-bs-toggle="dropdown" aria-label="Notifications">
                    <i class="fa-solid fa-bell"></i>
                    <?php if ($unreadCount > 0): ?>
                        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger"><?= $unreadCount ?></span>
                    <?php endif; ?>
                </button>
                <div class="dropdown-menu dropdown-menu-end shadow-lg p-0" style="width:320px">
                    <div class="p-2 px-3 border-bottom bg-light d-flex justify-content-between align-items-center">
                        <strong class="small">Notifications</strong>
                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" id="markAllReadBtn">Mark all read</button>
                    </div>
                    <div style="max-height:300px;overflow-y:auto">
                        <?php foreach ($recentNotifs as $n): ?>
                            <a href="<?= e($n['link'] ? url($n['link']) : '#') ?>" class="dropdown-item py-2 border-bottom text-wrap <?= $n['is_read'] ? 'opacity-75' : 'bg-primary-subtle bg-opacity-10' ?>">
                                <div class="fw-semibold small"><?= e($n['title']) ?></div>
                                <div class="text-muted" style="font-size:0.75rem"><?= e($n['message']) ?></div>
                            </a>
                        <?php endforeach; ?>
                        <?php if (!$recentNotifs): ?><div class="p-3 small text-muted text-center">No notifications.</div><?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2 border-start ps-3">
                <div class="text-end d-none d-md-block">
                    <div class="fw-bold small lh-1"><?= e($me['full_name']) ?></div>
                    <span class="badge bg-primary-subtle text-primary" style="font-size:0.68rem"><?= e($me['role_name']) ?></span>
                </div>
                <a href="<?= e(url('logout.php')) ?>" class="btn btn-outline-danger btn-sm" title="Sign Out"><i class="fa-solid fa-right-from-bracket"></i></a>
            </div>
        </div>
    </header>
    <main class="erp-content">
        <?= render_flashes() ?>
