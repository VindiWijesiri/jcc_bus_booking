<?php
/**
 * JCC.LK - Application Configuration
 * JAYATHISSA LANKA ENTERPRISES (PVT) LTD.
 */

declare(strict_types=1);

date_default_timezone_set('Asia/Colombo');

define('APP_NAME', 'JCC – Jayathissa Lanka Enterprise Management System');
define('COMPANY_NAME', 'JAYATHISSA LANKA ENTERPRISES (PVT) LTD.');
define('COMPANY_SHORT', 'JCC.LK');
define('EXPRESS_NAME', 'JAYATHISSA LANKA EXPRESS');
define('COMPANY_TAGLINE', 'Building Trust. Creating Opportunities. Connecting Businesses.');
define('EXPRESS_TAGLINE', 'Reliable Journeys. Professional Service.');
define('COMPANY_ADDRESS', '367, Muruthagaspitiya, Dehiattakandiya, Sri Lanka.');
define('COMPANY_PHONE', '078 39 700 39');
define('COMPANY_EMAIL', 'info@jcc.lk');
define('CURRENCY_CODE', 'LKR');

define('ROOT_PATH', dirname(__DIR__));
define('UPLOAD_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'uploads');
define('MAX_UPLOAD_BYTES', 5 * 1024 * 1024); // 5 MB
define('MAX_VIDEO_UPLOAD_BYTES', 50 * 1024 * 1024); // 50 MB for homepage banner videos

// Auto-detect base URL so app works seamlessly under XAMPP subfolder OR Bluehost root domain
if (!defined('BASE_URL')) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    $scheme = $isHttps ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
    $appRoot = str_replace('\\', '/', realpath(ROOT_PATH) ?: ROOT_PATH);
    $subPath = '';
    if ($docRoot !== '' && strpos($appRoot, $docRoot) === 0) {
        $subPath = substr($appRoot, strlen($docRoot));
    }
    $subPath = rtrim($subPath, '/');
    define('BASE_URL', $scheme . '://' . $host . $subPath);
    define('BASE_PATH', $subPath === '' ? '' : $subPath);
}

// Development error reporting (set to 0 on live production hosting)
define('APP_ENV', 'production'); // change to 'development' when debugging locally
if (APP_ENV === 'development') {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}
