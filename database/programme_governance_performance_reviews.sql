-- Programme Governance & Decision Management
CREATE TABLE IF NOT EXISTS programme_governance_meetings (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  programme_id INT UNSIGNED NOT NULL,
  meeting_title VARCHAR(180) NOT NULL,
  meeting_date DATETIME NOT NULL,
  venue VARCHAR(180) NULL,
  attendees TEXT NULL,
  minutes TEXT NULL,
  created_by INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pm_gov_meeting_programme_date (programme_id, meeting_date),
  CONSTRAINT fk_pm_gov_meeting_programme FOREIGN KEY (programme_id) REFERENCES programmes(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS programme_governance_decisions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  programme_id INT UNSIGNED NOT NULL,
  meeting_id INT UNSIGNED NULL,
  decision_title VARCHAR(180) NOT NULL,
  decision_details TEXT NOT NULL,
  decision_maker VARCHAR(160) NULL,
  decision_date DATE NOT NULL,
  approval_status ENUM('pending','approved','rejected','deferred') NOT NULL DEFAULT 'pending',
  rationale TEXT NULL,
  created_by INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pm_gov_decision_programme_date (programme_id, decision_date),
  KEY idx_pm_gov_decision_meeting (meeting_id),
  CONSTRAINT fk_pm_gov_decision_programme FOREIGN KEY (programme_id) REFERENCES programmes(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_pm_gov_decision_meeting FOREIGN KEY (meeting_id) REFERENCES programme_governance_meetings(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS programme_governance_actions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  programme_id INT UNSIGNED NOT NULL,
  meeting_id INT UNSIGNED NULL,
  decision_id INT UNSIGNED NULL,
  action_title VARCHAR(180) NOT NULL,
  action_details TEXT NULL,
  action_owner VARCHAR(160) NOT NULL,
  due_date DATE NULL,
  action_status ENUM('open','in_progress','completed','deferred') NOT NULL DEFAULT 'open',
  created_by INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pm_gov_action_programme_status (programme_id, action_status, due_date),
  CONSTRAINT fk_pm_gov_action_programme FOREIGN KEY (programme_id) REFERENCES programmes(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_pm_gov_action_meeting FOREIGN KEY (meeting_id) REFERENCES programme_governance_meetings(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT fk_pm_gov_action_decision FOREIGN KEY (decision_id) REFERENCES programme_governance_decisions(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Programme Performance Review & Management Action Tracking
CREATE TABLE IF NOT EXISTS programme_performance_reviews (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  programme_id INT UNSIGNED NOT NULL,
  review_title VARCHAR(180) NOT NULL,
  review_period_start DATE NOT NULL,
  review_period_end DATE NOT NULL,
  review_date DATE NOT NULL,
  overall_rating ENUM('on_track','needs_attention','underperforming','exceeding') NOT NULL DEFAULT 'on_track',
  approved_targets TEXT NULL,
  actual_performance TEXT NULL,
  review_findings TEXT NOT NULL,
  management_decisions TEXT NULL,
  reviewed_by VARCHAR(160) NULL,
  created_by INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pm_review_programme_date (programme_id, review_date),
  KEY idx_pm_review_rating (overall_rating),
  CONSTRAINT fk_pm_review_programme FOREIGN KEY (programme_id) REFERENCES programmes(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS programme_performance_actions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  programme_id INT UNSIGNED NOT NULL,
  review_id INT UNSIGNED NOT NULL,
  action_title VARCHAR(180) NOT NULL,
  action_details TEXT NULL,
  action_owner VARCHAR(160) NOT NULL,
  due_date DATE NULL,
  action_status ENUM('open','in_progress','completed','deferred') NOT NULL DEFAULT 'open',
  outcome_notes TEXT NULL,
  created_by INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pm_perf_action_programme_status (programme_id, action_status, due_date),
  KEY idx_pm_perf_action_review (review_id),
  CONSTRAINT fk_pm_perf_action_programme FOREIGN KEY (programme_id) REFERENCES programmes(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_pm_perf_action_review FOREIGN KEY (review_id) REFERENCES programme_performance_reviews(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
