<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SCHOOL CARE - GLOBAL HEADER
|--------------------------------------------------------------------------
| Panggil setelah autentikasi dan pemeriksaan role halaman.
| File ini membuka dokumen HTML dan wrapper aplikasi.
| Tutup dengan includes/footer.php.
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/function.php';
require_once __DIR__ . '/csrf.php';

$pageTitle = isset($pageTitle) && is_string($pageTitle) && trim($pageTitle) !== ''
    ? trim($pageTitle)
    : 'Dashboard';

$pageDescription = isset($pageDescription) && is_string($pageDescription)
    ? trim($pageDescription)
    : 'Sistem Informasi School Care';

$headerBaseUrl = rtrim((string) SCHOOL_CARE_BASE_URL, '/');
$headerCssUrl = $headerBaseUrl . '/assets/css';
$headerJsUrl = $headerBaseUrl . '/assets/js';

$headerUserName = current_user_name() ?? 'Pengguna';
$headerUserRole = current_user_role() ?? 'user';

$headerRoleLabels = [
    'admin' => 'Administrator',
    'technician' => 'Teknisi',
    'user' => 'Pengguna',
];

$headerRoleLabel = $headerRoleLabels[$headerUserRole] ?? 'Pengguna';

$headerUserInitial = 'P';

if (preg_match('/^./us', $headerUserName, $initialMatch) === 1) {
    $headerUserInitial = function_exists('mb_strtoupper')
        ? mb_strtoupper($initialMatch[0], 'UTF-8')
        : strtoupper($initialMatch[0]);
}

// Hanya menerima nama file stylesheet sederhana.
$pageCssName = isset($pageCss)
    && is_string($pageCss)
    && preg_match('/\A[a-zA-Z0-9_-]+\z/', $pageCss) === 1
        ? $pageCss
        : '';

?>

<!DOCTYPE html>
<html lang="id" data-theme="light">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta name="description"
          content="<?= e($pageDescription) ?>">

    <title><?= e($pageTitle) ?> | School Care</title>

    <script>
    (() => {
        try {

            const savedAppearance = JSON.parse(
                localStorage.getItem('schoolCare.appearance.v1') || '{}'
            );

            document.documentElement.setAttribute(
                'data-theme',
                savedAppearance && savedAppearance.theme === 'dark' ? 'dark' : 'light'
            );

        } catch (error) {

            document.documentElement.setAttribute(
                'data-theme',
                'light'
            );

        }
    })();
    </script>

    <link rel="stylesheet"
          href="<?= e($headerCssUrl) ?>/style.css">

    <link rel="stylesheet"
          href="<?= e($headerCssUrl) ?>/layout.css">

    <?php if ($pageCssName !== ''): ?>

        <link rel="stylesheet"
              href="<?= e($headerCssUrl) ?>/<?= e($pageCssName) ?>.css">

    <?php endif; ?>

    <script src="<?= e($headerJsUrl) ?>/theme.js" defer></script>

</head>

<body>

<div class="app-layout">

    <?php require __DIR__ . '/sidebar.php'; ?>

    <div
        class="sidebar-overlay"
        id="sidebarOverlay"
        aria-hidden="true"
    ></div>

    <div class="main-wrapper">

        <header class="topbar">

            <div class="topbar-left">

                <button
                    type="button"
                    class="sidebar-toggle"
                    id="sidebarToggle"
                    aria-label="Buka navigasi"
                    aria-expanded="false"
                    aria-controls="sidebar"
                >☰</button>

                <div class="topbar-heading">

                    <h1 class="topbar-title">
                        <?= e($pageTitle) ?>
                    </h1>

                    <p class="topbar-description">
                        <?= e($pageDescription) ?>
                    </p>

                </div>

            </div>

            <div class="topbar-actions">

                <button
                    type="button"
                    class="theme-toggle"
                    id="themeToggle"
                    aria-label="Ganti tema"
                    aria-pressed="false"
                    title="Ganti Light/Dark Mode"
                >
                    <span class="theme-icon-light" aria-hidden="true">☀</span>
                    <span class="theme-icon-dark" aria-hidden="true">☾</span>
                </button>

                <div class="topbar-user">

                    <div class="user-avatar">
                        <?= e($headerUserInitial) ?>
                    </div>

                    <div class="user-info">

                        <span class="user-name">
                            <?= e($headerUserName) ?>
                        </span>

                        <span class="user-role">
                            <?= e($headerRoleLabel) ?>
                        </span>

                    </div>

                </div>

            </div>

        </header>

        <!-- Konten halaman dimulai di sini. -->