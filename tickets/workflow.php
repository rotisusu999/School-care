<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SCHOOL CARE - TICKET WORKFLOW
|--------------------------------------------------------------------------
| Admin: melihat seluruh tiket, menugaskan / mengganti teknisi,
|        dan memantau riwayat penugasan.
| Technician: melihat tiket yang ditugaskan kepadanya dan memperbarui status.
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../includes/auth.php';
require_login();
require_role(['admin', 'technician']);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/function.php';
require_once __DIR__ . '/../includes/csrf.php';

$userId = (int) current_user_id();
$role = (string) current_user_role();
$baseUrl = rtrim((string) SCHOOL_CARE_BASE_URL, '/');

$messages = [
    'assigned' => ['success', 'Teknisi berhasil ditugaskan.'],
    'reassigned' => ['success', 'Penugasan teknisi berhasil diperbarui.'],
    'started' => ['success', 'Tiket mulai dikerjakan.'],
    'resolved' => ['success', 'Tiket berhasil diselesaikan.'],
    'closed' => ['success', 'Tiket berhasil ditutup.'],
    'updated' => ['success', 'Status tiket berhasil diperbarui.'],
    'invalid_csrf' => ['error', 'Token keamanan tidak valid. Muat ulang halaman.'],
    'invalid_input' => ['error', 'Data yang dikirim tidak valid.'],
    'invalid_status' => ['error', 'Status tiket tidak valid.'],
    'not_found' => ['error', 'Tiket tidak ditemukan atau sudah dihapus.'],
    'invalid_technician' => ['error', 'Teknisi tidak ditemukan atau akun tidak aktif.'],
    'assignment_locked' => ['error', 'Tiket yang sudah selesai tidak dapat ditugaskan ulang.'],
    'already_assigned' => ['error', 'Tiket sudah ditugaskan kepada teknisi tersebut.'],
    'reason_required' => ['error', 'Alasan penugasan ulang wajib diisi.'],
    'forbidden' => ['error', 'Kamu tidak memiliki akses terhadap tiket ini.'],
    'invalid_transition' => ['error', 'Perubahan status tidak diperbolehkan.'],
    'assignment_required' => ['error', 'Tiket harus memiliki teknisi sebelum status penanganan diperbarui.'],
    'resolution_required' => ['error', 'Keterangan penyelesaian wajib diisi.'],
    'database_error' => ['error', 'Terjadi kesalahan database. Periksa log server.'],
    'system_error' => ['error', 'Terjadi kesalahan sistem. Periksa log server.'],
    'failed' => ['error', 'Operasi gagal. Periksa log server.'],
];

$result = $_GET['result'] ?? '';
$notice = is_string($result) ? ($messages[$result] ?? null) : null;
$csrfToken = generate_csrf_token();

$tickets = [];
$technicians = [];
$assignmentHistory = [];
$statusIds = [];
$errorMessage = '';

try {
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    // Resolve status IDs by name instead of relying on hard-coded IDs.
    foreach ($pdo->query('SELECT id, name FROM ticket_statuses')->fetchAll() as $statusRow) {
        $statusIds[strtolower(trim((string) $statusRow['name']))] = (int) $statusRow['id'];
    }

    foreach (['open', 'assigned', 'in progress', 'resolved', 'closed'] as $requiredStatus) {
        if (!isset($statusIds[$requiredStatus])) {
            throw new RuntimeException('Status tiket tidak lengkap: ' . $requiredStatus);
        }
    }

    $usersHasDeletedAt = (int) $pdo->query("
        SELECT COUNT(*)
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'users'
          AND COLUMN_NAME = 'deleted_at'
    ")->fetchColumn() > 0;

    $userDeletedCondition = $usersHasDeletedAt ? ' AND u.deleted_at IS NULL' : '';

    if ($role === 'admin') {
        $technicianSql = "
            SELECT u.id, u.name, u.username
            FROM users u
            WHERE u.role = 'technician'
              AND u.is_active = 1
              {$userDeletedCondition}
            ORDER BY u.name ASC
        ";
        $technicians = $pdo->query($technicianSql)->fetchAll();
    }

    $ticketSql = "
        SELECT
            t.id,
            t.ticket_number,
            t.user_id,
            t.subject,
            t.description,
            t.assigned_to,
            t.status_id,
            t.priority_id,
            t.resolution,
            t.created_at,
            t.updated_at,
            t.closed_at,
            c.name AS category_name,
            s.name AS status_name,
            p.name AS priority_name,
            reporter.name AS reporter_name,
            technician.name AS technician_name
        FROM tickets t
        INNER JOIN categories c ON c.id = t.category_id
        INNER JOIN ticket_statuses s ON s.id = t.status_id
        INNER JOIN ticket_priorities p ON p.id = t.priority_id
        LEFT JOIN users reporter ON reporter.id = t.user_id
        LEFT JOIN users technician ON technician.id = t.assigned_to
        WHERE t.deleted_at IS NULL
    ";

    $ticketParams = [];
    if ($role === 'technician') {
        $ticketSql .= ' AND t.assigned_to = :technician_id';
        $ticketParams['technician_id'] = $userId;
    }

    $ticketSql .= "
        ORDER BY
            CASE WHEN s.name IN ('Assigned', 'In Progress') THEN 0 ELSE 1 END,
            p.priority_level DESC,
            t.created_at DESC,
            t.id DESC
        LIMIT 100
    ";

    $ticketStatement = $pdo->prepare($ticketSql);
    $ticketStatement->execute($ticketParams);
    $tickets = $ticketStatement->fetchAll();

    if ($tickets !== []) {
        $ticketIds = array_values(array_unique(array_map(
            static fn(array $ticket): int => (int) $ticket['id'],
            $tickets
        )));

        $placeholders = [];
        $historyParams = [];
        foreach ($ticketIds as $index => $ticketId) {
            $placeholder = ':ticket_' . $index;
            $placeholders[] = $placeholder;
            $historyParams['ticket_' . $index] = $ticketId;
        }

        $historySql = '
            SELECT
                a.id,
                a.ticket_id,
                a.technician_id,
                a.assigned_by,
                a.assigned_at,
                a.unassigned_at,
                a.assignment_note,
                a.reassignment_reason,
                technician.name AS technician_name,
                assigning_admin.name AS assigned_by_name
            FROM ticket_assignments a
            LEFT JOIN users technician ON technician.id = a.technician_id
            LEFT JOIN users assigning_admin ON assigning_admin.id = a.assigned_by
            WHERE a.ticket_id IN (' . implode(', ', $placeholders) . ')
            ORDER BY a.ticket_id ASC, a.assigned_at DESC, a.id DESC
        ';

        $historyStatement = $pdo->prepare($historySql);
        $historyStatement->execute($historyParams);

        foreach ($historyStatement->fetchAll() as $historyRow) {
            $assignmentHistory[(int) $historyRow['ticket_id']][] = $historyRow;
        }
    }
} catch (Throwable $exception) {
    error_log('[School Care Workflow] ' . $exception->getMessage());
    $errorMessage = 'Data workflow tidak dapat dimuat. Periksa konfigurasi database dan log Apache.';
}

$formatDate = static function (?string $value): string {
    if ($value === null || $value === '') {
        return '-';
    }
    $timestamp = strtotime($value);
    return $timestamp === false ? '-' : date('d M Y, H:i', $timestamp);
};

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Workflow Tiket | School Care</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 24px; color: #102C4C; background: #F4F7F9; font-family: Arial, sans-serif; }
        .container { width: min(1180px, 100%); margin: 0 auto; }
        .page-heading { display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 16px; margin-bottom: 22px; }
        .page-heading h1 { margin: 0 0 7px; font-size: 27px; }
        .muted { color: #64748b; line-height: 1.6; }
        .button, button { display: inline-block; padding: 10px 15px; border: 0; border-radius: 8px; background: #102C4C; color: #fff; text-decoration: none; cursor: pointer; font: inherit; }
        .button:hover, button:hover { background: #17466a; }
        .notice { padding: 13px 15px; border-radius: 8px; margin: 0 0 18px; background: #e0f2fe; color: #075985; }
        .notice.error { background: #fee2e2; color: #991b1b; }
        .ticket-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px; margin-bottom: 18px; box-shadow: 0 3px 12px rgba(15,23,42,.04); }
        .ticket-card h2 { font-size: 19px; margin: 0 0 10px; }
        .ticket-meta { display: flex; flex-wrap: wrap; gap: 8px 16px; margin: 12px 0; color: #64748b; font-size: 13px; }
        .ticket-description { white-space: pre-wrap; line-height: 1.65; margin: 14px 0; }
        .badge { display: inline-block; padding: 5px 9px; border-radius: 999px; background: #e2e8f0; color: #334155; font-size: 12px; font-weight: 700; }
        .badge-critical, .badge-high { background: #fee2e2; color: #991b1b; }
        .badge-medium { background: #fef3c7; color: #92400e; }
        .badge-low { background: #dcfce7; color: #166534; }
        .form-grid { display: grid; grid-template-columns: repeat(2, minmax(0,1fr)); gap: 14px; border-top: 1px solid #e2e8f0; margin-top: 16px; padding-top: 16px; }
        .form-field { min-width: 0; }
        .form-field.full { grid-column: 1 / -1; }
        label { display: block; margin-bottom: 6px; font-weight: 700; font-size: 13px; }
        select, textarea { width: 100%; padding: 10px 11px; border: 1px solid #cbd5e1; border-radius: 7px; background: #fff; color: #102C4C; font: inherit; }
        textarea { min-height: 82px; resize: vertical; }
        .form-help { color: #64748b; font-size: 12px; margin: 6px 0 0; }
        .empty { padding: 40px 20px; border-radius: 12px; background: #fff; text-align: center; color: #64748b; }
        details { margin-top: 16px; padding-top: 12px; border-top: 1px solid #e2e8f0; }
        summary { cursor: pointer; font-weight: 700; }
        .history-list { padding-left: 20px; color: #64748b; line-height: 1.7; }
        @media (max-width: 680px) { body { padding: 14px; } .ticket-card { padding: 16px; } .form-grid { grid-template-columns: 1fr; } .form-field.full { grid-column: auto; } }
    </style>
</head>
<body>
<div class="container">
    <header class="page-heading">
        <div>
            <h1>Workflow Tiket</h1>
            <p class="muted">Kelola penugasan dan pantau proses penyelesaian laporan.</p>
            <p class="muted">Role: <strong><?= e(ucfirst($role)) ?></strong> · Tiket ditampilkan: <strong><?= count($tickets) ?></strong></p>
        </div>
        <a class="button" href="<?= e($baseUrl) ?>/dashboard/index.php">Kembali ke Dashboard</a>
    </header>

    <?php if ($notice !== null): ?>
        <div class="notice<?= $notice[0] === 'error' ? ' error' : '' ?>" role="status">
            <?= e($notice[1]) ?>
        </div>
    <?php endif; ?>

    <?php if ($errorMessage !== ''): ?>
        <div class="notice error" role="alert"><?= e($errorMessage) ?></div>
    <?php elseif ($tickets === []): ?>
        <div class="empty">
            <h2>Belum Ada Tiket</h2>
            <p>Tidak ditemukan tiket yang sesuai dengan akun atau hak akses kamu.</p>
        </div>
    <?php endif; ?>

    <?php foreach ($tickets as $ticket): ?>
        <?php
        $ticketId = (int) $ticket['id'];
        $currentStatusId = (int) $ticket['status_id'];
        $currentStatus = strtolower(trim((string) $ticket['status_name']));
        $isAssigned = $ticket['assigned_to'] !== null;
        $priorityClass = strtolower((string) $ticket['priority_name']);
        if (!in_array($priorityClass, ['low', 'medium', 'high', 'critical'], true)) {
            $priorityClass = '';
        }

        $allowedStatuses = [];
        if ($currentStatus === 'assigned') {
            $allowedStatuses[$statusIds['in progress']] = 'In Progress';
        } elseif ($currentStatus === 'in progress') {
            $allowedStatuses[$statusIds['resolved']] = 'Resolved';
        } elseif ($role === 'admin' && $currentStatus === 'resolved') {
            $allowedStatuses[$statusIds['closed']] = 'Closed';
        }
        ?>

        <article class="ticket-card" id="ticket-<?= $ticketId ?>">
            <h2><?= e($ticket['ticket_number']) ?> · <?= e($ticket['subject']) ?></h2>
            <div class="ticket-meta">
                <span>Pelapor: <?= e($ticket['reporter_name'] ?? '-') ?></span>
                <span>Kategori: <?= e($ticket['category_name']) ?></span>
                <span>Prioritas: <span class="badge<?= $priorityClass !== '' ? ' badge-' . e($priorityClass) : '' ?>"><?= e($ticket['priority_name']) ?></span></span>
                <span>Status: <span class="badge"><?= e($ticket['status_name']) ?></span></span>
                <span>Teknisi: <?= e($ticket['technician_name'] ?? 'Belum ditugaskan') ?></span>
                <span>Dibuat: <?= e($formatDate($ticket['created_at'] ?? null)) ?></span>
            </div>

            <h3>Deskripsi Laporan</h3>
            <div class="ticket-description"><?= e($ticket['description']) ?></div>

            <?php if (!empty($ticket['resolution'])): ?>
                <div class="notice">
                    <strong>Keterangan Penyelesaian</strong>
                    <p><?= nl2br(e($ticket['resolution'])) ?></p>
                </div>
            <?php endif; ?>

            <p><a href="<?= e($baseUrl) ?>/tickets/detail.php?id=<?= $ticketId ?>">Buka detail tiket</a></p>

            <?php if (!empty($assignmentHistory[$ticketId])): ?>
                <details>
                    <summary>Riwayat Penugasan (<?= count($assignmentHistory[$ticketId]) ?>)</summary>
                    <ul class="history-list">
                        <?php foreach ($assignmentHistory[$ticketId] as $history): ?>
                            <li>
                                <strong><?= e($history['technician_name'] ?? ('Teknisi #' . (int) $history['technician_id'])) ?></strong>
                                · <?= e($formatDate($history['assigned_at'] ?? null)) ?>
                                · Oleh <?= e($history['assigned_by_name'] ?? 'Tidak tercatat / migrasi lama') ?>
                                · <?= $history['unassigned_at'] === null ? 'Penugasan aktif' : 'Berakhir ' . e($formatDate($history['unassigned_at'])) ?>
                                <?php if (!empty($history['assignment_note'])): ?>
                                    <br>Catatan: <?= e($history['assignment_note']) ?>
                                <?php endif; ?>
                                <?php if (!empty($history['reassignment_reason'])): ?>
                                    <br>Alasan pengalihan: <?= e($history['reassignment_reason']) ?>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </details>
            <?php endif; ?>

            <?php if ($role === 'admin' && in_array($currentStatus, ['open', 'assigned', 'in progress'], true)): ?>
                <form action="<?= e($baseUrl) ?>/tickets/assign.php" method="post" class="form-grid">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">

                    <div class="form-field">
                        <label for="technician-<?= $ticketId ?>">Pilih Teknisi</label>
                        <select name="technician_id" id="technician-<?= $ticketId ?>" required>
                            <option value="">-- Pilih teknisi --</option>
                            <?php foreach ($technicians as $technician): ?>
                                <option value="<?= (int) $technician['id'] ?>"<?= (int) ($ticket['assigned_to'] ?? 0) === (int) $technician['id'] ? ' selected' : '' ?>>
                                    <?= e($technician['name']) ?> (<?= e($technician['username']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <p class="form-help">Hanya akun Technician aktif yang dapat menerima tugas.</p>
                    </div>

                    <div class="form-field">
                        <label for="assignment-note-<?= $ticketId ?>">Catatan Penugasan</label>
                        <textarea name="assignment_note" id="assignment-note-<?= $ticketId ?>" maxlength="4000" placeholder="Catatan tambahan (opsional)"></textarea>
                    </div>

                    <?php if ($isAssigned): ?>
                        <div class="form-field full">
                            <label for="reassignment-reason-<?= $ticketId ?>">Alasan Penugasan Ulang</label>
                            <textarea name="reassignment_reason" id="reassignment-reason-<?= $ticketId ?>" maxlength="4000" required placeholder="Jelaskan alasan teknisi diganti."></textarea>
                        </div>
                    <?php else: ?>
                        <input type="hidden" name="reassignment_reason" value="">
                    <?php endif; ?>

                    <div class="form-field full">
                        <?php if ($technicians === []): ?>
                            <p class="muted">Belum ada teknisi aktif. Aktifkan atau buat akun Technician terlebih dahulu.</p>
                        <?php else: ?>
                            <button type="submit"><?= $isAssigned ? 'Simpan Penugasan Ulang' : 'Tugaskan Teknisi' ?></button>
                        <?php endif; ?>
                    </div>
                </form>
            <?php endif; ?>

            <?php if ($allowedStatuses !== []): ?>
                <form action="<?= e($baseUrl) ?>/tickets/update-status.php" method="post" class="form-grid">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
                    <div class="form-field">
                        <label for="status-<?= $ticketId ?>">Perbarui Status</label>
                        <select name="status_id" id="status-<?= $ticketId ?>" required>
                            <?php foreach ($allowedStatuses as $statusId => $statusLabel): ?>
                                <option value="<?= (int) $statusId ?>"><?= e($statusLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if (isset($allowedStatuses[$statusIds['resolved']])): ?>
                        <div class="form-field">
                            <label for="resolution-<?= $ticketId ?>">Keterangan Penyelesaian</label>
                            <textarea name="resolution" id="resolution-<?= $ticketId ?>" maxlength="40000" required placeholder="Jelaskan tindakan dan hasil penanganan."></textarea>
                        </div>
                    <?php endif; ?>
                    <div class="form-field full">
                        <button type="submit">Simpan Perubahan Status</button>
                    </div>
                </form>
            <?php elseif ($currentStatus === 'open' && $role === 'admin'): ?>
                <p class="muted">Tiket menunggu penugasan teknisi.</p>
            <?php elseif ($currentStatus === 'closed'): ?>
                <p class="muted">Tiket sudah ditutup dan tidak dapat diperbarui.</p>
            <?php endif; ?>
        </article>
    <?php endforeach; ?>
</div>
</body>
</html>
