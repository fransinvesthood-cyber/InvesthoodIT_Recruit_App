-- ================================================
-- INVESTHOOD IT - Talent Pool Module Schema
-- ================================================
-- Creates tables for the Join Talent Pool module:
--   talent_pool          - Candidate talent pool registration records
--   talent_pool_preferences - Career preferences per registration
--
-- Foreign keys reference existing users and candidate_profiles tables.
-- No duplicate user or profile tables are created.
-- ================================================

-- --------------------------------------------------------
-- Table: talent_pool
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `talent_pool` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `candidate_id` int(10) UNSIGNED NOT NULL,
  `status` enum('active','inactive','withdrawn') NOT NULL DEFAULT 'active',
  `consent_status` enum('granted','withdrawn','never') NOT NULL DEFAULT 'never',
  `consented_at` datetime DEFAULT NULL,
  `consent_version` varchar(50) DEFAULT NULL,
  `joined_at` datetime NOT NULL DEFAULT current_timestamp(),
  `withdrawn_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_talent_pool_candidate` (`candidate_id`),
  KEY `idx_talent_pool_status` (`status`),
  KEY `idx_talent_pool_consent` (`consent_status`),
  KEY `idx_talent_pool_joined` (`joined_at`),
  CONSTRAINT `fk_talent_pool_candidate` FOREIGN KEY (`candidate_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table: talent_pool_preferences
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `talent_pool_preferences` (
  `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `talent_pool_id` int(10) UNSIGNED NOT NULL,
  `preference_type` varchar(50) NOT NULL,
  `preference_value` varchar(255) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_tpp_talent_pool` (`talent_pool_id`),
  KEY `idx_tpp_type_value` (`preference_type`,`preference_value`),
  CONSTRAINT `fk_tpp_talent_pool` FOREIGN KEY (`talent_pool_id`) REFERENCES `talent_pool` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;