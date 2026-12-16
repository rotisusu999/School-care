<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/management.php';
require_once __DIR__ . '/../config/database.php';
require_role('admin');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { http_response_code(405); header('Allow: POST'); exit('Method Not Allowed.'); }
if (!verify_csrf_token($_POST['csrf_token'] ?? null)) { http_response_code(403); exit('Token keamanan tidak valid.'); }
$id = sc_positive_int($_POST['ticket_id'] ?? null);
$baseUrl = rtrim((string) SCHOOL_CARE_BASE_URL, '/');
if (!$id) { http_response_code(400); exit('ID tiket tidak valid.'); }
try {
    $pdo->beginTransaction();
    $st = $pdo->prepare("SELECT t.id,t.ticket_number,t.user_id,t.assigned_to,t.status_id,s.name AS status_name FROM tickets t INNER JOIN ticket_statuses s ON s.id=t.status_id WHERE t.id=:id AND t.deleted_at IS NULL FOR UPDATE");
    $st->execute(['id' => $id]);
    $ticket = $st->fetch(PDO::FETCH_ASSOC);
    if (!$ticket || !in_array(strtolower((string) $ticket['status_name']), ['resolved', 'closed'], true)) {
        throw new DomainException('Hanya tiket Resolved atau Closed yang dapat dibuka kembali.');
    }
    $statusMap = [];
    $statusStmt = $pdo->query("SELECT id,LOWER(name) AS name FROM ticket_statuses WHERE LOWER(name) IN ('open','assigned')");
    foreach ($statusStmt->fetchAll(PDO::FETCH_ASSOC) as $row) $statusMap[$row['name']] = (int) $row['id'];
    if (!isset($statusMap['open'], $statusMap['assigned'])) throw new RuntimeException('Status Open/Assigned tidak ditemukan.');

    $technicianId = $ticket['assigned_to'] === null ? null : (int) $ticket['assigned_to'];
    $technicianActive = false;
    if ($technicianId !== null) {
        $tech = $pdo->prepare("SELECT id FROM users WHERE id=:id AND role='technician' AND is_active=1 AND deleted_at IS NULL LIMIT 1");
        $tech->execute(['id' => $technicianId]);
        $technicianActive = (bool) $tech->fetchColumn();
    }
    $newStatus = $technicianActive ? $statusMap['assigned'] : $statusMap['open'];
    if (!$technicianActive) {
        $history = $pdo->prepare('UPDATE ticket_assignments SET unassigned_at=NOW(),reassignment_reason=:reason WHERE ticket_id=:ticket AND unassigned_at IS NULL');
        $history->execute(['reason' => 'Tiket dibuka kembali tanpa teknisi aktif.', 'ticket' => $id]);
        $technicianId = null;
    } else {
        $activeHistory = $pdo->prepare('SELECT id FROM ticket_assignments WHERE ticket_id=:ticket AND technician_id=:tech AND unassigned_at IS NULL ORDER BY id DESC LIMIT 1');
        $activeHistory->execute(['ticket' => $id, 'tech' => $technicianId]);
        if (!$activeHistory->fetchColumn()) {
            $restoreHistory = $pdo->prepare('INSERT INTO ticket_assignments (ticket_id,technician_id,assigned_by,assigned_at,assignment_note) VALUES (:ticket,:tech,:admin,NOW(),:note)');
            $restoreHistory->execute(['ticket' => $id, 'tech' => $technicianId, 'admin' => current_user_id(), 'note' => 'Riwayat penugasan dicatat saat tiket dibuka kembali.']);
        }
    }
    $update = $pdo->prepare('UPDATE tickets SET status_id=:status_id,assigned_to=:technician_id,resolved_at=NULL,closed_at=NULL,updated_at=NOW() WHERE id=:id AND deleted_at IS NULL');
    $update->execute(['status_id' => $newStatus, 'technician_id' => $technicianId, 'id' => $id]);
    $newStatusName = $technicianActive ? 'Assigned' : 'Open';
    $message = 'Admin membuka kembali tiket dari status ' . $ticket['status_name'] . ' menjadi ' . $newStatusName . '.';
    $activity = $pdo->prepare('INSERT INTO ticket_updates (ticket_id,user_id,old_status_id,new_status_id,message) VALUES (:ticket,:user,:old_status,:new_status,:message)');
    $activity->execute(['ticket' => $id, 'user' => current_user_id(), 'old_status' => (int) $ticket['status_id'], 'new_status' => $newStatus, 'message' => $message]);
    sc_audit_log($pdo, 'ticket.reopened', 'ticket', $id, $message, ['ticket_number' => $ticket['ticket_number'], 'previous_status' => $ticket['status_name'], 'new_status' => $newStatusName]);
    sc_notify_user($pdo, (int) $ticket['user_id'], 'ticket_reopened', 'Tiket dibuka kembali', (string) $ticket['ticket_number'] . ' telah dibuka kembali oleh Admin.', $id);
    if ($technicianActive && $technicianId !== null) sc_notify_user($pdo, $technicianId, 'ticket_reopened', 'Tiket perlu ditangani kembali', (string) $ticket['ticket_number'] . ' telah dibuka kembali.', $id);
    $pdo->commit();
    header('Location: ' . $baseUrl . '/tickets/detail.php?id=' . $id . '&reopened=1', true, 303);
    exit;
} catch (DomainException $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $_SESSION['ticket_reopen_error'] = $exception->getMessage();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[SchoolCare ticket reopen] ' . $exception->getMessage());
    $_SESSION['ticket_reopen_error'] = 'Tiket gagal dibuka kembali. Periksa log server.';
}
header('Location: ' . $baseUrl . '/tickets/detail.php?id=' . $id, true, 303);
exit;
