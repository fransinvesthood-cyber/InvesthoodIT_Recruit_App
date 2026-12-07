-- Programme Officer programme-level risk and corrective-action management.
-- programme_risks is shared with the Programme Manager risk register.
CREATE TABLE IF NOT EXISTS programme_risks (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  programme_id INT UNSIGNED NOT NULL,
  cohort_id INT UNSIGNED NULL,
  title VARCHAR(180) NOT NULL,
  description TEXT NULL,
  category VARCHAR(80) NOT NULL DEFAULT 'delivery',
  likelihood TINYINT UNSIGNED NOT NULL DEFAULT 3,
  impact TINYINT UNSIGNED NOT NULL DEFAULT 3,
  mitigation_plan TEXT NULL,
  owner_name VARCHAR(150) NULL,
  due_date DATE NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'identified',
  created_by INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pm_risk_programme (programme_id, status),
  KEY idx_pm_risk_cohort (cohort_id),
  CONSTRAINT fk_pm_risk_programme FOREIGN KEY (programme_id) REFERENCES programmes(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_pm_risk_cohort FOREIGN KEY (cohort_id) REFERENCES cohorts(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT chk_pm_risk_likelihood CHECK (likelihood BETWEEN 1 AND 5),
  CONSTRAINT chk_pm_risk_impact CHECK (impact BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Existing Programme Manager records and statuses are retained.
ALTER TABLE programme_risks
  MODIFY COLUMN status VARCHAR(30) NOT NULL DEFAULT 'identified',
  ADD COLUMN IF NOT EXISTS review_date DATE NULL AFTER due_date,
  ADD COLUMN IF NOT EXISTS owner_id INT UNSIGNED NULL AFTER owner_name;

CREATE TABLE IF NOT EXISTS programme_risk_actions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  risk_id INT UNSIGNED NOT NULL,
  action_type ENUM('preventive','corrective','contingency') NOT NULL DEFAULT 'corrective',
  title VARCHAR(180) NOT NULL,
  description TEXT NULL,
  owner_id INT UNSIGNED NULL,
  due_date DATE NULL,
  status ENUM('planned','in_progress','completed','cancelled') NOT NULL DEFAULT 'planned',
  created_by INT UNSIGNED NOT NULL,
  completed_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_risk_action_risk_status (risk_id, status),
  KEY idx_risk_action_owner (owner_id),
  CONSTRAINT fk_risk_action_risk FOREIGN KEY (risk_id) REFERENCES programme_risks(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS programme_risk_history (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  risk_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  action VARCHAR(60) NOT NULL,
  from_value VARCHAR(255) NULL,
  to_value VARCHAR(255) NULL,
  comment TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_risk_history_risk_created (risk_id, created_at),
  CONSTRAINT fk_risk_history_risk FOREIGN KEY (risk_id) REFERENCES programme_risks(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
