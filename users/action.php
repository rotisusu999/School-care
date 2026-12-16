<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/management.php';
require_once __DIR__ . '/../config/database.php';
require_role('admin');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { http_response_code(405); header('Allow: POST'); exit('Method Not Allowed.'); }
if (!verify_csrf_token($_POST['csrf_token'] ?? null)) { http_response_code(403); exit('Token keamanan tidak valid.'); }
$userId = sc_positive_int($_POST['user_id'] ?? null);
$action = (string)($_POST['action'] ?? '');
$actorId = (int)current_user_id();
$baseUrl = rtrim((string)SCHOOL_CARE_BASE_URL, '/');
if (!$userId || $userId === $actorId) { header('Location: '.$baseUrl.'/users/index.php?result=invalid', true, 303); exit; }

try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare('SELECT id,role,is_active,deleted_at FROM users WHERE id=:id FOR UPDATE');
    $stmt->execute(['id'=>$userId]);
    $target = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$target || $target['role'] === 'admin') throw new DomainException('Akun tidak ditemukan atau tindakan tidak diizinkan.');

    if ($action === 'toggle') {
        if ($target['deleted_at'] !== null) throw new DomainException('Akun yang diarsipkan harus dipulihkan terlebih dahulu.');
        $newActive = (int)$target['is_active'] === 1 ? 0 : 1;
        if ($newActive === 0 && $target['role'] === 'technician') {
            $active = $pdo->prepare("SELECT COUNT(*) FROM tickets t INNER JOIN ticket_statuses s ON s.id=t.status_id WHERE t.assigned_to=:id AND t.deleted_at IS NULL AND s.name IN ('Assigned','In Progress')");
            $active->execute(['id'=>$userId]);
            if ((int)$active->fetchColumn() > 0) throw new DomainException('Teknisi masih memiliki tiket aktif. Alihkan tiket sebelum menonaktifkan akun.');
        }
        $update = $pdo->prepare('UPDATE users SET is_active=:active, session_version=session_version+1, updated_at=NOW() WHERE id=:id');
        $update->execute(['active'=>$newActive,'id'=>$userId]);
        sc_audit_log($pdo, $newActive ? 'user.activated' : 'user.deactivated', 'user', $userId, $newActive ? 'Admin mengaktifkan akun.' : 'Admin menonaktifkan akun.');
    } elseif ($action === 'reset_password') {
        $password = (string)($_POST['new_password'] ?? '');
        if (strlen($password) < 10 || strlen($password) > 72) throw new DomainException('Password baru harus 10–72 karakter.');
        $hash = password_hash($password, PASSWORD_DEFAULT);
        if ($hash === false) throw new RuntimeException('Gagal membuat hash password.');
        $update = $pdo->prepare('UPDATE users SET password=:password, session_version=session_version+1, updated_at=NOW() WHERE id=:id');
        $update->execute(['password'=>$hash,'id'=>$userId]);
        sc_audit_log($pdo, 'user.password_reset', 'user', $userId, 'Admin mereset password akun.');
    } elseif ($action === 'archive') {
        if ($target['deleted_at'] !== null) throw new DomainException('Akun sudah diarsipkan.');
        if ($target['role'] === 'technician') {
            $active = $pdo->prepare("SELECT COUNT(*) FROM tickets t INNER JOIN ticket_statuses s ON s.id=t.status_id WHERE t.assigned_to=:id AND t.deleted_at IS NULL AND s.name IN ('Assigned','In Progress')");
            $active->execute(['id'=>$userId]);
            if ((int)$active->fetchColumn() > 0) throw new DomainException('Teknisi masih memiliki tiket aktif. Alihkan tiket sebelum mengarsipkan akun.');
        }
        $update = $pdo->prepare('UPDATE users SET deleted_at=NOW(), is_active=0, session_version=session_version+1 WHERE id=:id');
        $update->execute(['id'=>$userId]);
        sc_audit_log($pdo, 'user.archived', 'user', $userId, 'Admin mengarsipkan akun.');
    } elseif ($action === 'restore') {
        if ($target['deleted_at'] === null) throw new DomainException('Akun tidak berada di arsip.');
        $update = $pdo->prepare('UPDATE users SET deleted_at=NULL, is_active=0, session_version=session_version+1 WHERE id=:id');
        $update->execute(['id'=>$userId]);
        sc_audit_log($pdo, 'user.restored', 'user', $userId, 'Admin memulihkan akun dalam keadaan nonaktif.');
    } else {
        throw new DomainException('Tindakan tidak dikenal.');
    }
    $pdo->commit();
    header('Location: '.$baseUrl.'/users/index.php?result=updated', true, 303);
    exit;
} catch (DomainException $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $_SESSION['user_action_error'] = $exception->getMessage();
    header('Location: '.$baseUrl.'/users/index.php?result=error', true, 303);
    exit;
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[SchoolCare user action] '.$exception->getMessage());
    $_SESSION['user_action_error'] = 'Tindakan gagal. Pastikan migrasi telah diterapkan dan periksa log server.';
    header('Location: '.$baseUrl.'/users/index.php?result=error', true, 303);
    exit;
}
