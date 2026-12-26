<?php
/**
 * JCC.LK - PDO Database Connection
 * Update credentials below for Bluehost / shared hosting deployment.
 */

declare(strict_types=1);

define('DB_HOST', getenv('JCC_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('JCC_DB_PORT') ?: '3306');
define('DB_NAME', getenv('JCC_DB_NAME') ?: 'jcc_enterprise_db');
define('DB_USER', getenv('JCC_DB_USER') ?: 'root');
define('DB_PASS', getenv('JCC_DB_PASS') !== false ? getenv('JCC_DB_PASS') : '');
define('DB_CHARSET', 'utf8mb4');

class Database
{
    private static ?PDO $instance = null;

    public static function getConnection(): PDO
    {
        if (self::$instance === null) {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=%s',
                DB_HOST,
                DB_PORT,
                DB_NAME,
                DB_CHARSET
            );
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '+05:30'",
            ];
            try {
                self::$instance = new PDO($dsn, DB_USER, DB_PASS, $options);
            } catch (PDOException $e) {
                error_log('JCC DB Connection Error: ' . $e->getMessage());
                if (PHP_SAPI === 'cli') {
                    throw $e;
                }
                http_response_code(503);
                echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Database Setup Required – JCC.LK</title>'
                    . '<style>body{font-family:Segoe UI,Arial,sans-serif;background:#F4F6F9;color:#1E293B;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:20px}'
                    . '.box{background:#fff;border-top:4px solid #D4A017;border-radius:14px;padding:32px;max-width:560px;box-shadow:0 12px 32px rgba(11,31,58,.12)}'
                    . 'h2{margin:0 0 8px;color:#0B1F3A}code{background:#F1F5F9;padding:2px 6px;border-radius:4px}</style></head><body>'
                    . '<div class="box"><h2>Database Connection Required</h2>'
                    . '<p>Unable to connect to MySQL database <code>' . htmlspecialchars(DB_NAME, ENT_QUOTES) . '</code>.</p>'
                    . '<ol><li>Ensure MySQL/MariaDB is running in XAMPP or cPanel.</li>'
                    . '<li>Import <code>database/jcc_enterprise_db.sql</code> via phpMyAdmin.</li>'
                    . '<li>Verify credentials inside <code>config/database.php</code>.</li></ol></div></body></html>';
                exit;
            }
        }
        return self::$instance;
    }

    public static function testConnection(): bool
    {
        try {
            self::getConnection()->query('SELECT 1');
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }
}
