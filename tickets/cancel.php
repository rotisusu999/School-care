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
$userId = (int) current_user_id();
if ($ticketId === null) {
    http_response_code(400);
    exit('ID tiket tidak valid.');
}

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare(<<<'SQL'
        SELECT t.id, t.ticket_number, t.user_id, t.assigned_to, t.status_id,
               s.name AS status_name
        FROM tickets t
        INNER JOIN ticket_statuses s ON s.id = t.status_id
        WHERE t.id = :ticket_id AND t.deleted_at IS NULL
        FOR UPDATE
    SQL);
    $stmt->execute(['ticket_id' => $ticketId]);
    $ticket = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$ticket || (int) $ticket['user_id'] !== $userId) {
        throw new DomainException('Tiket tidak ditemukan atau bukan milik akun ini.');
    }
    if (strtolower((string) $ticket['status_name']) !== 'open' || $ticket['assigned_to'] !== null) {
        throw new DomainException('Tiket hanya dapat dibatalkan saat masih Open dan belum ditugaskan kepada teknisi.');
    }

    $statusStmt = $pdo->query("SELECT id FROM ticket_statuses WHERE LOWER(name) = 'cancelled' LIMIT 1");
    $cancelledStatusId = (int) $statusStmt->fetchColumn();
    if ($cancelledStatusId < 1) {
        throw new RuntimeException('Status Cancelled belum tersedia. Jalankan migrasi User Portal.');
    }

    $update = $pdo->prepare('UPDATE tickets SET status_id = :status_id, updated_at = NOW() WHERE id = :id');
    $update->execute(['status_id' => $cancelledStatusId, 'id' => $ticketId]);

    $message = 'Pelapor membatalkan laporan sebelum penugasan teknisi.';
    $history = $pdo->prepare('INSERT INTO ticket_updates (ticket_id, user_id, old_status_id, new_status_id, message) VALUES (:ticket_id, :user_id, :old_status, :new_status, :message)');
    $history->execute([
        'ticket_id' => $ticketId,
        'user_id' => $userId,
        'old_status' => (int) $ticket['status_id'],
        'new_status' => $cancelledStatusId,
        'message' => $message,
    ]);
    sc_audit_log($pdo, 'ticket.cancelled_by_requester', 'ticket', $ticketId, $message, ['ticket_number' => $ticket['ticket_number']]);

    $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin' AND is_active = 1 AND deleted_at IS NULL")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($admins as $adminId) {
        sc_notify_user($pdo, (int) $adminId, 'ticket_cancelled', 'Laporan dibatalkan pelapor', (string) $ticket['ticket_number'] . ' telah dibatalkan sebelum penugasan.', $ticketId);
    }

    $pdo->commit();
    header('Location: ' . $baseUrl . '/tickets/show.php?ticket=' . rawurlencode((string) $ticket['ticket_number']) . '&cancelled=1', true, 303);
    exit;
} catch (DomainException $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $_SESSION['ticket_action_error'] = $exception->getMessage();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[SchoolCare requester cancel] ' . $exception->getMessage());
    $_SESSION['ticket_action_error'] = 'Tiket gagal dibatalkan. Pastikan migrasi User Portal sudah diterapkan.';
}

$redirectNumber = (string) ($_POST['ticket_number'] ?? '');
$redirect = $baseUrl . '/tickets/index.php';
if ($redirectNumber !== '') $redirect = $baseUrl . '/tickets/show.php?ticket=' . rawurlencode($redirectNumber);
header('Location: ' . $redirect, true, 303);
exit;
