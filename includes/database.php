<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SCHOOL CARE - DATABASE BOOTSTRAP
|--------------------------------------------------------------------------
| The application's existing config/database.php must create a PDO object
| named $pdo (or one of the supported aliases below).
|--------------------------------------------------------------------------
*/

$configFile = __DIR__ . '/../config/database.php';

if (!is_file($configFile)) {
    throw new RuntimeException(
        'File config/database.php tidak ditemukan. Periksa konfigurasi database.'
    );
}

require_once $configFile;

if (!function_exists('school_care_pdo')) {
    function school_care_pdo(): PDO
    {
        foreach (['pdo', 'db', 'conn', 'connection', 'koneksi'] as $key) {
            if (isset($GLOBALS[$key]) && $GLOBALS[$key] instanceof PDO) {
                $pdo = $GLOBALS[$key];
                $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
                return $pdo;
            }
        }

        throw new RuntimeException(
            'Koneksi PDO tidak ditemukan. Pastikan config/database.php membuat variabel $pdo.'
        );
    }
}
