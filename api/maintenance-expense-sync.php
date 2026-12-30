<?php
/**
 * JCC.LK - Offline-First Non-Operating / Maintenance Expense Sync API
 * Supports multipart uploads OR JSON with base64-encoded compressed images.
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';

if (!is_logged_in()) {
    json_response(['ok' => false, 'error' => 'Session expired. Please sign in again.'], 401);
}
if (!has_permission('maintenance.manage') && !has_permission('finance.manage') && !has_permission('conductor.portal') && !is_super_admin()) {
    json_response(['ok' => false, 'error' => 'Access denied.'], 403);
}

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
$payload = $_POST;
if (str_contains($contentType, 'application/json')) {
    $raw = file_get_contents('php://input');
    $decoded = json_decode($raw ?: '{}', true);
    if (is_array($decoded)) {
        $payload = $decoded;
    }
}

$action = (string)($payload['action'] ?? $_GET['action'] ?? 'sync');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $action !== 'status') {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $payload['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!verify_csrf(is_string($csrf) ? $csrf : '')) {
        json_response(['ok' => false, 'error' => 'Security token expired. Refresh the page and retry sync.'], 419);
    }
}

$me = current_user() ?: [];

try {
    switch ($action) {
        case 'sync':
            $res = MaintenanceExpenseModel::syncExpense($payload, $me);
            json_response($res, 200);

        case 'status':
            $idsParam = (string)($_GET['client_tx_ids'] ?? ($payload['client_tx_ids'] ?? ''));
            $ids = array_filter(array_map('trim', explode(',', $idsParam)));
            $map = [];
            if ($ids) {
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $stmt = db()->prepare("SELECT client_tx_id, expense_ref, sync_status FROM maintenance_expenses WHERE client_tx_id IN ($placeholders)");
                $stmt->execute(array_values($ids));
                foreach ($stmt->fetchAll() as $r) {
                    $map[$r['client_tx_id']] = $r;
                }
            }
            json_response(['ok' => true, 'statuses' => $map]);

        case 'update_cheque_status':
            if (!has_permission('finance.manage') && !has_permission('maintenance.manage') && !is_super_admin()) {
                json_response(['ok' => false, 'error' => 'Not authorised to update cheque status.'], 403);
            }
            $res = MaintenanceExpenseModel::updateChequeStatus(
                (int)($payload['cheque_id'] ?? 0),
                strtolower(trim((string)($payload['cheque_status'] ?? 'issued'))),
                !empty($payload['bank_account_id']) ? (int)$payload['bank_account_id'] : null,
                $me
            );
            json_response($res);

        case 'settle_payable':
            if (!has_permission('finance.manage') && !is_super_admin()) {
                json_response(['ok' => false, 'error' => 'Only Finance/Admin can settle supplier payables.'], 403);
            }
            $res = MaintenanceExpenseModel::recordPayablePayment(
                (int)($payload['payable_id'] ?? 0),
                parse_money($payload['pay_amount'] ?? 0),
                in_array($payload['pay_method'] ?? 'cash', ['cash', 'bank'], true) ? $payload['pay_method'] : 'cash',
                !empty($payload['bank_account_id']) ? (int)$payload['bank_account_id'] : null,
                preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($payload['pay_date'] ?? '')) ? $payload['pay_date'] : date('Y-m-d'),
                $me
            );
            json_response($res);

        case 'audit_history':
            $recId = (string)(int)($payload['id'] ?? $_GET['id'] ?? 0);
            $stmt = db()->prepare("SELECT action, user_name, new_value, ip_address, created_at FROM audit_logs WHERE module = 'maintenance_expenses' AND record_id = ? ORDER BY id DESC LIMIT 30");
            $stmt->execute([$recId]);
            json_response(['ok' => true, 'logs' => $stmt->fetchAll()]);

        default:
            json_response(['ok' => false, 'error' => 'Unknown action.'], 400);
    }
} catch (Throwable $e) {
    json_response(['ok' => false, 'error' => $e->getMessage()], 422);
}
