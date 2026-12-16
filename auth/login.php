<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/function.php';
require_once __DIR__ . '/../includes/management.php';

$pdo = school_care_pdo();
$loginUrl = SCHOOL_CARE_LOGIN_URL;
$dashboardUrl = SCHOOL_CARE_DASHBOARD_URL;
$baseUrl = SCHOOL_CARE_BASE_URL;

// Use a real asset from this project archive.
$logoUrl = $baseUrl . '/assets/image/school-care-logo.png';

// Authentication pages should not be cached by the browser or a proxy.
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

/*
|--------------------------------------------------------------------------
| REDIRECT AUTHENTICATED USERS
|--------------------------------------------------------------------------
*/

if (is_logged_in()) {
    check_session_timeout();
    session_write_close();
    header('Location: ' . $dashboardUrl, true, 303);
    exit;
}

/*
|--------------------------------------------------------------------------
| LOGIN STATE
|--------------------------------------------------------------------------
*/

$errorMessage = '';
$successMessage = '';
$identifier = '';
$password = '';

/*
|--------------------------------------------------------------------------
| QUERY STRING NOTIFICATIONS
|--------------------------------------------------------------------------
*/

if (($_GET['registered'] ?? '') === '1') {
    $successMessage = 'Pendaftaran berhasil. Silakan login.';
} elseif (($_GET['timeout'] ?? '') === '1') {
    $successMessage = 'Sesi Anda telah berakhir. Silakan login kembali.';
} elseif (($_GET['logged_out'] ?? '') === '1') {
    $successMessage = 'Anda berhasil keluar dari akun.';
} elseif (($_GET['password_reset'] ?? '') === '1') {
    $successMessage = 'Password berhasil diperbarui. Silakan login menggunakan password baru.';
} elseif (($_GET['session_invalid'] ?? '') === '1') {
    $successMessage = 'Sesi akun sudah tidak berlaku. Silakan login kembali.';
}

/*
|--------------------------------------------------------------------------
| LOGIN PROCESS
|--------------------------------------------------------------------------
*/

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $identifierValue = $_POST['identifier'] ?? '';
    $passwordValue = $_POST['password'] ?? '';
    $csrfValue = $_POST['csrf_token'] ?? '';

    $identifier = is_string($identifierValue)
        ? trim($identifierValue)
        : '';

    $password = is_string($passwordValue)
        ? $passwordValue
        : '';

    if (!is_string($csrfValue) || !verify_csrf_token($csrfValue)) {
        $errorMessage = 'Sesi formulir tidak valid. Silakan muat ulang halaman.';
    } elseif ($identifier === '' || $password === '') {
        $errorMessage = 'Username/email dan password wajib diisi.';
    } else {
        try {
            $normalizedIdentifier = function_exists('mb_strtolower')
                ? mb_strtolower($identifier, 'UTF-8')
                : strtolower($identifier);

            // Older database exports do not contain deleted_at. Detect the
            // column so both the old export and the updated local schema work.
            $usersHasDeletedAt = (int) $pdo->query("\n                SELECT COUNT(*)\n                FROM information_schema.COLUMNS\n                WHERE TABLE_SCHEMA = DATABASE()\n                  AND TABLE_NAME = 'users'\n                  AND COLUMN_NAME = 'deleted_at'\n            ")->fetchColumn() > 0;

            $deletedCondition = $usersHasDeletedAt
                ? ' AND u.deleted_at IS NULL'
                : '';

            $selectUserSql = "
                SELECT
                    u.id,
                    u.name,
                    u.username,
                    u.email,
                    u.password,
                    u.role,
                    u.is_active,
                    u.session_version
                FROM users u
                WHERE LOWER(u.%s) = :identifier
                {$deletedCondition}
                LIMIT 1
            ";

            // Check username first, then email. This avoids an OR query
            // accidentally selecting another account when one person's
            // username equals a different account's email address.
            $stmt = $pdo->prepare(sprintf($selectUserSql, 'username'));
            $stmt->execute([':identifier' => $normalizedIdentifier]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!is_array($user)) {
                $stmt = $pdo->prepare(sprintf($selectUserSql, 'email'));
                $stmt->execute([':identifier' => $normalizedIdentifier]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
            }

            $validPassword = is_array($user)
                && isset($user['password'])
                && password_verify($password, (string) $user['password']);

            $accountIsActive = is_array($user)
                && (int) ($user['is_active'] ?? 0) === 1;

            if ($validPassword && $accountIsActive) {
                if (password_needs_rehash((string) $user['password'], PASSWORD_DEFAULT)) {
                    $newHash = password_hash($password, PASSWORD_DEFAULT);

                    if ($newHash === false) {
                        throw new RuntimeException('Gagal memperbarui hash password.');
                    }

                    $update = $pdo->prepare(
                        'UPDATE users SET password = :password WHERE id = :id'
                    );
                    $update->execute([
                        ':password' => $newHash,
                        ':id' => (int) $user['id'],
                    ]);
                    $user['password'] = $newHash;
                }

                if (headers_sent($sentFile, $sentLine)) {
                    error_log(
                        '[School Care Login] Headers already sent at ' .
                        $sentFile . ':' . $sentLine
                    );
                    throw new RuntimeException('HTTP headers were already sent.');
                }

                // Login metadata is part of the Admin/Technician suite migration.
                // Keep successful authentication available even if this optional
                // metadata column has not been migrated yet.
                try {
                    $loginUpdate = $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id');
                    $loginUpdate->execute([':id' => (int) $user['id']]);
                } catch (Throwable $metadataException) {
                    error_log('[School Care Login Metadata] ' . $metadataException->getMessage());
                }

                establish_user_session($user);

                // Audit logging must never block login if the migration is pending.
                try {
                    sc_audit_log($pdo, 'auth.login', 'user', (int) $user['id'], 'Pengguna berhasil login.');
                } catch (Throwable $auditException) {
                    error_log('[School Care Login Audit] ' . $auditException->getMessage());
                }

                // Flush the regenerated session before sending the redirect.
                // The dashboard request must be able to read the new identity.
                session_write_close();

                header('Location: ' . $dashboardUrl, true, 303);
                exit;
            }

            $errorMessage = 'Login gagal. Periksa username/email dan password, atau pastikan akun Anda aktif.';
        } catch (Throwable $exception) {
            error_log('[School Care Login] ' . $exception->getMessage());
            $errorMessage = 'Terjadi kesalahan pada sistem. Periksa log Apache untuk detail teknis.';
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
    <meta name="theme-color" content="#F4F7F9" id="scThemeColorMeta">
    <meta name="color-scheme" content="light dark">
    <meta name="description" content="School Care - School IT Support and Helpdesk">
    <title>Login | School Care</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Open+Sans:wght@400;500;600;700;800&family=Poppins:wght@400;500;600;700;800&family=Roboto:wght@400;500;700;900&display=swap" rel="stylesheet">

    <!-- Pengatur tampilan (tema, font, ukuran teks) -->
    <script src="<?= e($baseUrl) ?>/assets/js/tampilan.js?v=3.1.0"></script>
    <link rel="stylesheet" href="<?= e($baseUrl) ?>/assets/css/tampilan.css?v=3.1.0">
    <link rel="stylesheet" href="<?= e($baseUrl) ?>/assets/css/auth.css?v=3.1.0">
</head>

<body class="auth-page auth-login-page">

<!-- Sprite ikon -->
<svg width="0" height="0" style="position:absolute" aria-hidden="true"><defs>
    <symbol id="i-home" viewBox="0 0 24 24"><path d="M10 20v-6h4v6h5v-8h3L12 3 2 12h3v8z"/></symbol>
    <symbol id="i-help" viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 17h-2v-2h2v2zm2.07-7.75l-.9.92C13.45 12.9 13 13.5 13 15h-2v-.5c0-1.1.45-2.1 1.17-2.83l1.24-1.26c.37-.36.59-.86.59-1.41 0-1.1-.9-2-2-2s-2 .9-2 2H8c0-2.21 1.79-4 4-4s4 1.79 4 4c0 .88-.36 1.68-.93 2.25z"/></symbol>
    <symbol id="i-info" viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-6h2v6zm0-8h-2V7h2v2z"/></symbol>
    <symbol id="i-gear" viewBox="0 0 24 24"><path d="M19.14 12.94c.04-.3.06-.61.06-.94 0-.32-.02-.64-.07-.94l2.03-1.58a.49.49 0 00.12-.61l-1.92-3.32a.49.49 0 00-.59-.22l-2.39.96c-.5-.38-1.03-.7-1.62-.94l-.36-2.54a.48.48 0 00-.48-.41h-3.84c-.24 0-.43.17-.47.41l-.36 2.54c-.59.24-1.13.57-1.62.94l-2.39-.96c-.22-.08-.47 0-.59.22L2.74 8.87c-.12.21-.08.47.12.61l2.03 1.58c-.05.3-.09.63-.09.94s.02.64.07.94l-2.03 1.58a.49.49 0 00-.12.61l1.92 3.32c.12.22.37.29.59.22l2.39-.96c.5.38 1.03.7 1.62.94l.36 2.54c.05.24.24.41.48.41h3.84c.24 0 .44-.17.47-.41l.36-2.54c.59-.24 1.13-.56 1.62-.94l2.39.96c.22.08.47 0 .59-.22l1.92-3.32c.12-.22.07-.47-.12-.61l-2.01-1.58zM12 15.6c-1.98 0-3.6-1.62-3.6-3.6s1.62-3.6 3.6-3.6 3.6 1.62 3.6 3.6-1.62 3.6-3.6 3.6z"/></symbol>
    <symbol id="i-user" viewBox="0 0 24 24"><path d="M12 12a5 5 0 100-10 5 5 0 000 10zm0 2c-4 0-8 2-8 5v3h16v-3c0-3-4-5-8-5z"/></symbol>
    <symbol id="i-lock" viewBox="0 0 24 24"><path d="M18 8h-1V6A5 5 0 007 6v2H6a2 2 0 00-2 2v10a2 2 0 002 2h12a2 2 0 002-2V10a2 2 0 00-2-2zM9 6a3 3 0 016 0v2H9V6z"/></symbol>
    <symbol id="i-sun" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></symbol>
    <symbol id="i-moon" viewBox="0 0 24 24"><path d="M21 12.8A9 9 0 1111.2 3a7 7 0 009.8 9.8z"/></symbol>
    <symbol id="i-eye-off" viewBox="0 0 24 24"><path d="M3 3l18 18M10.6 6.1A9.8 9.8 0 0112 6c5 0 8.5 4 10 6-.7 1-1.8 2.2-3.2 3.3M6.6 6.7C4.4 8 2.9 10 2 12c1.5 2 5 6 10 6 1.5 0 2.9-.4 4.1-1M9.9 9.9a3 3 0 004.2 4.2"/></symbol>
    <symbol id="i-eye" viewBox="0 0 24 24"><path d="M2 12c1.5-2 5-6 10-6s8.5 4 10 6c-1.5 2-5 6-10 6S3.5 14 2 12z"/><circle cx="12" cy="12" r="3"/></symbol>
    <symbol id="i-arrow" viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"/></symbol>
    <symbol id="i-headset" viewBox="0 0 24 24"><path d="M4 14v-2a8 8 0 0116 0v2M4 14h3v5H5a1 1 0 01-1-1v-4zM20 14h-3v5h2a1 1 0 001-1v-4zM17 19a4 3 0 01-4 2"/></symbol>
    <symbol id="i-bolt" viewBox="0 0 24 24"><path d="M13 2L4 14h6l-1 8 9-12h-6z"/></symbol>
    <symbol id="i-shield" viewBox="0 0 24 24"><path d="M12 2l8 3v6c0 5-3.4 9.4-8 11-4.6-1.6-8-6-8-11V5zM8.5 12l2.5 2.5 4.5-5"/></symbol>
    <symbol id="i-bank" viewBox="0 0 24 24"><path d="M3 10l9-6 9 6M5 10v8M9 10v8M15 10v8M19 10v8M3 20h18"/></symbol>
    <symbol id="i-reset" viewBox="0 0 24 24"><path d="M3 12a9 9 0 109-9 9 9 0 00-6.4 2.6L3 8M3 3v5h5"/></symbol>
    <symbol id="i-close" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></symbol>
    <symbol id="i-chevron" viewBox="0 0 24 24"><path d="M6 9l6 6 6-6"/></symbol>
</defs></svg>


<!-- ======================================================
     HEADER
====================================================== -->
<header class="site-header">

    <a class="header-brand" href="<?= e($loginUrl) ?>" aria-label="School Care">
        <img src="<?= e($logoUrl) ?>" alt="School Care - School IT Support & Helpdesk" class="header-logo" width="230" height="70">
    </a>

    <nav class="header-nav" aria-label="Navigasi utama">
        <a href="<?= e($loginUrl) ?>" class="is-current" aria-current="page"><svg class="ic ic-fill" aria-hidden="true"><use href="#i-home"/></svg>Beranda</a>
        <a href="#"><svg class="ic ic-fill" aria-hidden="true"><use href="#i-help"/></svg>Pusat Bantuan</a>
        <a href="#"><svg class="ic ic-fill" aria-hidden="true"><use href="#i-info"/></svg>Tentang</a>
    </nav>

    <div class="header-actions">

        <!-- Light / Dark -->
        <div class="theme-switch" role="group" aria-label="Mode tampilan">
            <button type="button" class="theme-option" data-sc-theme-option="light" aria-pressed="true" aria-label="Gunakan Light Mode" title="Light Mode">
                <svg class="ic" aria-hidden="true"><use href="#i-sun"/></svg>
            </button>
            <button type="button" class="theme-option" data-sc-theme-option="dark" aria-pressed="false" aria-label="Gunakan Dark Mode" title="Dark Mode">
                <svg class="ic" aria-hidden="true"><use href="#i-moon"/></svg>
            </button>
        </div>

        <!-- Tombol pengaturan tampilan -->
        <button type="button" class="header-pill pill-font" id="scAppearanceToggle" data-sc-appearance-toggle aria-expanded="false" aria-controls="scAppearancePanel" aria-label="Pengaturan font">
            <span aria-hidden="true">Aa</span>
            <svg class="ic ic-sm" aria-hidden="true"><use href="#i-chevron"/></svg>
        </button>

        <button type="button" class="header-pill pill-gear" data-sc-appearance-toggle aria-expanded="false" aria-controls="scAppearancePanel" aria-label="Pengaturan tampilan">
            <svg class="ic ic-fill" aria-hidden="true"><use href="#i-gear"/></svg>
        </button>
    </div>
</header>


<!-- ======================================================
     PANEL PENGATURAN TAMPILAN
     (hapus atribut "hidden" agar panel terbuka saat halaman dimuat)
====================================================== -->
<section class="appearance-panel" id="scAppearancePanel" aria-labelledby="scAppearanceTitle" hidden>

    <div class="appearance-panel-heading">
        <svg class="ic ic-fill" aria-hidden="true"><use href="#i-gear"/></svg>
        <h2 id="scAppearanceTitle">Pengaturan Tampilan</h2>
        <button type="button" class="panel-close" id="scAppearanceClose" aria-label="Tutup pengaturan tampilan">
            <svg class="ic" aria-hidden="true"><use href="#i-close"/></svg>
        </button>
    </div>

    <p class="panel-label">Mode Tampilan</p>
    <div class="mode-segment" role="group" aria-label="Mode tampilan">
        <button type="button" data-sc-theme-option="light" aria-pressed="true"><svg class="ic" aria-hidden="true"><use href="#i-sun"/></svg>Terang</button>
        <button type="button" data-sc-theme-option="dark" aria-pressed="false"><svg class="ic" aria-hidden="true"><use href="#i-moon"/></svg>Gelap</button>
    </div>

    <hr>

    <fieldset class="font-options">
        <legend class="panel-label">Jenis Font</legend>
        <label class="font-option"><input type="radio" name="scFont" value="Inter"><span><strong>Inter</strong><small>Modern dan profesional</small></span></label>
        <label class="font-option"><input type="radio" name="scFont" value="Roboto"><span><strong>Roboto</strong><small>Netral dan mudah dibaca</small></span></label>
        <label class="font-option"><input type="radio" name="scFont" value="Poppins"><span><strong>Poppins</strong><small>Geometris dan modern</small></span></label>
        <label class="font-option"><input type="radio" name="scFont" value="Open Sans"><span><strong>Open Sans</strong><small>Nyaman untuk teks panjang</small></span></label>
        <label class="font-option"><input type="radio" name="scFont" value="System UI"><span><strong>System Default</strong><small>Mengikuti perangkat</small></span></label>
    </fieldset>

    <hr>

    <div class="scale-label-row">
        <label class="panel-label" for="scFontScale">Ukuran Teks</label>
        <output id="scFontScaleValue" for="scFontScale">100%</output>
    </div>
    <div class="scale-row">
        <button type="button" class="scale-step" id="scFontScaleMinus" aria-label="Kecilkan teks">&minus;</button>
        <input type="range" id="scFontScale" name="fontScale" min="80" max="130" step="5" value="100">
        <button type="button" class="scale-step" id="scFontScalePlus" aria-label="Besarkan teks">+</button>
    </div>
    <div class="scale-range-labels" aria-hidden="true"><span>80%</span><span>100%</span><span>130%</span></div>

    <div class="appearance-preview" aria-live="polite">
        <p class="preview-label">LIVE PREVIEW</p>
        <p class="preview-title">School<span>Care</span></p>
        <p class="preview-copy">Solusi cepat, sekolah lebih baik.</p>
        <p class="preview-text">Platform pelaporan dan penanganan kendala teknologi di lingkungan sekolah.</p>
        <p class="preview-meta" id="scAppearanceSummary">Font: Inter &bull; Ukuran: 100%</p>
    </div>

    <button type="button" class="appearance-reset" id="scAppearanceReset">
        <svg class="ic" aria-hidden="true"><use href="#i-reset"/></svg>Reset Pengaturan
    </button>
</section>


<!-- ======================================================
     MAIN
====================================================== -->
<main class="auth-container">

    <!-- BRAND -->
    <section class="brand-section" aria-label="Informasi School Care">
        <div class="brand-content">
            <p class="brand-wordmark" aria-hidden="true">School<span>Care</span></p>
            <p class="brand-kicker">SCHOOL IT SUPPORT &amp; HELPDESK</p>
            <span class="brand-rule" aria-hidden="true"></span>

            <h2 class="brand-title">Solusi cepat, sekolah <span>lebih baik.</span></h2>
            <p class="brand-description">Platform pelaporan dan penanganan kendala teknologi di lingkungan sekolah.</p>

            <div class="brand-features" aria-label="Layanan School Care">
                <div class="brand-feature"><svg class="ic" aria-hidden="true"><use href="#i-headset"/></svg><span>Laporan<br>Kendala</span></div>
                <div class="brand-feature"><svg class="ic" aria-hidden="true"><use href="#i-bolt"/></svg><span>Dapatkan<br>Solusi Cepat</span></div>
                <div class="brand-feature"><svg class="ic" aria-hidden="true"><use href="#i-shield"/></svg><span>Dukungan<br>Profesional</span></div>
            </div>
        </div>

        <div class="brand-footer">
            <img class="footer-seal" src="<?= e($baseUrl) ?>/assets/image/school-care-logo.png" alt="" width="54" height="54">
            <span>SMKN 1 Depok</span>
            <span>&copy; <?= date('Y') ?> School Care</span>
        </div>
    </section>


    <!-- LOGIN -->
    <section class="login-section" aria-label="Form login">
        <div class="login-card">

            <div class="login-heading">
                <p class="eyebrow">SELAMAT DATANG KEMBALI</p>
                <h1>Login</h1>
                <p class="subtitle">Masuk untuk melanjutkan ke School Care Anda.</p>
            </div>

            <?php if ($successMessage !== ''): ?>
                <div class="alert alert-success" role="status"><?= e($successMessage) ?></div>
            <?php endif; ?>

            <?php if ($errorMessage !== ''): ?>
                <div class="alert alert-error" role="alert"><?= e($errorMessage) ?></div>
            <?php endif; ?>

            <form method="post" action="<?= e($loginUrl) ?>" class="login-form">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

                <div class="form-group">
                    <label for="identifier"><svg class="ic ic-fill" aria-hidden="true"><use href="#i-user"/></svg>Username atau Email</label>
                    <div class="input-wrapper">
                        <svg class="ic ic-fill input-icon" aria-hidden="true"><use href="#i-user"/></svg>
                        <input type="text" id="identifier" name="identifier" placeholder="Masukkan username atau email..." value="<?= e($identifier) ?>" autocomplete="username" maxlength="120" required autofocus>
                    </div>
                </div>

                <div class="form-group">
                    <label for="password"><svg class="ic ic-fill" aria-hidden="true"><use href="#i-lock"/></svg>Password</label>
                    <div class="input-wrapper">
                        <svg class="ic ic-fill input-icon" aria-hidden="true"><use href="#i-lock"/></svg>
                        <input type="password" id="password" name="password" placeholder="Masukkan password..." autocomplete="current-password" required>
                        <button type="button" class="password-toggle" id="scTogglePassword" aria-label="Tampilkan password" aria-pressed="false">
                            <svg class="ic" aria-hidden="true"><use href="#i-eye-off"/></svg>
                        </button>
                    </div>
                </div>

                <div class="form-options">
                    <label class="remember"><input type="checkbox" name="remember" value="1">Ingat saya</label>
                    <a href="<?= e($baseUrl) ?>/auth/forgot-password.php" class="forgot-link">Lupa password?</a>
                </div>

                <button type="submit" class="login-button">
                    <span>Login</span>
                    <svg class="ic" aria-hidden="true"><use href="#i-arrow"/></svg>
                </button>
            </form>

            <p class="divider-text"><span>atau masuk dengan</span></p>

            <button type="button" class="google-button" aria-disabled="true" title="Login dengan Google belum tersedia">
                <svg viewBox="0 0 48 48" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.5 0 6.6 1.2 9.1 3.6l6.8-6.8C35.9 2.4 30.4 0 24 0 14.6 0 6.5 5.4 2.6 13.2l7.9 6.1C12.4 13.5 17.7 9.5 24 9.5z"/><path fill="#4285F4" d="M46.5 24.5c0-1.6-.1-3.1-.4-4.5H24v9h12.7c-.6 3-2.3 5.5-4.8 7.2l7.5 5.8c4.4-4.1 7.1-10.1 7.1-17.5z"/><path fill="#FBBC05" d="M10.5 28.7c-.5-1.5-.8-3-.8-4.7s.3-3.2.8-4.7l-7.9-6.1C.9 16.4 0 20.1 0 24s.9 7.6 2.6 10.8l7.9-6.1z"/><path fill="#34A853" d="M24 48c6.5 0 11.9-2.1 15.9-5.8l-7.5-5.8c-2.1 1.4-4.8 2.3-8.4 2.3-6.3 0-11.6-4-13.5-9.8l-7.9 6.1C6.5 42.6 14.6 48 24 48z"/></svg>
                Google
            </button>

            <p class="register-link">
                <span>Belum punya akun?</span>
                <a href="<?= e($baseUrl) ?>/auth/register.php">Daftar</a>
            </p>

            <p class="login-footer">&copy; <?= date('Y') ?> School Care. All rights reserved.</p>
        </div>
    </section>
</main>


<!-- Tampilkan / sembunyikan password -->
<script>
(() => {
    'use strict';

    const input  = document.getElementById('password');
    const toggle = document.getElementById('scTogglePassword');

    if (!input || !toggle) { return; }

    toggle.addEventListener('click', () => {
        const show = input.type === 'password';

        input.type = show ? 'text' : 'password';

        toggle.querySelector('use').setAttribute('href', show ? '#i-eye' : '#i-eye-off');
        toggle.setAttribute('aria-pressed', String(show));
        toggle.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Tampilkan password');
    });
})();
</script>
</body>
</html>