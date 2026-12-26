<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_login();
require_csrf();

$input = json_decode(file_get_contents('php://input') ?: '{}', true);
$type = $input['type'] ?? '';
$ids = $input['ids'] ?? [];

if (!is_array($ids) || !$ids) {
    json_response(['ok' => false, 'error' => 'No items provided.'], 422);
}

$pdo = db();
if ($type === 'route_stops') {
    require_permission('buses.manage');
    $routeId = (int)($input['route_id'] ?? 0);
    $stmt = $pdo->prepare('UPDATE route_stops SET stop_order = ? WHERE id = ? AND route_id = ?');
    $order = 1;
    foreach ($ids as $id) {
        $stmt->execute([$order++, (int)$id, $routeId]);
    }
    audit_log('reorder_stops', 'routes', $routeId, null, ['ids' => $ids]);
    json_response(['ok' => true]);
} elseif ($type === 'faqs') {
    require_permission('website.manage');
    $stmt = $pdo->prepare('UPDATE faqs SET sort_order = ? WHERE id = ?');
    $order = 1;
    foreach ($ids as $id) {
        $stmt->execute([$order++, (int)$id]);
    }
    audit_log('reorder_faqs', 'website', null, null, ['ids' => $ids]);
    json_response(['ok' => true]);
}

json_response(['ok' => false, 'error' => 'Invalid reorder type.'], 400);
