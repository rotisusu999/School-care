-- School Care migration: login/session compatibility and ticket workflow.
-- Apply once to the school_care_db database.
-- MariaDB supports ADD COLUMN IF NOT EXISTS on maintained releases.

CREATE TABLE IF NOT EXISTS ticket_assignments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ticket_id INT UNSIGNED NOT NULL,
    technician_id INT UNSIGNED NOT NULL,
    assigned_by INT UNSIGNED NULL,
    assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    unassigned_at DATETIME NULL DEFAULT NULL,
    assignment_note TEXT NULL,
    reassignment_reason TEXT NULL,
    PRIMARY KEY (id),
    KEY idx_ticket_assignment (ticket_id, unassigned_at),
    KEY idx_technician_assignment (technician_id, unassigned_at),
    KEY idx_assigned_by (assigned_by)
) ENGINE=InnoDB
  DEFAULT CHARSET=utf8mb4
  COLLATE=utf8mb4_unicode_ci;

-- Normalize ID column sizes to match users.id and tickets.id in the project SQL.
-- This table intentionally has no foreign keys in this migration because the
-- currently deployed database may have been created from more than one schema revision.
ALTER TABLE ticket_assignments
    MODIFY ticket_id INT UNSIGNED NOT NULL,
    MODIFY technician_id INT UNSIGNED NOT NULL,
    MODIFY assigned_by INT UNSIGNED NULL;

ALTER TABLE tickets
    ADD COLUMN IF NOT EXISTS resolved_at DATETIME NULL;

-- Migrate current assignments that do not yet have an active history row.
-- The timestamp is approximate because the old schema did not store assigned_at.
INSERT INTO ticket_assignments (
    ticket_id,
    technician_id,
    assigned_by,
    assigned_at,
    unassigned_at,
    assignment_note
)
SELECT
    t.id,
    t.assigned_to,
    NULL,
    COALESCE(t.updated_at, t.created_at),
    CASE
        WHEN s.name IN ('Assigned', 'In Progress') THEN NULL
        ELSE COALESCE(t.closed_at, t.resolved_at, t.updated_at)
    END,
    'Migrasi penugasan lama'
FROM tickets t
INNER JOIN ticket_statuses s ON s.id = t.status_id
WHERE t.assigned_to IS NOT NULL
  AND t.deleted_at IS NULL
  AND NOT EXISTS (
      SELECT 1
      FROM ticket_assignments a
      WHERE a.ticket_id = t.id
        AND a.unassigned_at IS NULL
  )
  AND NOT EXISTS (
      SELECT 1
      FROM ticket_assignments old
      WHERE old.ticket_id = t.id
        AND old.technician_id = t.assigned_to
        AND old.assignment_note = 'Migrasi penugasan lama'
  );

-- Backfill for previously completed tickets. This is an estimate based on the
-- most recent available timestamp, not the original exact resolution time.
UPDATE tickets
SET resolved_at = COALESCE(closed_at, updated_at)
WHERE status_id IN (
    SELECT id FROM ticket_statuses WHERE name IN ('Resolved', 'Closed')
)
  AND resolved_at IS NULL;
