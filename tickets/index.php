<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SCHOOL CARE - TICKET INDEX
|--------------------------------------------------------------------------
| Admin: melihat seluruh tiket aktif dan dapat mengarsipkan tiket.
| User : hanya melihat tiket miliknya sendiri.
| Pengarsipan diproses oleh delete.php melalui POST + CSRF.
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';

require_role(['admin', 'user']);

require_once __DIR__ . '/../config/database.php';

date_default_timezone_set('Asia/Jakarta');


/* =========================================================
   USER INFORMATION
========================================================= */

$currentUserId = current_user_id();

if ($currentUserId === null) {
    http_response_code(403);
    exit('Identitas pengguna tidak valid.');
}

$userId = (int) $currentUserId;

$isAdmin = current_user_role() === 'admin';

$baseUrl = rtrim(
    (string) SCHOOL_CARE_BASE_URL,
    '/'
);


/* =========================================================
   NOTIFICATIONS
========================================================= */

$ticketCreated = isset($_GET['created'])
    && $_GET['created'] === '1';

$ticketDeleted = isset($_GET['deleted'])
    && $_GET['deleted'] === '1';

$ticketError = $_GET['error'] ?? '';
$ticketActionMessage = (string) ($_SESSION['ticket_action_message'] ?? '');
$ticketActionError = (string) ($_SESSION['ticket_action_error'] ?? '');
unset($_SESSION['ticket_action_message'], $_SESSION['ticket_action_error']);

$ticketError = is_string($ticketError)
    ? $ticketError
    : '';

$errorMessages = [

    'invalid_id' =>
        'ID tiket tidak valid.',

    'not_found' =>
        'Tiket tidak ditemukan.',

    'already_deleted' =>
        'Tiket sudah diarsipkan sebelumnya.',

    'delete_failed' =>
        'Gagal mengarsipkan tiket.',

    'forbidden' =>
        'Kamu tidak memiliki izin untuk melakukan tindakan tersebut.',

];


/* =========================================================
   HELPER FUNCTIONS
========================================================= */

function sc_ticket_index_escape(mixed $value): string
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}


function sc_ticket_index_date(mixed $value): string
{
    if ($value === null || $value === '') {
        return 'Tidak tersedia';
    }

    try {

        return (new DateTimeImmutable(
            (string) $value,
            new DateTimeZone('Asia/Jakarta')
        ))->format('d-m-Y H:i') . ' WIB';

    } catch (Throwable $exception) {

        return 'Waktu tidak tersedia';

    }
}


/* =========================================================
   FILTERS
========================================================= */

$searchTerm = trim((string) ($_GET['q'] ?? ''));
if (sc_text_length($searchTerm) > 100) $searchTerm = sc_text_substr($searchTerm, 0, 100);
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$categoryRaw = filter_var($_GET['category'] ?? null, FILTER_VALIDATE_INT);
$categoryFilter = ($categoryRaw !== false && $categoryRaw !== null && $categoryRaw > 0) ? (int) $categoryRaw : null;
$availableStatuses = $pdo->query('SELECT name FROM ticket_statuses ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
$availableCategories = $pdo->query('SELECT id, name FROM categories ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
if ($statusFilter !== '' && !in_array($statusFilter, $availableStatuses, true)) $statusFilter = '';

/* =========================================================
   FETCH TICKETS
========================================================= */

try {

    $sql = '
        SELECT
            t.id,
            t.ticket_number,
            t.subject,
            t.description,
            t.reporter_phone,
            t.created_at,

            u.name AS reporter_name,

            c.name AS category_name,

            s.name AS status_name,

            p.name AS priority_name

        FROM tickets t

        LEFT JOIN users u
            ON t.user_id = u.id

        LEFT JOIN categories c
            ON t.category_id = c.id

        LEFT JOIN ticket_statuses s
            ON t.status_id = s.id

        LEFT JOIN ticket_priorities p
            ON t.priority_id = p.id

        WHERE t.deleted_at IS NULL
    ';


    /*
     * User hanya boleh mengambil tiket miliknya.
     * Nilai user_id tidak digabungkan langsung ke SQL.
     */

    $params = [];
    if (!$isAdmin) {
        $sql .= ' AND t.user_id = :user_id';
        $params['user_id'] = $userId;
    }
    if ($searchTerm !== '') {
        $sql .= ' AND (t.ticket_number LIKE :search_number OR t.subject LIKE :search_subject OR t.description LIKE :search_description)';
        $like = '%' . $searchTerm . '%';
        $params['search_number'] = $like;
        $params['search_subject'] = $like;
        $params['search_description'] = $like;
    }
    if ($statusFilter !== '') {
        $sql .= ' AND s.name = :status_filter';
        $params['status_filter'] = $statusFilter;
    }
    if ($categoryFilter !== null) {
        $sql .= ' AND t.category_id = :category_filter';
        $params['category_filter'] = $categoryFilter;
    }

    $sql .= '
        ORDER BY
            t.created_at DESC,
            t.id DESC
    ';


    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);


    $tickets = $stmt->fetchAll(PDO::FETCH_ASSOC);


} catch (Throwable $exception) {

    error_log(
        '[School Care Ticket Index] '
        . $exception->getMessage()
    );

    http_response_code(500);

    exit(
        'Gagal mengambil data tiket. Silakan coba kembali.'
    );

}


/* =========================================================
   PAGE CONFIGURATION
========================================================= */

$pageTitle = $isAdmin
    ? 'Semua Tiket'
    : 'Daftar Tiket Saya';

$pageDescription = $isAdmin

    ? 'Kelola dan pantau seluruh laporan pengguna School Care.'

    : 'Pantau laporan dan perkembangan tiket yang kamu kirim.';

$pageCss = 'tickets';


/* =========================================================
   GLOBAL HEADER
========================================================= */

require_once __DIR__ . '/../includes/header.php';

?>


<main class="page-content">

    <section class="tickets-page">

        <!-- PAGE HEADING -->

        <div class="tickets-page-heading">

            <div>

                <p class="tickets-eyebrow">
                    HELPDESK / TICKETS
                </p>

                <h2 class="tickets-heading-title">
                    <?= sc_ticket_index_escape($pageTitle) ?>
                </h2>

                <p class="tickets-heading-description">

                    <?= $isAdmin

                        ? 'Lihat laporan yang masuk, periksa detailnya, dan kelola arsip tiket.'

                        : 'Semua laporan yang kamu buat dapat dipantau dari halaman ini.'

                    ?>

                </p>

            </div>


            <?php if (!$isAdmin): ?>

                <a
                    class="ticket-button ticket-button-primary"
                    href="<?= sc_ticket_index_escape($baseUrl) ?>/tickets/create.php"
                >

                    <span aria-hidden="true">＋</span>

                    Buat Laporan

                </a>

            <?php endif; ?>

        </div>


        <?php if (!$isAdmin): ?>
            <form class="user-ticket-filters" method="get" action="<?= sc_ticket_index_escape($baseUrl) ?>/tickets/index.php">
                <input type="search" name="q" maxlength="100" value="<?= sc_ticket_index_escape($searchTerm) ?>" placeholder="Cari nomor tiket, subjek, atau deskripsi..." aria-label="Cari tiket">
                <select name="status" aria-label="Filter status">
                    <option value="">Semua status</option>
                    <?php foreach ($availableStatuses as $availableStatus): ?>
                        <option value="<?= sc_ticket_index_escape($availableStatus) ?>" <?= $statusFilter === $availableStatus ? 'selected' : '' ?>><?= sc_ticket_index_escape($availableStatus) ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="category" aria-label="Filter kategori">
                    <option value="">Semua kategori</option>
                    <?php foreach ($availableCategories as $availableCategory): ?>
                        <option value="<?= (int) $availableCategory['id'] ?>" <?= $categoryFilter === (int) $availableCategory['id'] ? 'selected' : '' ?>><?= sc_ticket_index_escape($availableCategory['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="ticket-button ticket-button-primary" type="submit">Terapkan</button>
                <a class="ticket-button ticket-button-secondary" href="<?= sc_ticket_index_escape($baseUrl) ?>/tickets/index.php">Reset</a>
            </form>
        <?php endif; ?>

        <?php if ($ticketActionMessage !== ''): ?><div class="ticket-alert ticket-alert-success" role="status"><?= sc_ticket_index_escape($ticketActionMessage) ?></div><?php endif; ?>
        <?php if ($ticketActionError !== ''): ?><div class="ticket-alert ticket-alert-error" role="alert"><?= sc_ticket_index_escape($ticketActionError) ?></div><?php endif; ?>

        <!-- SUCCESS NOTIFICATION -->

        <?php if ($ticketCreated): ?>

            <div
                class="ticket-alert ticket-alert-success"
                role="status"
            >

                <strong>Laporan berhasil dibuat.</strong>

                Tiket sudah tersimpan dan dapat dipantau melalui daftar ini.

            </div>

        <?php endif; ?>


        <?php if ($ticketDeleted && $isAdmin): ?>

            <div
                class="ticket-alert ticket-alert-success"
                role="status"
            >

                Tiket berhasil diarsipkan.

            </div>

        <?php endif; ?>


        <!-- ERROR NOTIFICATION -->

        <?php if ($ticketError !== ''): ?>

            <div
                class="ticket-alert ticket-alert-error"
                role="alert"
            >

                <?= sc_ticket_index_escape(
                    $errorMessages[$ticketError]
                    ?? 'Terjadi kesalahan saat memproses tiket.'
                ) ?>

            </div>

        <?php endif; ?>


        <!-- SUMMARY -->

        <div class="ticket-summary-card">

            <div
                class="ticket-summary-icon"
                aria-hidden="true"
            >▤</div>

            <div>

                <span class="ticket-summary-label">
                    Tiket aktif
                </span>

                <strong class="ticket-summary-value">
                    <?= count($tickets) ?>
                </strong>

            </div>

            <span class="ticket-summary-caption">

                <?= $isAdmin
                    ? 'Seluruh pengguna'
                    : 'Laporan milikmu'
                ?>

            </span>

        </div>


        <!-- EMPTY STATE -->

        <?php if ($tickets === []): ?>

            <div class="ticket-empty-state">

                <div
                    class="ticket-empty-icon"
                    aria-hidden="true"
                >▤</div>

                <h3>

                    <?= $isAdmin
                        ? 'Belum ada tiket aktif'
                        : 'Belum ada laporan'
                    ?>

                </h3>

                <p>

                    <?= $isAdmin

                        ? 'Belum ada laporan aktif dari pengguna.'

                        : 'Kamu belum membuat laporan. Saat ada kendala di sekolah, buat laporan melalui tombol di bawah.'

                    ?>

                </p>


                <?php if (!$isAdmin): ?>

                    <a
                        class="ticket-button ticket-button-primary"
                        href="<?= sc_ticket_index_escape($baseUrl) ?>/tickets/create.php"
                    >

                        Buat laporan pertama

                    </a>

                <?php endif; ?>

            </div>


        <?php else: ?>


            <!-- TICKET LIST HEADING -->

            <div class="ticket-list-heading">

                <div>

                    <h3>Laporan terbaru</h3>

                    <p>
                        Diurutkan dari laporan yang paling baru dibuat.
                    </p>

                </div>

                <span class="ticket-list-count">

                    <?= count($tickets) ?> tiket

                </span>

            </div>


            <!-- TICKET LIST -->

            <div class="ticket-list">

                <?php foreach ($tickets as $ticket): ?>

                    <?php

                    /* STATUS */

                    $statusKey = strtolower(
                        trim(
                            (string) (
                                $ticket['status_name'] ?? ''
                            )
                        )
                    );

                    $statusClasses = [

                        'open' => 'ticket-status-open',

                        'assigned' => 'ticket-status-assigned',

                        'in progress' => 'ticket-status-progress',

                        'resolved' => 'ticket-status-resolved',

                        'closed' => 'ticket-status-closed',
                        'cancelled' => 'ticket-status-closed',

                    ];

                    $statusClass = $statusClasses[$statusKey]
                        ?? 'ticket-status-default';


                    /* PRIORITY */

                    $priorityKey = strtolower(
                        trim(
                            (string) (
                                $ticket['priority_name'] ?? ''
                            )
                        )
                    );

                    $priorityClasses = [

                        'critical' => 'ticket-priority-critical',

                        'high' => 'ticket-priority-high',

                        'medium' => 'ticket-priority-medium',

                        'low' => 'ticket-priority-low',

                    ];

                    $priorityClass = $priorityClasses[$priorityKey]
                        ?? 'ticket-priority-default';


                    /* CONTACT INFORMATION */

                    $ticketNumber = (string) (
                        $ticket['ticket_number'] ?? ''
                    );

                    $reporterPhone = (string) (
                        $ticket['reporter_phone'] ?? ''
                    );

                    $phoneHref = preg_replace(
                        '/[^0-9+*#;,]/',
                        '',
                        $reporterPhone
                    ) ?? '';

                    ?>


                    <article class="ticket-card">

                        <!-- TOPLINE -->

                        <div class="ticket-card-topline">

                            <span class="ticket-number">

                                <?= sc_ticket_index_escape(
                                    $ticketNumber !== ''
                                        ? $ticketNumber
                                        : 'Tiket'
                                ) ?>

                            </span>

                            <span class="ticket-date">

                                <?= sc_ticket_index_escape(
                                    sc_ticket_index_date(
                                        $ticket['created_at'] ?? null
                                    )
                                ) ?>

                            </span>

                        </div>


                        <!-- REPORTER -->

                        <?php if ($isAdmin): ?>

                            <p class="ticket-reporter">

                                Dilaporkan oleh

                                <strong>

                                    <?= sc_ticket_index_escape(
                                        $ticket['reporter_name']
                                        ?? 'Tidak diketahui'
                                    ) ?>

                                </strong>

                            </p>

                        <?php endif; ?>


                        <!-- SUBJECT -->

                        <h3 class="ticket-card-title">

                            <?= sc_ticket_index_escape(
                                $ticket['subject']
                                ?? 'Tanpa judul'
                            ) ?>

                        </h3>


                        <!-- DESCRIPTION -->

                        <p class="ticket-card-description">

                            <?= sc_ticket_index_escape(
                                $ticket['description'] ?? ''
                            ) ?>

                        </p>


                        <!-- METADATA -->

                        <div class="ticket-meta">

                            <span class="ticket-tag">

                                <span class="ticket-meta-label">
                                    Kategori
                                </span>

                                <?= sc_ticket_index_escape(
                                    $ticket['category_name']
                                    ?? 'Tidak diketahui'
                                ) ?>

                            </span>


                            <span class="ticket-tag <?= sc_ticket_index_escape($statusClass) ?>">

                                <span class="ticket-meta-label">
                                    Status
                                </span>

                                <?= sc_ticket_index_escape(
                                    $ticket['status_name']
                                    ?? 'Tidak diketahui'
                                ) ?>

                            </span>


                            <span class="ticket-tag <?= sc_ticket_index_escape($priorityClass) ?>">

                                <span class="ticket-meta-label">
                                    Prioritas
                                </span>

                                <?= sc_ticket_index_escape(
                                    $ticket['priority_name']
                                    ?? 'Tidak diketahui'
                                ) ?>

                            </span>

                        </div>


                        <!-- CARD FOOTER -->

                        <div class="ticket-card-footer">


                            <!-- CONTACT -->

                            <?php if ($phoneHref !== ''): ?>

                                <span class="ticket-contact">

                                    Kontak pelapor:

                                    <a
                                        href="tel:<?= sc_ticket_index_escape($phoneHref) ?>"
                                    >

                                        <?= sc_ticket_index_escape(
                                            $reporterPhone
                                        ) ?>

                                    </a>

                                </span>

                            <?php else: ?>

                                <span class="ticket-contact">
                                    Nomor HP belum tersedia
                                </span>

                            <?php endif; ?>


                            <!-- ACTIONS -->

                            <div class="ticket-actions">

                                <a
                                    class="ticket-button ticket-button-secondary"
                                    href="<?= sc_ticket_index_escape($baseUrl) ?>/tickets/show.php?ticket=<?= rawurlencode($ticketNumber) ?>"
                                >

                                    Lihat detail

                                    <span aria-hidden="true">→</span>

                                </a>


                                <?php if ($isAdmin): ?>

                                    <form
                                        action="<?= sc_ticket_index_escape($baseUrl) ?>/tickets/delete.php"
                                        method="POST"
                                        onsubmit="return confirm('Arsipkan tiket ini? Tiket tidak dihapus permanen.');"
                                    >

                                        <?= csrf_field() ?>

                                        <input
                                            type="hidden"
                                            name="ticket_id"
                                            value="<?= (int) ($ticket['id'] ?? 0) ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="ticket-button ticket-button-danger"
                                        >
                                            Arsipkan
                                        </button>

                                    </form>

                                <?php endif; ?>

                            </div>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </section>

</main>

<?php require __DIR__ . '/../includes/footer.php'; ?>