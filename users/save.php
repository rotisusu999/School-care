<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/management.php';
require_once __DIR__ . '/../config/database.php';
require_role('admin');

$baseUrl = rtrim((string) SCHOOL_CARE_BASE_URL, '/');
$back = static function (?int $id = null, string $result = 'invalid'): never {
    $base = rtrim((string) SCHOOL_CARE_BASE_URL, '/');
    $path = $id ? '/users/edit.php?id='.$id : '/users/create.php';
    $separator = str_contains($path, '?') ? '&' : '?';
    header('Location: '.$base.$path.$separator.'result='.rawurlencode($result), true, 303);
    exit;
};
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { http_response_code(405); header('Allow: POST'); exit('Method Not Allowed.'); }
if (!verify_csrf_token($_POST['csrf_token'] ?? null)) { http_response_code(403); exit('Token keamanan tidak valid.'); }

$id = sc_positive_int($_POST['id'] ?? null);
$name = trim((string)($_POST['name'] ?? ''));
$username = trim((string)($_POST['username'] ?? ''));
$email = strtolower(trim((string)($_POST['email'] ?? '')));
$phone = trim((string)($_POST['phone'] ?? ''));
$role = (string)($_POST['role'] ?? 'technician');
$password = (string)($_POST['password'] ?? '');
$errors = [];

if ($name === '' || strlen($name) > 100) $errors[] = 'Nama wajib diisi dan maksimal 100 karakter.';
if (!preg_match('/\A[A-Za-z0-9._-]{3,50}\z/', $username)) $errors[] = 'Username harus 3–50 karakter dan hanya menggunakan huruf, angka, titik, _ atau -.';
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) $errors[] = 'Alamat email tidak valid.';
if ($phone !== '' && (!preg_match('/\A[0-9+() .-]{6,20}\z/', $phone))) $errors[] = 'Nomor telepon tidak valid.';
if (!in_array($role, ['user','technician'], true)) $errors[] = 'Role akun tidak valid.';
if (!$id && (strlen($password) < 10 || strlen($password) > 72)) $errors[] = 'Password awal harus 10–72 karakter.';

if ($errors) {
    $_SESSION['user_form_errors'] = $errors;
    $_SESSION['user_form_old'] = compact('name','username','email','phone','role');
    $back($id);
}

try {
    $duplicateSql = 'SELECT id FROM users WHERE (LOWER(username)=LOWER(:username) OR LOWER(email)=LOWER(:email)) AND deleted_at IS NULL';
    if ($id) $duplicateSql .= ' AND id <> :id';
    $duplicateSql .= ' LIMIT 1';
    $check = $pdo->prepare($duplicateSql);
    $checkParams = ['username'=>$username,'email'=>$email];
    if ($id) $checkParams['id'] = $id;
    $check->execute($checkParams);
    if ($check->fetchColumn()) {
        $_SESSION['user_form_errors'] = ['Username atau email sudah digunakan akun lain.'];
        $_SESSION['user_form_old'] = compact('name','username','email','phone','role');
        $back($id);
    }

    $pdo->beginTransaction();
    if ($id) {
        $currentStmt = $pdo->prepare('SELECT id, role FROM users WHERE id=:id AND deleted_at IS NULL FOR UPDATE');
        $currentStmt->execute(['id'=>$id]);
        $current = $currentStmt->fetch(PDO::FETCH_ASSOC);
        if (!$current || $current['role'] === 'admin') throw new DomainException('Akun Admin tidak dapat diubah melalui formulir ini.');
        if ($current['role'] === 'technician' && $role !== 'technician') {
            $activeTicket = $pdo->prepare("SELECT COUNT(*) FROM tickets t INNER JOIN ticket_statuses s ON s.id=t.status_id WHERE t.assigned_to=:id AND t.deleted_at IS NULL AND s.name IN ('Assigned','In Progress')");
            $activeTicket->execute(['id'=>$id]);
            if ((int)$activeTicket->fetchColumn() > 0) throw new DomainException('Alihkan tiket aktif teknisi terlebih dahulu sebelum mengganti role.');
        }
        $update = $pdo->prepare('UPDATE users SET session_version=session_version + CASE WHEN role <> :new_role THEN 1 ELSE 0 END, name=:name, username=:username, email=:email, phone=:phone, role=:role, updated_at=NOW() WHERE id=:id AND deleted_at IS NULL');
        $update->execute(['name'=>$name,'username'=>$username,'email'=>$email,'phone'=>$phone !== '' ? $phone : null,'role'=>$role,'new_role'=>$role,'id'=>$id]);
        sc_audit_log($pdo, 'user.updated', 'user', $id, 'Admin memperbarui data akun.', ['role'=>$role]);
    } else {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        if ($hash === false) throw new RuntimeException('Password tidak dapat diproses.');
        $insert = $pdo->prepare('INSERT INTO users (name,username,email,phone,password,role,is_active,session_version) VALUES (:name,:username,:email,:phone,:password,:role,1,0)');
        $insert->execute(['name'=>$name,'username'=>$username,'email'=>$email,'phone'=>$phone !== '' ? $phone : null,'password'=>$hash,'role'=>$role]);
        $newId = (int)$pdo->lastInsertId();
        sc_audit_log($pdo, 'user.created', 'user', $newId, 'Admin membuat akun baru.', ['role'=>$role]);
    }
    $pdo->commit();
    header('Location: '.$baseUrl.'/users/index.php?result=saved', true, 303);
    exit;
} catch (DomainException $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $_SESSION['user_form_errors'] = [$exception->getMessage()];
    $_SESSION['user_form_old'] = compact('name','username','email','phone','role');
    $back($id);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[SchoolCare user save] '.$exception->getMessage());
    $_SESSION['user_form_errors'] = ['Penyimpanan gagal. Pastikan migrasi database sudah diterapkan dan periksa log server.'];
    $_SESSION['user_form_old'] = compact('name','username','email','phone','role');
    $back($id);
}
