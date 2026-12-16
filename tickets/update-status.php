<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SCHOOL CARE - UPDATE TICKET STATUS
|--------------------------------------------------------------------------
| Technician: Assigned -> In Progress -> Resolved
| Admin:      Assigned -> In Progress -> Resolved -> Closed
| Open -> Assigned is handled only by tickets/assign.php.
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../includes/management.php';
require_once __DIR__ . '/../config/database.php';

require_role(['admin', 'technician']);

$baseUrl = rtrim((string) SCHOOL_CARE_BASE_URL, '/');

$redirect = static function (string $result, int $ticketId = 0) use ($baseUrl): never {
    $location = $baseUrl . '/tickets/workflow.php?result=' . rawurlencode($result);
    if ($ticketId > 0) {
        $location .= '#ticket-' . $ticketId;
    }
    header('Location: ' . $location, true, 303);
    exit;
};

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('Method Not Allowed.');
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    $redirect('invalid_csrf');
}

$ticketId = filter_var($_POST['ticket_id'] ?? null, FILTER_VALIDATE_INT);
$newStatusId = filter_var($_POST['status_id'] ?? null, FILTER_VALIDATE_INT);
$resolutionInput = $_POST['resolution'] ?? '';
$resolution = is_string($resolutionInput) ? trim($resolutionInput) : '';

if ($ticketId === false || $ticketId === null || $ticketId < 1 ||
    $newStatusId === false || $newStatusId === null || $newStatusId < 1 ||
    strlen($resolution) > 40000) {
    $redirect('invalid_input');
}

$userId = (int) current_user_id();
$role = (string) current_user_role();
if ($userId < 1) {
    $redirect('forbidden', (int) $ticketId);
}

try {
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->beginTransaction();

    $statusRows = $pdo->query('SELECT id, name FROM ticket_statuses')->fetchAll();
    $statusIds = [];
    $statusNames = [];
    foreach ($statusRows as $statusRow) {
        $normalized = strtolower(trim((string) $statusRow['name']));
        $id = (int) $statusRow['id'];
        $statusIds[$normalized] = $id;
        $statusNames[$id] = (string) $statusRow['name'];
    }

    foreach (['open', 'assigned', 'in progress', 'resolved', 'closed'] as $required) {
        if (!isset($statusIds[$required])) {
            throw new DomainException('invalid_status');
        }
    }

    if (!isset($statusNames[(int) $newStatusId])) {
        throw new DomainException('invalid_status');
    }

    $ticketStatement = $pdo->prepare("
        SELECT id, ticket_number, user_id, assigned_to, status_id, resolution
        FROM tickets
        WHERE id = :ticket_id
          AND deleted_at IS NULL
        FOR UPDATE
    ");
    $ticketStatement->execute(['ticket_id' => (int) $ticketId]);
    $ticket = $ticketStatement->fetch();
    if (!$ticket) {
        throw new DomainException('not_found');
    }

    $currentStatusId = (int) $ticket['status_id'];
    $targetStatusId = (int) $newStatusId;
    $currentStatus = strtolower($statusNames[$currentStatusId] ?? '');
    $targetStatus = strtolower($statusNames[$targetStatusId] ?? '');
    $assignedTo = $ticket['assigned_to'] === null ? null : (int) $ticket['assigned_to'];

    if ($assignedTo === null && in_array($currentStatus, ['assigned', 'in progress', 'resolved'], true)) {
        throw new DomainException('assignment_required');
    }

    if ($role === 'technician' && $assignedTo !== $userId) {
        throw new DomainException('forbidden');
    }

    $allowedTransitions = [
        'assigned' => ['in progress'],
        'in progress' => ['resolved'],
    ];
    if ($role === 'admin') {
        $allowedTransitions['resolved'] = ['closed'];
    }

    if (!isset($allowedTransitions[$currentStatus]) ||
        !in_array($targetStatus, $allowedTransitions[$currentStatus], true)) {
        throw new DomainException('invalid_transition');
    }

    if ($targetStatus === 'resolved' && $resolution === '') {
        throw new DomainException('resolution_required');
    }

    $hasResolvedAt = (int) $pdo->query("
        SELECT COUNT(*)
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'tickets'
          AND COLUMN_NAME = 'resolved_at'
    ")->fetchColumn() > 0;

    $setParts = [
        'status_id = :status_id',
        'updated_at = NOW()',
    ];
    $params = [
        'status_id' => $targetStatusId,
        'ticket_id' => (int) $ticketId,
    ];

    if ($targetStatus === 'in progress') {
        $setParts[] = 'closed_at = NULL';
    } elseif ($targetStatus === 'resolved') {
        $setParts[] = 'resolution = :resolution';
        $setParts[] = 'closed_at = NULL';
        $params['resolution'] = $resolution;
        if ($hasResolvedAt) {
            $setParts[] = 'resolved_at = COALESCE(resolved_at, NOW())';
        }
    } elseif ($targetStatus === 'closed') {
        $setParts[] = 'closed_at = NOW()';
    }

    $updateSql = 'UPDATE tickets SET ' . implode(', ', $setParts) .
        ' WHERE id = :ticket_id AND deleted_at IS NULL';
    $updateStatement = $pdo->prepare($updateSql);
    $updateStatement->execute($params);

    if ($updateStatement->rowCount() !== 1) {
        throw new RuntimeException('Tiket gagal diperbarui.');
    }

    $message = 'Status tiket diubah dari ' .
        ($statusNames[$currentStatusId] ?? 'Tidak diketahui') .
        ' menjadi ' .
        ($statusNames[$targetStatusId] ?? 'Tidak diketahui') . '.';

    if ($targetStatus === 'resolved') {
        $message .= ' Keterangan penyelesaian: ' . $resolution;
    }

    $activityStatement = $pdo->prepare("
        INSERT INTO ticket_updates (
            ticket_id, user_id, old_status_id, new_status_id, message
        ) VALUES (
            :ticket_id, :user_id, :old_status_id, :new_status_id, :message
        )
    ");
    $activityStatement->execute([
        'ticket_id' => (int) $ticketId,
        'user_id' => $userId,
        'old_status_id' => $currentStatusId,
        'new_status_id' => $targetStatusId,
        'message' => $message,
    ]);

    sc_audit_log($pdo, 'ticket.status_changed', 'ticket', (int)$ticketId, $message, [
        'ticket_number' => (string)$ticket['ticket_number'],
        'old_status' => $statusNames[$currentStatusId] ?? null,
        'new_status' => $statusNames[$targetStatusId] ?? null,
    ]);
    sc_notify_user($pdo, (int)$ticket['user_id'], 'ticket_status', 'Status tiket diperbarui', (string)$ticket['ticket_number'] . ' · Status: ' . ($statusNames[$targetStatusId] ?? 'Diperbarui'), (int)$ticketId);

    $pdo->commit();

    $result = match ($targetStatus) {
        'in progress' => 'started',
        'resolved' => 'resolved',
        'closed' => 'closed',
        default => 'updated',
    };
    $redirect($result, (int) $ticketId);
} catch (DomainException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $redirect($exception->getMessage(), (int) $ticketId);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[School Care Status Update] ' . $exception->getMessage());
    $redirect('database_error', (int) $ticketId);
}
