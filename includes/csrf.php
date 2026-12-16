<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/function.php';

/** Return a CSRF hidden input for POST forms. */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(generate_csrf_token()) . '">';
}

/** Require a valid CSRF-protected POST request or stop with an HTTP error. */
function csrf_require_valid(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        exit('Method Not Allowed.');
    }

    $token = $_POST['csrf_token'] ?? '';

    if (!verify_csrf_token($token)) {
        http_response_code(403);
        exit('Permintaan ditolak: CSRF token tidak valid.');
    }
}
