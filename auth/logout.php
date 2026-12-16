<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SCHOOL CARE - LOGOUT
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../includes/auth.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Method Not Allowed. Logout harus dilakukan melalui form POST.');
}

$csrfToken = $_POST['csrf_token'] ?? '';
if (!verify_csrf_token($csrfToken)) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=UTF-8');
    exit('Permintaan logout ditolak: CSRF token tidak valid.');
}

destroy_user_session();
header('Location: ' . SCHOOL_CARE_LOGIN_URL . '?logged_out=1', true, 302);
exit;
