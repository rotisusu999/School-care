<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/management.php';
require_once __DIR__ . '/../config/database.php';
require_role('user');

$baseUrl = rtrim((string) SCHOOL_CARE_BASE_URL, '/');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method Not Allowed.');
}
if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    exit('Token keamanan tidak valid.');
}

$ticketId = sc_positive_int($_POST['ticket_id'] ?? null);
$rating = filter_var($_POST['rating'] ?? null, FILTER_VALIDATE_INT);
$comment = trim((string) ($_POST['comment'] ?? ''));
if ($ticketId === null || $rating === false || $rating === null || $rating < 1 || $rating > 5 || sc_text_length($comment) > 1000) {
    http_response_code(422);
    exit('Nilai rating atau komentar tidak valid.');
}

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare(<<<'SQL'
        SELECT t.id, t.ticket_number, t.user_id, s.name AS status_name
        FROM tickets t
        INNER JOIN ticket_statuses s ON s.id = t.status_id
        WHERE t.id = :ticket_id AND t.deleted_at IS NULL
        FOR UPDATE
    SQL);
    $stmt->execute(['ticket_id' => $ticketId]);
    $ticket = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$ticket || (int) $ticket['user_id'] !== (int) current_user_id()) {
        throw new DomainException('Tiket tidak ditemukan atau bukan milik akun ini.');
    }
    if (!in_array(strtolower((string) $ticket['status_name']), ['resolved', 'closed'], true)) {
        throw new DomainException('Penilaian hanya dapat diberikan setelah tiket berstatus Resolved atau Closed.');
    }

    $save = $pdo->prepare(<<<'SQL'
        INSERT INTO ticket_feedback (ticket_id, user_id, rating, comment)
        VALUES (:ticket_id, :user_id, :rating, :comment)
        ON DUPLICATE KEY UPDATE
            rating = VALUES(rating),
            comment = VALUES(comment),
            updated_at = NOW()
    SQL);
    $save->execute([
        'ticket_id' => $ticketId,
        'user_id' => (int) current_user_id(),
        'rating' => $rating,
        'comment' => $comment !== '' ? $comment : null,
    ]);

    sc_audit_log($pdo, 'ticket.feedback_submitted', 'ticket', $ticketId, 'Pelapor memberikan atau memperbarui penilaian layanan.', ['rating' => $rating, 'ticket_number' => $ticket['ticket_number']]);
    $pdo->commit();
    header('Location: ' . $baseUrl . '/tickets/show.php?ticket=' . rawurlencode((string) $ticket['ticket_number']) . '&feedback=saved', true, 303);
    exit;
} catch (DomainException $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $_SESSION['ticket_action_error'] = $exception->getMessage();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[SchoolCare requester feedback] ' . $exception->getMessage());
    $_SESSION['ticket_action_error'] = 'Penilaian gagal disimpan. Periksa apakah migrasi User Portal sudah diterapkan.';
}

$back = $baseUrl . '/tickets/index.php';
$ticketNumber = trim((string) ($_POST['ticket_number'] ?? ''));
if ($ticketNumber !== '') $back = $baseUrl . '/tickets/show.php?ticket=' . rawurlencode($ticketNumber);
header('Location: ' . $back, true, 303);
exit;
