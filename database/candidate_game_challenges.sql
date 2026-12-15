-- Candidate game tables: chess invitations, daily Zip scores and daily MEANDER scores.
-- Safe to run more than once. Run against the application's existing database.

CREATE TABLE IF NOT EXISTS candidate_game_challenges (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    challenger_id BIGINT UNSIGNED NOT NULL,
    opponent_id BIGINT UNSIGNED NOT NULL,
    game_type VARCHAR(20) NOT NULL DEFAULT 'chess',
    status ENUM('pending','accepted','declined','cancelled') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    responded_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_game_challenge_opponent_status (opponent_id, game_type, status, created_at),
    KEY idx_game_challenge_challenger_status (challenger_id, opponent_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS candidate_zip_scores (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    candidate_id BIGINT UNSIGNED NOT NULL,
    duration_seconds INT UNSIGNED NOT NULL,
    checkpoint_count TINYINT UNSIGNED NOT NULL,
    completed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_zip_daily_scores (completed_at, duration_seconds),
    KEY idx_zip_candidate (candidate_id, completed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS candidate_meander_scores (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    candidate_id BIGINT UNSIGNED NOT NULL,
    duration_seconds INT UNSIGNED NOT NULL,
    hints_used SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    mistakes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    backtracks SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    word_set SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    completed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_meander_daily_scores (completed_at, duration_seconds),
    KEY idx_meander_candidate (candidate_id, completed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
