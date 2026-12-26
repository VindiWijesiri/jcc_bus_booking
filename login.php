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
    <link rel="icon" type="image/png" href="<?= e(url('assets/images/jcc-logo.png')) ?>">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body class="d-flex align-items-center justify-content-center min-vh-100" style="background:linear-gradient(135deg,#071528 0%,#0B1F3A 55%,#1D4ED8 100%)">
<div class="container py-4">
    <div class="card shadow-lg border-0 rounded-4 overflow-hidden mx-auto" style="max-width:440px">
        <div class="p-4 text-center text-white" style="background:#0B1F3A;border-bottom:4px solid #D4A017">
            <div class="d-inline-block bg-white rounded-3 px-3 py-2 mb-2 shadow-sm">
                <img src="<?= e(url('assets/images/jcc-logo.png')) ?>" alt="<?= e(COMPANY_NAME) ?>" style="height:44px;width:auto;display:block">
            </div>
            <div class="small text-warning fw-semibold">ENTERPRISE MANAGEMENT PORTAL</div>
        </div>
        <div class="card-body p-4 p-md-5">
            <h4 class="fw-bold mb-1" style="color:#0B1F3A">Sign In</h4>
            <p class="small text-muted mb-4">Authorized JCC staff &amp; management only.</p>
            <?= render_flashes() ?>
            <?php if ($error): ?>
                <div class="alert alert-danger py-2 small"><i class="fa-solid fa-circle-exclamation me-1"></i><?= e($error) ?></div>
            <?php endif; ?>
            <form method="post">
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Email Address</label>
                    <input type="email" name="email" class="form-control form-control-lg fs-6" required autofocus value="<?= e($_POST['email'] ?? '') ?>">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Password</label>
                    <input type="password" name="password" class="form-control form-control-lg fs-6" required>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-4 small">
                    <a href="<?= e(url('forgot-password.php')) ?>" class="text-decoration-none">Forgot password?</a>
                    <a href="<?= e(url('index.php')) ?>" class="text-muted text-decoration-none">← Back to Website</a>
                </div>
                <button type="submit" class="btn btn-jcc-gold w-100 btn-lg fs-6"><i class="fa-solid fa-right-to-bracket me-2"></i>Sign In to ERP</button>
            </form>
        </div>
    </div>
</div>
</body>
</html>
