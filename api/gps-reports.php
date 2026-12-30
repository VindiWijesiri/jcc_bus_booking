<?php
/**
 * JCC.LK - Authenticated GPS Reports JSON & CSV Export Endpoint
 * Powers `admin/settings/gps-reports.php` (Traccar-style console) & Dashboard live refresh.
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_permission('gps.view');

$type   = strtolower(trim((string)($_GET['type'] ?? 'trips')));
$bus    = trim((string)($_GET['bus_id'] ?? 'all'));
$period = strtolower(trim((string)($_GET['period'] ?? 'yesterday')));
$from   = trim((string)($_GET['from'] ?? '')) ?: null;
$to     = trim((string)($_GET['to'] ?? '')) ?: null;
$force  = isset($_GET['force']) && $_GET['force'] === '1';
$format = strtolower(trim((string)($_GET['format'] ?? 'json')));

$report = GpsReportService::getReport($type, $bus, $period, $from, $to, $force);

if ($format === 'csv') {
    $fname = 'JCC_GPS_' . strtoupper($type) . '_' . $report['range']['start_date'] . '_to_' . $report['range']['end_date'] . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $fname . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");

    if ($type === 'stops') {
        fputcsv($out, ['Device', 'Date', 'Start Time', 'End Time', 'Stop Duration', 'Engine Hours', 'Address', 'Source']);
        foreach ($report['stops'] as $r) {
            fputcsv($out, [$r['device'], $r['date'], $r['start_time'], $r['end_time'], $r['duration_fmt'], $r['engine_fmt'], $r['address'], $r['source']]);
        }
    } elseif ($type === 'summary' || $type === 'combined') {
        fputcsv($out, ['Date', 'Device', 'Distance (km)', 'Running Hours', 'Stop Time', 'Trips', 'Stops', 'Avg Speed (km/h)', 'Max Speed (km/h)']);
        foreach ($report['daily_rows'] as $r) {
            fputcsv($out, [$r['date'], $r['device'], $r['distance_km'], $r['running_fmt'], $r['stop_fmt'], $r['trips_count'], $r['stops_count'], $r['avg_speed_kmh'], $r['max_speed_kmh']]);
        }
    } elseif ($type === 'events') {
        fputcsv($out, ['Device', 'Time', 'Event Type', 'Details', 'Source']);
        foreach ($report['events'] as $r) {
            fputcsv($out, [$r['device'], $r['time'], $r['type'], $r['details'], $r['source']]);
        }
    } elseif ($type === 'logs' || $type === 'route') {
        fputcsv($out, ['Device', 'Time', 'Latitude', 'Longitude', 'Speed (km/h)', 'Heading', 'Satellites', 'Status', 'Address', 'Source']);
        foreach ($report['route'] as $r) {
            fputcsv($out, [$r['device'] ?? '', $r['time'], $r['lat'], $r['lng'], $r['speed_kmh'], $r['heading'], $r['satellites'], $r['status'], $r['address'], $r['source']]);
        }
    } else {
        fputcsv($out, ['Device', 'Date', 'Start Time', 'End Time', 'Distance (km)', 'Avg Speed (km/h)', 'Max Speed (km/h)', 'Duration', 'Start Address', 'End Address', 'Source']);
        foreach ($report['trips'] as $r) {
            fputcsv($out, [$r['device'], $r['date'], $r['start_time'], $r['end_time'], $r['distance_km'], $r['avg_speed_kmh'], $r['max_speed_kmh'], $r['duration_fmt'], $r['start_address'], $r['end_address'], $r['source']]);
        }
    }
    fclose($out);
    exit;
}

json_response($report);
