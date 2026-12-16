<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SCHOOL CARE - UPDATE TICKET
|--------------------------------------------------------------------------
| Admin : Edit informasi dan prioritas tiket
| User  : Edit tiket miliknya yang masih Open
| Tech  : Perubahan status melalui update-status.php
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../includes/management.php';
require_once __DIR__ . '/../config/database.php';

require_login();

date_default_timezone_set('Asia/Jakarta');

/*
|--------------------------------------------------------------------------
| IDENTITY
|--------------------------------------------------------------------------
*/

$userId = current_user_id();
$userRole = current_user_role();

if (!$userId || !$userRole) {
    http_response_code(403);
    exit('Akses ditolak.');
}

$isAdmin = $userRole === 'admin';
$isUser = $userRole === 'user';

// Technician menggunakan endpoint workflow.
if (!$isAdmin && !$isUser) {
    http_response_code(403);
    exit('Technician harus menggunakan fitur Workflow Tiket.');
}

/*
|--------------------------------------------------------------------------
| TICKET ID
|--------------------------------------------------------------------------
*/

$ticketId = filter_var(
    $_GET['id'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$ticketId || $ticketId < 1) {
    http_response_code(400);
    exit('ID tiket tidak valid.');
}

/*
|--------------------------------------------------------------------------
| LOAD TICKET
|--------------------------------------------------------------------------
*/

try {

    $sql = "
        SELECT
            id,
            ticket_number,
            user_id,
            category_id,
            status_id,
            priority_id,
            priority_reason,
            assigned_to,
            subject,
            description,
            deleted_at
        FROM tickets
        WHERE id = :id
          AND deleted_at IS NULL
    ";

    $params = [
        'id' => $ticketId
    ];

    // User hanya boleh mengakses tiket miliknya.
    if ($isUser) {
        $sql .= " AND user_id = :user_id";
        $params['user_id'] = $userId;
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $ticket = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$ticket) {
        http_response_code(404);
        exit('Tiket tidak ditemukan atau akses ditolak.');
    }

    /*
    |--------------------------------------------------------------------------
    | USER EDIT PERMISSION
    |--------------------------------------------------------------------------
    */

    // Status 1 = Open.
    if ($isUser && ((int) $ticket['status_id'] !== 1 || $ticket['assigned_to'] !== null)) {
        http_response_code(403);
        exit('Tiket tidak dapat diedit karena sudah diproses.');
    }

    /*
    |--------------------------------------------------------------------------
    | LOAD CATEGORIES
    |--------------------------------------------------------------------------
    */

    $categories = $pdo->query("
        SELECT id, name
        FROM categories
        ORDER BY name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    /*
    |--------------------------------------------------------------------------
    | LOAD PRIORITIES
    |--------------------------------------------------------------------------
    */

    $priorities = [];

    if ($isAdmin) {
        $priorities = $pdo->query("
            SELECT id, name
            FROM ticket_priorities
            ORDER BY id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
    }

} catch (PDOException $e) {

    error_log('School Care Load Update: ' . $e->getMessage());

    http_response_code(500);
    exit('Gagal memuat data tiket.');

}

/*
|--------------------------------------------------------------------------
| FORM DATA
|--------------------------------------------------------------------------
*/

$formData = [
    'subject' => (string) $ticket['subject'],
    'description' => (string) $ticket['description'],
    'category_id' => (string) $ticket['category_id'],
    'priority_id' => (string) $ticket['priority_id'],
    'priority_reason' => (string) ($ticket['priority_reason'] ?? '')
];

$errors = [];

/*
|--------------------------------------------------------------------------
| PROCESS UPDATE
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /*
    |--------------------------------------------------------------------------
    | CSRF VALIDATION
    |--------------------------------------------------------------------------
    */

    $csrfToken = $_POST['csrf_token'] ?? '';

    if (!verify_csrf_token($csrfToken)) {
        http_response_code(403);
        exit('CSRF token tidak valid.');
    }

    /*
    |--------------------------------------------------------------------------
    | INPUT VALIDATION
    |--------------------------------------------------------------------------
    */

    $formData['subject'] = trim(
        (string) ($_POST['subject'] ?? '')
    );

    $formData['description'] = trim(
        (string) ($_POST['description'] ?? '')
    );

    $formData['category_id'] = (string) (
        $_POST['category_id'] ?? ''
    );

    if ($isAdmin) {
        $formData['priority_id'] = (string) ($_POST['priority_id'] ?? '');
        $formData['priority_reason'] = trim((string) ($_POST['priority_reason'] ?? ''));
        if (strlen($formData['priority_reason']) > 500) {
            $errors[] = 'Alasan perubahan prioritas maksimal 500 karakter.';
        }
    }

    // Subject validation.
    if ($formData['subject'] === '') {

        $errors[] = 'Subjek tiket wajib diisi.';

    } elseif ((function_exists('mb_strlen') ? mb_strlen($formData['subject'], 'UTF-8') : strlen($formData['subject'])) > 200) {

        $errors[] = 'Subjek maksimal 200 karakter.';

    }

    // Description validation.
    if ($formData['description'] === '') {

        $errors[] = 'Deskripsi tiket wajib diisi.';

    } elseif ((function_exists('mb_strlen') ? mb_strlen($formData['description'], 'UTF-8') : strlen($formData['description'])) > 5000) {

        $errors[] = 'Deskripsi maksimal 5000 karakter.';

    }

    // Category validation.
    $categoryId = filter_var(
        $formData['category_id'],
        FILTER_VALIDATE_INT
    );

    if (!$categoryId || $categoryId < 1) {

        $errors[] = 'Kategori tidak valid.';

    } else {

        $check = $pdo->prepare("
            SELECT id
            FROM categories
            WHERE id = :id
            LIMIT 1
        ");

        $check->execute([
            'id' => $categoryId
        ]);

        if (!$check->fetchColumn()) {
            $errors[] = 'Kategori tidak ditemukan.';
        }
    }

    // Priority validation (admin only).
    $priorityId = (int) $ticket['priority_id'];

    if ($isAdmin) {

        $validatedPriority = filter_var(
            $formData['priority_id'],
            FILTER_VALIDATE_INT
        );

        if (!$validatedPriority || $validatedPriority < 1) {

            $errors[] = 'Prioritas tidak valid.';

        } else {

            $check = $pdo->prepare("
                SELECT id
                FROM ticket_priorities
                WHERE id = :id
                LIMIT 1
            ");

            $check->execute([
                'id' => $validatedPriority
            ]);

            if (!$check->fetchColumn()) {
                $errors[] = 'Prioritas tidak ditemukan.';
            } else {
                $priorityId = (int) $validatedPriority;
            }
        }
        if ($priorityId !== (int) $ticket['priority_id'] && $formData['priority_reason'] === '') {
            $errors[] = 'Alasan wajib diisi ketika Admin mengubah prioritas tiket.';
        }
    }

    /*
    |--------------------------------------------------------------------------
    | SAVE CHANGES
    |--------------------------------------------------------------------------
    */

    if (empty($errors)) {

        try {

            $pdo->beginTransaction();

            /*
            |--------------------------------------------------------------------------
            | RECHECK PERMISSION
            |--------------------------------------------------------------------------
            | Lock ticket to prevent concurrent modifications.
            */

            $lockSql = "
                SELECT
                    id,
                    user_id,
                    status_id,
                    assigned_to,
                    ticket_number,
                    priority_id
                FROM tickets
                WHERE id = :id
                  AND deleted_at IS NULL
                FOR UPDATE
            ";

            $lockParams = [
                'id' => $ticketId
            ];

            if ($isUser) {
                $lockSql .= " AND user_id = :user_id";
                $lockParams['user_id'] = $userId;
            }

            $lockStmt = $pdo->prepare($lockSql);
            $lockStmt->execute($lockParams);

            $lockedTicket = $lockStmt->fetch(PDO::FETCH_ASSOC);

            if (!$lockedTicket) {
                throw new RuntimeException(
                    'Tiket tidak ditemukan atau akses telah berubah.'
                );
            }

            // Recheck user permission inside transaction.
            if (
                $isUser &&
                ((int) $lockedTicket['status_id'] !== 1 || $lockedTicket['assigned_to'] !== null)
            ) {
                throw new RuntimeException(
                    'Tiket sudah diproses dan tidak dapat diedit.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | UPDATE QUERY
            |--------------------------------------------------------------------------
            */

            if ($isAdmin && $priorityId !== (int) $lockedTicket['priority_id'] && $formData['priority_reason'] === '') {
                throw new RuntimeException('Alasan perubahan prioritas wajib diisi.');
            }

            $sql = "
                UPDATE tickets
                SET
                    subject = :subject,
                    description = :description,
                    category_id = :category_id,
                    priority_id = :priority_id,
                    priority_reason = :priority_reason,
                    updated_at = NOW()
                WHERE id = :id
                  AND deleted_at IS NULL
            ";

            $updateStmt = $pdo->prepare($sql);

            $updateStmt->execute([
                'subject' => $formData['subject'],
                'description' => $formData['description'],
                'category_id' => (int) $categoryId,
                'priority_id' => $priorityId,
                'priority_reason' => $isAdmin ? ($formData['priority_reason'] !== '' ? $formData['priority_reason'] : ($ticket['priority_reason'] ?? null)) : ($ticket['priority_reason'] ?? null),
                'id' => $ticketId
            ]);

            $changeMessage = $isAdmin
                ? 'Admin memperbarui informasi tiket.'
                : 'Pelapor memperbarui informasi tiket sebelum penugasan.';
            if ($isAdmin && $priorityId !== (int) $lockedTicket['priority_id']) {
                $changeMessage .= ' Prioritas diubah dengan alasan: ' . $formData['priority_reason'];
            }
            $activity = $pdo->prepare('INSERT INTO ticket_updates (ticket_id,user_id,old_status_id,new_status_id,message) VALUES (:ticket_id,:user_id,NULL,NULL,:message)');
            $activity->execute(['ticket_id' => $ticketId, 'user_id' => $userId, 'message' => $changeMessage]);
            sc_audit_log($pdo, 'ticket.updated', 'ticket', (int) $ticketId, $changeMessage, [
                'category_id' => (int) $categoryId,
                'priority_id' => $priorityId,
                'actor_role' => $userRole,
            ]);
            if ($isAdmin) {
                sc_notify_user($pdo, (int) $lockedTicket['user_id'], 'ticket_updated', 'Informasi tiket diperbarui', (string) $lockedTicket['ticket_number'] . ' telah diperbarui oleh Admin.', (int) $ticketId);
                if (!empty($lockedTicket['assigned_to'])) {
                    sc_notify_user($pdo, (int) $lockedTicket['assigned_to'], 'ticket_updated', 'Detail tiket diperbarui', (string) $lockedTicket['ticket_number'] . ' telah diperbarui oleh Admin.', (int) $ticketId);
                }
            } else {
                $admins = $pdo->query("SELECT id FROM users WHERE role='admin' AND is_active=1 AND deleted_at IS NULL")->fetchAll(PDO::FETCH_COLUMN);
                foreach ($admins as $adminId) { sc_notify_user($pdo, (int) $adminId, 'ticket_updated', 'Pelapor memperbarui tiket', (string) $lockedTicket['ticket_number'] . ' diperbarui oleh pelapor.', (int) $ticketId); }
            }
            $pdo->commit();

            /*
            |--------------------------------------------------------------------------
            | REDIRECT
            |--------------------------------------------------------------------------
            */

            $redirectUrl = $isUser
                ? 'show.php?ticket=' . rawurlencode((string) $lockedTicket['ticket_number']) . '&updated=1'
                : 'detail.php?id=' . $ticketId . '&updated=1';
            header('Location: ' . $redirectUrl, true, 303);
            exit;

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'School Care Update Ticket: ' . $e->getMessage()
            );

            $errors[] = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Terjadi kesalahan saat memperbarui tiket.';
        }
    }
}

/*
|--------------------------------------------------------------------------
| PAGE CONFIGURATION
|--------------------------------------------------------------------------
*/

$pageTitle = 'Edit Tiket';
$pageDescription = 'Perbarui informasi tiket School Care.';

require_once __DIR__ . '/../includes/header.php';

?>

<div class="page-container">

    <div class="page-header">

        <div>
            <h1>Edit Tiket</h1>

            <p>
                <?= e($ticket['ticket_number']) ?>
            </p>
        </div>

        <a
            href="detail.php?id=<?= (int) $ticketId ?>"
            class="btn btn-secondary"
        >
            Kembali
        </a>

    </div>

    <?php if (!empty($errors)): ?>

        <div class="alert alert-danger" role="alert">

            <strong>Gagal memperbarui tiket:</strong>

            <ul>
                <?php foreach ($errors as $error): ?>

                    <li><?= e($error) ?></li>

                <?php endforeach; ?>
            </ul>

        </div>

    <?php endif; ?>

    <div class="card">

        <div class="card-header">
            <h2>Informasi Tiket</h2>
        </div>

        <form
            method="POST"
            action="update.php?id=<?= (int) $ticketId ?>"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e(generate_csrf_token()) ?>"
            >

            <div class="form-group">

                <label for="subject">
                    Subjek Tiket
                </label>

                <input
                    type="text"
                    id="subject"
                    name="subject"
                    maxlength="200"
                    value="<?= e($formData['subject']) ?>"
                    required
                >

            </div>

            <div class="form-group">

                <label for="description">
                    Deskripsi Tiket
                </label>

                <textarea
                    id="description"
                    name="description"
                    rows="6"
                    maxlength="5000"
                    required
                ><?= e($formData['description']) ?></textarea>

            </div>

            <div class="form-group">

                <label for="category_id">
                    Kategori
                </label>

                <select
                    id="category_id"
                    name="category_id"
                    required
                >

                    <option value="">
                        Pilih Kategori
                    </option>

                    <?php foreach ($categories as $category): ?>

                        <option
                            value="<?= (int) $category['id'] ?>"
                            <?= (string) $category['id'] === $formData['category_id']
                                ? 'selected'
                                : '' ?>
                        >
                            <?= e($category['name']) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <?php if ($isAdmin): ?>

                <div class="form-group">

                    <label for="priority_id">
                        Prioritas
                    </label>

                    <select
                        id="priority_id"
                        name="priority_id"
                        required
                    >

                        <?php foreach ($priorities as $priority): ?>

                            <option
                                value="<?= (int) $priority['id'] ?>"
                                <?= (string) $priority['id'] === $formData['priority_id']
                                    ? 'selected'
                                    : '' ?>
                            >
                                <?= e(ucfirst($priority['name'])) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="form-group">
                    <label for="priority_reason">Alasan prioritas / verifikasi Admin</label>
                    <textarea id="priority_reason" name="priority_reason" rows="3" maxlength="500" placeholder="Wajib diisi jika prioritas berubah"><?= e($formData['priority_reason']) ?></textarea>
                </div>

            <?php endif; ?>

            <div class="form-actions">

                <a
                    href="detail.php?id=<?= (int) $ticketId ?>"
                    class="btn btn-secondary"
                >
                    Batal
                </a>

                <button
                    type="submit"
                    class="btn btn-primary"
                >
                    Simpan Perubahan
                </button>

            </div>

        </form>

    </div>

</div>
