<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SCHOOL CARE - REGISTRATION
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/function.php';

$pdo = school_care_pdo();

if (is_logged_in()) {
    check_session_timeout();
    redirect(SCHOOL_CARE_DASHBOARD_URL);
}

$error = '';
$name = '';
$username = '';
$email = '';
$phoneInput = '';
$password = '';
$confirmPassword = '';

/*
|--------------------------------------------------------------------------
| READ POST VALUES SAFELY
|--------------------------------------------------------------------------
*/

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $readString = static function (string $key): string {
        $value = $_POST[$key] ?? '';
        return is_string($value) ? trim($value) : '';
    };

    $name = $readString('name');
    $username = strtolower($readString('username'));
    $email = strtolower($readString('email'));
    $phoneInput = $readString('phone');

    $passwordValue = $_POST['password'] ?? '';
    $confirmPasswordValue = $_POST['confirm_password'] ?? '';
    $csrfValue = $_POST['csrf_token'] ?? '';

    $password = is_string($passwordValue) ? $passwordValue : '';
    $confirmPassword = is_string($confirmPasswordValue) ? $confirmPasswordValue : '';

    // Normalize Indonesian mobile numbers: +62/62 becomes 0, separators are removed.
    $phone = preg_replace('/[\s\-().]/', '', $phoneInput);
    if (!is_string($phone)) {
        $phone = '';
    }

    if (strpos($phone, '+62') === 0) {
        $phone = '0' . substr($phone, 3);
    } elseif (strpos($phone, '62') === 0) {
        $phone = '0' . substr($phone, 2);
    }

    $textLength = static function (string $value): int {
        return function_exists('mb_strlen')
            ? mb_strlen($value, 'UTF-8')
            : strlen($value);
    };

    /*
    |--------------------------------------------------------------------------
    | VALIDATION
    |--------------------------------------------------------------------------
    */

    if (!verify_csrf_token($csrfValue)) {
        $error = 'Sesi formulir tidak valid. Silakan muat ulang halaman.';
    } elseif (
        $name === '' ||
        $username === '' ||
        $email === '' ||
        $phoneInput === '' ||
        $password === '' ||
        $confirmPassword === ''
    ) {
        $error = 'Semua kolom wajib diisi.';
    } elseif ($textLength($name) > 100) {
        $error = 'Nama maksimal 100 karakter.';
    } elseif (!preg_match('/\A[a-z0-9_]{3,50}\z/', $username)) {
        $error = 'Username harus 3-50 karakter dan hanya boleh berisi huruf kecil, angka, serta underscore.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Format email tidak valid.';
    } elseif ($textLength($email) > 100) {
        $error = 'Email maksimal 100 karakter.';
    } elseif (!preg_match('/\A08[0-9]{8,11}\z/', $phone)) {
        $error = 'Nomor HP tidak valid. Gunakan format 08xxxxxxxxxx atau +628xxxxxxxxxx.';
    } elseif (strlen($password) < 8) {
        $error = 'Password minimal 8 karakter.';
    } elseif (strlen($password) > 72) {
        $error = 'Password maksimal 72 byte.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Konfirmasi password tidak cocok.';
    } else {
        try {
            // Check duplicates for a clear user-facing message. Database UNIQUE
            // constraints are still required to prevent simultaneous duplicate inserts.
            $check = $pdo->prepare(
                'SELECT id FROM users WHERE username = :username OR email = :email LIMIT 1'
            );
            $check->execute([
                ':username' => $username,
                ':email' => $email,
            ]);

            if ($check->fetch(PDO::FETCH_ASSOC)) {
                $error = 'Username atau email sudah digunakan.';
            } else {
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                if ($passwordHash === false) {
                    throw new RuntimeException('Password hashing gagal.');
                }

                $insert = $pdo->prepare(
                    'INSERT INTO users (name, username, email, phone, password, role, is_active)
                     VALUES (:name, :username, :email, :phone, :password, :role, :is_active)'
                );
                $insert->execute([
                    ':name' => $name,
                    ':username' => $username,
                    ':email' => $email,
                    ':phone' => $phone,
                    ':password' => $passwordHash,
                    ':role' => 'user',
                    ':is_active' => 1,
                ]);

                regenerate_csrf_token();
                redirect(SCHOOL_CARE_LOGIN_URL . '?registered=1');
            }
        } catch (PDOException $exception) {
            // SQLSTATE 23000 is commonly used for unique/foreign-key violations.
            if ($exception->getCode() === '23000') {
                $error = 'Username, email, atau data terkait sudah digunakan.';
            } else {
                error_log('[School Care Register] ' . $exception->getMessage());
                $error = 'Terjadi kesalahan server. Silakan coba lagi.';
            }
        } catch (Throwable $exception) {
            error_log('[School Care Register] ' . $exception->getMessage());
            $error = 'Terjadi kesalahan server. Silakan coba lagi.';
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
    <meta name="theme-color" content="#F1F5F9">
    <title>Daftar Akun | School Care</title>
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            padding: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f1f5f9;
            color: #1e293b;
            font-family: Arial, sans-serif;
        }
        .register-container {
            width: 100%;
            max-width: 460px;
            padding: 34px;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            box-shadow: 0 12px 32px rgba(15, 23, 42, .08);
        }
        h1 { margin: 0 0 8px; text-align: center; }
        .subtitle { margin: 0 0 25px; color: #64748b; text-align: center; line-height: 1.5; }
        .form-group { margin-bottom: 17px; }
        label { display: block; margin-bottom: 7px; font-weight: 700; color: #334155; }
        input {
            width: 100%;
            padding: 12px 13px;
            border: 1px solid #cbd5e1;
            border-radius: 7px;
            font-size: 15px;
        }
        input:focus { outline: 0; border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37, 99, 235, .12); }
        .input-hint { display: block; margin-top: 6px; color: #64748b; font-size: 12px; line-height: 1.4; }
        button {
            width: 100%;
            padding: 13px;
            border: 0;
            border-radius: 7px;
            background: #2563eb;
            color: #fff;
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
        }
        button:hover { background: #1d4ed8; }
        .message { margin-bottom: 18px; padding: 12px; border-radius: 7px; font-size: 14px; line-height: 1.5; }
        .error { background: #fee2e2; color: #991b1b; }
        .login-link { margin-top: 22px; color: #64748b; text-align: center; font-size: 14px; }
        .login-link a { color: #2563eb; font-weight: 700; text-decoration: none; }
        .login-link a:hover { text-decoration: underline; }
        .footer { margin-top: 24px; color: #94a3b8; text-align: center; font-size: 12px; }
        @media (max-width: 480px) { .register-container { padding: 24px 20px; } }
    </style>
</head>
<body>
    <main class="register-container">
        <h1>School Care</h1>
        <p class="subtitle">Buat akun baru untuk menggunakan layanan School Care.</p>

        <?php if ($error !== ''): ?>
            <div class="message error" role="alert"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" action="<?= e(SCHOOL_CARE_BASE_URL) ?>/auth/register.php">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

            <div class="form-group">
                <label for="name">Nama Lengkap</label>
                <input
                    type="text" id="name" name="name" maxlength="100"
                    value="<?= e($name) ?>" placeholder="Masukkan nama lengkap"
                    autocomplete="name" required
                >
            </div>

            <div class="form-group">
                <label for="username">Username</label>
                <input
                    type="text" id="username" name="username" minlength="3" maxlength="50"
                    pattern="[a-zA-Z0-9_]+" value="<?= e($username) ?>"
                    placeholder="Contoh: alvian_25" autocomplete="username" required
                >
                <small class="input-hint">3-50 karakter: huruf, angka, dan underscore.</small>
            </div>

            <div class="form-group">
                <label for="email">Email</label>
                <input
                    type="email" id="email" name="email" maxlength="100"
                    value="<?= e($email) ?>" placeholder="nama@email.com"
                    autocomplete="email" required
                >
            </div>

            <div class="form-group">
                <label for="phone">Nomor HP / WhatsApp</label>
                <input
                    type="tel" id="phone" name="phone" maxlength="20"
                    value="<?= e($phoneInput) ?>" placeholder="Contoh: 081234567890"
                    autocomplete="tel" inputmode="tel" required
                >
                <small class="input-hint">Gunakan nomor aktif. Format 08 atau +62.</small>
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input
                    type="password" id="password" name="password" minlength="8" maxlength="72"
                    placeholder="Minimal 8 karakter" autocomplete="new-password" required
                >
            </div>

            <div class="form-group">
                <label for="confirm_password">Konfirmasi Password</label>
                <input
                    type="password" id="confirm_password" name="confirm_password"
                    minlength="8" maxlength="72" placeholder="Ulangi password"
                    autocomplete="new-password" required
                >
            </div>

            <button type="submit">Daftar Akun</button>
        </form>

        <div class="login-link">
            Sudah punya akun? <a href="<?= e(SCHOOL_CARE_BASE_URL) ?>/auth/login.php">Login</a>
        </div>

        <div class="footer">© <?= date('Y') ?> School Care</div>
    </main>
</body>
</html>
