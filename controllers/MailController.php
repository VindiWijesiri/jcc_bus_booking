<?php
/**
 * JCC.LK - SMTP & Multipart Email Controller
 * Uses PHPMailer if installed via Composer, otherwise falls back cleanly to PHP mail()
 * with full RFC MIME multipart/mixed support for PDF/HTML attachments.
 */

declare(strict_types=1);

class MailController
{
    public const DEFAULT_ADMIN_EMAILS = 'info@jcc.lk, jayathissapvt@gmail.com';

    /**
     * Returns validated admin notification recipient list.
     */
    public static function getAdminRecipients(): array
    {
        $raw = trim(get_setting('admin_notify_emails', self::DEFAULT_ADMIN_EMAILS));
        if ($raw === '') {
            $raw = self::DEFAULT_ADMIN_EMAILS;
        }
        $parts = preg_split('/[\s,;]+/', $raw) ?: [];
        $emails = [];
        foreach ($parts as $p) {
            $p = trim($p);
            if ($p !== '' && valid_email($p)) {
                $emails[strtolower($p)] = $p;
            }
        }
        if (!$emails) {
            $emails = ['info@jcc.lk' => 'info@jcc.lk', 'jayathissapvt@gmail.com' => 'jayathissapvt@gmail.com'];
        }
        return array_values($emails);
    }

    /**
     * Sends an email (with optional string attachments) to ALL configured admin emails.
     */
    public static function sendToAdmins(
        string $subject,
        string $htmlBody,
        ?array $attachments = null,
        ?string $replyTo = null
    ): array {
        $recipients = self::getAdminRecipients();
        $results = [];
        foreach ($recipients as $to) {
            $ok = self::send($to, $subject, $htmlBody, 'info@jcc.lk', COMPANY_NAME, $replyTo, $attachments);
            $results[$to] = $ok;
        }
        return $results;
    }

    /**
     * Sends an HTML email (supports optional attachments: [['filename'=>'...','content'=>'...','mime'=>'application/pdf']]).
     */
    public static function send(
        string $to,
        string $subject,
        string $htmlBody,
        ?string $fromEmailOverride = null,
        ?string $fromNameOverride = null,
        ?string $replyTo = null,
        ?array $attachments = null
    ): bool {
        if (!valid_email($to)) {
            return false;
        }
        $fromEmail = ($fromEmailOverride && valid_email($fromEmailOverride))
            ? $fromEmailOverride
            : get_setting('smtp_from_email', 'info@jcc.lk');
        $fromName = $fromNameOverride ?: get_setting('smtp_from_name', COMPANY_NAME);
        $host = trim(get_setting('smtp_host', ''));

        if ($host !== '' && class_exists('\PHPMailer\PHPMailer\PHPMailer')) {
            try {
                $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
                $mail->isSMTP();
                $mail->Host       = $host;
                $mail->Port       = (int)get_setting('smtp_port', '587');
                $mail->SMTPAuth   = true;
                $mail->Username   = get_setting('smtp_username', '');
                $mail->Password   = get_setting('smtp_password', '');
                $enc = get_setting('smtp_encryption', 'tls');
                if ($enc === 'ssl') {
                    $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
                } elseif ($enc === 'tls') {
                    $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                }
                $mail->setFrom($fromEmail, $fromName);
                $mail->addAddress($to);
                if ($replyTo && valid_email($replyTo)) {
                    $mail->addReplyTo($replyTo);
                }
                $mail->isHTML(true);
                $mail->CharSet = 'UTF-8';
                $mail->Subject = $subject;
                $mail->Body    = $htmlBody;
                if (!empty($attachments)) {
                    foreach ($attachments as $att) {
                        if (!empty($att['filename']) && isset($att['content'])) {
                            $mail->addStringAttachment(
                                (string)$att['content'],
                                (string)$att['filename'],
                                'base64',
                                (string)($att['mime'] ?? 'application/octet-stream')
                            );
                        }
                    }
                }
                $mail->send();
                return true;
            } catch (Throwable $e) {
                error_log('SMTP error: ' . $e->getMessage());
                return false;
            }
        }

        $safeSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $baseHeaders = [
            'MIME-Version: 1.0',
            'From: ' . $fromName . ' <' . $fromEmail . '>',
        ];
        if ($replyTo && valid_email($replyTo)) {
            $baseHeaders[] = 'Reply-To: ' . $replyTo;
        }

        // Multipart/mixed when attachments are supplied
        if (!empty($attachments)) {
            $boundary = '==JCC_BOUNDARY_' . bin2hex(random_bytes(8));
            $baseHeaders[] = 'Content-Type: multipart/mixed; boundary="' . $boundary . '"';
            $body  = "--{$boundary}\r\n";
            $body .= "Content-Type: text/html; charset=UTF-8\r\n";
            $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
            $body .= chunk_split(base64_encode($htmlBody)) . "\r\n";
            foreach ($attachments as $att) {
                if (empty($att['filename']) || !isset($att['content'])) {
                    continue;
                }
                $fn = preg_replace('/[^A-Za-z0-9._-]/', '_', (string)$att['filename']);
                $mime = (string)($att['mime'] ?? 'application/octet-stream');
                $body .= "--{$boundary}\r\n";
                $body .= "Content-Type: {$mime}; name=\"{$fn}\"\r\n";
                $body .= "Content-Transfer-Encoding: base64\r\n";
                $body .= "Content-Disposition: attachment; filename=\"{$fn}\"\r\n\r\n";
                $body .= chunk_split(base64_encode((string)$att['content'])) . "\r\n";
            }
            $body .= "--{$boundary}--";
            return @mail($to, $safeSubject, $body, implode("\r\n", $baseHeaders));
        }

        $baseHeaders[] = 'Content-Type: text/html; charset=UTF-8';
        return @mail($to, $safeSubject, $htmlBody, implode("\r\n", $baseHeaders));
    }
}
