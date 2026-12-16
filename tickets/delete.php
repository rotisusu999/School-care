<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/management.php';
require_once __DIR__ . '/../config/database.php';
require_role('admin');

$baseUrl = rtrim((string) SCHOOL_CARE_BASE_URL, '/');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { http_response_code(405); header('Allow: POST'); exit('Method Not Allowed.'); }
if (!verify_csrf_token($_POST['csrf_token'] ?? null)) { http_response_code(403); exit('Token keamanan tidak valid.'); }
$ticketId = sc_positive_int($_POST['ticket_id'] ?? null);
if (!$ticketId) { header('Location: ' . $baseUrl . '/tickets/index.php?error=invalid_id', true, 303); exit; }

try {
    $pdo->beginTransaction();
    $select = $pdo->prepare('SELECT id,ticket_number,subject,deleted_at FROM tickets WHERE id=:id FOR UPDATE');
    $select->execute(['id' => $ticketId]);
    $ticket = $select->fetch(PDO::FETCH_ASSOC);
    if (!$ticket) throw new DomainException('not_found');
    if ($ticket['deleted_at'] !== null) throw new DomainException('already_deleted');

    $update = $pdo->prepare('UPDATE tickets SET deleted_at=NOW(), deleted_by=:admin_id WHERE id=:id AND deleted_at IS NULL');
    $update->execute(['admin_id' => current_user_id(), 'id' => $ticketId]);
    if ($update->rowCount() !== 1) throw new RuntimeException('Arsip tiket tidak berhasil disimpan.');
    sc_audit_log($pdo, 'ticket.archived', 'ticket', $ticketId, 'Admin mengarsipkan tiket.', ['ticket_number' => $ticket['ticket_number']]);
    $pdo->commit();
    header('Location: ' . $baseUrl . '/tickets/index.php?deleted=1', true, 303);
    exit;
} catch (DomainException $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    header('Location: ' . $baseUrl . '/tickets/index.php?error=' . rawurlencode($exception->getMessage()), true, 303);
    exit;
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[School Care Delete Ticket] ' . $exception->getMessage());
    header('Location: ' . $baseUrl . '/tickets/index.php?error=delete_failed', true, 303);
    exit;
}
