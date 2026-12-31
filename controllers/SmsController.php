<?php
/**
 * JCC.LK - Text.lk SMS API v3 Controller
 * Endpoint: POST https://app.text.lk/api/v3/sms/send
 * Auth: Authorization: Bearer <API_TOKEN>
 */

declare(strict_types=1);

class SmsController
{
    /**
     * Normalize Sri Lankan phone number to 947XXXXXXXX format required by Text.lk.
     */
    public static function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone);
        if (str_starts_with($digits, '0') && strlen($digits) === 10) {
            return '94' . substr($digits, 1);
        }
        if (str_starts_with($digits, '7') && strlen($digits) === 9) {
            return '94' . $digits;
        }
        return $digits;
    }

    /**
     * Send plain SMS via Text.lk API v3 and log result in sms_logs table.
     */
    public static function send(string $recipient, string $message, string $triggerEvent = 'manual', ?int $bookingId = null): array
    {
        $enabled = get_setting('sms_enabled', '0') === '1';
        $apiUrl = trim(get_setting('sms_api_url', 'https://app.text.lk/api/v3/sms/send'));
        $token = trim(get_setting('sms_api_token', ''));
        $senderId = trim(get_setting('sms_sender_id', 'JCCExpress'));
        $normalized = self::normalizePhone($recipient);

        if (!$enabled && $triggerEvent !== 'test') {
            self::log($bookingId, $normalized ?: $recipient, $senderId, $triggerEvent, $message, null, 'skipped', null, 'SMS sending disabled in Settings');
            return ['ok' => false, 'status' => 'skipped', 'error' => 'SMS sending is disabled in Settings.'];
        }
        if ($token === '') {
            self::log($bookingId, $normalized ?: $recipient, $senderId, $triggerEvent, $message, null, 'failed', null, 'Text.lk API token is not configured');
            return ['ok' => false, 'status' => 'failed', 'error' => 'Text.lk API Token is missing. Configure it in Admin → DirectPay & SMS Config.'];
        }
        if (strlen($normalized) < 11) {
            self::log($bookingId, $recipient, $senderId, $triggerEvent, $message, null, 'failed', null, 'Invalid recipient phone number');
            return ['ok' => false, 'status' => 'failed', 'error' => 'Invalid recipient phone number.'];
        }
        if (!function_exists('curl_init')) {
            self::log($bookingId, $normalized, $senderId, $triggerEvent, $message, null, 'failed', null, 'PHP cURL extension is not enabled');
            return ['ok' => false, 'status' => 'failed', 'error' => 'PHP cURL extension is not enabled on this server.'];
        }

        $payload = json_encode([
            'recipient' => $normalized,
            'sender_id' => substr($senderId, 0, 11),
            'type'      => 'plain',
            'message'   => $message,
        ], JSON_UNESCAPED_UNICODE);

        $ch = curl_init($apiUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $token,
                'Content-Type: application/json',
                'Accept: application/json',
            ],
        ]);
        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($curlErr !== '') {
            self::log($bookingId, $normalized, $senderId, $triggerEvent, $message, $httpCode, 'failed', null, $curlErr);
            return ['ok' => false, 'status' => 'failed', 'error' => 'cURL error: ' . $curlErr];
        }

        $decoded = json_decode((string)$response, true);
        $apiOk = ($httpCode >= 200 && $httpCode < 300) && (($decoded['status'] ?? '') === 'success' || isset($decoded['data']));

        self::log(
            $bookingId,
            $normalized,
            $senderId,
            $triggerEvent,
            $message,
            $httpCode,
            $apiOk ? 'sent' : 'failed',
            substr((string)$response, 0, 2000),
            $apiOk ? null : ($decoded['message'] ?? 'HTTP ' . $httpCode)
        );

        return [
            'ok'        => $apiOk,
            'status'    => $apiOk ? 'sent' : 'failed',
            'http_code' => $httpCode,
            'response'  => $decoded ?: $response,
            'error'     => $apiOk ? null : ($decoded['message'] ?? 'Text.lk returned HTTP ' . $httpCode),
        ];
    }

    /**
     * Render booking template and send SMS automatically for a booking.
     */
    public static function sendBookingSms(int $bookingId, string $type = 'pending'): array
    {
        $stmt = db()->prepare(
            'SELECT bk.*, b.service_name, b.registration_no, b.bus_code,
                    GROUP_CONCAT(bs.seat_number ORDER BY CAST(bs.seat_number AS UNSIGNED) SEPARATOR ", ") AS seat_list
             FROM bookings bk
             INNER JOIN buses b ON b.id = bk.bus_id
             LEFT JOIN booking_seats bs ON bs.booking_id = bk.id
             WHERE bk.id = ?
             GROUP BY bk.id LIMIT 1'
        );
        $stmt->execute([$bookingId]);
        $bk = $stmt->fetch();
        if (!$bk) {
            return ['ok' => false, 'error' => 'Booking not found'];
        }

        $tplKey = ($type === 'confirmed') ? 'sms_tpl_confirmed' : 'sms_tpl_pending';
        $defaultTpl = ($type === 'confirmed')
            ? 'Dear {name}, your booking {ref} on {bus} ({reg}) is CONFIRMED & PAID (LKR {total}). Date: {date} {time}, {from} to {to}, Seats: {seats}. E-Ticket: {ticket_url}'
            : 'Dear {name}, your booking {ref} on {bus} ({reg}) for {date} {time} ({from} to {to}, Seats: {seats}) is RESERVED (Cash Pending: LKR {total}). Ticket: {ticket_url}';

        $tpl = get_setting($tplKey, $defaultTpl);
        $message = strtr($tpl, [
            '{name}'       => $bk['contact_name'],
            '{ref}'        => $bk['booking_ref'],
            '{bus}'        => normalize_bus_labels($bk)['service_name'] ?? bus_short_reg($bk['registration_no'] ?? '', $bk['bus_code'] ?? ''),
            '{reg}'        => $bk['registration_no'],
            '{date}'       => $bk['travel_date'],
            '{time}'       => format_time($bk['departure_time']),
            '{from}'       => $bk['boarding_stop'],
            '{to}'         => $bk['destination_stop'],
            '{seats}'      => $bk['seat_list'] ?: '-',
            '{total}'      => format_money($bk['total_fare']),
            '{ticket_url}' => QrController::verificationUrl($bk['qr_token']),
        ]);

        return self::send((string)$bk['contact_phone'], $message, 'booking_' . $type, $bookingId);
    }

    private static function log(?int $bookingId, string $recipient, string $senderId, string $event, string $message, ?int $httpCode, string $status, ?string $response, ?string $error): void
    {
        try {
            db()->prepare(
                'INSERT INTO sms_logs (booking_id, recipient, sender_id, trigger_event, message, http_code, status, api_response, error_message, sent_by)
                 VALUES (?,?,?,?,?,?,?,?,?,?)'
            )->execute([
                $bookingId,
                $recipient,
                $senderId,
                $event,
                $message,
                $httpCode,
                $status,
                $response,
                $error,
                current_user()['id'] ?? null,
            ]);
        } catch (Throwable $e) {
            error_log('SMS log write failed: ' . $e->getMessage());
        }
    }
}
