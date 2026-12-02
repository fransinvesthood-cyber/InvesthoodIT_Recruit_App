-- Candidate Progression & Programme Milestone Tracking
-- Import once. Builds on programme_milestones / programme_deliverables (Deliverables module);
-- those tables are NOT altered. No foreign keys to existing tables (id types differ between installs);
-- scope and integrity are enforced in PHP.

-- Manual record of a candidate's status against a milestone.
-- No row = status is derived automatically from the candidate's verified deliverables.
CREATE TABLE IF NOT EXISTS candidate_milestone_progress (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    milestone_id  INT UNSIGNED NOT NULL,
    candidate_id  INT UNSIGNED NOT NULL,
    cohort_id     INT UNSIGNED NOT NULL,
    status        ENUM('not_started','in_progress','achieved','missed','waived') NOT NULL DEFAULT 'not_started',
    achieved_on   DATE NULL,
    notes         VARCHAR(500) NULL,
    updated_by    INT UNSIGNED NOT NULL,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_cmp_milestone_candidate (milestone_id, candidate_id),
    KEY idx_cmp_candidate (candidate_id, cohort_id),
    KEY idx_cmp_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every change to a manual record (including reverting to automatic).
CREATE TABLE IF NOT EXISTS candidate_milestone_log (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    milestone_id  INT UNSIGNED NOT NULL,
    candidate_id  INT UNSIGNED NOT NULL,
    cohort_id     INT UNSIGNED NOT NULL,
    from_status   VARCHAR(20) NOT NULL,
    to_status     VARCHAR(20) NOT NULL,
    notes         VARCHAR(500) NULL,
    user_id       INT UNSIGNED NOT NULL,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_cml_candidate (candidate_id, cohort_id, created_at),
    KEY idx_cml_milestone (milestone_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
