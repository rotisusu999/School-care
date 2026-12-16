<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/management.php';
require_once __DIR__ . '/../config/database.php';
require_role('admin');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { http_response_code(405); header('Allow: POST'); exit('Method Not Allowed.'); }
if (!verify_csrf_token($_POST['csrf_token'] ?? null)) { http_response_code(403); exit('Token keamanan tidak valid.'); }
$id = sc_positive_int($_POST['ticket_id'] ?? null);
$baseUrl = rtrim((string) SCHOOL_CARE_BASE_URL, '/');
if (!$id) { header('Location: ' . $baseUrl . '/admin/ticket-archive.php?result=invalid', true, 303); exit; }
try {
    $pdo->beginTransaction();
    $select = $pdo->prepare('SELECT id,ticket_number,deleted_at,status_id FROM tickets WHERE id=:id FOR UPDATE');
    $select->execute(['id' => $id]);
    $ticket = $select->fetch(PDO::FETCH_ASSOC);
    if (!$ticket || $ticket['deleted_at'] === null) throw new DomainException('Tiket tidak ditemukan di arsip.');
    $update = $pdo->prepare('UPDATE tickets SET deleted_at=NULL,deleted_by=NULL,updated_at=NOW() WHERE id=:id AND deleted_at IS NOT NULL');
    $update->execute(['id' => $id]);
    if ($update->rowCount() !== 1) throw new RuntimeException('Tiket tidak berhasil dipulihkan.');
    sc_audit_log($pdo, 'ticket.restored', 'ticket', $id, 'Admin memulihkan tiket dari arsip.', ['ticket_number' => $ticket['ticket_number']]);
    $pdo->commit();
    header('Location: ' . $baseUrl . '/admin/ticket-archive.php?result=restored', true, 303);
    exit;
} catch (DomainException $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $_SESSION['ticket_archive_error'] = $exception->getMessage();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[SchoolCare ticket restore] ' . $exception->getMessage());
    $_SESSION['ticket_archive_error'] = 'Tiket gagal dipulihkan. Periksa log server.';
}
header('Location: ' . $baseUrl . '/admin/ticket-archive.php', true, 303);
exit;
