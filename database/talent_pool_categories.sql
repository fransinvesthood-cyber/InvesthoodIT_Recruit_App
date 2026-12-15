-- ================================================
-- INVESTHOOD IT - Talent Pool Categories Schema
-- ================================================
-- Creates table for talent pool categories/configurations.
-- Separate from the candidate talent_pool membership table.
-- ================================================

-- --------------------------------------------------------
-- Table: talent_pool_categories
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `talent_pool_categories` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` varchar(200) NOT NULL,
  `description` text DEFAULT NULL,
  `category` varchar(100) NOT NULL,
  `related_programme_id` int(10) UNSIGNED DEFAULT NULL,
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_by` int(10) UNSIGNED NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_talent_pool_categories_name` (`name`),
  KEY `idx_talent_pool_categories_status` (`status`),
  KEY `idx_talent_pool_categories_programme` (`related_programme_id`),
  CONSTRAINT `fk_talent_pool_categories_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_talent_pool_categories_programme` FOREIGN KEY (`related_programme_id`) REFERENCES `programmes` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table: talent_pool_category_skills
-- --------------------------------------------------------
-- Junction table linking talent pool categories to skills.
-- Allows a category to have multiple relevant skills,
-- and a skill can be associated with multiple categories.
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `talent_pool_category_skills` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_id` int(10) UNSIGNED NOT NULL,
  `skill_id` int(10) UNSIGNED NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_category_skill` (`category_id`,`skill_id`),
  KEY `idx_cts_skill` (`skill_id`),
  CONSTRAINT `fk_cts_category` FOREIGN KEY (`category_id`) REFERENCES `talent_pool_categories` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cts_skill` FOREIGN KEY (`skill_id`) REFERENCES `skills` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;