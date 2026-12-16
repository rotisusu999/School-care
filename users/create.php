<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/management.php';
require_once __DIR__ . '/../config/database.php';
require_role('admin');

$baseUrl = rtrim((string) SCHOOL_CARE_BASE_URL, '/');
$csrf = generate_csrf_token();
$errors = $_SESSION['user_form_errors'] ?? [];
unset($_SESSION['user_form_errors']);
$old = $_SESSION['user_form_old'] ?? [];
unset($_SESSION['user_form_old']);
function sc_user_form_e(mixed $value): string { return e($value); }
?>
<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="../assets/css/style.css"><link rel="stylesheet" href="../assets/css/management.css"><title>Tambah Akun | School Care</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f4f7f9;color:#102c4c;font-family:Arial,sans-serif}.wrap{max-width:900px;margin:32px auto;padding:0 18px}.panel{background:#fff;border:1px solid #e2e8f0;border-radius:15px;padding:26px;box-shadow:0 5px 20px #102c4c0a}.heading{display:flex;justify-content:space-between;gap:16px;align-items:center;margin-bottom:20px}.heading h1{margin:0 0 6px;font-size:26px}.muted{color:#64748b;font-size:13px}.grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}.field{display:flex;flex-direction:column;gap:7px}.field.full{grid-column:1/-1}label{font-weight:700;font-size:13px}input,select{width:100%;padding:12px;border:1px solid #cbd5e1;border-radius:9px;font:inherit;color:#102c4c;background:#fff}button,.btn{border:0;border-radius:9px;padding:11px 16px;background:#102c4c;color:#fff;font-weight:700;text-decoration:none;cursor:pointer;display:inline-block}.btn.secondary{background:#e8eef3;color:#102c4c}.actions{display:flex;gap:10px;margin-top:22px}.error{padding:12px 15px;border-radius:9px;background:#fff1f2;color:#9f1239;margin-bottom:16px}.hint{font-size:12px;color:#64748b;line-height:1.5}@media(max-width:640px){.grid{grid-template-columns:1fr}.field.full{grid-column:auto}.heading{align-items:flex-start;flex-direction:column}}
</style></head><body><?php require __DIR__ . '/../includes/sidebar.php'; ?><main class="wrap"><div class="heading"><div><h1>Tambah Akun</h1><div class="muted">Buat akun Technician atau User baru.</div></div><a class="btn secondary" href="<?= e($baseUrl) ?>/users/index.php">Kembali</a></div>
<div class="panel">
<?php if ($errors): ?><div class="error"><strong>Periksa data berikut:</strong><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<form method="post" action="<?= e($baseUrl) ?>/users/save.php" autocomplete="off"><input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
<div class="grid">
<div class="field"><label for="name">Nama lengkap</label><input id="name" name="name" maxlength="100" required value="<?= sc_user_form_e($old['name'] ?? '') ?>"></div>
<div class="field"><label for="username">Username</label><input id="username" name="username" maxlength="50" required pattern="[A-Za-z0-9._-]{3,50}" value="<?= sc_user_form_e($old['username'] ?? '') ?>"><span class="hint">3–50 karakter: huruf, angka, titik, garis bawah, atau tanda hubung.</span></div>
<div class="field"><label for="email">Email</label><input type="email" id="email" name="email" maxlength="150" required value="<?= sc_user_form_e($old['email'] ?? '') ?>"></div>
<div class="field"><label for="phone">Nomor telepon</label><input id="phone" name="phone" maxlength="20" inputmode="tel" value="<?= sc_user_form_e($old['phone'] ?? '') ?>"></div>
<div class="field"><label for="role">Role</label><select id="role" name="role" required><option value="technician" <?= ($old['role'] ?? 'technician') === 'technician' ? 'selected' : '' ?>>Technician</option><option value="user" <?= ($old['role'] ?? '') === 'user' ? 'selected' : '' ?>>User</option></select></div>
<div class="field"><label for="password">Password awal</label><input type="password" id="password" name="password" minlength="10" maxlength="72" required autocomplete="new-password"><span class="hint">Minimal 10 karakter. Password akan disimpan menggunakan password_hash().</span></div>
</div><div class="actions"><button type="submit">Simpan Akun</button><a class="btn secondary" href="<?= e($baseUrl) ?>/users/index.php">Batal</a></div></form></div></main></body></html>
