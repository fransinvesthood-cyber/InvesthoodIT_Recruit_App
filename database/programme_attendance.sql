-- Candidate Participation & Attendance Compliance Monitoring
-- Import once. Builds on programme_activities (Activity Schedule); that table is NOT altered.
-- No foreign keys to existing tables (id types differ between installs); integrity and scope are enforced in PHP.

-- Session settings per activity: what kind of session it is and whether it counts toward compliance.
CREATE TABLE IF NOT EXISTS programme_attendance_sessions (
    activity_id    INT UNSIGNED NOT NULL,
    session_type   ENUM('training','workshop','assessment','meeting','other') NOT NULL DEFAULT 'training',
    is_compulsory  TINYINT(1) NOT NULL DEFAULT 1,
    updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (activity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per candidate per activity.
-- participation: 0 None, 1 Low, 2 Medium, 3 High (NULL = not rated).
CREATE TABLE IF NOT EXISTS programme_attendance_records (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    activity_id    INT UNSIGNED NOT NULL,
    candidate_id   INT UNSIGNED NOT NULL,
    cohort_id      INT UNSIGNED NOT NULL,
    status         ENUM('present','late','absent','excused') NOT NULL,
    participation  TINYINT UNSIGNED NULL,
    notes          VARCHAR(500) NULL,
    recorded_by    INT UNSIGNED NOT NULL,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_attendance_activity_candidate (activity_id, candidate_id),
    KEY idx_attendance_candidate (candidate_id, cohort_id),
    KEY idx_attendance_cohort (cohort_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Compliance thresholds per programme (defaults apply when a programme has no row).
CREATE TABLE IF NOT EXISTS programme_attendance_rules (
    programme_id              INT UNSIGNED NOT NULL,
    min_attendance_pct        TINYINT UNSIGNED NOT NULL DEFAULT 80,
    max_consecutive_absences  TINYINT UNSIGNED NOT NULL DEFAULT 3,
    min_participation         DECIMAL(2,1) NOT NULL DEFAULT 1.0,
    updated_by                INT UNSIGNED NULL,
    updated_at                TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (programme_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Follow-up actions raised against candidates with attendance / participation concerns.
CREATE TABLE IF NOT EXISTS programme_attendance_followups (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    candidate_id   INT UNSIGNED NOT NULL,
    cohort_id      INT UNSIGNED NOT NULL,
    programme_id   INT UNSIGNED NOT NULL,
    trigger_reason VARCHAR(500) NULL,
    action_type    ENUM('call','email','meeting','warning','support_plan','referral','other') NOT NULL DEFAULT 'call',
    notes          TEXT NOT NULL,
    status         ENUM('open','in_progress','completed','cancelled') NOT NULL DEFAULT 'open',
    assigned_to    INT UNSIGNED NULL,
    due_date       DATE NULL,
    outcome        TEXT NULL,
    created_by     INT UNSIGNED NOT NULL,
    completed_at   DATETIME NULL,
    created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_followup_candidate (candidate_id, cohort_id),
    KEY idx_followup_programme (programme_id),
    KEY idx_followup_status (status),
    KEY idx_followup_due (due_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
