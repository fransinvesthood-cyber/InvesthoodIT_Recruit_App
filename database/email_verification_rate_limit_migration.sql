-- Rate-limit verification-email requests without storing email addresses
-- in the request log. Run once against an existing Investhood database.
CREATE TABLE IF NOT EXISTS `email_verification_requests` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `email_hash` char(64) NOT NULL,
  `ip_address` varchar(45) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_email_verification_requests_email_time` (`email_hash`, `created_at`),
  KEY `idx_email_verification_requests_ip_time` (`ip_address`, `created_at`),
  KEY `idx_email_verification_requests_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
