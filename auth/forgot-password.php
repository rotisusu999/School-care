<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/function.php';
require_once __DIR__ . '/../includes/password_reset_mailer.php';

$pdo = school_care_pdo();
$baseUrl = rtrim((string) SCHOOL_CARE_BASE_URL, '/');
$loginUrl = SCHOOL_CARE_LOGIN_URL;
$logoUrl = $baseUrl . '/assets/image/school-care-logo.png';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

$errorMessage = '';
$successMessage = '';
$identifier = '';
$challenge = null;
$challengeSession = $_SESSION['schoolcare_password_reset_challenge'] ?? null;
$genericResponse = 'Jika akun cocok dan dapat diverifikasi, instruksi lanjutan akan dikirim ke email yang terdaftar. Periksa juga folder Spam.';

$remoteAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
$userAgent = (string) ($_SERVER['HTTP_USER_AGENT'] ?? 'unknown');
$clientHash = hash('sha256', $remoteAddress . '|' . $userAgent);

/** Load the active challenge stored in the current PHP session. */
$loadChallenge = static function () use ($pdo, &$challengeSession, $clientHash): ?array {
    if (
        !is_array($challengeSession) ||
        !isset($challengeSession['id'], $challengeSession['request_key']) ||
        !is_int($challengeSession['id']) ||
        !is_string($challengeSession['request_key'])
    ) {
        return null;
    }

    $statement = $pdo->prepare(
        'SELECT id, pattern, attempts_remaining, expires_at, locked_until, solved_at, used_at
         FROM password_reset_challenges
         WHERE id = :id
           AND request_key_hash = :request_key_hash
           AND client_hash = :client_hash
           AND solved_at IS NULL
           AND used_at IS NULL
           AND expires_at > NOW()
           AND (locked_until IS NULL OR locked_until <= NOW())
         LIMIT 1'
    );
    $statement->execute([
        ':id' => $challengeSession['id'],
        ':request_key_hash' => hash('sha256', $challengeSession['request_key']),
        ':client_hash' => $clientHash,
    ]);
    $row = $statement->fetch(PDO::FETCH_ASSOC);

    if (
        !is_array($row) ||
        $row['solved_at'] !== null ||
        $row['used_at'] !== null ||
        (int) $row['attempts_remaining'] < 1
    ) {
        return null;
    }

    return $row;
};

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $csrfValue = $_POST['csrf_token'] ?? '';
    $actionValue = $_POST['action'] ?? '';
    $action = is_string($actionValue) ? $actionValue : '';

    if (!is_string($csrfValue) || !verify_csrf_token($csrfValue)) {
        $errorMessage = 'Sesi formulir tidak valid. Muat ulang halaman dan coba kembali.';
    } elseif ($action === 'start') {
        $identifierValue = $_POST['identifier'] ?? '';
        $identifier = is_string($identifierValue) ? trim($identifierValue) : '';

        if ($identifier === '' || strlen($identifier) > 150) {
            $errorMessage = 'Masukkan username atau email yang terdaftar.';
        } else {
            try {
                // Limit challenge creation per browser/IP to reduce automated abuse.
                $rateLimit = $pdo->prepare(
                    'SELECT COUNT(*)
                     FROM password_reset_challenges
                     WHERE client_hash = :client_hash
                       AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)'
                );
                $rateLimit->execute([':client_hash' => $clientHash]);
                $recentRequests = (int) $rateLimit->fetchColumn();

                if ($recentRequests >= 10) {
                    $errorMessage = 'Terlalu banyak permintaan pemulihan dari perangkat ini. Coba kembali setelah 15 menit.';
                } else {
                    $normalizedIdentifier = function_exists('mb_strtolower')
                        ? mb_strtolower($identifier, 'UTF-8')
                        : strtolower($identifier);

                    $findUser = $pdo->prepare(
                        'SELECT id
                         FROM users
                         WHERE LOWER(username) = :identifier
                           AND is_active = 1
                           AND deleted_at IS NULL
                         LIMIT 1'
                    );
                    $findUser->execute([':identifier' => $normalizedIdentifier]);
                    $userId = $findUser->fetchColumn();

                    if ($userId === false) {
                        $findUser = $pdo->prepare(
                            'SELECT id
                             FROM users
                             WHERE LOWER(email) = :identifier
                               AND is_active = 1
                               AND deleted_at IS NULL
                             LIMIT 1'
                        );
                        $findUser->execute([':identifier' => $normalizedIdentifier]);
                        $userId = $findUser->fetchColumn();
                    }

                    $sequence = [];
                    for ($index = 0; $index < 5; $index++) {
                        $sequence[] = random_int(1, 9);
                    }

                    $pattern = implode(',', $sequence);
                    $requestKey = bin2hex(random_bytes(32));

                    $insert = $pdo->prepare(
                        'INSERT INTO password_reset_challenges
                            (user_id, client_hash, request_key_hash, pattern,
                             attempts_remaining, created_at, expires_at)
                         VALUES
                            (:user_id, :client_hash, :request_key_hash, :pattern,
                             3, NOW(), DATE_ADD(NOW(), INTERVAL 10 MINUTE))'
                    );
                    $insert->execute([
                        ':user_id' => $userId === false ? null : (int) $userId,
                        ':client_hash' => $clientHash,
                        ':request_key_hash' => hash('sha256', $requestKey),
                        ':pattern' => $pattern,
                    ]);

                    $_SESSION['schoolcare_password_reset_challenge'] = [
                        'id' => (int) $pdo->lastInsertId(),
                        'request_key' => $requestKey,
                    ];
                    $challengeSession = $_SESSION['schoolcare_password_reset_challenge'];
                    $challenge = $loadChallenge();
                    $identifier = '';
                }
            } catch (Throwable $exception) {
                error_log('[School Care Forgot Password] Challenge creation failed: ' . $exception->getMessage());
                $errorMessage = 'Layanan pemulihan belum tersedia. Periksa migration database dan log Apache.';
            }
        }
    } elseif ($action === 'solve') {
        $postedChallengeId = filter_var($_POST['challenge_id'] ?? null, FILTER_VALIDATE_INT);
        $answerValue = $_POST['answer'] ?? '';
        $answer = is_string($answerValue) ? trim($answerValue) : '';

        if (
            !is_array($challengeSession) ||
            !isset($challengeSession['id'], $challengeSession['request_key']) ||
            $postedChallengeId === false ||
            $postedChallengeId !== (int) ($challengeSession['id'] ?? 0)
        ) {
            unset($_SESSION['schoolcare_password_reset_challenge']);
            $challengeSession = null;
            $errorMessage = 'Tantangan pemulihan tidak valid. Mulai kembali proses pemulihan.';
        } elseif (!preg_match('/\A[1-9](?:,[1-9]){4}\z/', $answer)) {
            $errorMessage = 'Lengkapi urutan lima angka pada permainan terlebih dahulu.';
            $challenge = $loadChallenge();
        } else {
            try {
                $pdo->beginTransaction();
                $lock = $pdo->prepare(
                    'SELECT id, user_id, pattern, attempts_remaining, expires_at,
                            locked_until, solved_at, used_at
                     FROM password_reset_challenges
                     WHERE id = :id
                       AND request_key_hash = :request_key_hash
                       AND client_hash = :client_hash
                       AND solved_at IS NULL
                       AND used_at IS NULL
                       AND expires_at > NOW()
                       AND (locked_until IS NULL OR locked_until <= NOW())
                     LIMIT 1
                     FOR UPDATE'
                );
                $lock->execute([
                    ':id' => (int) $challengeSession['id'],
                    ':request_key_hash' => hash('sha256', $challengeSession['request_key']),
                    ':client_hash' => $clientHash,
                ]);
                $record = $lock->fetch(PDO::FETCH_ASSOC);

                if (
                    !is_array($record) ||
                    $record['solved_at'] !== null ||
                    $record['used_at'] !== null ||
                    (int) $record['attempts_remaining'] < 1
                ) {
                    throw new RuntimeException('Tantangan sudah kedaluwarsa atau terkunci.');
                }

                if (!hash_equals((string) $record['pattern'], $answer)) {
                    $remaining = max(0, (int) $record['attempts_remaining'] - 1);
                    $updateAttempt = $pdo->prepare(
                        'UPDATE password_reset_challenges
                         SET attempts_remaining = :remaining_set,
                             locked_until = CASE WHEN :remaining_check = 0
                                 THEN DATE_ADD(NOW(), INTERVAL 15 MINUTE)
                                 ELSE NULL END
                         WHERE id = :id'
                    );
                    $updateAttempt->execute([
                        ':remaining_set' => $remaining,
                        ':remaining_check' => $remaining,
                        ':id' => (int) $record['id'],
                    ]);
                    $pdo->commit();

                    if ($remaining === 0) {
                        unset($_SESSION['schoolcare_password_reset_challenge']);
                        $challengeSession = null;
                        $errorMessage = 'Kesempatan permainan habis. Tantangan dikunci selama 15 menit.';
                    } else {
                        $errorMessage = 'Urutan belum tepat. Sisa kesempatan: ' . $remaining . '.';
                        $challenge = $loadChallenge();
                    }
                } else {
                    $resetToken = bin2hex(random_bytes(32));
                    $resetTokenHash = hash('sha256', $resetToken);
                    $user = null;

                    if ($record['user_id'] !== null) {
                        $userStatement = $pdo->prepare(
                            'SELECT id, name, email
                             FROM users
                             WHERE id = :user_id
                               AND is_active = 1
                               AND deleted_at IS NULL
                             LIMIT 1'
                        );
                        $userStatement->execute([':user_id' => (int) $record['user_id']]);
                        $user = $userStatement->fetch(PDO::FETCH_ASSOC);
                    }

                    $setSolved = $pdo->prepare(
                        'UPDATE password_reset_challenges
                         SET solved_at = NOW(),
                             reset_token_hash = :reset_token_hash,
                             reset_expires_at = CASE WHEN :issue_token = 1
                                 THEN DATE_ADD(NOW(), INTERVAL 15 MINUTE)
                                 ELSE NULL END
                         WHERE id = :id'
                    );
                    $hasValidEmail = is_array($user)
                        && filter_var((string) ($user['email'] ?? ''), FILTER_VALIDATE_EMAIL);
                    $setSolved->execute([
                        ':reset_token_hash' => $hasValidEmail ? $resetTokenHash : null,
                        ':issue_token' => $hasValidEmail ? 1 : 0,
                        ':id' => (int) $record['id'],
                    ]);
                    $pdo->commit();

                    unset($_SESSION['schoolcare_password_reset_challenge']);
                    $challengeSession = null;
                    $challenge = null;

                    if ($hasValidEmail) {
                        try {
                            $mailConfig = require __DIR__ . '/../config/mail.php';
                            $appUrl = rtrim((string) ($mailConfig['app_url'] ?? ''), '/');
                            $appUrlParts = parse_url($appUrl);
                            if (
                                $appUrlParts === false ||
                                !in_array(($appUrlParts['scheme'] ?? ''), ['http', 'https'], true) ||
                                empty($appUrlParts['host']) ||
                                isset($appUrlParts['user']) ||
                                isset($appUrlParts['pass']) ||
                                isset($appUrlParts['query']) ||
                                isset($appUrlParts['fragment']) ||
                                !in_array(($appUrlParts['path'] ?? ''), ['', '/'], true)
                            ) {
                                throw new RuntimeException('app_url pada config/mail.php harus berupa origin, misalnya http://localhost.');
                            }

                            $resetUrl = $appUrl . $baseUrl . '/auth/reset-password.php?token=' . rawurlencode($resetToken);
                            school_care_send_password_reset_link(
                                (string) $user['email'],
                                (string) $user['name'],
                                $resetUrl
                            );
                        } catch (Throwable $mailException) {
                            $invalidate = $pdo->prepare(
                                'UPDATE password_reset_challenges
                                 SET used_at = NOW()
                                 WHERE id = :id AND used_at IS NULL'
                            );
                            $invalidate->execute([':id' => (int) $record['id']]);
                            error_log('[School Care Forgot Password] Reset delivery failed: ' . $mailException->getMessage());
                        }
                    }

                    // Same message for existing and unknown accounts.
                    $successMessage = $genericResponse;
                }
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('[School Care Forgot Password] Challenge verification failed: ' . $exception->getMessage());
                unset($_SESSION['schoolcare_password_reset_challenge']);
                $challengeSession = null;
                $errorMessage = 'Tantangan tidak dapat diproses. Mulai kembali proses pemulihan.';
            }
        }
    } else {
        $errorMessage = 'Permintaan tidak dikenali.';
    }
}

if ($challenge === null && $challengeSession !== null) {
    try {
        $challenge = $loadChallenge();
        if ($challenge === null) {
            unset($_SESSION['schoolcare_password_reset_challenge']);
            $challengeSession = null;
        }
    } catch (Throwable $exception) {
        error_log('[School Care Forgot Password] Challenge lookup failed: ' . $exception->getMessage());
        $challenge = null;
    }
}

$csrfToken = generate_csrf_token();
$challengePattern = is_array($challenge)
    ? array_map('intval', explode(',', (string) $challenge['pattern']))
    : [];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#F4F7F9">
    <meta name="color-scheme" content="light dark">
    <title>Lupa Password | School Care</title>
    <script src="<?= e($baseUrl) ?>/assets/js/tampilan.js?v=3.1.0"></script>
    <link rel="stylesheet" href="<?= e($baseUrl) ?>/assets/css/tampilan.css?v=3.1.0">
    <link rel="stylesheet" href="<?= e($baseUrl) ?>/assets/css/auth.css?v=3.1.0">
    <link rel="stylesheet" href="<?= e($baseUrl) ?>/assets/css/password-reset.css?v=1.0.0">
    <style>
        .sc-memory-sequence { min-height:48px; display:flex; align-items:center; justify-content:center; gap:9px; margin:16px 0; padding:12px; border:1px solid #dbe5ec; border-radius:10px; background:#f8fafc; color:#102c4c; font-weight:700; letter-spacing:2px; }
        .sc-memory-grid { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:9px; margin:14px 0; }
        .sc-memory-tile { min-height:52px; border:1px solid #cbd5e1; border-radius:9px; background:#fff; color:#102c4c; font-size:17px; font-weight:700; cursor:pointer; }
        .sc-memory-tile:disabled { opacity:.45; cursor:not-allowed; }
        .sc-memory-progress { margin:8px 0; color:#64748b; text-align:center; font-size:13px; }
        .sc-memory-reset { width:100%; margin:7px 0 14px; padding:9px; border:1px solid #cbd5e1; border-radius:8px; background:transparent; color:inherit; cursor:pointer; }
        .sc-memory-tile:focus-visible, .sc-memory-reset:focus-visible { outline:3px solid #10afa7; outline-offset:2px; }
    </style>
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
            <h2 class="brand-title">Akses akun tetap <span>terlindungi.</span></h2>
            <p class="brand-description">Tantangan memori memiliki batas tiga percobaan pada setiap sesi. Verifikasi email tetap diperlukan untuk membuktikan kepemilikan akun.</p>
        </div>
        <div class="brand-footer">
            <img class="footer-seal" src="<?= e($logoUrl) ?>" alt="" width="54" height="54">
            <span>SMKN 1 Depok</span>
            <span>&copy; <?= date('Y') ?> School Care</span>
        </div>
    </section>
    <section class="login-section" aria-label="Pemulihan password">
        <div class="login-card">
            <div class="login-heading">
                <p class="eyebrow">PEMULIHAN AKUN</p>
                <h1>Lupa Password</h1>
                <p class="subtitle">Selesaikan tantangan singkat, lalu verifikasi tautan yang dikirim ke email akun.</p>
            </div>

            <?php if ($errorMessage !== ''): ?>
                <div class="alert alert-error" role="alert"><?= e($errorMessage) ?></div>
            <?php endif; ?>
            <?php if ($successMessage !== ''): ?>
                <div class="alert alert-success" role="status"><?= e($successMessage) ?></div>
            <?php endif; ?>

            <?php if (is_array($challenge)): ?>
                <form method="post" action="<?= e($baseUrl) ?>/auth/forgot-password.php" class="login-form" id="scMemoryForm">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="action" value="solve">
                    <input type="hidden" name="challenge_id" value="<?= (int) $challenge['id'] ?>">
                    <input type="hidden" name="answer" id="scMemoryAnswer" value="">
                    <p class="reset-help">Ingat urutan lima angka yang tampil, lalu pilih angka pada kotak sesuai urutan. Kesempatan tersisa: <strong><?= (int) $challenge['attempts_remaining'] ?>/3</strong>.</p>
                    <div class="sc-memory-sequence" id="scMemorySequence" aria-live="polite">Memuat urutan…</div>
                    <div class="sc-memory-progress" id="scMemoryProgress">Tunggu urutan ditampilkan.</div>
                    <div class="sc-memory-grid" id="scMemoryGrid">
                        <?php for ($number = 1; $number <= 9; $number++): ?>
                            <button type="button" class="sc-memory-tile" data-tile="<?= $number ?>" disabled><?= $number ?></button>
                        <?php endfor; ?>
                    </div>
                    <button type="button" class="sc-memory-reset" id="scMemoryClear" disabled>Ulangi pilihan</button>
                    <button type="submit" class="login-button" id="scMemorySubmit" disabled><span>Periksa Jawaban</span></button>
                </form>
            <?php else: ?>
                <form method="post" action="<?= e($baseUrl) ?>/auth/forgot-password.php" class="login-form">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="action" value="start">
                    <div class="form-group">
                        <label for="identifier">Username atau Email</label>
                        <div class="input-wrapper">
                            <input type="text" id="identifier" name="identifier" value="<?= e($identifier) ?>" placeholder="contoh: nama@sekolah.sch.id" autocomplete="username" maxlength="150" required>
                        </div>
                    </div>
                    <p class="reset-help">Tantangan berlaku 10 menit dan memiliki tiga kesempatan.</p>
                    <button type="submit" class="login-button"><span>Mulai Permainan</span></button>
                </form>
            <?php endif; ?>

            <p class="register-link"><a href="<?= e($loginUrl) ?>">Kembali ke Login</a></p>
            <p class="login-footer">Permainan bukan bukti kepemilikan akun. Tautan email hanya berlaku 15 menit dan sekali pakai.</p>
        </div>
    </section>
</main>
<?php if (is_array($challenge)): ?>
<script>
(() => {
    const pattern = <?= json_encode($challengePattern, JSON_THROW_ON_ERROR) ?>;
    const sequence = document.getElementById('scMemorySequence');
    const progress = document.getElementById('scMemoryProgress');
    const grid = document.getElementById('scMemoryGrid');
    const answer = document.getElementById('scMemoryAnswer');
    const submit = document.getElementById('scMemorySubmit');
    const clear = document.getElementById('scMemoryClear');
    const tiles = Array.from(grid.querySelectorAll('[data-tile]'));
    let selected = [];

    sequence.textContent = pattern.join('  →  ');
    window.setTimeout(() => {
        sequence.textContent = 'Sekarang susun urutannya';
        progress.textContent = 'Pilih lima angka dalam urutan yang sama.';
        tiles.forEach((tile) => { tile.disabled = false; });
        clear.disabled = false;
    }, 3500);

    const renderSelection = () => {
        progress.textContent = `Pilihan: ${selected.length}/5`;
        answer.value = selected.join(',');
        submit.disabled = selected.length !== 5;
        if (selected.length === 5) {
            progress.textContent = 'Urutan lengkap. Periksa jawaban.';
            tiles.forEach((tile) => { tile.disabled = true; });
        }
    };

    tiles.forEach((tile) => {
        tile.addEventListener('click', () => {
            if (selected.length >= 5) return;
            selected.push(Number(tile.dataset.tile));
            renderSelection();
        });
    });

    clear.addEventListener('click', () => {
        selected = [];
        tiles.forEach((tile) => { tile.disabled = false; });
        renderSelection();
    });
})();
</script>
<?php endif; ?>
</body>
</html>
