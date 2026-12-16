<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SCHOOL CARE - DASHBOARD
|--------------------------------------------------------------------------
*/

// 1. AUTHENTICATION
require_once __DIR__ . '/../includes/auth.php';

require_login();

// 2. DATABASE
require_once __DIR__ . '/../config/database.php';

// 3. USER IDENTITY
$dashboardUserName = trim(
    (string) (current_user_name() ?? 'Pengguna')
);

$dashboardUserRole = strtolower(
    (string) current_user_role()
);

$dashboardUserId = (int) current_user_id();

$dashboardAllowedRoles = [
    'admin',
    'technician',
    'user'
];

if (!in_array(
    $dashboardUserRole,
    $dashboardAllowedRoles,
    true
)) {
    http_response_code(403);
    exit('403 Forbidden');
}

// 4. PAGE CONFIGURATION
$pageTitle = 'Dashboard';
$pageDescription = 'Ringkasan aktivitas School Care';
$pageCss = 'dashboard';

// 5. ESCAPE HELPER
$dashboardEscape = static function ($value): string {
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
};

// 6. ROLE LABELS
$dashboardRoleLabels = [
    'admin' => 'Administrator',
    'technician' => 'Technician',
    'user' => 'Pengguna'
];

$dashboardRoleLabel =
    $dashboardRoleLabels[$dashboardUserRole];

// 7. WELCOME MESSAGE
$dashboardWelcomeMessage = match ($dashboardUserRole) {

    'admin' =>
        'Kelola laporan, pantau aktivitas teknisi, dan awasi seluruh aktivitas School Care.',

    'technician' =>
        'Pantau tiket yang ditugaskan kepada kamu dan perbarui progres penanganannya.',

    default =>
        'Buat laporan permasalahan dan pantau perkembangan tiket bantuan yang kamu kirimkan.'
};

// 8. INITIALIZE DATA
$totalTickets = 0;
$statusCounts = [];
$recentTickets = [];
$activeTechnicians = 0;
$unassignedTickets = 0;

$dashboardError = '';
$priorityGuides = [];
$dashboardBaseUrl = rtrim((string) SCHOOL_CARE_BASE_URL, '/');

/*
|--------------------------------------------------------------------------
| DATABASE QUERIES
|--------------------------------------------------------------------------
*/

try {

    /*
    |--------------------------------------------------------------------------
    | ROLE-BASED FILTER
    |--------------------------------------------------------------------------
    */

    $dashboardTicketFilter = '
        WHERE t.deleted_at IS NULL
    ';
    $dashboardTicketParams = [];

    if ($dashboardUserRole === 'technician') {

        $dashboardTicketFilter .= '
            AND t.assigned_to = :user_id
        ';

        $dashboardTicketParams[':user_id'] =
            $dashboardUserId;

    } elseif ($dashboardUserRole === 'user') {

        $dashboardTicketFilter .= '
            AND t.user_id = :user_id
        ';

        $dashboardTicketParams[':user_id'] =
            $dashboardUserId;
    }

/*
|--------------------------------------------------------------------------
| PRIORITY GUIDANCE
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT id, name
    FROM ticket_priorities
    ORDER BY id ASC
");

$priorityRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$priorityAliases = [
    'low' => 'low',
    'rendah' => 'low',

    'medium' => 'medium',
    'normal' => 'medium',
    'sedang' => 'medium',

    'high' => 'high',
    'tinggi' => 'high',

    'critical' => 'critical',
    'urgent' => 'critical',
    'very high' => 'critical',
    'highest' => 'critical',
    'kritis' => 'critical',
    'darurat' => 'critical',
];

$priorityDefinitions = [

    'low' => [
        'description' =>
            'Gangguan ringan dengan dampak terbatas pada satu pengguna atau fungsi non-inti. Pekerjaan masih dapat dilanjutkan dengan cara lain.',

        'example' =>
            'Kesalahan tampilan kecil atau permintaan bantuan penggunaan aplikasi.',

        'action' =>
            'Dapat mengikuti antrean penanganan reguler.',

        'class' => 'low',
    ],

    'medium' => [
        'description' =>
            'Sebagian fungsi mengalami gangguan dan menghambat pekerjaan, tetapi layanan utama masih tersedia atau memiliki solusi sementara.',

        'example' =>
            'Printer satu ruang bermasalah atau beberapa akun tidak dapat membuka fitur tertentu.',

        'action' =>
            'Ditangani setelah masalah dengan prioritas tinggi.',

        'class' => 'medium',
    ],

    'high' => [
        'description' =>
            'Fungsi penting tidak berjalan dan berdampak pada beberapa pengguna atau kegiatan sekolah. Tidak tersedia solusi sementara yang layak.',

        'example' =>
            'Jaringan laboratorium utama terputus atau sistem presensi beberapa kelas tidak dapat digunakan.',

        'action' =>
            'Perlu segera diprioritaskan dan dieskalasikan kepada teknisi.',

        'class' => 'high',
    ],

    'critical' => [
        'description' =>
            'Gangguan menyeluruh, layanan utama berhenti, atau terdapat insiden keamanan dan risiko kehilangan data yang serius.',

        'example' =>
            'Sistem tidak dapat diakses seluruh sekolah atau terdapat dugaan kebocoran data.',

        'action' =>
            'Perlu segera dieskalasikan kepada administrator dan penanggung jawab.',

        'class' => 'critical',
    ],

];

foreach ($priorityRows as $priorityRow) {

    $priorityName = trim(
        (string) $priorityRow['name']
    );

    $normalizedPriority = strtolower($priorityName);

    $guideKey = $priorityAliases[$normalizedPriority] ?? null;

    $definition = $guideKey !== null
        ? $priorityDefinitions[$guideKey]
        : [
            'description' =>
                'Prioritas khusus yang terdaftar dalam sistem. Kriterianya perlu mengikuti kebijakan operasional sekolah.',

            'example' =>
                'Mengacu pada aturan klasifikasi yang ditetapkan administrator.',

            'action' =>
                'Ikuti ketentuan penanganan prioritas sekolah.',

            'class' => 'neutral',
        ];

    $priorityGuides[] = [
        'name' => $priorityName,
        'description' => $definition['description'],
        'example' => $definition['example'],
        'action' => $definition['action'],
        'class' => $definition['class'],
    ];
}

    /*
    |--------------------------------------------------------------------------
    | TOTAL TICKETS
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM tickets t
        $dashboardTicketFilter
    ");

    $stmt->execute($dashboardTicketParams);

    $totalTickets = (int) $stmt->fetchColumn();

    /*
    |--------------------------------------------------------------------------
    | TICKETS BY STATUS
    |--------------------------------------------------------------------------
    */

    $dashboardStatusFilter = '';

    if ($dashboardUserRole === 'technician') {

        $dashboardStatusFilter = '
            AND t.assigned_to = :user_id
        ';

    } elseif ($dashboardUserRole === 'user') {

        $dashboardStatusFilter = '
            AND t.user_id = :user_id
        ';
    }

    $stmt = $pdo->prepare("
        SELECT
            s.id,
            s.name,
            COUNT(t.id) AS total

        FROM ticket_statuses s

        LEFT JOIN tickets t
            ON t.status_id = s.id
            AND t.deleted_at IS NULL
            $dashboardStatusFilter

        GROUP BY
            s.id,
            s.name

        ORDER BY
            s.id ASC
    ");

    $stmt->execute($dashboardTicketParams);

    $statusCounts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /*
    |--------------------------------------------------------------------------
    | RECENT TICKETS
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT
            t.id,
            t.ticket_number,
            t.subject,
            t.created_at,

            s.name AS status_name,
            p.name AS priority_name

        FROM tickets t

        LEFT JOIN ticket_statuses s
            ON t.status_id = s.id

        LEFT JOIN ticket_priorities p
            ON t.priority_id = p.id

        $dashboardTicketFilter

        ORDER BY
            t.created_at DESC,
            t.id DESC

        LIMIT 5
    ");

    $stmt->execute($dashboardTicketParams);

    $recentTickets = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /*
    |--------------------------------------------------------------------------
    | ADMIN STATISTICS
    |--------------------------------------------------------------------------
    */

    if ($dashboardUserRole === 'admin') {

        // Active technicians. Respect soft deletion when that column exists.
        $usersHasDeletedAt = (int) $pdo->query("
            SELECT COUNT(*)
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'users'
              AND COLUMN_NAME = 'deleted_at'
        ")->fetchColumn() > 0;

        $technicianDeletedFilter = $usersHasDeletedAt
            ? ' AND deleted_at IS NULL'
            : '';

        $stmt = $pdo->query("
            SELECT COUNT(*)
            FROM users
            WHERE role = 'technician'
              AND is_active = 1
              {$technicianDeletedFilter}
        ");

        $activeTechnicians = (int) $stmt->fetchColumn();

        // Unassigned tickets.
        $stmt = $pdo->query("
            SELECT COUNT(*)
            FROM tickets t
            INNER JOIN ticket_statuses s ON s.id = t.status_id
            WHERE t.assigned_to IS NULL
              AND t.deleted_at IS NULL
              AND s.name = 'Open'
        ");

        $unassignedTickets = (int) $stmt->fetchColumn();
    }

} catch (Throwable $e) {

    error_log(
        '[School Care Dashboard] ' . $e->getMessage()
    );

    $dashboardError =
        'Data dashboard gagal dimuat. Periksa konfigurasi database dan error log Apache.';
}

/*
|--------------------------------------------------------------------------
| GLOBAL HEADER
|--------------------------------------------------------------------------
|
| header.php opens the HTML document, sidebar,
| main-wrapper, and topbar.
|
*/

require_once __DIR__ . '/../includes/header.php';

?>

<!-- =====================================================
     DASHBOARD CONTENT
===================================================== -->

<main class="main-content dashboard-page">

    <!-- PAGE HEADER -->

    <section class="page-header dashboard-page-header">

        <div>

            <div class="breadcrumb">
                <span>School Care</span>
                <span>/</span>
                <span>Overview</span>
            </div>

            <h2 class="page-title">
                Ringkasan Aktivitas
            </h2>

            <p class="page-description">
                Pantau laporan dan aktivitas helpdesk sekolah.
            </p>

        </div>

        <div class="dashboard-role-chip">
            <span class="role-indicator"></span>
            <?= $dashboardEscape($dashboardRoleLabel) ?>
        </div>

    </section>


    <!-- WELCOME -->

    <section class="dashboard-welcome">

        <div class="welcome-content">

            <div class="welcome-eyebrow">
                SCHOOL CARE OVERVIEW
            </div>

            <h2>
                Selamat datang,
                <?= $dashboardEscape($dashboardUserName) ?>.
            </h2>

            <p>
                <?= $dashboardEscape($dashboardWelcomeMessage) ?>
            </p>

        </div>

        <div class="welcome-decoration" aria-hidden="true">

            <div class="welcome-decoration-inner">
                SC
            </div>

        </div>

    </section>


    <?php if ($dashboardError !== ''): ?>

        <div class="alert alert-danger dashboard-alert">
            <?= $dashboardEscape($dashboardError) ?>
        </div>

    <?php else: ?>


        <!-- STATISTICS -->

        <section class="dashboard-section">

            <div class="section-heading">

                <div>
                    <h3>Statistik Tiket</h3>

                    <p>
                        Ringkasan laporan berdasarkan hak akses akun.
                    </p>
                </div>

            </div>
</section>

<!-- MAIN DASHBOARD GRID -->

<!-- PRIORITY GUIDANCE -->

<section class="dashboard-section priority-guide-section">

    <div class="section-heading">

        <div>

            <h3>
                Panduan Tingkat Prioritas
            </h3>

            <p>
                Ketahui alasan sebuah laporan mendapatkan tingkat prioritas tertentu.
            </p>

        </div>

    </div>


    <?php if (empty($priorityGuides)): ?>

        <div class="card">

            <div class="empty-state">

                <div class="empty-state-icon">
                    !
                </div>

                <h3 class="empty-state-title">
                    Belum Ada Prioritas
                </h3>

                <p class="empty-state-description">
                    Belum ada tingkat prioritas yang terdaftar di database.
                </p>

            </div>

        </div>

    <?php else: ?>

        <div class="priority-guide-grid">

            <?php foreach ($priorityGuides as $guide): ?>

                <article class="priority-guide-card priority-card-<?= $dashboardEscape($guide['class']) ?>">

                    <div class="priority-guide-header">

                        <span class="priority-level priority-level-<?= $dashboardEscape($guide['class']) ?>">

                            <?= $dashboardEscape($guide['name']) ?>

                        </span>

                    </div>


                    <p class="priority-guide-description">

                        <?= $dashboardEscape($guide['description']) ?>

                    </p>


                    <div class="priority-guide-detail">

                        <strong>Contoh masalah</strong>

                        <p>
                            <?= $dashboardEscape($guide['example']) ?>
                        </p>

                    </div>


                    <div class="priority-guide-action">

                        <strong>Penanganan</strong>

                        <p>
                            <?= $dashboardEscape($guide['action']) ?>
                        </p>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>


    <p class="priority-guide-note">

        <strong>Catatan:</strong>
        Prioritas ditentukan berdasarkan dampak gangguan, jumlah pengguna yang terdampak, urgensi, dan ketersediaan solusi sementara. Prioritas berbeda dengan status tiket.

    </p>

</section>


            <div class="stats-grid dashboard-stats">

                <!-- TOTAL TICKETS -->

                <article class="stat-card dashboard-stat-card">

                    <div class="stat-header">

                        <span class="stat-label">
                            Total Tiket
                        </span>

                        <div class="stat-icon stat-icon-primary">
                            ▤
                        </div>

                    </div>

                    <div class="stat-value">
                        <?= number_format($totalTickets, 0, ',', '.') ?>
                    </div>

                    <p class="stat-description">
                        Total laporan yang tercatat
                    </p>

                </article>


                <!-- STATUS STATISTICS -->

                <?php foreach ($statusCounts as $status): ?>

                    <?php

                    $statusName = (string) $status['name'];

                    $normalizedStatus = function_exists('mb_strtolower')
                        ? mb_strtolower($statusName, 'UTF-8')
                        : strtolower($statusName);

                    $statusIcon = '◷';
                    $statusIconClass = 'stat-icon-teal';

                    if (
                        str_contains($normalizedStatus, 'selesai') ||
                        str_contains($normalizedStatus, 'closed') ||
                        str_contains($normalizedStatus, 'resolved')
                    ) {

                        $statusIcon = '✓';
                        $statusIconClass = 'stat-icon-success';

                    } elseif (
                        str_contains($normalizedStatus, 'proses') ||
                        str_contains($normalizedStatus, 'progress')
                    ) {

                        $statusIcon = '↻';
                        $statusIconClass = 'stat-icon-info';

                    } elseif (
                        str_contains($normalizedStatus, 'tolak') ||
                        str_contains($normalizedStatus, 'reject')
                    ) {

                        $statusIcon = '!';
                        $statusIconClass = 'stat-icon-danger';
                    }

                    ?>

                    <article class="stat-card dashboard-stat-card">

                        <div class="stat-header">

                            <span class="stat-label">
                                <?= $dashboardEscape($statusName) ?>
                            </span>

                            <div class="stat-icon <?= $statusIconClass ?>">
                                <?= $dashboardEscape($statusIcon) ?>
                            </div>

                        </div>

                        <div class="stat-value">
                            <?= number_format((int) $status['total'], 0, ',', '.') ?>
                        </div>

                        <p class="stat-description">
                            Tiket dengan status
                            <?= $dashboardEscape($statusName) ?>
                        </p>

                    </article>

                <?php endforeach; ?>


                <!-- ADMIN ONLY -->

                <?php if ($dashboardUserRole === 'admin'): ?>

                    <article class="stat-card dashboard-stat-card">

                        <div class="stat-header">

                            <span class="stat-label">
                                Teknisi Aktif
                            </span>

                            <div class="stat-icon stat-icon-success">
                                ♙
                            </div>

                        </div>

                        <div class="stat-value">
                            <?= number_format($activeTechnicians, 0, ',', '.') ?>
                        </div>

                        <p class="stat-description">
                            Teknisi dengan akun aktif
                        </p>

                    </article>


                    <article class="stat-card dashboard-stat-card">

                        <div class="stat-header">

                            <span class="stat-label">
                                Belum Ditugaskan
                            </span>

                            <div class="stat-icon stat-icon-warning">
                                !
                            </div>

                        </div>

                        <div class="stat-value">
                            <?= number_format($unassignedTickets, 0, ',', '.') ?>
                        </div>

                        <p class="stat-description">
                            Tiket menunggu penugasan
                        </p>

                    </article>

                <?php endif; ?>

            </div>

        </section>


        <!-- MAIN DASHBOARD GRID -->

        <div class="dashboard-grid">


            <!-- RECENT TICKETS -->

            <section class="card dashboard-recent-card">

                <div class="card-header">

                    <div>

                        <h3 class="card-title">
                            Lima Tiket Terbaru
                        </h3>

                        <p class="card-description">
                            Laporan terbaru yang dapat kamu akses.
                        </p>

                    </div>

                    <a
                        href="<?= $dashboardEscape($dashboardBaseUrl) ?><?= $dashboardUserRole === 'technician' ? '/tickets/workflow.php' : '/tickets/index.php' ?>"
                        class="btn btn-outline btn-sm"
                    >
                        Lihat Semua
                    </a>

                </div>


                <div class="table-container dashboard-table-wrap">

                    <?php if (empty($recentTickets)): ?>

                        <div class="empty-state">

                            <div class="empty-state-icon">
                                ▤
                            </div>

                            <h3 class="empty-state-title">
                                Belum Ada Tiket
                            </h3>

                            <p class="empty-state-description">
                                Belum ada laporan yang tersedia untuk akun ini.
                            </p>

                        </div>

                    <?php else: ?>

                        <table class="dashboard-table">

                            <thead>

                                <tr>
                                    <th>Nomor Tiket</th>
                                    <th>Subjek</th>
                                    <th>Prioritas</th>
                                    <th>Status</th>
                                    <th>Tanggal</th>
                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach ($recentTickets as $ticket): ?>

                                    <?php

                                    $ticketStatus = (string) (
                                        $ticket['status_name'] ?? ''
                                    );

                                    $normalizedTicketStatus =
                                        function_exists('mb_strtolower')
                                            ? mb_strtolower($ticketStatus, 'UTF-8')
                                            : strtolower($ticketStatus);

                                    $ticketBadgeClass = 'badge-neutral';

                                    if (
                                        str_contains($normalizedTicketStatus, 'selesai') ||
                                        str_contains($normalizedTicketStatus, 'closed') ||
                                        str_contains($normalizedTicketStatus, 'resolved')
                                    ) {

                                        $ticketBadgeClass = 'badge-success';

                                    } elseif (
                                        str_contains($normalizedTicketStatus, 'proses') ||
                                        str_contains($normalizedTicketStatus, 'progress')
                                    ) {

                                        $ticketBadgeClass = 'badge-info';

                                    } elseif (
                                        str_contains($normalizedTicketStatus, 'tolak') ||
                                        str_contains($normalizedTicketStatus, 'reject')
                                    ) {

                                        $ticketBadgeClass = 'badge-danger';

                                    } elseif (
                                        str_contains($normalizedTicketStatus, 'baru') ||
                                        str_contains($normalizedTicketStatus, 'pending') ||
                                        str_contains($normalizedTicketStatus, 'menunggu') ||
                                        str_contains($normalizedTicketStatus, 'open')
                                    ) {

                                        $ticketBadgeClass = 'badge-warning';
                                    }

                                    ?>

                                    <tr>

                                        <td class="ticket-number">
                                            <?= $dashboardEscape($ticket['ticket_number']) ?>
                                        </td>

                                        <td class="ticket-subject">
                                            <?= $dashboardEscape($ticket['subject']) ?>
                                        </td>

                                        <td>
                                            <?= $dashboardEscape(
                                                $ticket['priority_name'] ?? '-'
                                            ) ?>
                                        </td>

                                        <td>

                                            <span class="badge <?= $ticketBadgeClass ?>">
                                                <?= $dashboardEscape(
                                                    $ticketStatus ?: 'Tidak diketahui'
                                                ) ?>
                                            </span>

                                        </td>

                                        <td class="ticket-date">
                                            <?= $dashboardEscape(
                                                $ticket['created_at'] ?? '-'
                                            ) ?>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            </tbody>

                        </table>

                    <?php endif; ?>

                </div>

            </section>


            <!-- QUICK ACTIONS -->

            <aside class="card dashboard-actions-card">

                <div class="card-header">

                    <div>

                        <h3 class="card-title">
                            Akses Cepat
                        </h3>

                        <p class="card-description">
                            Navigasi ke fitur utama.
                        </p>

                    </div>

                </div>


                <div class="quick-actions">


                    <?php if ($dashboardUserRole === 'user'): ?>

                        <a
                            href="<?= $dashboardEscape($dashboardBaseUrl) ?>/tickets/create.php"
                            class="quick-action"
                        >

                            <span class="quick-action-icon">＋</span>

                            <span class="quick-action-text">

                                <strong>Buat Tiket Baru</strong>

                                <small>
                                    Kirim laporan permasalahan
                                </small>

                            </span>

                            <span class="quick-action-arrow">›</span>

                        </a>

                        <a
                            href="<?= $dashboardEscape($dashboardBaseUrl) ?>/knowledge/portal.php"
                            class="quick-action"
                        >
                            <span class="quick-action-icon">▧</span>
                            <span class="quick-action-text">
                                <strong>Pusat Bantuan</strong>
                                <small>Cari panduan solusi mandiri</small>
                            </span>
                            <span class="quick-action-arrow">›</span>
                        </a>

                    <?php endif; ?>


                    <a
                        href="<?= $dashboardEscape($dashboardBaseUrl) ?><?= $dashboardUserRole === 'technician' ? '/tickets/workflow.php' : '/tickets/index.php' ?>"
                        class="quick-action"
                    >

                        <span class="quick-action-icon">▤</span>

                        <span class="quick-action-text">

                            <strong>Daftar Tiket</strong>

                            <small>
                                Lihat laporan yang tersedia
                            </small>

                        </span>

                        <span class="quick-action-arrow">›</span>

                    </a>


                    <?php if (in_array(
                        $dashboardUserRole,
                        ['admin', 'technician'],
                        true
                    )): ?>

                        <a
                            href="<?= $dashboardEscape($dashboardBaseUrl) ?>/tickets/workflow.php"
                            class="quick-action"
                        >

                            <span class="quick-action-icon">⇄</span>

                            <span class="quick-action-text">

                                <strong>Workflow Tiket</strong>

                                <small>
                                    Pantau proses penanganan
                                </small>

                            </span>

                            <span class="quick-action-arrow">›</span>

                        </a>

                    <?php endif; ?>


                    <?php if ($dashboardUserRole === 'admin'): ?>

                        <a
                            href="<?= $dashboardEscape($dashboardBaseUrl) ?>/users/index.php"
                            class="quick-action"
                        >

                            <span class="quick-action-icon">♙</span>

                            <span class="quick-action-text">

                                <strong>Manajemen Pengguna</strong>

                                <small>
                                    Kelola akun sistem
                                </small>

                            </span>

                            <span class="quick-action-arrow">›</span>

                        </a>

                    <?php endif; ?>

                </div>

            </aside>

        </div>

    <?php endif; ?>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
