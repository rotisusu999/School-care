<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SCHOOL CARE - SESSION CONFIGURATION
|--------------------------------------------------------------------------
| Set SCHOOL_CARE_BASE_URL in the server environment if the project is not
| installed at /school-care. Use an empty value when installed at the domain
| root, for example: SCHOOL_CARE_BASE_URL="".
|--------------------------------------------------------------------------
*/

if (!defined('SESSION_TIMEOUT')) {
    define('SESSION_TIMEOUT', 1800); // 30 minutes of inactivity.
}

if (!defined('SESSION_MAX_LIFETIME')) {
    define('SESSION_MAX_LIFETIME', 28800); // 8 hours maximum session age.
}

if (!defined('SCHOOL_CARE_BASE_URL')) {
    $configuredBaseUrl = getenv('SCHOOL_CARE_BASE_URL');

    if ($configuredBaseUrl === false) {
        $configuredBaseUrl = '/school-care';
    }

    $configuredBaseUrl = trim((string) $configuredBaseUrl);

    if ($configuredBaseUrl === '' || $configuredBaseUrl === '/') {
        $configuredBaseUrl = '';
    } else {
        $configuredBaseUrl = '/' . trim($configuredBaseUrl, '/');
    }

    if (
        strpos($configuredBaseUrl, '..') !== false ||
        preg_match('/[\x00-\x20?#]/', $configuredBaseUrl)
    ) {
        throw new InvalidArgumentException(
            'SCHOOL_CARE_BASE_URL tidak valid.'
        );
    }

    define('SCHOOL_CARE_BASE_URL', $configuredBaseUrl);
}

if (!defined('SESSION_COOKIE_PATH')) {
    define(
        'SESSION_COOKIE_PATH',
        SCHOOL_CARE_BASE_URL === ''
            ? '/'
            : SCHOOL_CARE_BASE_URL . '/'
    );
}

/*
|--------------------------------------------------------------------------
| START SESSION SAFELY
|--------------------------------------------------------------------------
*/

if (session_status() === PHP_SESSION_DISABLED) {
    throw new RuntimeException('Session PHP tidak tersedia pada server.');
}

if (session_status() === PHP_SESSION_NONE) {
    // Prevent session IDs from being accepted through URLs.
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.gc_maxlifetime', (string) SESSION_MAX_LIFETIME);

    // Use an application-specific cookie name to avoid collisions with
    // other PHP projects running on the same localhost domain.
    session_name('SCHOOLCARESESSID');

    $isHttps = isset($_SERVER['HTTPS'])
        && $_SERVER['HTTPS'] !== ''
        && strtolower((string) $_SERVER['HTTPS']) !== 'off';

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => SESSION_COOKIE_PATH,
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    if (!session_start()) {
        throw new RuntimeException('Gagal memulai session School Care.');
    }
}
