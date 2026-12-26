<?php
/**
 * JCC.LK - E-Ticket QR Verification URL Helper
 * Tickets render a real scannable QR code via qrcode-generator JS on the client
 * and validate against this token on ticket.php?token=...
 */

declare(strict_types=1);

class QrController
{
    public static function verificationUrl(string $qrToken): string
    {
        return rtrim(BASE_URL, '/') . '/ticket.php?token=' . urlencode($qrToken);
    }
}
