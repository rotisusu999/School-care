<?php

declare(strict_types=1);

/**
 * SCHOOL CARE - USER MANAGEMENT
 * Location: /school-care/users/index.php
 * Purpose : Admin-only user listing with search, role/status filters, and pagination.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/function.php';
require_once __DIR__ . '/../config/database.php';

require_login();

if (!function_exists('current_user_role') || current_user_role() !== 'admin') {
    http_response_code(403);
    exit('403 Forbidden: Anda tidak memiliki izin untuk mengakses halaman ini.');
}

if (!isset($pdo) || !$pdo instanceof PDO) {
    http_response_code(500);
    exit('Konfigurasi database tidak menghasilkan koneksi PDO yang valid.');
}

$baseUrl = defined('SCHOOL_CARE_BASE_URL')
    ? rtrim((string) SCHOOL_CARE_BASE_URL, '/')
    : '/school-care';

$escape = static function (mixed $value): string {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};

$allowedRoles = ['admin', 'technician', 'user'];
$allowedStatuses = ['active', 'inactive'];
$showArchived = (string) ($_GET['archived'] ?? '') === '1';
$actionError = $_SESSION['user_action_error'] ?? '';
unset($_SESSION['user_action_error']);

$keyword = trim((string) ($_GET['q'] ?? ''));
$roleFilter = (string) ($_GET['role'] ?? '');
$statusFilter = (string) ($_GET['status'] ?? '');
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
$page = ($page !== false && $page !== null) ? max(1, $page) : 1;

if (!in_array($roleFilter, $allowedRoles, true)) {
    $roleFilter = '';
}

if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

$perPage = 10;
$offset = ($page - 1) * $perPage;
$conditions = [$showArchived ? 'deleted_at IS NOT NULL' : 'deleted_at IS NULL'];
$params = [];

if ($keyword !== '') {
    $conditions[] = '(name LIKE :search_name OR username LIKE :search_username OR email LIKE :search_email)';
    $searchTerm = '%' . $keyword . '%';
    $params[':search_name'] = $searchTerm;
    $params[':search_username'] = $searchTerm;
    $params[':search_email'] = $searchTerm;
}

if ($roleFilter !== '') {
    $conditions[] = 'role = :role';
    $params[':role'] = $roleFilter;
}

if ($statusFilter === 'active') {
    $conditions[] = 'is_active = 1';
} elseif ($statusFilter === 'inactive') {
    $conditions[] = 'is_active = 0';
}

$whereSql = $conditions !== [] ? ' WHERE ' . implode(' AND ', $conditions) : '';

$totalUsers = 0;
$activeUsers = 0;
$inactiveUsers = 0;
$totalPages = 1;
$users = [];
$databaseError = null;

try {
    // Summary cards are global counts, independent of the current filters.
    $summaryStmt = $pdo->query(
        'SELECT
            COUNT(*) AS total_users,
            COALESCE(SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END), 0) AS active_users,
            COALESCE(SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END), 0) AS inactive_users
         FROM users WHERE deleted_at IS NULL'
    );
    $summary = $summaryStmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $totalUsers = (int) ($summary['total_users'] ?? 0);
    $activeUsers = (int) ($summary['active_users'] ?? 0);
    $inactiveUsers = (int) ($summary['inactive_users'] ?? 0);

    // Count filtered rows before loading the requested page.
    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM users' . $whereSql);
    foreach ($params as $placeholder => $value) {
        $countStmt->bindValue($placeholder, $value, PDO::PARAM_STR);
    }
    $countStmt->execute();
    $filteredUsers = (int) $countStmt->fetchColumn();

    $totalPages = max(1, (int) ceil($filteredUsers / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $sql = 'SELECT id, name, username, email, phone, role, is_active, deleted_at, last_login_at, created_at
            FROM users' . $whereSql . '
            ORDER BY id DESC
            LIMIT :limit OFFSET :offset';

    $usersStmt = $pdo->prepare($sql);
    foreach ($params as $placeholder => $value) {
        $usersStmt->bindValue($placeholder, $value, PDO::PARAM_STR);
    }
    $usersStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $usersStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $usersStmt->execute();
    $users = $usersStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $exception) {
    error_log('[School Care] User management error: ' . $exception->getMessage());
    $databaseError = 'Data pengguna belum dapat dimuat. Periksa koneksi database dan struktur tabel users.';
}

$filteredUsers = isset($filteredUsers) ? (int) $filteredUsers : 0;
$firstItem = $filteredUsers > 0 ? $offset + 1 : 0;
$lastItem = min($offset + $perPage, $filteredUsers);

$roleLabels = [
    'admin' => 'Administrator',
    'technician' => 'Technician',
    'user' => 'User',
];

$buildPageUrl = static function (int $targetPage) use ($keyword, $roleFilter, $statusFilter, $showArchived): string {
    $query = ['page' => $targetPage];
    if ($showArchived) { $query['archived'] = '1'; }

    if ($keyword !== '') {
        $query['q'] = $keyword;
    }
    if ($roleFilter !== '') {
        $query['role'] = $roleFilter;
    }
    if ($statusFilter !== '') {
        $query['status'] = $statusFilter;
    }

    return '?' . http_build_query($query);
};

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Manajemen pengguna School Care">
    <title>Manajemen Pengguna | School Care</title>
    <style>
        :root {
            color-scheme: dark;
            --sc-page: #0B1120;
            --sc-surface: #131D30;
            --sc-heading: #F1F5F9;
            --sc-text: #D2DCE9;
            --sc-muted: #91A0B5;
            --sc-border: #26354B;
            --sc-teal: #0F9F9A;
            --sc-brand: #22D3EE;
            --sc-purple: #7C3AED;
            --sc-green-bg: #12382F;
            --sc-green: #54D6A0;
            --sc-red-bg: #421F2A;
            --sc-red: #FF8A9A;
            --sc-shadow: 0 10px 28px rgba(0, 0, 0, .16);
        }

        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            background: var(--sc-page);
            color: var(--sc-text);
            font-family: Inter, "Segoe UI", Arial, sans-serif;
        }
        .sc-users-main {
            flex: 1;
            min-width: 0;
            padding: 34px clamp(18px, 3vw, 42px);
        }
        .sc-users-container { width: 100%; max-width: 1440px; margin: 0 auto; }
        .sc-breadcrumb {
            display: flex;
            align-items: center;
            gap: 9px;
            margin-bottom: 18px;
            color: var(--sc-muted);
            font-size: 13px;
        }
        .sc-breadcrumb a { color: var(--sc-teal); text-decoration: none; }
        .sc-page-heading {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 18px;
            margin-bottom: 26px;
        }
        .sc-eyebrow {
            margin: 0 0 7px;
            color: var(--sc-teal);
            font-size: 11px;
            font-weight: 800;
            letter-spacing: .13em;
            text-transform: uppercase;
        }
        .sc-page-heading h1 {
            margin: 0;
            color: var(--sc-heading);
            font-size: clamp(27px, 3vw, 34px);
            letter-spacing: -.04em;
            line-height: 1.15;
        }
        .sc-page-heading p { margin: 9px 0 0; color: var(--sc-muted); font-size: 14px; }
        .sc-back-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            min-height: 40px;
            padding: 0 14px;
            border: 1px solid var(--sc-border);
            border-radius: 10px;
            background: var(--sc-surface);
            color: var(--sc-heading);
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
            white-space: nowrap;
        }
        .sc-stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 22px;
        }
        .sc-stat-card {
            display: flex;
            align-items: center;
            gap: 15px;
            min-height: 104px;
            padding: 19px 20px;
            border: 1px solid var(--sc-border);
            border-radius: 15px;
            background: var(--sc-surface);
            box-shadow: var(--sc-shadow);
        }
        .sc-stat-icon {
            display: grid;
            width: 44px;
            height: 44px;
            flex: 0 0 44px;
            place-items: center;
            border-radius: 13px;
            background: #1D3448;
            color: var(--sc-teal);
            font-size: 20px;
            font-weight: 800;
        }
        .sc-stat-card:nth-child(2) .sc-stat-icon { background: var(--sc-green-bg); color: var(--sc-green); }
        .sc-stat-card:nth-child(3) .sc-stat-icon { background: var(--sc-red-bg); color: var(--sc-red); }
        .sc-stat-label { display: block; margin-bottom: 5px; color: var(--sc-muted); font-size: 12px; font-weight: 600; }
        .sc-stat-value { color: var(--sc-heading); font-size: 25px; font-weight: 800; line-height: 1; }
        .sc-panel {
            overflow: hidden;
            border: 1px solid var(--sc-border);
            border-radius: 16px;
            background: var(--sc-surface);
            box-shadow: var(--sc-shadow);
        }
        .sc-panel-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 21px 23px 16px;
        }
        .sc-panel-header h2 { margin: 0; color: var(--sc-heading); font-size: 17px; }
        .sc-panel-header p { margin: 5px 0 0; color: var(--sc-muted); font-size: 12px; }
        .sc-filter-form {
            display: grid;
            grid-template-columns: minmax(210px, 1.6fr) minmax(145px, .8fr) minmax(145px, .8fr) auto auto;
            gap: 10px;
            padding: 0 23px 19px;
        }
        .sc-field, .sc-select {
            width: 100%;
            min-height: 42px;
            padding: 0 12px;
            border: 1px solid #34465F;
            border-radius: 9px;
            outline: none;
            background: #0F1929;
            color: var(--sc-text);
            font: inherit;
            font-size: 13px;
        }
        .sc-field:focus, .sc-select:focus { border-color: var(--sc-brand); box-shadow: 0 0 0 3px rgba(16, 175, 167, .12); }
        .sc-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 42px;
            padding: 0 16px;
            border: 1px solid transparent;
            border-radius: 9px;
            background: var(--sc-teal);
            color: white;
            cursor: pointer;
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
            white-space: nowrap;
        }
        .sc-button-secondary { border-color: var(--sc-border); background: #172438; color: var(--sc-text); }
        .sc-table-wrap { width: 100%; overflow-x: auto; border-top: 1px solid var(--sc-border); }
        .sc-users-table { width: 100%; min-width: 760px; border-collapse: collapse; text-align: left; }
        .sc-users-table th {
            padding: 13px 18px;
            background: #172438;
            color: #91A0B5;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: .09em;
            text-transform: uppercase;
            white-space: nowrap;
        }
        .sc-users-table td {
            padding: 15px 18px;
            border-top: 1px solid #26354B;
            color: var(--sc-text);
            font-size: 13px;
            vertical-align: middle;
        }
        .sc-user-cell { display: flex; align-items: center; gap: 11px; min-width: 210px; }
        .sc-avatar {
            display: grid;
            width: 37px;
            height: 37px;
            flex: 0 0 37px;
            place-items: center;
            border-radius: 12px;
            background: #30234F;
            color: #C4B5FD;
            font-size: 13px;
            font-weight: 800;
            text-transform: uppercase;
        }
        .sc-user-name { display: block; color: var(--sc-heading); font-size: 13px; font-weight: 750; }
        .sc-user-handle { display: block; margin-top: 3px; color: var(--sc-muted); font-size: 11px; }
        .sc-role, .sc-status {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 9px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 750;
            white-space: nowrap;
        }
        .sc-role-admin { background: #30234F; color: #C4B5FD; }
        .sc-role-technician { background: #18374D; color: #7DD3FC; }
        .sc-role-user { background: #263447; color: #C0CBD9; }
        .sc-status-active { background: var(--sc-green-bg); color: var(--sc-green); }
        .sc-status-inactive { background: var(--sc-red-bg); color: var(--sc-red); }
        .sc-status-dot { width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
        .sc-date { color: var(--sc-muted); white-space: nowrap; }
        .sc-empty, .sc-error { padding: 34px 20px; text-align: center; color: var(--sc-muted); font-size: 13px; }
        .sc-error { margin: 0 23px 18px; border: 1px solid #6A3340; border-radius: 10px; background: #321D29; color: #FFB3BD; text-align: left; }
        .sc-row-actions { display:flex; flex-wrap:wrap; gap:6px; align-items:center; }
        .sc-row-actions form { margin:0; }
        .sc-row-actions .sc-button { padding:7px 9px; font-size:11px; min-height:30px; }
        .sc-panel-header-actions { display:flex; gap:8px; flex-wrap:wrap; }
        .sc-alert { margin:0 23px 16px; padding:12px 14px; border-radius:9px; background:#e0f2fe; color:#075985; font-size:13px; }
        .sc-alert.error { background:#fff1f2; color:#9f1239; }
        .sc-panel-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            padding: 15px 22px;
            border-top: 1px solid var(--sc-border);
            color: var(--sc-muted);
            font-size: 12px;
        }
        .sc-pagination { display: flex; align-items: center; gap: 6px; }
        .sc-page-link {
            display: grid;
            min-width: 31px;
            height: 31px;
            padding: 0 8px;
            place-items: center;
            border: 1px solid var(--sc-border);
            border-radius: 8px;
            background: #172438;
            color: var(--sc-text);
            font-size: 12px;
            text-decoration: none;
        }
        .sc-page-link-current { border-color: var(--sc-teal); background: var(--sc-teal); color: white; }
        .sc-page-link-disabled { opacity: .4; pointer-events: none; }
        /* -------------------------------------------------------------
           SCHOOL CARE SHARED SIDEBAR
           This page reuses the existing includes/sidebar.php markup.
           Keep these selectors aligned with the classes in that file.
        -------------------------------------------------------------- */
        .sidebar {
            position: sticky;
            top: 0;
            display: flex;
            flex: 0 0 276px;
            flex-direction: column;
            width: 276px;
            height: 100vh;
            min-height: 100vh;
            overflow-y: auto;
            padding: 24px 16px 18px;
            border-right: 1px solid #1E2B40;
            background: #0B1120;
            color: #D2DCE9;
        }
        .sidebar-brand { padding: 0 8px 24px; border-bottom: 1px solid #1E2B40; }
        .brand-link {
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 0;
            color: inherit;
            text-decoration: none;
        }
        .brand-logo {
            display: block;
            width: 42px;
            height: 42px;
            flex: 0 0 42px;
            object-fit: contain;
        }
        .brand-text { color: #F1F5F9; font-size: 17px; font-weight: 800; letter-spacing: -.02em; line-height: 1.2; }
        .brand-description { margin-top: 4px; color: #91A0B5; font-size: 11px; line-height: 1.3; }
        .sidebar-nav { display: flex; flex: 1; flex-direction: column; gap: 25px; padding-top: 25px; }
        .nav-section { display: flex; flex-direction: column; gap: 6px; }
        .nav-section-title {
            padding: 0 12px 8px;
            color: #74849B;
            font-size: 10px;
            font-weight: 800;
            letter-spacing: .12em;
            line-height: 1.4;
            text-transform: uppercase;
        }
        .sidebar .nav-link {
            display: flex;
            align-items: center;
            gap: 12px;
            min-height: 43px;
            padding: 10px 12px;
            border: 1px solid transparent;
            border-radius: 10px;
            color: #A8B5C8;
            font-size: 13px;
            font-weight: 600;
            line-height: 1.35;
            text-decoration: none;
            transition: background .15s ease, color .15s ease, border-color .15s ease;
        }
        .sidebar .nav-link span:first-child {
            display: inline-grid;
            width: 20px;
            flex: 0 0 20px;
            place-items: center;
            color: #91A0B5;
            font-size: 16px;
        }
        .sidebar .nav-link:hover {
            border-color: #2A3A52;
            background: #131F33;
            color: #F1F5F9;
        }
        .sidebar .nav-link.active {
            border-color: rgba(124, 58, 237, .30);
            background: rgba(124, 58, 237, .17);
            color: #D7C7FF;
        }
        .sidebar .nav-link.active span:first-child { color: #A78BFA; }
        .sidebar-footer {
            display: flex;
            flex-direction: column;
            gap: 5px;
            margin-top: 24px;
            padding: 17px 10px 0;
            border-top: 1px solid #1E2B40;
            color: #91A0B5;
            font-size: 11px;
            line-height: 1.4;
        }
        .sidebar-footer > div:first-child { color: #D2DCE9; font-size: 12px; font-weight: 700; }
        .sidebar-logout-form { margin-top: 12px; }
        .sidebar .sidebar-logout {
            display: flex;
            align-items: center;
            gap: 10px;
            width: 100%;
            min-height: 38px;
            padding: 8px 10px;
            border-radius: 9px;
            color: #FCA5A5;
            font-size: 12px;
            font-weight: 650;
        }
        .sidebar .sidebar-logout:hover { background: rgba(239, 68, 68, .10) !important; }

        .sc-row-actions { display:flex; flex-wrap:wrap; gap:6px; align-items:center; }
        .sc-row-actions form { margin:0; }
        .sc-row-actions .sc-button { padding:7px 9px; font-size:11px; min-height:30px; }
        .sc-panel-header-actions { display:flex; gap:8px; flex-wrap:wrap; }
        .sc-alert { margin:0 23px 16px; padding:12px 14px; border-radius:9px; background:#e0f2fe; color:#075985; font-size:13px; }
        .sc-alert.error { background:#fff1f2; color:#9f1239; }
        @media (max-width: 920px) {
            .sc-filter-form { grid-template-columns: 1fr 1fr; }
            .sc-filter-form .sc-field { grid-column: 1 / -1; }
            .sc-stats { gap: 10px; }
            .sc-stat-card { padding: 15px; }
        }
        @media (max-width: 640px) {
            body { flex-direction: column; }
            .sidebar {
                position: relative;
                top: auto;
                width: 100%;
                height: auto;
                min-height: 0;
                flex: 0 0 auto;
                overflow: visible;
                padding: 16px;
                border-right: 0;
                border-bottom: 1px solid #1E2B40;
            }
            .sidebar-brand { padding: 0 4px 14px; }
            .brand-logo { width: 38px; height: 38px; flex-basis: 38px; }
            .sidebar-nav {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 12px;
                padding-top: 15px;
            }
            .nav-section { min-width: 0; }
            .sidebar .nav-link { min-height: 40px; padding: 8px 9px; font-size: 12px; }
            .sidebar-footer { margin-top: 14px; padding-top: 12px; }
            .sc-users-main { padding: 22px 14px; }
            .sc-page-heading { align-items: flex-start; flex-direction: column; }
            .sc-stats { grid-template-columns: 1fr; }
            .sc-stat-card { min-height: 82px; }
            .sc-panel-header { padding: 18px 16px 14px; }
            .sc-filter-form { grid-template-columns: 1fr; padding: 0 16px 16px; }
            .sc-filter-form .sc-field { grid-column: auto; }
            .sc-panel-footer { align-items: flex-start; flex-direction: column; padding: 14px 16px; }
        }
    </style>
</head>
<body>
<?php require_once __DIR__ . '/../includes/sidebar.php'; ?>

<main class="sc-users-main">
    <div class="sc-users-container">
        <div class="sc-breadcrumb">
            <a href="<?= $escape($baseUrl) ?>/dashboard/index.php">Dashboard</a>
            <span aria-hidden="true">/</span>
            <span>Manajemen Pengguna</span>
        </div>

        <header class="sc-page-heading">
            <div>
                <p class="sc-eyebrow">Administration</p>
                <h1>Manajemen Pengguna</h1>
                <p>Kelola dan pantau akun yang terdaftar di School Care.</p>
            </div>
            <div class="sc-panel-header-actions">
                <a class="sc-button" href="<?= $escape($baseUrl) ?>/users/create.php">＋ Tambah Akun</a>
                <a class="sc-back-link" href="<?= $escape($baseUrl) ?>/dashboard/index.php">&larr; Dashboard</a>
            </div>
        </header>

        <section class="sc-stats" aria-label="Ringkasan pengguna">
            <article class="sc-stat-card">
                <span class="sc-stat-icon" aria-hidden="true">♙</span>
                <div><span class="sc-stat-label">Total Pengguna</span><strong class="sc-stat-value"><?= number_format($totalUsers, 0, ',', '.') ?></strong></div>
            </article>
            <article class="sc-stat-card">
                <span class="sc-stat-icon" aria-hidden="true">✓</span>
                <div><span class="sc-stat-label">Akun Aktif</span><strong class="sc-stat-value"><?= number_format($activeUsers, 0, ',', '.') ?></strong></div>
            </article>
            <article class="sc-stat-card">
                <span class="sc-stat-icon" aria-hidden="true">!</span>
                <div><span class="sc-stat-label">Akun Nonaktif</span><strong class="sc-stat-value"><?= number_format($inactiveUsers, 0, ',', '.') ?></strong></div>
            </article>
        </section>

        <section class="sc-panel" aria-labelledby="sc-users-title">
            <div class="sc-panel-header">
                <div>
                    <h2 id="sc-users-title">Daftar Pengguna</h2>
                    <p>Data akun diambil langsung dari database School Care.</p>
                </div>
                <div class="sc-panel-header-actions">
                    <?php if ($showArchived): ?>
                        <a class="sc-button sc-button-secondary" href="<?= $escape($baseUrl) ?>/users/index.php">Akun Aktif / Nonaktif</a>
                    <?php else: ?>
                        <a class="sc-button sc-button-secondary" href="<?= $escape($baseUrl) ?>/users/index.php?archived=1">Lihat Arsip</a>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (is_string($actionError) && $actionError !== ''): ?><div class="sc-alert error" role="alert"><?= $escape($actionError) ?></div><?php endif; ?>
            <?php if (($_GET['result'] ?? '') === 'saved' || ($_GET['result'] ?? '') === 'updated'): ?><div class="sc-alert" role="status">Perubahan akun berhasil disimpan.</div><?php endif; ?>

            <form class="sc-filter-form" method="get" action="">
                <?php if ($showArchived): ?><input type="hidden" name="archived" value="1"><?php endif; ?>
                <input
                    class="sc-field"
                    type="search"
                    name="q"
                    value="<?= $escape($keyword) ?>"
                    placeholder="Cari nama, username, atau email..."
                    aria-label="Cari pengguna"
                >
                <select class="sc-select" name="role" aria-label="Filter role">
                    <option value="">Semua Role</option>
                    <option value="admin" <?= $roleFilter === 'admin' ? 'selected' : '' ?>>Administrator</option>
                    <option value="technician" <?= $roleFilter === 'technician' ? 'selected' : '' ?>>Technician</option>
                    <option value="user" <?= $roleFilter === 'user' ? 'selected' : '' ?>>User</option>
                </select>
                <select class="sc-select" name="status" aria-label="Filter status akun">
                    <option value="">Semua Status</option>
                    <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Aktif</option>
                    <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Nonaktif</option>
                </select>
                <button class="sc-button" type="submit">Terapkan</button>
                <a class="sc-button sc-button-secondary" href="<?= $escape($baseUrl) ?>/users/index.php">Reset</a>
            </form>

            <?php if ($databaseError !== null): ?>
                <div class="sc-error" role="alert"><?= $escape($databaseError) ?></div>
            <?php else: ?>
                <div class="sc-table-wrap">
                    <table class="sc-users-table">
                        <thead>
                            <tr>
                                <th scope="col">Pengguna</th>
                                <th scope="col">Email</th>
                                <th scope="col">Role</th>
                                <th scope="col">Status</th>
                                <th scope="col">Tanggal Bergabung</th>
                                <th scope="col">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if ($users === []): ?>
                            <tr><td class="sc-empty" colspan="6">Tidak ada pengguna yang cocok dengan pencarian atau filter.</td></tr>
                        <?php else: ?>
                            <?php foreach ($users as $user): ?>
                                <?php
                                    $userName = (string) ($user['name'] ?? 'Tanpa nama');
                                    $userRole = (string) ($user['role'] ?? 'user');
                                    $isActive = (int) ($user['is_active'] ?? 0) === 1;
                                    $isArchived = !empty($user['deleted_at']);
                                    $initial = function_exists('mb_substr')
                                        ? mb_substr($userName, 0, 1, 'UTF-8')
                                        : substr($userName, 0, 1);
                                    $createdAt = '—';
                                    if (!empty($user['created_at'])) {
                                        try {
                                            $createdAt = (new DateTime((string) $user['created_at']))->format('d M Y');
                                        } catch (Throwable) {
                                            $createdAt = '—';
                                        }
                                    }
                                    $roleClass = in_array($userRole, $allowedRoles, true) ? $userRole : 'user';
                                ?>
                                <tr>
                                    <td>
                                        <div class="sc-user-cell">
                                            <span class="sc-avatar" aria-hidden="true"><?= $escape($initial) ?></span>
                                            <span>
                                                <strong class="sc-user-name"><?= $escape($userName) ?></strong>
                                                <span class="sc-user-handle">@<?= $escape($user['username'] ?? '-') ?></span>
                                            </span>
                                        </div>
                                    </td>
                                    <td><?= $escape($user['email'] ?? '-') ?></td>
                                    <td><span class="sc-role sc-role-<?= $escape($roleClass) ?>"><?= $escape($roleLabels[$userRole] ?? ucfirst($userRole)) ?></span></td>
                                    <td>
                                        <span class="sc-status <?= $isActive ? 'sc-status-active' : 'sc-status-inactive' ?>">
                                            <span class="sc-status-dot" aria-hidden="true"></span>
                                            <?= $isArchived ? 'Diarsipkan' : ($isActive ? 'Aktif' : 'Nonaktif') ?>
                                        </span>
                                    </td>
                                    <td class="sc-date">
                                        <?= $escape($createdAt) ?>
                                        <span class="sc-user-handle">Login: <?= $escape($user['last_login_at'] ?? 'Belum pernah') ?></span>
                                    </td>
                                    <td>
                                        <div class="sc-row-actions">
                                            <?php if (!$isArchived && $userRole !== 'admin'): ?>
                                                <a class="sc-button sc-button-secondary" href="<?= $escape($baseUrl) ?>/users/edit.php?id=<?= (int)$user['id'] ?>">Edit</a>
                                                <form method="post" action="<?= $escape($baseUrl) ?>/users/action.php">
                                                    <input type="hidden" name="csrf_token" value="<?= $escape(generate_csrf_token()) ?>">
                                                    <input type="hidden" name="user_id" value="<?= (int)$user['id'] ?>">
                                                    <input type="hidden" name="action" value="toggle">
                                                    <button class="sc-button sc-button-secondary" type="submit"><?= $isActive ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                                                </form>
                                                <form method="post" action="<?= $escape($baseUrl) ?>/users/action.php" onsubmit="return confirm('Arsipkan akun ini? Akun tidak dapat login sampai dipulihkan dan diaktifkan kembali.');">
                                                    <input type="hidden" name="csrf_token" value="<?= $escape(generate_csrf_token()) ?>">
                                                    <input type="hidden" name="user_id" value="<?= (int)$user['id'] ?>">
                                                    <input type="hidden" name="action" value="archive">
                                                    <button class="sc-button sc-button-secondary" type="submit">Arsipkan</button>
                                                </form>
                                            <?php elseif ($isArchived): ?>
                                                <form method="post" action="<?= $escape($baseUrl) ?>/users/action.php">
                                                    <input type="hidden" name="csrf_token" value="<?= $escape(generate_csrf_token()) ?>">
                                                    <input type="hidden" name="user_id" value="<?= (int)$user['id'] ?>">
                                                    <input type="hidden" name="action" value="restore">
                                                    <button class="sc-button" type="submit">Pulihkan</button>
                                                </form>
                                            <?php else: ?><span class="sc-user-handle">Dilindungi</span><?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <footer class="sc-panel-footer">
                    <span>Menampilkan <?= number_format($firstItem, 0, ',', '.') ?>–<?= number_format($lastItem, 0, ',', '.') ?> dari <?= number_format($filteredUsers, 0, ',', '.') ?> pengguna</span>
                    <nav class="sc-pagination" aria-label="Navigasi halaman">
                        <a class="sc-page-link <?= $page <= 1 ? 'sc-page-link-disabled' : '' ?>" href="<?= $escape($buildPageUrl(max(1, $page - 1))) ?>" aria-label="Halaman sebelumnya">&lsaquo;</a>
                        <?php
                            $startPage = max(1, $page - 2);
                            $endPage = min($totalPages, $page + 2);
                            for ($pageNumber = $startPage; $pageNumber <= $endPage; $pageNumber++):
                        ?>
                            <a
                                class="sc-page-link <?= $pageNumber === $page ? 'sc-page-link-current' : '' ?>"
                                href="<?= $escape($buildPageUrl($pageNumber)) ?>"
                                <?= $pageNumber === $page ? 'aria-current="page"' : '' ?>
                            ><?= $pageNumber ?></a>
                        <?php endfor; ?>
                        <a class="sc-page-link <?= $page >= $totalPages ? 'sc-page-link-disabled' : '' ?>" href="<?= $escape($buildPageUrl(min($totalPages, $page + 1))) ?>" aria-label="Halaman berikutnya">&rsaquo;</a>
                    </nav>
                </footer>
            <?php endif; ?>
        </section>
    </div>
</main>
</body>
</html>
