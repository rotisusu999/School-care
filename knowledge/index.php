<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/management.php';
require_once __DIR__ . '/../config/database.php';
require_role(['admin', 'technician']);

$baseUrl = rtrim((string) SCHOOL_CARE_BASE_URL, '/');
$role = (string) current_user_role();
$userId = (int) current_user_id();
$q = trim((string) ($_GET['q'] ?? ''));
$editId = sc_positive_int($_GET['edit'] ?? null);
$edit = null;
$flash = (string) ($_SESSION['knowledge_message'] ?? '');
unset($_SESSION['knowledge_message']);
$error = (string) ($_SESSION['knowledge_error'] ?? '');
unset($_SESSION['knowledge_error']);

if ($editId !== null) {
    if ($role === 'admin') {
        $editStmt = $pdo->prepare('SELECT * FROM knowledge_articles WHERE id = :id LIMIT 1');
        $editStmt->execute(['id' => $editId]);
    } else {
        $editStmt = $pdo->prepare('SELECT * FROM knowledge_articles WHERE id = :id AND created_by = :user_id AND is_published = 0 LIMIT 1');
        $editStmt->execute(['id' => $editId, 'user_id' => $userId]);
    }
    $edit = $editStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$edit) {
        http_response_code(404);
        exit('Artikel tidak ditemukan atau tidak dapat diedit oleh akun ini.');
    }
}

$where = $role === 'admin'
    ? '1 = 1'
    : '(a.is_published = 1 OR (a.is_published = 0 AND a.created_by = :owner_id))';
$params = [];
if ($role === 'technician') {
    $params['owner_id'] = $userId;
}
if ($q !== '') {
    $where .= ' AND (a.title LIKE :title OR a.summary LIKE :summary OR a.tags LIKE :tags OR a.content LIKE :content)';
    $term = '%' . $q . '%';
    $params += ['title' => $term, 'summary' => $term, 'tags' => $term, 'content' => $term];
}
$stmt = $pdo->prepare("SELECT a.*, c.name AS category_name, u.name AS author_name FROM knowledge_articles a LEFT JOIN categories c ON c.id = a.category_id LEFT JOIN users u ON u.id = a.updated_by WHERE {$where} ORDER BY a.is_published DESC, a.updated_at DESC");
$stmt->execute($params);
$articles = $stmt->fetchAll(PDO::FETCH_ASSOC);
$categories = $pdo->query('SELECT id, name FROM categories ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
$csrf = generate_csrf_token();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="../assets/css/style.css"><link rel="stylesheet" href="../assets/css/management.css">
<title>Knowledge Base | School Care</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f4f7f9;color:#102c4c;font-family:Arial,sans-serif}.main{max-width:1200px;margin:30px auto;padding:0 18px}.top{display:flex;justify-content:space-between;align-items:center;gap:15px;flex-wrap:wrap;margin-bottom:20px}h1{margin:0 0 6px;font-size:27px}.muted{color:#64748b;font-size:13px;line-height:1.5}.btn{display:inline-block;padding:10px 14px;border:0;border-radius:8px;background:#102c4c;color:white;text-decoration:none;cursor:pointer;font-weight:700}.btn.secondary{background:#e7edf3;color:#102c4c}.layout{display:grid;grid-template-columns:minmax(0,1fr) 360px;gap:16px}.panel,.article{background:#fff;border:1px solid #e2e8f0;border-radius:13px;padding:19px;margin-bottom:14px}.article h2{font-size:17px;margin:12px 0 8px}.article .summary{font-size:13px;color:#64748b;line-height:1.55}.article .content{white-space:pre-wrap;line-height:1.65;font-size:13px;margin-top:14px;overflow-wrap:anywhere}.meta{font-size:11px;color:#64748b;margin-top:10px}.badge{display:inline-block;padding:4px 8px;border-radius:20px;background:#e0f2fe;color:#075985;font-size:10px;font-weight:700}.badge.off{background:#f1f5f9;color:#64748b}.search{display:flex;gap:8px;margin-bottom:14px}.search input{flex:1;min-width:0;padding:11px;border:1px solid #cbd5e1;border-radius:8px}.form{display:grid;gap:10px}.field{display:flex;flex-direction:column;gap:6px}.field label{font-size:12px;font-weight:700}.field input,.field select,.field textarea{padding:10px;border:1px solid #cbd5e1;border-radius:8px;font:inherit;color:#102c4c;width:100%}.field textarea{min-height:180px;resize:vertical}.form .btn{justify-self:start}.empty{text-align:center;padding:30px;color:#64748b}.notice{padding:12px 14px;border-radius:8px;background:#e0f2fe;color:#075985;margin-bottom:14px}.notice.error{background:#fff1f2;color:#9f1239}.article-actions{display:flex;justify-content:space-between;gap:10px;align-items:center;flex-wrap:wrap}@media(max-width:900px){.layout{grid-template-columns:1fr}.side{order:-1}}
</style>
</head>
<body>
<?php require __DIR__ . '/../includes/sidebar.php'; ?>
<main class="main">
<header class="top"><div><h1>Knowledge Base</h1><div class="muted">Panduan troubleshooting dan dokumentasi solusi gangguan.</div></div><a class="btn secondary" href="<?= e($baseUrl) ?>/dashboard/index.php">Dashboard</a></header>
<?php if ($flash !== ''): ?><div class="notice" role="status"><?= e($flash) ?></div><?php endif; ?>
<?php if ($error !== ''): ?><div class="notice error" role="alert"><?= e($error) ?></div><?php endif; ?>
<div class="layout">
<section>
<form class="search" method="get"><input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari judul, isi, atau tag..."><button class="btn" type="submit">Cari</button></form>
<?php if (!$articles): ?><div class="panel empty">Belum ada artikel yang cocok. <?= $role === 'admin' ? 'Tambahkan panduan pertama.' : 'Buat draft panduan untuk ditinjau Admin.' ?></div>
<?php else: foreach ($articles as $article): $mayEdit = $role === 'admin' || ((int) $article['created_by'] === $userId && (int) $article['is_published'] === 0); ?>
<article class="article">
<div class="article-actions"><div><span class="badge <?= ((int) $article['is_published'] === 1 ? '' : 'off') ?>"><?= ((int) $article['is_published'] === 1 ? 'Published' : 'Draft') ?></span> <?php if ($article['category_name']): ?><span class="badge"><?= e($article['category_name']) ?></span><?php endif; ?></div><?php if ($mayEdit): ?><a class="btn secondary" href="?edit=<?= (int) $article['id'] ?>">Edit</a><?php endif; ?></div>
<h2><?= e($article['title']) ?></h2><?php if ($article['summary']): ?><div class="summary"><?= e($article['summary']) ?></div><?php endif; ?><div class="content"><?= e($article['content']) ?></div><div class="meta">Diperbarui <?= e($article['updated_at']) ?> · <?= e($article['author_name'] ?? 'Akun dihapus') ?> · <?= e($article['tags'] ?? 'Tanpa tag') ?></div>
</article>
<?php endforeach; endif; ?>
</section>
<aside class="panel side">
<h2 style="margin-top:0"><?= $edit ? 'Edit Draft / Artikel' : 'Tambah Panduan' ?></h2>
<?php if ($role === 'technician'): ?><p class="muted">Teknisi dapat membuat atau mengubah draft miliknya. Hanya Admin yang dapat memublikasikan panduan.</p><?php else: ?><p class="muted">Admin dapat menulis, mengedit, dan memublikasikan panduan untuk teknisi.</p><?php endif; ?>
<form class="form" method="post" action="<?= e($baseUrl) ?>/knowledge/save.php">
<input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
<div class="field"><label for="title">Judul</label><input id="title" name="title" maxlength="180" required value="<?= e($edit['title'] ?? '') ?>"></div>
<div class="field"><label for="category_id">Kategori</label><select id="category_id" name="category_id"><option value="">Tanpa kategori</option><?php foreach ($categories as $category): ?><option value="<?= (int) $category['id'] ?>" <?= ((int) ($edit['category_id'] ?? 0) === (int) $category['id'] ? 'selected' : '') ?>><?= e($category['name']) ?></option><?php endforeach; ?></select></div>
<div class="field"><label for="summary">Ringkasan</label><input id="summary" name="summary" maxlength="500" value="<?= e($edit['summary'] ?? '') ?>"></div>
<div class="field"><label for="tags">Tag (pisahkan dengan koma)</label><input id="tags" name="tags" maxlength="500" value="<?= e($edit['tags'] ?? '') ?>"></div>
<div class="field"><label for="content">Isi panduan</label><textarea id="content" name="content" maxlength="150000" required><?= e($edit['content'] ?? '') ?></textarea></div>
<?php if ($role === 'admin'): ?><div class="field"><label><input type="checkbox" name="is_published" value="1" <?= ((int) ($edit['is_published'] ?? 0) === 1 ? 'checked' : '') ?> style="width:auto"> Publikasikan untuk teknisi</label></div><?php else: ?><input type="hidden" name="is_published" value="0"><div class="muted">Status penyimpanan: Draft (menunggu tinjauan Admin).</div><?php endif; ?>
<button class="btn" type="submit">Simpan <?= $role === 'technician' ? 'Draft' : 'Artikel' ?></button><?php if ($edit): ?><a class="btn secondary" href="<?= e($baseUrl) ?>/knowledge/index.php">Batal Edit</a><?php endif; ?>
</form>
</aside>
</div></main></body></html>
