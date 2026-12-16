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
$reason = trim((string) ($_POST['reason'] ?? ''));
if ($ticketId === null || $reason === '' || sc_text_length($reason) < 10 || sc_text_length($reason) > 1000) {
    $_SESSION['ticket_action_error'] = 'Alasan pembukaan kembali wajib diisi 10–1.000 karakter.';
    $ticketNumber = trim((string) ($_POST['ticket_number'] ?? ''));
    $target = $baseUrl . '/tickets/index.php';
    if ($ticketNumber !== '') $target = $baseUrl . '/tickets/show.php?ticket=' . rawurlencode($ticketNumber);
    header('Location: ' . $target, true, 303);
    exit;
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
        throw new DomainException('Permintaan pembukaan kembali hanya tersedia untuk tiket Resolved atau Closed.');
    }

    $pending = $pdo->prepare("SELECT id FROM ticket_reopen_requests WHERE ticket_id = :ticket_id AND status = 'pending' LIMIT 1");
    $pending->execute(['ticket_id' => $ticketId]);
    if ($pending->fetchColumn()) {
        throw new DomainException('Masih ada permintaan pembukaan kembali yang menunggu Admin.');
    }

    $insert = $pdo->prepare("INSERT INTO ticket_reopen_requests (ticket_id, user_id, reason) VALUES (:ticket_id, :user_id, :reason)");
    $insert->execute(['ticket_id' => $ticketId, 'user_id' => (int) current_user_id(), 'reason' => $reason]);
    $requestId = (int) $pdo->lastInsertId();
    sc_audit_log($pdo, 'ticket.reopen_requested', 'ticket_reopen_request', $requestId, 'Pelapor meminta tiket dibuka kembali.', ['ticket_id' => $ticketId, 'ticket_number' => $ticket['ticket_number']]);

    $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin' AND is_active = 1 AND deleted_at IS NULL")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($admins as $adminId) {
        sc_notify_user($pdo, (int) $adminId, 'ticket_reopen_request', 'Permintaan buka kembali tiket', (string) $ticket['ticket_number'] . ' membutuhkan peninjauan Admin.', $ticketId);
    }

    $pdo->commit();
    header('Location: ' . $baseUrl . '/tickets/show.php?ticket=' . rawurlencode((string) $ticket['ticket_number']) . '&reopen_requested=1', true, 303);
    exit;
} catch (DomainException $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $_SESSION['ticket_action_error'] = $exception->getMessage();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[SchoolCare requester reopen request] ' . $exception->getMessage());
    $_SESSION['ticket_action_error'] = 'Permintaan gagal dikirim. Pastikan migrasi User Portal sudah diterapkan.';
}

$ticketNumber = trim((string) ($_POST['ticket_number'] ?? ''));
$target = $baseUrl . '/tickets/index.php';
if ($ticketNumber !== '') $target = $baseUrl . '/tickets/show.php?ticket=' . rawurlencode($ticketNumber);
header('Location: ' . $target, true, 303);
exit;
