<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_permission('dashboard.view');

$filters = [
    'range'      => $_GET['range'] ?? 'month',
    'start_date' => $_GET['start_date'] ?? null,
    'end_date'   => $_GET['end_date'] ?? null,
    'bus_id'     => $_GET['bus_id'] ?? null,
    'route_id'   => $_GET['route_id'] ?? null,
    'real_only'  => !empty($_GET['real_only']),
];

json_response([
    'ok'      => true,
    'summary' => FinanceModel::getDashboardSummary($filters),
    'charts'  => FinanceModel::getChartData($filters),
]);
