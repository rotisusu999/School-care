<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/management.php';
require_once __DIR__ . '/../config/database.php';

require_login();

$userId = current_user_id();
$role = current_user_role();

$ticketId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$ticketId || $ticketId < 1) {
    http_response_code(400);
    exit('ID laporan tidak valid.');
}

$baseUrl = rtrim((string) SCHOOL_CARE_BASE_URL, '/');

$ticketWhere = 't.id = :ticket_id AND t.deleted_at IS NULL';
$ticketParams = ['ticket_id' => $ticketId];

if ($role === 'user') {
    $ticketWhere .= ' AND t.user_id = :viewer_id';
    $ticketParams['viewer_id'] = (int) $userId;
} elseif ($role === 'technician') {
    $ticketWhere .= ' AND t.assigned_to = :viewer_id';
    $ticketParams['viewer_id'] = (int) $userId;
}

$sql = "
    SELECT
        t.id,
        t.ticket_number,
        t.user_id,
        t.assigned_to,
        t.status_id,
        t.reporter_phone,
        t.reporter_email,
        t.subject,
        t.description,
        t.resolution,
        t.closed_at,
        t.created_at,
        t.updated_at,

        u.name AS reporter_name,
        u.username AS reporter_username,

        c.name AS category_name,
        s.name AS status_name,
        p.name AS priority_name,
        technician.name AS technician_name

    FROM tickets t

    INNER JOIN users u ON u.id = t.user_id
    INNER JOIN categories c ON c.id = t.category_id
    INNER JOIN ticket_statuses s ON s.id = t.status_id
    INNER JOIN ticket_priorities p ON p.id = t.priority_id
    LEFT JOIN users technician ON technician.id = t.assigned_to

    WHERE {$ticketWhere}
    LIMIT 1
";

$stmt = $pdo->prepare($sql);
$stmt->execute($ticketParams);
$ticket = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$ticket) {
    http_response_code(404);
    exit('Laporan tidak ditemukan.');
}

// User hanya boleh melihat laporan miliknya sendiri.
if ($role === 'user' && (int)$ticket['user_id'] !== (int)$userId) {
    http_response_code(403);
    exit('Kamu tidak memiliki izin melihat laporan ini.');
}

// Riwayat perubahan laporan.
$historyStmt = $pdo->prepare("
    SELECT
        tu.message,
        tu.created_at,
        old_status.name AS old_status_name,
        new_status.name AS new_status_name,
        actor.name AS actor_name

    FROM ticket_updates tu

    INNER JOIN users actor ON actor.id = tu.user_id
    LEFT JOIN ticket_statuses old_status
        ON old_status.id = tu.old_status_id
    LEFT JOIN ticket_statuses new_status
        ON new_status.id = tu.new_status_id

    WHERE tu.ticket_id = :ticket_id
    ORDER BY tu.created_at DESC, tu.id DESC
");

$historyStmt->execute(['ticket_id' => $ticketId]);
$history = $historyStmt->fetchAll(PDO::FETCH_ASSOC);

$commentSql = "SELECT tc.id,tc.comment,tc.visibility,tc.created_at,u.name AS commenter_name,u.role AS commenter_role FROM ticket_comments tc INNER JOIN users u ON u.id=tc.user_id WHERE tc.ticket_id=:ticket_id";
if ($role === 'user') { $commentSql .= " AND tc.visibility='public'"; }
$commentSql .= ' ORDER BY tc.created_at ASC,tc.id ASC';
$commentStmt = $pdo->prepare($commentSql);
$commentStmt->execute(['ticket_id' => $ticketId]);
$comments = $commentStmt->fetchAll(PDO::FETCH_ASSOC);
$csrfToken = generate_csrf_token();
$attachmentSql = 'SELECT a.id,a.original_name,a.mime_type,a.file_size,a.visibility,a.created_at,u.name AS uploader_name FROM ticket_attachments a INNER JOIN users u ON u.id=a.uploaded_by WHERE a.ticket_id=:ticket_id';
if ($role === 'user') { $attachmentSql .= " AND a.visibility='public'"; }
$attachmentSql .= ' ORDER BY a.created_at DESC,a.id DESC';
$attachmentStmt=$pdo->prepare($attachmentSql);$attachmentStmt->execute(['ticket_id'=>$ticketId]);$attachments=$attachmentStmt->fetchAll(PDO::FETCH_ASSOC);

function detail_escape(mixed $value): string
{
    return htmlspecialchars(
        (string)($value ?? '-'),
        ENT_QUOTES,
        'UTF-8'
    );
}

$status = strtolower((string)$ticket['status_name']);
$statusClass = match ($status) {
    'selesai', 'closed', 'resolved' => 'success',
    'diproses', 'in progress', 'processing' => 'progress',
    'ditolak', 'rejected', 'cancelled' => 'danger',
    default => 'pending'
};

$backUrl = $baseUrl . '/dashboard/index.php';
$reopenMessage = (string)($_SESSION['ticket_reopen_error'] ?? '');
unset($_SESSION['ticket_reopen_error']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Detail Laporan | School Care</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 30px 16px;
            background: #F4F7F9;
            color: #102C4C;
            font-family: Arial, sans-serif;
        }

        .container {
            max-width: 1000px;
            margin: auto;
        }

        .topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            margin-bottom: 24px;
            flex-wrap: wrap;
        }

        h1 {
            font-size: 27px;
            margin: 0 0 7px;
        }

        .subtitle {
            color: #64748b;
            margin: 0;
            font-size: 14px;
        }

        .card {
            background: #fff;
            border: 1px solid #e5eaf0;
            border-radius: 13px;
            padding: 25px;
            margin-bottom: 20px;
            box-shadow: 0 4px 18px rgba(16,44,76,.04);
        }

        .ticket-heading {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 22px;
        }

        .ticket-number {
            font-size: 13px;
            color: #64748b;
            margin-bottom: 8px;
        }

        .ticket-subject {
            font-size: 22px;
            font-weight: bold;
            margin: 0;
            overflow-wrap: anywhere;
        }

        .badge {
            display: inline-block;
            padding: 7px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }

        .pending {
            background: #fff7ed;
            color: #c2410c;
        }

        .progress {
            background: #eff6ff;
            color: #1d4ed8;
        }

        .success {
            background: #ecfdf5;
            color: #047857;
        }

        .danger {
            background: #fff1f2;
            color: #be123c;
        }

        .section-title {
            font-size: 17px;
            margin: 0 0 20px;
        }

        .grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
        }

        .info-label {
            font-size: 12px;
            color: #64748b;
            margin-bottom: 7px;
        }

        .info-value {
            font-size: 14px;
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        .description {
            white-space: pre-wrap;
            line-height: 1.7;
            font-size: 14px;
            color: #334155;
            overflow-wrap: anywhere;
        }

        .history-item {
            padding: 17px 0;
            border-bottom: 1px solid #edf0f4;
        }

        .history-item:last-child {
            border-bottom: none;
        }

        .history-title {
            font-size: 14px;
            font-weight: bold;
            margin-bottom: 7px;
        }

        .history-meta {
            font-size: 12px;
            color: #64748b;
            margin-bottom: 8px;
        }

        .history-message {
            font-size: 14px;
            color: #475569;
            line-height: 1.6;
            overflow-wrap: anywhere;
        }

        .btn {
            display: inline-block;
            border: none;
            border-radius: 8px;
            padding: 11px 17px;
            text-decoration: none;
            font-size: 13px;
            font-weight: bold;
            cursor: pointer;
        }

        .btn-primary {
            background: #0F766E;
            color: white;
        }

        .notice { padding: 12px 14px; margin: 14px 0; border-radius: 8px; background: #e0f2fe; color: #075985; }
        .notice.error { background: #fff1f2; color: #9f1239; }
        .btn-secondary {
            background: #e8edf2;
            color: #102C4C;
        }

        .empty {
            color: #64748b;
            font-size: 14px;
        }

        @media (max-width: 600px) {
            .grid {
                grid-template-columns: 1fr;
            }

            .card {
                padding: 19px;
            }

            h1 {
                font-size: 23px;
            }
        }
    </style>
</head>

<body>
<div class="container">

    <div class="topbar">
        <div>
            <h1>Detail Laporan</h1>
            <p class="subtitle">Informasi lengkap dan perkembangan laporan.</p>
        </div>

        <a href="<?= detail_escape($backUrl) ?>"
           class="btn btn-secondary">
            Kembali
        </a>
    </div>

    <div class="card">

        <div class="ticket-heading">
            <div>
                <div class="ticket-number">
                    <?= detail_escape($ticket['ticket_number']) ?>
                </div>

                <h2 class="ticket-subject">
                    <?= detail_escape($ticket['subject']) ?>
                </h2>
            </div>

            <span class="badge <?= detail_escape($statusClass) ?>">
                <?= detail_escape($ticket['status_name']) ?>
            </span>
        </div>

        <div class="grid">
            <div>
                <div class="info-label">Kategori</div>
                <div class="info-value">
                    <?= detail_escape($ticket['category_name']) ?>
                </div>
            </div>

            <div>
                <div class="info-label">Prioritas</div>
                <div class="info-value">
                    <?= detail_escape($ticket['priority_name']) ?>
                </div>
            </div>

            <div>
                <div class="info-label">Tanggal Dibuat</div>
                <div class="info-value">
                    <?= detail_escape($ticket['created_at']) ?>
                </div>
            </div>

            <div>
                <div class="info-label">Terakhir Diperbarui</div>
                <div class="info-value">
                    <?= detail_escape($ticket['updated_at']) ?>
                </div>
            </div>
        </div>

    </div>

    <div class="card">
        <h3 class="section-title">Informasi Pelapor</h3>

        <div class="grid">
            <div>
                <div class="info-label">Nama Pelapor</div>
                <div class="info-value">
                    <?= detail_escape($ticket['reporter_name']) ?>
                </div>
            </div>

            <div>
                <div class="info-label">Username</div>
                <div class="info-value">
                    <?= detail_escape($ticket['reporter_username']) ?>
                </div>
            </div>

            <div>
                <div class="info-label">Email Pelapor</div>
                <div class="info-value">
                    <?= detail_escape($ticket['reporter_email']) ?>
                </div>
            </div>

            <div>
                <div class="info-label">Nomor HP Pelapor</div>
                <div class="info-value">
                    <?= detail_escape($ticket['reporter_phone']) ?>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <h3 class="section-title">Deskripsi Permasalahan</h3>

        <div class="description">
            <?= detail_escape($ticket['description']) ?>
        </div>
    </div>

    <?php if (!empty($ticket['resolution'])): ?>
        <div class="card">
            <h3 class="section-title">Penyelesaian</h3>

            <div class="description">
                <?= detail_escape($ticket['resolution']) ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="card">
        <h3 class="section-title">Riwayat Laporan</h3>

        <?php if (empty($history)): ?>
            <p class="empty">Belum ada riwayat pembaruan laporan.</p>
        <?php else: ?>

            <?php foreach ($history as $item): ?>
                <div class="history-item">

                    <div class="history-title">
                        <?php if ($item['new_status_name']): ?>
                            Status:
                            <?= detail_escape($item['old_status_name'] ?? 'Baru') ?>
                            →
                            <?= detail_escape($item['new_status_name']) ?>
                        <?php else: ?>
                            Pembaruan laporan
                        <?php endif; ?>
                    </div>

                    <div class="history-meta">
                        <?= detail_escape($item['actor_name']) ?>
                        ·
                        <?= detail_escape($item['created_at']) ?>
                    </div>

                    <?php if (!empty($item['message'])): ?>
                        <div class="history-message">
                            <?= detail_escape($item['message']) ?>
                        </div>
                    <?php endif; ?>

                </div>
            <?php endforeach; ?>

        <?php endif; ?>
    </div>

    <div class="card">
        <h3 class="section-title">Lampiran & Bukti Penanganan</h3>
        <?php if (empty($attachments)): ?><p class="empty">Belum ada lampiran pada tiket ini.</p><?php else: ?>
            <?php foreach ($attachments as $attachment): ?>
                <div class="history-item"><strong><a href="<?= detail_escape($baseUrl) ?>/tickets/attachment-download.php?id=<?= (int)$attachment['id'] ?>"><?= detail_escape($attachment['original_name']) ?></a></strong><div class="history-meta"><?= detail_escape($attachment['uploader_name']) ?> · <?= number_format((int)$attachment['file_size']/1024,1) ?> KB · <?= detail_escape($attachment['created_at']) ?><?php if ($attachment['visibility']==='internal'): ?> · Internal<?php endif; ?></div></div>
            <?php endforeach; ?>
        <?php endif; ?>
        <form method="post" enctype="multipart/form-data" action="<?= detail_escape($baseUrl) ?>/tickets/attachment-upload.php" style="margin-top:18px;">
            <input type="hidden" name="csrf_token" value="<?= detail_escape($csrfToken) ?>"><input type="hidden" name="ticket_id" value="<?= (int)$ticket['id'] ?>">
            <label for="ticket-attachment" style="display:block;font-weight:700;margin-bottom:7px;">Unggah bukti atau dokumen</label><input type="file" id="ticket-attachment" name="attachment" accept="image/jpeg,image/png,image/webp,application/pdf" required>
            <?php if ($role !== 'user'): ?><label style="display:flex;gap:8px;align-items:center;margin:10px 0;font-size:13px;"><input type="checkbox" name="visibility" value="internal"> Lampiran internal (hanya Admin dan Technician)</label><?php endif; ?>
            <p class="muted">JPG, PNG, WEBP, atau PDF · maksimal 5 MB.</p><button type="submit" class="btn btn-primary">Unggah Lampiran</button>
        </form>
    </div>

    <div class="card">
        <h3 class="section-title">Komunikasi Tiket</h3>
        <?php if (empty($comments)): ?>
            <p class="empty">Belum ada komentar pada tiket ini.</p>
        <?php else: foreach ($comments as $comment): ?>
            <div class="history-item">
                <div class="history-title"><?= detail_escape($comment['commenter_name']) ?> · <?= detail_escape(ucfirst((string)$comment['commenter_role'])) ?><?php if ($comment['visibility'] === 'internal'): ?> · Catatan internal<?php endif; ?></div>
                <div class="history-meta"><?= detail_escape($comment['created_at']) ?></div>
                <div class="history-message"><?= detail_escape($comment['comment']) ?></div>
            </div>
        <?php endforeach; endif; ?>
        <form method="post" action="<?= detail_escape($baseUrl) ?>/tickets/comment.php" style="margin-top:18px;">
            <input type="hidden" name="csrf_token" value="<?= detail_escape($csrfToken) ?>">
            <input type="hidden" name="ticket_id" value="<?= (int)$ticket['id'] ?>">
            <label for="ticket-comment" style="display:block;font-weight:700;margin-bottom:7px;">Tulis komentar</label>
            <textarea id="ticket-comment" name="comment" maxlength="5000" required style="width:100%;min-height:100px;padding:12px;border:1px solid #cbd5e1;border-radius:8px;font:inherit;"></textarea>
            <?php if ($role !== 'user'): ?>
                <label style="display:flex;gap:8px;align-items:center;margin:10px 0;font-size:13px;"><input type="checkbox" name="visibility" value="internal"> Jadikan catatan internal (hanya Admin dan Technician)</label>
            <?php endif; ?>
            <button type="submit" class="btn btn-primary">Kirim Komentar</button>
        </form>
    </div>
<?php if ($reopenMessage !== ''): ?><div class="notice error" role="alert"><?= detail_escape($reopenMessage) ?></div><?php endif; ?>
<?php if (($_GET['reopened'] ?? '') === '1'): ?><div class="notice" role="status">Tiket berhasil dibuka kembali.</div><?php endif; ?>
<?php if ($role === 'admin' && in_array(strtolower((string)$ticket['status_name']), ['resolved','closed'], true)): ?>
<form method="post" action="<?= detail_escape($baseUrl) ?>/tickets/reopen.php" style="margin:14px 0;" onsubmit="return confirm('Buka kembali tiket ini?')">
<input type="hidden" name="csrf_token" value="<?= detail_escape($csrfToken) ?>"><input type="hidden" name="ticket_id" value="<?= (int)$ticket['id'] ?>"><button type="submit" class="btn btn-primary">Buka Kembali Tiket</button></form>
<?php endif; ?>
<?php if ($role !== 'technician'): ?>
<a href="update.php?id=<?= (int) $ticket['id'] ?>"
   class="btn btn-primary">
    Edit Tiket
</a>
<?php endif; ?>
</div>
</body>
</html>
