-- Programme Dependency & Critical Path Management
CREATE TABLE IF NOT EXISTS programme_dependencies (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  programme_id INT UNSIGNED NOT NULL,
  item_type ENUM('activity','milestone','deliverable') NOT NULL DEFAULT 'activity',
  item_name VARCHAR(180) NOT NULL,
  depends_on_id INT UNSIGNED NULL,
  due_date DATE NULL,
  owner_name VARCHAR(160) NULL,
  criticality ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
  status ENUM('planned','in_progress','completed','blocked','cancelled') NOT NULL DEFAULT 'planned',
  progress TINYINT UNSIGNED NOT NULL DEFAULT 0,
  notes TEXT NULL,
  created_by INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pm_dependency_programme (programme_id),
  KEY idx_pm_dependency_due (due_date,status),
  KEY idx_pm_dependency_predecessor (depends_on_id),
  CONSTRAINT fk_pm_dependency_programme FOREIGN KEY (programme_id) REFERENCES programmes(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_pm_dependency_predecessor FOREIGN KEY (depends_on_id) REFERENCES programme_dependencies(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT chk_pm_dependency_progress CHECK (progress BETWEEN 0 AND 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Programme Lessons Learned & Continuous Improvement
CREATE TABLE IF NOT EXISTS programme_lessons_learned (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  programme_id INT UNSIGNED NOT NULL,
  category ENUM('challenge','success','process','stakeholder','delivery','other') NOT NULL DEFAULT 'other',
  title VARCHAR(180) NOT NULL,
  situation TEXT NOT NULL,
  lesson_learned TEXT NOT NULL,
  recommendation TEXT NULL,
  action_owner VARCHAR(160) NULL,
  action_due DATE NULL,
  action_status ENUM('identified','planned','in_progress','completed','deferred') NOT NULL DEFAULT 'identified',
  outcome TEXT NULL,
  recurrence_key VARCHAR(120) NULL,
  recorded_by INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_pm_lesson_programme (programme_id),
  KEY idx_pm_lesson_status (action_status,action_due),
  KEY idx_pm_lesson_category (category),
  CONSTRAINT fk_pm_lesson_programme FOREIGN KEY (programme_id) REFERENCES programmes(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
