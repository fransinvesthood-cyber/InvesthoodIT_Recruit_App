<?php
/**
 * Rate limits email-verification resends per email address and IP.
 */

class EmailVerificationRequest
{
    private static bool $schemaReady = false;

    /**
     * Create the rate-limit table on older installs that have not run the SQL
     * migration yet. CREATE IF NOT EXISTS is safe across concurrent requests.
     */
    private static function ensureSchema(): void
    {
        if (self::$schemaReady) {
            return;
        }

        Database::query(
            "CREATE TABLE IF NOT EXISTS email_verification_requests (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                email_hash CHAR(64) NOT NULL,
                ip_address VARCHAR(45) NOT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_email_verification_requests_email_time (email_hash, created_at),
                KEY idx_email_verification_requests_ip_time (ip_address, created_at),
                KEY idx_email_verification_requests_created_at (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        self::$schemaReady = true;
    }

    /**
     * Record a request then report whether it is within both hourly limits.
     * Every address is recorded before account lookup to prevent enumeration.
     */
    public static function recordAndCheck(string $email, string $ip): bool
    {
        self::ensureSchema();
        $emailHash = hash('sha256', strtolower(trim($email)));

        Database::execute(
            "DELETE FROM email_verification_requests
             WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)"
        );
        Database::execute(
            "INSERT INTO email_verification_requests (email_hash, ip_address, created_at)
             VALUES (?, ?, NOW())",
            'ss',
            [$emailHash, $ip]
        );

        $byEmail = Database::fetchOne(
            "SELECT COUNT(*) AS cnt
             FROM email_verification_requests
             WHERE email_hash = ?
               AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)",
            's',
            [$emailHash]
        );
        $byIp = Database::fetchOne(
            "SELECT COUNT(*) AS cnt
             FROM email_verification_requests
             WHERE ip_address = ?
               AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)",
            's',
            [$ip]
        );

        return (int) ($byEmail['cnt'] ?? 0) <= EMAIL_VERIFY_MAX_REQUESTS_PER_HOUR
            && (int) ($byIp['cnt'] ?? 0) <= EMAIL_VERIFY_MAX_REQUESTS_PER_IP_HOUR;
    }
}
