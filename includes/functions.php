<?php
/**
 * JCC.LK - Security, Formatting, Validation, Upload & Utility Helpers
 */

declare(strict_types=1);

/**
 * Get PDO connection shorthand.
 */
function db(): PDO
{
    return Database::getConnection();
}

/**
 * XSS-safe HTML escaping.
 */
function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Build internal URL respecting subfolder (XAMPP) or root domain (Bluehost).
 */
function url(string $path = ''): string
{
    $clean = ltrim($path, '/');
    return rtrim(BASE_PATH, '/') . ($clean === '' ? '/' : '/' . $clean);
}

/**
 * Redirect cleanly and exit.
 */
function redirect(string $path): never
{
    if (preg_match('#^https?://#i', $path)) {
        header('Location: ' . $path);
    } else {
        header('Location: ' . url($path));
    }
    exit;
}

/**
 * Return JSON response and exit.
 */
function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Flash message helpers.
 */
function set_flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}

function render_flashes(): string
{
    $flashes = get_flashes();
    if (!$flashes) {
        return '';
    }
    $html = '';
    foreach ($flashes as $f) {
        $type = in_array($f['type'], ['success', 'danger', 'warning', 'info'], true) ? $f['type'] : 'info';
        $msg = e($f['message']);
        $html .= '<div class="d-none" data-jcc-popup="1" data-popup-type="' . $type . '" data-popup-msg="' . $msg . '"></div>'
            . '<noscript><div class="alert alert-' . $type . '" role="alert">' . $msg . '</div></noscript>';
    }
    return $html;
}

/**
 * CSRF Token management.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(?string $token = null): bool
{
    $provided = $token ?? ($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    return is_string($provided) && $provided !== '' && hash_equals(csrf_token(), $provided);
}

function require_csrf(): void
{
    if (!verify_csrf()) {
        if (!empty($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json')) {
            json_response(['ok' => false, 'error' => 'Invalid or expired security token (CSRF). Please refresh and try again.'], 419);
        }
        http_response_code(419);
        exit('Security verification failed (CSRF token mismatch). Please go back, refresh the page, and try again.');
    }
}

/**
 * CRITICAL: Parse formatted monetary input (e.g. "1,250,000.50") to numeric float safely.
 * Always strips thousands separators before saving as DECIMAL(15,2) in MySQL.
 */
function parse_money(mixed $value): float
{
    if ($value === null || $value === '') {
        return 0.0;
    }
    if (is_int($value) || is_float($value)) {
        return round((float)$value, 2);
    }
    $clean = preg_replace('/[^0-9.\-]/', '', str_replace(',', '', trim((string)$value)));
    if ($clean === '' || $clean === '-' || !is_numeric($clean)) {
        return 0.0;
    }
    return round((float)$clean, 2);
}

/**
 * Format numeric amount with thousands separators and 2 decimals.
 */
function format_money(mixed $amount, bool $withPrefix = false): string
{
    $num = (float)($amount ?? 0);
    $formatted = number_format($num, 2, '.', ',');
    return $withPrefix ? CURRENCY_CODE . ' ' . $formatted : $formatted;
}

/**
 * Format time string (H:i:s -> h:i A).
 */
function format_time(?string $time): string
{
    if (!$time) {
        return '—';
    }
    $ts = strtotime($time);
    return $ts ? date('h:i', $ts) . "\u{00A0}" . date('A', $ts) : $time;
}

/**
 * Format date string.
 */
function format_date(?string $date, string $format = 'd M Y'): string
{
    if (!$date || $date === '0000-00-00') {
        return '—';
    }
    $ts = strtotime($date);
    return $ts ? date($format, $ts) : $date;
}

/**
 * Read a setting value from MySQL settings table (cached per request).
 */
function get_setting(string $key, string $default = ''): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            $stmt = db()->query('SELECT setting_key, setting_value FROM settings');
            foreach ($stmt->fetchAll() as $row) {
                $cache[$row['setting_key']] = (string)($row['setting_value'] ?? '');
            }
        } catch (Throwable $e) {
            return $default;
        }
    }
    return $cache[$key] ?? $default;
}

/**
 * Save/update a setting in MySQL.
 */
function set_setting(string $key, string $value, string $group = 'general'): void
{
    $stmt = db()->prepare(
        'INSERT INTO settings (setting_key, setting_value, setting_group) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    $stmt->execute([$key, $value, $group]);
}

/**
 * Read CMS website content by key (cached per request).
 */
function get_content(string $key, string $default = ''): string
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            $stmt = db()->query('SELECT content_key, content FROM website_content');
            foreach ($stmt->fetchAll() as $row) {
                $cache[$row['content_key']] = (string)($row['content'] ?? '');
            }
        } catch (Throwable $e) {
            return $default;
        }
    }
    return $cache[$key] ?? $default;
}

/**
 * Check if any demo records currently exist in financial/booking tables.
 */
function has_demo_data(): bool
{
    try {
        $count = (int)db()->query('SELECT COUNT(*) FROM daily_operations WHERE is_demo = 1')->fetchColumn();
        $count += (int)db()->query('SELECT COUNT(*) FROM bookings WHERE is_demo = 1')->fetchColumn();
        $count += (int)db()->query('SELECT COUNT(*) FROM loans WHERE is_demo = 1')->fetchColumn();
        return $count > 0;
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Generate a unique readable reference number.
 */
function generate_ref(string $prefix): string
{
    return strtoupper($prefix) . '-' . date('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
}

/**
 * Validate and securely store an uploaded file.
 * Returns relative path under uploads/ or null on failure/no file.
 */
function handle_upload(string $fieldName, string $subdir, array $allowedExt = ['jpg', 'jpeg', 'png', 'webp', 'pdf'], ?int $maxBytes = null): ?string
{
    if (empty($_FILES[$fieldName]) || $_FILES[$fieldName]['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $file = $_FILES[$fieldName];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('File upload failed with error code ' . (int)$file['error']);
    }
    $limit = $maxBytes ?? MAX_UPLOAD_BYTES;
    if ($file['size'] > $limit) {
        $mb = max(1, (int)round($limit / (1024 * 1024)));
        throw new RuntimeException('File exceeds maximum allowed size of ' . $mb . ' MB.');
    }

    $origName = basename((string)$file['name']);
    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExt, true)) {
        throw new RuntimeException('Invalid file type. Allowed: ' . implode(', ', $allowedExt));
    }

    // MIME type verification
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']) ?: '';
    $allowedMimes = [
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
        'webp' => ['image/webp'],
        'pdf'  => ['application/pdf'],
        'svg'  => ['image/svg+xml'],
        'mp4'  => ['video/mp4', 'video/mpeg', 'application/mp4', 'application/octet-stream'],
        'webm' => ['video/webm', 'application/octet-stream'],
    ];
    if (isset($allowedMimes[$ext]) && !in_array($mime, $allowedMimes[$ext], true)) {
        throw new RuntimeException('Uploaded file content does not match its extension.');
    }

    $safeDir = preg_replace('/[^a-z0-9_\-]/i', '', $subdir);
    $targetDir = UPLOAD_PATH . DIRECTORY_SEPARATOR . $safeDir;
    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0755, true);
    }

    $filename = $safeDir . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $dest = $targetDir . DIRECTORY_SEPARATOR . $filename;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        throw new RuntimeException('Failed to save uploaded file on server.');
    }
    return 'uploads/' . $safeDir . '/' . $filename;
}

/**
 * Ensure homepage banner videos table exists (safe for existing installs).
 */
function ensure_homepage_banners_table(): void
{
    db()->exec(
        "CREATE TABLE IF NOT EXISTS `homepage_banners` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `title` VARCHAR(150) NOT NULL DEFAULT '',
          `video_path` VARCHAR(255) NOT NULL,
          `poster_path` VARCHAR(255) DEFAULT NULL,
          `is_active` TINYINT(1) NOT NULL DEFAULT 0,
          `sort_order` INT UNSIGNED NOT NULL DEFAULT 0,
          `created_by` INT UNSIGNED DEFAULT NULL,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_banner_active` (`is_active`, `sort_order`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

/**
 * Active homepage banner videos for the public hero (ordered).
 *
 * @return list<array<string,mixed>>
 */
function ensure_testimonials_table(): void
{
    db()->exec(
        "CREATE TABLE IF NOT EXISTS `testimonials` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `author_name` VARCHAR(80) NOT NULL,
          `author_place` VARCHAR(80) NOT NULL DEFAULT '',
          `rating` TINYINT UNSIGNED NOT NULL DEFAULT 5,
          `review_text` VARCHAR(600) NOT NULL,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

/**
 * @return list<array<string,mixed>>
 */
function get_testimonials(): array
{
    try {
        ensure_testimonials_table();
        return db()->query('SELECT * FROM testimonials ORDER BY id DESC')->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

function get_active_homepage_banners(): array
{
    try {
        ensure_homepage_banners_table();
        $rows = db()->query(
            'SELECT * FROM homepage_banners WHERE is_active = 1 ORDER BY sort_order ASC, id ASC'
        )->fetchAll();
        return array_values(array_filter($rows, static function (array $row): bool {
            $path = (string)($row['video_path'] ?? '');
            return $path !== '' && is_file(ROOT_PATH . '/' . $path);
        }));
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Record an audit log entry.
 */
function audit_log(string $action, string $module, int|string|null $recordId = null, mixed $oldValue = null, mixed $newValue = null): void
{
    try {
        $user = current_user();
        $stmt = db()->prepare(
            'INSERT INTO audit_logs (user_id, user_name, action, module, record_id, old_value, new_value, ip_address, user_agent)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $user['id'] ?? null,
            $user['full_name'] ?? 'System/Guest',
            $action,
            $module,
            $recordId !== null ? (string)$recordId : null,
            $oldValue !== null ? (is_string($oldValue) ? $oldValue : json_encode($oldValue, JSON_UNESCAPED_UNICODE)) : null,
            $newValue !== null ? (is_string($newValue) ? $newValue : json_encode($newValue, JSON_UNESCAPED_UNICODE)) : null,
            $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
            substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250),
        ]);
    } catch (Throwable $e) {
        error_log('Audit log error: ' . $e->getMessage());
    }
}

/**
 * Create an admin notification and automatically email info@jcc.lk & jayathissapvt@gmail.com.
 */
function add_notification(string $type, string $title, string $message, ?string $link = null, ?int $userId = null): void
{
    static $sendingMail = false;
    try {
        $stmt = db()->prepare('INSERT INTO notifications (user_id, type, title, message, link) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$userId, $type, $title, $message, $link]);
    } catch (Throwable $e) {
        error_log('Notification error: ' . $e->getMessage());
    }

    // Auto-forward every notification to configured admin emails (never blocks or breaks app logic)
    if ($sendingMail || get_setting('admin_email_notifications', '1') !== '1') {
        return;
    }
    $sendingMail = true;
    try {
        $badgeColor = match ($type) {
            'danger', 'error' => '#DC2626',
            'warning'         => '#D97706',
            'success'         => '#16A34A',
            default           => '#1D4ED8',
        };
        $fullLink = $link ? (str_starts_with($link, 'http') ? $link : 'https://www.jcc.lk/' . ltrim($link, '/')) : 'https://www.jcc.lk/admin/dashboard/index.php';
        $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $safeMsg   = nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8'));
        $safeType  = htmlspecialchars(strtoupper($type), ENT_QUOTES, 'UTF-8');
        $safeUrl   = htmlspecialchars($fullLink, ENT_QUOTES, 'UTF-8');
        $html = '<div style="font-family:Arial,sans-serif;max-width:580px;margin:0 auto;border:1px solid #E2E8F0;border-radius:10px;overflow:hidden">'
            . '<div style="background:#0B1F3A;padding:16px 20px;border-bottom:3px solid #D4A017">'
            . '<div style="color:#F5C542;font-weight:800;font-size:15px">' . htmlspecialchars(COMPANY_NAME, ENT_QUOTES, 'UTF-8') . '</div>'
            . '<div style="color:#CBD5E1;font-size:11px;margin-top:2px">ERP Notification Alert &bull; ' . date('d M Y, h:i A') . '</div>'
            . '</div>'
            . '<div style="padding:20px;background:#FFFFFF;color:#1E293B">'
            . '<span style="display:inline-block;background:' . $badgeColor . ';color:#FFFFFF;font-size:10px;font-weight:700;padding:3px 9px;border-radius:999px;letter-spacing:.5px">' . $safeType . '</span>'
            . '<h2 style="margin:12px 0 8px;font-size:17px;color:#0B1F3A">' . $safeTitle . '</h2>'
            . '<p style="margin:0 0 18px;font-size:13.5px;line-height:1.55;color:#334155">' . $safeMsg . '</p>'
            . '<a href="' . $safeUrl . '" style="display:inline-block;background:#1D4ED8;color:#FFFFFF;text-decoration:none;font-weight:700;font-size:13px;padding:10px 18px;border-radius:7px">Open in Admin ERP &rarr;</a>'
            . '</div>'
            . '<div style="background:#F8FAFC;padding:10px 20px;font-size:11px;color:#64748B;border-top:1px solid #E2E8F0">'
            . 'Sent automatically from info@jcc.lk &bull; Manage in Admin ERP &rarr; DirectPay, SMS &amp; Email Config.'
            . '</div></div>';
        if (class_exists('MailController')) {
            MailController::sendToAdmins('[JCC Alert] ' . $title, $html);
        }
    } catch (Throwable $e) {
        error_log('Notification email error: ' . $e->getMessage());
    } finally {
        $sendingMail = false;
    }
}

/**
 * Document expiry status badge helper.
 */
function doc_expiry_status(?string $expiryDate): array
{
    if (!$expiryDate || $expiryDate === '0000-00-00') {
        return ['code' => 'no_expiry', 'label' => 'No Expiry', 'class' => 'secondary'];
    }
    $today = new DateTimeImmutable('today');
    $exp = new DateTimeImmutable($expiryDate);
    $diff = (int)$today->diff($exp)->format('%r%a');
    if ($diff < 0) {
        return ['code' => 'expired', 'label' => 'Expired (' . abs($diff) . 'd ago)', 'class' => 'danger'];
    }
    if ($diff <= 7) {
        return ['code' => 'expiring_7', 'label' => 'Expiring in ' . $diff . 'd', 'class' => 'danger'];
    }
    if ($diff <= 30) {
        return ['code' => 'expiring_30', 'label' => 'Expiring in ' . $diff . 'd', 'class' => 'warning'];
    }
    return ['code' => 'valid', 'label' => 'Valid', 'class' => 'success'];
}

/**
 * Validate email safely.
 */
function valid_email(?string $email): bool
{
    if ($email === null || trim($email) === '') {
        return false;
    }
    return (bool)filter_var(trim($email), FILTER_VALIDATE_EMAIL);
}

/**
 * Clean phone string.
 */
function clean_phone(string $phone): string
{
    return preg_replace('/[^0-9+]/', '', trim($phone));
}

/**
 * Return clean vehicle plate number (e.g. "NC 7431") from registration_no (e.g. "EP – NC 7431").
 */
function bus_short_reg(?string $reg, ?string $fallback = ''): string
{
    $r = trim((string)$reg);
    if ($r === '') {
        return trim((string)$fallback);
    }
    $clean = trim((string)preg_replace('/^(?:WP|EP|CP|SP|NP|NW|NC|SG|UV)\s*[–\-]\s*/iu', '', $r));
    return $clean !== '' ? $clean : $r;
}

/**
 * Replace generic bus numbers (BUS-01/02/03/04, EXPRESS 01/02/03/04) with the real vehicle number.
 */
function normalize_bus_labels(array $bus): array
{
    $reg = trim((string)($bus['registration_no'] ?? ''));
    if ($reg === '') {
        return $bus;
    }
    $shortReg = bus_short_reg($reg);
    if (isset($bus['bus_code']) && preg_match('/^BUS[\s\-_]*0*\d+$/i', trim((string)$bus['bus_code']))) {
        $bus['bus_code'] = $shortReg;
    }
    if (isset($bus['service_name']) && preg_match('/\s+0*[1-9]\d*\s*$/', trim((string)$bus['service_name'])) && !str_contains((string)$bus['service_name'], $shortReg)) {
        $bus['service_name'] = trim((string)preg_replace('/\s+0*[1-9]\d*\s*$/', ' – ' . $shortReg, trim((string)$bus['service_name'])));
    }
    if (isset($bus['route_name']) && preg_match('/\(Bus\s*0*\d+\)/i', (string)$bus['route_name'])) {
        $bus['route_name'] = trim((string)preg_replace('/\(Bus\s*0*\d+\)/i', '(' . $shortReg . ')', (string)$bus['route_name']));
    }
    return $bus;
}
