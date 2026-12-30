<?php
/**
 * JCC.LK - Automated Day-End PDF Report Cron Job
 *
 * Run via cPanel Cron Job every night at 23:55 (Asia/Colombo):
 *   55 23 * * * /usr/local/bin/php /home/azharbio/jcc.lk/cron/day-end-report.php
 *
 * Or via secured HTTP call:
 *   https://www.jcc.lk/cron/day-end-report.php?token=YOUR_CRON_TOKEN
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$isCli = (PHP_SAPI === 'cli');
$configuredToken = trim(get_setting('day_end_cron_token', ''));

if (!$isCli) {
    $token = trim((string)($_GET['token'] ?? ''));
    $isAuthedAdmin = is_logged_in() && is_super_admin();
    if (!$isAuthedAdmin && ($configuredToken === '' || !hash_equals($configuredToken, $token))) {
        json_response(['ok' => false, 'error' => 'Unauthorized cron request.'], 403);
    }
}

$enabled = get_setting('day_end_email_enabled', '1') === '1';
$force = $isCli ? in_array('--force', $argv ?? [], true) : (($_GET['force'] ?? '') === '1');
$date = date('Y-m-d');
if ($isCli) {
    foreach (($argv ?? []) as $arg) {
        if (str_starts_with($arg, '--date=')) {
            $d = substr($arg, 7);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) $date = $d;
        }
    }
} elseif (!empty($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$_GET['date'])) {
    $date = (string)$_GET['date'];
}

if (!$enabled && !$force) {
    $msg = ['ok' => true, 'skipped' => true, 'message' => 'Day-End auto email is disabled in Settings.'];
    if ($isCli) { echo json_encode($msg) . "\n"; exit(0); }
    json_response($msg);
}

$res = DayEndReportService::sendDayEndEmail($date, $force);
if ($isCli) {
    echo json_encode($res) . "\n";
    exit($res['ok'] ? 0 : 1);
}
json_response($res);
