<?php
/**
 * JCC.LK - DirectPay Sri Lanka Card Payment Gateway Controller
 * Reads credentials dynamically from MySQL `settings` table (configured in Admin Dashboard).
 * Never marks a booking Paid without verified server-to-server callback confirmation!
 */

declare(strict_types=1);

class DirectPayController
{
    public static function config(): array
    {
        $mode = get_setting('directpay_mode', 'disabled');
        $isLive = ($mode === 'live');
        return [
            'mode'        => $mode,
            'enabled'     => in_array($mode, ['sandbox', 'live'], true),
            'merchant_id' => trim(get_setting('directpay_merchant_id', '')),
            'api_key'     => trim(get_setting('directpay_api_key', '')),
            'secret_key'  => trim(get_setting('directpay_secret_key', '')),
            'currency'    => get_setting('directpay_currency', 'LKR'),
            'api_base'    => rtrim(get_setting($isLive ? 'directpay_live_url' : 'directpay_sandbox_url', $isLive ? 'https://pay.directpay.lk/v1/mpg/api/external' : 'https://dev.directpay.lk/v1/mpg/api/external'), '/'),
            'sdk_url'     => trim(get_setting($isLive ? 'directpay_live_sdk' : 'directpay_sandbox_sdk', $isLive ? 'https://cdn.directpay.lk/v1/directpayCardPayment.js' : 'https://cdn.directpay.lk/dev/v1/directpayCardPayment.js')),
        ];
    }

    public static function isAvailable(): bool
    {
        $cfg = self::config();
        return $cfg['enabled'] && $cfg['merchant_id'] !== '' && $cfg['api_key'] !== '';
    }

    public static function callbackUrl(): string
    {
        return rtrim(BASE_URL, '/') . '/api/directpay-callback.php';
    }

    /**
     * Generate checkout payload and HMAC-SHA256 signature for DirectPay Card Payment SDK.
     */
    public static function buildCheckoutPayload(array $booking): array
    {
        $cfg = self::config();
        $amountFormatted = number_format((float)$booking['total_fare'], 2, '.', '');
        $orderId = (string)$booking['booking_ref'];
        $currency = $cfg['currency'] ?: 'LKR';

        $signString = $cfg['merchant_id'] . '|' . $orderId . '|' . $amountFormatted . '|' . $currency;
        $secret = $cfg['secret_key'] !== '' ? $cfg['secret_key'] : $cfg['api_key'];
        $signature = hash_hmac('sha256', $signString, $secret);

        $nameParts = preg_split('/\s+/', trim((string)$booking['contact_name']), 2);
        return [
            'merchantId'   => $cfg['merchant_id'],
            'apiKey'       => $cfg['api_key'],
            'amount'       => $amountFormatted,
            'currency'     => $currency,
            'orderId'      => $orderId,
            'type'         => 'ONE_TIME',
            'description'  => 'JCC Express Seat Booking ' . $orderId,
            'responseUrl'  => self::callbackUrl(),
            'returnUrl'    => rtrim(BASE_URL, '/') . '/ticket.php?token=' . urlencode((string)$booking['qr_token']),
            'firstName'    => $nameParts[0] ?? 'Passenger',
            'lastName'     => $nameParts[1] ?? 'Guest',
            'phone'        => (string)$booking['contact_phone'],
            'email'        => (string)($booking['contact_email'] ?: 'passenger@jcc.lk'),
            'signature'    => $signature,
            'mode'         => $cfg['mode'],
            'sdkUrl'       => $cfg['sdk_url'],
        ];
    }

    /**
     * Verify incoming DirectPay server callback signature safely.
     * Supports HMAC-SHA256 or SHA-256 signature formats matching merchant secret / API key.
     */
    public static function verifyCallbackSignature(array $data): bool
    {
        $cfg = self::config();
        $incoming = (string)($data['signature'] ?? $_SERVER['HTTP_SIGNATURE'] ?? '');
        if ($incoming === '') {
            return false;
        }
        $secret = $cfg['secret_key'] !== '' ? $cfg['secret_key'] : $cfg['api_key'];
        if ($secret === '') {
            return false;
        }

        $orderId = (string)($data['orderId'] ?? $data['merchantReference'] ?? '');
        $trnId   = (string)($data['trnId'] ?? $data['transactionId'] ?? '');
        $status  = (string)($data['status'] ?? '');

        $candidates = [
            hash_hmac('sha256', $orderId . '|' . $trnId . '|' . $status, $secret),
            hash('sha256', $orderId . $trnId . $status . $secret),
            hash_hmac('sha256', json_encode($data), $secret),
        ];

        foreach ($candidates as $expected) {
            if (hash_equals(strtolower($expected), strtolower($incoming))) {
                return true;
            }
        }
        return false;
    }

    /**
     * Log webhook/callback payload for audit & reconciliation.
     */
    public static function logCallback(string $eventType, ?string $bookingRef, ?string $txId, ?bool $sigValid, ?string $status, string $rawPayload): void
    {
        try {
            db()->prepare(
                'INSERT INTO payment_gateway_logs (gateway, booking_ref, transaction_id, event_type, signature_valid, status, payload, ip_address)
                 VALUES (?,?,?,?,?,?,?,?)'
            )->execute([
                'directpay',
                $bookingRef,
                $txId,
                $eventType,
                $sigValid === null ? null : ($sigValid ? 1 : 0),
                $status,
                substr($rawPayload, 0, 8000),
                $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
            ]);
        } catch (Throwable $e) {
            error_log('DirectPay log failed: ' . $e->getMessage());
        }
    }

    /**
     * Confirm a booking after verified DirectPay SUCCESS callback (idempotent!).
     */
    public static function markBookingPaid(string $bookingRef, string $txId, string $rawPayload): bool
    {
        $pdo = db();
        $stmt = $pdo->prepare('SELECT * FROM bookings WHERE booking_ref = ? LIMIT 1');
        $stmt->execute([$bookingRef]);
        $bk = $stmt->fetch();
        if (!$bk) {
            return false;
        }
        // Idempotent: already confirmed & paid
        if ($bk['payment_status'] === 'paid' && $bk['booking_status'] === 'confirmed') {
            return true;
        }

        $bkId = (int)$bk['id'];
        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE bookings SET booking_status='confirmed', payment_status='paid', lock_expires_at=NULL WHERE id=?")
                ->execute([$bkId]);
            $pdo->prepare("UPDATE booking_seats SET seat_status='confirmed', lock_expires_at=NULL WHERE booking_id=? AND seat_status IN ('locked','reserved')")
                ->execute([$bkId]);
            $pdo->prepare(
                "UPDATE payments SET gateway='directpay', gateway_tx_id=?, payment_method='card', status='paid', gateway_payload=?, paid_at=NOW(), verified_at=NOW()
                 WHERE booking_id=?"
            )->execute([$txId, substr($rawPayload, 0, 4000), $bkId]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        audit_log('directpay_verified_paid', 'bookings', $bkId, null, ['ref' => $bookingRef, 'tx_id' => $txId]);
        add_notification('success', 'Card Payment Confirmed: ' . $bookingRef, "DirectPay verified Tx #{$txId} for LKR " . format_money($bk['total_fare']), 'admin/bookings/index.php?search=' . urlencode($bookingRef));

        // Automatically send Text.lk confirmation SMS!
        SmsController::sendBookingSms($bkId, 'confirmed');
        return true;
    }
}
