<?php
/**
 * JCC.LK - Authentication, Rate Limiting & Role-Based Access Control (RBAC)
 */

declare(strict_types=1);

const LOGIN_MAX_ATTEMPTS = 5;
const LOGIN_LOCK_MINUTES = 15;

/**
 * Fetch currently authenticated user with role & permissions.
 */
function current_user(): ?array
{
    static $cached = false;
    if ($cached !== false) {
        return $cached;
    }
    if (empty($_SESSION['user_id'])) {
        $cached = null;
        return null;
    }
    try {
        $stmt = db()->prepare(
            'SELECT u.id, u.role_id, u.staff_id, u.full_name, u.email, u.phone, u.avatar_path, u.is_active,
                    r.name AS role_name, r.slug AS role_slug
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE u.id = ? AND u.is_active = 1
             LIMIT 1'
        );
        $stmt->execute([(int)$_SESSION['user_id']]);
        $user = $stmt->fetch() ?: null;
        if (!$user) {
            unset($_SESSION['user_id']);
            $cached = null;
            return null;
        }
        $pStmt = db()->prepare(
            'SELECT p.slug FROM permissions p
             INNER JOIN role_permissions rp ON rp.permission_id = p.id
             WHERE rp.role_id = ?'
        );
        $pStmt->execute([(int)$user['role_id']]);
        $user['permissions'] = array_column($pStmt->fetchAll(), 'slug');
        $cached = $user;
        return $cached;
    } catch (Throwable $e) {
        $cached = null;
        return null;
    }
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function is_super_admin(): bool
{
    $u = current_user();
    return $u !== null && $u['role_slug'] === 'super_admin';
}

function has_permission(string $permissionSlug): bool
{
    $u = current_user();
    if (!$u) {
        return false;
    }
    if ($u['role_slug'] === 'super_admin') {
        return true;
    }
    return in_array($permissionSlug, $u['permissions'] ?? [], true);
}

function require_login(): void
{
    if (!is_logged_in()) {
        set_flash('warning', 'Please sign in to access the administration system.');
        $next = urlencode($_SERVER['REQUEST_URI'] ?? '');
        redirect('login.php' . ($next ? '?next=' . $next : ''));
    }
}

function require_permission(string $permissionSlug): void
{
    require_login();
    if (!has_permission($permissionSlug)) {
        http_response_code(403);
        $msg = 'Access denied. You do not have permission (' . $permissionSlug . ') to perform this action.';
        if (!empty($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json')) {
            json_response(['ok' => false, 'error' => $msg], 403);
        }
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>403 Access Denied</title>'
            . '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"></head>'
            . '<body class="bg-light d-flex align-items-center justify-content-center min-vh-100">'
            . '<div class="card shadow-sm p-4 text-center" style="max-width:460px">'
            . '<h3 class="text-danger mb-2">403 — Access Denied</h3>'
            . '<p class="text-muted">' . e($msg) . '</p>'
            . '<a href="' . e(url('admin/dashboard/index.php')) . '" class="btn btn-primary">Return to Dashboard</a>'
            . '</div></body></html>';
        exit;
    }
}

/**
 * Check login rate limit.
 */
function is_login_rate_limited(string $email): bool
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $stmt = db()->prepare(
        'SELECT COUNT(*) FROM login_attempts
         WHERE (email = ? OR ip_address = ?)
           AND success = 0
           AND attempted_at >= DATE_SUB(NOW(), INTERVAL ? MINUTE)'
    );
    $stmt->execute([strtolower(trim($email)), $ip, LOGIN_LOCK_MINUTES]);
    return (int)$stmt->fetchColumn() >= LOGIN_MAX_ATTEMPTS;
}

function record_login_attempt(string $email, bool $success): void
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $stmt = db()->prepare('INSERT INTO login_attempts (email, ip_address, success) VALUES (?, ?, ?)');
    $stmt->execute([strtolower(trim($email)), $ip, $success ? 1 : 0]);
}

/**
 * Authenticate a user using password_verify().
 */
function attempt_login(string $email, string $password): array
{
    $email = strtolower(trim($email));
    if ($email === '' || $password === '') {
        return ['ok' => false, 'error' => 'Please enter both email address and password.'];
    }
    if (is_login_rate_limited($email)) {
        return ['ok' => false, 'error' => 'Too many failed attempts. Please wait ' . LOGIN_LOCK_MINUTES . ' minutes before trying again.'];
    }

    $stmt = db()->prepare(
        'SELECT id, email, password_hash, full_name, is_active FROM users WHERE LOWER(email) = ? LIMIT 1'
    );
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || (int)$user['is_active'] !== 1 || !password_verify($password, (string)$user['password_hash'])) {
        record_login_attempt($email, false);
        audit_log('login_failed', 'auth', null, null, ['email' => $email]);
        return ['ok' => false, 'error' => 'Invalid email address or password.'];
    }

    // Regenerate session ID to prevent session fixation
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['login_time'] = time();

    record_login_attempt($email, true);
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    db()->prepare('UPDATE users SET last_login_at = NOW(), last_login_ip = ? WHERE id = ?')
        ->execute([$ip, (int)$user['id']]);

    // Rehash password automatically if algorithm/cost updates
    if (password_needs_rehash((string)$user['password_hash'], PASSWORD_DEFAULT)) {
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$newHash, (int)$user['id']]);
    }

    audit_log('login_success', 'auth', (int)$user['id'], null, ['email' => $email]);
    return ['ok' => true];
}

function logout_user(): void
{
    if (is_logged_in()) {
        audit_log('logout', 'auth', (int)current_user()['id']);
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool)$params['secure'], (bool)$params['httponly']);
    }
    session_destroy();
}
