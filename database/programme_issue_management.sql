-- Programme Issue & Incident Management
-- Import once into the application database.
-- No foreign keys to existing tables are declared (users/programmes/cohorts id types
-- differ between installs); scope and integrity are enforced in PHP.

CREATE TABLE IF NOT EXISTS programme_issues (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    programme_id       INT UNSIGNED NOT NULL,
    cohort_id          INT UNSIGNED NULL,
    activity_id        INT UNSIGNED NULL,
    candidate_id       INT UNSIGNED NULL,
    title              VARCHAR(190) NOT NULL,
    description        TEXT NOT NULL,
    impact_summary     VARCHAR(1000) NULL,
    issue_type         ENUM('issue','incident') NOT NULL DEFAULT 'issue',
    category           ENUM('participant','activity','resource','venue','staffing','safety','technical','financial','other') NOT NULL DEFAULT 'other',
    severity           ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
    status             ENUM('open','assigned','in_progress','escalated','on_hold','resolved','closed') NOT NULL DEFAULT 'open',
    reported_by        INT UNSIGNED NOT NULL,
    assigned_to        INT UNSIGNED NULL,
    escalated_to       INT UNSIGNED NULL,
    escalation_level   TINYINT UNSIGNED NOT NULL DEFAULT 0,
    escalated_at       DATETIME NULL,
    due_date           DATE NULL,
    resolution_summary TEXT NULL,
    resolved_by        INT UNSIGNED NULL,
    resolved_at        DATETIME NULL,
    closed_at          DATETIME NULL,
    created_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_issue_programme (programme_id),
    KEY idx_issue_cohort (cohort_id),
    KEY idx_issue_status (status),
    KEY idx_issue_severity (severity),
    KEY idx_issue_assigned (assigned_to),
    KEY idx_issue_due (due_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS programme_issue_history (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    issue_id    INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NULL,
    action      VARCHAR(40) NOT NULL,
    from_value  VARCHAR(255) NULL,
    to_value    VARCHAR(255) NULL,
    comment     TEXT NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_history_issue (issue_id, created_at),
    CONSTRAINT fk_issue_history_issue FOREIGN KEY (issue_id)
        REFERENCES programme_issues (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
