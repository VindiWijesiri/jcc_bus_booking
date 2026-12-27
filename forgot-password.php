<?php
require_once __DIR__ . '/includes/bootstrap.php';

$msg = null;
$err = null;
$token = trim($_GET['token'] ?? $_POST['token'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['request_reset'])) {
    require_csrf();
    $email = strtolower(trim($_POST['email'] ?? ''));
    if (valid_email($email)) {
        $uStmt = db()->prepare('SELECT id, full_name FROM users WHERE LOWER(email) = ? AND is_active = 1 LIMIT 1');
        $uStmt->execute([$email]);
        $user = $uStmt->fetch();
        if ($user) {
            $rawToken = bin2hex(random_bytes(24));
            $tokenHash = hash('sha256', $rawToken);
            db()->prepare('INSERT INTO password_resets (email, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))')
                ->execute([$email, $tokenHash]);
            $resetLink = rtrim(BASE_URL, '/') . '/forgot-password.php?token=' . urlencode($rawToken);
            MailController::send($email, 'Password Reset – JCC Enterprise System', '<p>Hello ' . e($user['full_name']) . ',</p><p>Click below to reset your password (expires in 1 hour):</p><p><a href="' . e($resetLink) . '">' . e($resetLink) . '</a></p>');
            audit_log('password_reset_request', 'auth', (int)$user['id']);
        }
        $msg = 'If an active account matches that email, a password reset link has been sent (requires configured SMTP).';
    } else {
        $err = 'Please enter a valid email address.';
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['complete_reset'])) {
    require_csrf();
    $newPass = (string)($_POST['password'] ?? '');
    if (strlen($newPass) < 8) {
        $err = 'Password must be at least 8 characters long.';
    } else {
        $hash = hash('sha256', $token);
        $stmt = db()->prepare('SELECT * FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW() LIMIT 1');
        $stmt->execute([$hash]);
        $row = $stmt->fetch();
        if (!$row) {
            $err = 'This reset link is invalid or has expired.';
        } else {
            db()->prepare('UPDATE users SET password_hash = ? WHERE LOWER(email) = ?')
                ->execute([password_hash($newPass, PASSWORD_DEFAULT), $row['email']]);
            db()->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = ?')->execute([(int)$row['id']]);
            audit_log('password_reset_completed', 'auth', null, null, ['email' => $row['email']]);
            set_flash('success', 'Password updated successfully. You may now sign in.');
            redirect('login.php');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Password Reset – <?= e(COMPANY_NAME) ?></title>
    <script>(function(){try{var t=localStorage.getItem('jcc_theme')||'light';document.documentElement.setAttribute('data-theme',t);document.documentElement.setAttribute('data-bs-theme',t);}catch(e){}})();</script>
    <link rel="icon" type="image/png" sizes="32x32" href="<?= e(url('assets/images/favicon-32.png')) ?>">
    <link rel="icon" type="image/png" sizes="256x256" href="<?= e(url('assets/images/favicon.png')) ?>">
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
            <h1>Reset the password for your staff account.</h1>
            <ul>
                <li><i class="fa-solid fa-envelope"></i>Reset link sent to your email</li>
                <li><i class="fa-solid fa-clock"></i>Link expires after one hour</li>
                <li><i class="fa-solid fa-shield-halved"></i>Staff access only</li>
            </ul>
        </div>
    </aside>
    <section class="jcc-login-panel">
        <form class="jcc-login-form" method="post">
            <?= csrf_field() ?>
            <p class="jcc-login-kicker">JCC.LK</p>
            <?php if ($token !== ''): ?>
                <h2>Choose a new password</h2>
                <p class="jcc-login-lead">Use at least 8 characters.</p>
            <?php else: ?>
                <h2>Forgot password</h2>
                <p class="jcc-login-lead">Enter the email on your staff account.</p>
            <?php endif; ?>
            <?php if ($msg): ?><div class="alert alert-success small"><?= e($msg) ?></div><?php endif; ?>
            <?php if ($err): ?><div class="alert alert-danger small"><?= e($err) ?></div><?php endif; ?>
            <?php if ($token !== ''): ?>
                <input type="hidden" name="complete_reset" value="1">
                <input type="hidden" name="token" value="<?= e($token) ?>">
                <label>New password
                    <span class="jcc-login-pass">
                        <input id="loginPassword" type="password" name="password" minlength="8" required autocomplete="new-password" placeholder="At least 8 characters">
                        <button type="button" data-pass-toggle aria-label="Show password" aria-pressed="false"><i class="fa-solid fa-eye"></i></button>
                    </span>
                </label>
                <div class="jcc-login-links">
                    <a href="<?= e(url('login.php')) ?>">Back to sign in</a>
                </div>
                <button type="submit" class="btn btn-jcc-gold">Update password</button>
            <?php else: ?>
                <input type="hidden" name="request_reset" value="1">
                <label>Email
                    <input type="email" name="email" required autofocus autocomplete="username" value="<?= e($_POST['email'] ?? '') ?>" placeholder="name@jcc.lk">
                </label>
                <div class="jcc-login-links">
                    <a href="<?= e(url('login.php')) ?>">Back to sign in</a>
                    <a href="<?= e(url('index.php')) ?>">Back to website</a>
                </div>
                <button type="submit" class="btn btn-jcc-gold">Send reset link</button>
            <?php endif; ?>
        </form>
    </section>
</main>
<script>
document.querySelectorAll('[data-pass-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var input = btn.parentElement.querySelector('input');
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
<script src="<?= e(url('assets/js/popup.js?v=1')) ?>"></script>
</body>
</html>
