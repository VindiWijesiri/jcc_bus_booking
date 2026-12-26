<?php
/**
 * JCC.LK - DirectPay Server-to-Server Callback Endpoint (_responseUrl)
 * Receives JSON POST from DirectPay Sri Lanka, verifies signature, logs raw payload,
 * marks booking Paid/Confirmed idempotently, and triggers Text.lk confirmation SMS!
 */
require_once dirname(__DIR__) . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'POST required'], 405);
}

$raw = file_get_contents('php://input') ?: '';
$data = json_decode($raw, true);
if (!is_array($data)) {
    DirectPayController::logCallback('invalid_json', null, null, false, 'INVALID', $raw);
    json_response(['ok' => false, 'error' => 'Invalid JSON payload'], 400);
}

$orderId = trim((string)($data['orderId'] ?? $data['merchantReference'] ?? $data['refCode'] ?? ''));
$txId    = trim((string)($data['trnId'] ?? $data['transactionId'] ?? ''));
$status  = strtoupper(trim((string)($data['status'] ?? '')));

$sigValid = DirectPayController::verifyCallbackSignature($data);
DirectPayController::logCallback('callback', $orderId ?: null, $txId ?: null, $sigValid, $status ?: null, $raw);

if (!$sigValid) {
    json_response(['ok' => false, 'error' => 'Invalid signature'], 403);
}

if ($orderId === '') {
    json_response(['ok' => false, 'error' => 'Missing orderId / booking reference'], 422);
}

if (in_array($status, ['SUCCESS', 'PAID', 'COMPLETED'], true)) {
    $ok = DirectPayController::markBookingPaid($orderId, $txId !== '' ? $txId : 'DP-VERIFIED', $raw);
    if (!$ok) {
        json_response(['ok' => false, 'error' => 'Booking not found'], 404);
    }
    json_response(['ok' => true, 'status' => 200, 'message' => 'Booking confirmed & SMS dispatched']);
}

// Mark failed if explicitly declined
if (in_array($status, ['FAILED', 'DECLINED', 'CANCELLED'], true)) {
    $st = db()->prepare('SELECT id FROM bookings WHERE booking_ref = ? LIMIT 1');
    $st->execute([$orderId]);
    $bkId = (int)$st->fetchColumn();
    if ($bkId > 0) {
        db()->prepare("UPDATE bookings SET payment_status='failed' WHERE id=? AND payment_status='pending'")->execute([$bkId]);
        db()->prepare("UPDATE payments SET status='failed', gateway_tx_id=?, gateway_payload=? WHERE booking_id=? AND status='pending'")
            ->execute([$txId ?: null, substr($raw, 0, 4000), $bkId]);
    }
    json_response(['ok' => true, 'message' => 'Payment failure recorded']);
}

json_response(['ok' => true, 'message' => 'Callback logged']);
