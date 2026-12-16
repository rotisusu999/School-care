<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/management.php';
require_once __DIR__ . '/../config/database.php';
require_role('admin');
$baseUrl = rtrim((string) SCHOOL_CARE_BASE_URL, '/');
$id = sc_positive_int($_GET['id'] ?? null);
if (!$id) { http_response_code(400); exit('ID akun tidak valid.'); }
$stmt = $pdo->prepare("SELECT id,name,username,email,phone,role,is_active,deleted_at,last_login_at FROM users WHERE id=:id LIMIT 1");
$stmt->execute(['id'=>$id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$user || $user['deleted_at'] !== null || $user['role'] === 'admin') { http_response_code(404); exit('Akun tidak ditemukan atau tidak dapat diedit dari halaman ini.'); }
$csrf = generate_csrf_token();
$errors = $_SESSION['user_form_errors'] ?? []; unset($_SESSION['user_form_errors']);
$old = $_SESSION['user_form_old'] ?? []; unset($_SESSION['user_form_old']);
foreach (['name','username','email','phone','role'] as $key) { if (array_key_exists($key,$old)) $user[$key] = $old[$key]; }
?>
<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="../assets/css/style.css"><link rel="stylesheet" href="../assets/css/management.css"><title>Edit Akun | School Care</title><style>
*{box-sizing:border-box}body{margin:0;background:#f4f7f9;color:#102c4c;font-family:Arial,sans-serif}.wrap{max-width:900px;margin:32px auto;padding:0 18px}.panel{background:#fff;border:1px solid #e2e8f0;border-radius:15px;padding:26px}.heading{display:flex;justify-content:space-between;align-items:center;gap:16px;margin-bottom:20px}.heading h1{margin:0 0 6px;font-size:26px}.muted,.hint{color:#64748b;font-size:13px}.grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}.field{display:flex;flex-direction:column;gap:7px}.field.full{grid-column:1/-1}label{font-weight:700;font-size:13px}input,select{width:100%;padding:12px;border:1px solid #cbd5e1;border-radius:9px;font:inherit;color:#102c4c;background:#fff}button,.btn{border:0;border-radius:9px;padding:11px 16px;background:#102c4c;color:#fff;font-weight:700;text-decoration:none;cursor:pointer;display:inline-block}.btn.secondary{background:#e8eef3;color:#102c4c}.btn.warning{background:#b45309}.actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:22px}.error{padding:12px 15px;border-radius:9px;background:#fff1f2;color:#9f1239;margin-bottom:16px}.section{margin-top:28px;padding-top:22px;border-top:1px solid #e2e8f0}.section h2{font-size:18px}.inline{display:flex;gap:10px;align-items:end;max-width:600px}.inline .field{flex:1}@media(max-width:640px){.grid{grid-template-columns:1fr}.field.full{grid-column:auto}.heading{align-items:flex-start;flex-direction:column}.inline{flex-direction:column;align-items:stretch}}
</style></head><body><?php require __DIR__ . '/../includes/sidebar.php'; ?><main class="wrap"><div class="heading"><div><h1>Edit Akun</h1><div class="muted">Perbarui data akun #<?= (int)$user['id'] ?>.</div></div><a class="btn secondary" href="<?= e($baseUrl) ?>/users/index.php">Kembali</a></div><div class="panel">
<?php if ($errors): ?><div class="error"><strong>Periksa data berikut:</strong><ul><?php foreach($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<form method="post" action="<?= e($baseUrl) ?>/users/save.php"><input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="id" value="<?= (int)$user['id'] ?>"><div class="grid">
<div class="field"><label for="name">Nama lengkap</label><input id="name" name="name" maxlength="100" required value="<?= e($user['name']) ?>"></div>
<div class="field"><label for="username">Username</label><input id="username" name="username" maxlength="50" required pattern="[A-Za-z0-9._-]{3,50}" value="<?= e($user['username']) ?>"></div>
<div class="field"><label for="email">Email</label><input type="email" id="email" name="email" maxlength="150" required value="<?= e($user['email']) ?>"></div>
<div class="field"><label for="phone">Nomor telepon</label><input id="phone" name="phone" maxlength="20" value="<?= e($user['phone']) ?>"></div>
<div class="field"><label for="role">Role</label><select id="role" name="role"><option value="technician" <?= $user['role']==='technician'?'selected':'' ?>>Technician</option><option value="user" <?= $user['role']==='user'?'selected':'' ?>>User</option></select></div>
<div class="field"><label>Status akun</label><div class="hint"><?= (int)$user['is_active']===1?'Aktif':'Nonaktif' ?> · Login terakhir: <?= e($user['last_login_at'] ?: 'Belum pernah') ?></div></div>
</div><div class="actions"><button type="submit">Simpan Perubahan</button><a class="btn secondary" href="<?= e($baseUrl) ?>/users/index.php">Batal</a></div></form>
<div class="section"><h2>Reset Password</h2><p class="muted">Reset password akan memutus sesi akun tersebut pada permintaan berikutnya.</p><form method="post" action="<?= e($baseUrl) ?>/users/action.php" class="inline"><input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="reset_password"><input type="hidden" name="user_id" value="<?= (int)$user['id'] ?>"><div class="field"><label for="new_password">Password baru</label><input type="password" id="new_password" name="new_password" minlength="10" maxlength="72" required autocomplete="new-password"></div><button type="submit">Reset Password</button></form></div>
</div></main></body></html>
