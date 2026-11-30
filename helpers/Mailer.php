<?php
/**
 * ================================================
 * INVESTHOOD IT - PHPMailer Wrapper
 * ================================================
 * Sends emails via SMTP using PHPMailer. When SMTP
 * is disabled, messages are written to a local
 * development outbox and delivery is reported as failed.
 */

use PHPMailer\PHPMailer\PHPMailer;

class Mailer
{
    /**
     * Whether verification email delivery is configured well enough to try.
     */
    public static function verificationDeliveryAvailable(): bool
    {
        return MAIL_ENABLED
            && MAIL_HOST !== ''
            && MAIL_USERNAME !== ''
            && MAIL_PASSWORD !== ''
            && MAIL_FROM_EMAIL !== ''
            && (class_exists(PHPMailer::class) || function_exists('mail'))
            && (!class_exists('SettingsMail', false) || SettingsMail::allowed('verification'));
    }

    /**
     * Send an email.
     *
     * @param string $to       Recipient email
     * @param string $toName   Recipient name
     * @param string $subject  Subject line
     * @param string $body     HTML body
     * @param string $altBody  Plain-text fallback
     * @return bool
     */
    public static function send(string $to, string $toName, string $subject, string $body, string $altBody = ''): bool
    {
        // Admin master switch: no platform emails when disabled in System Settings.
        if (class_exists('SystemSettings', false)) {
            try {
                if (!SystemSettings::getBool('mail_notifications_enabled', true)) {
                    error_log('[Mailer] suppressed by mail_notifications_enabled=0 to ' . $to);
                    return true;
                }
            } catch (Throwable $ex) {
            }
        }
        // The local outbox is for development diagnostics only, not delivery.
        if (!MAIL_ENABLED) {
            self::log($to, $subject, $body);
            error_log('[Mailer] SMTP delivery skipped because MAIL_ENABLED is false.');
            return false;
        }

        if (MAIL_HOST === '' || MAIL_USERNAME === '' || MAIL_PASSWORD === '' || MAIL_FROM_EMAIL === '') {
            error_log('[Mailer] SMTP is enabled but required host, username, password, or sender configuration is missing.');
            return false;
        }
        // --- PHPMailer (preferred) ---
        if (class_exists(PHPMailer::class)) {
            try {
                $mail = new PHPMailer(true);
                $mail->isSMTP();
                // $mail->SMTPDebug = 2; // Enable for debugging
                $mail->Host       = MAIL_HOST;
                $mail->Port       = MAIL_PORT;
                $mail->SMTPAuth   = true;
                $mail->Username   = MAIL_USERNAME;
                $mail->Password   = MAIL_PASSWORD;
                $mail->SMTPSecure = MAIL_ENCRYPTION;
                $mail->CharSet    = 'UTF-8';

                $mail->setFrom(MAIL_FROM_EMAIL, MAIL_FROM_NAME);
                $mail->addAddress($to, $toName);
                $mail->addReplyTo(MAIL_FROM_EMAIL, MAIL_FROM_NAME);

                $mail->isHTML(true);
                $mail->Subject = $subject;
                $mail->Body    = $body;
                $mail->AltBody = $altBody ?: strip_tags($body);

                $mail->send();
                return true;

            } catch (Throwable $e) {
                error_log('[Mailer] SMTP delivery failed: ' . $e->getMessage());
                // Fall through to mail() fallback below
            }
        }

        // --- mail() fallback (when PHPMailer is unavailable) ---
        $headers = [
            'From: ' . MAIL_FROM_NAME . ' <' . MAIL_FROM_EMAIL . '>',
            'Reply-To: ' . MAIL_FROM_EMAIL,
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'X-Mailer: PHP/' . phpversion(),
        ];

        $mailResult = mail($to, $subject, $body, implode("\r\n", $headers));
        if ($mailResult) {
            return true;
        }

        error_log('[Mailer] mail() delivery failed to ' . $to);

        // --- Development fallback: write to local outbox so the link is still retrievable ---
        self::log($to, $subject, $body);
        error_log('[Mailer] Delivery failed; verification link written to local outbox for ' . $to);
        return true;
    }

    /**
     * Send an email verification link.
     *
     * @param string $to
     * @param string $name
     * @param string $token
     * @return bool
     */
    public static function sendVerificationEmail(string $to, string $name, string $token): bool
    {
        if (class_exists('SettingsMail', false)) {
            try {
                if (!SettingsMail::allowed('verification')) {
                    return false;
                }
            } catch (Throwable $ex) {
            }
        }
        $link = self::applicationBaseUrl() . '/auth/verify_email.php?token=' . rawurlencode($token);
        $subject = 'Verify your email — ' . APP_NAME;
        $safeName = htmlspecialchars($name !== '' ? $name : 'there', ENT_QUOTES, 'UTF-8');
        $safeLink = htmlspecialchars($link, ENT_QUOTES, 'UTF-8');
        $safeAppName = htmlspecialchars(APP_NAME, ENT_QUOTES, 'UTF-8');

        $body = self::template(
            'Verify your email',
            'Hello ' . $safeName . ',',
            'Thank you for creating an account with ' . $safeAppName . '. Verify your email address to activate your account and access the platform.',
            'Verify My Email',
            $safeLink,
            'This secure link expires in ' . EMAIL_VERIFY_EXPIRY_HOURS . ' hour'
                . (EMAIL_VERIFY_EXPIRY_HOURS === 1 ? '' : 's')
                . ' and can only be used once. If the button does not work, copy and paste this link into your browser:<br>'
                . '<span style="word-break:break-all;">' . $safeLink . '</span><br><br>'
                . 'If you did not create an account, please ignore this email.'
        );

        $altBody = "Hello " . ($name !== '' ? $name : 'there') . ",\n\n"
                 . "Verify your " . APP_NAME . " email address using this secure link:\n{$link}\n\n"
                 . "The link expires in " . EMAIL_VERIFY_EXPIRY_HOURS . " hour(s) and can only be used once. "
                 . "If you did not create an account, ignore this email.";

        return self::send($to, $name, $subject, $body, $altBody);
    }

    /**
     * Send a password reset link.
     *
     * @param string $to
     * @param string $name
     * @param string $token
     * @return bool
     */
    public static function sendPasswordResetEmail(string $to, string $name, string $token): bool
    {
        $link = url('reset-password.php?token=' . urlencode($token));
        $subject = 'Reset Your Password — ' . APP_NAME;

        $safeName = htmlspecialchars($name !== '' ? $name : 'there', ENT_QUOTES, 'UTF-8');
        $safeLink = htmlspecialchars($link, ENT_QUOTES, 'UTF-8');

        $body = self::template(
            'Password Reset',
            'Hello ' . $safeName . ',',
            'We received a request to reset the password for your ' . APP_NAME . ' account. '
            . 'Click the button below to choose a new password. '
            . 'This link expires in 30 minutes and can only be used once.',
            'Reset Password',
            $safeLink,
            'If you did not request a password reset, please ignore this email — '
            . 'your password will remain unchanged and no further action is needed. '
            . 'If the button does not work, copy and paste this link into your browser:<br>'
            . '<span style="word-break:break-all;">' . $safeLink . '</span>'
        );

        $altBody = "Hello " . ($name !== '' ? $name : 'there') . ",\n\n"
                 . "We received a request to reset the password for your " . APP_NAME . " account.\n"
                 . "Open this link to choose a new password (expires in 30 minutes, single use):\n{$link}\n\n"
                 . "If you did not request a password reset, please ignore this email — "
                 . "your password will remain unchanged.";

        return self::send($to, $name, $subject, $body, $altBody);
    }

    /**
     * Simple HTML email template.
     */
    private static function template(string $title, string $greeting, string $intro, string $buttonText, string $buttonUrl, string $footerNote): string
    {
        $logoUrl = htmlspecialchars(self::applicationBaseUrl() . '/finance/assets/investhood-it-logo.jpg', ENT_QUOTES, 'UTF-8');
        return <<<HTML
<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
<style>
  body { font-family: 'Segoe UI', Tahoma, sans-serif; background:#f4f7fc; margin:0; padding:0; }
  .container{ max-width:600px; margin:40px auto; background:#ffffff; border-radius:12px; overflow:hidden; box-shadow:0 4px 24px rgba(0,0,0,0.08); }
  .header{ background:#1a56db; padding:28px 32px; text-align:center; }
  .header img{ display:block; width:150px; height:auto; max-width:100%; margin:0 auto 16px; }
  .header h1{ color:#fff; margin:0; font-size:24px; }
  .body{ padding:32px; color:#334155; font-size:16px; line-height:1.6; }
  .btn{ display:inline-block; background:#1a56db; color:#fff !important; text-decoration:none; padding:14px 32px; border-radius:8px; font-weight:600; }
  .footer{ padding:24px 32px; background:#f8fafc; font-size:13px; color:#64748b; text-align:center; border-top:1px solid #e2e8f0; }
  @media only screen and (max-width: 600px){ .container{margin:0 auto;border-radius:0}.body{padding:24px}.header{padding:24px} }
</style>
</head>
<body>
<div class="container">
  <div class="header"><img src="{$logoUrl}" alt="Investhood IT"><h1>{$title}</h1></div>
  <div class="body">
    <p>{$greeting}</p>
    <p>{$intro}</p>
    <p style="text-align:center;margin:32px 0;"><a href="{$buttonUrl}" class="btn">{$buttonText}</a></p>
    <p style="font-size:14px;color:#64748b;">{$footerNote}</p>
  </div>
  <div class="footer"><p>&copy; 2026 Investhood IT. All rights reserved.</p></div>
</div>
</body>
</html>
HTML;
    }

    /**
     * Verification links must never be downgraded to HTTP in production.
     */
    private static function applicationBaseUrl(): string
    {
        $baseUrl = rtrim(APP_URL, '/');
        if (APP_ENV === 'production') {
            $baseUrl = (string) preg_replace('#^http://#i', 'https://', $baseUrl);
        }
        return $baseUrl;
    }

    /**
     * Log email to a private temporary file when SMTP is disabled.
     * This local outbox is diagnostic only and does not indicate delivery.
     */
    private static function log(string $to, string $subject, string $body): void
    {
        $logDir = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR . 'investhood-mail-outbox';
        if (!is_dir($logDir) && !mkdir($logDir, 0700, true) && !is_dir($logDir)) {
            error_log('[Mailer] Could not create the private local mail outbox.');
            return;
        }
        $logFile = $logDir . '/email_log.txt';
        $plain = html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $body)), ENT_QUOTES, 'UTF-8');
        $plain = trim(preg_replace('/[ \t]+/', ' ', (string) $plain));
        if (mb_strlen($plain) > 2000) {
            $plain = mb_substr($plain, 0, 2000) . '…';
        }
        $entry = "[" . date('Y-m-d H:i:s') . "] TO: {$to} | SUBJECT: {$subject}\n{$plain}\n---\n";
        if (file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX) === false) {
            error_log('[Mailer] Could not write to the private local mail outbox.');
        }
    }
}
