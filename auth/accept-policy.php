<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/function.php';

check_session_timeout();

if (!is_logged_in()) {
    header('Location: ' . SCHOOL_CARE_LOGIN_URL, true, 302);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method Not Allowed.');
}

$csrfToken = $_POST['csrf_token'] ?? '';
if (!is_string($csrfToken) || !verify_csrf_token($csrfToken)) {
    http_response_code(403);
    exit('Permintaan ditolak: CSRF token tidak valid.');
}

if (($_POST['policy_confirmed'] ?? '') !== '1') {
    http_response_code(422);
    exit('Persetujuan wajib dicentang sebelum melanjutkan.');
}

if (($_POST['policy_version'] ?? '') !== SCHOOL_CARE_POLICY_VERSION) {
    http_response_code(409);
    exit('Versi kebijakan tidak sesuai. Muat ulang halaman kebijakan.');
}

try {
    $user = auth_validate_current_session();
    if ($user === null) {
        destroy_user_session();
        header('Location: ' . SCHOOL_CARE_LOGIN_URL . '?session_invalid=1', true, 303);
        exit;
    }

    $pdo = school_care_pdo();
    $statement = $pdo->prepare(
        'UPDATE users
         SET policy_accepted_version = :policy_version,
             policy_accepted_at = NOW()
         WHERE id = :user_id
           AND is_active = 1
           AND deleted_at IS NULL'
    );
    $statement->execute([
        ':policy_version' => SCHOOL_CARE_POLICY_VERSION,
        ':user_id' => (int) $user['id'],
    ]);

    if ($statement->rowCount() !== 1) {
        // MySQL can return zero affected rows if the value was already current.
        $verify = $pdo->prepare(
            'SELECT policy_accepted_version
             FROM users
             WHERE id = :user_id AND is_active = 1 AND deleted_at IS NULL'
        );
        $verify->execute([':user_id' => (int) $user['id']]);
        if ($verify->fetchColumn() !== SCHOOL_CARE_POLICY_VERSION) {
            throw new RuntimeException('Persetujuan kebijakan tidak tersimpan.');
        }
    }

    $_SESSION['policy_accepted_version'] = SCHOOL_CARE_POLICY_VERSION;
    regenerate_csrf_token();
    header('Location: ' . SCHOOL_CARE_DASHBOARD_URL, true, 303);
    exit;
} catch (Throwable $exception) {
    error_log('[School Care Policy Acceptance] ' . $exception->getMessage());
    http_response_code(500);
    exit('Persetujuan kebijakan gagal disimpan. Silakan coba kembali.');
}
