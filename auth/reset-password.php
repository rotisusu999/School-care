<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/function.php';

$pdo = school_care_pdo();
$baseUrl = rtrim((string) SCHOOL_CARE_BASE_URL, '/');
$loginUrl = SCHOOL_CARE_LOGIN_URL;
$logoUrl = $baseUrl . '/assets/image/school-care-logo.png';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

$tokenValue = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
    ? ($_POST['token'] ?? '')
    : ($_GET['token'] ?? '');
$token = is_string($tokenValue) ? trim($tokenValue) : '';
$errorMessage = '';
$tokenIsValid = false;

if (!preg_match('/\A[a-f0-9]{64}\z/', $token)) {
    $errorMessage = 'Tautan reset tidak valid atau sudah kedaluwarsa. Minta tautan reset yang baru.';
} else {
    try {
        $checkToken = $pdo->prepare(
            'SELECT pr.id
             FROM password_reset_challenges pr
             INNER JOIN users u ON u.id = pr.user_id
             WHERE pr.reset_token_hash = :token_hash
               AND pr.solved_at IS NOT NULL
               AND pr.used_at IS NULL
               AND pr.reset_expires_at > NOW()
               AND u.is_active = 1
               AND u.deleted_at IS NULL
             LIMIT 1'
        );
        $checkToken->execute([':token_hash' => hash('sha256', $token)]);
        $tokenIsValid = (bool) $checkToken->fetchColumn();

        if (!$tokenIsValid) {
            $errorMessage = 'Tautan reset tidak valid, sudah digunakan, atau telah kedaluwarsa. Minta tautan reset yang baru.';
        }
    } catch (Throwable $exception) {
        error_log('[School Care Reset Password] Token lookup failed: ' . $exception->getMessage());
        $errorMessage = 'Layanan reset password belum siap. Periksa migration database.';
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $tokenIsValid) {
    $csrfValue = $_POST['csrf_token'] ?? '';
    $newPasswordValue = $_POST['new_password'] ?? '';
    $confirmPasswordValue = $_POST['confirm_password'] ?? '';
    $newPassword = is_string($newPasswordValue) ? $newPasswordValue : '';
    $confirmPassword = is_string($confirmPasswordValue) ? $confirmPasswordValue : '';

    if (!is_string($csrfValue) || !verify_csrf_token($csrfValue)) {
        $errorMessage = 'Sesi formulir tidak valid. Muat ulang tautan reset dan coba kembali.';
    } elseif (strlen($newPassword) < 10 || strlen($newPassword) > 72) {
        $errorMessage = 'Password baru harus terdiri dari 10 sampai 72 byte.';
    } elseif ($newPassword !== $confirmPassword) {
        $errorMessage = 'Konfirmasi password tidak sama.';
    } else {
        try {
            $tokenHash = hash('sha256', $token);
            $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
            if (!is_string($passwordHash) || $passwordHash === '') {
                throw new RuntimeException('Gagal membuat hash password.');
            }

            $pdo->beginTransaction();
            $lockedToken = $pdo->prepare(
                'SELECT pr.id, pr.user_id
                 FROM password_reset_challenges pr
                 INNER JOIN users u ON u.id = pr.user_id
                 WHERE pr.reset_token_hash = :token_hash
                   AND pr.solved_at IS NOT NULL
                   AND pr.used_at IS NULL
                   AND pr.reset_expires_at > NOW()
                   AND u.is_active = 1
                   AND u.deleted_at IS NULL
                 LIMIT 1
                 FOR UPDATE'
            );
            $lockedToken->execute([':token_hash' => $tokenHash]);
            $resetRecord = $lockedToken->fetch(PDO::FETCH_ASSOC);

            if (!is_array($resetRecord)) {
                throw new RuntimeException('Token reset tidak lagi valid.');
            }

            $updatePassword = $pdo->prepare(
                'UPDATE users
                 SET password = :password,
                     session_version = session_version + 1
                 WHERE id = :user_id
                   AND is_active = 1
                   AND deleted_at IS NULL'
            );
            $updatePassword->execute([
                ':password' => $passwordHash,
                ':user_id' => (int) $resetRecord['user_id'],
            ]);

            if ($updatePassword->rowCount() !== 1) {
                throw new RuntimeException('Akun tidak dapat diperbarui.');
            }

            // Invalidate all outstanding challenges and tokens for this user.
            $consumeChallenges = $pdo->prepare(
                'UPDATE password_reset_challenges
                 SET used_at = NOW()
                 WHERE user_id = :user_id AND used_at IS NULL'
            );
            $consumeChallenges->execute([':user_id' => (int) $resetRecord['user_id']]);

            $pdo->commit();
            header('Location: ' . $loginUrl . '?password_reset=1', true, 303);
            exit;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[School Care Reset Password] Password update failed: ' . $exception->getMessage());
            $errorMessage = 'Password belum berhasil diperbarui. Tautan mungkin sudah digunakan atau kedaluwarsa. Minta tautan baru.';
        }
    }
}

$csrfToken = generate_csrf_token();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#F4F7F9">
    <meta name="color-scheme" content="light dark">
    <title>Reset Password | School Care</title>
    <script src="<?= e($baseUrl) ?>/assets/js/tampilan.js?v=3.1.0"></script>
    <link rel="stylesheet" href="<?= e($baseUrl) ?>/assets/css/tampilan.css?v=3.1.0">
    <link rel="stylesheet" href="<?= e($baseUrl) ?>/assets/css/auth.css?v=3.1.0">
    <link rel="stylesheet" href="<?= e($baseUrl) ?>/assets/css/password-reset.css?v=1.0.0">
</head>
<body class="auth-page auth-login-page auth-recovery-page">
<header class="site-header">
    <a class="header-brand" href="<?= e($loginUrl) ?>" aria-label="School Care">
        <img src="<?= e($logoUrl) ?>" alt="School Care" class="header-logo" width="230" height="70">
    </a>
    <nav class="header-nav" aria-label="Navigasi utama"><a href="<?= e($loginUrl) ?>">Beranda</a></nav>
    <div class="header-actions">
        <div class="theme-switch" role="group" aria-label="Mode tampilan">
            <button type="button" class="theme-option" data-sc-theme-option="light" aria-label="Light mode" aria-pressed="true">☀</button>
            <button type="button" class="theme-option" data-sc-theme-option="dark" aria-label="Dark mode" aria-pressed="false">☾</button>
        </div>
    </div>
</header>
<main class="auth-container">
    <section class="brand-section" aria-label="Informasi School Care">
        <div class="brand-content">
            <p class="brand-wordmark" aria-hidden="true">School<span>Care</span></p>
            <p class="brand-kicker">SCHOOL IT SUPPORT &amp; HELPDESK</p>
            <span class="brand-rule" aria-hidden="true"></span>
            <h2 class="brand-title">Satu langkah lagi menuju <span>akun Anda.</span></h2>
            <p class="brand-description">Gunakan password baru yang kuat dan tidak digunakan pada akun lain.</p>
        </div>
        <div class="brand-footer">
            <img class="footer-seal" src="<?= e($logoUrl) ?>" alt="" width="54" height="54">
            <span>SMKN 1 Depok</span>
            <span>&copy; <?= date('Y') ?> School Care</span>
        </div>
    </section>
    <section class="login-section" aria-label="Form password baru">
        <div class="login-card">
            <div class="login-heading">
                <p class="eyebrow">KEAMANAN AKUN</p>
                <h1>Password Baru</h1>
                <p class="subtitle">Buat password baru untuk melanjutkan ke School Care.</p>
            </div>

            <?php if ($errorMessage !== ''): ?>
                <div class="alert alert-error" role="alert"><?= e($errorMessage) ?></div>
            <?php endif; ?>

            <?php if ($tokenIsValid): ?>
                <form method="post" action="<?= e($baseUrl) ?>/auth/reset-password.php" class="login-form">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="token" value="<?= e($token) ?>">
                    <div class="form-group">
                        <label for="new_password">Password Baru</label>
                        <div class="input-wrapper">
                            <input type="password" id="new_password" name="new_password" placeholder="Minimal 10 karakter" autocomplete="new-password" minlength="10" maxlength="72" required>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="confirm_password">Konfirmasi Password</label>
                        <div class="input-wrapper">
                            <input type="password" id="confirm_password" name="confirm_password" placeholder="Ulangi password baru" autocomplete="new-password" minlength="10" maxlength="72" required>
                        </div>
                    </div>
                    <p class="reset-help">Gunakan minimal 10 karakter. Password lama dan seluruh sesi aktif akan dibatalkan setelah perubahan berhasil.</p>
                    <button type="submit" class="login-button"><span>Simpan Password Baru</span></button>
                </form>
            <?php else: ?>
                <p class="reset-help">Untuk keamanan, tautan yang sudah kedaluwarsa atau digunakan tidak dapat dipakai kembali.</p>
                <a class="login-button reset-button-link" href="<?= e($baseUrl) ?>/auth/forgot-password.php">Mulai Pemulihan Lagi</a>
            <?php endif; ?>

            <p class="register-link"><a href="<?= e($loginUrl) ?>">Kembali ke Login</a></p>
            <p class="login-footer">School Care tidak pernah meminta password Anda melalui email.</p>
        </div>
    </section>
</main>
</body>
</html>
