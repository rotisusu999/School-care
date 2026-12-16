<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/management.php';
require_once __DIR__ . '/../config/database.php';
require_login();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method Not Allowed.');
}
if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    exit('Token keamanan tidak valid.');
}

$userId = (int) current_user_id();
$action = (string) ($_POST['action'] ?? 'mark_one');
if ($action === 'mark_all') {
    $stmt = $pdo->prepare('UPDATE notifications SET read_at = NOW() WHERE user_id = :user_id AND read_at IS NULL');
    $stmt->execute(['user_id' => $userId]);
} else {
    $id = sc_positive_int($_POST['notification_id'] ?? null);
    if ($id !== null) {
        $stmt = $pdo->prepare('UPDATE notifications SET read_at = NOW() WHERE id = :id AND user_id = :user_id AND read_at IS NULL');
        $stmt->execute(['id' => $id, 'user_id' => $userId]);
    }
}

$baseUrl = rtrim((string) SCHOOL_CARE_BASE_URL, '/');
header('Location: ' . $baseUrl . '/notifications/index.php', true, 303);
exit;
