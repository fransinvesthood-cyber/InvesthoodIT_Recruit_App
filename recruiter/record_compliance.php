<?php

/**
 * recruiter/record_compliance.php
 *
 * Records, Decisions & Access Control.
 * Companion to document_compliance.php (which it only READS from; it never alters it).
 *
 *  1. Candidate records  - completeness checks, periodic verification, correction flags.
 *  2. Recruitment decisions - immutable register with rationale, four-eyes approval and
 *     compliance gates for offer / hire decisions.
 *  3. Hiring documents   - verified-document status is read from the dc_* tables and
 *     enforced as a gate; files are served only through an authorised, logged download.
 *  4. Authorised access  - module access levels (viewer / verifier / approver / admin)
 *     and a complete access log.
 */

require_once __DIR__ . '/../includes/bootstrap.php';

require_role('recruiter');

$user        = current_user();
$currentPage = 'record_compliance';
$pageTitle   = 'Records, Decisions & Access Control';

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

const RCX_STAGE_ORDER = [
    'submitted', 'under_review', 'shortlisted', 'assessment', 'interview_scheduled',
    'interview_completed', 'selected', 'offer_sent', 'offer_accepted',
];
const RCX_CLOSED_STATUSES   = ['draft', 'rejected', 'withdrawn', 'offer_declined'];
// Application statuses at which a recorded decision is expected to exist.
const RCX_DECISION_STATUSES = ['selected', 'offer_sent', 'offer_accepted', 'offer_declined', 'rejected'];

const RCX_REVIEW_MONTHS   = 12;     // a verified candidate record must be re-checked after this long
const RCX_EXPIRY_WARN     = 30;     // days
const RCX_APPROVAL_SLA    = 3;      // days a decision may wait for approval before it is flagged
const RCX_FOUR_EYES       = true;   // approver must be a different person from the decision maker
const RCX_MAX_BYTES_NOTE  = 2000;

const RCX_VIEWS  = ['overview', 'records', 'candidate', 'decisions', 'access'];
const RCX_LEVELS = ['viewer' => 1, 'verifier' => 2, 'approver' => 3, 'admin' => 4];
const RCX_LEVEL_LABELS = [
    'viewer'   => 'Viewer',
    'verifier' => 'Verifier',
    'approver' => 'Approver',
    'admin'    => 'Administrator',
];
const RCX_DECISIONS = [
    'advance' => 'Advance to next stage',
    'hold'    => 'Place on hold',
    'reject'  => 'Reject',
    'offer'   => 'Approve offer',
    'hire'    => 'Approve hire',
];
const RCX_PHONE_COLUMNS = ['phone', 'phone_number', 'mobile', 'mobile_number', 'contact_number'];

const RCX_CHIP_LABELS = [
    'verified'         => 'Verified',
    'stale'            => 'Review overdue',
    'correction'       => 'Needs correction',
    'incomplete'       => 'Incomplete',
    'unreviewed'       => 'Not reviewed',
    'pending_approval' => 'Awaiting approval',
    'approved'         => 'Approved',
    'returned'         => 'Returned',
    'pending'          => 'Awaiting verification',
    'rejected'         => 'Rejected',
    'expired'          => 'Expired',
    'expiring'         => 'Expiring soon',
    'active'           => 'Active',
    'inactive'         => 'Inactive',
];

/* ==================================================================
 | Helpers (all prefixed rcx_)
 * ==================================================================*/

/** Prepared SELECT returning all rows (empty array on any failure). */
function rcx_rows(mysqli $c, string $sql, string $types = '', array $params = []): array
{
    try {
        $st = $c->prepare($sql);
        if (!$st) {
            error_log('record_compliance.php prepare: ' . $c->error);
            return [];
        }
        if ($types !== '') $st->bind_param($types, ...$params);
        $st->execute();
        $res  = $st->get_result();
        $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
        $st->close();
        return $rows;
    } catch (Throwable $t) {
        error_log('record_compliance.php query: ' . $t->getMessage());
        return [];
    }
}

/** Prepared write. Returns ['ok' => bool, 'id' => insert id, 'rows' => affected rows]. */
function rcx_run(mysqli $c, string $sql, string $types = '', array $params = []): array
{
    $out = ['ok' => false, 'id' => 0, 'rows' => 0];
    try {
        $st = $c->prepare($sql);
        if (!$st) {
            error_log('record_compliance.php prepare: ' . $c->error);
            return $out;
        }
        if ($types !== '') $st->bind_param($types, ...$params);
        $out['ok']   = $st->execute();
        $out['id']   = (int)$st->insert_id;
        $out['rows'] = (int)$st->affected_rows;
        $st->close();
    } catch (Throwable $t) {
        error_log('record_compliance.php exec: ' . $t->getMessage());
    }
    return $out;
}

function rcx_columns(mysqli $c, string $table): array
{
    $out = [];
    try {
        $res = $c->query('SHOW COLUMNS FROM `' . str_replace('`', '', $table) . '`');
        if ($res) {
            while ($r = $res->fetch_assoc()) $out[] = (string)$r['Field'];
            $res->free();
        }
    } catch (Throwable $t) {
        error_log('record_compliance.php columns: ' . $t->getMessage());
    }
    return $out;
}

function rcx_ensure_schema(mysqli $c, ?string &$error): bool
{
    $ddl = [
        // One row per authorised person. No active row = no access to this module.
        'rcx_access_roles' => "CREATE TABLE IF NOT EXISTS rcx_access_roles (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id INT UNSIGNED NOT NULL,
            level VARCHAR(20) NOT NULL DEFAULT 'viewer',
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            granted_by INT UNSIGNED NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_rcx_role_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        'rcx_access_log' => "CREATE TABLE IF NOT EXISTS rcx_access_log (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id INT UNSIGNED NOT NULL,
            action VARCHAR(40) NOT NULL,
            entity VARCHAR(30) NOT NULL DEFAULT '',
            entity_id INT UNSIGNED NULL,
            candidate_id INT UNSIGNED NULL,
            detail VARCHAR(300) NOT NULL DEFAULT '',
            ip_address VARCHAR(45) NOT NULL DEFAULT '',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_rcx_log_created (created_at),
            KEY idx_rcx_log_cand (candidate_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        // History is kept: the newest row per candidate is the current review.
        'rcx_record_reviews' => "CREATE TABLE IF NOT EXISTS rcx_record_reviews (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            candidate_id INT UNSIGNED NOT NULL,
            status VARCHAR(20) NOT NULL,
            notes TEXT NULL,
            reviewed_by INT UNSIGNED NOT NULL,
            reviewed_at DATETIME NOT NULL,
            next_review_due DATE NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_rcx_rev_cand (candidate_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        // Decisions are never edited. An amendment is a new row that supersedes the old one.
        'rcx_decisions' => "CREATE TABLE IF NOT EXISTS rcx_decisions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            application_id INT UNSIGNED NOT NULL,
            candidate_id INT UNSIGNED NOT NULL,
            decision VARCHAR(20) NOT NULL,
            stage_at_decision VARCHAR(40) NOT NULL DEFAULT '',
            rationale TEXT NOT NULL,
            decided_by INT UNSIGNED NOT NULL,
            decided_at DATETIME NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending_approval',
            reviewed_by INT UNSIGNED NULL,
            reviewed_at DATETIME NULL,
            review_notes TEXT NULL,
            is_superseded TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_rcx_dec_app (application_id, is_superseded),
            KEY idx_rcx_dec_cand (candidate_id),
            KEY idx_rcx_dec_status (status, is_superseded)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];

    try {
        foreach ($ddl as $table => $sql) {
            if (rc_has_table($c, $table)) continue;
            if (!$c->query($sql)) {
                $error = 'Could not create ' . $table . ': ' . $c->error;
                error_log('record_compliance.php schema: ' . $error);
                return false;
            }
        }
        return true;
    } catch (Throwable $t) {
        $error = $t->getMessage();
        error_log('record_compliance.php schema: ' . $error);
        return false;
    }
}

function rcx_name(array $r): string
{
    $n = trim((string)($r['first_name'] ?? '') . ' ' . (string)($r['last_name'] ?? ''));
    return $n !== '' ? $n : 'Candidate';
}

function rcx_person(?string $first, ?string $last, string $fallback = '—'): string
{
    $n = trim((string)$first . ' ' . (string)$last);
    return $n !== '' ? $n : $fallback;
}

function rcx_fmt_date(?string $d): string
{
    $ts = $d ? strtotime($d) : false;
    return $ts ? date('d M Y', $ts) : '—';
}

function rcx_chip(string $state): string
{
    return '<span class="rx-chip rx-chip--' . e($state) . '">' . e(RCX_CHIP_LABELS[$state] ?? $state) . '</span>';
}

function rcx_back(string $view = 'overview', int $id = 0): string
{
    if (!in_array($view, RCX_VIEWS, true)) $view = 'overview';
    $q = $view === 'overview' ? '' : '?view=' . $view . ($id > 0 ? '&id=' . $id : '');
    return url('recruiter/record_compliance.php' . $q);
}

function rcx_log(mysqli $c, int $uid, string $action, string $entity, ?int $entityId, ?int $candidateId, string $detail): void
{
    rcx_run(
        $c,
        'INSERT INTO rcx_access_log (user_id, action, entity, entity_id, candidate_id, detail, ip_address)
         VALUES (?, ?, ?, ?, ?, ?, ?)',
        'issiiss',
        [$uid, $action, $entity, $entityId, $candidateId, mb_substr($detail, 0, 300), substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45)]
    );
}

function rcx_activity(mysqli $c, int $uid, string $type, string $text, int $recordId): void
{
    try {
        rc_activity($c, $uid, $type, $text, 'record_compliance', $recordId);
    } catch (Throwable $t) {
        error_log('record_compliance.php activity: ' . $t->getMessage());
    }
}

/**
 * Resolves the person's module access level.
 * First run only: when the module has no active administrator, the first recruiter to open it
 * becomes the administrator so the module can be configured. Everyone else needs a grant.
 */
function rcx_resolve_level(mysqli $c, int $uid, bool &$bootstrapped): ?string
{
    $r = rcx_rows($c, 'SELECT level FROM rcx_access_roles WHERE user_id = ? AND is_active = 1', 'i', [$uid]);
    if ($r && isset(RCX_LEVELS[(string)$r[0]['level']])) return (string)$r[0]['level'];

    $admins = rcx_rows($c, "SELECT COUNT(*) AS n FROM rcx_access_roles WHERE level = 'admin' AND is_active = 1");
    if ($admins && (int)$admins[0]['n'] === 0) {
        $res = rcx_run(
            $c,
            "INSERT INTO rcx_access_roles (user_id, level, is_active, granted_by) VALUES (?, 'admin', 1, ?)
             ON DUPLICATE KEY UPDATE level = 'admin', is_active = 1, granted_by = VALUES(granted_by)",
            'ii',
            [$uid, $uid]
        );
        if ($res['ok']) {
            $bootstrapped = true;
            rcx_log($c, $uid, 'access_bootstrap', 'access', $uid, null, 'First run: granted administrator access');
            return 'admin';
        }
    }
    return null;
}

function rcx_other_admins(mysqli $c, int $excludeUserId): int
{
    $r = rcx_rows($c, "SELECT COUNT(*) AS n FROM rcx_access_roles WHERE level = 'admin' AND is_active = 1 AND user_id <> ?", 'i', [$excludeUserId]);
    return (int)($r[0]['n'] ?? 0);
}

function rcx_user_rows(mysqli $c, array $ids, ?string $phoneCol): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($v) => $v > 0)));
    if (!$ids) return [];
    $in  = implode(',', $ids);
    $sel = $phoneCol !== null ? ', u.`' . $phoneCol . '` AS phone' : ", '' AS phone";
    return rcx_rows($c, "SELECT u.id, u.first_name, u.last_name, u.email $sel FROM users u WHERE u.id IN ($in)");
}

/** Candidates holding a verified, unexpired ID document. null = the check is not applicable. */
function rcx_identity_map(mysqli $c, array $ids, string $today): ?array
{
    if (!$ids || !rc_has_table($c, 'dc_documents') || !rc_has_table($c, 'dc_document_types')) return null;
    $t = rcx_rows($c, "SELECT id FROM dc_document_types WHERE code = 'id_document' AND is_active = 1 LIMIT 1");
    if (!$t) return null;
    $in  = implode(',', array_map('intval', $ids));
    $out = [];
    $rows = rcx_rows(
        $c,
        "SELECT DISTINCT candidate_id FROM dc_documents
         WHERE document_type_id = ? AND status = 'verified' AND is_archived = 0
           AND (expiry_date IS NULL OR expiry_date >= ?) AND candidate_id IN ($in)",
        'is',
        [(int)$t[0]['id'], $today]
    );
    foreach ($rows as $r) $out[(int)$r['candidate_id']] = true;
    return $out;
}

/**
 * Record state per candidate: user, current review, gaps (why it cannot be called verified), state.
 * $users: rows from rcx_user_rows() or the candidate list query (must contain id, names, email, phone).
 */
function rcx_record_states(mysqli $c, array $users, ?string $phoneCol, string $today): array
{
    if (!$users) return [];
    $ids = array_map(static fn($u) => (int)$u['id'], $users);
    $in  = implode(',', $ids);

    $reviews = [];
    $revRows = rcx_rows(
        $c,
        "SELECT r.* FROM rcx_record_reviews r
         WHERE r.id IN (SELECT MAX(id) FROM rcx_record_reviews WHERE candidate_id IN ($in) GROUP BY candidate_id)"
    );
    foreach ($revRows as $r) $reviews[(int)$r['candidate_id']] = $r;

    $idMap = rcx_identity_map($c, $ids, $today);

    $out = [];
    foreach ($users as $u) {
        $cid  = (int)$u['id'];
        $gaps = [];
        if (trim((string)($u['first_name'] ?? '')) === '') $gaps[] = 'First name';
        if (trim((string)($u['last_name'] ?? '')) === '')  $gaps[] = 'Last name';
        if (!filter_var(trim((string)($u['email'] ?? '')), FILTER_VALIDATE_EMAIL)) $gaps[] = 'Valid email address';
        if ($phoneCol !== null && trim((string)($u['phone'] ?? '')) === '') $gaps[] = 'Phone number';
        if ($idMap !== null && empty($idMap[$cid])) $gaps[] = 'Verified ID document';

        $rev = $reviews[$cid] ?? null;
        if ($rev && (string)$rev['status'] === 'needs_correction') $state = 'correction';
        elseif ($gaps)                                              $state = 'incomplete';
        elseif (!$rev)                                              $state = 'unreviewed';
        elseif (empty($rev['next_review_due']) || (string)$rev['next_review_due'] < $today) $state = 'stale';
        else                                                        $state = 'verified';

        $out[$cid] = ['user' => $u, 'review' => $rev, 'gaps' => $gaps, 'state' => $state];
    }
    return $out;
}

/** Names of mandatory documents not verified, for requirements due up to $stageCap. null = not assessable. */
function rcx_doc_gaps(mysqli $c, array $app, string $stageCap, string $today): ?array
{
    if (!rc_has_table($c, 'dc_requirements') || !rc_has_table($c, 'dc_documents') || !rc_has_table($c, 'dc_document_types')) return null;

    $types = [];
    foreach (rcx_rows($c, 'SELECT id, name FROM dc_document_types WHERE is_active = 1') as $t) $types[(int)$t['id']] = (string)$t['name'];

    $oid = (int)$app['opportunity_id'];
    $eff = [];
    foreach (rcx_rows($c, 'SELECT * FROM dc_requirements WHERE opportunity_id IN (0, ?)', 'i', [$oid]) as $rq) {
        $tid = (int)$rq['document_type_id'];
        if (!isset($types[$tid])) continue;
        if (!isset($eff[$tid]) || (int)$rq['opportunity_id'] !== 0) $eff[$tid] = $rq;
    }

    $capIdx = array_search($stageCap, RCX_STAGE_ORDER, true);
    $capIdx = ($capIdx === false) ? 0 : (int)$capIdx;

    $ok = [];
    $docs = rcx_rows($c, 'SELECT document_type_id, status, expiry_date FROM dc_documents WHERE candidate_id = ? AND is_archived = 0', 'i', [(int)$app['candidate_id']]);
    foreach ($docs as $d) {
        $expired = !empty($d['expiry_date']) && (string)$d['expiry_date'] < $today;
        if ((string)$d['status'] === 'verified' && !$expired) $ok[(int)$d['document_type_id']] = true;
    }

    $gaps = [];
    foreach ($eff as $tid => $rq) {
        if ((int)$rq['is_mandatory'] !== 1) continue;
        $nIdx = array_search((string)$rq['needed_by_stage'], RCX_STAGE_ORDER, true);
        $nIdx = ($nIdx === false) ? 0 : (int)$nIdx;
        if ($nIdx > $capIdx) continue;
        if (empty($ok[$tid])) $gaps[] = $types[$tid];
    }
    return $gaps;
}

function rcx_load_app(mysqli $c, bool $hasOpps, int $id): ?array
{
    $oppSel  = $hasOpps ? 'o.title AS opportunity_title' : "'' AS opportunity_title";
    $oppJoin = $hasOpps ? 'LEFT JOIN opportunities o ON o.id = a.opportunity_id' : '';
    $rows = rcx_rows(
        $c,
        "SELECT a.id, a.application_reference, a.candidate_id, a.opportunity_id, a.status,
                u.first_name, u.last_name, u.email, $oppSel
         FROM applications a
         LEFT JOIN users u ON u.id = a.candidate_id
         $oppJoin
         WHERE a.id = ?",
        'i',
        [$id]
    );
    return $rows[0] ?? null;
}

/** Reasons a decision cannot be recorded / approved. Only offer and hire decisions are gated. */
function rcx_blockers(mysqli $c, array $app, string $decision, ?string $phoneCol, string $today): array
{
    $out = [];
    if (!in_array($decision, ['offer', 'hire'], true)) return $out;

    $cap  = $decision === 'offer' ? 'offer_sent' : 'offer_accepted';
    $gaps = rcx_doc_gaps($c, $app, $cap, $today);
    if ($gaps === null) {
        $out[] = 'Document compliance data is not available. Open Document Compliance once so its tables are created.';
    } elseif ($gaps) {
        $out[] = 'Mandatory documents are not verified: ' . implode(', ', $gaps) . '.';
    }

    if ($decision === 'hire') {
        $cid   = (int)$app['candidate_id'];
        $users = rcx_user_rows($c, [$cid], $phoneCol);
        $st    = $users ? (rcx_record_states($c, $users, $phoneCol, $today)[$cid] ?? null) : null;
        if (!$st || $st['state'] !== 'verified') {
            $out[] = 'The candidate record must be verified before a hire is approved (currently: '
                . strtolower(RCX_CHIP_LABELS[$st['state'] ?? 'unreviewed']) . ').';
        }
    }
    return $out;
}

function rcx_doc_state(array $d, string $today, string $warnDate): string
{
    if ((string)$d['status'] === 'rejected') return 'rejected';
    $exp = $d['expiry_date'] ?? null;
    if ($exp && (string)$exp < $today) return 'expired';
    if ((string)$d['status'] === 'verified') return ($exp && (string)$exp <= $warnDate) ? 'expiring' : 'verified';
    return 'pending';
}

function rcx_storage_dir(): string
{
    return defined('DC_STORAGE_DIR') ? rtrim((string)DC_STORAGE_DIR, '/\\') : dirname(__DIR__) . '/storage/candidate_documents';
}

/* ==================================================================
 | Schema + access
 * ==================================================================*/

$schemaError = null;
$schemaReady = rcx_ensure_schema($conn, $schemaError);
$hasApps     = rc_has_table($conn, 'applications');
$hasOpps     = rc_has_table($conn, 'opportunities');
$hasDocs     = rc_has_table($conn, 'dc_documents') && rc_has_table($conn, 'dc_document_types');
$ready       = $schemaReady && $hasApps;

$today    = date('Y-m-d');
$now      = date('Y-m-d H:i:s');
$warnDate = date('Y-m-d', strtotime('+' . RCX_EXPIRY_WARN . ' days'));

$userCols = $ready ? rcx_columns($conn, 'users') : [];
$phoneCol = null;
foreach (RCX_PHONE_COLUMNS as $pc) {
    if (in_array($pc, $userCols, true)) { $phoneCol = $pc; break; }
}

$myLevel      = null;
$bootstrapped = false;
if ($ready) {
    $myLevel = rcx_resolve_level($conn, $recruiterId, $bootstrapped);
}
$authorized = $ready && $myLevel !== null;
$myRank     = $authorized ? RCX_LEVELS[$myLevel] : 0;

if ($ready && !$authorized) {
    rcx_log($conn, $recruiterId, 'access_denied', 'module', null, null, 'Attempted to open Records, Decisions & Access Control');
    if ($_SERVER['REQUEST_METHOD'] === 'POST' || isset($_GET['download'])) {
        http_response_code(403);
        exit('You are not authorised to use this module.');
    }
}

/* ==================================================================
 | Authorised, logged document download
 * ==================================================================*/

if ($authorized && isset($_GET['download'])) {
    $docId = (int)$_GET['download'];
    $d     = $hasDocs ? (rcx_rows($conn, 'SELECT * FROM dc_documents WHERE id = ?', 'i', [$docId])[0] ?? null) : null;
    $path  = $d && !empty($d['stored_name']) ? rcx_storage_dir() . '/' . basename((string)$d['stored_name']) : '';
    if (!$d || $path === '' || !is_file($path)) {
        http_response_code(404);
        exit('Document file not found.');
    }
    rcx_log($conn, $recruiterId, 'document_download', 'document', $docId, (int)$d['candidate_id'], 'Downloaded ' . (string)$d['original_name']);
    $safe = preg_replace('/[^A-Za-z0-9._ -]/', '_', (string)($d['original_name'] ?: 'document'));
    header('Content-Type: ' . ((string)$d['mime_type'] ?: 'application/octet-stream'));
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: attachment; filename="' . $safe . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($path);
    exit;
}

/* ==================================================================
 | POST handling (post -> redirect -> get)
 * ==================================================================*/

if ($authorized && $_SERVER['REQUEST_METHOD'] === 'POST') {

    rc_verify_csrf();

    $action = trim((string)($_POST['action'] ?? ''));
    $rv     = (string)($_POST['rv'] ?? 'overview');
    $rid    = (int)($_POST['rid'] ?? 0);

    $needRank = ['review_record' => 2, 'record_decision' => 2, 'review_decision' => 3, 'grant_access' => 4, 'update_access' => 4];

    try {
        if (!isset($needRank[$action])) {
            rc_flash('danger', 'Unknown action.');
        } elseif ($myRank < $needRank[$action]) {
            rcx_log($conn, $recruiterId, 'access_denied', 'action', null, null, 'Not permitted: ' . $action);
            rc_flash('danger', 'You are not authorised to do that. Your access level is ' . RCX_LEVEL_LABELS[$myLevel] . '.');
        }

        /* -------------------- Verify / flag a candidate record -------------------- */
        elseif ($action === 'review_record') {

            $cid     = (int)($_POST['candidate_id'] ?? 0);
            $outcome = (string)($_POST['outcome'] ?? '');
            $notes   = trim((string)($_POST['notes'] ?? ''));
            $errors  = [];

            $users = rcx_user_rows($conn, [$cid], $phoneCol);
            $has   = $users ? rcx_rows($conn, "SELECT COUNT(*) AS n FROM applications WHERE candidate_id = ? AND status <> 'draft'", 'i', [$cid]) : [];
            $st    = ($users && (int)($has[0]['n'] ?? 0) > 0) ? (rcx_record_states($conn, $users, $phoneCol, $today)[$cid] ?? null) : null;

            if (!$st) $errors[] = 'Candidate not found.';
            if (!in_array($outcome, ['verify', 'flag'], true)) $errors[] = 'Please choose verify or flag for correction.';
            if (mb_strlen($notes) > RCX_MAX_BYTES_NOTE) $errors[] = 'Notes are too long (' . RCX_MAX_BYTES_NOTE . ' characters max).';
            if ($outcome === 'flag' && mb_strlen($notes) < 10) $errors[] = 'Please describe what must be corrected (at least 10 characters).';
            if ($st && $outcome === 'verify' && $st['gaps']) {
                $errors[] = 'The record cannot be verified yet. Missing: ' . implode(', ', $st['gaps']) . '.';
            }

            if ($errors) {
                rc_flash('danger', implode(' ', $errors));
            } else {
                $status = $outcome === 'verify' ? 'verified' : 'needs_correction';
                $due    = $outcome === 'verify' ? date('Y-m-d', strtotime('+' . RCX_REVIEW_MONTHS . ' months')) : null;
                $r = rcx_run(
                    $conn,
                    'INSERT INTO rcx_record_reviews (candidate_id, status, notes, reviewed_by, reviewed_at, next_review_due)
                     VALUES (?, ?, ?, ?, ?, ?)',
                    'ississ',
                    [$cid, $status, $notes !== '' ? $notes : null, $recruiterId, $now, $due]
                );
                if ($r['ok']) {
                    rcx_log($conn, $recruiterId, 'record_' . ($outcome === 'verify' ? 'verified' : 'flagged'), 'candidate', $cid, $cid,
                        ($outcome === 'verify' ? 'Verified record' : 'Flagged for correction') . ($notes !== '' ? ': ' . $notes : ''));
                    rcx_activity($conn, $recruiterId, 'record_' . $status, ucfirst($outcome === 'verify' ? 'verified' : 'flagged') . ' record of ' . rcx_name($st['user']), $r['id']);
                    rc_flash('success', $outcome === 'verify'
                        ? 'Record verified. Next review due ' . rcx_fmt_date($due) . '.'
                        : 'Record flagged for correction.');
                } else {
                    rc_flash('danger', 'The review could not be saved.');
                }
            }
        }

        /* -------------------- Record a recruitment decision -------------------- */
        elseif ($action === 'record_decision') {

            $appId     = (int)($_POST['application_id'] ?? 0);
            $decision  = (string)($_POST['decision'] ?? '');
            $rationale = trim((string)($_POST['rationale'] ?? ''));
            $app       = $appId > 0 ? rcx_load_app($conn, $hasOpps, $appId) : null;
            $errors    = [];

            if (!$app) $errors[] = 'Application not found.';
            elseif ((string)$app['status'] === 'draft') $errors[] = 'A decision cannot be recorded on a draft application.';
            if (!isset(RCX_DECISIONS[$decision])) $errors[] = 'Please choose a decision.';
            if (mb_strlen($rationale) < 20) $errors[] = 'Please give the rationale for the decision (at least 20 characters).';
            if (mb_strlen($rationale) > RCX_MAX_BYTES_NOTE) $errors[] = 'The rationale is too long (' . RCX_MAX_BYTES_NOTE . ' characters max).';
            if ($app && isset(RCX_DECISIONS[$decision])) {
                foreach (rcx_blockers($conn, $app, $decision, $phoneCol, $today) as $b) $errors[] = $b;
            }

            if ($errors) {
                rc_flash('danger', implode(' ', $errors));
            } else {
                $cid = (int)$app['candidate_id'];
                $r = rcx_run(
                    $conn,
                    'INSERT INTO rcx_decisions (application_id, candidate_id, decision, stage_at_decision, rationale, decided_by, decided_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?)',
                    'iisssis',
                    [$appId, $cid, $decision, (string)$app['status'], $rationale, $recruiterId, $now]
                );
                if ($r['ok']) {
                    rcx_run($conn, 'UPDATE rcx_decisions SET is_superseded = 1 WHERE application_id = ? AND id <> ? AND is_superseded = 0', 'ii', [$appId, $r['id']]);
                    rcx_log($conn, $recruiterId, 'decision_recorded', 'decision', $r['id'], $cid, RCX_DECISIONS[$decision] . ' on application #' . $appId);
                    rcx_activity($conn, $recruiterId, 'decision_recorded', RCX_DECISIONS[$decision] . ' recorded for ' . rcx_name($app), $r['id']);
                    rc_flash('success', 'Decision recorded. It now awaits approval' . (RCX_FOUR_EYES ? ' by another authorised approver.' : '.'));
                } else {
                    rc_flash('danger', 'The decision could not be saved.');
                }
            }
        }

        /* -------------------- Approve / return a decision -------------------- */
        elseif ($action === 'review_decision') {

            $decId   = (int)($_POST['decision_id'] ?? 0);
            $outcome = (string)($_POST['outcome'] ?? '');
            $notes   = trim((string)($_POST['notes'] ?? ''));
            $dec     = rcx_rows($conn, "SELECT * FROM rcx_decisions WHERE id = ? AND is_superseded = 0 AND status = 'pending_approval'", 'i', [$decId])[0] ?? null;
            $errors  = [];

            if (!$dec) $errors[] = 'Decision not found or no longer awaiting approval.';
            if (!in_array($outcome, ['approve', 'return'], true)) $errors[] = 'Please choose approve or return.';
            if (mb_strlen($notes) > RCX_MAX_BYTES_NOTE) $errors[] = 'Notes are too long (' . RCX_MAX_BYTES_NOTE . ' characters max).';
            if ($outcome === 'return' && mb_strlen($notes) < 10) $errors[] = 'Please explain why the decision is returned (at least 10 characters).';
            if ($dec && RCX_FOUR_EYES && (int)$dec['decided_by'] === $recruiterId) {
                $errors[] = 'You recorded this decision, so another approver must review it.';
            }
            if ($dec && $outcome === 'approve') {
                $app = rcx_load_app($conn, $hasOpps, (int)$dec['application_id']);
                if (!$app) {
                    $errors[] = 'The application no longer exists.';
                } else {
                    foreach (rcx_blockers($conn, $app, (string)$dec['decision'], $phoneCol, $today) as $b) $errors[] = $b;
                }
            }

            if ($errors) {
                rc_flash('danger', implode(' ', $errors));
            } else {
                $new = $outcome === 'approve' ? 'approved' : 'returned';
                $r = rcx_run(
                    $conn,
                    "UPDATE rcx_decisions SET status = ?, reviewed_by = ?, reviewed_at = ?, review_notes = ?
                     WHERE id = ? AND status = 'pending_approval'",
                    'sissi',
                    [$new, $recruiterId, $now, $notes !== '' ? $notes : null, $decId]
                );
                if ($r['ok'] && $r['rows'] > 0) {
                    rcx_log($conn, $recruiterId, 'decision_' . $new, 'decision', $decId, (int)$dec['candidate_id'],
                        ucfirst($new) . ' ' . (RCX_DECISIONS[(string)$dec['decision']] ?? 'decision') . ($notes !== '' ? ': ' . $notes : ''));
                    rcx_activity($conn, $recruiterId, 'decision_' . $new, ucfirst($new) . ' decision #' . $decId, $decId);
                    rc_flash('success', $new === 'approved' ? 'Decision approved.' : 'Decision returned to the recruiter.');
                } else {
                    rc_flash('danger', 'The review could not be saved.');
                }
            }
        }

        /* -------------------- Grant access -------------------- */
        elseif ($action === 'grant_access') {

            $email  = trim((string)($_POST['email'] ?? ''));
            $level  = (string)($_POST['level'] ?? '');
            $errors = [];
            $target = null;

            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address.';
            if (!isset(RCX_LEVELS[$level])) $errors[] = 'Please choose an access level.';
            if (!$errors) {
                $target = rcx_rows($conn, 'SELECT id, first_name, last_name FROM users WHERE email = ? LIMIT 1', 's', [$email])[0] ?? null;
                if (!$target) $errors[] = 'No user with that email address was found.';
            }
            if ($target && (int)$target['id'] === $recruiterId && $level !== 'admin' && rcx_other_admins($conn, $recruiterId) === 0) {
                $errors[] = 'At least one active administrator must remain.';
            }

            if ($errors) {
                rc_flash('danger', implode(' ', $errors));
            } else {
                $tid = (int)$target['id'];
                $r = rcx_run(
                    $conn,
                    'INSERT INTO rcx_access_roles (user_id, level, is_active, granted_by) VALUES (?, ?, 1, ?)
                     ON DUPLICATE KEY UPDATE level = VALUES(level), is_active = 1, granted_by = VALUES(granted_by)',
                    'isi',
                    [$tid, $level, $recruiterId]
                );
                if ($r['ok']) {
                    rcx_log($conn, $recruiterId, 'access_grant', 'access', $tid, null, 'Granted ' . RCX_LEVEL_LABELS[$level] . ' to ' . rcx_person($target['first_name'], $target['last_name'], $email));
                    rc_flash('success', rcx_person($target['first_name'], $target['last_name'], $email) . ' now has ' . RCX_LEVEL_LABELS[$level] . ' access.');
                } else {
                    rc_flash('danger', 'Access could not be saved.');
                }
            }
            $rv = 'access';
        }

        /* -------------------- Change / revoke / restore access -------------------- */
        elseif ($action === 'update_access') {

            $tid    = (int)($_POST['user_id'] ?? 0);
            $op     = (string)($_POST['op'] ?? '');
            $level  = (string)($_POST['level'] ?? '');
            $role   = rcx_rows($conn, 'SELECT * FROM rcx_access_roles WHERE user_id = ?', 'i', [$tid])[0] ?? null;
            $errors = [];

            if (!$role) $errors[] = 'Access record not found.';
            if (!in_array($op, ['set_level', 'deactivate', 'activate'], true)) $errors[] = 'Unknown change.';
            if ($op === 'set_level' && !isset(RCX_LEVELS[$level])) $errors[] = 'Please choose an access level.';
            if ($role && !$errors) {
                $isActiveAdmin = (string)$role['level'] === 'admin' && (int)$role['is_active'] === 1;
                $losesAdmin    = ($op === 'deactivate' && $isActiveAdmin) || ($op === 'set_level' && $level !== 'admin' && $isActiveAdmin);
                if ($losesAdmin && rcx_other_admins($conn, $tid) === 0) $errors[] = 'At least one active administrator must remain.';
            }

            if ($errors) {
                rc_flash('danger', implode(' ', $errors));
            } else {
                if ($op === 'set_level') {
                    rcx_run($conn, 'UPDATE rcx_access_roles SET level = ?, granted_by = ? WHERE user_id = ?', 'sii', [$level, $recruiterId, $tid]);
                    rcx_log($conn, $recruiterId, 'access_change', 'access', $tid, null, 'Changed access level to ' . RCX_LEVEL_LABELS[$level]);
                    rc_flash('success', 'Access level updated.');
                } else {
                    $active = $op === 'activate' ? 1 : 0;
                    rcx_run($conn, 'UPDATE rcx_access_roles SET is_active = ?, granted_by = ? WHERE user_id = ?', 'iii', [$active, $recruiterId, $tid]);
                    rcx_log($conn, $recruiterId, $active ? 'access_restore' : 'access_revoke', 'access', $tid, null, ($active ? 'Restored' : 'Revoked') . ' access');
                    rc_flash('success', $active ? 'Access restored.' : 'Access revoked.');
                }
            }
            $rv = 'access';
        }

    } catch (Throwable $t) {
        error_log('record_compliance.php POST: ' . $t->getMessage());
        rc_flash('danger', 'Something went wrong while saving. Please try again.');
    }

    header('Location: ' . rcx_back($rv, $rid));
    exit;
}

/* ==================================================================
 | Page data
 * ==================================================================*/

$view = (string)($_GET['view'] ?? 'overview');
if (!in_array($view, RCX_VIEWS, true)) $view = 'overview';
$viewId = (int)($_GET['id'] ?? 0);
if ($view === 'candidate' && $viewId <= 0) $view = 'records';
if ($view === 'access' && $myRank < 4) $view = 'overview';

$filters = [
    'q'        => trim((string)($_GET['q'] ?? '')),
    'state'    => (string)($_GET['state'] ?? 'all'),
    'status'   => (string)($_GET['status'] ?? 'all'),
    'decision' => (string)($_GET['decision'] ?? 'all'),
    'history'  => !empty($_GET['history']) ? 1 : 0,
];
if (!in_array($filters['state'], ['all', 'attention', 'verified', 'stale', 'correction', 'incomplete', 'unreviewed'], true)) $filters['state'] = 'all';
if (!in_array($filters['status'], ['all', 'pending_approval', 'approved', 'returned'], true)) $filters['status'] = 'all';
if ($filters['decision'] !== 'all' && !isset(RCX_DECISIONS[$filters['decision']])) $filters['decision'] = 'all';

$candidates   = [];
$states       = [];
$recMetrics   = ['total' => 0, 'verified' => 0, 'stale' => 0, 'correction' => 0, 'incomplete' => 0, 'unreviewed' => 0];
$decMetrics   = ['pending' => 0, 'late' => 0, 'missing' => 0, 'conflicts' => 0];
$docMetrics   = ['pending' => 0, 'expired' => 0, 'expiring' => 0];
$missing      = [];
$conflicts    = [];
$decisionRows = [];
$appOptions   = [];
$cand         = null;      // candidate detail
$candApps     = [];
$candDecs     = [];
$candDocs     = [];
$candReviews  = [];
$roles        = [];
$logRows      = [];

$closedMarks = implode(',', array_fill(0, count(RCX_CLOSED_STATUSES), '?'));
$closedTypes = str_repeat('s', count(RCX_CLOSED_STATUSES));

if ($authorized) {

    // Candidate list + record state (all views: feeds the tab counters).
    $phoneSel = $phoneCol !== null ? ', u.`' . $phoneCol . '` AS phone' : ", '' AS phone";
    $phoneGrp = $phoneCol !== null ? ', u.`' . $phoneCol . '`' : '';
    $candidates = rcx_rows(
        $conn,
        "SELECT u.id, u.first_name, u.last_name, u.email $phoneSel,
                COUNT(a.id) AS app_count,
                SUM(CASE WHEN a.status IN ($closedMarks) THEN 0 ELSE 1 END) AS active_count,
                MAX(a.id) AS last_app
         FROM users u
         JOIN applications a ON a.candidate_id = u.id
         WHERE a.status <> 'draft'
         GROUP BY u.id, u.first_name, u.last_name, u.email $phoneGrp
         ORDER BY last_app DESC
         LIMIT 1000",
        $closedTypes,
        RCX_CLOSED_STATUSES
    );
    $states = rcx_record_states($conn, $candidates, $phoneCol, $today);
    foreach ($states as $st) {
        $recMetrics['total']++;
        $recMetrics[$st['state']]++;
    }

    // Decision metrics.
    $cutoff = date('Y-m-d H:i:s', strtotime('-' . RCX_APPROVAL_SLA . ' days'));
    $pc = rcx_rows(
        $conn,
        "SELECT COUNT(*) AS n, COALESCE(SUM(decided_at < ?), 0) AS late
         FROM rcx_decisions WHERE is_superseded = 0 AND status = 'pending_approval'",
        's',
        [$cutoff]
    );
    $decMetrics['pending'] = (int)($pc[0]['n'] ?? 0);
    $decMetrics['late']    = (int)($pc[0]['late'] ?? 0);

    $decMarks = implode(',', array_fill(0, count(RCX_DECISION_STATUSES), '?'));
    $decTypes = str_repeat('s', count(RCX_DECISION_STATUSES));
    $oppSel   = $hasOpps ? 'o.title AS opportunity_title' : "'' AS opportunity_title";
    $oppJoin  = $hasOpps ? 'LEFT JOIN opportunities o ON o.id = a.opportunity_id' : '';

    $mc = rcx_rows(
        $conn,
        "SELECT COUNT(*) AS n FROM applications a
         WHERE a.status IN ($decMarks)
           AND NOT EXISTS (SELECT 1 FROM rcx_decisions d WHERE d.application_id = a.id AND d.is_superseded = 0 AND d.status <> 'returned')",
        $decTypes,
        RCX_DECISION_STATUSES
    );
    $decMetrics['missing'] = (int)($mc[0]['n'] ?? 0);

    if (in_array($view, ['overview'], true)) {
        $missing = rcx_rows(
            $conn,
            "SELECT a.id, a.application_reference, a.candidate_id, a.status, u.first_name, u.last_name, $oppSel
             FROM applications a
             LEFT JOIN users u ON u.id = a.candidate_id
             $oppJoin
             WHERE a.status IN ($decMarks)
               AND NOT EXISTS (SELECT 1 FROM rcx_decisions d WHERE d.application_id = a.id AND d.is_superseded = 0 AND d.status <> 'returned')
             ORDER BY a.id DESC
             LIMIT 25",
            $decTypes,
            RCX_DECISION_STATUSES
        );
    }

    $conflictSql = "FROM rcx_decisions d
         JOIN applications a ON a.id = d.application_id
         LEFT JOIN users u ON u.id = d.candidate_id
         WHERE d.is_superseded = 0 AND d.status <> 'returned'
           AND ( (d.decision = 'reject' AND a.status NOT IN ($closedMarks))
              OR (d.decision IN ('advance', 'offer', 'hire') AND a.status IN ('rejected', 'withdrawn')) )";
    $cc = rcx_rows($conn, "SELECT COUNT(*) AS n $conflictSql", $closedTypes, RCX_CLOSED_STATUSES);
    $decMetrics['conflicts'] = (int)($cc[0]['n'] ?? 0);
    if ($view === 'overview') {
        $conflicts = rcx_rows(
            $conn,
            "SELECT d.id AS decision_id, d.decision, d.status AS decision_status, a.id AS application_id, a.status AS app_status,
                    a.application_reference, a.candidate_id, u.first_name, u.last_name $conflictSql
             ORDER BY d.id DESC LIMIT 25",
            $closedTypes,
            RCX_CLOSED_STATUSES
        );
    }

    // Document metrics (read-only from the document compliance tables).
    if ($hasDocs) {
        $dm = rcx_rows(
            $conn,
            "SELECT COALESCE(SUM(status = 'pending'), 0) AS pending,
                    COALESCE(SUM(status = 'verified' AND expiry_date IS NOT NULL AND expiry_date < ?), 0) AS expired,
                    COALESCE(SUM(status = 'verified' AND expiry_date IS NOT NULL AND expiry_date >= ? AND expiry_date <= ?), 0) AS expiring
             FROM dc_documents WHERE is_archived = 0",
            'sss',
            [$today, $today, $warnDate]
        );
        $docMetrics = [
            'pending'  => (int)($dm[0]['pending'] ?? 0),
            'expired'  => (int)($dm[0]['expired'] ?? 0),
            'expiring' => (int)($dm[0]['expiring'] ?? 0),
        ];
    }

    // Records list filter.
    if ($view === 'records') {
        $list = [];
        foreach ($candidates as $row) {
            $cid = (int)$row['id'];
            $st  = $states[$cid];
            if ($filters['state'] === 'attention' && $st['state'] === 'verified') continue;
            if (!in_array($filters['state'], ['all', 'attention'], true) && $st['state'] !== $filters['state']) continue;
            if ($filters['q'] !== '') {
                $hay = strtolower(implode(' ', [rcx_name($row), (string)$row['email']]));
                if (!str_contains($hay, strtolower($filters['q']))) continue;
            }
            $list[] = $row;
        }
        $candidates = $list;
    }

    // Decision register.
    if ($view === 'decisions') {
        $where = ['1 = 1']; $dt = ''; $dp = [];
        if (!$filters['history']) $where[] = 'd.is_superseded = 0';
        if ($filters['status'] !== 'all')   { $where[] = 'd.status = ?';   $dt .= 's'; $dp[] = $filters['status']; }
        if ($filters['decision'] !== 'all') { $where[] = 'd.decision = ?'; $dt .= 's'; $dp[] = $filters['decision']; }
        if ($filters['q'] !== '') {
            $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
            $where[] = '(u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR a.application_reference LIKE ?)';
            $dt .= 'ssss'; array_push($dp, $like, $like, $like, $like);
        }
        $decisionRows = rcx_rows(
            $conn,
            "SELECT d.*, u.first_name, u.last_name, u.email, a.application_reference, a.status AS app_status, $oppSel,
                    du.first_name AS df, du.last_name AS dl, ru.first_name AS rf, ru.last_name AS rl
             FROM rcx_decisions d
             JOIN applications a ON a.id = d.application_id
             LEFT JOIN users u ON u.id = d.candidate_id
             LEFT JOIN users du ON du.id = d.decided_by
             LEFT JOIN users ru ON ru.id = d.reviewed_by
             $oppJoin
             WHERE " . implode(' AND ', $where) . '
             ORDER BY d.id DESC LIMIT 300',
            $dt,
            $dp
        );
    }

    // Application choices for the "record decision" dialog.
    if (in_array($view, ['overview', 'decisions', 'candidate'], true)) {
        $appOptions = rcx_rows(
            $conn,
            "SELECT a.id, a.application_reference, a.status, u.first_name, u.last_name, $oppSel
             FROM applications a
             LEFT JOIN users u ON u.id = a.candidate_id
             $oppJoin
             WHERE a.status <> 'draft'
             ORDER BY a.id DESC LIMIT 500"
        );
    }

    // Candidate detail.
    if ($view === 'candidate') {
        $uRows = rcx_user_rows($conn, [$viewId], $phoneCol);
        $has   = $uRows ? rcx_rows($conn, "SELECT COUNT(*) AS n FROM applications WHERE candidate_id = ? AND status <> 'draft'", 'i', [$viewId]) : [];
        if ($uRows && (int)($has[0]['n'] ?? 0) > 0) {
            $cand = rcx_record_states($conn, $uRows, $phoneCol, $today)[$viewId] ?? null;
        }
        if ($cand) {
            rcx_log($conn, $recruiterId, 'record_view', 'candidate', $viewId, $viewId, 'Opened candidate record');
            $candReviews = rcx_rows(
                $conn,
                'SELECT r.*, u.first_name, u.last_name FROM rcx_record_reviews r LEFT JOIN users u ON u.id = r.reviewed_by
                 WHERE r.candidate_id = ? ORDER BY r.id DESC LIMIT 50',
                'i',
                [$viewId]
            );
            $candApps = rcx_rows(
                $conn,
                "SELECT a.id, a.application_reference, a.status, $oppSel
                 FROM applications a $oppJoin WHERE a.candidate_id = ? AND a.status <> 'draft' ORDER BY a.id DESC",
                'i',
                [$viewId]
            );
            $candDecs = rcx_rows(
                $conn,
                'SELECT d.*, du.first_name AS df, du.last_name AS dl, ru.first_name AS rf, ru.last_name AS rl
                 FROM rcx_decisions d
                 LEFT JOIN users du ON du.id = d.decided_by
                 LEFT JOIN users ru ON ru.id = d.reviewed_by
                 WHERE d.candidate_id = ? ORDER BY d.id DESC',
                'i',
                [$viewId]
            );
            if ($hasDocs) {
                $candDocs = rcx_rows(
                    $conn,
                    'SELECT d.*, t.name AS type_name FROM dc_documents d JOIN dc_document_types t ON t.id = d.document_type_id
                     WHERE d.candidate_id = ? AND d.is_archived = 0 ORDER BY d.id DESC',
                    'i',
                    [$viewId]
                );
            }
        }
    }

    // Access control (administrators only).
    if ($view === 'access') {
        $roles = rcx_rows(
            $conn,
            'SELECT r.*, u.first_name, u.last_name, u.email, g.first_name AS gf, g.last_name AS gl
             FROM rcx_access_roles r
             LEFT JOIN users u ON u.id = r.user_id
             LEFT JOIN users g ON g.id = r.granted_by
             ORDER BY r.is_active DESC, r.level, u.last_name, u.first_name'
        );
        $logRows = rcx_rows(
            $conn,
            'SELECT l.*, u.first_name, u.last_name, c.first_name AS cf, c.last_name AS cl
             FROM rcx_access_log l
             LEFT JOIN users u ON u.id = l.user_id
             LEFT JOIN users c ON c.id = l.candidate_id
             ORDER BY l.id DESC LIMIT 200'
        );
    }
}

$csrf = rc_csrf();
$self = url('recruiter/record_compliance.php');

$flashes = render_flashes();
require __DIR__ . '/_layout_start.php';
?>
<style>
.rx-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-bottom:18px}
.rx-stat{padding:16px 18px;border-radius:16px;background:rgba(127,127,127,.08);border:1px solid rgba(127,127,127,.18);color:inherit;text-decoration:none;display:block}
.rx-stat strong{display:block;font-size:26px;line-height:1}
.rx-stat span{display:block;margin-top:7px;font-size:13px;font-weight:600}
.rx-stat small{display:block;margin-top:4px;font-size:11px;opacity:.6}
.rx-stat--bad strong{color:#dc2626}.rx-stat--warn strong{color:#d97706}.rx-stat--good strong{color:#059669}
.rx-tabs{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:18px;border-bottom:1px solid rgba(127,127,127,.2)}
.rx-tab{padding:10px 14px;border-radius:10px 10px 0 0;font-size:14px;font-weight:600;color:inherit;text-decoration:none;opacity:.7;border-bottom:3px solid transparent}
.rx-tab:hover{opacity:1}.rx-tab.is-active{opacity:1;border-bottom-color:#2454d8}
.rx-tab em{font-style:normal;font-size:11px;font-weight:700;margin-left:6px;padding:1px 7px;border-radius:999px;background:rgba(127,127,127,.18)}
.rx-tab em.is-alert{background:#dc2626;color:#fff}
.rx-toolbar{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;margin-bottom:16px}
.rx-toolbar label,.rx-field label{display:flex;flex-direction:column;gap:6px;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;opacity:.85}
.rx-input,.rx-select,.rx-textarea{box-sizing:border-box;padding:9px 11px;border-radius:10px;border:1px solid rgba(127,127,127,.35);background:transparent;color:inherit;font:inherit;min-width:180px;font-size:14px;font-weight:400;text-transform:none;letter-spacing:0}
.rx-textarea{width:100%;min-height:90px;resize:vertical}
.rx-select option{color:#172b4d}
.rx-cell small{display:block;opacity:.65;margin-top:3px;font-size:12px}
.rx-chip{display:inline-block;padding:3px 10px;border-radius:999px;font-size:11px;font-weight:700;white-space:nowrap}
.rx-chip--verified,.rx-chip--approved,.rx-chip--active{background:rgba(5,150,105,.15);color:#047857}
.rx-chip--pending,.rx-chip--pending_approval,.rx-chip--unreviewed{background:rgba(37,99,235,.14);color:#1d4ed8}
.rx-chip--expiring,.rx-chip--stale,.rx-chip--incomplete{background:rgba(217,119,6,.18);color:#b45309}
.rx-chip--rejected,.rx-chip--expired,.rx-chip--correction,.rx-chip--returned{background:rgba(220,38,38,.14);color:#b91c1c}
.rx-chip--inactive{background:rgba(127,127,127,.2)}
:is([data-theme="dark"],[data-bs-theme="dark"],.dark-mode,.dark,.theme-dark) .rx-chip--verified,:is([data-theme="dark"],[data-bs-theme="dark"],.dark-mode,.dark,.theme-dark) .rx-chip--approved,:is([data-theme="dark"],[data-bs-theme="dark"],.dark-mode,.dark,.theme-dark) .rx-chip--active{color:#6ee7b7}
:is([data-theme="dark"],[data-bs-theme="dark"],.dark-mode,.dark,.theme-dark) .rx-chip--pending,:is([data-theme="dark"],[data-bs-theme="dark"],.dark-mode,.dark,.theme-dark) .rx-chip--pending_approval,:is([data-theme="dark"],[data-bs-theme="dark"],.dark-mode,.dark,.theme-dark) .rx-chip--unreviewed{color:#93b4ff}
:is([data-theme="dark"],[data-bs-theme="dark"],.dark-mode,.dark,.theme-dark) .rx-chip--expiring,:is([data-theme="dark"],[data-bs-theme="dark"],.dark-mode,.dark,.theme-dark) .rx-chip--stale,:is([data-theme="dark"],[data-bs-theme="dark"],.dark-mode,.dark,.theme-dark) .rx-chip--incomplete{color:#fcd34d}
:is([data-theme="dark"],[data-bs-theme="dark"],.dark-mode,.dark,.theme-dark) .rx-chip--rejected,:is([data-theme="dark"],[data-bs-theme="dark"],.dark-mode,.dark,.theme-dark) .rx-chip--expired,:is([data-theme="dark"],[data-bs-theme="dark"],.dark-mode,.dark,.theme-dark) .rx-chip--correction,:is([data-theme="dark"],[data-bs-theme="dark"],.dark-mode,.dark,.theme-dark) .rx-chip--returned{color:#fca5a5}
.rx-chips{display:flex;flex-wrap:wrap;gap:5px;max-width:340px}
.rx-actions{display:flex;flex-wrap:wrap;gap:6px;align-items:center}
.rx-late{color:#dc2626;font-weight:700}
.rx-muted{opacity:.65;font-size:12px}
.rx-note{margin-top:14px;font-size:12px;opacity:.65}
.rx-summary{display:flex;flex-wrap:wrap;gap:24px;align-items:center;margin-bottom:18px}
.rx-summary div{min-width:120px}.rx-summary strong{display:block;font-size:18px}.rx-summary span{font-size:12px;opacity:.65}
.rx-form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.rx-field{display:flex;flex-direction:column;gap:6px}
.rx-field .rx-input,.rx-field .rx-select{width:100%;min-width:0}
.rx-field--full{grid-column:1/-1}
.rx-check{display:flex;gap:8px;align-items:flex-start;font-size:14px;font-weight:400;text-transform:none;letter-spacing:0}
.rx-gaps{margin:0 0 16px;padding:12px 16px;border-radius:12px;background:rgba(217,119,6,.12);font-size:13px}
.rx-gaps ul{margin:6px 0 0;padding-left:18px}
.rx-section-title{margin:22px 0 10px;font-size:15px}
.dialog-rx{border:1px solid rgba(127,127,127,.3);border-radius:18px;padding:0;width:min(560px,calc(100vw - 28px));background:#fff;color:#172b4d;box-shadow:0 24px 80px rgba(15,23,42,.35)}
.dialog-rx::backdrop{background:rgba(15,23,42,.55)}
:is([data-theme="dark"],[data-bs-theme="dark"],.dark-mode,.dark,.theme-dark) .dialog-rx{background:#111827;color:#f8fafc;color-scheme:dark}
.dialog-rx form{padding:22px}
.dialog-rx h3{margin:0 0 4px;font-size:18px}
.dialog-rx .rx-sub{margin:0 0 16px;font-size:13px;opacity:.7}
.dialog-rx .rx-foot{display:flex;justify-content:flex-end;gap:8px;margin-top:18px}
.rx-radio{display:flex;gap:18px;margin-bottom:14px}
.rx-radio label{display:flex;gap:6px;align-items:center;font-size:14px;font-weight:600;text-transform:none;letter-spacing:0;opacity:1}
.rx-inline{display:inline}
@media(max-width:1000px){.rx-stats{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:560px){.rx-stats,.rx-form-grid{grid-template-columns:1fr}}
</style>

<section class="rc-hero">
    <div>
        <span class="rc-eyebrow"><i class="fas fa-shield-halved"></i> Governance</span>
        <h2>Records, Decisions &amp; Access Control</h2>
        <p>Keep candidate records accurate and verified, keep a controlled register of recruitment decisions, and make sure hiring documents can only be reached by authorised people.</p>
    </div>
    <div class="rc-hero__actions" style="display:flex;gap:10px;flex-wrap:wrap">
        <?php if ($authorized && $myRank >= 2): ?>
            <button type="button" class="rc-btn rc-btn--glass" data-rx-open="rxDecisionModal"><i class="fas fa-gavel"></i> Record decision</button>
        <?php endif; ?>
        <a class="rc-btn rc-btn--glass" href="<?= e(url('recruiter/document_compliance.php')) ?>"><i class="fas fa-file-shield"></i> Document compliance</a>
    </div>
</section>

<?php if (!$ready): ?>
    <div class="rc-card rc-space"><div class="rc-card__body"><div class="rc-empty">
        <?php if (!$hasApps): ?>
            <strong>Applications table not found.</strong>
            <span>This module needs the existing <code>applications</code> table.</span>
        <?php else: ?>
            <strong>The module tables could not be created.</strong>
            <span>Check that the database user may create tables, then reload this page.<?= $schemaError ? ' (' . e($schemaError) . ')' : '' ?></span>
        <?php endif; ?>
    </div></div></div>

<?php elseif (!$authorized): ?>
    <div class="rc-card rc-space"><div class="rc-card__body"><div class="rc-empty">
        <i class="fas fa-lock"></i>
        <strong>You do not have access to this module</strong>
        <span>Candidate records, decisions and hiring documents are restricted. Ask a module administrator to grant you access. This attempt has been logged.</span>
    </div></div></div>

<?php else: ?>

<?php if ($bootstrapped): ?>
    <div class="rc-card rc-space"><div class="rc-card__body">
        <strong>You have been set up as the module administrator.</strong>
        <span class="rx-muted" style="display:block;margin-top:4px">This happens once, because no administrator existed. Open <em>Access control</em> to grant other recruiters their access level. Without a grant they cannot open this module.</span>
    </div></div>
<?php endif; ?>

<section class="rx-stats" aria-label="Summary">
    <a class="rx-stat rx-stat--good" href="<?= e(rcx_back('records')) ?>&amp;state=verified"><strong><?= number_format($recMetrics['verified']) ?></strong><span>Verified records</span><small>of <?= number_format($recMetrics['total']) ?> candidates</small></a>
    <a class="rx-stat rx-stat--bad" href="<?= e(rcx_back('records')) ?>&amp;state=attention"><strong><?= number_format($recMetrics['total'] - $recMetrics['verified']) ?></strong><span>Records needing action</span><small>Incomplete, flagged, overdue or not reviewed</small></a>
    <a class="rx-stat rx-stat--warn" href="<?= e(rcx_back('decisions')) ?>&amp;status=pending_approval"><strong><?= number_format($decMetrics['pending']) ?></strong><span>Decisions awaiting approval</span><small><?= number_format($decMetrics['late']) ?> waiting over <?= RCX_APPROVAL_SLA ?> days</small></a>
    <a class="rx-stat rx-stat--bad" href="<?= e($self) ?>"><strong><?= number_format($decMetrics['missing']) ?></strong><span>Decisions not recorded</span><small>Application moved on with no decision on file</small></a>
    <a class="rx-stat rx-stat--bad" href="<?= e($self) ?>"><strong><?= number_format($decMetrics['conflicts']) ?></strong><span>Status conflicts</span><small>Decision and application status disagree</small></a>
    <a class="rx-stat" href="<?= e(url('recruiter/document_compliance.php?view=queue')) ?>"><strong><?= number_format($docMetrics['pending']) ?></strong><span>Documents awaiting verification</span><small>Open the verification queue</small></a>
    <a class="rx-stat rx-stat--bad" href="<?= e(url('recruiter/document_compliance.php?view=issues&issue=expired')) ?>"><strong><?= number_format($docMetrics['expired']) ?></strong><span>Verified documents now expired</span><small>Renewal needed</small></a>
    <a class="rx-stat rx-stat--warn" href="<?= e(url('recruiter/document_compliance.php?view=issues&issue=expiring')) ?>"><strong><?= number_format($docMetrics['expiring']) ?></strong><span>Expiring in <?= RCX_EXPIRY_WARN ?> days</span><small>Renewal needed soon</small></a>
</section>

<nav class="rx-tabs" aria-label="Sections">
    <?php
    $tabs = [
        'overview'  => ['Overview', 0, false],
        'records'   => ['Candidate records', $recMetrics['total'] - $recMetrics['verified'], false],
        'decisions' => ['Decision register', $decMetrics['pending'], $decMetrics['late'] > 0],
    ];
    if ($myRank >= 4) $tabs['access'] = ['Access control', 0, false];
    foreach ($tabs as $key => [$label, $count, $alert]):
        $active = $view === $key || ($key === 'records' && $view === 'candidate');
    ?>
        <a class="rx-tab <?= $active ? 'is-active' : '' ?>" href="<?= e(rcx_back($key)) ?>"><?= e($label) ?><?php if ($count > 0): ?><em class="<?= $alert ? 'is-alert' : '' ?>"><?= number_format($count) ?></em><?php endif; ?></a>
    <?php endforeach; ?>
</nav>

<?php /* ============================ OVERVIEW ============================ */ ?>
<?php if ($view === 'overview'): ?>
<section class="rc-card rc-space"><div class="rc-card__header"><div><span class="rc-eyebrow">Decisions</span><h3>Applications with no recorded decision</h3></div></div><div class="rc-card__body">
    <?php if (!$missing): ?>
        <div class="rc-empty"><i class="fas fa-circle-check"></i><strong>Every selection, offer and rejection has a recorded decision</strong></div>
    <?php else: ?>
    <div class="rc-table-wrap"><table class="rc-table">
        <thead><tr><th>Candidate</th><th>Vacancy</th><th>Application status</th><th></th></tr></thead><tbody>
        <?php foreach ($missing as $m): ?>
            <tr>
                <td class="rx-cell"><strong><?= e(rcx_name($m)) ?></strong><small><?= e((string)($m['application_reference'] ?: 'Application #' . $m['id'])) ?></small></td>
                <td><?= e((string)($m['opportunity_title'] ?: '—')) ?></td>
                <td><?= e(rc_label((string)$m['status'])) ?></td>
                <td><div class="rx-actions">
                    <?php if ($myRank >= 2): ?><button type="button" class="rc-btn rc-btn--primary rc-btn--small" data-rx-open="rxDecisionModal" data-fill-application_id="<?= (int)$m['id'] ?>">Record decision</button><?php endif; ?>
                    <a class="rc-btn rc-btn--secondary rc-btn--small" href="<?= e(rcx_back('candidate', (int)$m['candidate_id'])) ?>">Record</a>
                </div></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <?php if ($decMetrics['missing'] > count($missing)): ?><p class="rx-note">Showing the 25 most recent of <?= number_format($decMetrics['missing']) ?>.</p><?php endif; ?>
    <?php endif; ?>
</div></section>

<section class="rc-card rc-space"><div class="rc-card__header"><div><span class="rc-eyebrow">Integrity</span><h3>Decision / status conflicts</h3></div></div><div class="rc-card__body">
    <?php if (!$conflicts): ?>
        <div class="rc-empty"><i class="fas fa-circle-check"></i><strong>No conflicts between decisions and application status</strong></div>
    <?php else: ?>
    <div class="rc-table-wrap"><table class="rc-table">
        <thead><tr><th>Candidate</th><th>Recorded decision</th><th>Application status</th><th></th></tr></thead><tbody>
        <?php foreach ($conflicts as $cf): ?>
            <tr>
                <td class="rx-cell"><strong><?= e(rcx_name($cf)) ?></strong><small><?= e((string)($cf['application_reference'] ?: 'Application #' . $cf['application_id'])) ?></small></td>
                <td><?= e(RCX_DECISIONS[(string)$cf['decision']] ?? (string)$cf['decision']) ?> <?= rcx_chip((string)$cf['decision_status']) ?></td>
                <td><?= e(rc_label((string)$cf['app_status'])) ?></td>
                <td><div class="rx-actions">
                    <?php if ($myRank >= 2): ?><button type="button" class="rc-btn rc-btn--secondary rc-btn--small" data-rx-open="rxDecisionModal" data-fill-application_id="<?= (int)$cf['application_id'] ?>">Amend decision</button><?php endif; ?>
                    <a class="rc-btn rc-btn--secondary rc-btn--small" href="<?= e(rcx_back('candidate', (int)$cf['candidate_id'])) ?>">Open</a>
                </div></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
    <p class="rx-note">A conflict means the latest decision says one thing and the application status says another, for example a rejection while the application is still active. Amending records a new decision and keeps the old one in the history.</p>
</div></section>
<?php endif; ?>

<?php /* ============================ CANDIDATE RECORDS ============================ */ ?>
<?php if ($view === 'records'): ?>
<section class="rc-card"><div class="rc-card__body">
    <form class="rx-toolbar" method="get" action="<?= e($self) ?>">
        <input type="hidden" name="view" value="records">
        <label>Search<input class="rx-input" type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Name or email"></label>
        <label>Record status
            <select class="rx-select" name="state">
                <?php foreach (['all' => 'All', 'attention' => 'Needs action', 'verified' => 'Verified', 'stale' => 'Review overdue', 'correction' => 'Needs correction', 'incomplete' => 'Incomplete', 'unreviewed' => 'Not reviewed'] as $k => $l): ?>
                    <option value="<?= e($k) ?>" <?= $filters['state'] === $k ? 'selected' : '' ?>><?= e($l) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button class="rc-btn rc-btn--secondary" type="submit"><i class="fas fa-filter"></i> Apply</button>
        <a class="rc-btn rc-btn--secondary" href="<?= e(rcx_back('records')) ?>">Reset</a>
    </form>
    <?php if (!$candidates): ?>
        <div class="rc-empty"><i class="fas fa-folder-open"></i><strong>No candidate records match</strong><span>Candidates appear here once they have a submitted application.</span></div>
    <?php else: ?>
    <div class="rc-table-wrap"><table class="rc-table">
        <thead><tr><th>Candidate</th><th>Applications</th><th>Record status</th><th>Outstanding</th><th>Last review</th><th>Actions</th></tr></thead><tbody>
        <?php foreach (array_slice($candidates, 0, 300) as $row):
            $cid = (int)$row['id']; $st = $states[$cid]; $rev = $st['review'];
        ?>
            <tr>
                <td class="rx-cell"><strong><?= e(rcx_name($row)) ?></strong><small><?= e((string)$row['email']) ?></small></td>
                <td class="rx-cell"><?= (int)$row['app_count'] ?><small><?= (int)$row['active_count'] ?> active</small></td>
                <td><?= rcx_chip($st['state']) ?></td>
                <td><?php if ($st['gaps']): ?><div class="rx-chips"><?php foreach ($st['gaps'] as $g): ?><span class="rx-chip rx-chip--incomplete"><?= e($g) ?></span><?php endforeach; ?></div><?php else: ?><span class="rx-muted">Nothing</span><?php endif; ?></td>
                <td class="rx-cell"><?php if ($rev): ?><?= e(rcx_fmt_date((string)$rev['reviewed_at'])) ?><small><?= !empty($rev['next_review_due']) ? 'Next due ' . e(rcx_fmt_date((string)$rev['next_review_due'])) : 'Flagged for correction' ?></small><?php else: ?><span class="rx-muted">Never</span><?php endif; ?></td>
                <td><div class="rx-actions">
                    <a class="rc-btn rc-btn--primary rc-btn--small" href="<?= e(rcx_back('candidate', $cid)) ?>">Open</a>
                    <?php if ($myRank >= 2): ?><button type="button" class="rc-btn rc-btn--secondary rc-btn--small" data-rx-open="rxRecordModal" data-fill-candidate_id="<?= $cid ?>" data-fill-who="<?= e(rcx_name($row)) ?>">Review</button><?php endif; ?>
                </div></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <?php if (count($candidates) > 300): ?><p class="rx-note">Showing the first 300 of <?= number_format(count($candidates)) ?>. Narrow the filters to see the rest.</p><?php endif; ?>
    <?php endif; ?>
    <p class="rx-note">A record is <strong>Verified</strong> only when the contact details are complete<?= $hasDocs ? ', an ID document is verified and in date' : '' ?>, and a verifier has reviewed it within the last <?= RCX_REVIEW_MONTHS ?> months. Changes that break these conditions move it back to Incomplete automatically.</p>
</div></section>
<?php endif; ?>

<?php /* ============================ CANDIDATE DETAIL ============================ */ ?>
<?php if ($view === 'candidate'): ?>
<?php if (!$cand): ?>
    <div class="rc-card"><div class="rc-card__body"><div class="rc-empty"><strong>Candidate record not found</strong><a class="rc-btn rc-btn--secondary" href="<?= e(rcx_back('records')) ?>">Back to records</a></div></div></div>
<?php else: $cu = $cand['user']; $crev = $cand['review']; ?>
<section class="rc-card rc-space"><div class="rc-card__body">
    <div class="rx-summary">
        <div><strong><?= e(rcx_name($cu)) ?></strong><span><?= e((string)$cu['email']) ?></span></div>
        <?php if ($phoneCol !== null): ?><div><strong><?= e((string)($cu['phone'] ?: '—')) ?></strong><span>Phone</span></div><?php endif; ?>
        <div><?= rcx_chip($cand['state']) ?><br><span>Record status</span></div>
        <div><strong><?= $crev ? e(rcx_fmt_date((string)$crev['reviewed_at'])) : 'Never' ?></strong><span>Last review<?= $crev && !empty($crev['next_review_due']) ? ' · next due ' . e(rcx_fmt_date((string)$crev['next_review_due'])) : '' ?></span></div>
        <div class="rx-actions">
            <?php if ($myRank >= 2): ?><button type="button" class="rc-btn rc-btn--primary rc-btn--small" data-rx-open="rxRecordModal" data-fill-candidate_id="<?= (int)$cu['id'] ?>" data-fill-who="<?= e(rcx_name($cu)) ?>">Review record</button><?php endif; ?>
            <a class="rc-btn rc-btn--secondary rc-btn--small" href="<?= e(rcx_back('records')) ?>">Back</a>
        </div>
    </div>
    <?php if ($cand['gaps']): ?>
        <div class="rx-gaps"><strong>This record cannot be verified yet.</strong> Still needed:<ul><?php foreach ($cand['gaps'] as $g): ?><li><?= e($g) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>
    <?php if ($crev && (string)$crev['status'] === 'needs_correction' && !empty($crev['notes'])): ?>
        <div class="rx-gaps"><strong>Flagged for correction:</strong> <?= e((string)$crev['notes']) ?></div>
    <?php endif; ?>

    <h4 class="rx-section-title">Applications and decisions</h4>
    <?php if (!$candApps): ?><p class="rx-muted">No applications.</p><?php else: ?>
    <div class="rc-table-wrap"><table class="rc-table">
        <thead><tr><th>Application</th><th>Status</th><th>Latest decision</th><th></th></tr></thead><tbody>
        <?php foreach ($candApps as $ap):
            $latest = null;
            foreach ($candDecs as $dd) { if ((int)$dd['application_id'] === (int)$ap['id'] && !(int)$dd['is_superseded']) { $latest = $dd; break; } }
        ?>
            <tr>
                <td class="rx-cell"><strong><?= e((string)($ap['opportunity_title'] ?: 'Vacancy unavailable')) ?></strong><small><?= e((string)($ap['application_reference'] ?: 'Application #' . $ap['id'])) ?></small></td>
                <td><?= e(rc_label((string)$ap['status'])) ?></td>
                <td><?php if ($latest): ?><?= e(RCX_DECISIONS[(string)$latest['decision']] ?? (string)$latest['decision']) ?> <?= rcx_chip((string)$latest['status']) ?><?php else: ?><span class="rx-muted">None recorded</span><?php endif; ?></td>
                <td><?php if ($myRank >= 2): ?><button type="button" class="rc-btn rc-btn--secondary rc-btn--small" data-rx-open="rxDecisionModal" data-fill-application_id="<?= (int)$ap['id'] ?>">Record decision</button><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>

    <h4 class="rx-section-title">Decision history</h4>
    <?php if (!$candDecs): ?><p class="rx-muted">No decisions recorded.</p><?php else: ?>
    <div class="rc-table-wrap"><table class="rc-table">
        <thead><tr><th>Decision</th><th>Rationale</th><th>Recorded by</th><th>Approval</th></tr></thead><tbody>
        <?php foreach ($candDecs as $dd): ?>
            <tr>
                <td class="rx-cell"><strong><?= e(RCX_DECISIONS[(string)$dd['decision']] ?? (string)$dd['decision']) ?></strong><small>At stage: <?= e(rc_label((string)$dd['stage_at_decision'])) ?><?= (int)$dd['is_superseded'] ? ' · superseded' : '' ?></small></td>
                <td><?= e((string)$dd['rationale']) ?></td>
                <td class="rx-cell"><?= e(rcx_person($dd['df'], $dd['dl'])) ?><small><?= e(rc_datetime((string)$dd['decided_at'])) ?></small></td>
                <td class="rx-cell"><?= rcx_chip((string)$dd['status']) ?><?php if (!empty($dd['reviewed_by'])): ?><small><?= e(rcx_person($dd['rf'], $dd['rl'])) ?> · <?= e(rcx_fmt_date((string)$dd['reviewed_at'])) ?></small><?php endif; ?><?php if (!empty($dd['review_notes'])): ?><small><?= e((string)$dd['review_notes']) ?></small><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>

    <h4 class="rx-section-title">Hiring documents</h4>
    <?php if (!$hasDocs): ?><p class="rx-muted">Document compliance has not been set up yet.</p>
    <?php elseif (!$candDocs): ?><p class="rx-muted">No documents on file.</p>
    <?php else: ?>
    <div class="rc-table-wrap"><table class="rc-table">
        <thead><tr><th>Document</th><th>Status</th><th>Details</th><th></th></tr></thead><tbody>
        <?php foreach ($candDocs as $dc): $ds = rcx_doc_state($dc, $today, $warnDate); ?>
            <tr>
                <td class="rx-cell"><strong><?= e((string)$dc['type_name']) ?></strong><small><?= e((string)($dc['original_name'] ?: 'Recorded without a file')) ?></small></td>
                <td><?= rcx_chip($ds) ?></td>
                <td class="rx-cell"><?php if (!empty($dc['reference_number'])): ?>Ref: <?= e((string)$dc['reference_number']) ?><?php endif; ?>
                    <?php if (!empty($dc['expiry_date'])): ?><small class="<?= $ds === 'expired' ? 'rx-late' : '' ?>">Expiry <?= e(rcx_fmt_date((string)$dc['expiry_date'])) ?></small><?php endif; ?>
                    <small>Submitted <?= e(rcx_fmt_date((string)$dc['submitted_at'])) ?><?= !empty($dc['verified_at']) && (string)$dc['status'] !== 'pending' ? ' · reviewed ' . e(rcx_fmt_date((string)$dc['verified_at'])) : '' ?></small></td>
                <td><?php if (!empty($dc['stored_name'])): ?><a class="rc-btn rc-btn--secondary rc-btn--small" href="<?= e($self . '?download=' . (int)$dc['id']) ?>"><i class="fas fa-download"></i> Download</a><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <p class="rx-note">Downloads are limited to authorised users and every download is logged. Verification itself is done in Document Compliance.</p>
    <?php endif; ?>

    <h4 class="rx-section-title">Record review history</h4>
    <?php if (!$candReviews): ?><p class="rx-muted">This record has never been reviewed.</p><?php else: ?>
    <div class="rc-table-wrap"><table class="rc-table">
        <thead><tr><th>When</th><th>Outcome</th><th>By</th><th>Notes</th></tr></thead><tbody>
        <?php foreach ($candReviews as $rv2): ?>
            <tr>
                <td><?= e(rc_datetime((string)$rv2['reviewed_at'])) ?></td>
                <td><?= (string)$rv2['status'] === 'verified' ? rcx_chip('verified') : rcx_chip('correction') ?></td>
                <td><?= e(rcx_person($rv2['first_name'], $rv2['last_name'])) ?></td>
                <td><?= e((string)$rv2['notes']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
</div></section>
<?php endif; ?>
<?php endif; ?>

<?php /* ============================ DECISION REGISTER ============================ */ ?>
<?php if ($view === 'decisions'): ?>
<section class="rc-card"><div class="rc-card__body">
    <form class="rx-toolbar" method="get" action="<?= e($self) ?>">
        <input type="hidden" name="view" value="decisions">
        <label>Search<input class="rx-input" type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Name, email, reference"></label>
        <label>Approval
            <select class="rx-select" name="status">
                <?php foreach (['all' => 'All', 'pending_approval' => 'Awaiting approval', 'approved' => 'Approved', 'returned' => 'Returned'] as $k => $l): ?>
                    <option value="<?= e($k) ?>" <?= $filters['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Decision
            <select class="rx-select" name="decision">
                <option value="all">All</option>
                <?php foreach (RCX_DECISIONS as $k => $l): ?><option value="<?= e($k) ?>" <?= $filters['decision'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
            </select>
        </label>
        <label class="rx-check"><input type="checkbox" name="history" value="1" <?= $filters['history'] ? 'checked' : '' ?>> Include superseded</label>
        <button class="rc-btn rc-btn--secondary" type="submit"><i class="fas fa-filter"></i> Apply</button>
        <a class="rc-btn rc-btn--secondary" href="<?= e(rcx_back('decisions')) ?>">Reset</a>
    </form>
    <?php if (!$decisionRows): ?>
        <div class="rc-empty"><i class="fas fa-gavel"></i><strong>No decisions match this view</strong><span>Record a decision to start the register.</span></div>
    <?php else: ?>
    <div class="rc-table-wrap"><table class="rc-table">
        <thead><tr><th>Candidate</th><th>Decision</th><th>Rationale</th><th>Recorded by</th><th>Approval</th><th>Actions</th></tr></thead><tbody>
        <?php foreach ($decisionRows as $d):
            $isCurrent = !(int)$d['is_superseded'];
            $own       = (int)$d['decided_by'] === $recruiterId;
        ?>
            <tr>
                <td class="rx-cell"><strong><?= e(rcx_name($d)) ?></strong><small><?= e((string)($d['application_reference'] ?: 'Application #' . $d['application_id'])) ?> · <?= e((string)($d['opportunity_title'] ?: '—')) ?></small></td>
                <td class="rx-cell"><strong><?= e(RCX_DECISIONS[(string)$d['decision']] ?? (string)$d['decision']) ?></strong><small>At: <?= e(rc_label((string)$d['stage_at_decision'])) ?><?= !$isCurrent ? ' · superseded' : '' ?></small></td>
                <td style="max-width:300px"><?= e((string)$d['rationale']) ?></td>
                <td class="rx-cell"><?= e(rcx_person($d['df'], $d['dl'])) ?><small><?= e(rc_datetime((string)$d['decided_at'])) ?></small></td>
                <td class="rx-cell"><?= rcx_chip((string)$d['status']) ?>
                    <?php if (!empty($d['reviewed_by'])): ?><small><?= e(rcx_person($d['rf'], $d['rl'])) ?> · <?= e(rcx_fmt_date((string)$d['reviewed_at'])) ?></small><?php endif; ?>
                    <?php if (!empty($d['review_notes'])): ?><small><?= e((string)$d['review_notes']) ?></small><?php endif; ?></td>
                <td><div class="rx-actions">
                    <?php if ($isCurrent && (string)$d['status'] === 'pending_approval' && $myRank >= 3): ?>
                        <?php if (RCX_FOUR_EYES && $own): ?><span class="rx-muted">Needs another approver</span>
                        <?php else: ?><button type="button" class="rc-btn rc-btn--primary rc-btn--small" data-rx-open="rxApproveModal" data-fill-decision_id="<?= (int)$d['id'] ?>" data-fill-summary="<?= e(rcx_name($d) . ' — ' . (RCX_DECISIONS[(string)$d['decision']] ?? '')) ?>">Review</button><?php endif; ?>
                    <?php endif; ?>
                    <?php if ($isCurrent && $myRank >= 2): ?><button type="button" class="rc-btn rc-btn--secondary rc-btn--small" data-rx-open="rxDecisionModal" data-fill-application_id="<?= (int)$d['application_id'] ?>">Amend</button><?php endif; ?>
                    <a class="rc-btn rc-btn--secondary rc-btn--small" href="<?= e(rcx_back('candidate', (int)$d['candidate_id'])) ?>">Record</a>
                </div></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
    <p class="rx-note">Decisions are never edited. An amendment is a new decision that supersedes the old one, and both stay on record. Offer decisions need every mandatory document due by the offer stage verified; hire decisions need all documents due by acceptance verified and a verified candidate record.<?= RCX_FOUR_EYES ? ' The person who records a decision cannot approve it.' : '' ?></p>
</div></section>
<?php endif; ?>

<?php /* ============================ ACCESS CONTROL ============================ */ ?>
<?php if ($view === 'access' && $myRank >= 4): ?>
<section class="rc-card rc-space"><div class="rc-card__header"><div><span class="rc-eyebrow">Authorised users</span><h3>Who can open this module</h3></div></div><div class="rc-card__body">
    <p class="rx-muted" style="margin-top:0">Only recruiters listed here can open candidate records, the decision register and document downloads in this module. Everyone else is refused and the attempt is logged.</p>
    <form method="post" class="rx-toolbar">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="grant_access"><input type="hidden" name="rv" value="access">
        <label>User email<input class="rx-input" type="email" name="email" required placeholder="recruiter@company.com"></label>
        <label>Access level
            <select class="rx-select" name="level"><?php foreach (RCX_LEVEL_LABELS as $k => $l): ?><option value="<?= e($k) ?>" <?= $k === 'viewer' ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
        </label>
        <button class="rc-btn rc-btn--primary" type="submit"><i class="fas fa-user-plus"></i> Grant access</button>
    </form>
    <div class="rc-table-wrap"><table class="rc-table">
        <thead><tr><th>User</th><th>Level</th><th>Status</th><th>Granted by</th><th>Actions</th></tr></thead><tbody>
        <?php foreach ($roles as $r): ?>
            <tr>
                <td class="rx-cell"><strong><?= e(rcx_person($r['first_name'], $r['last_name'], 'User #' . (int)$r['user_id'])) ?></strong><small><?= e((string)$r['email']) ?></small></td>
                <td>
                    <form method="post" class="rx-inline">
                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="update_access"><input type="hidden" name="op" value="set_level"><input type="hidden" name="user_id" value="<?= (int)$r['user_id'] ?>"><input type="hidden" name="rv" value="access">
                        <select class="rx-select" name="level" style="min-width:140px"><?php foreach (RCX_LEVEL_LABELS as $k => $l): ?><option value="<?= e($k) ?>" <?= (string)$r['level'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
                        <button class="rc-btn rc-btn--secondary rc-btn--small" type="submit">Save</button>
                    </form>
                </td>
                <td><?= rcx_chip((int)$r['is_active'] ? 'active' : 'inactive') ?></td>
                <td class="rx-cell"><?= e(rcx_person($r['gf'], $r['gl'])) ?><small><?= e(rcx_fmt_date((string)$r['updated_at'])) ?></small></td>
                <td>
                    <form method="post" class="rx-inline" <?= (int)$r['is_active'] ? 'onsubmit="return confirm(\'Revoke this person\\\'s access?\')"' : '' ?>>
                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="update_access"><input type="hidden" name="op" value="<?= (int)$r['is_active'] ? 'deactivate' : 'activate' ?>"><input type="hidden" name="user_id" value="<?= (int)$r['user_id'] ?>"><input type="hidden" name="rv" value="access">
                        <button class="rc-btn rc-btn--secondary rc-btn--small" type="submit"><?= (int)$r['is_active'] ? 'Revoke' : 'Restore' ?></button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>

    <h4 class="rx-section-title">What each level can do</h4>
    <div class="rc-table-wrap"><table class="rc-table">
        <thead><tr><th>Level</th><th>View records, decisions &amp; documents</th><th>Verify records, record decisions</th><th>Approve decisions</th><th>Manage access &amp; view log</th></tr></thead><tbody>
        <?php foreach (RCX_LEVELS as $k => $rank): ?>
            <tr><td><strong><?= e(RCX_LEVEL_LABELS[$k]) ?></strong></td><td><?= $rank >= 1 ? 'Yes' : '—' ?></td><td><?= $rank >= 2 ? 'Yes' : '—' ?></td><td><?= $rank >= 3 ? 'Yes' : '—' ?></td><td><?= $rank >= 4 ? 'Yes' : '—' ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
</div></section>

<section class="rc-card rc-space"><div class="rc-card__header"><div><span class="rc-eyebrow">Audit</span><h3>Access log</h3></div></div><div class="rc-card__body">
    <?php if (!$logRows): ?>
        <div class="rc-empty"><strong>No activity recorded yet</strong></div>
    <?php else: ?>
    <div class="rc-table-wrap"><table class="rc-table">
        <thead><tr><th>When</th><th>User</th><th>Candidate</th><th>Action</th><th>Detail</th><th>IP</th></tr></thead><tbody>
        <?php foreach ($logRows as $l): ?>
            <tr>
                <td class="rx-cell"><?= e(rc_datetime((string)$l['created_at'])) ?></td>
                <td><?= e(rcx_person($l['first_name'], $l['last_name'], 'User #' . (int)$l['user_id'])) ?></td>
                <td><?= !empty($l['candidate_id']) ? e(rcx_person($l['cf'], $l['cl'], 'Candidate #' . (int)$l['candidate_id'])) : '—' ?></td>
                <td><span class="rx-chip rx-chip--inactive"><?= e(rc_label((string)$l['action'])) ?></span></td>
                <td><?= e((string)$l['detail']) ?></td>
                <td class="rx-muted"><?= e((string)$l['ip_address']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <p class="rx-note">Showing the latest 200 entries. Record views, document downloads, verifications, decisions, access changes and refused attempts are all logged.</p>
    <?php endif; ?>
</div></section>
<?php endif; ?>

<?php /* ============================ DIALOGS ============================ */ ?>

<?php if ($myRank >= 2): ?>
<dialog class="dialog-rx" id="rxRecordModal">
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="review_record">
        <input type="hidden" name="rv" value="<?= e($view) ?>"><input type="hidden" name="rid" value="<?= $view === 'candidate' ? (int)$viewId : 0 ?>">
        <input type="hidden" name="candidate_id" id="rxRecordModal_candidate_id" value="<?= $view === 'candidate' ? (int)$viewId : 0 ?>">
        <h3>Review candidate record</h3>
        <p class="rx-sub">Candidate: <strong id="rxRecordModal_who"><?= $view === 'candidate' && $cand ? e(rcx_name($cand['user'])) : '' ?></strong></p>
        <div class="rx-radio">
            <label><input type="radio" name="outcome" value="verify" checked> Verify record</label>
            <label><input type="radio" name="outcome" value="flag"> Flag for correction</label>
        </div>
        <div class="rx-field"><label for="rxRecordModal_notes">Notes <span id="rxRecordReq"></span></label><textarea class="rx-textarea" id="rxRecordModal_notes" name="notes" maxlength="<?= RCX_MAX_BYTES_NOTE ?>"></textarea></div>
        <p class="rx-muted">Verification is refused while contact details or the ID document are incomplete. A verified record is due for review again in <?= RCX_REVIEW_MONTHS ?> months.</p>
        <div class="rx-foot"><button type="button" class="rc-btn rc-btn--secondary" data-rx-close>Cancel</button><button class="rc-btn rc-btn--primary" type="submit">Save review</button></div>
    </form>
</dialog>

<dialog class="dialog-rx" id="rxDecisionModal">
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="record_decision">
        <input type="hidden" name="rv" value="<?= e($view) ?>"><input type="hidden" name="rid" value="<?= $view === 'candidate' ? (int)$viewId : 0 ?>">
        <h3>Record a decision</h3>
        <p class="rx-sub">The decision is added to the register and goes to an approver. Recording a new decision on an application supersedes the previous one.</p>
        <div class="rx-form-grid">
            <div class="rx-field rx-field--full"><label for="rxDecisionModal_application_id">Application</label>
                <select class="rx-select" id="rxDecisionModal_application_id" name="application_id" required>
                    <option value="">Choose…</option>
                    <?php foreach ($appOptions as $ao): ?><option value="<?= (int)$ao['id'] ?>"><?= e(rcx_name($ao) . ' — ' . ((string)$ao['opportunity_title'] ?: 'Application #' . $ao['id']) . ' (' . rc_label((string)$ao['status']) . ')') ?></option><?php endforeach; ?>
                </select></div>
            <div class="rx-field rx-field--full"><label for="rxDecisionModal_decision">Decision</label>
                <select class="rx-select" id="rxDecisionModal_decision" name="decision" required>
                    <option value="">Choose…</option>
                    <?php foreach (RCX_DECISIONS as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?>
                </select></div>
            <div class="rx-field rx-field--full"><label for="rxDecisionModal_rationale">Rationale (kept on the record)</label><textarea class="rx-textarea" id="rxDecisionModal_rationale" name="rationale" minlength="20" maxlength="<?= RCX_MAX_BYTES_NOTE ?>" required></textarea></div>
        </div>
        <p class="rx-muted">Offer and hire decisions are refused while mandatory documents are unverified; hire also needs a verified candidate record.</p>
        <div class="rx-foot"><button type="button" class="rc-btn rc-btn--secondary" data-rx-close>Cancel</button><button class="rc-btn rc-btn--primary" type="submit">Record decision</button></div>
    </form>
</dialog>
<?php endif; ?>

<?php if ($myRank >= 3): ?>
<dialog class="dialog-rx" id="rxApproveModal">
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="review_decision">
        <input type="hidden" name="rv" value="<?= e($view) ?>"><input type="hidden" name="rid" value="<?= $view === 'candidate' ? (int)$viewId : 0 ?>">
        <input type="hidden" name="decision_id" id="rxApproveModal_decision_id">
        <h3>Review decision</h3>
        <p class="rx-sub"><strong id="rxApproveModal_summary"></strong></p>
        <div class="rx-radio">
            <label><input type="radio" name="outcome" value="approve" checked> Approve</label>
            <label><input type="radio" name="outcome" value="return"> Return to recruiter</label>
        </div>
        <div class="rx-field"><label for="rxApproveModal_notes">Notes <span id="rxApproveReq"></span></label><textarea class="rx-textarea" id="rxApproveModal_notes" name="notes" maxlength="<?= RCX_MAX_BYTES_NOTE ?>"></textarea></div>
        <div class="rx-foot"><button type="button" class="rc-btn rc-btn--secondary" data-rx-close>Cancel</button><button class="rc-btn rc-btn--primary" type="submit">Save decision</button></div>
    </form>
</dialog>
<?php endif; ?>

<script>
(function () {
    function setField(dialogId, key, val) {
        var el = document.getElementById(dialogId + '_' + key);
        if (!el) return;
        if (el.tagName === 'STRONG' || el.tagName === 'SPAN') el.textContent = val;
        else el.value = val;
    }
    function syncRequired(dlg, flagValue, notes, hint) {
        var checked = dlg.querySelector('input[name="outcome"]:checked');
        var need = checked && checked.value === flagValue;
        notes.required = need;
        hint.textContent = need ? '(required)' : '';
    }
    document.querySelectorAll('[data-rx-open]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var dlg = document.getElementById(btn.getAttribute('data-rx-open'));
            if (!dlg) return;
            dlg.querySelector('form').reset();
            Array.prototype.forEach.call(btn.attributes, function (a) {
                if (a.name.indexOf('data-fill-') === 0) setField(dlg.id, a.name.slice(10).replace(/-/g, '_'), a.value);
            });
            if (dlg.id === 'rxRecordModal') syncRequired(dlg, 'flag', document.getElementById('rxRecordModal_notes'), document.getElementById('rxRecordReq'));
            if (dlg.id === 'rxApproveModal') syncRequired(dlg, 'return', document.getElementById('rxApproveModal_notes'), document.getElementById('rxApproveReq'));
            if (typeof dlg.showModal === 'function') dlg.showModal(); else dlg.setAttribute('open', '');
        });
    });
    document.querySelectorAll('[data-rx-close]').forEach(function (b) {
        b.addEventListener('click', function () { b.closest('dialog').close(); });
    });
    document.querySelectorAll('dialog.dialog-rx').forEach(function (d) {
        d.addEventListener('click', function (ev) { if (ev.target === d) d.close(); });
    });
    var rec = document.getElementById('rxRecordModal');
    if (rec) rec.querySelectorAll('input[name="outcome"]').forEach(function (r) {
        r.addEventListener('change', function () { syncRequired(rec, 'flag', document.getElementById('rxRecordModal_notes'), document.getElementById('rxRecordReq')); });
    });
    var apr = document.getElementById('rxApproveModal');
    if (apr) apr.querySelectorAll('input[name="outcome"]').forEach(function (r) {
        r.addEventListener('change', function () { syncRequired(apr, 'return', document.getElementById('rxApproveModal_notes'), document.getElementById('rxApproveReq')); });
    });
})();
</script>

<?php endif; ?>
<?php require __DIR__ . '/_layout_end.php'; ?>
