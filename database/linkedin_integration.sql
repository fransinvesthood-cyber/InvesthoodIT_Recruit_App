-- LinkedIn profile integration for Candidate Portal. Additive migration only.
-- Run once against the InvesthoodIT recruitment database.
CREATE TABLE IF NOT EXISTS `candidate_linkedin_profiles` (
  `user_id` INT(10) UNSIGNED NOT NULL,
  `linkedin_sub` VARCHAR(191) DEFAULT NULL,
  `profile_url` VARCHAR(500) DEFAULT NULL,
  `display_name` VARCHAR(190) DEFAULT NULL,
  `given_name` VARCHAR(100) DEFAULT NULL,
  `family_name` VARCHAR(100) DEFAULT NULL,
  `email` VARCHAR(190) DEFAULT NULL,
  `picture_url` VARCHAR(1000) DEFAULT NULL,
  `connected_at` DATETIME DEFAULT NULL,
  `consent_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `uq_candidate_linkedin_sub` (`linkedin_sub`),
  CONSTRAINT `fk_candidate_linkedin_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
