-- Candidate Interview Preparation module (additive migration)
-- Import into the existing InvesthoodIT recruitment database.
CREATE TABLE IF NOT EXISTS candidate_interview_preparations (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  interview_id INT UNSIGNED NOT NULL,
  candidate_id INT UNSIGNED NOT NULL,
  preparation_notes TEXT NULL,
  key_messages TEXT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_candidate_interview_prep (interview_id, candidate_id),
  KEY idx_candidate_prep_candidate (candidate_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS candidate_interview_prep_tasks (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  preparation_id INT UNSIGNED NOT NULL,
  category VARCHAR(40) NOT NULL DEFAULT 'general',
  task_title VARCHAR(180) NOT NULL,
  is_completed TINYINT(1) NOT NULL DEFAULT 0,
  completed_at DATETIME NULL,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_prep_tasks (preparation_id, sort_order),
  CONSTRAINT fk_candidate_prep_tasks FOREIGN KEY (preparation_id)
    REFERENCES candidate_interview_preparations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS candidate_interview_prep_assessments (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  preparation_id INT UNSIGNED NOT NULL,
  assessment_area VARCHAR(60) NOT NULL,
  confidence_level TINYINT UNSIGNED NOT NULL DEFAULT 1,
  reflection TEXT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_prep_assessment_area (preparation_id, assessment_area),
  CONSTRAINT fk_candidate_prep_assessments FOREIGN KEY (preparation_id)
    REFERENCES candidate_interview_preparations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
