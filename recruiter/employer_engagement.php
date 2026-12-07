<?php

require_once __DIR__ . '/../includes/bootstrap.php';

require_role('recruiter');

$user        = current_user();
$flashes     = render_flashes();
$currentPage = 'employer_engagement';
$pageTitle   = 'Employer Engagement & Vacancy Requirements';

require_once __DIR__ . '/_helpers.php';

$conn = Database::getConnection();

$recruiterId = (int)($user['id'] ?? $user['user_id'] ?? 0);

if ($recruiterId <= 0) {
    http_response_code(403);
    exit('Invalid Recruiter account.');
}

/* ==================================================================
 | Constants
 * ==================================================================*/

const EE_TABS = ['employers', 'requirements', 'communications'];

const EE_EMPLOYER_STATUSES = [
    'prospect' => 'Prospect',
    'active'   => 'Active client',
    'on_hold'  => 'On hold',
    'inactive' => 'Inactive',
];

const EE_EMPLOYER_STATUS_CLASS = [
    'prospect' => 'ee-pill--info',
    'active'   => 'ee-pill--ok',
    'on_hold'  => 'ee-pill--warn',
    'inactive' => 'ee-pill--muted',
];

const EE_CHANNELS = [
    'email'     => 'Email',
    'phone'     => 'Phone call',
    'video'     => 'Video call',
    'in_person' => 'In person / site visit',
    'whatsapp'  => 'WhatsApp',
    'other'     => 'Other',
];

const EE_CHANNEL_ICONS = [
    'email'     => 'fa-envelope',
    'phone'     => 'fa-phone',
    'video'     => 'fa-video',
    'in_person' => 'fa-handshake',
    'whatsapp'  => 'fa-comments',
    'other'     => 'fa-ellipsis',
];

const EE_DIRECTIONS = [
    'outbound' => 'Outbound (we contacted the employer)',
    'inbound'  => 'Inbound (the employer contacted us)',
];

const EE_DIRECTION_SHORT = [
    'outbound' => 'Outbound',
    'inbound'  => 'Inbound',
];

// Where in the recruitment process the conversation took place.
const EE_STAGES = [
    'general'   => 'General relationship',
    'briefing'  => 'Role briefing',
    'sourcing'  => 'Sourcing update',
    'shortlist' => 'Shortlist submitted',
    'interview' => 'Interviews',
    'feedback'  => 'Candidate feedback',
    'offer'     => 'Offer & negotiation',
    'placement' => 'Placement & onboarding',
];

const EE_OUTCOMES = [
    'positive'            => 'Positive / agreed',
    'info_provided'       => 'Information shared',
    'awaiting_feedback'   => 'Awaiting employer feedback',
    'requirement_changed' => 'Requirements changed',
    'callback_requested'  => 'Callback requested',
    'left_message'        => 'Left message',
    'no_response'         => 'No response',
    'concern'             => 'Concern raised',
    'other'               => 'Other',
];

const EE_OUTCOME_GOOD = ['positive'];
const EE_OUTCOME_BAD  = ['concern'];

const EE_FOLLOW_STATUSES = [
    'pending'   => 'Pending',
    'completed' => 'Completed',
    'cancelled' => 'Cancelled',
    'none'      => 'No follow-up',
];

const EE_REQ_STATUSES = [
    'briefing'     => 'Briefing',
    'sourcing'     => 'Sourcing',
    'shortlisted'  => 'Shortlist with employer',
    'interviewing' => 'Interviewing',
    'offer'        => 'Offer stage',
    'filled'       => 'Filled',
    'on_hold'      => 'On hold',
    'cancelled'    => 'Cancelled',
];

// Requirements still being worked on.
const EE_REQ_OPEN   = ['briefing', 'sourcing', 'shortlisted', 'interviewing', 'offer'];
const EE_REQ_CLOSED = ['filled', 'cancelled'];

const EE_REQ_STATUS_CLASS = [
    'briefing'     => 'ee-pill--info',
    'sourcing'     => 'ee-pill--info',
    'shortlisted'  => 'ee-pill--info',
    'interviewing' => 'ee-pill--info',
    'offer'        => 'ee-pill--warn',
    'filled'       => 'ee-pill--ok',
    'on_hold'      => 'ee-pill--warn',
    'cancelled'    => 'ee-pill--muted',
];

const EE_PRIORITIES = [
    'low'    => 'Low',
    'normal' => 'Normal',
    'high'   => 'High',
    'urgent' => 'Urgent',
];

const EE_PRIORITY_CLASS = [
    'low'    => 'ee-pill--muted',
    'normal' => 'ee-pill--info',
    'high'   => 'ee-pill--warn',
    'urgent' => 'ee-pill--danger',
];

const EE_EMPLOYMENT_TYPES = [
    'permanent'  => 'Permanent',
    'contract'   => 'Fixed-term contract',
    'temporary'  => 'Temporary',
    'part_time'  => 'Part-time',
    'internship' => 'Internship / graduate',
];

const EE_EXPERIENCE_LEVELS = [
    'entry'     => 'Entry level',
    'junior'    => 'Junior',
    'mid'       => 'Mid level',
    'senior'    => 'Senior',
    'lead'      => 'Lead / principal',
    'executive' => 'Executive',
];

const EE_PER_PAGE     = 20;
const EE_STALE_OPTIONS = [7, 14, 30, 60];
const EE_NEEDS_LIMIT  = 15;

/* ==================================================================
 | Helpers (page-local, all prefixed ee_)
 * ==================================================================*/

/** DDL for every table this module uses (also exported to database/employer_engagement.sql). */
function ee_schema(): array
{
    return [
        'recruiter_employers' => <<<'SQL'
CREATE TABLE IF NOT EXISTS recruiter_employers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    created_by INT UNSIGNED NOT NULL,
    name VARCHAR(160) NOT NULL,
    industry VARCHAR(100) NOT NULL DEFAULT '',
    website VARCHAR(255) NOT NULL DEFAULT '',
    email VARCHAR(160) NOT NULL DEFAULT '',
    phone VARCHAR(40) NOT NULL DEFAULT '',
    location VARCHAR(120) NOT NULL DEFAULT '',
    status VARCHAR(12) NOT NULL DEFAULT 'prospect',
    notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_ree_name (name),
    KEY idx_ree_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
        'recruiter_employer_contacts' => <<<'SQL'
CREATE TABLE IF NOT EXISTS recruiter_employer_contacts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    employer_id INT UNSIGNED NOT NULL,
    full_name VARCHAR(120) NOT NULL,
    job_title VARCHAR(120) NOT NULL DEFAULT '',
    email VARCHAR(160) NOT NULL DEFAULT '',
    phone VARCHAR(40) NOT NULL DEFAULT '',
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_reco_employer (employer_id, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
        'recruiter_employer_requirements' => <<<'SQL'
CREATE TABLE IF NOT EXISTS recruiter_employer_requirements (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    employer_id INT UNSIGNED NOT NULL,
    opportunity_id INT UNSIGNED NULL,
    created_by INT UNSIGNED NOT NULL,
    title VARCHAR(160) NOT NULL,
    headcount SMALLINT NOT NULL DEFAULT 1,
    filled_count SMALLINT NOT NULL DEFAULT 0,
    employment_type VARCHAR(20) NOT NULL DEFAULT 'permanent',
    experience_level VARCHAR(20) NOT NULL DEFAULT 'mid',
    location VARCHAR(120) NOT NULL DEFAULT '',
    salary_range VARCHAR(80) NOT NULL DEFAULT '',
    skills TEXT NULL,
    details TEXT NULL,
    target_date DATE NULL,
    priority VARCHAR(10) NOT NULL DEFAULT 'normal',
    status VARCHAR(14) NOT NULL DEFAULT 'briefing',
    status_changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_rer_employer (employer_id, status),
    KEY idx_rer_status (status, target_date),
    KEY idx_rer_opportunity (opportunity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
        'recruiter_employer_requirement_history' => <<<'SQL'
CREATE TABLE IF NOT EXISTS recruiter_employer_requirement_history (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    requirement_id INT UNSIGNED NOT NULL,
    recruiter_id INT UNSIGNED NOT NULL,
    from_status VARCHAR(14) NULL,
    to_status VARCHAR(14) NOT NULL,
    note VARCHAR(255) NOT NULL DEFAULT '',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_rerh_requirement (requirement_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
        'recruiter_employer_communications' => <<<'SQL'
CREATE TABLE IF NOT EXISTS recruiter_employer_communications (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    recruiter_id INT UNSIGNED NOT NULL,
    employer_id INT UNSIGNED NOT NULL,
    contact_id INT UNSIGNED NULL,
    requirement_id INT UNSIGNED NULL,
    stage VARCHAR(12) NOT NULL DEFAULT 'general',
    channel VARCHAR(20) NOT NULL DEFAULT 'email',
    direction VARCHAR(10) NOT NULL DEFAULT 'outbound',
    subject VARCHAR(160) NOT NULL DEFAULT '',
    summary TEXT NOT NULL,
    outcome VARCHAR(30) NOT NULL DEFAULT 'other',
    occurred_at DATETIME NOT NULL,
    follow_up_at DATETIME NULL,
    follow_up_note VARCHAR(255) NOT NULL DEFAULT '',
    follow_up_status VARCHAR(10) NOT NULL DEFAULT 'none',
    follow_up_closed_at DATETIME NULL,
    follow_up_close_note VARCHAR(255) NOT NULL DEFAULT '',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_rec_employer (employer_id, occurred_at),
    KEY idx_rec_recruiter (recruiter_id, occurred_at),
    KEY idx_rec_followup (recruiter_id, follow_up_status, follow_up_at),
    KEY idx_rec_requirement (requirement_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
    ];
}

function ee_ensure_tables(mysqli $conn, ?string &$error): bool
{
    try {
        foreach (ee_schema() as $table => $sql) {
            if (!rc_has_table($conn, $table)) {
                if (!$conn->query($sql)) {
                    $error = $conn->error;
                    return false;
                }
            }
        }
    } catch (Throwable $t) {
        $error = $t->getMessage();
        return false;
    }

    return true;
}

/** Runs a prepared SELECT and returns every row as an associative array. */
function ee_fetch_all(mysqli $conn, string $sql, string $types = '', array $params = []): array
{
    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        throw new RuntimeException('Query failed: ' . $conn->error);
    }

    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }

    $stmt->execute();
    $res  = $stmt->get_result();
    $rows = [];

    while ($r = $res->fetch_assoc()) {
        $rows[] = $r;
    }

    $stmt->close();

    return $rows;
}

/** Runs a prepared INSERT / UPDATE. Returns ['id' => insert id, 'affected' => rows changed]. */
function ee_exec(mysqli $conn, string $sql, string $types = '', array $params = []): array
{
    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        throw new RuntimeException('Prepare failed: ' . $conn->error);
    }

    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }

    $stmt->execute();
    $out = ['id' => (int)$conn->insert_id, 'affected' => (int)$stmt->affected_rows];
    $stmt->close();

    return $out;
}

/** Quoted, comma separated list built from trusted constants, for SQL IN (...). */
function ee_in_list(array $values): string
{
    $parts = [];

    foreach ($values as $v) {
        $parts[] = "'" . addslashes((string)$v) . "'";
    }

    return implode(',', $parts);
}

function ee_get_employer(mysqli $conn, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }

    $rows = ee_fetch_all($conn, 'SELECT * FROM recruiter_employers WHERE id = ? LIMIT 1', 'i', [$id]);

    return $rows[0] ?? null;
}

function ee_get_requirement(mysqli $conn, int $id): ?array
{
    if ($id <= 0) {
        return null;
    }

    $rows = ee_fetch_all($conn, 'SELECT * FROM recruiter_employer_requirements WHERE id = ? LIMIT 1', 'i', [$id]);

    return $rows[0] ?? null;
}

/** Parses an <input type="datetime-local"> value. Returns Y-m-d H:i:s or null. */
function ee_parse_datetime(string $raw): ?string
{
    $raw = trim($raw);

    foreach (['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i', 'Y-m-d H:i:s'] as $fmt) {
        $dt  = DateTime::createFromFormat($fmt, $raw);
        $err = DateTime::getLastErrors();

        if ($dt && (!$err || ($err['warning_count'] === 0 && $err['error_count'] === 0))) {
            return $dt->format('Y-m-d H:i:s');
        }
    }

    return null;
}

/** Parses an <input type="date"> value. Returns Y-m-d or null. */
function ee_parse_date(string $raw): ?string
{
    $raw = trim($raw);
    $dt  = DateTime::createFromFormat('Y-m-d', $raw);
    $err = DateTime::getLastErrors();

    if ($dt && $dt->format('Y-m-d') === $raw && (!$err || ($err['warning_count'] === 0 && $err['error_count'] === 0))) {
        return $raw;
    }

    return null;
}

/** '' when empty, null when invalid, otherwise a normalised http(s) URL. */
function ee_normalise_url(string $raw): ?string
{
    $raw = trim($raw);

    if ($raw === '') {
        return '';
    }

    if (!preg_match('#^https?://#i', $raw)) {
        $raw = 'https://' . $raw;
    }

    if (mb_strlen($raw) > 255 || !filter_var($raw, FILTER_VALIDATE_URL)) {
        return null;
    }

    $scheme = strtolower((string)parse_url($raw, PHP_URL_SCHEME));

    return in_array($scheme, ['http', 'https'], true) ? $raw : null;
}

function ee_valid_email(string $value): bool
{
    return $value === '' || (mb_strlen($value) <= 160 && filter_var($value, FILTER_VALIDATE_EMAIL) !== false);
}

function ee_valid_phone(string $value): bool
{
    return $value === '' || (bool)preg_match('/^[0-9+().\-\s]{5,40}$/', $value);
}

function ee_fmt(?string $dt, string $format = 'D, d M Y · H:i'): string
{
    if (!$dt) {
        return '—';
    }

    $ts = strtotime($dt);

    return $ts ? date($format, $ts) : '—';
}

function ee_dt_local(?string $dt): string
{
    if (!$dt) {
        return '';
    }

    $ts = strtotime($dt);

    return $ts ? date('Y-m-d\TH:i', $ts) : '';
}

function ee_person(?string $first, ?string $last, string $fallback): string
{
    $name = trim((string)$first . ' ' . (string)$last);

    return $name !== '' ? $name : $fallback;
}

function ee_like(string $term): string
{
    return '%' . addcslashes($term, '%_\\') . '%';
}

/** JSON for a data-ee-payload attribute (safe inside HTML attributes). */
function ee_payload(array $data): string
{
    $json = json_encode($data, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);

    return $json === false ? '{}' : $json;
}

/** Returns [css class, label] describing how due a pending follow-up is. */
function ee_due_state(string $dueAt, string $now): array
{
    $due = strtotime($dueAt);
    $cur = strtotime($now);

    if (!$due || !$cur) {
        return ['ee-pill--muted', 'Scheduled'];
    }

    if ($due < $cur) {
        $days = (int)floor(($cur - $due) / 86400);

        return [
            'ee-pill--danger',
            $days >= 1 ? 'Overdue by ' . $days . ($days === 1 ? ' day' : ' days') : 'Overdue',
        ];
    }

    $dayDiff = (int)round(
        (strtotime(date('Y-m-d', $due)) - strtotime(date('Y-m-d', $cur))) / 86400
    );

    if ($dayDiff <= 0) {
        return ['ee-pill--warn', 'Due today'];
    }

    if ($dayDiff === 1) {
        return ['ee-pill--warn', 'Due tomorrow'];
    }

    return ['ee-pill--ok', 'Due in ' . $dayDiff . ' days'];
}

/** Returns [css class, label] for the target date of an open requirement. */
function ee_target_state(string $date, string $today): array
{
    $target = strtotime($date);
    $cur    = strtotime($today);

    if (!$target || !$cur) {
        return ['ee-pill--muted', '—'];
    }

    $diff = (int)round(($target - $cur) / 86400);

    if ($diff < 0) {
        $late = abs($diff);

        return ['ee-pill--danger', 'Past target by ' . $late . ($late === 1 ? ' day' : ' days')];
    }

    if ($diff === 0) {
        return ['ee-pill--warn', 'Target today'];
    }

    if ($diff <= 7) {
        return ['ee-pill--warn', $diff . ($diff === 1 ? ' day left' : ' days left')];
    }

    return ['ee-pill--ok', $diff . ' days left'];
}

/* ==================================================================
 | Schema + shared state
 * ==================================================================*/

$schemaError = null;
$schemaReady = ee_ensure_tables($conn, $schemaError);

$hasOpps = rc_has_table($conn, 'opportunities');

$now      = date('Y-m-d H:i:s');
$nowLocal = date('Y-m-d\TH:i');
$today    = date('Y-m-d');
$tomorrow = date('Y-m-d 00:00:00', strtotime('+1 day'));
$thirtyAgo = date('Y-m-d H:i:s', strtotime('-30 days'));

/* ==================================================================
 | POST handling (post → redirect → get)
 * ==================================================================*/

if ($schemaReady && $_SERVER['REQUEST_METHOD'] === 'POST') {

    rc_verify_csrf();

    $postAction = trim((string)($_POST['action'] ?? ''));
    $focusPost  = (int)($_POST['focus_id'] ?? 0);
    $retTab     = (string)($_POST['return_tab'] ?? 'employers');

    if (!in_array($retTab, EE_TABS, true)) {
        $retTab = 'employers';
    }

    try {

        /* -------------------- Save employer (add / edit) -------------------- */
        if ($postAction === 'save_employer') {

            $id       = (int)($_POST['employer_id'] ?? 0);
            $name     = trim((string)($_POST['name'] ?? ''));
            $industry = trim((string)($_POST['industry'] ?? ''));
            $website  = trim((string)($_POST['website'] ?? ''));
            $email    = trim((string)($_POST['email'] ?? ''));
            $phone    = trim((string)($_POST['phone'] ?? ''));
            $location = trim((string)($_POST['location'] ?? ''));
            $status   = (string)($_POST['status'] ?? '');
            $notes    = trim((string)($_POST['notes'] ?? ''));

            $errors = [];

            if ($id > 0 && !ee_get_employer($conn, $id)) {
                $errors[] = 'That employer no longer exists.';
            }

            if (mb_strlen($name) < 2) {
                $errors[] = 'Please enter the employer name (at least 2 characters).';
            } elseif (mb_strlen($name) > 160) {
                $errors[] = 'The employer name is too long (160 characters max).';
            } else {
                $dup = ee_fetch_all(
                    $conn,
                    'SELECT id FROM recruiter_employers WHERE LOWER(name) = LOWER(?) AND id <> ? LIMIT 1',
                    'si',
                    [$name, $id]
                );

                if ($dup) {
                    $errors[] = 'An employer with this name already exists.';
                }
            }

            if (mb_strlen($industry) > 100) $errors[] = 'The industry is too long (100 characters max).';
            if (mb_strlen($location) > 120) $errors[] = 'The location is too long (120 characters max).';
            if (mb_strlen($notes) > 5000)   $errors[] = 'The notes are too long (5000 characters max).';

            $websiteClean = ee_normalise_url($website);

            if ($websiteClean === null) {
                $errors[] = 'Please enter a valid website address.';
            } else {
                $website = $websiteClean;
            }

            if (!ee_valid_email($email)) $errors[] = 'Please enter a valid employer email address.';
            if (!ee_valid_phone($phone)) $errors[] = 'Please enter a valid phone number (digits, spaces, + ( ) - . only).';

            if (!isset(EE_EMPLOYER_STATUSES[$status])) {
                $errors[] = 'Please choose a relationship status.';
            }

            if ($errors) {
                rc_flash('danger', implode(' ', $errors));
            } elseif ($id > 0) {
                ee_exec(
                    $conn,
                    'UPDATE recruiter_employers
                     SET name = ?, industry = ?, website = ?, email = ?, phone = ?, location = ?, status = ?, notes = ?
                     WHERE id = ?',
                    'ssssssssi',
                    [$name, $industry, $website, $email, $phone, $location, $status, $notes, $id]
                );

                rc_activity(
                    $conn, $recruiterId, 'employer_updated',
                    'Updated employer "' . $name . '"',
                    'employer', $id
                );

                rc_flash('success', 'Employer updated.');
            } else {
                $res = ee_exec(
                    $conn,
                    'INSERT INTO recruiter_employers
                        (created_by, name, industry, website, email, phone, location, status, notes)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    'issssssss',
                    [$recruiterId, $name, $industry, $website, $email, $phone, $location, $status, $notes]
                );

                rc_activity(
                    $conn, $recruiterId, 'employer_created',
                    'Added employer "' . $name . '"',
                    'employer', $res['id']
                );

                $focusPost = $res['id'];
                $retTab    = 'employers';
                rc_flash('success', 'Employer added. You can now add contacts and requirements.');
            }
        }

        /* -------------------- Save employer contact -------------------- */
        elseif ($postAction === 'save_contact') {

            $employerId = (int)($_POST['employer_id'] ?? 0);
            $contactId  = (int)($_POST['contact_id'] ?? 0);
            $fullName   = trim((string)($_POST['full_name'] ?? ''));
            $jobTitle   = trim((string)($_POST['job_title'] ?? ''));
            $email      = trim((string)($_POST['email'] ?? ''));
            $phone      = trim((string)($_POST['phone'] ?? ''));
            $isPrimary  = !empty($_POST['is_primary']) ? 1 : 0;

            $errors   = [];
            $employer = ee_get_employer($conn, $employerId);

            if (!$employer) {
                $errors[] = 'Please choose a valid employer.';
            }

            if ($employer && $contactId > 0) {
                $found = ee_fetch_all(
                    $conn,
                    'SELECT id FROM recruiter_employer_contacts WHERE id = ? AND employer_id = ? AND is_active = 1 LIMIT 1',
                    'ii',
                    [$contactId, $employerId]
                );

                if (!$found) {
                    $errors[] = 'That contact was not found for this employer.';
                }
            }

            if (mb_strlen($fullName) < 2)   $errors[] = 'Please enter the contact name (at least 2 characters).';
            if (mb_strlen($fullName) > 120) $errors[] = 'The contact name is too long (120 characters max).';
            if (mb_strlen($jobTitle) > 120) $errors[] = 'The job title is too long (120 characters max).';
            if (!ee_valid_email($email))    $errors[] = 'Please enter a valid contact email address.';
            if (!ee_valid_phone($phone))    $errors[] = 'Please enter a valid phone number (digits, spaces, + ( ) - . only).';

            if ($email === '' && $phone === '') {
                $errors[] = 'Add an email address or a phone number for this contact.';
            }

            if ($errors) {
                rc_flash('danger', implode(' ', $errors));
            } else {
                $conn->begin_transaction();

                try {
                    // The first active contact of an employer is always the primary one.
                    $activeRows = ee_fetch_all(
                        $conn,
                        'SELECT COUNT(*) AS c FROM recruiter_employer_contacts
                         WHERE employer_id = ? AND is_active = 1 AND id <> ?',
                        'ii',
                        [$employerId, $contactId]
                    );

                    if ((int)($activeRows[0]['c'] ?? 0) === 0) {
                        $isPrimary = 1;
                    }

                    if ($isPrimary === 1) {
                        ee_exec(
                            $conn,
                            'UPDATE recruiter_employer_contacts SET is_primary = 0 WHERE employer_id = ?',
                            'i',
                            [$employerId]
                        );
                    }

                    if ($contactId > 0) {
                        ee_exec(
                            $conn,
                            'UPDATE recruiter_employer_contacts
                             SET full_name = ?, job_title = ?, email = ?, phone = ?, is_primary = ?
                             WHERE id = ? AND employer_id = ?',
                            'ssssiii',
                            [$fullName, $jobTitle, $email, $phone, $isPrimary, $contactId, $employerId]
                        );
                        $savedId = $contactId;
                    } else {
                        $res = ee_exec(
                            $conn,
                            'INSERT INTO recruiter_employer_contacts
                                (employer_id, full_name, job_title, email, phone, is_primary)
                             VALUES (?, ?, ?, ?, ?, ?)',
                            'issssi',
                            [$employerId, $fullName, $jobTitle, $email, $phone, $isPrimary]
                        );
                        $savedId = $res['id'];
                    }

                    $conn->commit();
                } catch (Throwable $t) {
                    $conn->rollback();
                    throw $t;
                }

                rc_activity(
                    $conn, $recruiterId, 'employer_contact_saved',
                    ($contactId > 0 ? 'Updated' : 'Added') . ' contact "' . $fullName . '" at ' . (string)$employer['name'],
                    'employer_contact', $savedId
                );

                $focusPost = $employerId;
                rc_flash('success', $contactId > 0 ? 'Contact updated.' : 'Contact added.');
            }
        }

        /* -------------------- Remove employer contact -------------------- */
        elseif ($postAction === 'remove_contact') {

            $contactId = (int)($_POST['contact_id'] ?? 0);

            $found = $contactId > 0 ? ee_fetch_all(
                $conn,
                'SELECT id, employer_id, full_name, is_primary FROM recruiter_employer_contacts
                 WHERE id = ? AND is_active = 1 LIMIT 1',
                'i',
                [$contactId]
            ) : [];

            if (!$found) {
                rc_flash('danger', 'That contact was not found or was already removed.');
            } else {
                $employerId = (int)$found[0]['employer_id'];

                $conn->begin_transaction();

                try {
                    ee_exec(
                        $conn,
                        'UPDATE recruiter_employer_contacts SET is_active = 0, is_primary = 0 WHERE id = ?',
                        'i',
                        [$contactId]
                    );

                    if ((int)$found[0]['is_primary'] === 1) {
                        ee_exec(
                            $conn,
                            'UPDATE recruiter_employer_contacts SET is_primary = 1
                             WHERE employer_id = ? AND is_active = 1
                             ORDER BY id ASC LIMIT 1',
                            'i',
                            [$employerId]
                        );
                    }

                    $conn->commit();
                } catch (Throwable $t) {
                    $conn->rollback();
                    throw $t;
                }

                rc_activity(
                    $conn, $recruiterId, 'employer_contact_removed',
                    'Removed contact "' . (string)$found[0]['full_name'] . '"',
                    'employer_contact', $contactId
                );

                $focusPost = $employerId;
                rc_flash('success', 'Contact removed. Past communication records are kept.');
            }
        }

        /* -------------------- Save vacancy requirement (add / edit) -------------------- */
        elseif ($postAction === 'save_requirement') {

            $id            = (int)($_POST['requirement_id'] ?? 0);
            $title         = trim((string)($_POST['title'] ?? ''));
            $headcount     = (int)($_POST['headcount'] ?? 0);
            $empType       = (string)($_POST['employment_type'] ?? '');
            $expLevel      = (string)($_POST['experience_level'] ?? '');
            $location      = trim((string)($_POST['location'] ?? ''));
            $salary        = trim((string)($_POST['salary_range'] ?? ''));
            $skills        = trim((string)($_POST['skills'] ?? ''));
            $details       = trim((string)($_POST['details'] ?? ''));
            $targetRaw     = trim((string)($_POST['target_date'] ?? ''));
            $priority      = (string)($_POST['priority'] ?? '');
            $opportunityId = (int)($_POST['opportunity_id'] ?? 0);
            $targetDate    = null;

            $errors   = [];
            $existing = null;
            $employer = null;

            if ($id > 0) {
                $existing = ee_get_requirement($conn, $id);

                if (!$existing) {
                    $errors[] = 'That requirement no longer exists.';
                } else {
                    $employer = ee_get_employer($conn, (int)$existing['employer_id']);

                    if (!$employer) {
                        $errors[] = 'The employer for this requirement no longer exists.';
                    }
                }
            } else {
                $employer = ee_get_employer($conn, (int)($_POST['employer_id'] ?? 0));

                if (!$employer) {
                    $errors[] = 'Please choose a valid employer.';
                }
            }

            if (mb_strlen($title) < 3)   $errors[] = 'Please enter a role title (at least 3 characters).';
            if (mb_strlen($title) > 160) $errors[] = 'The role title is too long (160 characters max).';

            if ($headcount < 1 || $headcount > 500) {
                $errors[] = 'Positions to fill must be between 1 and 500.';
            } elseif ($existing && $headcount < (int)$existing['filled_count']) {
                $errors[] = 'Positions to fill cannot be lower than the ' . (int)$existing['filled_count'] . ' already filled.';
            }

            if (!isset(EE_EMPLOYMENT_TYPES[$empType]))   $errors[] = 'Please choose an employment type.';
            if (!isset(EE_EXPERIENCE_LEVELS[$expLevel])) $errors[] = 'Please choose an experience level.';
            if (!isset(EE_PRIORITIES[$priority]))        $errors[] = 'Please choose a priority.';

            if (mb_strlen($location) > 120) $errors[] = 'The location is too long (120 characters max).';
            if (mb_strlen($salary) > 80)    $errors[] = 'The salary range is too long (80 characters max).';
            if (mb_strlen($skills) > 3000)  $errors[] = 'The required skills are too long (3000 characters max).';
            if (mb_strlen($details) > 5000) $errors[] = 'The additional details are too long (5000 characters max).';

            if ($targetRaw !== '') {
                $targetDate = ee_parse_date($targetRaw);

                if ($targetDate === null) {
                    $errors[] = 'Please enter a valid target date.';
                } elseif ($targetDate < $today && (!$existing || (string)$existing['target_date'] !== $targetDate)) {
                    $errors[] = 'The target date cannot be in the past.';
                }
            }

            $oppValue = null;

            if ($opportunityId > 0 && $hasOpps) {
                $oppFound = ee_fetch_all($conn, 'SELECT id FROM opportunities WHERE id = ? LIMIT 1', 'i', [$opportunityId]);

                if (!$oppFound) {
                    $errors[] = 'The linked vacancy could not be found.';
                } else {
                    $oppValue = $opportunityId;
                }
            }

            if ($errors) {
                rc_flash('danger', implode(' ', $errors));
            } else {
                $employerId = (int)$employer['id'];

                $conn->begin_transaction();

                try {
                    if ($id > 0) {
                        ee_exec(
                            $conn,
                            'UPDATE recruiter_employer_requirements
                             SET title = ?, headcount = ?, employment_type = ?, experience_level = ?,
                                 location = ?, salary_range = ?, skills = ?, details = ?,
                                 target_date = ?, priority = ?, opportunity_id = ?
                             WHERE id = ?',
                            'sissssssssii',
                            [$title, $headcount, $empType, $expLevel, $location, $salary, $skills, $details,
                             $targetDate, $priority, $oppValue, $id]
                        );

                        $savedId = $id;
                        $logFrom = (string)$existing['status'];
                        $logTo   = (string)$existing['status'];
                        $logNote = 'Requirement details updated';
                    } else {
                        $res = ee_exec(
                            $conn,
                            'INSERT INTO recruiter_employer_requirements
                                (employer_id, opportunity_id, created_by, title, headcount, employment_type,
                                 experience_level, location, salary_range, skills, details, target_date, priority)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                            'iiisissssssss',
                            [$employerId, $oppValue, $recruiterId, $title, $headcount, $empType,
                             $expLevel, $location, $salary, $skills, $details, $targetDate, $priority]
                        );

                        $savedId = $res['id'];
                        $logFrom = null;
                        $logTo   = 'briefing';
                        $logNote = 'Requirement captured';
                    }

                    ee_exec(
                        $conn,
                        'INSERT INTO recruiter_employer_requirement_history
                            (requirement_id, recruiter_id, from_status, to_status, note)
                         VALUES (?, ?, ?, ?, ?)',
                        'iisss',
                        [$savedId, $recruiterId, $logFrom, $logTo, $logNote]
                    );

                    $conn->commit();
                } catch (Throwable $t) {
                    $conn->rollback();
                    throw $t;
                }

                rc_activity(
                    $conn, $recruiterId,
                    $id > 0 ? 'employer_requirement_updated' : 'employer_requirement_created',
                    ($id > 0 ? 'Updated' : 'Captured') . ' requirement "' . $title . '" for ' . (string)$employer['name'],
                    'employer_requirement', $savedId
                );

                rc_flash('success', $id > 0 ? 'Requirement updated.' : 'Requirement captured.');
            }
        }

        /* -------------------- Update requirement status / progress -------------------- */
        elseif ($postAction === 'update_requirement_status') {

            $id          = (int)($_POST['requirement_id'] ?? 0);
            $newStatus   = (string)($_POST['status'] ?? '');
            $filledCount = (int)($_POST['filled_count'] ?? 0);
            $note        = trim((string)($_POST['note'] ?? ''));

            $req    = ee_get_requirement($conn, $id);
            $errors = [];

            if (!$req) {
                $errors[] = 'That requirement no longer exists.';
            } else {
                if (!isset(EE_REQ_STATUSES[$newStatus])) {
                    $errors[] = 'Please choose a status.';
                }

                if (mb_strlen($note) > 255) {
                    $errors[] = 'The note is too long (255 characters max).';
                }

                if ($newStatus === 'filled') {
                    $filledCount = (int)$req['headcount'];
                } elseif ($filledCount < 0 || $filledCount > (int)$req['headcount']) {
                    $errors[] = 'Positions filled must be between 0 and ' . (int)$req['headcount'] . '.';
                }

                if (in_array($newStatus, ['cancelled', 'on_hold'], true) && $note === '') {
                    $errors[] = 'Please add a reason when cancelling a requirement or putting it on hold.';
                }

                if (
                    $errors === [] &&
                    $newStatus === (string)$req['status'] &&
                    $filledCount === (int)$req['filled_count'] &&
                    $note === ''
                ) {
                    $errors[] = 'Nothing to update. Change the status or progress, or add a note.';
                }
            }

            if ($errors) {
                rc_flash('danger', implode(' ', $errors));
            } else {
                $oldStatus     = (string)$req['status'];
                $statusChanged = $newStatus !== $oldStatus;

                $conn->begin_transaction();

                try {
                    if ($statusChanged) {
                        ee_exec(
                            $conn,
                            'UPDATE recruiter_employer_requirements
                             SET status = ?, filled_count = ?, status_changed_at = ?
                             WHERE id = ?',
                            'sisi',
                            [$newStatus, $filledCount, $now, $id]
                        );
                    } else {
                        ee_exec(
                            $conn,
                            'UPDATE recruiter_employer_requirements SET filled_count = ? WHERE id = ?',
                            'ii',
                            [$filledCount, $id]
                        );
                    }

                    if ($note === '') {
                        $note = $statusChanged ? 'Status changed' : 'Positions filled updated to ' . $filledCount;
                    }

                    ee_exec(
                        $conn,
                        'INSERT INTO recruiter_employer_requirement_history
                            (requirement_id, recruiter_id, from_status, to_status, note)
                         VALUES (?, ?, ?, ?, ?)',
                        'iisss',
                        [$id, $recruiterId, $oldStatus, $newStatus, $note]
                    );

                    $conn->commit();
                } catch (Throwable $t) {
                    $conn->rollback();
                    throw $t;
                }

                rc_activity(
                    $conn, $recruiterId, 'employer_requirement_status_changed',
                    'Requirement "' . (string)$req['title'] . '": ' . EE_REQ_STATUSES[$oldStatus] . ' → ' . EE_REQ_STATUSES[$newStatus],
                    'employer_requirement', $id
                );

                rc_flash('success', 'Requirement progress saved.');
            }
        }

        /* -------------------- Log an employer interaction -------------------- */
        elseif ($postAction === 'log') {

            $employerId    = (int)($_POST['employer_id'] ?? 0);
            $contactId     = (int)($_POST['contact_id'] ?? 0);
            $requirementId = (int)($_POST['requirement_id'] ?? 0);
            $stage         = (string)($_POST['stage'] ?? '');
            $channel       = (string)($_POST['channel'] ?? '');
            $direction     = (string)($_POST['direction'] ?? '');
            $outcome       = (string)($_POST['outcome'] ?? '');
            $subject       = trim((string)($_POST['subject'] ?? ''));
            $summary       = trim((string)($_POST['summary'] ?? ''));
            $occurredAt    = ee_parse_datetime((string)($_POST['occurred_at'] ?? ''));
            $followRaw     = trim((string)($_POST['follow_up_at'] ?? ''));
            $followNote    = trim((string)($_POST['follow_up_note'] ?? ''));
            $resolveOld    = !empty($_POST['resolve_pending']);
            $followAt      = null;

            $errors   = [];
            $employer = ee_get_employer($conn, $employerId);

            if (!$employer) {
                $errors[] = 'Please choose a valid employer.';
            }

            if ($employer && $contactId > 0) {
                $found = ee_fetch_all(
                    $conn,
                    'SELECT id FROM recruiter_employer_contacts WHERE id = ? AND employer_id = ? LIMIT 1',
                    'ii',
                    [$contactId, $employerId]
                );

                if (!$found) {
                    $errors[] = 'The selected contact does not belong to this employer.';
                }
            }

            if ($employer && $requirementId > 0) {
                $found = ee_fetch_all(
                    $conn,
                    'SELECT id FROM recruiter_employer_requirements WHERE id = ? AND employer_id = ? LIMIT 1',
                    'ii',
                    [$requirementId, $employerId]
                );

                if (!$found) {
                    $errors[] = 'The selected requirement does not belong to this employer.';
                }
            }

            if (!isset(EE_STAGES[$stage]))         $errors[] = 'Please choose the recruitment stage.';
            if (!isset(EE_CHANNELS[$channel]))     $errors[] = 'Please choose a communication channel.';
            if (!isset(EE_DIRECTIONS[$direction])) $errors[] = 'Please choose who initiated the contact.';
            if (!isset(EE_OUTCOMES[$outcome]))     $errors[] = 'Please choose an outcome.';

            if ($occurredAt === null) {
                $errors[] = 'Please enter a valid date and time for the interaction.';
            } elseif ($occurredAt > $now) {
                $errors[] = 'The interaction date cannot be in the future.';
            }

            if ($summary === '')              $errors[] = 'Please add a summary of the conversation.';
            if (mb_strlen($summary) > 5000)   $errors[] = 'The summary is too long (5000 characters max).';
            if (mb_strlen($subject) > 160)    $errors[] = 'The subject is too long (160 characters max).';
            if (mb_strlen($followNote) > 255) $errors[] = 'The follow-up note is too long (255 characters max).';

            if ($followRaw !== '') {
                $followAt = ee_parse_datetime($followRaw);

                if ($followAt === null) {
                    $errors[] = 'Please enter a valid follow-up date and time.';
                } elseif ($followAt <= $now) {
                    $errors[] = 'The follow-up must be scheduled in the future.';
                }
            } elseif ($followNote !== '') {
                $errors[] = 'Add a follow-up date or clear the follow-up note.';
            }

            if ($errors) {
                rc_flash('danger', implode(' ', $errors));
            } else {
                $followStatus = $followAt !== null ? 'pending' : 'none';
                $followNote   = $followAt !== null ? $followNote : '';
                $contactValue = $contactId > 0 ? $contactId : null;
                $reqValue     = $requirementId > 0 ? $requirementId : null;

                $conn->begin_transaction();

                try {
                    $res = ee_exec(
                        $conn,
                        'INSERT INTO recruiter_employer_communications
                            (recruiter_id, employer_id, contact_id, requirement_id, stage, channel, direction,
                             subject, summary, outcome, occurred_at, follow_up_at, follow_up_note, follow_up_status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                        'iiiissssssssss',
                        [$recruiterId, $employerId, $contactValue, $reqValue, $stage, $channel, $direction,
                         $subject, $summary, $outcome, $occurredAt, $followAt, $followNote, $followStatus]
                    );

                    $newId = $res['id'];

                    if ($resolveOld) {
                        ee_exec(
                            $conn,
                            "UPDATE recruiter_employer_communications
                             SET follow_up_status = 'completed',
                                 follow_up_closed_at = ?,
                                 follow_up_close_note = ?
                             WHERE recruiter_id = ?
                               AND employer_id = ?
                               AND follow_up_status = 'pending'
                               AND id <> ?",
                            'ssiii',
                            [$now, 'Closed by interaction #' . $newId, $recruiterId, $employerId, $newId]
                        );
                    }

                    $conn->commit();
                } catch (Throwable $t) {
                    $conn->rollback();
                    throw $t;
                }

                rc_activity(
                    $conn, $recruiterId, 'employer_communication_logged',
                    'Logged a ' . strtolower(EE_CHANNELS[$channel]) . ' interaction with ' . (string)$employer['name'],
                    'employer_communication', $newId
                );

                $msg = 'Interaction logged.';

                if ($followAt !== null) {
                    $msg .= ' Follow-up scheduled for ' . ee_fmt($followAt) . '.';
                }

                rc_flash('success', $msg);
            }
        }

        /* -------------------- Complete / cancel a follow-up -------------------- */
        elseif ($postAction === 'complete_follow_up' || $postAction === 'cancel_follow_up') {

            $id       = (int)($_POST['follow_up_id'] ?? 0);
            $note     = trim((string)($_POST['close_note'] ?? ''));
            $complete = $postAction === 'complete_follow_up';

            $owned = $id > 0 ? ee_fetch_all(
                $conn,
                "SELECT id, employer_id FROM recruiter_employer_communications
                 WHERE id = ? AND recruiter_id = ? AND follow_up_status = 'pending' LIMIT 1",
                'ii',
                [$id, $recruiterId]
            ) : [];

            if (!$owned) {
                rc_flash('danger', 'That follow-up was not found, is not yours, or is already closed.');
            } elseif (mb_strlen($note) > 255) {
                rc_flash('danger', 'The note is too long (255 characters max).');
            } else {
                $newStatus = $complete ? 'completed' : 'cancelled';

                ee_exec(
                    $conn,
                    "UPDATE recruiter_employer_communications
                     SET follow_up_status = ?, follow_up_closed_at = ?, follow_up_close_note = ?
                     WHERE id = ? AND recruiter_id = ? AND follow_up_status = 'pending'",
                    'sssii',
                    [$newStatus, $now, $note, $id, $recruiterId]
                );

                rc_activity(
                    $conn, $recruiterId,
                    $complete ? 'employer_follow_up_completed' : 'employer_follow_up_cancelled',
                    ($complete ? 'Completed' : 'Cancelled') . ' follow-up for employer #' . (int)$owned[0]['employer_id'],
                    'employer_communication', $id
                );

                rc_flash('success', $complete ? 'Follow-up marked as completed.' : 'Follow-up cancelled.');
            }
        }

        /* -------------------- Reschedule a follow-up -------------------- */
        elseif ($postAction === 'reschedule_follow_up') {

            $id   = (int)($_POST['follow_up_id'] ?? 0);
            $when = ee_parse_datetime((string)($_POST['follow_up_at'] ?? ''));
            $note = trim((string)($_POST['follow_up_note'] ?? ''));

            $owned = $id > 0 ? ee_fetch_all(
                $conn,
                "SELECT id, employer_id FROM recruiter_employer_communications
                 WHERE id = ? AND recruiter_id = ? AND follow_up_status = 'pending' LIMIT 1",
                'ii',
                [$id, $recruiterId]
            ) : [];

            if (!$owned) {
                rc_flash('danger', 'That follow-up was not found, is not yours, or is already closed.');
            } elseif ($when === null) {
                rc_flash('danger', 'Please enter a valid follow-up date and time.');
            } elseif ($when <= $now) {
                rc_flash('danger', 'The follow-up must be scheduled in the future.');
            } elseif (mb_strlen($note) > 255) {
                rc_flash('danger', 'The follow-up note is too long (255 characters max).');
            } else {
                ee_exec(
                    $conn,
                    "UPDATE recruiter_employer_communications
                     SET follow_up_at = ?, follow_up_note = ?
                     WHERE id = ? AND recruiter_id = ? AND follow_up_status = 'pending'",
                    'ssii',
                    [$when, $note, $id, $recruiterId]
                );

                rc_activity(
                    $conn, $recruiterId, 'employer_follow_up_rescheduled',
                    'Rescheduled follow-up for employer #' . (int)$owned[0]['employer_id'] . ' to ' . $when,
                    'employer_communication', $id
                );

                rc_flash('success', 'Follow-up rescheduled to ' . ee_fmt($when) . '.');
            }
        }

        else {
            rc_flash('danger', 'Unknown action.');
        }

    } catch (Throwable $t) {
        error_log('employer_engagement.php: ' . $t->getMessage());
        rc_flash('danger', 'Something went wrong while saving. Please try again.');
    }

    $redirectParams = [];

    if ($retTab !== 'employers') {
        $redirectParams['tab'] = $retTab;
    }

    if ($focusPost > 0) {
        $redirectParams['employer_id'] = $focusPost;
    }

    header('Location: ' . url('recruiter/employer_engagement.php' . ($redirectParams ? '?' . http_build_query($redirectParams) : '')));
    exit;
}

/* ==================================================================
 | Read state: filters, employer focus, lists, stats
 * ==================================================================*/

$loadError   = null;
$focusNotice = '';

$tab     = (string)($_GET['tab'] ?? 'employers');
$focusId = (int)($_GET['employer_id'] ?? 0);
$focus   = null;

$q            = trim((string)($_GET['q'] ?? ''));
$fEmpStatus   = (string)($_GET['es'] ?? '');
$fReqStatus   = (string)($_GET['rs'] ?? 'open');
$fPriority    = (string)($_GET['rp'] ?? '');
$fChannel     = (string)($_GET['ch'] ?? '');
$fStage       = (string)($_GET['st'] ?? '');
$fOutcome     = (string)($_GET['oc'] ?? '');
$fFollow      = (string)($_GET['fu'] ?? '');
$scope        = (string)($_GET['scope'] ?? 'mine');
$page         = max(1, (int)($_GET['page'] ?? 1));
$staleDays    = (int)($_GET['stale'] ?? 14);

if (!in_array($tab, EE_TABS, true))                                              $tab        = 'employers';
if (!isset(EE_EMPLOYER_STATUSES[$fEmpStatus]))                                   $fEmpStatus = '';
if ($fReqStatus !== 'all' && $fReqStatus !== 'open' && !isset(EE_REQ_STATUSES[$fReqStatus])) $fReqStatus = 'open';
if (!isset(EE_PRIORITIES[$fPriority]))                                           $fPriority  = '';
if (!isset(EE_CHANNELS[$fChannel]))                                              $fChannel   = '';
if (!isset(EE_STAGES[$fStage]))                                                  $fStage     = '';
if (!isset(EE_OUTCOMES[$fOutcome]))                                              $fOutcome   = '';
if (!isset(EE_FOLLOW_STATUSES[$fFollow]))                                        $fFollow    = '';
if ($scope !== 'all')                                                            $scope      = 'mine';
if (!in_array($staleDays, EE_STALE_OPTIONS, true))                               $staleDays  = 14;

$employerOptions = [];
$allContacts     = [];
$allReqOptions   = [];
$oppOptions      = [];
$contacts        = [];

$employers      = [];
$needs          = [];
$needsTotal     = 0;
$requirements   = [];
$reqHistory     = [];
$queue          = [];
$history        = [];

$totalRows  = 0;
$totalPages = 1;

$stats = [
    'clients'        => 0,
    'employers'      => 0,
    'open_reqs'      => 0,
    'open_positions' => 0,
    'past_target'    => 0,
    'overdue'        => 0,
    'today'          => 0,
    'upcoming'       => 0,
    'logged'         => 0,
];

if ($schemaReady) {
    try {

        $employerOptions = ee_fetch_all(
            $conn,
            'SELECT id, name, status FROM recruiter_employers ORDER BY name ASC LIMIT 2000'
        );

        if ($focusId > 0) {
            $focus = ee_get_employer($conn, $focusId);

            if (!$focus) {
                $focusNotice = 'That employer could not be found.';
                $focusId     = 0;
            }
        }

        $allContacts = ee_fetch_all(
            $conn,
            'SELECT id, employer_id, full_name, job_title, is_primary
             FROM recruiter_employer_contacts
             WHERE is_active = 1
             ORDER BY is_primary DESC, full_name ASC
             LIMIT 5000'
        );

        $allReqOptions = ee_fetch_all(
            $conn,
            'SELECT id, employer_id, title, status
             FROM recruiter_employer_requirements
             ORDER BY id DESC
             LIMIT 5000'
        );

        if ($hasOpps) {
            $oppOptions = ee_fetch_all(
                $conn,
                'SELECT id, title, status FROM opportunities ORDER BY id DESC LIMIT 500'
            );
        }

        if ($focus) {
            $contacts = ee_fetch_all(
                $conn,
                'SELECT id, employer_id, full_name, job_title, email, phone, is_primary
                 FROM recruiter_employer_contacts
                 WHERE employer_id = ? AND is_active = 1
                 ORDER BY is_primary DESC, full_name ASC',
                'i',
                [$focusId]
            );
        }

        /* ---------------------------- Stats ---------------------------- */

        $fwSql    = $focusId > 0 ? ' AND employer_id = ?' : '';
        $fwTypes  = $focusId > 0 ? 'i' : '';
        $fwParams = $focusId > 0 ? [$focusId] : [];

        $empRows = ee_fetch_all(
            $conn,
            "SELECT COUNT(*) AS total, SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) AS clients
             FROM recruiter_employers"
        );
        $stats['employers'] = (int)($empRows[0]['total'] ?? 0);
        $stats['clients']   = (int)($empRows[0]['clients'] ?? 0);

        $reqStatRows = ee_fetch_all(
            $conn,
            'SELECT COUNT(*) AS open_reqs,
                    COALESCE(SUM(GREATEST(headcount - filled_count, 0)), 0) AS open_positions,
                    SUM(CASE WHEN target_date IS NOT NULL AND target_date < ? THEN 1 ELSE 0 END) AS past_target
             FROM recruiter_employer_requirements
             WHERE status IN (' . ee_in_list(EE_REQ_OPEN) . ')' . $fwSql,
            's' . $fwTypes,
            array_merge([$today], $fwParams)
        );
        $stats['open_reqs']      = (int)($reqStatRows[0]['open_reqs'] ?? 0);
        $stats['open_positions'] = (int)($reqStatRows[0]['open_positions'] ?? 0);
        $stats['past_target']    = (int)($reqStatRows[0]['past_target'] ?? 0);

        $fuRows = ee_fetch_all(
            $conn,
            "SELECT
                SUM(CASE WHEN follow_up_at < ? THEN 1 ELSE 0 END) AS overdue,
                SUM(CASE WHEN follow_up_at >= ? AND follow_up_at < ? THEN 1 ELSE 0 END) AS today_cnt,
                SUM(CASE WHEN follow_up_at >= ? THEN 1 ELSE 0 END) AS upcoming
             FROM recruiter_employer_communications
             WHERE recruiter_id = ? AND follow_up_status = 'pending'" . $fwSql,
            'ssssi' . $fwTypes,
            array_merge([$now, $now, $tomorrow, $tomorrow, $recruiterId], $fwParams)
        );
        $stats['overdue']  = (int)($fuRows[0]['overdue'] ?? 0);
        $stats['today']    = (int)($fuRows[0]['today_cnt'] ?? 0);
        $stats['upcoming'] = (int)($fuRows[0]['upcoming'] ?? 0);

        $loggedRows = ee_fetch_all(
            $conn,
            'SELECT COUNT(*) AS c FROM recruiter_employer_communications
             WHERE recruiter_id = ? AND occurred_at >= ?' . $fwSql,
            'is' . $fwTypes,
            array_merge([$recruiterId, $thirtyAgo], $fwParams)
        );
        $stats['logged'] = (int)($loggedRows[0]['c'] ?? 0);

        /* ---------------------------- Employers tab ---------------------------- */

        if ($tab === 'employers' && !$focus) {

            $where  = ['1=1'];
            $types  = '';
            $params = [];

            if ($q !== '') {
                $like    = ee_like($q);
                $where[] = '(e.name LIKE ? OR e.industry LIKE ? OR e.email LIKE ? OR e.location LIKE ?)';
                $types  .= 'ssss';
                array_push($params, $like, $like, $like, $like);
            }

            if ($fEmpStatus !== '') {
                $where[] = 'e.status = ?';
                $types  .= 's';
                $params[] = $fEmpStatus;
            }

            $whereSql = implode(' AND ', $where);

            $countRows = ee_fetch_all(
                $conn,
                'SELECT COUNT(*) AS c FROM recruiter_employers e WHERE ' . $whereSql,
                $types,
                $params
            );

            $totalRows  = (int)($countRows[0]['c'] ?? 0);
            $totalPages = max(1, (int)ceil($totalRows / EE_PER_PAGE));
            $page       = min($page, $totalPages);
            $offset     = ($page - 1) * EE_PER_PAGE;

            $employers = ee_fetch_all(
                $conn,
                'SELECT e.*,
                        (SELECT COUNT(*) FROM recruiter_employer_requirements r
                          WHERE r.employer_id = e.id AND r.status IN (' . ee_in_list(EE_REQ_OPEN) . ')) AS open_reqs,
                        (SELECT MAX(c.occurred_at) FROM recruiter_employer_communications c
                          WHERE c.employer_id = e.id) AS last_contact,
                        (SELECT ct.full_name FROM recruiter_employer_contacts ct
                          WHERE ct.employer_id = e.id AND ct.is_active = 1
                          ORDER BY ct.is_primary DESC, ct.id ASC LIMIT 1) AS primary_contact
                 FROM recruiter_employers e
                 WHERE ' . $whereSql . '
                 ORDER BY e.name ASC
                 LIMIT ' . (int)EE_PER_PAGE . ' OFFSET ' . (int)$offset,
                $types,
                $params
            );

            // Active clients with open requirements, nothing scheduled and no recent contact.
            $cutoff = date('Y-m-d H:i:s', strtotime('-' . $staleDays . ' days'));

            $needsInner = "SELECT e.id, e.name,
                                  (SELECT COUNT(*) FROM recruiter_employer_requirements r
                                    WHERE r.employer_id = e.id AND r.status IN (" . ee_in_list(EE_REQ_OPEN) . ")) AS open_reqs,
                                  (SELECT MAX(c.occurred_at) FROM recruiter_employer_communications c
                                    WHERE c.employer_id = e.id) AS last_contact
                           FROM recruiter_employers e
                           WHERE e.status = 'active'
                             AND EXISTS (SELECT 1 FROM recruiter_employer_requirements r2
                                          WHERE r2.employer_id = e.id AND r2.status IN (" . ee_in_list(EE_REQ_OPEN) . "))
                             AND NOT EXISTS (SELECT 1 FROM recruiter_employer_communications c2
                                              WHERE c2.employer_id = e.id AND c2.follow_up_status = 'pending')";

            $needsCount = ee_fetch_all(
                $conn,
                'SELECT COUNT(*) AS c FROM (' . $needsInner . ') t WHERE t.last_contact IS NULL OR t.last_contact < ?',
                's',
                [$cutoff]
            );
            $needsTotal = (int)($needsCount[0]['c'] ?? 0);

            $needs = ee_fetch_all(
                $conn,
                'SELECT t.* FROM (' . $needsInner . ') t
                 WHERE t.last_contact IS NULL OR t.last_contact < ?
                 ORDER BY (t.last_contact IS NULL) DESC, t.last_contact ASC
                 LIMIT ' . (int)EE_NEEDS_LIMIT,
                's',
                [$cutoff]
            );
        }

        /* ---------------------------- Requirements tab ---------------------------- */

        if ($tab === 'requirements') {

            $where  = ['1=1'];
            $types  = '';
            $params = [];

            if ($focusId > 0) {
                $where[]  = 'r.employer_id = ?';
                $types   .= 'i';
                $params[] = $focusId;
            }

            if ($q !== '') {
                $like    = ee_like($q);
                $where[] = '(r.title LIKE ? OR r.skills LIKE ? OR r.location LIKE ? OR e.name LIKE ?)';
                $types  .= 'ssss';
                array_push($params, $like, $like, $like, $like);
            }

            if ($fReqStatus === 'open') {
                $where[] = 'r.status IN (' . ee_in_list(EE_REQ_OPEN) . ')';
            } elseif ($fReqStatus !== 'all') {
                $where[]  = 'r.status = ?';
                $types   .= 's';
                $params[] = $fReqStatus;
            }

            if ($fPriority !== '') {
                $where[]  = 'r.priority = ?';
                $types   .= 's';
                $params[] = $fPriority;
            }

            $whereSql = implode(' AND ', $where);

            $countRows = ee_fetch_all(
                $conn,
                'SELECT COUNT(*) AS c
                 FROM recruiter_employer_requirements r
                 INNER JOIN recruiter_employers e ON e.id = r.employer_id
                 WHERE ' . $whereSql,
                $types,
                $params
            );

            $totalRows  = (int)($countRows[0]['c'] ?? 0);
            $totalPages = max(1, (int)ceil($totalRows / EE_PER_PAGE));
            $page       = min($page, $totalPages);
            $offset     = ($page - 1) * EE_PER_PAGE;

            $requirements = ee_fetch_all(
                $conn,
                'SELECT r.*, e.name AS employer_name,'
                . ($hasOpps ? ' o.title AS opp_title,' : ' NULL AS opp_title,')
                . ' u.first_name AS rec_first, u.last_name AS rec_last,
                    (SELECT MAX(c.occurred_at) FROM recruiter_employer_communications c
                      WHERE c.requirement_id = r.id) AS last_comm_at
                 FROM recruiter_employer_requirements r
                 INNER JOIN recruiter_employers e ON e.id = r.employer_id'
                . ($hasOpps ? ' LEFT JOIN opportunities o ON o.id = r.opportunity_id' : '')
                . ' LEFT JOIN users u ON u.id = r.created_by
                 WHERE ' . $whereSql . '
                 ORDER BY CASE WHEN r.status IN (' . ee_in_list(EE_REQ_CLOSED) . ') THEN 1 ELSE 0 END ASC,
                          FIELD(r.priority, \'urgent\', \'high\', \'normal\', \'low\') ASC,
                          (r.target_date IS NULL) ASC, r.target_date ASC, r.id DESC
                 LIMIT ' . (int)EE_PER_PAGE . ' OFFSET ' . (int)$offset,
                $types,
                $params
            );

            $reqIds = [];

            foreach ($requirements as $r) {
                $reqIds[] = (int)$r['id'];
            }

            if ($reqIds) {
                $hist = ee_fetch_all(
                    $conn,
                    'SELECT h.requirement_id, h.from_status, h.to_status, h.note, h.created_at,
                            u.first_name, u.last_name
                     FROM recruiter_employer_requirement_history h
                     LEFT JOIN users u ON u.id = h.recruiter_id
                     WHERE h.requirement_id IN (' . implode(',', $reqIds) . ')
                     ORDER BY h.id DESC'
                );

                foreach ($hist as $h) {
                    $reqHistory[(int)$h['requirement_id']][] = $h;
                }
            }
        }

        /* ---------------------------- Communications tab ---------------------------- */

        if ($tab === 'communications') {

            $queueWhere  = "c.recruiter_id = ? AND c.follow_up_status = 'pending'";
            $queueTypes  = 'i';
            $queueParams = [$recruiterId];

            if ($focusId > 0) {
                $queueWhere   .= ' AND c.employer_id = ?';
                $queueTypes   .= 'i';
                $queueParams[] = $focusId;
            }

            $queue = ee_fetch_all(
                $conn,
                'SELECT c.*, e.name AS employer_name, ct.full_name AS contact_name, r.title AS requirement_title
                 FROM recruiter_employer_communications c
                 INNER JOIN recruiter_employers e ON e.id = c.employer_id
                 LEFT JOIN recruiter_employer_contacts ct ON ct.id = c.contact_id
                 LEFT JOIN recruiter_employer_requirements r ON r.id = c.requirement_id
                 WHERE ' . $queueWhere . '
                 ORDER BY c.follow_up_at ASC
                 LIMIT 50',
                $queueTypes,
                $queueParams
            );

            $where  = ['1=1'];
            $types  = '';
            $params = [];

            if ($focusId > 0) {
                $where[]  = 'c.employer_id = ?';
                $types   .= 'i';
                $params[] = $focusId;
            } elseif ($scope === 'mine') {
                $where[]  = 'c.recruiter_id = ?';
                $types   .= 'i';
                $params[] = $recruiterId;
            }

            if ($q !== '') {
                $like    = ee_like($q);
                $where[] = '(c.subject LIKE ? OR c.summary LIKE ? OR e.name LIKE ?)';
                $types  .= 'sss';
                array_push($params, $like, $like, $like);
            }

            foreach ([['c.channel', $fChannel], ['c.stage', $fStage], ['c.outcome', $fOutcome], ['c.follow_up_status', $fFollow]] as $f) {
                if ($f[1] !== '') {
                    $where[]  = $f[0] . ' = ?';
                    $types   .= 's';
                    $params[] = $f[1];
                }
            }

            $whereSql = implode(' AND ', $where);

            $countRows = ee_fetch_all(
                $conn,
                'SELECT COUNT(*) AS c
                 FROM recruiter_employer_communications c
                 INNER JOIN recruiter_employers e ON e.id = c.employer_id
                 WHERE ' . $whereSql,
                $types,
                $params
            );

            $totalRows  = (int)($countRows[0]['c'] ?? 0);
            $totalPages = max(1, (int)ceil($totalRows / EE_PER_PAGE));
            $page       = min($page, $totalPages);
            $offset     = ($page - 1) * EE_PER_PAGE;

            $history = ee_fetch_all(
                $conn,
                'SELECT c.*, e.name AS employer_name, ct.full_name AS contact_name, r.title AS requirement_title,
                        u.first_name AS rec_first, u.last_name AS rec_last
                 FROM recruiter_employer_communications c
                 INNER JOIN recruiter_employers e ON e.id = c.employer_id
                 LEFT JOIN recruiter_employer_contacts ct ON ct.id = c.contact_id
                 LEFT JOIN recruiter_employer_requirements r ON r.id = c.requirement_id
                 LEFT JOIN users u ON u.id = c.recruiter_id
                 WHERE ' . $whereSql . '
                 ORDER BY c.occurred_at DESC, c.id DESC
                 LIMIT ' . (int)EE_PER_PAGE . ' OFFSET ' . (int)$offset,
                $types,
                $params
            );
        }

    } catch (Throwable $t) {
        error_log('employer_engagement.php: ' . $t->getMessage());
        $loadError = 'Some employer records could not be loaded: ' . $t->getMessage();
    }
}

$csrf       = rc_csrf();
$formAction = url('recruiter/employer_engagement.php');
$autoOpenLog = isset($_GET['log']) && $_GET['log'] === '1';

/** Query string for tab / filter / pagination links. */
$qs = static function (array $override = []) use ($tab, $focusId, $q, $fEmpStatus, $fReqStatus, $fPriority, $fChannel, $fStage, $fOutcome, $fFollow, $scope, $staleDays): string {
    $params = [
        'tab'         => $tab,
        'employer_id' => $focusId > 0 ? $focusId : '',
        'q'           => $q,
        'es'          => $fEmpStatus,
        'rs'          => $fReqStatus,
        'rp'          => $fPriority,
        'ch'          => $fChannel,
        'st'          => $fStage,
        'oc'          => $fOutcome,
        'fu'          => $fFollow,
        'scope'       => $scope === 'all' ? 'all' : '',
        'stale'       => $staleDays,
        'page'        => '',
    ];

    foreach ($override as $k => $v) {
        $params[$k] = $v;
    }

    if (($params['tab'] ?? '') === 'employers')  $params['tab']   = '';
    if (($params['rs'] ?? '') === 'open')        $params['rs']    = '';
    if ((int)($params['stale'] ?? 14) === 14)    $params['stale'] = '';

    $params = array_filter($params, static fn($v) => $v !== '' && $v !== null && $v !== 0);

    return $params ? '?' . http_build_query($params) : '';
};

$focusName = $focus ? (string)$focus['name'] : '';

// Where forms return to after saving.
$returnTab = $tab;

require __DIR__ . '/_layout_start.php';
?>

<style>
.ee-toolbar{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;margin-bottom:16px}
.ee-filters{display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;margin-bottom:16px}
.ee-filters .ee-field{margin:0;min-width:150px}
.ee-field{display:flex;flex-direction:column;gap:6px;margin-bottom:14px}
.ee-field label{font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;opacity:.75}
.ee-input,.ee-select,.ee-textarea{width:100%;box-sizing:border-box;padding:10px 12px;border-radius:10px;border:1px solid rgba(127,127,127,.35);background:transparent;color:inherit;font:inherit}
.ee-textarea{min-height:100px;resize:vertical}
.ee-input:focus,.ee-select:focus,.ee-textarea:focus{outline:2px solid #2454d8;outline-offset:1px}
.ee-hint{font-size:12px;opacity:.65}
.ee-row2{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.ee-row3{display:grid;grid-template-columns:1fr 1fr 1fr;gap:14px}
@media(max-width:700px){.ee-row2,.ee-row3{grid-template-columns:1fr}}
.ee-sep{margin:6px 0 16px;padding-top:14px;border-top:1px solid rgba(127,127,127,.18);font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;opacity:.75}
.ee-check{display:flex;gap:8px;align-items:flex-start;font-size:14px;margin-bottom:6px}
.ee-check input{margin-top:3px}

.ee-cell small{display:block;opacity:.65;margin-top:3px}
.ee-cell a{color:inherit}
.ee-channel{display:inline-flex;align-items:center;gap:7px;font-weight:600}
.ee-summary{margin-top:6px;line-height:1.5;word-break:break-word}
.ee-summary details summary{cursor:pointer}
.ee-summary details p{margin:6px 0 0}
.ee-actions{display:flex;flex-wrap:wrap;gap:6px}
.ee-actions form{margin:0}
.ee-tabs{display:flex;flex-wrap:wrap;align-items:center;gap:6px;margin-bottom:16px}
.ee-tabs span{font-size:13px;opacity:.7;margin-right:4px}
.ee-tab{padding:8px 15px;border-radius:999px;text-decoration:none;font-size:13px;font-weight:600;color:inherit;background:rgba(127,127,127,.10)}
.ee-tab.is-active{background:#2454d8;color:#fff}

.ee-pill{display:inline-block;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:700;background:rgba(127,127,127,.14)}
.ee-pill--danger{background:rgba(210,75,75,.16);color:#a02727}
.ee-pill--warn{background:rgba(230,162,24,.20);color:#8a5a00}
.ee-pill--ok{background:rgba(20,184,123,.16);color:#0b6b48}
.ee-pill--info{background:rgba(36,84,216,.14);color:#2454d8}
.ee-pill--muted{opacity:.8}
[data-theme="dark"] .ee-pill--danger{color:#fca5a5}
[data-theme="dark"] .ee-pill--warn{color:#fcd34d}
[data-theme="dark"] .ee-pill--ok{color:#6ee7b7}
[data-theme="dark"] .ee-pill--info{color:#93b4ff}

.ee-pager{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-top:16px;flex-wrap:wrap}
.ee-focus{display:flex;flex-wrap:wrap;gap:18px;align-items:flex-start;justify-content:space-between}
.ee-focus__meta{display:flex;flex-wrap:wrap;gap:14px;opacity:.85;font-size:14px;margin-top:8px}
.ee-focus__meta a{color:inherit}
.ee-notes{margin-top:12px;line-height:1.55;word-break:break-word;opacity:.9}
.ee-clamp{margin-top:6px;line-height:1.5;word-break:break-word;font-size:13px}
.ee-history{margin-top:8px;font-size:13px}
.ee-history summary{cursor:pointer;opacity:.8}
.ee-history ul{list-style:none;margin:8px 0 0;padding:0}
.ee-history li{padding:6px 0;border-top:1px solid rgba(127,127,127,.14)}
.ee-history li small{display:block;opacity:.65}

.ee-modal{position:fixed;inset:0;z-index:10000;display:none;align-items:center;justify-content:center;padding:24px}
.ee-modal.is-open{display:flex}
.ee-modal__backdrop{position:absolute;inset:0;background:rgba(15,23,42,.70);backdrop-filter:blur(5px)}
.ee-modal__dialog{position:relative;z-index:1;width:min(680px,100%);max-height:90vh;display:flex;flex-direction:column;overflow:hidden;border-radius:22px;background:#fff;color:#172b4d;box-shadow:0 25px 80px rgba(0,0,0,.28)}
.ee-modal__header{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;padding:22px 24px 16px;border-bottom:1px solid rgba(127,127,127,.16)}
.ee-modal__header h3{margin:4px 0 2px}
.ee-modal__header p{margin:0;opacity:.7}
.ee-modal__close{width:40px;height:40px;flex:0 0 40px;display:grid;place-items:center;border:0;border-radius:50%;cursor:pointer;background:rgba(15,23,42,.07);color:inherit}
.ee-modal__body{padding:18px 24px;overflow-y:auto}
.ee-modal__footer{display:flex;justify-content:flex-end;gap:10px;padding:14px 24px;border-top:1px solid rgba(127,127,127,.16)}
body.ee-modal-open{overflow:hidden}
html[data-theme="dark"] .ee-modal__dialog,body.dark-mode .ee-modal__dialog{background:#111827;color:#f8fafc}
html[data-theme="dark"] .ee-modal__close,body.dark-mode .ee-modal__close{background:rgba(255,255,255,.08);color:#f8fafc}
html[data-theme="dark"] .ee-select option,body.dark-mode .ee-select option{background:#111827;color:#f8fafc}
@media(max-width:768px){.ee-modal{padding:12px}.ee-modal__dialog{border-radius:16px}}
</style>

<!-- ================================================================
     HERO
================================================================ -->

<section class="rc-hero">
    <div>
        <span class="rc-eyebrow"><i class="fas fa-building"></i> Hiring organisations</span>
        <h2>Employer Engagement &amp; Vacancy Requirements</h2>
        <p>
            Manage your relationship with hiring organisations, capture and track what
            each employer needs, and keep a complete record of every conversation from
            the first briefing through to placement.
        </p>
        <div class="rc-hero__actions">
            <?php if ($schemaReady): ?>
                <button type="button" class="rc-btn rc-btn--light" data-ee-open="eeEmployerModal"
                        data-ee-payload="<?= e(ee_payload(['_title' => 'Add employer', '_submit' => 'Save employer'])) ?>">
                    <i class="fas fa-plus"></i> Add employer
                </button>
                <?php if ($employerOptions): ?>
                    <button type="button" class="rc-btn rc-btn--glass" data-ee-open="eeRequirementModal"
                            data-ee-payload="<?= e(ee_payload(['employer_id' => $focusId > 0 ? $focusId : '', '_title' => 'Capture requirement', '_submit' => 'Save requirement'])) ?>">
                        <i class="fas fa-clipboard-list"></i> Capture requirement
                    </button>
                    <button type="button" class="rc-btn rc-btn--glass" data-ee-open="eeLogModal"
                            data-ee-payload="<?= e(ee_payload(['employer_id' => $focusId > 0 ? $focusId : ''])) ?>">
                        <i class="fas fa-comments"></i> Log interaction
                    </button>
                <?php endif; ?>
            <?php endif; ?>
            <a class="rc-btn rc-btn--glass" href="<?= url('recruiter/vacancies.php') ?>">
                <i class="fas fa-briefcase"></i> Vacancies
            </a>
            <?php if ($focusId > 0): ?>
                <a class="rc-btn rc-btn--glass" href="<?= $formAction . $qs(['employer_id' => '', 'tab' => 'employers', 'q' => '', 'es' => '', 'rp' => '', 'ch' => '', 'st' => '', 'oc' => '', 'fu' => '', 'page' => '']) ?>">
                    <i class="fas fa-arrow-left"></i> All employers
                </a>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php if (!$schemaReady): ?>

    <div class="rc-card"><div class="rc-card__body">
        <div class="rc-empty">
            <i class="fas fa-database"></i>
            <strong>Employer engagement tables could not be created</strong>
            <span>
                Run <code>database/employer_engagement.sql</code> on your database, then reload this page.
                <?= $schemaError ? '(' . e($schemaError) . ')' : '' ?>
            </span>
        </div>
    </div></div>

<?php else: ?>

<?php if ($focusNotice !== ''): ?>
    <div class="rc-card rc-space"><div class="rc-card__body"><?= e($focusNotice) ?></div></div>
<?php endif; ?>

<?php if ($loadError !== null): ?>
    <div class="rc-card rc-space"><div class="rc-card__body"><?= e($loadError) ?></div></div>
<?php endif; ?>

<?php if ($focus): ?>
<?php
    $fStatus      = (string)$focus['status'];
    $focusPayload = [
        'id'       => (int)$focus['id'],
        'name'     => (string)$focus['name'],
        'industry' => (string)$focus['industry'],
        'website'  => (string)$focus['website'],
        'email'    => (string)$focus['email'],
        'phone'    => (string)$focus['phone'],
        'location' => (string)$focus['location'],
        'status'   => $fStatus,
        'notes'    => (string)($focus['notes'] ?? ''),
        '_title'   => 'Edit employer',
        '_submit'  => 'Save changes',
    ];
?>
<section class="rc-card rc-space">
    <div class="rc-card__body">
        <div class="ee-focus">
            <div>
                <span class="rc-eyebrow">Employer</span>
                <h3 style="margin:4px 0 0">
                    <?= e($focusName) ?>
                    <span class="ee-pill <?= e(EE_EMPLOYER_STATUS_CLASS[$fStatus] ?? 'ee-pill--muted') ?>" style="margin-left:8px;vertical-align:middle">
                        <?= e(EE_EMPLOYER_STATUSES[$fStatus] ?? rc_label($fStatus)) ?>
                    </span>
                </h3>
                <div class="ee-focus__meta">
                    <?php if ((string)$focus['industry'] !== ''): ?><span><i class="fas fa-industry"></i> <?= e((string)$focus['industry']) ?></span><?php endif; ?>
                    <?php if ((string)$focus['location'] !== ''): ?><span><i class="fas fa-location-dot"></i> <?= e((string)$focus['location']) ?></span><?php endif; ?>
                    <?php if ((string)$focus['website'] !== ''): ?><span><i class="fas fa-globe"></i> <a href="<?= e((string)$focus['website']) ?>" target="_blank" rel="noopener noreferrer"><?= e((string)$focus['website']) ?></a></span><?php endif; ?>
                    <?php if ((string)$focus['email'] !== ''): ?><span><i class="fas fa-envelope"></i> <a href="mailto:<?= e((string)$focus['email']) ?>"><?= e((string)$focus['email']) ?></a></span><?php endif; ?>
                    <?php if ((string)$focus['phone'] !== ''): ?><span><i class="fas fa-phone"></i> <?= e((string)$focus['phone']) ?></span><?php endif; ?>
                </div>
                <?php if (trim((string)($focus['notes'] ?? '')) !== ''): ?>
                    <p class="ee-notes"><?= nl2br(e((string)$focus['notes'])) ?></p>
                <?php endif; ?>
            </div>
            <div class="ee-actions">
                <button type="button" class="rc-btn rc-btn--secondary rc-btn--small" data-ee-open="eeEmployerModal"
                        data-ee-payload="<?= e(ee_payload($focusPayload)) ?>"><i class="fas fa-pen"></i> Edit employer</button>
                <button type="button" class="rc-btn rc-btn--primary rc-btn--small" data-ee-open="eeLogModal"
                        data-ee-payload="<?= e(ee_payload(['employer_id' => $focusId])) ?>"><i class="fas fa-plus"></i> Log interaction</button>
            </div>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- ================================================================
     STATS
================================================================ -->

<section class="rc-stats">
    <?php if ($focusId <= 0): ?>
    <article><i class="fas fa-building"></i><strong><?= number_format($stats['clients']) ?></strong><span>Active clients (<?= number_format($stats['employers']) ?> employers)</span></article>
    <?php endif; ?>
    <article><i class="fas fa-clipboard-list"></i><strong><?= number_format($stats['open_reqs']) ?></strong><span>Open requirements</span></article>
    <article><i class="fas fa-user-plus"></i><strong><?= number_format($stats['open_positions']) ?></strong><span>Positions still to fill</span></article>
    <article><i class="fas fa-hourglass-end"></i><strong><?= number_format($stats['past_target']) ?></strong><span>Past target date</span></article>
    <article><i class="fas fa-triangle-exclamation"></i><strong><?= number_format($stats['overdue']) ?></strong><span>My overdue follow-ups</span></article>
    <article><i class="fas fa-calendar-plus"></i><strong><?= number_format($stats['today'] + $stats['upcoming']) ?></strong><span>My upcoming follow-ups</span></article>
    <article><i class="fas fa-comments"></i><strong><?= number_format($stats['logged']) ?></strong><span>Logged by me (30 days)</span></article>
</section>

<!-- ================================================================
     TABS
================================================================ -->

<nav class="ee-tabs" aria-label="Employer engagement sections">
    <a class="ee-tab <?= $tab === 'employers' ? 'is-active' : '' ?>"
       href="<?= $formAction . $qs(['tab' => 'employers', 'q' => '', 'es' => '', 'page' => '']) ?>"><i class="fas fa-building"></i> <?= $focus ? 'Employer overview' : 'Employers' ?></a>
    <a class="ee-tab <?= $tab === 'requirements' ? 'is-active' : '' ?>"
       href="<?= $formAction . $qs(['tab' => 'requirements', 'q' => '', 'page' => '']) ?>"><i class="fas fa-clipboard-list"></i> Vacancy requirements</a>
    <a class="ee-tab <?= $tab === 'communications' ? 'is-active' : '' ?>"
       href="<?= $formAction . $qs(['tab' => 'communications', 'q' => '', 'page' => '']) ?>"><i class="fas fa-comments"></i> Communications</a>
</nav>

<?php if ($tab === 'employers' && !$focus): ?>

<!-- ================================================================
     EMPLOYERS: NEEDS CONTACT
================================================================ -->

<section class="rc-card rc-space" id="needs-contact">
    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">Engagement</span>
            <h3>Clients needing contact</h3>
            <p>
                Active clients with open requirements, no follow-up scheduled, and no contact
                for <?= (int)$staleDays ?>+ days (or never contacted).
            </p>
        </div>
    </div>
    <div class="rc-card__body">

        <nav class="ee-tabs" aria-label="No-contact threshold">
            <span>No contact for:</span>
            <?php foreach (EE_STALE_OPTIONS as $opt): ?>
                <a class="ee-tab <?= $staleDays === $opt ? 'is-active' : '' ?>"
                   href="<?= $formAction . $qs(['stale' => $opt, 'page' => '']) ?>#needs-contact"><?= (int)$opt ?>+ days</a>
            <?php endforeach; ?>
        </nav>

        <?php if (!$needs): ?>
            <div class="rc-empty">
                <i class="fas fa-circle-check"></i>
                <strong>All clients are up to date</strong>
                <span>No active client with open requirements currently needs contact.</span>
            </div>
        <?php else: ?>
            <?php if ($needsTotal > count($needs)): ?>
                <p class="ee-hint" style="margin:0 0 12px">Showing the <?= count($needs) ?> most urgent of <?= number_format($needsTotal) ?> clients.</p>
            <?php endif; ?>
            <div class="rc-table-wrap">
                <table class="rc-table">
                    <thead>
                        <tr>
                            <th>Employer</th>
                            <th>Open requirements</th>
                            <th>Last contact</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($needs as $row):
                        $daysAgo = $row['last_contact'] !== null
                            ? max(0, (int)floor((strtotime($now) - (int)strtotime((string)$row['last_contact'])) / 86400))
                            : null;
                    ?>
                        <tr>
                            <td class="ee-cell"><a href="<?= $formAction ?>?employer_id=<?= (int)$row['id'] ?>"><strong><?= e((string)$row['name']) ?></strong></a></td>
                            <td><?= (int)$row['open_reqs'] ?></td>
                            <td class="ee-cell">
                                <?php if ($daysAgo === null): ?>
                                    <span class="ee-pill ee-pill--warn">Never contacted</span>
                                <?php else: ?>
                                    <?= e(ee_fmt((string)$row['last_contact'])) ?>
                                    <small><?= (int)$daysAgo ?> <?= $daysAgo === 1 ? 'day' : 'days' ?> ago</small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="ee-actions">
                                    <button type="button" class="rc-btn rc-btn--primary rc-btn--small" data-ee-open="eeLogModal"
                                            data-ee-payload="<?= e(ee_payload(['employer_id' => (int)$row['id']])) ?>"><i class="fas fa-plus"></i> Log interaction</button>
                                    <button type="button" class="rc-btn rc-btn--secondary rc-btn--small" data-ee-open="eeLogModal" data-ee-focus="follow"
                                            data-ee-payload="<?= e(ee_payload(['employer_id' => (int)$row['id']])) ?>"><i class="fas fa-calendar-plus"></i> Schedule follow-up</button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- ================================================================
     EMPLOYERS: LIST
================================================================ -->

<section class="rc-card rc-space" id="employers">
    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">Employers</span>
            <h3>Hiring organisations</h3>
            <p><?= number_format($totalRows) ?> <?= $totalRows === 1 ? 'employer' : 'employers' ?></p>
        </div>
    </div>
    <div class="rc-card__body">

        <form class="ee-filters" method="get" action="<?= $formAction ?>">
            <div class="ee-field">
                <label for="eeQ">Search</label>
                <input class="ee-input" id="eeQ" type="search" name="q" value="<?= e($q) ?>" placeholder="Name, industry, email, location">
            </div>
            <div class="ee-field">
                <label for="eeEs">Relationship</label>
                <select class="ee-select" id="eeEs" name="es">
                    <option value="">All statuses</option>
                    <?php foreach (EE_EMPLOYER_STATUSES as $k => $label): ?>
                        <option value="<?= e($k) ?>" <?= $fEmpStatus === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($staleDays !== 14): ?><input type="hidden" name="stale" value="<?= (int)$staleDays ?>"><?php endif; ?>
            <div class="ee-field">
                <button type="submit" class="rc-btn rc-btn--primary"><i class="fas fa-filter"></i> Filter</button>
            </div>
            <?php if ($q !== '' || $fEmpStatus !== ''): ?>
                <div class="ee-field">
                    <a class="rc-btn rc-btn--secondary" href="<?= $formAction ?>">Clear</a>
                </div>
            <?php endif; ?>
        </form>

        <?php if (!$employers): ?>
            <div class="rc-empty">
                <i class="fas fa-building"></i>
                <strong><?= ($q !== '' || $fEmpStatus !== '') ? 'No employers match your filters' : 'No employers yet' ?></strong>
                <span><?= ($q !== '' || $fEmpStatus !== '') ? 'Try a different search or clear the filters.' : 'Use “Add employer” to start building your client list.' ?></span>
            </div>
        <?php else: ?>
            <div class="rc-table-wrap">
                <table class="rc-table">
                    <thead>
                        <tr>
                            <th>Employer</th>
                            <th>Relationship</th>
                            <th>Primary contact</th>
                            <th>Open requirements</th>
                            <th>Last contact</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($employers as $row):
                        $rs = (string)$row['status'];
                        $rowPayload = [
                            'id'       => (int)$row['id'],
                            'name'     => (string)$row['name'],
                            'industry' => (string)$row['industry'],
                            'website'  => (string)$row['website'],
                            'email'    => (string)$row['email'],
                            'phone'    => (string)$row['phone'],
                            'location' => (string)$row['location'],
                            'status'   => $rs,
                            'notes'    => (string)($row['notes'] ?? ''),
                            '_title'   => 'Edit employer',
                            '_submit'  => 'Save changes',
                        ];
                    ?>
                        <tr>
                            <td class="ee-cell">
                                <a href="<?= $formAction ?>?employer_id=<?= (int)$row['id'] ?>"><strong><?= e((string)$row['name']) ?></strong></a>
                                <?php if ((string)$row['industry'] !== '' || (string)$row['location'] !== ''): ?>
                                    <small><?= e(trim((string)$row['industry'] . ((string)$row['industry'] !== '' && (string)$row['location'] !== '' ? ' · ' : '') . (string)$row['location'])) ?></small>
                                <?php endif; ?>
                            </td>
                            <td><span class="ee-pill <?= e(EE_EMPLOYER_STATUS_CLASS[$rs] ?? 'ee-pill--muted') ?>"><?= e(EE_EMPLOYER_STATUSES[$rs] ?? rc_label($rs)) ?></span></td>
                            <td class="ee-cell"><?= $row['primary_contact'] !== null ? e((string)$row['primary_contact']) : '—' ?></td>
                            <td><?= (int)$row['open_reqs'] ?></td>
                            <td class="ee-cell">
                                <?php if ($row['last_contact'] !== null): ?>
                                    <?= e(ee_fmt((string)$row['last_contact'])) ?>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="ee-actions">
                                    <a class="rc-btn rc-btn--primary rc-btn--small" href="<?= $formAction ?>?employer_id=<?= (int)$row['id'] ?>"><i class="fas fa-folder-open"></i> Open</a>
                                    <button type="button" class="rc-btn rc-btn--secondary rc-btn--small" data-ee-open="eeLogModal"
                                            data-ee-payload="<?= e(ee_payload(['employer_id' => (int)$row['id']])) ?>"><i class="fas fa-plus"></i> Log</button>
                                    <button type="button" class="rc-btn rc-btn--secondary rc-btn--small" data-ee-open="eeEmployerModal"
                                            data-ee-payload="<?= e(ee_payload($rowPayload)) ?>"><i class="fas fa-pen"></i> Edit</button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
                <nav class="ee-pager" aria-label="Employer pages">
                    <span class="ee-hint">Page <?= (int)$page ?> of <?= (int)$totalPages ?></span>
                    <span class="ee-actions">
                        <?php if ($page > 1): ?>
                            <a class="rc-btn rc-btn--secondary rc-btn--small" href="<?= $formAction . $qs(['page' => $page - 1]) ?>#employers"><i class="fas fa-chevron-left"></i> Previous</a>
                        <?php endif; ?>
                        <?php if ($page < $totalPages): ?>
                            <a class="rc-btn rc-btn--secondary rc-btn--small" href="<?= $formAction . $qs(['page' => $page + 1]) ?>#employers">Next <i class="fas fa-chevron-right"></i></a>
                        <?php endif; ?>
                    </span>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>

<?php elseif ($tab === 'employers' && $focus): ?>

<!-- ================================================================
     EMPLOYER OVERVIEW: CONTACTS
================================================================ -->

<section class="rc-card rc-space" id="contacts">
    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">People</span>
            <h3>Employer contacts</h3>
            <p>The people you work with at <?= e($focusName) ?>. Choose who you spoke to when logging an interaction.</p>
        </div>
        <button type="button" class="rc-btn rc-btn--primary rc-btn--small" data-ee-open="eeContactModal"
                data-ee-payload="<?= e(ee_payload(['employer_id' => $focusId, '_title' => 'Add contact', '_submit' => 'Save contact'])) ?>">
            <i class="fas fa-user-plus"></i> Add contact
        </button>
    </div>
    <div class="rc-card__body">
        <?php if (!$contacts): ?>
            <div class="rc-empty">
                <i class="fas fa-address-book"></i>
                <strong>No contacts yet</strong>
                <span>Add the hiring manager, HR partner or other people you deal with at this employer.</span>
            </div>
        <?php else: ?>
            <div class="rc-table-wrap">
                <table class="rc-table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Job title</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($contacts as $ct):
                        $ctPayload = [
                            'employer_id' => $focusId,
                            'contact_id'  => (int)$ct['id'],
                            'full_name'   => (string)$ct['full_name'],
                            'job_title'   => (string)$ct['job_title'],
                            'email'       => (string)$ct['email'],
                            'phone'       => (string)$ct['phone'],
                            'is_primary'  => (int)$ct['is_primary'],
                            '_title'      => 'Edit contact',
                            '_submit'     => 'Save changes',
                        ];
                    ?>
                        <tr>
                            <td class="ee-cell">
                                <strong><?= e((string)$ct['full_name']) ?></strong>
                                <?php if ((int)$ct['is_primary'] === 1): ?><small>Primary contact</small><?php endif; ?>
                            </td>
                            <td><?= (string)$ct['job_title'] !== '' ? e((string)$ct['job_title']) : '—' ?></td>
                            <td><?php if ((string)$ct['email'] !== ''): ?><a href="mailto:<?= e((string)$ct['email']) ?>"><?= e((string)$ct['email']) ?></a><?php else: ?>—<?php endif; ?></td>
                            <td><?= (string)$ct['phone'] !== '' ? e((string)$ct['phone']) : '—' ?></td>
                            <td>
                                <div class="ee-actions">
                                    <button type="button" class="rc-btn rc-btn--secondary rc-btn--small" data-ee-open="eeContactModal"
                                            data-ee-payload="<?= e(ee_payload($ctPayload)) ?>"><i class="fas fa-pen"></i> Edit</button>
                                    <form method="post" action="<?= $formAction ?>" onsubmit="return confirm('Remove this contact? Past communication records are kept.');">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                        <input type="hidden" name="action" value="remove_contact">
                                        <input type="hidden" name="contact_id" value="<?= (int)$ct['id'] ?>">
                                        <input type="hidden" name="focus_id" value="<?= (int)$focusId ?>">
                                        <input type="hidden" name="return_tab" value="employers">
                                        <button type="submit" class="rc-btn rc-btn--secondary rc-btn--small"><i class="fas fa-user-minus"></i> Remove</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php elseif ($tab === 'requirements'): ?>

<!-- ================================================================
     VACANCY REQUIREMENTS
================================================================ -->

<section class="rc-card rc-space" id="requirements">
    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">Requirements</span>
            <h3>Vacancy requirements<?= $focus ? ' — ' . e($focusName) : '' ?></h3>
            <p>
                <?= number_format($totalRows) ?> <?= $totalRows === 1 ? 'requirement' : 'requirements' ?>.
                Urgent and soonest-due first; finished requirements sink to the bottom.
            </p>
        </div>
    </div>
    <div class="rc-card__body">

        <form class="ee-filters" method="get" action="<?= $formAction ?>">
            <input type="hidden" name="tab" value="requirements">
            <div class="ee-field">
                <label for="eeRqQ">Search</label>
                <input class="ee-input" id="eeRqQ" type="search" name="q" value="<?= e($q) ?>" placeholder="Role, skill, location, employer">
            </div>
            <div class="ee-field">
                <label for="eeRqEmp">Employer</label>
                <select class="ee-select" id="eeRqEmp" name="employer_id">
                    <option value="">All employers</option>
                    <?php foreach ($employerOptions as $eo): ?>
                        <option value="<?= (int)$eo['id'] ?>" <?= $focusId === (int)$eo['id'] ? 'selected' : '' ?>><?= e((string)$eo['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="ee-field">
                <label for="eeRqStatus">Status</label>
                <select class="ee-select" id="eeRqStatus" name="rs">
                    <option value="open" <?= $fReqStatus === 'open' ? 'selected' : '' ?>>Open (in progress)</option>
                    <option value="all" <?= $fReqStatus === 'all' ? 'selected' : '' ?>>All statuses</option>
                    <?php foreach (EE_REQ_STATUSES as $k => $label): ?>
                        <option value="<?= e($k) ?>" <?= $fReqStatus === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="ee-field">
                <label for="eeRqPri">Priority</label>
                <select class="ee-select" id="eeRqPri" name="rp">
                    <option value="">Any priority</option>
                    <?php foreach (EE_PRIORITIES as $k => $label): ?>
                        <option value="<?= e($k) ?>" <?= $fPriority === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="ee-field">
                <button type="submit" class="rc-btn rc-btn--primary"><i class="fas fa-filter"></i> Filter</button>
            </div>
            <?php if ($q !== '' || $fReqStatus !== 'open' || $fPriority !== ''): ?>
                <div class="ee-field">
                    <a class="rc-btn rc-btn--secondary" href="<?= $formAction . $qs(['q' => '', 'rs' => '', 'rp' => '', 'page' => '']) ?>">Clear</a>
                </div>
            <?php endif; ?>
        </form>

        <?php if (!$requirements): ?>
            <div class="rc-empty">
                <i class="fas fa-clipboard-list"></i>
                <strong>No requirements found</strong>
                <span>Capture what an employer needs with “Capture requirement”, or adjust the filters.</span>
            </div>
        <?php else: ?>
            <div class="rc-table-wrap">
                <table class="rc-table">
                    <thead>
                        <tr>
                            <th>Role &amp; employer</th>
                            <th>Specification</th>
                            <th>Progress</th>
                            <th>Target</th>
                            <th>Last employer contact</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($requirements as $row):
                        $rid      = (int)$row['id'];
                        $rStatus  = (string)$row['status'];
                        $rPri     = (string)$row['priority'];
                        $isOpen   = in_array($rStatus, EE_REQ_OPEN, true);
                        $tState   = ($isOpen && (string)$row['target_date'] !== '') ? ee_target_state((string)$row['target_date'], $today) : null;
                        $skillsTx = trim((string)($row['skills'] ?? ''));
                        $detailTx = trim((string)($row['details'] ?? ''));
                        $reqPayload = [
                            'requirement_id'   => $rid,
                            'employer_id'      => (int)$row['employer_id'],
                            'title'            => (string)$row['title'],
                            'headcount'        => (int)$row['headcount'],
                            'employment_type'  => (string)$row['employment_type'],
                            'experience_level' => (string)$row['experience_level'],
                            'location'         => (string)$row['location'],
                            'salary_range'     => (string)$row['salary_range'],
                            'target_date'      => (string)($row['target_date'] ?? ''),
                            'priority'         => $rPri,
                            'opportunity_id'   => $row['opportunity_id'] !== null ? (int)$row['opportunity_id'] : '',
                            'skills'           => $skillsTx,
                            'details'          => $detailTx,
                            '_title'           => 'Edit requirement',
                            '_submit'          => 'Save changes',
                        ];
                        $statusPayload = [
                            'requirement_id' => $rid,
                            'status'         => $rStatus,
                            'filled_count'   => (int)$row['filled_count'],
                            'note'           => '',
                            '_label'         => (string)$row['title'] . ' — ' . (string)$row['employer_name'] . ' (' . (int)$row['headcount'] . ' to fill)',
                        ];
                        $logPayload = [
                            'employer_id'    => (int)$row['employer_id'],
                            'requirement_id' => $rid,
                        ];
                        $events = $reqHistory[$rid] ?? [];
                    ?>
                        <tr>
                            <td class="ee-cell">
                                <strong><?= e((string)$row['title']) ?></strong>
                                <small><a href="<?= $formAction ?>?employer_id=<?= (int)$row['employer_id'] ?>"><?= e((string)$row['employer_name']) ?></a></small>
                                <?php if ($row['opp_title'] !== null): ?>
                                    <small><i class="fas fa-link"></i> <a href="<?= e(url('recruiter/vacancy_view.php?id=' . (int)$row['opportunity_id'])) ?>"><?= e((string)$row['opp_title']) ?></a></small>
                                <?php endif; ?>
                                <small><span class="ee-pill <?= e(EE_PRIORITY_CLASS[$rPri] ?? 'ee-pill--muted') ?>"><?= e(EE_PRIORITIES[$rPri] ?? rc_label($rPri)) ?></span></small>
                            </td>
                            <td class="ee-cell">
                                <?= e(EE_EMPLOYMENT_TYPES[(string)$row['employment_type']] ?? rc_label((string)$row['employment_type'])) ?>
                                · <?= e(EE_EXPERIENCE_LEVELS[(string)$row['experience_level']] ?? rc_label((string)$row['experience_level'])) ?>
                                <?php if ((string)$row['location'] !== ''): ?><small><i class="fas fa-location-dot"></i> <?= e((string)$row['location']) ?></small><?php endif; ?>
                                <?php if ((string)$row['salary_range'] !== ''): ?><small><i class="fas fa-coins"></i> <?= e((string)$row['salary_range']) ?></small><?php endif; ?>
                                <?php if ($skillsTx !== ''): ?>
                                    <div class="ee-clamp"><details><summary><?= e(mb_strimwidth($skillsTx, 0, 90, '…')) ?></summary><p><?= nl2br(e($skillsTx)) ?></p></details></div>
                                <?php endif; ?>
                                <?php if ($detailTx !== ''): ?>
                                    <div class="ee-clamp"><details><summary>Additional details</summary><p><?= nl2br(e($detailTx)) ?></p></details></div>
                                <?php endif; ?>
                            </td>
                            <td class="ee-cell">
                                <span class="ee-pill <?= e(EE_REQ_STATUS_CLASS[$rStatus] ?? 'ee-pill--muted') ?>"><?= e(EE_REQ_STATUSES[$rStatus] ?? rc_label($rStatus)) ?></span>
                                <small><?= (int)$row['filled_count'] ?> of <?= (int)$row['headcount'] ?> filled</small>
                                <small>Since <?= e(ee_fmt((string)$row['status_changed_at'], 'd M Y')) ?></small>
                                <?php if ($events): ?>
                                    <details class="ee-history">
                                        <summary>History (<?= count($events) ?>)</summary>
                                        <ul>
                                            <?php foreach (array_slice($events, 0, 6) as $ev): ?>
                                                <li>
                                                    <?php if ($ev['from_status'] !== null && (string)$ev['from_status'] !== (string)$ev['to_status']): ?>
                                                        <?= e(EE_REQ_STATUSES[(string)$ev['from_status']] ?? (string)$ev['from_status']) ?> → <?= e(EE_REQ_STATUSES[(string)$ev['to_status']] ?? (string)$ev['to_status']) ?>
                                                    <?php else: ?>
                                                        <?= e(EE_REQ_STATUSES[(string)$ev['to_status']] ?? (string)$ev['to_status']) ?>
                                                    <?php endif; ?>
                                                    <?php if ((string)$ev['note'] !== ''): ?><small><?= e((string)$ev['note']) ?></small><?php endif; ?>
                                                    <small><?= e(ee_fmt((string)$ev['created_at'], 'd M Y · H:i')) ?> · <?= e(ee_person($ev['first_name'] ?? '', $ev['last_name'] ?? '', 'Recruiter')) ?></small>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </details>
                                <?php endif; ?>
                            </td>
                            <td class="ee-cell">
                                <?php if ((string)$row['target_date'] !== ''): ?>
                                    <?= e(ee_fmt((string)$row['target_date'], 'd M Y')) ?>
                                    <?php if ($tState): ?><small><span class="ee-pill <?= e($tState[0]) ?>"><?= e($tState[1]) ?></span></small><?php endif; ?>
                                <?php else: ?>
                                    No target date
                                <?php endif; ?>
                            </td>
                            <td class="ee-cell">
                                <?php if ($row['last_comm_at'] !== null): ?>
                                    <?= e(ee_fmt((string)$row['last_comm_at'])) ?>
                                <?php else: ?>
                                    None logged
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="ee-actions">
                                    <button type="button" class="rc-btn rc-btn--primary rc-btn--small" data-ee-open="eeStatusModal"
                                            data-ee-payload="<?= e(ee_payload($statusPayload)) ?>"><i class="fas fa-arrows-rotate"></i> Update progress</button>
                                    <button type="button" class="rc-btn rc-btn--secondary rc-btn--small" data-ee-open="eeLogModal"
                                            data-ee-payload="<?= e(ee_payload($logPayload)) ?>"><i class="fas fa-plus"></i> Log</button>
                                    <button type="button" class="rc-btn rc-btn--secondary rc-btn--small" data-ee-open="eeRequirementModal"
                                            data-ee-payload="<?= e(ee_payload($reqPayload)) ?>"><i class="fas fa-pen"></i> Edit</button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
                <nav class="ee-pager" aria-label="Requirement pages">
                    <span class="ee-hint">Page <?= (int)$page ?> of <?= (int)$totalPages ?></span>
                    <span class="ee-actions">
                        <?php if ($page > 1): ?>
                            <a class="rc-btn rc-btn--secondary rc-btn--small" href="<?= $formAction . $qs(['page' => $page - 1]) ?>#requirements"><i class="fas fa-chevron-left"></i> Previous</a>
                        <?php endif; ?>
                        <?php if ($page < $totalPages): ?>
                            <a class="rc-btn rc-btn--secondary rc-btn--small" href="<?= $formAction . $qs(['page' => $page + 1]) ?>#requirements">Next <i class="fas fa-chevron-right"></i></a>
                        <?php endif; ?>
                    </span>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>

<?php else: ?>

<!-- ================================================================
     COMMUNICATIONS: FOLLOW-UP QUEUE
================================================================ -->

<section class="rc-card rc-space" id="follow-ups">
    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">Follow-ups</span>
            <h3>My pending employer follow-ups<?= $focus ? ' — ' . e($focusName) : '' ?></h3>
            <p>Most urgent first. Complete, reschedule or cancel each follow-up.</p>
        </div>
    </div>
    <div class="rc-card__body">
        <?php if (!$queue): ?>
            <div class="rc-empty">
                <i class="fas fa-circle-check"></i>
                <strong>No pending follow-ups</strong>
                <span>Schedule one when you log an interaction.</span>
            </div>
        <?php else: ?>
            <div class="rc-table-wrap">
                <table class="rc-table">
                    <thead>
                        <tr>
                            <th>Employer</th>
                            <th>Follow-up</th>
                            <th>Due</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($queue as $row):
                        $due = ee_due_state((string)$row['follow_up_at'], $now);
                        $label = (string)$row['employer_name'] . ((string)$row['follow_up_note'] !== '' ? ' — ' . (string)$row['follow_up_note'] : '');
                    ?>
                        <tr>
                            <td class="ee-cell">
                                <a href="<?= $formAction ?>?employer_id=<?= (int)$row['employer_id'] ?>"><strong><?= e((string)$row['employer_name']) ?></strong></a>
                                <?php if ($row['contact_name'] !== null): ?><small><?= e((string)$row['contact_name']) ?></small><?php endif; ?>
                                <?php if ($row['requirement_title'] !== null): ?><small><?= e((string)$row['requirement_title']) ?></small><?php endif; ?>
                            </td>
                            <td class="ee-cell">
                                <?= (string)$row['follow_up_note'] !== '' ? e((string)$row['follow_up_note']) : '<span class="ee-hint">No purpose recorded</span>' ?>
                                <small>From: <?= e((string)$row['subject'] !== '' ? (string)$row['subject'] : (EE_CHANNELS[(string)$row['channel']] ?? 'Interaction')) ?> · <?= e(ee_fmt((string)$row['occurred_at'], 'd M Y')) ?></small>
                            </td>
                            <td class="ee-cell">
                                <?= e(ee_fmt((string)$row['follow_up_at'])) ?>
                                <small><span class="ee-pill <?= e($due[0]) ?>"><?= e($due[1]) ?></span></small>
                            </td>
                            <td>
                                <div class="ee-actions">
                                    <button type="button" class="rc-btn rc-btn--primary rc-btn--small" data-ee-open="eeCloseModal"
                                            data-ee-payload="<?= e(ee_payload(['action' => 'complete_follow_up', 'follow_up_id' => (int)$row['id'], 'close_note' => '', '_title' => 'Complete follow-up', '_submit' => 'Mark completed', '_label' => $label])) ?>"><i class="fas fa-check"></i> Complete</button>
                                    <button type="button" class="rc-btn rc-btn--secondary rc-btn--small" data-ee-open="eeRescheduleModal"
                                            data-ee-payload="<?= e(ee_payload(['follow_up_id' => (int)$row['id'], 'follow_up_at' => ee_dt_local((string)$row['follow_up_at']), 'follow_up_note' => (string)$row['follow_up_note'], '_label' => $label])) ?>"><i class="fas fa-calendar-days"></i> Reschedule</button>
                                    <button type="button" class="rc-btn rc-btn--secondary rc-btn--small" data-ee-open="eeCloseModal"
                                            data-ee-payload="<?= e(ee_payload(['action' => 'cancel_follow_up', 'follow_up_id' => (int)$row['id'], 'close_note' => '', '_title' => 'Cancel follow-up', '_submit' => 'Cancel follow-up', '_label' => $label])) ?>"><i class="fas fa-ban"></i> Cancel</button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- ================================================================
     COMMUNICATIONS: HISTORY
================================================================ -->

<section class="rc-card rc-space" id="history">
    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">History</span>
            <h3><?= $focus ? 'Communication history — ' . e($focusName) : 'Employer communication history' ?></h3>
            <p>
                <?= number_format($totalRows) ?> <?= $totalRows === 1 ? 'record' : 'records' ?>
                <?php if ($focusId > 0): ?>
                    · all recruiters
                <?php else: ?>
                    · <?= $scope === 'all' ? 'all recruiters' : 'logged by you' ?>
                <?php endif; ?>
            </p>
        </div>
    </div>
    <div class="rc-card__body">

        <form class="ee-filters" method="get" action="<?= $formAction ?>">
            <input type="hidden" name="tab" value="communications">
            <div class="ee-field">
                <label for="eeCQ">Search</label>
                <input class="ee-input" id="eeCQ" type="search" name="q" value="<?= e($q) ?>" placeholder="Subject, summary, employer">
            </div>
            <div class="ee-field">
                <label for="eeCEmp">Employer</label>
                <select class="ee-select" id="eeCEmp" name="employer_id">
                    <option value="">All employers</option>
                    <?php foreach ($employerOptions as $eo): ?>
                        <option value="<?= (int)$eo['id'] ?>" <?= $focusId === (int)$eo['id'] ? 'selected' : '' ?>><?= e((string)$eo['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="ee-field">
                <label for="eeCStage">Stage</label>
                <select class="ee-select" id="eeCStage" name="st">
                    <option value="">Any stage</option>
                    <?php foreach (EE_STAGES as $k => $label): ?>
                        <option value="<?= e($k) ?>" <?= $fStage === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="ee-field">
                <label for="eeCCh">Channel</label>
                <select class="ee-select" id="eeCCh" name="ch">
                    <option value="">Any channel</option>
                    <?php foreach (EE_CHANNELS as $k => $label): ?>
                        <option value="<?= e($k) ?>" <?= $fChannel === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="ee-field">
                <label for="eeCOc">Outcome</label>
                <select class="ee-select" id="eeCOc" name="oc">
                    <option value="">Any outcome</option>
                    <?php foreach (EE_OUTCOMES as $k => $label): ?>
                        <option value="<?= e($k) ?>" <?= $fOutcome === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="ee-field">
                <label for="eeCFu">Follow-up</label>
                <select class="ee-select" id="eeCFu" name="fu">
                    <option value="">Any</option>
                    <?php foreach (EE_FOLLOW_STATUSES as $k => $label): ?>
                        <option value="<?= e($k) ?>" <?= $fFollow === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($focusId <= 0): ?>
                <div class="ee-field">
                    <label for="eeCScope">Show</label>
                    <select class="ee-select" id="eeCScope" name="scope">
                        <option value="mine" <?= $scope === 'mine' ? 'selected' : '' ?>>Logged by me</option>
                        <option value="all" <?= $scope === 'all' ? 'selected' : '' ?>>All recruiters</option>
                    </select>
                </div>
            <?php endif; ?>
            <div class="ee-field">
                <button type="submit" class="rc-btn rc-btn--primary"><i class="fas fa-filter"></i> Filter</button>
            </div>
            <?php if ($q !== '' || $fStage !== '' || $fChannel !== '' || $fOutcome !== '' || $fFollow !== '' || $scope === 'all'): ?>
                <div class="ee-field">
                    <a class="rc-btn rc-btn--secondary" href="<?= $formAction . $qs(['q' => '', 'st' => '', 'ch' => '', 'oc' => '', 'fu' => '', 'scope' => '', 'page' => '']) ?>">Clear</a>
                </div>
            <?php endif; ?>
        </form>

        <?php if (!$history): ?>
            <div class="rc-empty">
                <i class="fas fa-comments"></i>
                <strong>No communication records found</strong>
                <span>Log an interaction to start the history, or adjust the filters.</span>
            </div>
        <?php else: ?>
            <div class="rc-table-wrap">
                <table class="rc-table">
                    <thead>
                        <tr>
                            <th>Employer &amp; stage</th>
                            <th>Interaction</th>
                            <th>Outcome</th>
                            <th>Follow-up</th>
                            <th>Logged by</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($history as $row):
                        $chan    = (string)$row['channel'];
                        $dir     = (string)$row['direction'];
                        $outc    = (string)$row['outcome'];
                        $stg     = (string)$row['stage'];
                        $fuStat  = (string)$row['follow_up_status'];
                        $summary = (string)$row['summary'];
                        $outClass = in_array($outc, EE_OUTCOME_GOOD, true) ? 'ee-pill--ok'
                            : (in_array($outc, EE_OUTCOME_BAD, true) ? 'ee-pill--danger' : 'ee-pill--info');
                    ?>
                        <tr>
                            <td class="ee-cell">
                                <a href="<?= $formAction ?>?employer_id=<?= (int)$row['employer_id'] ?>"><strong><?= e((string)$row['employer_name']) ?></strong></a>
                                <small><?= e(EE_STAGES[$stg] ?? rc_label($stg)) ?></small>
                                <?php if ($row['contact_name'] !== null): ?><small><i class="fas fa-user"></i> <?= e((string)$row['contact_name']) ?></small><?php endif; ?>
                                <?php if ($row['requirement_title'] !== null): ?><small><i class="fas fa-clipboard-list"></i> <?= e((string)$row['requirement_title']) ?></small><?php endif; ?>
                            </td>
                            <td class="ee-cell">
                                <span class="ee-channel"><i class="fas <?= e(EE_CHANNEL_ICONS[$chan] ?? 'fa-ellipsis') ?>"></i> <?= e(EE_CHANNELS[$chan] ?? rc_label($chan)) ?></span>
                                <small><?= e(EE_DIRECTION_SHORT[$dir] ?? rc_label($dir)) ?> · <?= e(ee_fmt((string)$row['occurred_at'])) ?></small>
                                <?php if ((string)$row['subject'] !== ''): ?><strong style="display:block;margin-top:6px"><?= e((string)$row['subject']) ?></strong><?php endif; ?>
                                <div class="ee-summary">
                                    <?php if (mb_strlen($summary) > 180): ?>
                                        <details><summary><?= e(mb_strimwidth($summary, 0, 180, '…')) ?></summary><p><?= nl2br(e($summary)) ?></p></details>
                                    <?php else: ?>
                                        <?= nl2br(e($summary)) ?>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td><span class="ee-pill <?= e($outClass) ?>"><?= e(EE_OUTCOMES[$outc] ?? rc_label($outc)) ?></span></td>
                            <td class="ee-cell">
                                <?php if ($fuStat === 'pending' && $row['follow_up_at'] !== null):
                                    $d = ee_due_state((string)$row['follow_up_at'], $now); ?>
                                    <span class="ee-pill <?= e($d[0]) ?>"><?= e($d[1]) ?></span>
                                    <small><?= e(ee_fmt((string)$row['follow_up_at'])) ?></small>
                                    <?php if ((string)$row['follow_up_note'] !== ''): ?><small><?= e((string)$row['follow_up_note']) ?></small><?php endif; ?>
                                <?php elseif ($fuStat === 'completed' || $fuStat === 'cancelled'): ?>
                                    <span class="ee-pill <?= $fuStat === 'completed' ? 'ee-pill--ok' : 'ee-pill--muted' ?>"><?= e(EE_FOLLOW_STATUSES[$fuStat]) ?></span>
                                    <?php if ($row['follow_up_closed_at'] !== null): ?><small><?= e(ee_fmt((string)$row['follow_up_closed_at'], 'd M Y')) ?></small><?php endif; ?>
                                    <?php if ((string)$row['follow_up_close_note'] !== ''): ?><small><?= e((string)$row['follow_up_close_note']) ?></small><?php endif; ?>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td class="ee-cell">
                                <?= e(ee_person($row['rec_first'] ?? '', $row['rec_last'] ?? '', 'Recruiter #' . (int)$row['recruiter_id'])) ?>
                                <?php if ((int)$row['recruiter_id'] === $recruiterId): ?><small>You</small><?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
                <nav class="ee-pager" aria-label="History pages">
                    <span class="ee-hint">Page <?= (int)$page ?> of <?= (int)$totalPages ?></span>
                    <span class="ee-actions">
                        <?php if ($page > 1): ?>
                            <a class="rc-btn rc-btn--secondary rc-btn--small" href="<?= $formAction . $qs(['page' => $page - 1]) ?>#history"><i class="fas fa-chevron-left"></i> Previous</a>
                        <?php endif; ?>
                        <?php if ($page < $totalPages): ?>
                            <a class="rc-btn rc-btn--secondary rc-btn--small" href="<?= $formAction . $qs(['page' => $page + 1]) ?>#history">Next <i class="fas fa-chevron-right"></i></a>
                        <?php endif; ?>
                    </span>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>

<?php endif; ?>

<!-- ================================================================
     MODAL: ADD / EDIT EMPLOYER
================================================================ -->

<div class="ee-modal" id="eeEmployerModal" aria-hidden="true">
    <div class="ee-modal__backdrop" data-ee-close></div>
    <form class="ee-modal__dialog" method="post" action="<?= $formAction ?>"
          role="dialog" aria-modal="true" aria-labelledby="eeEmployerTitle">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="save_employer">
        <input type="hidden" name="focus_id" value="<?= (int)$focusId ?>">
        <input type="hidden" name="return_tab" value="<?= e($returnTab) ?>">
        <input type="hidden" name="employer_id" value="" data-ee-fill="id">

        <div class="ee-modal__header">
            <div>
                <span class="rc-eyebrow">Employer</span>
                <h3 id="eeEmployerTitle" data-ee-text="title">Add employer</h3>
                <p>Company details and the state of your relationship.</p>
            </div>
            <button type="button" class="ee-modal__close" data-ee-close aria-label="Close"><i class="fas fa-xmark"></i></button>
        </div>

        <div class="ee-modal__body">
            <div class="ee-field">
                <label for="eeEmpName">Employer name</label>
                <input class="ee-input" id="eeEmpName" type="text" name="name" maxlength="160" required data-ee-fill="name">
            </div>

            <div class="ee-row2">
                <div class="ee-field">
                    <label for="eeEmpIndustry">Industry</label>
                    <input class="ee-input" id="eeEmpIndustry" type="text" name="industry" maxlength="100" data-ee-fill="industry">
                </div>
                <div class="ee-field">
                    <label for="eeEmpLocation">Location</label>
                    <input class="ee-input" id="eeEmpLocation" type="text" name="location" maxlength="120" data-ee-fill="location">
                </div>
            </div>

            <div class="ee-row2">
                <div class="ee-field">
                    <label for="eeEmpEmail">General email</label>
                    <input class="ee-input" id="eeEmpEmail" type="email" name="email" maxlength="160" data-ee-fill="email">
                </div>
                <div class="ee-field">
                    <label for="eeEmpPhone">General phone</label>
                    <input class="ee-input" id="eeEmpPhone" type="text" name="phone" maxlength="40" data-ee-fill="phone">
                </div>
            </div>

            <div class="ee-row2">
                <div class="ee-field">
                    <label for="eeEmpWebsite">Website</label>
                    <input class="ee-input" id="eeEmpWebsite" type="text" name="website" maxlength="255" placeholder="https://" data-ee-fill="website">
                </div>
                <div class="ee-field">
                    <label for="eeEmpStatus">Relationship status</label>
                    <select class="ee-select" id="eeEmpStatus" name="status" required data-ee-fill="status">
                        <?php foreach (EE_EMPLOYER_STATUSES as $k => $label): ?>
                            <option value="<?= e($k) ?>"><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="ee-field">
                <label for="eeEmpNotes">Relationship notes (optional)</label>
                <textarea class="ee-textarea" id="eeEmpNotes" name="notes" maxlength="5000" data-ee-fill="notes"
                          placeholder="Terms of business, hiring preferences, key sensitivities…"></textarea>
            </div>
        </div>

        <div class="ee-modal__footer">
            <button type="button" class="rc-btn rc-btn--secondary" data-ee-close>Cancel</button>
            <button type="submit" class="rc-btn rc-btn--primary"><i class="fas fa-floppy-disk"></i> <span data-ee-text="submit">Save employer</span></button>
        </div>
    </form>
</div>

<?php if ($focus): ?>
<!-- ================================================================
     MODAL: ADD / EDIT CONTACT
================================================================ -->

<div class="ee-modal" id="eeContactModal" aria-hidden="true">
    <div class="ee-modal__backdrop" data-ee-close></div>
    <form class="ee-modal__dialog" method="post" action="<?= $formAction ?>"
          role="dialog" aria-modal="true" aria-labelledby="eeContactTitle" style="width:min(560px,100%)">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="save_contact">
        <input type="hidden" name="focus_id" value="<?= (int)$focusId ?>">
        <input type="hidden" name="return_tab" value="employers">
        <input type="hidden" name="employer_id" value="<?= (int)$focusId ?>" data-ee-fill="employer_id">
        <input type="hidden" name="contact_id" value="" data-ee-fill="contact_id">

        <div class="ee-modal__header">
            <div>
                <span class="rc-eyebrow"><?= e($focusName) ?></span>
                <h3 id="eeContactTitle" data-ee-text="title">Add contact</h3>
                <p>An email address or a phone number is required.</p>
            </div>
            <button type="button" class="ee-modal__close" data-ee-close aria-label="Close"><i class="fas fa-xmark"></i></button>
        </div>

        <div class="ee-modal__body">
            <div class="ee-row2">
                <div class="ee-field">
                    <label for="eeCtName">Full name</label>
                    <input class="ee-input" id="eeCtName" type="text" name="full_name" maxlength="120" required data-ee-fill="full_name">
                </div>
                <div class="ee-field">
                    <label for="eeCtTitle">Job title</label>
                    <input class="ee-input" id="eeCtTitle" type="text" name="job_title" maxlength="120" placeholder="e.g. Head of Engineering" data-ee-fill="job_title">
                </div>
            </div>
            <div class="ee-row2">
                <div class="ee-field">
                    <label for="eeCtEmail">Email</label>
                    <input class="ee-input" id="eeCtEmail" type="email" name="email" maxlength="160" data-ee-fill="email">
                </div>
                <div class="ee-field">
                    <label for="eeCtPhone">Phone</label>
                    <input class="ee-input" id="eeCtPhone" type="text" name="phone" maxlength="40" data-ee-fill="phone">
                </div>
            </div>
            <label class="ee-check">
                <input type="checkbox" name="is_primary" value="1" data-ee-fill="is_primary">
                <span>Primary contact for this employer</span>
            </label>
        </div>

        <div class="ee-modal__footer">
            <button type="button" class="rc-btn rc-btn--secondary" data-ee-close>Cancel</button>
            <button type="submit" class="rc-btn rc-btn--primary"><i class="fas fa-floppy-disk"></i> <span data-ee-text="submit">Save contact</span></button>
        </div>
    </form>
</div>
<?php endif; ?>

<?php if ($employerOptions): ?>
<!-- ================================================================
     MODAL: CAPTURE / EDIT REQUIREMENT
================================================================ -->

<div class="ee-modal" id="eeRequirementModal" aria-hidden="true">
    <div class="ee-modal__backdrop" data-ee-close></div>
    <form class="ee-modal__dialog" method="post" action="<?= $formAction ?>"
          role="dialog" aria-modal="true" aria-labelledby="eeReqTitle">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="save_requirement">
        <input type="hidden" name="focus_id" value="<?= (int)$focusId ?>">
        <input type="hidden" name="return_tab" value="<?= e($returnTab) ?>">
        <input type="hidden" name="requirement_id" value="" data-ee-fill="requirement_id">

        <div class="ee-modal__header">
            <div>
                <span class="rc-eyebrow">Vacancy requirement</span>
                <h3 id="eeReqTitle" data-ee-text="title">Capture requirement</h3>
                <p>What the employer needs, so everyone on the desk works from the same brief.</p>
            </div>
            <button type="button" class="ee-modal__close" data-ee-close aria-label="Close"><i class="fas fa-xmark"></i></button>
        </div>

        <div class="ee-modal__body">
            <div class="ee-field">
                <label for="eeReqEmployer">Employer</label>
                <select class="ee-select" id="eeReqEmployer" name="employer_id" required data-ee-fill="employer_id" data-ee-lock="requirement_id">
                    <option value="">Select an employer…</option>
                    <?php foreach ($employerOptions as $eo): ?>
                        <option value="<?= (int)$eo['id'] ?>" <?= $focusId === (int)$eo['id'] ? 'selected' : '' ?>>
                            <?= e((string)$eo['name'] . ((string)$eo['status'] === 'inactive' ? ' (inactive)' : '')) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="ee-field">
                <label for="eeReqRole">Role title</label>
                <input class="ee-input" id="eeReqRole" type="text" name="title" maxlength="160" required data-ee-fill="title">
            </div>

            <div class="ee-row3">
                <div class="ee-field">
                    <label for="eeReqHead">Positions to fill</label>
                    <input class="ee-input" id="eeReqHead" type="number" name="headcount" min="1" max="500" value="1" required data-ee-fill="headcount">
                </div>
                <div class="ee-field">
                    <label for="eeReqType">Employment type</label>
                    <select class="ee-select" id="eeReqType" name="employment_type" required data-ee-fill="employment_type">
                        <?php foreach (EE_EMPLOYMENT_TYPES as $k => $label): ?>
                            <option value="<?= e($k) ?>"><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ee-field">
                    <label for="eeReqLevel">Experience level</label>
                    <select class="ee-select" id="eeReqLevel" name="experience_level" required data-ee-fill="experience_level">
                        <?php foreach (EE_EXPERIENCE_LEVELS as $k => $label): ?>
                            <option value="<?= e($k) ?>" <?= $k === 'mid' ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="ee-row2">
                <div class="ee-field">
                    <label for="eeReqLoc">Work location</label>
                    <input class="ee-input" id="eeReqLoc" type="text" name="location" maxlength="120" placeholder="e.g. Johannesburg / Hybrid" data-ee-fill="location">
                </div>
                <div class="ee-field">
                    <label for="eeReqSalary">Salary / rate range</label>
                    <input class="ee-input" id="eeReqSalary" type="text" name="salary_range" maxlength="80" data-ee-fill="salary_range">
                </div>
            </div>

            <div class="ee-row2">
                <div class="ee-field">
                    <label for="eeReqTarget">Target fill date</label>
                    <input class="ee-input" id="eeReqTarget" type="date" name="target_date" data-ee-fill="target_date">
                </div>
                <div class="ee-field">
                    <label for="eeReqPriority">Priority</label>
                    <select class="ee-select" id="eeReqPriority" name="priority" required data-ee-fill="priority">
                        <?php foreach (EE_PRIORITIES as $k => $label): ?>
                            <option value="<?= e($k) ?>" <?= $k === 'normal' ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <?php if ($hasOpps): ?>
            <div class="ee-field">
                <label for="eeReqOpp">Linked vacancy (optional)</label>
                <select class="ee-select" id="eeReqOpp" name="opportunity_id" data-ee-fill="opportunity_id">
                    <option value="">Not linked</option>
                    <?php foreach ($oppOptions as $op): ?>
                        <option value="<?= (int)$op['id'] ?>"><?= e((string)$op['title'] . ' (' . rc_label((string)$op['status']) . ')') ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="ee-hint">Connect this requirement to the advertised vacancy used for applications.</span>
            </div>
            <?php endif; ?>

            <div class="ee-field">
                <label for="eeReqSkills">Required skills &amp; qualifications</label>
                <textarea class="ee-textarea" id="eeReqSkills" name="skills" maxlength="3000" data-ee-fill="skills"
                          placeholder="Must-have skills, certifications, years of experience…"></textarea>
            </div>

            <div class="ee-field">
                <label for="eeReqDetails">Additional details (optional)</label>
                <textarea class="ee-textarea" id="eeReqDetails" name="details" maxlength="5000" data-ee-fill="details"
                          placeholder="Team context, interview process, deal-breakers, start date…"></textarea>
            </div>
        </div>

        <div class="ee-modal__footer">
            <button type="button" class="rc-btn rc-btn--secondary" data-ee-close>Cancel</button>
            <button type="submit" class="rc-btn rc-btn--primary"><i class="fas fa-floppy-disk"></i> <span data-ee-text="submit">Save requirement</span></button>
        </div>
    </form>
</div>

<!-- ================================================================
     MODAL: UPDATE REQUIREMENT PROGRESS
================================================================ -->

<div class="ee-modal" id="eeStatusModal" aria-hidden="true">
    <div class="ee-modal__backdrop" data-ee-close></div>
    <form class="ee-modal__dialog" method="post" action="<?= $formAction ?>"
          role="dialog" aria-modal="true" aria-labelledby="eeStatusTitle" style="width:min(540px,100%)">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="update_requirement_status">
        <input type="hidden" name="focus_id" value="<?= (int)$focusId ?>">
        <input type="hidden" name="return_tab" value="<?= e($returnTab) ?>">
        <input type="hidden" name="requirement_id" value="" data-ee-fill="requirement_id">

        <div class="ee-modal__header">
            <div>
                <span class="rc-eyebrow">Requirement</span>
                <h3 id="eeStatusTitle">Update progress</h3>
                <p data-ee-text="label"></p>
            </div>
            <button type="button" class="ee-modal__close" data-ee-close aria-label="Close"><i class="fas fa-xmark"></i></button>
        </div>

        <div class="ee-modal__body">
            <div class="ee-row2">
                <div class="ee-field">
                    <label for="eeStStatus">Status</label>
                    <select class="ee-select" id="eeStStatus" name="status" required data-ee-fill="status">
                        <?php foreach (EE_REQ_STATUSES as $k => $label): ?>
                            <option value="<?= e($k) ?>"><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ee-field">
                    <label for="eeStFilled">Positions filled so far</label>
                    <input class="ee-input" id="eeStFilled" type="number" name="filled_count" min="0" max="500" value="0" required data-ee-fill="filled_count">
                </div>
            </div>
            <div class="ee-field">
                <label for="eeStNote">Note</label>
                <textarea class="ee-textarea" id="eeStNote" name="note" maxlength="255" style="min-height:84px" data-ee-fill="note"
                          placeholder="Required when cancelling or putting on hold. Recorded in the history."></textarea>
            </div>
            <p class="ee-hint" style="margin:0">Choosing “Filled” marks every position as filled.</p>
        </div>

        <div class="ee-modal__footer">
            <button type="button" class="rc-btn rc-btn--secondary" data-ee-close>Back</button>
            <button type="submit" class="rc-btn rc-btn--primary"><i class="fas fa-floppy-disk"></i> Save progress</button>
        </div>
    </form>
</div>

<!-- ================================================================
     MODAL: LOG INTERACTION
================================================================ -->

<div class="ee-modal" id="eeLogModal" aria-hidden="true">
    <div class="ee-modal__backdrop" data-ee-close></div>
    <form class="ee-modal__dialog" method="post" action="<?= $formAction ?>"
          role="dialog" aria-modal="true" aria-labelledby="eeLogTitle">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="log">
        <input type="hidden" name="focus_id" value="<?= (int)$focusId ?>">
        <input type="hidden" name="return_tab" value="<?= e($returnTab) ?>">

        <div class="ee-modal__header">
            <div>
                <span class="rc-eyebrow">New record</span>
                <h3 id="eeLogTitle">Log employer interaction</h3>
                <p>Record what was discussed and, if needed, schedule a follow-up.</p>
            </div>
            <button type="button" class="ee-modal__close" data-ee-close aria-label="Close"><i class="fas fa-xmark"></i></button>
        </div>

        <div class="ee-modal__body">

            <div class="ee-field">
                <label for="eeEmployer">Employer</label>
                <select class="ee-select" id="eeEmployer" name="employer_id" required data-ee-fill="employer_id">
                    <option value="">Select an employer…</option>
                    <?php foreach ($employerOptions as $eo): ?>
                        <option value="<?= (int)$eo['id'] ?>" <?= $focusId === (int)$eo['id'] ? 'selected' : '' ?>>
                            <?= e((string)$eo['name'] . ((string)$eo['status'] === 'inactive' ? ' (inactive)' : '')) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="ee-row2">
                <div class="ee-field">
                    <label for="eeContact">Spoke to (optional)</label>
                    <select class="ee-select" id="eeContact" name="contact_id" data-ee-fill="contact_id">
                        <option value="">No specific contact</option>
                        <?php foreach ($allContacts as $ct): ?>
                            <option value="<?= (int)$ct['id'] ?>" data-employer="<?= (int)$ct['employer_id'] ?>">
                                <?= e((string)$ct['full_name'] . ((string)$ct['job_title'] !== '' ? ' — ' . (string)$ct['job_title'] : '')) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ee-field">
                    <label for="eeReqSel">Regarding requirement (optional)</label>
                    <select class="ee-select" id="eeReqSel" name="requirement_id" data-ee-fill="requirement_id">
                        <option value="">General / not role-specific</option>
                        <?php foreach ($allReqOptions as $ro): ?>
                            <option value="<?= (int)$ro['id'] ?>" data-employer="<?= (int)$ro['employer_id'] ?>">
                                <?= e((string)$ro['title'] . ' (' . (EE_REQ_STATUSES[(string)$ro['status']] ?? rc_label((string)$ro['status'])) . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="ee-row2">
                <div class="ee-field">
                    <label for="eeStage">Recruitment stage</label>
                    <select class="ee-select" id="eeStage" name="stage" required data-ee-fill="stage">
                        <option value="">Select a stage…</option>
                        <?php foreach (EE_STAGES as $k => $label): ?>
                            <option value="<?= e($k) ?>"><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ee-field">
                    <label for="eeChannel">Channel</label>
                    <select class="ee-select" id="eeChannel" name="channel" required data-ee-fill="channel">
                        <option value="">Select a channel…</option>
                        <?php foreach (EE_CHANNELS as $k => $label): ?>
                            <option value="<?= e($k) ?>"><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="ee-row2">
                <div class="ee-field">
                    <label for="eeDirection">Who initiated?</label>
                    <select class="ee-select" id="eeDirection" name="direction" required data-ee-fill="direction">
                        <option value="">Select…</option>
                        <?php foreach (EE_DIRECTIONS as $k => $label): ?>
                            <option value="<?= e($k) ?>"><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ee-field">
                    <label for="eeOccurred">When</label>
                    <input class="ee-input" id="eeOccurred" type="datetime-local" name="occurred_at"
                           value="<?= e($nowLocal) ?>" max="<?= e($nowLocal) ?>" required data-ee-fill="occurred_at">
                </div>
            </div>

            <div class="ee-field">
                <label for="eeOutcome">Outcome</label>
                <select class="ee-select" id="eeOutcome" name="outcome" required data-ee-fill="outcome">
                    <option value="">Select an outcome…</option>
                    <?php foreach (EE_OUTCOMES as $k => $label): ?>
                        <option value="<?= e($k) ?>"><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="ee-field">
                <label for="eeSubject">Subject (optional)</label>
                <input class="ee-input" id="eeSubject" type="text" name="subject" maxlength="160" data-ee-fill="subject">
            </div>

            <div class="ee-field">
                <label for="eeSummary">Summary</label>
                <textarea class="ee-textarea" id="eeSummary" name="summary" maxlength="5000" required data-ee-fill="summary"
                          placeholder="What was discussed, agreed or changed? Capture any change to the brief."></textarea>
            </div>

            <div class="ee-sep">Follow-up (optional)</div>

            <div class="ee-row2">
                <div class="ee-field">
                    <label for="eeFollowAt">Follow up on</label>
                    <input class="ee-input" id="eeFollowAt" type="datetime-local" name="follow_up_at" min="<?= e($nowLocal) ?>" data-ee-fill="follow_up_at">
                </div>
                <div class="ee-field">
                    <label for="eeFollowNote">Purpose</label>
                    <input class="ee-input" id="eeFollowNote" type="text" name="follow_up_note" maxlength="255" placeholder="e.g. Chase shortlist feedback" data-ee-fill="follow_up_note">
                </div>
            </div>

            <label class="ee-check">
                <input type="checkbox" name="resolve_pending" value="1">
                <span>Mark my other pending follow-ups for this employer as completed</span>
            </label>
        </div>

        <div class="ee-modal__footer">
            <button type="button" class="rc-btn rc-btn--secondary" data-ee-close>Cancel</button>
            <button type="submit" class="rc-btn rc-btn--primary"><i class="fas fa-floppy-disk"></i> Save interaction</button>
        </div>
    </form>
</div>
<?php endif; ?>

<!-- ================================================================
     MODAL: COMPLETE / CANCEL FOLLOW-UP
================================================================ -->

<div class="ee-modal" id="eeCloseModal" aria-hidden="true">
    <div class="ee-modal__backdrop" data-ee-close></div>
    <form class="ee-modal__dialog" method="post" action="<?= $formAction ?>"
          role="dialog" aria-modal="true" aria-labelledby="eeCloseTitle" style="width:min(520px,100%)">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="complete_follow_up" data-ee-fill="action">
        <input type="hidden" name="focus_id" value="<?= (int)$focusId ?>">
        <input type="hidden" name="return_tab" value="<?= e($returnTab) ?>">
        <input type="hidden" name="follow_up_id" value="" data-ee-fill="follow_up_id">

        <div class="ee-modal__header">
            <div>
                <span class="rc-eyebrow">Follow-up</span>
                <h3 id="eeCloseTitle" data-ee-text="title">Complete follow-up</h3>
                <p data-ee-text="label"></p>
            </div>
            <button type="button" class="ee-modal__close" data-ee-close aria-label="Close"><i class="fas fa-xmark"></i></button>
        </div>

        <div class="ee-modal__body">
            <div class="ee-field">
                <label for="eeCloseNote">Note (optional)</label>
                <textarea class="ee-textarea" id="eeCloseNote" name="close_note" maxlength="255" style="min-height:84px"
                          placeholder="What happened?" data-ee-fill="close_note"></textarea>
            </div>
        </div>

        <div class="ee-modal__footer">
            <button type="button" class="rc-btn rc-btn--secondary" data-ee-close>Back</button>
            <button type="submit" class="rc-btn rc-btn--primary" data-ee-text="submit">Mark completed</button>
        </div>
    </form>
</div>

<!-- ================================================================
     MODAL: RESCHEDULE FOLLOW-UP
================================================================ -->

<div class="ee-modal" id="eeRescheduleModal" aria-hidden="true">
    <div class="ee-modal__backdrop" data-ee-close></div>
    <form class="ee-modal__dialog" method="post" action="<?= $formAction ?>"
          role="dialog" aria-modal="true" aria-labelledby="eeRescheduleTitle" style="width:min(520px,100%)">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="reschedule_follow_up">
        <input type="hidden" name="focus_id" value="<?= (int)$focusId ?>">
        <input type="hidden" name="return_tab" value="<?= e($returnTab) ?>">
        <input type="hidden" name="follow_up_id" value="" data-ee-fill="follow_up_id">

        <div class="ee-modal__header">
            <div>
                <span class="rc-eyebrow">Follow-up</span>
                <h3 id="eeRescheduleTitle">Reschedule follow-up</h3>
                <p data-ee-text="label"></p>
            </div>
            <button type="button" class="ee-modal__close" data-ee-close aria-label="Close"><i class="fas fa-xmark"></i></button>
        </div>

        <div class="ee-modal__body">
            <div class="ee-field">
                <label for="eeResWhen">New date &amp; time</label>
                <input class="ee-input" id="eeResWhen" type="datetime-local" name="follow_up_at"
                       min="<?= e($nowLocal) ?>" required data-ee-fill="follow_up_at">
            </div>
            <div class="ee-field">
                <label for="eeResNote">Purpose</label>
                <input class="ee-input" id="eeResNote" type="text" name="follow_up_note" maxlength="255" data-ee-fill="follow_up_note">
            </div>
        </div>

        <div class="ee-modal__footer">
            <button type="button" class="rc-btn rc-btn--secondary" data-ee-close>Back</button>
            <button type="submit" class="rc-btn rc-btn--primary">Save new date</button>
        </div>
    </form>
</div>

<script>
(function () {
    var openModal = null;

    function closeModal() {
        if (!openModal) return;
        openModal.classList.remove('is-open');
        openModal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('ee-modal-open');
        openModal = null;
    }

    /* Reset the form, then apply the payload supplied by the opening button. */
    function fillModal(modal, payload) {
        var form = modal.querySelector('form');
        if (form) form.reset();

        modal.querySelectorAll('[data-ee-lock]').forEach(function (el) {
            var key = el.getAttribute('data-ee-lock');
            el.disabled = !!payload[key];
        });

        modal.querySelectorAll('[data-ee-text]').forEach(function (el) {
            var key = el.getAttribute('data-ee-text');
            if (!el.hasAttribute('data-ee-default')) {
                el.setAttribute('data-ee-default', el.textContent);
            }
            el.textContent = (payload['_' + key] !== undefined)
                ? String(payload['_' + key])
                : el.getAttribute('data-ee-default');
        });

        Object.keys(payload).forEach(function (key) {
            if (key.charAt(0) === '_') return;
            var el = modal.querySelector('[data-ee-fill="' + key + '"]');
            if (!el) return;
            var val = payload[key];

            if (el.type === 'checkbox') {
                el.checked = !!val && val !== '0';
                return;
            }

            el.value = (val === null || val === undefined) ? '' : String(val);

            if (el.tagName === 'SELECT') {
                el.dispatchEvent(new Event('change'));
            }
        });
    }

    document.querySelectorAll('[data-ee-open]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var modal = document.getElementById(btn.getAttribute('data-ee-open'));
            if (!modal) return;

            closeModal();

            var payload = {};
            try {
                payload = JSON.parse(btn.getAttribute('data-ee-payload') || '{}') || {};
            } catch (err) {
                payload = {};
            }

            fillModal(modal, payload);

            modal.classList.add('is-open');
            modal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('ee-modal-open');
            openModal = modal;

            var first = (modal.id === 'eeLogModal' && btn.getAttribute('data-ee-focus') === 'follow')
                ? document.getElementById('eeFollowAt')
                : modal.querySelector('input:not([type=hidden]):not([disabled]), select:not([disabled]), textarea');
            if (first) first.focus();
        });
    });

    document.querySelectorAll('[data-ee-close]').forEach(function (el) {
        el.addEventListener('click', closeModal);
    });

    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape') closeModal();
    });

    /* Only list the selected employer's contacts and requirements. */
    function linkSelects(parentId, childId) {
        var parent = document.getElementById(parentId);
        var child  = document.getElementById(childId);
        if (!parent || !child) return;

        var all = Array.prototype.slice.call(child.options, 1);

        var sync = function () {
            var pid = parent.value;
            while (child.options.length > 1) child.remove(1);
            child.selectedIndex = 0;
            if (!pid) return;
            all.forEach(function (opt) {
                if (opt.getAttribute('data-employer') === pid) child.add(opt.cloneNode(true));
            });
        };

        parent.addEventListener('change', sync);
        sync();
    }

    linkSelects('eeEmployer', 'eeContact');
    linkSelects('eeEmployer', 'eeReqSel');

    <?php if ($autoOpenLog && $employerOptions): ?>
    var autoBtn = document.querySelector('[data-ee-open="eeLogModal"]');
    if (autoBtn) autoBtn.click();
    <?php endif; ?>
})();
</script>

<?php endif; ?>

<?php require __DIR__ . '/_layout_end.php'; ?>
