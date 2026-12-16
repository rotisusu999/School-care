<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/function.php';
require_once __DIR__ . '/csrf.php';

/** Record an auditable administrative or helpdesk event. */
function sc_audit_log(
    PDO $pdo,
    string $action,
    string $entityType,
    ?int $entityId,
    string $description,
    array $metadata = []
): void {
    $statement = $pdo->prepare(<<<'SQL'
        INSERT INTO audit_logs
            (actor_id, action, entity_type, entity_id, description, metadata_json, ip_address, user_agent)
        VALUES
            (:actor_id, :action, :entity_type, :entity_id, :description, :metadata_json, :ip_address, :user_agent)
    SQL);

    $encodedMetadata = null;
    if ($metadata !== []) {
        $json = json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        $encodedMetadata = is_string($json) ? $json : null;
    }
    $clip = static function (string $value, int $length): string {
        return function_exists('mb_substr') ? mb_substr($value, 0, $length, 'UTF-8') : substr($value, 0, $length);
    };

    $ip = $_SERVER['REMOTE_ADDR'] ?? null;
    $agent = $_SERVER['HTTP_USER_AGENT'] ?? null;

    $statement->execute([
        'actor_id' => current_user_id(),
        'action' => $clip($action, 80),
        'entity_type' => $clip($entityType, 80),
        'entity_id' => $entityId,
        'description' => $clip($description, 500),
        'metadata_json' => $encodedMetadata,
        'ip_address' => is_string($ip) ? $clip($ip, 45) : null,
        'user_agent' => is_string($agent) ? $clip($agent, 255) : null,
    ]);
}

/** Insert a notification without exposing internal notes to requesters. */
function sc_notify_user(PDO $pdo, int $userId, string $type, string $title, string $message, ?int $ticketId = null): void {
    if ($userId < 1) {
        return;
    }

    $statement = $pdo->prepare(<<<'SQL'
        INSERT INTO notifications (user_id, ticket_id, type, title, message)
        SELECT u.id, :ticket_id, :type, :title, :message
        FROM users u
        WHERE u.id = :user_id AND u.is_active = 1 AND u.deleted_at IS NULL
    SQL);
    $statement->execute([
        'ticket_id' => $ticketId,
        'type' => (function_exists('mb_substr') ? mb_substr($type, 0, 50, 'UTF-8') : substr($type, 0, 50)),
        'title' => (function_exists('mb_substr') ? mb_substr($title, 0, 180, 'UTF-8') : substr($title, 0, 180)),
        'message' => (function_exists('mb_substr') ? mb_substr($message, 0, 500, 'UTF-8') : substr($message, 0, 500)),
        'user_id' => $userId,
    ]);
}

/** Validate a positive integer identifier from a request. */
function sc_positive_int(mixed $value): ?int {
    $validated = filter_var($value, FILTER_VALIDATE_INT);
    return ($validated !== false && $validated !== null && $validated > 0)
        ? (int) $validated
        : null;
}
