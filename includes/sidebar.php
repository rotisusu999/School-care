<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SCHOOL CARE - SIDEBAR
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/function.php';
require_once __DIR__ . '/csrf.php';

$sidebarRole = current_user_role() ?? 'user';

$sidebarBaseUrl = rtrim(
    (string) SCHOOL_CARE_BASE_URL,
    '/'
);

$sidebarCurrentPath = parse_url(
    $_SERVER['REQUEST_URI'] ?? '',
    PHP_URL_PATH
);

$sidebarCurrentPath = is_string($sidebarCurrentPath)
    ? $sidebarCurrentPath
    : '';

$sidebarIsActive = static function (string $route) use (
    $sidebarBaseUrl,
    $sidebarCurrentPath
): string {

    $expectedPath = $sidebarBaseUrl . $route;

    return $sidebarCurrentPath === $expectedPath
        ? 'active'
        : '';

};

$sidebarLogoutToken = generate_csrf_token();

?>

<aside
    class="sidebar"
    id="sidebar"
    aria-label="Navigasi utama"
>

    <div class="sidebar-brand">

        <a
            href="<?= e($sidebarBaseUrl) ?>/dashboard/index.php"
            class="brand-link"
        >

            <img
                src="<?= e($sidebarBaseUrl) ?>/assets/image/school-care-logo.png"
                alt="School Care Logo"
                class="brand-logo"
            >

            <div>

                <div class="brand-text">
                    School Care
                </div>

                <div class="brand-description">
                    School Helpdesk System
                </div>

            </div>

        </a>

    </div>


    <nav class="sidebar-nav" aria-label="Menu aplikasi">

        <div class="nav-section">

            <div class="nav-section-title">
                Main Menu
            </div>

            <a
                href="<?= e($sidebarBaseUrl) ?>/dashboard/index.php"
                class="nav-link <?= e($sidebarIsActive('/dashboard/index.php')) ?>"
                <?= $sidebarIsActive('/dashboard/index.php') !== ''
                    ? 'aria-current="page"'
                    : '' ?>
            >

                <span aria-hidden="true">▦</span>

                <span>Dashboard</span>

            </a>

        </div>


        <div class="nav-section">

            <div class="nav-section-title">
                Helpdesk
            </div>

            <?php if (in_array($sidebarRole, ['admin', 'user'], true)): ?>

                <a
                    href="<?= e($sidebarBaseUrl) ?>/tickets/index.php"
                    class="nav-link <?= e($sidebarIsActive('/tickets/index.php')) ?>"
                    <?= $sidebarIsActive('/tickets/index.php') !== ''
                        ? 'aria-current="page"'
                        : '' ?>
                >

                    <span aria-hidden="true">▤</span>

                    <span>Daftar Tiket</span>

                </a>

            <?php endif; ?>


            <?php if ($sidebarRole === 'user'): ?>

                <a
                    href="<?= e($sidebarBaseUrl) ?>/tickets/create.php"
                    class="nav-link <?= e($sidebarIsActive('/tickets/create.php')) ?>"
                    <?= $sidebarIsActive('/tickets/create.php') !== ''
                        ? 'aria-current="page"'
                        : '' ?>
                >

                    <span aria-hidden="true">＋</span>

                    <span>Buat Tiket</span>

                </a>

            <?php endif; ?>


            <?php if ($sidebarRole === 'user'): ?>
                <a
                    href="<?= e($sidebarBaseUrl) ?>/knowledge/portal.php"
                    class="nav-link <?= e($sidebarIsActive('/knowledge/portal.php')) ?>"
                    <?= $sidebarIsActive('/knowledge/portal.php') !== '' ? 'aria-current="page"' : '' ?>
                >
                    <span aria-hidden="true">▧</span>
                    <span>Pusat Bantuan</span>
                </a>
            <?php endif; ?>

            <?php if (in_array($sidebarRole, ['admin', 'technician'], true)): ?>

                <a
                    href="<?= e($sidebarBaseUrl) ?>/tickets/workflow.php"
                    class="nav-link <?= e($sidebarIsActive('/tickets/workflow.php')) ?>"
                    <?= $sidebarIsActive('/tickets/workflow.php') !== ''
                        ? 'aria-current="page"'
                        : '' ?>
                >

                    <span aria-hidden="true">⇄</span>

                    <span>Workflow Tiket</span>

                </a>

            <?php endif; ?>

        </div>


        <?php if ($sidebarRole === 'admin'): ?>

            <div class="nav-section">

                <div class="nav-section-title">
                    Management
                </div>

                <a
                    href="<?= e($sidebarBaseUrl) ?>/users/index.php"
                    class="nav-link <?= e($sidebarIsActive('/users/index.php')) ?>"
                    <?= $sidebarIsActive('/users/index.php') !== ''
                        ? 'aria-current="page"'
                        : '' ?>
                >

                    <span aria-hidden="true">♙</span>

                    <span>Manajemen Pengguna</span>

                </a>

                <a href="<?= e($sidebarBaseUrl) ?>/admin/technicians.php" class="nav-link <?= e($sidebarIsActive('/admin/technicians.php')) ?>"><span aria-hidden="true">♧</span><span>Monitoring Teknisi</span></a>
                <a href="<?= e($sidebarBaseUrl) ?>/admin/reports.php" class="nav-link <?= e($sidebarIsActive('/admin/reports.php')) ?>"><span aria-hidden="true">▥</span><span>Laporan</span></a>
                <a href="<?= e($sidebarBaseUrl) ?>/admin/ticket-archive.php" class="nav-link <?= e($sidebarIsActive('/admin/ticket-archive.php')) ?>"><span aria-hidden="true">▣</span><span>Arsip Tiket</span></a>
                <a href="<?= e($sidebarBaseUrl) ?>/admin/ticket-reopen-requests.php" class="nav-link <?= e($sidebarIsActive('/admin/ticket-reopen-requests.php')) ?>"><span aria-hidden="true">↶</span><span>Permintaan Buka Kembali</span></a>
                <a href="<?= e($sidebarBaseUrl) ?>/admin/sla.php" class="nav-link <?= e($sidebarIsActive('/admin/sla.php')) ?>"><span aria-hidden="true">◷</span><span>Monitoring SLA</span></a>
                <a href="<?= e($sidebarBaseUrl) ?>/admin/settings.php" class="nav-link <?= e($sidebarIsActive('/admin/settings.php')) ?>"><span aria-hidden="true">⚙</span><span>Konfigurasi</span></a>
                <a href="<?= e($sidebarBaseUrl) ?>/admin/audit-log.php" class="nav-link <?= e($sidebarIsActive('/admin/audit-log.php')) ?>"><span aria-hidden="true">≡</span><span>Audit Log</span></a>
                <a href="<?= e($sidebarBaseUrl) ?>/knowledge/index.php" class="nav-link <?= e($sidebarIsActive('/knowledge/index.php')) ?>"><span aria-hidden="true">▧</span><span>Knowledge Base</span></a>

            </div>

        <?php elseif ($sidebarRole === 'technician'): ?>
            <div class="nav-section">
                <div class="nav-section-title">Technical Tools</div>
                <a href="<?= e($sidebarBaseUrl) ?>/technician/history.php" class="nav-link <?= e($sidebarIsActive('/technician/history.php')) ?>"><span aria-hidden="true">◷</span><span>Riwayat Pekerjaan</span></a>
                <a href="<?= e($sidebarBaseUrl) ?>/knowledge/index.php" class="nav-link <?= e($sidebarIsActive('/knowledge/index.php')) ?>"><span aria-hidden="true">▧</span><span>Knowledge Base</span></a>
            </div>
        <?php endif; ?>

        <div class="nav-section">
            <div class="nav-section-title">Account</div>
            <a href="<?= e($sidebarBaseUrl) ?>/notifications/index.php" class="nav-link <?= e($sidebarIsActive('/notifications/index.php')) ?>"><span aria-hidden="true">♢</span><span>Notifikasi</span></a>
            <a href="<?= e($sidebarBaseUrl) ?>/profile/index.php" class="nav-link <?= e($sidebarIsActive('/profile/index.php')) ?>"><span aria-hidden="true">◎</span><span>Profil Saya</span></a>
        </div>

    </nav>


    <div class="sidebar-footer">

        <div>School Care</div>

        <div>School Helpdesk System</div>

        <form
            method="post"
            action="<?= e($sidebarBaseUrl) ?>/auth/logout.php"
            class="sidebar-logout-form"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($sidebarLogoutToken) ?>"
            >

            <button
                type="submit"
                class="sidebar-logout"
            >

                <span aria-hidden="true">↪</span>

                <span>Logout</span>

            </button>

        </form>

    </div>

</aside>