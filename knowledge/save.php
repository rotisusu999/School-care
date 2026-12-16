<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/management.php';
require_once __DIR__ . '/../config/database.php';
require_role(['admin', 'technician']);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { http_response_code(405); header('Allow: POST'); exit('Method Not Allowed.'); }
if (!verify_csrf_token($_POST['csrf_token'] ?? null)) { http_response_code(403); exit('Token keamanan tidak valid.'); }

$baseUrl = rtrim((string) SCHOOL_CARE_BASE_URL, '/');
$role = (string) current_user_role();
$userId = (int) current_user_id();
$id = sc_positive_int($_POST['id'] ?? null);
$title = trim((string) ($_POST['title'] ?? ''));
$summary = trim((string) ($_POST['summary'] ?? ''));
$content = trim((string) ($_POST['content'] ?? ''));
$tags = trim((string) ($_POST['tags'] ?? ''));
$categoryId = sc_positive_int($_POST['category_id'] ?? null);
$published = $role === 'admin' && isset($_POST['is_published']) ? 1 : 0;

if ($title === '' || strlen($title) > 180 || $content === '' || strlen($content) > 150000 || strlen($summary) > 500 || strlen($tags) > 500) {
    $_SESSION['knowledge_error'] = 'Judul, isi, atau panjang data artikel tidak valid.';
    header('Location: ' . $baseUrl . '/knowledge/index.php' . ($id ? '?edit=' . $id : ''), true, 303);
    exit;
}

try {
    if ($categoryId !== null) {
        $categoryCheck = $pdo->prepare('SELECT id FROM categories WHERE id = :id LIMIT 1');
        $categoryCheck->execute(['id' => $categoryId]);
        if (!$categoryCheck->fetchColumn()) throw new DomainException('Kategori artikel tidak ditemukan.');
    }

    $pdo->beginTransaction();
    $existing = null;
    if ($id !== null) {
        $select = $role === 'admin'
            ? $pdo->prepare('SELECT id, created_by, is_published FROM knowledge_articles WHERE id = :id FOR UPDATE')
            : $pdo->prepare('SELECT id, created_by, is_published FROM knowledge_articles WHERE id = :id AND created_by = :user_id AND is_published = 0 FOR UPDATE');
        $select->execute($role === 'admin' ? ['id' => $id] : ['id' => $id, 'user_id' => $userId]);
        $existing = $select->fetch(PDO::FETCH_ASSOC);
        if (!$existing) throw new DomainException('Artikel tidak ditemukan atau tidak memiliki izin edit.');
    }

    $ascii = function_exists('iconv') ? (iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $title) ?: $title) : $title;
    $slugBase = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', $ascii), '-'));
    $slugBase = substr($slugBase !== '' ? $slugBase : 'panduan', 0, 180);

    if ($id !== null) {
        $slug = $slugBase . '-' . $id;
        $update = $pdo->prepare('UPDATE knowledge_articles SET title=:title, slug=:slug, category_id=:category_id, summary=:summary, content=:content, tags=:tags, is_published=:published, updated_by=:user_id WHERE id=:id');
        $update->execute(['title' => $title, 'slug' => $slug, 'category_id' => $categoryId, 'summary' => $summary !== '' ? $summary : null, 'content' => $content, 'tags' => $tags !== '' ? $tags : null, 'published' => $published, 'user_id' => $userId, 'id' => $id]);
        sc_audit_log($pdo, 'knowledge.updated', 'knowledge_article', $id, $role === 'admin' ? 'Admin memperbarui artikel knowledge base.' : 'Technician memperbarui draft knowledge base.', ['published' => $published]);
    } else {
        $slug = $slugBase . '-' . bin2hex(random_bytes(4));
        $insert = $pdo->prepare('INSERT INTO knowledge_articles (title, slug, category_id, summary, content, tags, is_published, created_by, updated_by) VALUES (:title,:slug,:category_id,:summary,:content,:tags,:published,:created_by,:updated_by)');
        $insert->execute(['title' => $title, 'slug' => $slug, 'category_id' => $categoryId, 'summary' => $summary !== '' ? $summary : null, 'content' => $content, 'tags' => $tags !== '' ? $tags : null, 'published' => $published, 'created_by' => $userId, 'updated_by' => $userId]);
        $id = (int) $pdo->lastInsertId();
        sc_audit_log($pdo, 'knowledge.created', 'knowledge_article', $id, $role === 'admin' ? 'Admin membuat artikel knowledge base.' : 'Technician mengirim draft knowledge base.', ['published' => $published]);
    }
    $pdo->commit();
    $_SESSION['knowledge_message'] = $published ? 'Artikel berhasil disimpan dan dipublikasikan.' : 'Draft berhasil disimpan.';
    header('Location: ' . $baseUrl . '/knowledge/index.php', true, 303);
    exit;
} catch (DomainException $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $_SESSION['knowledge_error'] = $exception->getMessage();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('[SchoolCare knowledge save] ' . $exception->getMessage());
    $_SESSION['knowledge_error'] = 'Artikel gagal disimpan. Periksa data dan struktur database.';
}
header('Location: ' . $baseUrl . '/knowledge/index.php' . ($id ? '?edit=' . $id : ''), true, 303);
exit;
