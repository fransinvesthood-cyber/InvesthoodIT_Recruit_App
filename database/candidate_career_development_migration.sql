-- Candidate Skills Gap Analysis & Career Development module
-- Additive migration; does not alter existing candidate, skill or opportunity tables.

CREATE TABLE IF NOT EXISTS candidate_career_assessments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  candidate_id INT UNSIGNED NOT NULL,
  opportunity_id INT UNSIGNED NOT NULL,
  vacancy_title VARCHAR(200) NOT NULL,
  organisation VARCHAR(200) NULL,
  readiness_percent TINYINT UNSIGNED NOT NULL DEFAULT 0,
  skills_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  matched_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  gap_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_career_assessment_candidate (candidate_id, created_at),
  KEY idx_career_assessment_opportunity (opportunity_id),
  CONSTRAINT fk_career_assessment_candidate FOREIGN KEY (candidate_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_career_assessment_opportunity FOREIGN KEY (opportunity_id) REFERENCES opportunities(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS candidate_career_assessment_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  assessment_id BIGINT UNSIGNED NOT NULL,
  skill_name VARCHAR(150) NOT NULL,
  skill_category VARCHAR(40) NOT NULL DEFAULT 'required',
  current_level TINYINT UNSIGNED NOT NULL DEFAULT 1,
  target_level TINYINT UNSIGNED NOT NULL DEFAULT 3,
  gap_level TINYINT UNSIGNED NOT NULL DEFAULT 0,
  match_status ENUM('met','development_needed','missing') NOT NULL DEFAULT 'development_needed',
  candidate_note VARCHAR(500) NULL,
  PRIMARY KEY (id),
  KEY idx_career_assessment_item (assessment_id, match_status),
  CONSTRAINT fk_career_assessment_item FOREIGN KEY (assessment_id) REFERENCES candidate_career_assessments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS candidate_development_plans (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  candidate_id INT UNSIGNED NOT NULL,
  assessment_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(190) NOT NULL,
  objective TEXT NULL,
  start_date DATE NOT NULL,
  target_date DATE NOT NULL,
  status ENUM('active','completed','on_hold') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_candidate_plan (candidate_id, status, target_date),
  CONSTRAINT fk_candidate_plan_user FOREIGN KEY (candidate_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_candidate_plan_assessment FOREIGN KEY (assessment_id) REFERENCES candidate_career_assessments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS candidate_development_activities (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  plan_id BIGINT UNSIGNED NOT NULL,
  assessment_item_id BIGINT UNSIGNED NULL,
  skill_name VARCHAR(150) NOT NULL,
  title VARCHAR(190) NOT NULL,
  details TEXT NULL,
  resource_url VARCHAR(500) NULL,
  priority ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
  due_date DATE NOT NULL,
  status ENUM('not_started','in_progress','completed') NOT NULL DEFAULT 'not_started',
  progress_percent TINYINT UNSIGNED NOT NULL DEFAULT 0,
  completion_notes TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_candidate_activity_plan (plan_id, status, due_date),
  CONSTRAINT fk_candidate_activity_plan FOREIGN KEY (plan_id) REFERENCES candidate_development_plans(id) ON DELETE CASCADE,
  CONSTRAINT fk_candidate_activity_item FOREIGN KEY (assessment_item_id) REFERENCES candidate_career_assessment_items(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
