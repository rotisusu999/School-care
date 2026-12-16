<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../includes/management.php';
require_once __DIR__ . '/../config/database.php';

$baseUrl = rtrim((string) SCHOOL_CARE_BASE_URL, '/');

require_role('user');

function sc_ticket_fail(string $message, array $old = []): never
{
    $baseUrl = rtrim((string) SCHOOL_CARE_BASE_URL, '/');
    $_SESSION['ticket_error'] = $message;
    $_SESSION['ticket_old'] = $old;

    header('Location: ' . $baseUrl . '/tickets/create.php', true, 303);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Location: ' . $baseUrl . '/tickets/create.php', true, 303);
    exit;
}

csrf_require_valid();

$userId = current_user_id();

if ($userId === null) {
    http_response_code(403);
    exit('Identitas pengguna tidak valid.');
}

$subject = trim((string)($_POST['subject'] ?? ''));

$categoryId = filter_var(
    $_POST['category_id'] ?? null,
    FILTER_VALIDATE_INT
);

$priorityId = filter_var(
    $_POST['priority_id'] ?? null,
    FILTER_VALIDATE_INT
);

$description = trim((string)($_POST['description'] ?? ''));
$priorityReason = trim((string)($_POST['priority_reason'] ?? ''));

$old = [
    'subject' => $subject,
    'category_id' => (string)($categoryId ?: ''),
    'priority_id' => (string)($priorityId ?: ''),
    'priority_reason' => $priorityReason,
    'description' => $description
];

/*
|--------------------------------------------------------------------------
| BASIC VALIDATION
|--------------------------------------------------------------------------
*/

if (
    $subject === '' ||
    sc_text_length($subject) > 200 ||
    $categoryId === false ||
    $categoryId === null ||
    $categoryId < 1 ||
    $priorityId === false ||
    $priorityId === null ||
    $priorityId < 1 ||
    $description === ''
) {
    sc_ticket_fail(
        'Lengkapi seluruh informasi laporan dengan benar.',
        $old
    );
}

if (sc_text_length($description) > 10000) {
    sc_ticket_fail(
        'Deskripsi laporan terlalu panjang.',
        $old
    );
}

/*
|--------------------------------------------------------------------------
| DATABASE VALIDATION
|--------------------------------------------------------------------------
*/

try {

    // Ambil identitas pelapor dari database.
    $userStmt = $pdo->prepare(
        "SELECT id, name, email, phone
         FROM users
         WHERE id = :id AND is_active = 1
         LIMIT 1"
    );

    $userStmt->execute(['id' => $userId]);

    $user = $userStmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        sc_ticket_fail(
            'Akun pelapor tidak ditemukan atau tidak aktif.',
            $old
        );
    }

    $reporterPhone = trim((string)($user['phone'] ?? ''));
    $reporterEmail = trim((string)$user['email']);

    if ($reporterPhone === '') {
        sc_ticket_fail(
            'Nomor HP belum terdaftar. Lengkapi nomor HP pada profil akun terlebih dahulu.',
            $old
        );
    }

    if (!preg_match('/^[0-9+()\-\s]{8,20}$/', $reporterPhone)) {
        sc_ticket_fail(
            'Format nomor HP pada profil tidak valid.',
            $old
        );
    }

    if (!filter_var($reporterEmail, FILTER_VALIDATE_EMAIL)) {
        sc_ticket_fail(
            'Email pada profil tidak valid.',
            $old
        );
    }

    // Validasi kategori.
    $categoryStmt = $pdo->prepare(
        "SELECT id
         FROM categories
         WHERE id = :id
         LIMIT 1"
    );

    $categoryStmt->execute(['id' => $categoryId]);

    if (!$categoryStmt->fetch(PDO::FETCH_ASSOC)) {
        sc_ticket_fail(
            'Kategori laporan tidak valid.',
            $old
        );
    }

    // Ambil data prioritas sekaligus memeriksa nama prioritas.
    $priorityStmt = $pdo->prepare(
        "SELECT id, name, priority_level
         FROM ticket_priorities
         WHERE id = :id
         LIMIT 1"
    );

    $priorityStmt->execute(['id' => $priorityId]);

    $priority = $priorityStmt->fetch(PDO::FETCH_ASSOC);

    if (!$priority) {
        sc_ticket_fail(
            'Prioritas laporan tidak valid.',
            $old
        );
    }

    /*
    |--------------------------------------------------------------------------
    | CRITICAL PRIORITY VALIDATION
    |--------------------------------------------------------------------------
    */

    $isCritical = strtolower(
        trim((string)$priority['name'])
    ) === 'critical';

    if ($isCritical) {

        if (
            $priorityReason === '' ||
            sc_text_length($priorityReason) < 10 ||
            sc_text_length($priorityReason) > 500
        ) {
            sc_ticket_fail(
                'Prioritas Critical wajib disertai alasan yang jelas, minimal 10 dan maksimal 500 karakter.',
                $old
            );
        }

    } else {
        // Alasan khusus Critical tidak digunakan untuk prioritas lain.
        $priorityReason = null;
    }

    /*
    |--------------------------------------------------------------------------
    | CREATE TICKET
    |--------------------------------------------------------------------------
    */

    $pdo->beginTransaction();

    $ticketNumber = 'SC-' . date('Ymd') . '-' .
        strtoupper(bin2hex(random_bytes(4)));

    $insertTicket = $pdo->prepare(
        "INSERT INTO tickets (
            ticket_number,
            user_id,
            reporter_phone,
            reporter_email,
            category_id,
            status_id,
            priority_id,
            priority_reason,
            subject,
            description
        ) VALUES (
            :ticket_number,
            :user_id,
            :reporter_phone,
            :reporter_email,
            :category_id,
            1,
            :priority_id,
            :priority_reason,
            :subject,
            :description
        )"
    );

    $insertTicket->execute([
        'ticket_number' => $ticketNumber,
        'user_id' => $userId,
        'reporter_phone' => $reporterPhone,
        'reporter_email' => $reporterEmail,
        'category_id' => $categoryId,
        'priority_id' => $priorityId,
        'priority_reason' => $priorityReason,
        'subject' => $subject,
        'description' => $description
    ]);

    $ticketId = (int)$pdo->lastInsertId();

    /*
    |--------------------------------------------------------------------------
    | CREATE INITIAL HISTORY
    |--------------------------------------------------------------------------
    */

    $historyMessage =
        'Laporan dibuat oleh ' . $user['name'] .
        '. Prioritas yang diajukan: ' . $priority['name'] . '.';

    if ($isCritical) {
        $historyMessage .=
            ' Alasan Critical dari pelapor: ' . $priorityReason .
            '. Prioritas ini memerlukan verifikasi admin.';
    }

    $insertHistory = $pdo->prepare(
        "INSERT INTO ticket_updates (
            ticket_id,
            user_id,
            old_status_id,
            new_status_id,
            message
        ) VALUES (
            :ticket_id,
            :user_id,
            NULL,
            1,
            :message
        )"
    );

    $insertHistory->execute([
        'ticket_id' => $ticketId,
        'user_id' => $userId,
        'message' => $historyMessage
    ]);

    // Notify active administrators that a new request needs triage.
    $adminStmt = $pdo->query(
        "SELECT id FROM users
         WHERE role = 'admin' AND is_active = 1 AND deleted_at IS NULL"
    );
    foreach ($adminStmt->fetchAll(PDO::FETCH_COLUMN) as $adminId) {
        sc_notify_user(
            $pdo,
            (int) $adminId,
            'ticket_created',
            'Laporan baru masuk',
            'Tiket ' . $ticketNumber . ' menunggu pemeriksaan dan penugasan.',
            $ticketId
        );
    }

    sc_audit_log(
        $pdo,
        'ticket.created',
        'ticket',
        $ticketId,
        'Pengguna membuat tiket baru.',
        ['ticket_number' => $ticketNumber, 'priority' => (string) $priority['name']]
    );

    $pdo->commit();

    unset(
        $_SESSION['ticket_old'],
        $_SESSION['ticket_error']
    );

    header(
        'Location: ' . $baseUrl . '/tickets/show.php?ticket=' . rawurlencode($ticketNumber),
        true,
        303
    );
    exit;

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        '[School Care Ticket Store] ' . $e->getMessage()
    );

    sc_ticket_fail(
        'Terjadi kesalahan saat menyimpan laporan. Silakan coba kembali.',
        $old
    );
}
