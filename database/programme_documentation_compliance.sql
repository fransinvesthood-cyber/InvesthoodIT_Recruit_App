-- Programme Documentation & Compliance Management
-- Import once. No foreign keys to existing tables (id types differ between installs);
-- scope and integrity are enforced in PHP. Documents cascade from their requirement.

-- A document the programme must hold (plan, register, certificate, report...).
CREATE TABLE IF NOT EXISTS programme_doc_requirements (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    programme_id     INT UNSIGNED NOT NULL,
    cohort_id        INT UNSIGNED NULL,
    title            VARCHAR(190) NOT NULL,
    description      TEXT NULL,
    doc_type         ENUM('plan','report','register','consent','certificate','policy','financial','other') NOT NULL DEFAULT 'other',
    is_mandatory     TINYINT(1) NOT NULL DEFAULT 1,
    due_date         DATE NULL,
    -- When set, an approved document expires this many months after approval.
    validity_months  TINYINT UNSIGNED NULL,
    owner_id         INT UNSIGNED NULL,
    status           ENUM('active','archived') NOT NULL DEFAULT 'active',
    created_by       INT UNSIGNED NOT NULL,
    created_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_docreq_programme (programme_id),
    KEY idx_docreq_cohort (cohort_id),
    KEY idx_docreq_status (status),
    KEY idx_docreq_due (due_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every uploaded version of a requirement's document.
CREATE TABLE IF NOT EXISTS programme_documents (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    requirement_id  INT UNSIGNED NOT NULL,
    version         INT UNSIGNED NOT NULL DEFAULT 1,
    file_path       VARCHAR(255) NOT NULL,
    original_name   VARCHAR(255) NOT NULL,
    mime_type       VARCHAR(120) NOT NULL,
    file_size       INT UNSIGNED NOT NULL,
    file_hash       CHAR(64) NULL,
    notes           VARCHAR(1000) NULL,
    status          ENUM('submitted','approved','rejected','superseded') NOT NULL DEFAULT 'submitted',
    submitted_by    INT UNSIGNED NOT NULL,
    submitted_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_by     INT UNSIGNED NULL,
    reviewed_at     DATETIME NULL,
    review_comment  TEXT NULL,
    valid_until     DATE NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_doc_requirement_version (requirement_id, version),
    KEY idx_doc_status (status),
    KEY idx_doc_valid (valid_until),
    CONSTRAINT fk_doc_requirement FOREIGN KEY (requirement_id)
        REFERENCES programme_doc_requirements (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Audit trail for requirements and documents.
CREATE TABLE IF NOT EXISTS programme_doc_history (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    requirement_id  INT UNSIGNED NOT NULL,
    document_id     INT UNSIGNED NULL,
    user_id         INT UNSIGNED NULL,
    action          VARCHAR(40) NOT NULL,
    from_value      VARCHAR(255) NULL,
    to_value        VARCHAR(255) NULL,
    comment         TEXT NULL,
    created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_dochist_requirement (requirement_id, created_at),
    CONSTRAINT fk_dochist_requirement FOREIGN KEY (requirement_id)
        REFERENCES programme_doc_requirements (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
