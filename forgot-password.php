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
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Password Reset – JCC.LK</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body class="d-flex align-items-center justify-content-center min-vh-100" style="background:linear-gradient(135deg,#071528,#1D4ED8)">
<div class="card shadow-lg border-0 rounded-4 p-4 p-md-5" style="max-width:440px;width:92%">
    <h4 class="fw-bold mb-2" style="color:#0B1F3A">Password Reset</h4>
    <?php if ($msg): ?><div class="alert alert-success small"><?= e($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert alert-danger small"><?= e($err) ?></div><?php endif; ?>
    <?php if ($token !== ''): ?>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="complete_reset" value="1">
            <input type="hidden" name="token" value="<?= e($token) ?>">
            <div class="mb-3">
                <label class="form-label small fw-semibold">New Password (min 8 chars)</label>
                <input type="password" name="password" class="form-control" minlength="8" required>
            </div>
            <button type="submit" class="btn btn-jcc-gold w-100">Update Password</button>
        </form>
    <?php else: ?>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="request_reset" value="1">
            <div class="mb-3">
                <label class="form-label small fw-semibold">Registered Email Address</label>
                <input type="email" name="email" class="form-control" required>
            </div>
            <button type="submit" class="btn btn-jcc-gold w-100">Send Reset Link</button>
        </form>
    <?php endif; ?>
    <div class="text-center mt-3"><a href="<?= e(url('login.php')) ?>" class="small">← Back to Login</a></div>
</div>
</body>
</html>
