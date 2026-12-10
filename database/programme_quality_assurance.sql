-- Programme Quality Assurance & Delivery Monitoring
-- Import once. No foreign keys to existing tables (avoids INT / INT UNSIGNED mismatches);
-- only the child tables of this module use FKs between themselves.

CREATE TABLE IF NOT EXISTS programme_qa_standards (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    programme_id INT UNSIGNED NOT NULL,
    title VARCHAR(190) NOT NULL,
    description TEXT NULL,
    category VARCHAR(30) NOT NULL DEFAULT 'delivery',
    is_critical TINYINT(1) NOT NULL DEFAULT 0,
    sort_order INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_qa_std_programme (programme_id, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS programme_qa_checks (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    programme_id INT UNSIGNED NOT NULL,
    cohort_id INT UNSIGNED NULL,
    activity_id INT UNSIGNED NULL,
    check_type VARCHAR(30) NOT NULL DEFAULT 'observation',
    check_date DATE NOT NULL,
    conducted_by INT UNSIGNED NOT NULL,
    status ENUM('draft','completed') NOT NULL DEFAULT 'draft',
    score_pct TINYINT UNSIGNED NULL,
    overall_rating VARCHAR(30) NULL,
    summary TEXT NULL,
    completed_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_qa_chk_programme (programme_id, check_date),
    KEY idx_qa_chk_cohort (cohort_id),
    KEY idx_qa_chk_activity (activity_id),
    KEY idx_qa_chk_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Snapshot of every standard at the time the check was created, so later edits to
-- standards never change the record of a past check.
CREATE TABLE IF NOT EXISTS programme_qa_check_items (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    check_id INT UNSIGNED NOT NULL,
    standard_id INT UNSIGNED NULL,
    standard_title VARCHAR(190) NOT NULL,
    category VARCHAR(30) NOT NULL DEFAULT 'delivery',
    is_critical TINYINT(1) NOT NULL DEFAULT 0,
    rating ENUM('met','partial','not_met','na') NULL,
    notes VARCHAR(1000) NULL,
    UNIQUE KEY uq_qa_item (check_id, standard_id),
    KEY idx_qa_item_check (check_id),
    CONSTRAINT fk_qa_item_check FOREIGN KEY (check_id) REFERENCES programme_qa_checks (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS programme_qa_actions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    check_id INT UNSIGNED NOT NULL,
    item_id INT UNSIGNED NULL,
    programme_id INT UNSIGNED NOT NULL,
    cohort_id INT UNSIGNED NULL,
    title VARCHAR(190) NOT NULL,
    description TEXT NULL,
    priority ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
    owner_id INT UNSIGNED NULL,
    due_date DATE NULL,
    status ENUM('open','in_progress','completed','cancelled') NOT NULL DEFAULT 'open',
    outcome TEXT NULL,
    completed_at DATETIME NULL,
    created_by INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_qa_act_check (check_id),
    KEY idx_qa_act_programme (programme_id, status),
    KEY idx_qa_act_owner (owner_id, status),
    CONSTRAINT fk_qa_act_check FOREIGN KEY (check_id) REFERENCES programme_qa_checks (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
