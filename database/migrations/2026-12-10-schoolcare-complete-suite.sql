-- SchoolCare Complete Suite Migration (Admin, Technician, and User Portal)
-- Target: MariaDB 10.11+ (sesuai server pada dump database SchoolCare)
-- This consolidated file includes the former Admin/Technician and User Portal migrations.
-- Apply it once to an existing database after taking a full backup.

-- Login metadata and session invalidation support.
ALTER TABLE users
    ADD COLUMN IF NOT EXISTS last_login_at DATETIME NULL AFTER updated_at;

-- Public comments and private staff notes share the existing comments table.
ALTER TABLE ticket_comments
    ADD COLUMN IF NOT EXISTS visibility ENUM('public', 'internal') NOT NULL DEFAULT 'public' AFTER comment;

CREATE TABLE IF NOT EXISTS audit_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    actor_id INT UNSIGNED NULL,
    action VARCHAR(80) NOT NULL,
    entity_type VARCHAR(80) NOT NULL,
    entity_id BIGINT UNSIGNED NULL,
    description VARCHAR(500) NOT NULL,
    metadata_json LONGTEXT NULL,
    ip_address VARCHAR(45) NULL,
    user_agent VARCHAR(255) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_audit_actor_created (actor_id, created_at),
    KEY idx_audit_entity (entity_type, entity_id),
    KEY idx_audit_created (created_at),
    CONSTRAINT fk_audit_actor FOREIGN KEY (actor_id) REFERENCES users(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sla_policies (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    priority_id INT UNSIGNED NOT NULL,
    response_target_minutes INT UNSIGNED NOT NULL,
    resolution_target_minutes INT UNSIGNED NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sla_priority (priority_id),
    CONSTRAINT fk_sla_priority FOREIGN KEY (priority_id) REFERENCES ticket_priorities(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_sla_updated_by FOREIGN KEY (updated_by) REFERENCES users(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS knowledge_articles (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    title VARCHAR(180) NOT NULL,
    slug VARCHAR(200) NOT NULL,
    category_id INT UNSIGNED NULL,
    summary VARCHAR(500) NULL,
    content MEDIUMTEXT NOT NULL,
    tags VARCHAR(500) NULL,
    is_published TINYINT(1) NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_knowledge_slug (slug),
    KEY idx_knowledge_published (is_published, updated_at),
    KEY idx_knowledge_category (category_id),
    CONSTRAINT fk_knowledge_category FOREIGN KEY (category_id) REFERENCES categories(id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_knowledge_created_by FOREIGN KEY (created_by) REFERENCES users(id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_knowledge_updated_by FOREIGN KEY (updated_by) REFERENCES users(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    ticket_id INT UNSIGNED NULL,
    type VARCHAR(50) NOT NULL DEFAULT 'system',
    title VARCHAR(180) NOT NULL,
    message VARCHAR(500) NOT NULL,
    read_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_notifications_user_read_created (user_id, read_at, created_at),
    KEY idx_notifications_ticket (ticket_id),
    CONSTRAINT fk_notification_user FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_notification_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ticket_attachments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ticket_id INT UNSIGNED NOT NULL,
    uploaded_by INT UNSIGNED NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    storage_name VARCHAR(80) NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    file_size INT UNSIGNED NOT NULL,
    visibility ENUM('public','internal') NOT NULL DEFAULT 'public',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ticket_attachment_storage (storage_name),
    KEY idx_ticket_attachment_ticket (ticket_id, created_at),
    CONSTRAINT fk_attachment_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_attachment_uploader FOREIGN KEY (uploaded_by) REFERENCES users(id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE tickets
    ADD COLUMN IF NOT EXISTS first_response_at DATETIME NULL AFTER resolved_at;


-- ============================================================
-- USER PORTAL EXTENSION
-- ============================================================

-- SchoolCare User / Requester Portal Extension
-- Included in this consolidated migration; do not run as a separate migration.

-- User may cancel an unassigned ticket while it is still Open.
INSERT INTO ticket_statuses (name, description)
SELECT 'Cancelled', 'Laporan dibatalkan oleh pelapor sebelum mulai ditangani.'
WHERE NOT EXISTS (
    SELECT 1 FROM ticket_statuses WHERE LOWER(name) = 'cancelled'
);

-- One feedback record per ticket; requester can edit their own rating.
CREATE TABLE IF NOT EXISTS ticket_feedback (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ticket_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    rating TINYINT UNSIGNED NOT NULL,
    comment VARCHAR(1000) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ticket_feedback_ticket (ticket_id),
    KEY idx_ticket_feedback_user (user_id, created_at),
    KEY idx_ticket_feedback_rating (rating, created_at),
    CONSTRAINT chk_ticket_feedback_rating CHECK (rating BETWEEN 1 AND 5),
    CONSTRAINT fk_ticket_feedback_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_ticket_feedback_user FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Requesters cannot directly reopen a resolved/closed ticket. They submit a request
-- that an administrator must approve or reject.
CREATE TABLE IF NOT EXISTS ticket_reopen_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ticket_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    reason VARCHAR(1000) NOT NULL,
    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    review_note VARCHAR(500) NULL,
    handled_by INT UNSIGNED NULL,
    handled_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_reopen_request_status_created (status, created_at),
    KEY idx_reopen_request_ticket (ticket_id, created_at),
    KEY idx_reopen_request_user (user_id, created_at),
    CONSTRAINT fk_reopen_request_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_reopen_request_user FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_reopen_request_handler FOREIGN KEY (handled_by) REFERENCES users(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
