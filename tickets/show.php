<?php

/*
|--------------------------------------------------------------------------
| SCHOOL CARE - TICKET DETAIL
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

require_role(['admin', 'technician', 'user']);

date_default_timezone_set('Asia/Jakarta');

$user_id = (int) current_user_id();
$user_role = (string) current_user_role();

/*
|--------------------------------------------------------------------------
| HELPER FUNCTIONS
|--------------------------------------------------------------------------
*/

function sc_show_escape($value): string
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function sc_show_date($value): string
{
    if (empty($value)) {
        return 'Belum tersedia';
    }

    try {
        $date = new DateTimeImmutable(
            (string) $value,
            new DateTimeZone('Asia/Jakarta')
        );

        return $date->format('d-m-Y H:i') . ' WIB';

    } catch (Throwable $e) {
        return 'Waktu tidak tersedia';
    }
}

/*
|--------------------------------------------------------------------------
| VALIDATE TICKET NUMBER
|--------------------------------------------------------------------------
*/

$ticket_number = trim(
    (string) ($_GET['ticket'] ?? '')
);

if (
    $ticket_number === '' ||
    strlen($ticket_number) > 50
) {
    http_response_code(400);
    exit('Nomor tiket tidak valid.');
}

// The enhanced show page below is specifically the requester portal.
// Staff must use detail.php, which applies Admin/Technician authorization
// and exposes staff-only comments/attachments only to authorized staff.
if ($user_role !== 'user') {
    $lookupSql = 'SELECT id FROM tickets WHERE ticket_number = :ticket_number AND deleted_at IS NULL';
    $lookupParams = ['ticket_number' => $ticket_number];
    if ($user_role === 'technician') {
        $lookupSql .= ' AND assigned_to = :technician_id';
        $lookupParams['technician_id'] = $user_id;
    }
    $lookupSql .= ' LIMIT 1';
    $lookup = $pdo->prepare($lookupSql);
    $lookup->execute($lookupParams);
    $staffTicketId = $lookup->fetchColumn();
    if ($staffTicketId === false) {
        http_response_code(404);
        exit('Tiket tidak ditemukan atau tidak ditugaskan kepadamu.');
    }
    $staffDetailUrl = rtrim((string) SCHOOL_CARE_BASE_URL, '/') . '/tickets/detail.php?id=' . (int) $staffTicketId;
    header('Location: ' . $staffDetailUrl, true, 303);
    exit;
}

/*
|--------------------------------------------------------------------------
| FETCH TICKET AND RELATED DATA
|--------------------------------------------------------------------------
*/

try {

    /*
    |--------------------------------------------------------------------------
    | GET MAIN TICKET
    |--------------------------------------------------------------------------
    */

    $sql = "
        SELECT
            t.id,
            t.ticket_number,
            t.subject,
            t.description,
            t.reporter_phone,
            t.reporter_email,
            t.resolution,
            t.created_at,
            t.updated_at,
            t.closed_at,

            u.name AS reporter_name,

            COALESCE(
                NULLIF(t.reporter_email, ''),
                u.email
            ) AS display_reporter_email,

            COALESCE(
                NULLIF(t.reporter_phone, ''),
                u.phone
            ) AS display_reporter_phone,

            c.name AS category_name,
            s.name AS status_name,
            p.name AS priority_name

        FROM tickets t

        INNER JOIN users u
            ON t.user_id = u.id

        LEFT JOIN categories c
            ON t.category_id = c.id

        LEFT JOIN ticket_statuses s
            ON t.status_id = s.id

        LEFT JOIN ticket_priorities p
            ON t.priority_id = p.id

        WHERE
            t.ticket_number = :ticket_number
            AND t.deleted_at IS NULL
    ";

    $ticketParams = [':ticket_number' => $ticket_number];

    if ($user_role === 'user') {
        $sql .= ' AND t.user_id = :viewer_id';
        $ticketParams[':viewer_id'] = $user_id;
    } elseif ($user_role === 'technician') {
        $sql .= ' AND t.assigned_to = :viewer_id';
        $ticketParams[':viewer_id'] = $user_id;
    }

    $sql .= ' LIMIT 1';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($ticketParams);

    $ticket = $stmt->fetch(PDO::FETCH_ASSOC);

    /*
    |--------------------------------------------------------------------------
    | CHECK TICKET OWNERSHIP
    |--------------------------------------------------------------------------
    */

    if (!$ticket) {
        http_response_code(404);
        exit('Tiket tidak ditemukan.');
    }

    $ticket_id = (int) $ticket['id'];

    /*
    |--------------------------------------------------------------------------
    | FETCH TICKET HISTORY
    |--------------------------------------------------------------------------
    */

    $history_sql = "
        SELECT
            tu.id,
            tu.message,
            tu.created_at,

            u.name AS updated_by,

            old_status.name AS old_status,
            new_status.name AS new_status

        FROM ticket_updates tu

        INNER JOIN users u
            ON tu.user_id = u.id

        LEFT JOIN ticket_statuses old_status
            ON tu.old_status_id = old_status.id

        LEFT JOIN ticket_statuses new_status
            ON tu.new_status_id = new_status.id

        WHERE tu.ticket_id = :ticket_id

        ORDER BY
            tu.created_at DESC,
            tu.id DESC
    ";

    $history_stmt = $pdo->prepare($history_sql);

    $history_stmt->execute([
        ':ticket_id' => $ticket_id
    ]);

    $history = $history_stmt->fetchAll(
        PDO::FETCH_ASSOC
    );

    /*
    |--------------------------------------------------------------------------
    | FETCH TICKET COMMENTS
    |--------------------------------------------------------------------------
    */

    $comment_sql = "
        SELECT
            tc.id,
            tc.comment,
            tc.created_at,

            u.name AS commenter_name,
            u.role AS commenter_role

        FROM ticket_comments tc

        INNER JOIN users u
            ON tc.user_id = u.id

        WHERE tc.ticket_id = :ticket_id

        ORDER BY
            tc.created_at ASC,
            tc.id ASC
    ";

    $comment_stmt = $pdo->prepare($comment_sql);

    $comment_stmt->execute([
        ':ticket_id' => $ticket_id
    ]);

    $comments = $comment_stmt->fetchAll(
        PDO::FETCH_ASSOC
    );

} catch (PDOException $e) {

    error_log(
        'SchoolCare Show Error: ' .
        $e->getMessage()
    );

    http_response_code(500);

    exit(
        'Terjadi kesalahan saat mengambil data tiket.'
    );

}

/*
|--------------------------------------------------------------------------
| STATUS CLASS
|--------------------------------------------------------------------------
*/

$status_key = strtolower(
    trim((string) ($ticket['status_name'] ?? ''))
);

$status_classes = [
    'open' => 'status-open',
    'assigned' => 'status-assigned',
    'in progress' => 'status-progress',
    'resolved' => 'status-resolved',
    'closed' => 'status-closed'
];

$status_class = $status_classes[$status_key] ?? '';

/*
|--------------------------------------------------------------------------
| PRIORITY CLASS
|--------------------------------------------------------------------------
*/

$priority_key = strtolower(
    trim((string) ($ticket['priority_name'] ?? ''))
);

$priority_classes = [
    'low' => 'priority-low',
    'medium' => 'priority-medium',
    'high' => 'priority-high',
    'critical' => 'priority-critical'
];

$priority_class = $priority_classes[$priority_key] ?? '';

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Detail Tiket | SchoolCare</title>

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 30px;
            font-family: Arial, sans-serif;
            background: #f4f6f9;
            color: #1f2937;
        }

        .container {
            width: 100%;
            max-width: 900px;
            margin: auto;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 25px;
        }

        .header h1 {
            margin: 0;
            font-size: 27px;
        }

        .card {
            background: white;
            padding: 25px;
            margin-bottom: 20px;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            box-shadow: 0 3px 10px rgba(0,0,0,.04);
        }

        .button {
            display: inline-block;
            padding: 11px 16px;
            background: #2563eb;
            color: white;
            text-decoration: none;
            border-radius: 8px;
            font-weight: bold;
        }

        .button:hover {
            background: #1d4ed8;
        }

        .ticket-number {
            color: #2563eb;
            font-weight: bold;
            font-size: 14px;
            margin-bottom: 12px;
            overflow-wrap: anywhere;
        }

        .subject {
            font-size: 25px;
            margin: 0 0 20px;
            overflow-wrap: anywhere;
        }

        .description {
            color: #4b5563;
            line-height: 1.8;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .section-title {
            font-size: 19px;
            margin: 0 0 20px;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
        }

        .info-item {
            min-width: 0;
            padding: 15px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
        }

        .info-label {
            display: block;
            color: #64748b;
            font-size: 13px;
            margin-bottom: 8px;
        }

        .info-value {
            font-size: 15px;
            font-weight: bold;
            overflow-wrap: anywhere;
        }

        .tag {
            display: inline-block;
            padding: 7px 12px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: bold;
        }

        .status-open {
            background: #dbeafe;
            color: #1e40af;
        }

        .status-assigned {
            background: #ede9fe;
            color: #5b21b6;
        }

        .status-progress {
            background: #fef3c7;
            color: #92400e;
        }

        .status-resolved {
            background: #dcfce7;
            color: #166534;
        }

        .status-closed {
            background: #e5e7eb;
            color: #374151;
        }

        .priority-low {
            background: #dcfce7;
            color: #166534;
        }

        .priority-medium {
            background: #fef3c7;
            color: #92400e;
        }

        .priority-high {
            background: #ffedd5;
            color: #9a3412;
        }

        .priority-critical {
            background: #fee2e2;
            color: #991b1b;
        }

        .resolution {
            padding: 16px;
            background: #f0fdf4;
            border: 1px solid #bbf7d0;
            border-radius: 8px;
            line-height: 1.8;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        /* HISTORY */

        .timeline {
            border-left: 3px solid #dbeafe;
            margin-left: 8px;
            padding-left: 22px;
        }

        .timeline-item {
            position: relative;
            margin-bottom: 25px;
        }

        .timeline-item:last-child {
            margin-bottom: 0;
        }

        .timeline-item::before {
            content: "";
            position: absolute;
            left: -31px;
            top: 4px;
            width: 13px;
            height: 13px;
            background: #2563eb;
            border-radius: 50%;
        }

        .timeline-title {
            font-weight: bold;
            margin-bottom: 8px;
        }

        .timeline-message {
            color: #4b5563;
            line-height: 1.7;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .timeline-meta {
            color: #94a3b8;
            font-size: 12px;
            margin-top: 8px;
        }

        /* COMMENTS */

        .comment {
            padding: 16px;
            margin-bottom: 13px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 9px;
        }

        .comment:last-child {
            margin-bottom: 0;
        }

        .comment-header {
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 10px;
        }

        .comment-author {
            font-weight: bold;
        }

        .comment-role {
            color: #2563eb;
            font-size: 12px;
            margin-left: 5px;
        }

        .comment-date {
            color: #94a3b8;
            font-size: 12px;
        }

        .comment-body {
            color: #475569;
            line-height: 1.7;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .empty-state {
            padding: 22px;
            background: #f8fafc;
            border-radius: 8px;
            color: #64748b;
            text-align: center;
        }

        .footer {
            text-align: center;
            color: #94a3b8;
            font-size: 13px;
            margin-top: 25px;
        }

        @media (max-width: 600px) {

            body {
                padding: 16px;
            }

            .header {
                align-items: flex-start;
                flex-direction: column;
            }

            .info-grid {
                grid-template-columns: 1fr;
            }

            .card {
                padding: 18px;
            }

            .subject {
                font-size: 21px;
            }

        }

    </style>

</head>

<body>

<div class="container">

    <!-- HEADER -->

    <div class="header">

        <h1>Detail Tiket</h1>

        <a href="index.php" class="button">
            ← Kembali
        </a>

    </div>


    <!-- TICKET INFORMATION -->

    <div class="card">

        <div class="ticket-number">
            <?= sc_show_escape($ticket['ticket_number']) ?>
        </div>

        <h2 class="subject">
            <?= sc_show_escape($ticket['subject']) ?>
        </h2>

        <h3 class="section-title">
            Deskripsi Laporan
        </h3>

        <div class="description">
            <?= sc_show_escape($ticket['description']) ?>
        </div>

    </div>


    <!-- STATUS -->

    <div class="card">

        <h3 class="section-title">
            Informasi Status
        </h3>

        <div class="info-grid">

            <div class="info-item">

                <span class="info-label">Status</span>

                <span class="tag <?= sc_show_escape($status_class) ?>">
                    <?= sc_show_escape(
                        $ticket['status_name'] ?? 'Tidak diketahui'
                    ) ?>
                </span>

            </div>

            <div class="info-item">

                <span class="info-label">Prioritas</span>

                <span class="tag <?= sc_show_escape($priority_class) ?>">
                    <?= sc_show_escape(
                        $ticket['priority_name'] ?? 'Tidak diketahui'
                    ) ?>
                </span>

            </div>

            <div class="info-item">

                <span class="info-label">Kategori</span>

                <div class="info-value">
                    <?= sc_show_escape(
                        $ticket['category_name'] ?? 'Tidak diketahui'
                    ) ?>
                </div>

            </div>

            <div class="info-item">

                <span class="info-label">Tanggal Dibuat</span>

                <div class="info-value">
                    <?= sc_show_escape(
                        sc_show_date($ticket['created_at'])
                    ) ?>
                </div>

            </div>

            <div class="info-item">

                <span class="info-label">Terakhir Diperbarui</span>

                <div class="info-value">
                    <?= sc_show_escape(
                        sc_show_date($ticket['updated_at'])
                    ) ?>
                </div>

            </div>

            <div class="info-item">

                <span class="info-label">Tanggal Ditutup</span>

                <div class="info-value">
                    <?= sc_show_escape(
                        sc_show_date($ticket['closed_at'])
                    ) ?>
                </div>

            </div>

        </div>

    </div>


    <!-- REPORTER -->

    <div class="card">

        <h3 class="section-title">
            Informasi Pelapor
        </h3>

        <div class="info-grid">

            <div class="info-item">

                <span class="info-label">Nama</span>

                <div class="info-value">
                    <?= sc_show_escape($ticket['reporter_name']) ?>
                </div>

            </div>

            <div class="info-item">

                <span class="info-label">Email</span>

                <div class="info-value">
                    <?= sc_show_escape(
                        $ticket['display_reporter_email']
                    ) ?>
                </div>

            </div>

            <div class="info-item">

                <span class="info-label">Nomor HP</span>

                <div class="info-value">
                    <?= sc_show_escape(
                        $ticket['display_reporter_phone']
                    ) ?>
                </div>

            </div>

        </div>

    </div>


    <!-- RESOLUTION -->

    <?php if (!empty($ticket['resolution'])): ?>

        <div class="card">

            <h3 class="section-title">
                Penyelesaian Laporan
            </h3>

            <div class="resolution">
                <?= sc_show_escape($ticket['resolution']) ?>
            </div>

        </div>

    <?php endif; ?>


    <!-- TICKET HISTORY -->

    <div class="card">

        <h3 class="section-title">
            Riwayat Penanganan
        </h3>

        <?php if (empty($history)): ?>

            <div class="empty-state">
                Belum ada riwayat perubahan tiket.
            </div>

        <?php else: ?>

            <div class="timeline">

                <?php foreach ($history as $item): ?>

                    <div class="timeline-item">

                        <div class="timeline-title">

                            <?php if (
                                !empty($item['old_status']) ||
                                !empty($item['new_status'])
                            ): ?>

                                <?= sc_show_escape(
                                    $item['old_status'] ?? 'Status awal'
                                ) ?>

                                →

                                <?= sc_show_escape(
                                    $item['new_status'] ?? 'Tidak diketahui'
                                ) ?>

                            <?php else: ?>

                                Pembaruan tiket

                            <?php endif; ?>

                        </div>

                        <?php if (!empty($item['message'])): ?>

                            <div class="timeline-message">
                                <?= sc_show_escape($item['message']) ?>
                            </div>

                        <?php endif; ?>

                        <div class="timeline-meta">

                            Oleh:
                            <?= sc_show_escape($item['updated_by']) ?>

                            <br>

                            <?= sc_show_escape(
                                sc_show_date($item['created_at'])
                            ) ?>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </div>


    <!-- COMMENTS -->

    <div class="card">

        <h3 class="section-title">
            Komunikasi Tiket
        </h3>

        <?php if (empty($comments)): ?>

            <div class="empty-state">
                Belum ada komentar pada tiket ini.
            </div>

        <?php else: ?>

            <?php foreach ($comments as $comment): ?>

                <div class="comment">

                    <div class="comment-header">

                        <div>

                            <span class="comment-author">
                                <?= sc_show_escape(
                                    $comment['commenter_name']
                                ) ?>
                            </span>

                            <span class="comment-role">
                                <?= sc_show_escape(
                                    ucfirst(
                                        (string) $comment['commenter_role']
                                    )
                                ) ?>
                            </span>

                        </div>

                        <span class="comment-date">
                            <?= sc_show_escape(
                                sc_show_date($comment['created_at'])
                            ) ?>
                        </span>

                    </div>

                    <div class="comment-body">
                        <?= sc_show_escape($comment['comment']) ?>
                    </div>

                </div>

            <?php endforeach; ?>

        <?php endif; ?>

    </div>


    <!-- FOOTER -->

    <div class="footer">
        SchoolCare - Sistem Informasi Helpdesk Sekolah
    </div>

</div>

</body>
</html>
