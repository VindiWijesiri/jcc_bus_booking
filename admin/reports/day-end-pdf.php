<?php
/**
 * JCC.LK - Day-End Executive Report PDF Preview & Manual Email Trigger
 */
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('reports.view');

$date = trim((string)($_GET['date'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $date = date('Y-m-d');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'email_now') {
    require_csrf();
    $res = DayEndReportService::sendDayEndEmail($date, true);
    $recList = implode(', ', array_keys($res['results'] ?? []));
    if (!empty($res['ok'])) {
        set_flash('success', "Day-End report for $date emailed to: $recList ({$res['attachment']}).");
    } else {
        set_flash('warning', "Email queued/attempted for $date to $recList. Check SMTP settings if running locally on XAMPP.");
    }
    redirect('admin/reports/day-end-pdf.php?date=' . urlencode($date));
}

$data = DayEndReportService::collect($date);
echo DayEndReportService::renderHtml($data, true);
