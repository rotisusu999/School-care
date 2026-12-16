<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| SCHOOL CARE - ASSIGN / REASSIGN TICKET
|--------------------------------------------------------------------------
| This is a POST endpoint. The form is rendered in tickets/workflow.php.
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../includes/management.php';
require_once __DIR__ . '/../config/database.php';

require_role('admin');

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
$technicianId = filter_var($_POST['technician_id'] ?? null, FILTER_VALIDATE_INT);
$assignmentNote = trim(is_string($_POST['assignment_note'] ?? null) ? $_POST['assignment_note'] : '');
$reassignmentReason = trim(is_string($_POST['reassignment_reason'] ?? null) ? $_POST['reassignment_reason'] : '');

if ($ticketId === false || $ticketId === null || $ticketId < 1 ||
    $technicianId === false || $technicianId === null || $technicianId < 1 ||
    strlen($assignmentNote) > 4000 || strlen($reassignmentReason) > 4000) {
    $redirect('invalid_input');
}

$adminId = (int) current_user_id();
if ($adminId < 1) {
    $redirect('forbidden', (int) $ticketId);
}

try {
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->beginTransaction();

    // Lock ticket to prevent two admins changing its assignee concurrently.
    $ticketStatement = $pdo->prepare("
        SELECT t.id, t.ticket_number, t.subject, t.assigned_to, t.status_id,
               t.created_at, t.updated_at, s.name AS status_name
        FROM tickets t
        INNER JOIN ticket_statuses s ON s.id = t.status_id
        WHERE t.id = :ticket_id
          AND t.deleted_at IS NULL
        FOR UPDATE
    ");
    $ticketStatement->execute(['ticket_id' => (int) $ticketId]);
    $ticket = $ticketStatement->fetch();

    if (!$ticket) {
        throw new DomainException('not_found');
    }

    $currentStatus = strtolower(trim((string) $ticket['status_name']));
    if (!in_array($currentStatus, ['open', 'assigned', 'in progress'], true)) {
        throw new DomainException('assignment_locked');
    }

    $usersHasDeletedAt = (int) $pdo->query("
        SELECT COUNT(*)
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'users'
          AND COLUMN_NAME = 'deleted_at'
    ")->fetchColumn() > 0;
    $deletedCondition = $usersHasDeletedAt ? ' AND deleted_at IS NULL' : '';

    $technicianSql = "
        SELECT id, name
        FROM users
        WHERE id = :technician_id
          AND role = 'technician'
          AND is_active = 1
          {$deletedCondition}
        LIMIT 1
        FOR UPDATE
    ";
    $technicianStatement = $pdo->prepare($technicianSql);
    $technicianStatement->execute(['technician_id' => (int) $technicianId]);
    $technician = $technicianStatement->fetch();

    if (!$technician) {
        throw new DomainException('invalid_technician');
    }

    $previousTechnicianId = $ticket['assigned_to'] === null
        ? null
        : (int) $ticket['assigned_to'];

    if ($previousTechnicianId === (int) $technicianId) {
        throw new DomainException('already_assigned');
    }

    if ($previousTechnicianId !== null && $reassignmentReason === '') {
        throw new DomainException('reason_required');
    }

    // Find the currently open history row for this ticket.
    $historyStatement = $pdo->prepare("
        SELECT id, technician_id
        FROM ticket_assignments
        WHERE ticket_id = :ticket_id
          AND unassigned_at IS NULL
        ORDER BY id DESC
        LIMIT 1
        FOR UPDATE
    ");
    $historyStatement->execute(['ticket_id' => (int) $ticketId]);
    $activeHistory = $historyStatement->fetch();

    if ($previousTechnicianId !== null) {
        if ($activeHistory) {
            if ((int) $activeHistory['technician_id'] !== $previousTechnicianId) {
                throw new RuntimeException('Riwayat aktif tidak sesuai dengan tickets.assigned_to.');
            }

            $closeHistory = $pdo->prepare("
                UPDATE ticket_assignments
                SET unassigned_at = NOW(), reassignment_reason = :reason
                WHERE id = :history_id AND unassigned_at IS NULL
            ");
            $closeHistory->execute([
                'reason' => $reassignmentReason,
                'history_id' => (int) $activeHistory['id'],
            ]);
            if ($closeHistory->rowCount() !== 1) {
                throw new RuntimeException('Riwayat penugasan lama gagal ditutup.');
            }
        } else {
            // Preserve a legacy assignment if the old system had no history row.
            $legacyHistory = $pdo->prepare("
                INSERT INTO ticket_assignments (
                    ticket_id, technician_id, assigned_by,
                    assigned_at, unassigned_at,
                    assignment_note, reassignment_reason
                ) VALUES (
                    :ticket_id, :technician_id, NULL,
                    :assigned_at, NOW(),
                    :assignment_note, :reassignment_reason
                )
            ");
            $legacyHistory->execute([
                'ticket_id' => (int) $ticketId,
                'technician_id' => $previousTechnicianId,
                'assigned_at' => $ticket['updated_at'] ?: $ticket['created_at'],
                'assignment_note' => 'Riwayat penugasan lama dicatat saat penugasan ulang.',
                'reassignment_reason' => $reassignmentReason,
            ]);
        }
    } elseif ($activeHistory) {
        throw new RuntimeException('Tiket tidak memiliki assigned_to tetapi masih memiliki riwayat aktif.');
    }

    $newStatusId = (int) $ticket['status_id'];
    if ($currentStatus === 'open') {
        $statusStatement = $pdo->prepare("SELECT id FROM ticket_statuses WHERE LOWER(name) = 'assigned' LIMIT 1");
        $statusStatement->execute();
        $assignedStatusId = $statusStatement->fetchColumn();
        if ($assignedStatusId === false) {
            throw new RuntimeException('Status Assigned tidak ditemukan.');
        }
        $newStatusId = (int) $assignedStatusId;
    }

    $insertHistory = $pdo->prepare("
        INSERT INTO ticket_assignments (
            ticket_id, technician_id, assigned_by, assigned_at, assignment_note
        ) VALUES (
            :ticket_id, :technician_id, :assigned_by, NOW(), :assignment_note
        )
    ");
    $insertHistory->execute([
        'ticket_id' => (int) $ticketId,
        'technician_id' => (int) $technicianId,
        'assigned_by' => $adminId,
        'assignment_note' => $assignmentNote !== '' ? $assignmentNote : null,
    ]);

    $updateTicket = $pdo->prepare("
        UPDATE tickets
        SET assigned_to = :technician_id,
            status_id = :status_id
        WHERE id = :ticket_id
          AND deleted_at IS NULL
    ");
    $updateTicket->execute([
        'technician_id' => (int) $technicianId,
        'status_id' => $newStatusId,
        'ticket_id' => (int) $ticketId,
    ]);
    if ($updateTicket->rowCount() !== 1) {
        throw new RuntimeException('Tiket gagal diperbarui.');
    }

    $activityMessage = $previousTechnicianId === null
        ? 'Tiket ditugaskan kepada ' . (string) $technician['name'] . '.'
        : 'Penugasan tiket dialihkan kepada ' . (string) $technician['name'] . '. Alasan: ' . $reassignmentReason;

    $activityStatement = $pdo->prepare("
        INSERT INTO ticket_updates (
            ticket_id, user_id, old_status_id, new_status_id, message
        ) VALUES (
            :ticket_id, :user_id, :old_status_id, :new_status_id, :message
        )
    ");
    $activityStatement->execute([
        'ticket_id' => (int) $ticketId,
        'user_id' => $adminId,
        'old_status_id' => (int) $ticket['status_id'],
        'new_status_id' => $newStatusId,
        'message' => $activityMessage,
    ]);

    sc_audit_log($pdo, $previousTechnicianId === null ? 'ticket.assigned' : 'ticket.reassigned', 'ticket', (int)$ticketId, $activityMessage, [
        'ticket_number' => (string)$ticket['ticket_number'],
        'previous_technician_id' => $previousTechnicianId,
        'new_technician_id' => (int)$technicianId,
    ]);
    sc_notify_user($pdo, (int)$technicianId, 'ticket_assigned', 'Tiket baru ditugaskan', (string)$ticket['ticket_number'] . ' · ' . (string)$ticket['subject'], (int)$ticketId);
    if ($previousTechnicianId !== null) {
        sc_notify_user($pdo, $previousTechnicianId, 'ticket_reassigned', 'Penugasan tiket dialihkan', (string)$ticket['ticket_number'] . ' telah dialihkan kepada teknisi lain.', (int)$ticketId);
    }

    $pdo->commit();
    $redirect($previousTechnicianId === null ? 'assigned' : 'reassigned', (int) $ticketId);
} catch (DomainException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $redirect($exception->getMessage(), (int) $ticketId);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[School Care Assignment] ' . $exception->getMessage());
    $redirect('failed', (int) $ticketId);
}
