<?php
declare(strict_types=1);

/**
 * Deliver a reset link through SMTP, or write it to the local Apache error
 * log during local development. The link is never rendered in the browser.
 *
 * @return 'sent'|'development_logged'
 */
function school_care_send_password_reset_link(
    string $recipientEmail,
    string $recipientName,
    string $resetUrl
): string {
    $config = require __DIR__ . '/../config/mail.php';
    $smtp = $config['smtp'] ?? [];

    $smtpEnabled = ($smtp['enabled'] ?? false) === true;
    $smtpReady = $smtpEnabled
        && trim((string) ($smtp['host'] ?? '')) !== ''
        && trim((string) ($smtp['username'] ?? '')) !== ''
        && trim((string) ($smtp['password'] ?? '')) !== ''
        && trim((string) ($smtp['from_email'] ?? '')) !== '';

    if ($smtpReady) {
        $autoloadFile = __DIR__ . '/../vendor/autoload.php';
        if (!is_file($autoloadFile)) {
            throw new RuntimeException(
                'PHPMailer belum terpasang. Jalankan: composer require phpmailer/phpmailer'
            );
        }

        require_once $autoloadFile;

        if (!class_exists(\PHPMailer\PHPMailer\PHPMailer::class)) {
            throw new RuntimeException('Autoload PHPMailer tidak ditemukan.');
        }

        $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = (string) $smtp['host'];
        $mail->SMTPAuth = true;
        $mail->Username = (string) $smtp['username'];
        $mail->Password = (string) $smtp['password'];
        $mail->Port = (int) ($smtp['port'] ?? 587);
        $mail->Timeout = 12;
        $mail->CharSet = 'UTF-8';

        $encryption = strtolower((string) ($smtp['encryption'] ?? 'tls'));
        if ($encryption === 'ssl') {
            $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        } else {
            $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        }

        $mail->setFrom(
            (string) $smtp['from_email'],
            (string) ($smtp['from_name'] ?? 'School Care')
        );
        $mail->addAddress($recipientEmail, $recipientName);
        $mail->isHTML(true);
        $mail->Subject = 'Reset Password Akun School Care';

        $safeName = htmlspecialchars($recipientName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeUrl = htmlspecialchars($resetUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $mail->Body = <<<HTML
<!doctype html>
<html lang="id">
<head><meta charset="UTF-8"></head>
<body style="margin:0;padding:28px;background:#f4f7f9;font-family:Arial,sans-serif;color:#17324d">
  <div style="max-width:560px;margin:0 auto;padding:32px;background:#fff;border:1px solid #dce7ee;border-radius:14px">
    <p style="margin:0 0 8px;color:#078f98;font-size:13px;font-weight:bold;letter-spacing:1px">SCHOOL CARE</p>
    <h1 style="margin:0 0 18px;font-size:25px">Reset password</h1>
    <p>Halo {$safeName},</p>
    <p>Kami menerima permintaan untuk mengatur ulang password akun School Care Anda.</p>
    <p style="margin:26px 0"><a href="{$safeUrl}" style="display:inline-block;padding:13px 22px;border-radius:8px;background:#079ca7;color:#fff;text-decoration:none;font-weight:bold">Buat Password Baru</a></p>
    <p>Tautan ini hanya dapat digunakan satu kali dan berlaku selama 15 menit.</p>
    <p>Jika Anda tidak meminta reset password, abaikan email ini.</p>
    <p style="margin-top:28px;color:#718096;font-size:12px">Pesan otomatis dari School Care. Jangan membalas email ini.</p>
  </div>
</body>
</html>
HTML;
        $mail->AltBody = "Halo {$recipientName}, gunakan tautan berikut untuk mengatur ulang password School Care (berlaku 15 menit): {$resetUrl}. Jika bukan Anda yang meminta, abaikan email ini.";
        $mail->send();

        return 'sent';
    }

    $environment = strtolower((string) ($config['environment'] ?? 'production'));
    $remoteAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $isLocalRequest = in_array($remoteAddress, ['127.0.0.1', '::1'], true);

    if ($environment === 'development' && $isLocalRequest) {
        // Only the local server log receives the secret reset URL.
        error_log('[SchoolCare DEV PASSWORD RESET] ' . $resetUrl);
        return 'development_logged';
    }

    throw new RuntimeException('SMTP belum dikonfigurasi untuk pengiriman email.');
}
