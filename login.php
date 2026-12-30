<?php
require_once __DIR__ . '/includes/bootstrap.php';

if (is_logged_in()) {
    redirect('admin/dashboard/index.php');
}

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $res = attempt_login((string)($_POST['email'] ?? ''), (string)($_POST['password'] ?? ''));
    if ($res['ok']) {
        $u = current_user();
        if ($u && $u['role_slug'] === 'conductor') {
            redirect('conductor/index.php');
        }
        $next = $_GET['next'] ?? '';
        if ($next && str_starts_with($next, '/') && !str_starts_with($next, '//')) {
            header('Location: ' . $next);
            exit;
        }
        redirect('admin/dashboard/index.php');
    } else {
        $error = $res['error'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ERP Login – <?= e(COMPANY_NAME) ?></title>
    <script>(function(){try{var t=localStorage.getItem('jcc_theme')||'light';document.documentElement.setAttribute('data-theme',t);document.documentElement.setAttribute('data-bs-theme',t);}catch(e){}})();</script>
    <link rel="icon" type="image/x-icon" href="<?= e(url('favicon.ico?v=2')) ?>">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= e(url('assets/images/favicon-32.png?v=2')) ?>">
    <link rel="icon" type="image/png" sizes="256x256" href="<?= e(url('assets/images/favicon.png?v=2')) ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= e(url('assets/images/apple-touch-icon.png?v=2')) ?>">
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=Sora:wght@600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="<?= e(url('assets/css/style.css?v=login3')) ?>" rel="stylesheet">
    <link href="<?= e(url('assets/css/theme-dark.css?v=login3')) ?>" rel="stylesheet">
    <link href="<?= e(url('assets/css/popup.css?v=1')) ?>" rel="stylesheet">
</head>
<body class="jcc-login">
<main class="jcc-login-shell">
    <aside class="jcc-login-aside">
        <img class="jcc-login-photo" src="<?= e(url('assets/images/fleet-banner.jpg')) ?>" alt="">
        <div class="jcc-login-aside-copy">
            <img class="jcc-login-logo" src="<?= e(url('assets/images/jcc-logo-white.png')) ?>" alt="<?= e(COMPANY_NAME) ?>">
            <p>Enterprise portal</p>
            <h1>Sign in to manage bookings, fleet, and daily operations.</h1>
            <ul>
                <li><i class="fa-solid fa-ticket"></i>Seat bookings and QR tickets</li>
                <li><i class="fa-solid fa-bus"></i>Fleet, routes, and fare stages</li>
                <li><i class="fa-solid fa-shield-halved"></i>Staff access only</li>
            </ul>
        </div>
    </aside>
    <section class="jcc-login-panel">
        <form class="jcc-login-form" method="post">
            <?= csrf_field() ?>
            <p class="jcc-login-kicker">JCC.LK</p>
            <h2>Welcome back</h2>
            <p class="jcc-login-lead">Use your staff email and password.</p>
            <?= render_flashes() ?>
            <?php if ($error): ?>
                <div class="alert alert-danger py-2 small"><i class="fa-solid fa-circle-exclamation me-1"></i><?= e($error) ?></div>
            <?php endif; ?>
            <label>Email
                <input type="email" name="email" required autofocus autocomplete="username" value="<?= e($_POST['email'] ?? '') ?>" placeholder="name@jcc.lk">
            </label>
            <label>Password
                <span class="jcc-login-pass">
                    <input id="loginPassword" type="password" name="password" required autocomplete="current-password" placeholder="Your password">
                    <button type="button" data-pass-toggle aria-label="Show password" aria-pressed="false"><i class="fa-solid fa-eye"></i></button>
                </span>
            </label>
            <div class="jcc-login-links">
                <a href="<?= e(url('forgot-password.php')) ?>">Forgot password?</a>
                <a href="<?= e(url('index.php')) ?>">Back to website</a>
            </div>
            <button type="submit" class="btn btn-jcc-gold">Sign in</button>
        </form>
    </section>
</main>
<script src="<?= e(url('assets/js/popup.js?v=1')) ?>"></script>
<script>
document.querySelectorAll('[data-pass-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var input = document.getElementById('loginPassword');
        if (!input) return;
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.setAttribute('aria-pressed', show ? 'true' : 'false');
        btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        var icon = btn.querySelector('i');
        if (icon) icon.className = show ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye';
    });
});
</script>
</body>
</html>
