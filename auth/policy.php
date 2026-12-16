<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/function.php';

check_session_timeout();

if (!is_logged_in()) {
    header('Location: ' . SCHOOL_CARE_LOGIN_URL, true, 302);
    exit;
}

try {
    $user = auth_validate_current_session();
} catch (Throwable $exception) {
    error_log('[School Care Policy] Session validation failed: ' . $exception->getMessage());
    http_response_code(503);
    exit('Layanan autentikasi sementara tidak tersedia.');
}

if ($user === null) {
    destroy_user_session();
    header('Location: ' . SCHOOL_CARE_LOGIN_URL . '?session_invalid=1', true, 302);
    exit;
}

if (($user['policy_accepted_version'] ?? null) === SCHOOL_CARE_POLICY_VERSION) {
    header('Location: ' . SCHOOL_CARE_DASHBOARD_URL, true, 303);
    exit;
}

$baseUrl = rtrim((string) SCHOOL_CARE_BASE_URL, '/');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#102C4C">
    <title>Kebijakan Penggunaan | SchoolCare</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; background: #F4F7F9; font-family: "Segoe UI", Arial, sans-serif; }
        .policy-page-brand { display:flex; align-items:center; gap:14px; padding:22px clamp(18px,4vw,52px); color:#102C4C; }
        .policy-page-brand img { width:54px; height:54px; object-fit:contain; }
        .policy-page-brand strong { font-size:20px; }
        .policy-page-brand span { display:block; margin-top:3px; color:#64748b; font-size:12px; letter-spacing:1px; }
    </style>
</head>
<body>
    <div class="policy-page-brand">
        <img src="<?= e($baseUrl) ?>/assets/image/school-care-logo.png" alt="Logo SchoolCare">
        <div><strong>SchoolCare</strong><span>SCHOOL IT SUPPORT &amp; HELPDESK</span></div>
    </div>
    <?php require __DIR__ . '/../includes/policy_modal.php'; ?>
</body>
</html>
