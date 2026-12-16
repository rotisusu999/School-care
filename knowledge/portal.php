<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/management.php';
require_once __DIR__ . '/../config/database.php';
require_role('user');

$baseUrl = rtrim((string) SCHOOL_CARE_BASE_URL, '/');
$query = trim((string) ($_GET['q'] ?? ''));
$categoryId = sc_positive_int($_GET['category'] ?? null);
$articleId = sc_positive_int($_GET['id'] ?? null);
$article = null;
$categories = $pdo->query(<<<'SQL'
    SELECT DISTINCT c.id, c.name
    FROM categories c
    INNER JOIN knowledge_articles a ON a.category_id = c.id
    WHERE a.is_published = 1
    ORDER BY c.name
SQL)->fetchAll(PDO::FETCH_ASSOC);

if ($articleId !== null) {
    $detail = $pdo->prepare(<<<'SQL'
        SELECT a.id, a.title, a.summary, a.content, a.tags, a.updated_at,
               c.name AS category_name, u.name AS author_name
        FROM knowledge_articles a
        LEFT JOIN categories c ON c.id = a.category_id
        LEFT JOIN users u ON u.id = a.updated_by
        WHERE a.id = :id AND a.is_published = 1
        LIMIT 1
    SQL);
    $detail->execute(['id' => $articleId]);
    $article = $detail->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$article) {
        http_response_code(404);
        exit('Panduan tidak ditemukan atau belum dipublikasikan.');
    }
}

$where = ['a.is_published = 1'];
$params = [];
if ($query !== '') {
    $where[] = '(a.title LIKE :title OR a.summary LIKE :summary OR a.content LIKE :content OR a.tags LIKE :tags)';
    $term = '%' . $query . '%';
    $params += ['title' => $term, 'summary' => $term, 'content' => $term, 'tags' => $term];
}
if ($categoryId !== null) {
    $where[] = 'a.category_id = :category_id';
    $params['category_id'] = $categoryId;
}
$list = $pdo->prepare('SELECT a.id, a.title, a.summary, a.content, a.tags, a.updated_at, c.name AS category_name FROM knowledge_articles a LEFT JOIN categories c ON c.id=a.category_id WHERE ' . implode(' AND ', $where) . ' ORDER BY a.updated_at DESC, a.id DESC LIMIT 100');
$list->execute($params);
$articles = $list->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<link rel="stylesheet" href="../assets/css/style.css"><link rel="stylesheet" href="../assets/css/management.css">
<title>Pusat Bantuan | School Care</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f4f7f9;color:#102c4c;font-family:Arial,sans-serif}.main{max-width:1120px;margin:30px auto;padding:0 18px}.top{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:20px}h1{margin:0 0 6px;font-size:27px}.muted{font-size:13px;color:#64748b;line-height:1.55}.btn{display:inline-block;padding:10px 14px;border-radius:8px;background:#102c4c;color:#fff;text-decoration:none;font-weight:700;border:0;cursor:pointer}.btn.secondary{background:#e7edf3;color:#102c4c}.panel,.article{background:#fff;border:1px solid #e2e8f0;border-radius:13px;padding:19px}.search{display:grid;grid-template-columns:minmax(0,1fr) 210px auto;gap:10px;margin-bottom:16px}.search input,.search select{min-width:0;padding:11px;border:1px solid #cbd5e1;border-radius:8px;font:inherit;color:#102c4c}.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.article h2{margin:10px 0 8px;font-size:17px}.article p{margin:0;color:#64748b;font-size:13px;line-height:1.6}.tag{display:inline-block;padding:4px 8px;border-radius:20px;background:#e0f2fe;color:#075985;font-size:10px;font-weight:700}.meta{margin-top:12px;color:#94a3b8;font-size:11px}.content{white-space:pre-wrap;overflow-wrap:anywhere;line-height:1.75;color:#334155;font-size:14px;margin-top:18px}.article-detail{max-width:850px;margin:auto}.empty{text-align:center;padding:40px;color:#64748b}.topline{display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap}.back{margin-bottom:16px}@media(max-width:760px){.search{grid-template-columns:1fr}.grid{grid-template-columns:1fr}.main{padding:0 12px}}
</style></head><body><?php require __DIR__ . '/../includes/sidebar.php'; ?><main class="main">
<?php if ($article): ?>
<div class="back"><a class="btn secondary" href="<?=e($baseUrl)?>/knowledge/portal.php">← Semua panduan</a></div>
<article class="panel article-detail"><div class="topline"><span class="tag"><?=e($article['category_name'] ?? 'Panduan umum')?></span><span class="meta">Diperbarui <?=e($article['updated_at'])?></span></div><h1 style="margin-top:14px"><?=e($article['title'])?></h1><?php if (!empty($article['summary'])): ?><p class="muted"><?=e($article['summary'])?></p><?php endif; ?><div class="content"><?=e($article['content'])?></div><?php if (!empty($article['tags'])): ?><div class="meta">Tag: <?=e($article['tags'])?></div><?php endif; ?></article>
<?php else: ?>
<header class="top"><div><h1>Pusat Bantuan</h1><div class="muted">Cari panduan dan solusi gangguan yang sudah dipublikasikan oleh tim IT.</div></div><a class="btn secondary" href="<?=e($baseUrl)?>/dashboard/index.php">Dashboard</a></header>
<form class="search" method="get"><input type="search" name="q" value="<?=e($query)?>" maxlength="120" placeholder="Cari masalah, aplikasi, jaringan, perangkat..."><select name="category"><option value="">Semua kategori</option><?php foreach ($categories as $category): ?><option value="<?=(int)$category['id']?>" <?=$categoryId===(int)$category['id']?'selected':''?>><?=e($category['name'])?></option><?php endforeach; ?></select><button class="btn" type="submit">Cari Panduan</button></form>
<div class="grid"><?php if (!$articles): ?><section class="panel empty" style="grid-column:1/-1">Belum ada panduan yang cocok. Coba kata kunci atau kategori lain.</section><?php else: foreach ($articles as $item): ?><article class="article"><span class="tag"><?=e($item['category_name'] ?? 'Panduan umum')?></span><h2><?=e($item['title'])?></h2><p><?=e($item['summary'] ?: sc_text_substr((string)$item['content'], 0, 190) . '…')?></p><div class="meta">Diperbarui <?=e($item['updated_at'])?></div><div style="margin-top:14px"><a class="btn" href="<?=e($baseUrl)?>/knowledge/portal.php?id=<?=(int)$item['id']?>">Baca Panduan</a></div></article><?php endforeach; endif; ?></div>
<?php endif; ?>
</main></body></html>
