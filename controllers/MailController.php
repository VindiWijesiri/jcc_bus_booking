<?php
/**
 * JCC.LK - SMTP Email Controller
 * Uses PHPMailer if installed via Composer, otherwise falls back cleanly to PHP mail().
 */

declare(strict_types=1);

class MailController
{
    public static function send(
        string $to,
        string $subject,
        string $htmlBody,
        ?string $fromEmailOverride = null,
        ?string $fromNameOverride = null,
        ?string $replyTo = null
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
                $mail->send();
                return true;
            } catch (Throwable $e) {
                error_log('SMTP error: ' . $e->getMessage());
                return false;
            }
        }

        // Standard hosting fallback (works on Bluehost/cPanel mail servers)
        $headers = [
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . $fromName . ' <' . $fromEmail . '>',
        ];
        if ($replyTo && valid_email($replyTo)) {
            $headers[] = 'Reply-To: ' . $replyTo;
        }
        return @mail($to, $subject, $htmlBody, implode("\r\n", $headers));
    }
}
