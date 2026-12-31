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
    <script>(function(){try{var t=localStorage.getItem('jcc_theme')||'light';document.documentElement.setAttribute('data-theme',t);document.documentElement.setAttribute('data-bs-theme',t);}catch(e){}})();</script>
    <link rel="icon" type="image/x-icon" href="<?= e(url('favicon.ico?v=2')) ?>">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= e(url('assets/images/favicon-32.png?v=2')) ?>">
    <link rel="icon" type="image/png" sizes="256x256" href="<?= e(url('assets/images/favicon.png?v=2')) ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= e(url('assets/images/apple-touch-icon.png?v=2')) ?>">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Noto+Sans+Sinhala:wght@400;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="<?= e(url('assets/css/admin.css?v=blue1')) ?>" rel="stylesheet">
    <link href="<?= e(url('assets/css/theme-dark.css?v=blue1')) ?>" rel="stylesheet">
    <link href="<?= e(url('assets/css/popup.css?v=blue1')) ?>" rel="stylesheet">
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
            <div class="jcc-controls notranslate" translate="no">
                <div class="dropdown">
                    <button type="button" class="jcc-lang-drop-btn" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Select Language">
                        <i class="fa-solid fa-globe"></i><span data-lang-current>EN</span><i class="fa-solid fa-chevron-down" style="font-size:.6rem"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end jcc-lang-menu">
                        <li><button type="button" class="dropdown-item is-active" data-lang="en"><span>English</span><i class="fa-solid fa-check jcc-lang-check"></i></button></li>
                        <li><button type="button" class="dropdown-item" data-lang="si"><span>සිංහල</span><i class="fa-solid fa-check jcc-lang-check"></i></button></li>
                        <li><button type="button" class="dropdown-item" data-lang="ta"><span>தமிழ்</span><i class="fa-solid fa-check jcc-lang-check"></i></button></li>
                    </ul>
                </div>
                <button type="button" class="jcc-theme-btn" data-theme-toggle aria-label="Toggle dark mode"><i class="fa-solid fa-moon"></i></button>
            </div>
            <div class="dropdown">
                <button class="btn btn-light border position-relative" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-label="Notifications">
                    <i class="fa-solid fa-bell"></i>
                    <span id="notifBadge" class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger <?= $unreadCount > 0 ? '' : 'd-none' ?>"><?= $unreadCount ?></span>
                </button>
                <div class="dropdown-menu dropdown-menu-end shadow-lg p-0" style="width:340px">
                    <div class="p-2 px-3 border-bottom bg-light d-flex justify-content-between align-items-center">
                        <strong class="small">Notifications (<span id="notifHeaderCount"><?= $unreadCount ?></span>)</strong>
                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" id="markAllReadBtn">Mark all read</button>
                    </div>
                    <div id="notifList" style="max-height:320px;overflow-y:auto">
                        <?php foreach ($recentNotifs as $n): ?>
                            <div class="notif-row d-flex align-items-start gap-2 px-3 py-2 border-bottom <?= $n['is_read'] ? 'opacity-75' : 'bg-primary-subtle bg-opacity-10 is-unread' ?>" data-id="<?= (int)$n['id'] ?>">
                                <a href="<?= e($n['link'] ? url($n['link']) : '#') ?>" class="flex-grow-1 text-decoration-none text-reset text-wrap notif-open-link" data-id="<?= (int)$n['id'] ?>">
                                    <div class="fw-semibold small"><?= e($n['title']) ?></div>
                                    <div class="text-muted" style="font-size:0.74rem"><?= e($n['message']) ?></div>
                                </a>
                                <div class="d-flex flex-column gap-1 flex-shrink-0">
                                    <?php if (!$n['is_read']): ?>
                                        <button type="button" class="btn btn-sm btn-outline-success py-0 px-1 notif-mark-read" data-id="<?= (int)$n['id'] ?>" title="Mark read"><i class="fa-solid fa-check" style="font-size:.65rem"></i></button>
                                    <?php endif; ?>
                                    <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1 notif-delete" data-id="<?= (int)$n['id'] ?>" title="Delete"><i class="fa-solid fa-trash" style="font-size:.65rem"></i></button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        <?php if (!$recentNotifs): ?><div class="p-3 small text-muted text-center" id="notifEmpty">No notifications.</div><?php endif; ?>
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
