<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$action = $_GET['action'] ?? 'list';

switch ($action) {
    case 'list':
        json_response(['ok' => true, 'data' => BusModel::allBuses(isset($_GET['active']))]);

    case 'search':
        $from = trim($_GET['from'] ?? '');
        $to = trim($_GET['to'] ?? '');
        $date = trim($_GET['date'] ?? date('Y-m-d'));
        $pax = max(1, (int)($_GET['passengers'] ?? 1));
        json_response(['ok' => true, 'data' => BusModel::searchAvailableBuses($from, $to, $date, $pax)]);

    case 'stages':
        $busId = (int)($_GET['bus_id'] ?? 0);
        json_response(['ok' => true, 'data' => BusModel::fareStages($busId)]);

    case 'fare':
        $busId = (int)($_GET['bus_id'] ?? 0);
        $fromId = (int)($_GET['from_stage'] ?? 0);
        $toId = (int)($_GET['to_stage'] ?? 0);
        $calc = BusModel::calculateFare($busId, $fromId, $toId);
        if (!$calc) {
            json_response(['ok' => false, 'error' => 'Invalid fare stage pair.'], 422);
        }
        json_response(['ok' => true, 'data' => $calc]);

    case 'seats':
        $busId = (int)($_GET['bus_id'] ?? 0);
        $schedId = isset($_GET['schedule_id']) ? (int)$_GET['schedule_id'] : null;
        $date = trim($_GET['date'] ?? date('Y-m-d'));
        json_response(['ok' => true, 'data' => BusModel::busSeatsWithStatus($busId, $schedId ?: null, $date)]);

    default:
        json_response(['ok' => false, 'error' => 'Unknown action'], 400);
}
