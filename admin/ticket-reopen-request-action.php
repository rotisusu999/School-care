<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/management.php';
require_once __DIR__ . '/../config/database.php';
require_role('admin');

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
$requestId = sc_positive_int($_POST['request_id'] ?? null);
$decision = (string) ($_POST['decision'] ?? '');
$reviewNote = trim((string) ($_POST['review_note'] ?? ''));
if ($requestId === null || !in_array($decision, ['approve', 'reject'], true) || sc_text_length($reviewNote) > 500) {
    $_SESSION['reopen_request_error'] = 'Data keputusan tidak valid.';
    header('Location: ' . $baseUrl . '/admin/ticket-reopen-requests.php', true, 303);
    exit;
}

try {
    // Lock order follows the requester endpoint: ticket first, request second.
    // This reduces deadlock risk when a requester submits another request concurrently.
    $lookupStmt = $pdo->prepare('SELECT ticket_id FROM ticket_reopen_requests WHERE id = :id LIMIT 1');
    $lookupStmt->execute(['id' => $requestId]);
    $requestTicketId = (int) $lookupStmt->fetchColumn();
    if ($requestTicketId < 1) throw new DomainException('Permintaan tidak ditemukan atau sudah dihapus.');

    $pdo->beginTransaction();
    $ticketStmt = $pdo->prepare('SELECT t.*, s.name AS status_name FROM tickets t INNER JOIN ticket_statuses s ON s.id=t.status_id WHERE t.id=:id AND t.deleted_at IS NULL FOR UPDATE');
    $ticketStmt->execute(['id' => $requestTicketId]);
    $ticket = $ticketStmt->fetch(PDO::FETCH_ASSOC);
    if (!$ticket) throw new DomainException('Tiket tidak tersedia atau sudah diarsipkan.');

    $reqStmt = $pdo->prepare('SELECT * FROM ticket_reopen_requests WHERE id = :id FOR UPDATE');
    $reqStmt->execute(['id' => $requestId]);
    $request = $reqStmt->fetch(PDO::FETCH_ASSOC);
    if (!$request || (int) $request['ticket_id'] !== $requestTicketId || $request['status'] !== 'pending') throw new DomainException('Permintaan tidak ditemukan atau sudah ditinjau.');
    if ((int) $ticket['user_id'] !== (int) $request['user_id']) throw new DomainException('Kepemilikan tiket dan permintaan tidak cocok.');

    if ($decision === 'approve') {
        if (!in_array(strtolower((string) $ticket['status_name']), ['resolved', 'closed'], true)) throw new DomainException('Tiket sudah berubah status dan tidak dapat dibuka kembali melalui permintaan ini.');
        $openStmt = $pdo->query("SELECT id FROM ticket_statuses WHERE LOWER(name) = 'open' LIMIT 1");
        $openStatusId = (int) $openStmt->fetchColumn();
        if ($openStatusId < 1) throw new RuntimeException('Status Open tidak ditemukan.');

        $unassign = $pdo->prepare('UPDATE ticket_assignments SET unassigned_at=NOW(), reassignment_reason=:reason WHERE ticket_id=:ticket_id AND unassigned_at IS NULL');
        $unassign->execute(['reason' => 'Penugasan ditutup karena tiket dibuka kembali atas permintaan pelapor.', 'ticket_id' => (int) $ticket['id']]);
        $updateTicket = $pdo->prepare('UPDATE tickets SET status_id=:status_id, assigned_to=NULL, resolved_at=NULL, closed_at=NULL, updated_at=NOW() WHERE id=:id');
        $updateTicket->execute(['status_id' => $openStatusId, 'id' => (int) $ticket['id']]);

        $message = 'Admin menyetujui permintaan pelapor dan membuka kembali tiket. Tiket kembali ke antrean Open untuk ditugaskan ulang.';
        $history = $pdo->prepare('INSERT INTO ticket_updates (ticket_id,user_id,old_status_id,new_status_id,message) VALUES (:ticket_id,:user_id,:old_status,:new_status,:message)');
        $history->execute(['ticket_id' => (int) $ticket['id'], 'user_id' => (int) current_user_id(), 'old_status' => (int) $ticket['status_id'], 'new_status' => $openStatusId, 'message' => $message]);
        sc_notify_user($pdo, (int) $ticket['user_id'], 'ticket_reopened', 'Permintaan disetujui', (string) $ticket['ticket_number'] . ' telah dibuka kembali dan masuk antrean Admin.', (int) $ticket['id']);
    } else {
        $message = 'Admin menolak permintaan pembukaan kembali tiket.';
        sc_notify_user($pdo, (int) $ticket['user_id'], 'ticket_reopen_rejected', 'Permintaan tidak disetujui', (string) $ticket['ticket_number'] . ' tidak dibuka kembali. Lihat catatan Admin pada notifikasi atau hubungi helpdesk.', (int) $ticket['id']);
    }

    $status = $decision === 'approve' ? 'approved' : 'rejected';
    $updateRequest = $pdo->prepare('UPDATE ticket_reopen_requests SET status=:status, review_note=:review_note, handled_by=:handled_by, handled_at=NOW() WHERE id=:id');
    $updateRequest->execute(['status' => $status, 'review_note' => $reviewNote !== '' ? $reviewNote : null, 'handled_by' => (int) current_user_id(), 'id' => $requestId]);
    sc_audit_log($pdo, 'ticket.reopen_request_' . $status, 'ticket_reopen_request', $requestId, $message, ['ticket_id' => (int) $ticket['id'], 'ticket_number' => $ticket['ticket_number'], 'review_note' => $reviewNote]);
    $pdo->commit();
    $_SESSION['reopen_request_message'] = $decision === 'approve' ? 'Permintaan disetujui. Tiket kembali ke antrean Open.' : 'Permintaan ditolak.';
} catch (DomainException $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $_SESSION['reopen_request_error'] = $exception->getMessage();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[SchoolCare reopen request action] ' . $exception->getMessage());
    $_SESSION['reopen_request_error'] = 'Keputusan gagal diproses. Periksa migrasi dan log server.';
}
header('Location: ' . $baseUrl . '/admin/ticket-reopen-requests.php', true, 303);
exit;
