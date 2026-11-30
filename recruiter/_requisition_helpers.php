<?php
/*
|--------------------------------------------------------------------------
| Recruitment Requisition & Vacancy Approval - shared helpers
|--------------------------------------------------------------------------
| Workflow
|   Recruiter drafts a requisition
|     -> submits it: Hiring manager review (step 1)
|     -> Authorised approver(s) (step 2, optional step 3), strictly in order
|     -> Approved
|     -> Recruiter activates it: a vacancy (`opportunities` record) is created
|
| Any approver can reject, or send it back for changes (recruiter edits and
| resubmits; a fresh approval round starts). Every transition is written to
| `requisition_events` as an audit trail.
|
| Tables created on first use (nothing existing is altered):
|   vacancy_requisitions, requisition_approvals, requisition_events
*/

const RQ_STATUSES = [
    'draft'             => 'Draft',
    'pending_manager'   => 'Awaiting hiring manager',
    'pending_approval'  => 'Awaiting approval',
    'changes_requested' => 'Changes requested',
    'approved'          => 'Approved',
    'activated'         => 'Vacancy activated',
    'rejected'          => 'Rejected',
    'cancelled'         => 'Cancelled',
];
const RQ_IN_REVIEW  = ['pending_manager', 'pending_approval'];
const RQ_EDITABLE   = ['draft', 'changes_requested'];
const RQ_CANCELLABLE = ['draft', 'pending_manager', 'pending_approval', 'changes_requested', 'approved'];

const RQ_PRIORITIES = ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent'];
const RQ_REASONS = [
    'new_role'         => 'New role',
    'replacement'      => 'Replacement',
    'expansion'        => 'Team expansion',
    'temporary_cover'  => 'Temporary cover',
    'programme_intake' => 'Programme intake',
];
const RQ_STAGES = ['hiring_manager' => 'Hiring manager review', 'approver' => 'Authorised approval'];
const RQ_EVENTS = [
    'created' => 'Requisition created', 'updated' => 'Details updated', 'submitted' => 'Submitted for approval',
    'resubmitted' => 'Resubmitted for approval', 'approved' => 'Approved', 'rejected' => 'Rejected',
    'changes_requested' => 'Changes requested', 'final_approved' => 'Fully approved', 'cancelled' => 'Cancelled',
    'activated' => 'Vacancy activated',
];

/** A pending approval older than this many days is flagged as waiting too long. */
const RQ_STALE_DAYS = 3;
const RQ_MAX_APPROVERS = 2;

/*
 | Who may be nominated. These are `roles.slug` values; adjust to your roles.
 | Unknown slugs are simply ignored. A requester can never approve their own
 | requisition, whatever role they hold.
 */
if (!defined('RQ_HM_ROLE_SLUGS'))       define('RQ_HM_ROLE_SLUGS', ['hiring_manager', 'manager', 'department_head', 'recruiter', 'admin']);
if (!defined('RQ_APPROVER_ROLE_SLUGS')) define('RQ_APPROVER_ROLE_SLUGS', ['approver', 'hr_manager', 'hr', 'finance', 'director', 'admin', 'super_admin', 'recruiter']);

/*
 | When true, vacancies.php refuses to publish a vacancy unless it was
 | created from an approved requisition. Set to false before including this
 | file (define('RQ_ENFORCE_APPROVAL', false);) to switch the gate off.
 */
if (!defined('RQ_ENFORCE_APPROVAL')) define('RQ_ENFORCE_APPROVAL', true);

/* ==================================================================
 | Schema
 * ==================================================================*/

function rq_ensure_tables(mysqli $conn, ?string &$error = null): bool
{
    static $done = null;
    if ($done !== null) return $done;

    $ddl = [
        'vacancy_requisitions' => "CREATE TABLE IF NOT EXISTS vacancy_requisitions (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            reference VARCHAR(30) NULL,
            requested_by INT UNSIGNED NOT NULL,
            hiring_manager_id INT UNSIGNED NULL,
            approver_chain VARCHAR(60) NOT NULL DEFAULT '',
            title VARCHAR(255) NOT NULL,
            department VARCHAR(150) NOT NULL DEFAULT '',
            organisation VARCHAR(255) NOT NULL DEFAULT '',
            vacancy_type VARCHAR(100) NOT NULL DEFAULT '',
            province VARCHAR(100) NOT NULL DEFAULT '',
            city VARCHAR(100) NOT NULL DEFAULT '',
            positions INT UNSIGNED NULL,
            priority ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
            reason ENUM('new_role','replacement','expansion','temporary_cover','programme_intake') NOT NULL DEFAULT 'new_role',
            justification TEXT NULL,
            job_summary TEXT NULL,
            requirements TEXT NULL,
            budget_note VARCHAR(255) NOT NULL DEFAULT '',
            target_open_date DATE NULL,
            target_close_date DATE NULL,
            status ENUM('draft','pending_manager','pending_approval','changes_requested','approved','activated','rejected','cancelled') NOT NULL DEFAULT 'draft',
            round INT UNSIGNED NOT NULL DEFAULT 0,
            submitted_at DATETIME NULL,
            decided_at DATETIME NULL,
            decision_note VARCHAR(1000) NULL,
            opportunity_id INT UNSIGNED NULL,
            activated_at DATETIME NULL,
            activated_by INT UNSIGNED NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uq_vr_reference (reference),
            KEY idx_vr_requester (requested_by, status),
            KEY idx_vr_manager (hiring_manager_id),
            KEY idx_vr_status (status),
            KEY idx_vr_opportunity (opportunity_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        'requisition_approvals' => "CREATE TABLE IF NOT EXISTS requisition_approvals (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            requisition_id INT UNSIGNED NOT NULL,
            round INT UNSIGNED NOT NULL,
            step_no TINYINT UNSIGNED NOT NULL,
            stage ENUM('hiring_manager','approver') NOT NULL,
            approver_id INT UNSIGNED NOT NULL,
            status ENUM('waiting','pending','approved','rejected','changes_requested','skipped') NOT NULL DEFAULT 'waiting',
            comment VARCHAR(1000) NULL,
            pending_since DATETIME NULL,
            decided_at DATETIME NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_ra_requisition (requisition_id, round, step_no),
            KEY idx_ra_approver (approver_id, status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

        'requisition_events' => "CREATE TABLE IF NOT EXISTS requisition_events (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            requisition_id INT UNSIGNED NOT NULL,
            actor_id INT UNSIGNED NULL,
            event VARCHAR(40) NOT NULL,
            note VARCHAR(1000) NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_re_requisition (requisition_id, id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];

    try {
        foreach ($ddl as $table => $sql) {
            if (rc_has_table($conn, $table)) continue;
            if (!$conn->query($sql)) {
                $error = $conn->error;
                return $done = false;
            }
        }
    } catch (Throwable $t) {
        $error = $t->getMessage();
        return $done = false;
    }
    return $done = true;
}

/* ==================================================================
 | Lookups
 * ==================================================================*/

/** Active users holding one of the given role slugs: [id => ['id','name','email','role']]. */
function rq_staff_pool(mysqli $conn, array $slugs): array
{
    $out = [];
    if (!$slugs) return $out;

    $marks = implode(',', array_fill(0, count($slugs), '?'));
    $stmt = $conn->prepare(
        "SELECT u.id, u.first_name, u.last_name, u.email, r.slug
         FROM users u INNER JOIN roles r ON r.id = u.role_id
         WHERE u.status = 'active' AND r.slug IN ($marks)
         ORDER BY u.first_name ASC, u.last_name ASC"
    );
    if (!$stmt) return $out;
    $stmt->bind_param(str_repeat('s', count($slugs)), ...array_values($slugs));
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $name = trim((string)$r['first_name'] . ' ' . (string)$r['last_name']);
        $out[(int)$r['id']] = [
            'id'    => (int)$r['id'],
            'name'  => $name !== '' ? $name : 'User #' . (int)$r['id'],
            'email' => trim((string)$r['email']),
            'role'  => (string)$r['slug'],
        ];
    }
    $stmt->close();
    return $out;
}

function rq_fetch(mysqli $conn, int $id): ?array
{
    $stmt = $conn->prepare(
        "SELECT r.*,
                NULLIF(TRIM(CONCAT_WS(' ', ru.first_name, ru.last_name)), '') AS requester_name,
                NULLIF(TRIM(CONCAT_WS(' ', hm.first_name, hm.last_name)), '') AS hm_name
         FROM vacancy_requisitions r
         LEFT JOIN users ru ON ru.id = r.requested_by
         LEFT JOIN users hm ON hm.id = r.hiring_manager_id
         WHERE r.id = ? LIMIT 1"
    );
    if (!$stmt) return null;
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

/** Approval steps of one round (defaults to the current round). */
function rq_chain(mysqli $conn, int $id, ?int $round = null): array
{
    $sql = "SELECT a.*, NULLIF(TRIM(CONCAT_WS(' ', u.first_name, u.last_name)), '') AS approver_name
            FROM requisition_approvals a
            LEFT JOIN users u ON u.id = a.approver_id
            WHERE a.requisition_id = ? AND a.round = " . ($round !== null ? '?' : '(SELECT round FROM vacancy_requisitions WHERE id = ?)') . "
            ORDER BY a.step_no ASC";
    $stmt = $conn->prepare($sql);
    if (!$stmt) return [];
    if ($round !== null) {
        $stmt->bind_param('ii', $id, $round);
    } else {
        $stmt->bind_param('ii', $id, $id);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    $out = [];
    while ($r = $res->fetch_assoc()) $out[] = $r;
    $stmt->close();
    return $out;
}

function rq_events(mysqli $conn, int $id): array
{
    $stmt = $conn->prepare(
        "SELECT e.*, NULLIF(TRIM(CONCAT_WS(' ', u.first_name, u.last_name)), '') AS actor_name
         FROM requisition_events e LEFT JOIN users u ON u.id = e.actor_id
         WHERE e.requisition_id = ? ORDER BY e.id DESC"
    );
    if (!$stmt) return [];
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $res = $stmt->get_result();
    $out = [];
    while ($r = $res->fetch_assoc()) $out[] = $r;
    $stmt->close();
    return $out;
}

function rq_log(mysqli $conn, int $id, ?int $actor, string $event, string $note = ''): void
{
    $note = mb_substr($note, 0, 1000);
    $stmt = $conn->prepare('INSERT INTO requisition_events (requisition_id, actor_id, event, note) VALUES (?,?,?,?)');
    if (!$stmt) return;
    $stmt->bind_param('iiss', $id, $actor, $event, $note);
    $stmt->execute();
    $stmt->close();
}

function rq_label(string $status): string
{
    return RQ_STATUSES[$status] ?? ucwords(str_replace('_', ' ', $status));
}

function rq_status_class(string $status): string
{
    if (in_array($status, ['approved', 'activated'], true)) return 'rc-status--success';
    if (in_array($status, ['rejected', 'cancelled'], true)) return 'rc-status--danger';
    return '';
}

function rq_chain_ids(array $row): array
{
    $ids = array_map('intval', array_filter(explode(',', (string)($row['approver_chain'] ?? ''))));
    return array_values(array_filter($ids, static fn($i) => $i > 0));
}

/** Pending approvals waiting on this user (for the sidebar badge and queue). */
function rq_pending_count(mysqli $conn, int $userId): int
{
    if ($userId <= 0 || !rc_has_table($conn, 'requisition_approvals') || !rc_has_table($conn, 'vacancy_requisitions')) return 0;
    $stmt = $conn->prepare(
        "SELECT COUNT(*) FROM requisition_approvals a
         INNER JOIN vacancy_requisitions r ON r.id = a.requisition_id AND r.round = a.round
         WHERE a.approver_id = ? AND a.status = 'pending' AND r.status IN ('pending_manager','pending_approval')"
    );
    if (!$stmt) return 0;
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $stmt->bind_result($n);
    $stmt->fetch();
    $stmt->close();
    return (int)$n;
}

/* ==================================================================
 | Validation
 * ==================================================================*/

const RQ_FIELDS = [
    'title' => 's', 'department' => 's', 'organisation' => 's', 'vacancy_type' => 's',
    'province' => 's', 'city' => 's', 'positions' => 'i', 'priority' => 's', 'reason' => 's',
    'justification' => 's', 'job_summary' => 's', 'requirements' => 's', 'budget_note' => 's',
    'target_open_date' => 's', 'target_close_date' => 's', 'hiring_manager_id' => 'i', 'approver_chain' => 's',
];

/**
 * Validates form-style input.
 * $mode 'draft' only needs a title; 'submit' needs everything required for approval.
 * Returns [cleanData, errors[]].
 */
function rq_validate(array $p, string $mode, array $hmPool, array $apPool, int $requesterId, ?array $typeOptions): array
{
    require_once __DIR__ . '/_vacancy_helpers.php';

    $errors = [];
    $g = static fn(string $k): string => trim((string)($p[$k] ?? ''));
    $submit = $mode === 'submit';

    $d = [
        'title' => $g('title'), 'department' => $g('department'), 'organisation' => $g('organisation'),
        'vacancy_type' => $g('vacancy_type'), 'province' => $g('province'), 'city' => $g('city'),
        'positions' => null, 'priority' => $g('priority') ?: 'normal', 'reason' => $g('reason') ?: 'new_role',
        'justification' => $g('justification'), 'job_summary' => $g('job_summary'), 'requirements' => $g('requirements'),
        'budget_note' => $g('budget_note'), 'target_open_date' => null, 'target_close_date' => null,
        'hiring_manager_id' => null, 'approver_chain' => '',
    ];

    if ($d['title'] === '') $errors[] = 'Enter a vacancy title.';
    foreach (['title' => 255, 'organisation' => 255, 'budget_note' => 255, 'department' => 150, 'vacancy_type' => 100, 'province' => 100, 'city' => 100] as $f => $max) {
        if (mb_strlen($d[$f]) > $max) $errors[] = ucfirst(str_replace('_', ' ', $f)) . " is too long ($max characters max).";
    }
    foreach (['justification', 'job_summary', 'requirements'] as $f) {
        if (mb_strlen($d[$f]) > 5000) $errors[] = ucfirst(str_replace('_', ' ', $f)) . ' is too long (5000 characters max).';
    }
    if (!isset(RQ_PRIORITIES[$d['priority']])) $errors[] = 'Choose a valid priority.';
    if (!isset(RQ_REASONS[$d['reason']])) $errors[] = 'Choose a valid reason for the request.';
    if ($typeOptions !== null && $d['vacancy_type'] !== '' && !in_array($d['vacancy_type'], $typeOptions, true)) {
        $errors[] = 'Choose a valid vacancy type.';
    }

    $posRaw = $g('positions');
    if ($posRaw !== '') {
        if (!ctype_digit($posRaw) || (int)$posRaw < 1 || (int)$posRaw > 10000) {
            $errors[] = 'Positions must be a whole number between 1 and 10000.';
        } else {
            $d['positions'] = (int)$posRaw;
        }
    }

    $open  = $g('target_open_date')  !== '' ? vm_parse_date($g('target_open_date'))  : null;
    $close = $g('target_close_date') !== '' ? vm_parse_date($g('target_close_date')) : null;
    if ($g('target_open_date')  !== '' && !$open)  $errors[] = 'The target opening date is not valid.';
    if ($g('target_close_date') !== '' && !$close) $errors[] = 'The target closing date is not valid.';
    if ($open && $close && $close < $open) $errors[] = 'The closing date cannot be before the opening date.';
    if ($submit && $close && $close < new DateTimeImmutable('today')) $errors[] = 'The target closing date is in the past.';
    $d['target_open_date']  = $open  ? $open->format('Y-m-d')  : null;
    $d['target_close_date'] = $close ? $close->format('Y-m-d') : null;

    // Approval chain: hiring manager first, then 1-2 approvers, all different people and never the requester.
    $hm = (int)($p['hiring_manager_id'] ?? 0);
    $ap = [];
    foreach (['approver_1', 'approver_2'] as $k) {
        $v = (int)($p[$k] ?? 0);
        if ($v > 0) $ap[] = $v;
    }
    if (($p['approver_1'] ?? '') === '' && ($p['approver_2'] ?? '') !== '' && (int)$p['approver_2'] > 0) {
        $errors[] = 'Choose the first approver before adding a second one.';
    }

    $named = array_filter(array_merge([$hm], $ap));
    if (count($named) !== count(array_unique($named))) $errors[] = 'The hiring manager and approvers must all be different people.';
    if (in_array($requesterId, $named, true)) $errors[] = 'You cannot nominate yourself in the approval chain.';
    if ($hm > 0 && !isset($hmPool[$hm])) $errors[] = 'The chosen hiring manager is not available.';
    foreach ($ap as $a) {
        if (!isset($apPool[$a])) { $errors[] = 'One of the chosen approvers is not available.'; break; }
    }
    $d['hiring_manager_id'] = $hm > 0 ? $hm : null;
    $d['approver_chain']    = implode(',', $ap);

    if ($submit) {
        if ($d['positions'] === null)         $errors[] = 'Enter the number of positions.';
        if (mb_strlen($d['justification']) < 20) $errors[] = 'Provide a business justification (at least 20 characters).';
        if (!$d['target_close_date'])         $errors[] = 'Enter a target closing date.';
        if ($d['hiring_manager_id'] === null) $errors[] = 'Choose a hiring manager.';
        if (!$ap)                             $errors[] = 'Choose at least one authorised approver.';
    }

    return [$d, array_values(array_unique($errors))];
}

/** Rebuilds form-style input from a stored requisition row (so it can be re-validated). */
function rq_row_to_input(array $row): array
{
    $ids = rq_chain_ids($row);
    $in = $row;
    $in['approver_1'] = $ids[0] ?? '';
    $in['approver_2'] = $ids[1] ?? '';
    return $in;
}

/* ==================================================================
 | Persistence & workflow
 * ==================================================================*/

/** Inserts (null $id) or updates an editable requisition. Returns its id. */
function rq_save(mysqli $conn, array $d, ?int $id, int $userId): int
{
    $names = array_keys(RQ_FIELDS);
    $types = implode('', RQ_FIELDS);
    $vals  = [];
    foreach ($names as $n) $vals[] = $d[$n];

    if ($id === null) {
        $sql = 'INSERT INTO vacancy_requisitions (`' . implode('`,`', $names) . '`, requested_by) VALUES ('
             . implode(',', array_fill(0, count($names) + 1, '?')) . ')';
        $stmt = $conn->prepare($sql);
        if (!$stmt) throw new RuntimeException($conn->error);
        $vals[] = $userId;
        $stmt->bind_param($types . 'i', ...$vals);
        $stmt->execute();
        $newId = (int)$conn->insert_id;
        $stmt->close();

        $ref = 'REQ-' . date('Y') . '-' . str_pad((string)$newId, 5, '0', STR_PAD_LEFT);
        $stmt = $conn->prepare('UPDATE vacancy_requisitions SET reference = ? WHERE id = ?');
        $stmt->bind_param('si', $ref, $newId);
        $stmt->execute();
        $stmt->close();

        rq_log($conn, $newId, $userId, 'created', 'Requisition ' . $ref . ' created');
        return $newId;
    }

    $set  = implode(', ', array_map(static fn($n) => '`' . $n . '` = ?', $names));
    $stmt = $conn->prepare("UPDATE vacancy_requisitions SET $set
                            WHERE id = ? AND requested_by = ? AND status IN ('draft','changes_requested')");
    if (!$stmt) throw new RuntimeException($conn->error);
    $vals[] = $id;
    $vals[] = $userId;
    $stmt->bind_param($types . 'ii', ...$vals);
    $stmt->execute();
    $stmt->close();

    rq_log($conn, $id, $userId, 'updated');
    return $id;
}

/**
 * Starts a new approval round. Returns [ok, message].
 * The stored requisition is re-validated in full before it can enter the workflow.
 */
function rq_submit(mysqli $conn, int $id, int $userId): array
{
    $hmPool = rq_staff_pool($conn, RQ_HM_ROLE_SLUGS);
    $apPool = rq_staff_pool($conn, RQ_APPROVER_ROLE_SLUGS);

    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare('SELECT * FROM vacancy_requisitions WHERE id = ? AND requested_by = ? FOR UPDATE');
        $stmt->bind_param('ii', $id, $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) throw new DomainException('Requisition not found.');
        if (!in_array($row['status'], RQ_EDITABLE, true)) throw new DomainException('This requisition has already been submitted.');

        [, $errors] = rq_validate(rq_row_to_input($row), 'submit', $hmPool, $apPool, $userId, null);
        if ($errors) throw new DomainException(implode(' ', $errors));

        $round = (int)$row['round'] + 1;
        $steps = [['hiring_manager', (int)$row['hiring_manager_id']]];
        foreach (rq_chain_ids($row) as $aid) $steps[] = ['approver', $aid];

        $ins = $conn->prepare(
            'INSERT INTO requisition_approvals (requisition_id, round, step_no, stage, approver_id, status, pending_since)
             VALUES (?,?,?,?,?,?,?)'
        );
        $now = date('Y-m-d H:i:s');
        foreach ($steps as $i => [$stage, $approver]) {
            $stepNo  = $i + 1;
            $status  = $i === 0 ? 'pending' : 'waiting';
            $since   = $i === 0 ? $now : null;
            $ins->bind_param('iiisiss', $id, $round, $stepNo, $stage, $approver, $status, $since);
            $ins->execute();
        }
        $ins->close();

        $stmt = $conn->prepare(
            "UPDATE vacancy_requisitions
             SET status = 'pending_manager', round = ?, submitted_at = ?, decided_at = NULL, decision_note = NULL
             WHERE id = ?"
        );
        $stmt->bind_param('isi', $round, $now, $id);
        $stmt->execute();
        $stmt->close();

        rq_log($conn, $id, $userId, $round > 1 ? 'resubmitted' : 'submitted', 'Approval round ' . $round . ' started');
        $conn->commit();
        return [true, 'Submitted for approval. The hiring manager has been asked to review it.'];
    } catch (DomainException $e) {
        $conn->rollback();
        return [false, $e->getMessage()];
    } catch (Throwable $t) {
        $conn->rollback();
        error_log('rq_submit: ' . $t->getMessage());
        return [false, 'Something went wrong while submitting. Please try again.'];
    }
}

/**
 * Records an approver's decision. $decision: approved | rejected | changes_requested.
 * Returns [ok, message, requisitionId].
 */
function rq_decide(mysqli $conn, int $approvalId, int $userId, string $decision, string $comment): array
{
    $comment = trim($comment);
    $reqId = 0;

    $conn->begin_transaction();
    try {
        if (!in_array($decision, ['approved', 'rejected', 'changes_requested'], true)) throw new DomainException('Unknown decision.');
        if ($decision !== 'approved' && mb_strlen($comment) < 5) throw new DomainException('Please give a reason so the requester knows what to do next.');
        if (mb_strlen($comment) > 1000) throw new DomainException('The comment is too long (1000 characters max).');

        $stmt = $conn->prepare(
            'SELECT a.*, r.status AS req_status, r.round AS req_round, r.title AS req_title, r.reference AS req_ref
             FROM requisition_approvals a INNER JOIN vacancy_requisitions r ON r.id = a.requisition_id
             WHERE a.id = ? FOR UPDATE'
        );
        $stmt->bind_param('i', $approvalId);
        $stmt->execute();
        $a = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$a || (int)$a['approver_id'] !== $userId) throw new DomainException('This approval is not assigned to you.');
        $reqId = (int)$a['requisition_id'];
        if ($a['status'] !== 'pending' || (int)$a['round'] !== (int)$a['req_round'] || !in_array($a['req_status'], RQ_IN_REVIEW, true)) {
            throw new DomainException('This requisition is no longer waiting for your decision.');
        }

        $now = date('Y-m-d H:i:s');
        $stmt = $conn->prepare('UPDATE requisition_approvals SET status = ?, comment = ?, decided_at = ? WHERE id = ?');
        $stmt->bind_param('sssi', $decision, $comment, $now, $approvalId);
        $stmt->execute();
        $stmt->close();

        $who   = RQ_STAGES[$a['stage']] ?? 'Review';
        $round = (int)$a['round'];
        $msg   = '';

        if ($decision === 'approved') {
            $stmt = $conn->prepare("SELECT id FROM requisition_approvals WHERE requisition_id = ? AND round = ? AND status = 'waiting' ORDER BY step_no ASC LIMIT 1");
            $stmt->bind_param('ii', $reqId, $round);
            $stmt->execute();
            $next = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            rq_log($conn, $reqId, $userId, 'approved', $who . ($comment !== '' ? ': ' . $comment : ''));

            if ($next) {
                $nid = (int)$next['id'];
                $stmt = $conn->prepare("UPDATE requisition_approvals SET status = 'pending', pending_since = ? WHERE id = ?");
                $stmt->bind_param('si', $now, $nid);
                $stmt->execute();
                $stmt->close();
                $stmt = $conn->prepare("UPDATE vacancy_requisitions SET status = 'pending_approval' WHERE id = ?");
                $stmt->bind_param('i', $reqId);
                $stmt->execute();
                $stmt->close();
                $msg = 'Approved. It has moved to the next approver.';
            } else {
                $stmt = $conn->prepare("UPDATE vacancy_requisitions SET status = 'approved', decided_at = ?, decision_note = NULL WHERE id = ?");
                $stmt->bind_param('si', $now, $reqId);
                $stmt->execute();
                $stmt->close();
                rq_log($conn, $reqId, $userId, 'final_approved', 'All approvals complete. The recruiter can now activate the vacancy.');
                $msg = 'Approved. All approvals are complete, so the recruiter can now activate the vacancy.';
            }
        } else {
            $final = $decision === 'rejected' ? 'rejected' : 'changes_requested';
            $stmt = $conn->prepare("UPDATE requisition_approvals SET status = 'skipped' WHERE requisition_id = ? AND round = ? AND status = 'waiting'");
            $stmt->bind_param('ii', $reqId, $round);
            $stmt->execute();
            $stmt->close();
            $stmt = $conn->prepare('UPDATE vacancy_requisitions SET status = ?, decided_at = ?, decision_note = ? WHERE id = ?');
            $stmt->bind_param('sssi', $final, $now, $comment, $reqId);
            $stmt->execute();
            $stmt->close();
            rq_log($conn, $reqId, $userId, $decision, $who . ': ' . $comment);
            $msg = $decision === 'rejected' ? 'Requisition rejected.' : 'Sent back to the recruiter for changes.';
        }

        $conn->commit();
        return [true, $msg, $reqId];
    } catch (DomainException $e) {
        $conn->rollback();
        return [false, $e->getMessage(), $reqId];
    } catch (Throwable $t) {
        $conn->rollback();
        error_log('rq_decide: ' . $t->getMessage());
        return [false, 'Something went wrong while saving the decision. Please try again.', $reqId];
    }
}

/** Withdraws a requisition that has not been activated. Returns [ok, message]. */
function rq_cancel(mysqli $conn, int $id, int $userId, string $reason): array
{
    $reason = trim($reason);
    if (mb_strlen($reason) > 500) return [false, 'The reason is too long (500 characters max).'];

    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare('SELECT status, round FROM vacancy_requisitions WHERE id = ? AND requested_by = ? FOR UPDATE');
        $stmt->bind_param('ii', $id, $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) throw new DomainException('Requisition not found.');
        if (!in_array($row['status'], RQ_CANCELLABLE, true)) throw new DomainException('This requisition can no longer be cancelled.');

        $round = (int)$row['round'];
        $stmt = $conn->prepare("UPDATE requisition_approvals SET status = 'skipped' WHERE requisition_id = ? AND round = ? AND status IN ('waiting','pending')");
        $stmt->bind_param('ii', $id, $round);
        $stmt->execute();
        $stmt->close();

        $now = date('Y-m-d H:i:s');
        $stmt = $conn->prepare("UPDATE vacancy_requisitions SET status = 'cancelled', decided_at = ?, decision_note = ? WHERE id = ?");
        $stmt->bind_param('ssi', $now, $reason, $id);
        $stmt->execute();
        $stmt->close();

        rq_log($conn, $id, $userId, 'cancelled', $reason);
        $conn->commit();
        return [true, 'Requisition cancelled.'];
    } catch (DomainException $e) {
        $conn->rollback();
        return [false, $e->getMessage()];
    } catch (Throwable $t) {
        $conn->rollback();
        error_log('rq_cancel: ' . $t->getMessage());
        return [false, 'Something went wrong. Please try again.'];
    }
}

/** Copies a rejected/cancelled requisition into a fresh draft. Returns the new id or null. */
function rq_duplicate(mysqli $conn, int $id, int $userId): ?int
{
    $row = rq_fetch($conn, $id);
    if (!$row || (int)$row['requested_by'] !== $userId || !in_array($row['status'], ['rejected', 'cancelled'], true)) return null;

    $d = [];
    foreach (array_keys(RQ_FIELDS) as $f) $d[$f] = $row[$f];
    $newId = rq_save($conn, $d, null, $userId);
    rq_log($conn, $newId, $userId, 'created', 'Copied from ' . ($row['reference'] ?: ('#' . $id)));
    return $newId;
}

/**
 * Turns an approved requisition into a vacancy (an `opportunities` record).
 * $openStatus is the status the new vacancy gets ('draft' or 'published').
 * Returns [ok, message, opportunityId].
 */
function rq_activate(mysqli $conn, int $id, int $userId, string $openStatus): array
{
    require_once __DIR__ . '/_vacancy_helpers.php';

    if (!rc_has_table($conn, 'opportunities')) return [false, 'The opportunities table was not found.', 0];

    $cols = vm_columns($conn);
    if (!isset($cols['title'])) return [false, 'The opportunities table has no title column.', 0];
    $statusOptions = vm_status_options($cols);
    if (!in_array($openStatus, ['draft', 'published'], true) || !in_array($openStatus, $statusOptions, true)) {
        return [false, 'Choose a valid starting status for the vacancy.', 0];
    }

    $conn->begin_transaction();
    try {
        $stmt = $conn->prepare('SELECT * FROM vacancy_requisitions WHERE id = ? AND requested_by = ? FOR UPDATE');
        $stmt->bind_param('ii', $id, $userId);
        $stmt->execute();
        $r = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$r) throw new DomainException('Requisition not found.');
        if ($r['status'] !== 'approved' || !empty($r['opportunity_id'])) {
            throw new DomainException('Only an approved requisition that has not been activated can create a vacancy.');
        }
        if ($openStatus === 'published' && !empty($r['target_close_date']) && vm_days_until((string)$r['target_close_date']) < 0) {
            throw new DomainException('The target closing date has passed. Start it as a draft, or ask for the requisition to be revised.');
        }

        $data = [];
        $add = static function (string $name, $value, string $t) use (&$data, $cols): void {
            if (isset($cols[$name]) && $value !== null && $value !== '') $data[$name] = ['v' => $value, 't' => $t];
        };
        $typeOptions = vm_enum_options($cols, 'type');
        $type = (string)$r['vacancy_type'];
        if ($typeOptions !== null && !in_array($type, $typeOptions, true)) $type = '';

        $add('title', $r['title'], 's');
        $add('organisation', $r['organisation'], 's');
        $add('type', $type, 's');
        $add('province', $r['province'], 's');
        $add('city', $r['city'], 's');
        $add('application_open_date', $r['target_open_date'], 's');
        $add('application_close_date', $r['target_close_date'], 's');
        $add('available_positions', $r['positions'] !== null ? (int)$r['positions'] : null, 'i');
        $add('status', $openStatus, 's');
        foreach (['description', 'job_description', 'summary'] as $c) if (isset($cols[$c]) && !isset($data[$c])) { $add($c, $r['job_summary'], 's'); break; }
        foreach (['requirements', 'minimum_requirements'] as $c) if (isset($cols[$c]) && !isset($data[$c])) { $add($c, $r['requirements'], 's'); break; }

        $blockers = vm_create_blockers($cols, array_keys($data));
        if ($blockers) {
            throw new DomainException('The opportunities table requires a value for: ' . implode(', ', $blockers) . '. Create the vacancy in opportunity management and link it manually.');
        }

        $names = array_keys($data);
        $sql = 'INSERT INTO opportunities (' . implode(',', array_map(static fn($n) => '`' . $n . '`', $names)) . ') VALUES ('
             . implode(',', array_fill(0, count($names), '?')) . ')';
        $stmt = $conn->prepare($sql);
        if (!$stmt) throw new RuntimeException($conn->error);
        $types = ''; $vals = [];
        foreach ($data as $x) { $types .= $x['t']; $vals[] = $x['v']; }
        $stmt->bind_param($types, ...$vals);
        $stmt->execute();
        $oppId = (int)$conn->insert_id;
        $stmt->close();

        $now = date('Y-m-d H:i:s');
        $stmt = $conn->prepare("UPDATE vacancy_requisitions SET status = 'activated', opportunity_id = ?, activated_at = ?, activated_by = ? WHERE id = ?");
        $stmt->bind_param('isii', $oppId, $now, $userId, $id);
        $stmt->execute();
        $stmt->close();

        rq_log($conn, $id, $userId, 'activated', 'Vacancy #' . $oppId . ' created as ' . $openStatus);
        $conn->commit();
        return [true, 'Vacancy created' . ($openStatus === 'published' ? ' and published.' : ' as a draft.'), $oppId];
    } catch (DomainException $e) {
        $conn->rollback();
        return [false, $e->getMessage(), 0];
    } catch (Throwable $t) {
        $conn->rollback();
        error_log('rq_activate: ' . $t->getMessage());
        return [false, 'Something went wrong while creating the vacancy. Please try again.', 0];
    }
}

/* ==================================================================
 | Authorisation gate used by vacancies.php
 * ==================================================================*/

/** True when approval is required before a vacancy may be opened to applicants. */
function rq_gate_enabled(mysqli $conn): bool
{
    return RQ_ENFORCE_APPROVAL && rc_has_table($conn, 'vacancy_requisitions');
}

/** A vacancy is authorised when it was created from an approved (activated) requisition. */
function rq_opportunity_authorised(mysqli $conn, int $opportunityId): bool
{
    if (!rq_gate_enabled($conn)) return true;
    $stmt = $conn->prepare("SELECT 1 FROM vacancy_requisitions WHERE opportunity_id = ? AND status = 'activated' LIMIT 1");
    if (!$stmt) return false;
    $stmt->bind_param('i', $opportunityId);
    $stmt->execute();
    $ok = (bool)$stmt->get_result()->fetch_row();
    $stmt->close();
    return $ok;
}

/** The requisition linked to a vacancy, if any (for display on vacancy pages). */
function rq_for_opportunity(mysqli $conn, int $opportunityId): ?array
{
    if (!rc_has_table($conn, 'vacancy_requisitions')) return null;
    $stmt = $conn->prepare('SELECT id, reference, status FROM vacancy_requisitions WHERE opportunity_id = ? LIMIT 1');
    if (!$stmt) return null;
    $stmt->bind_param('i', $opportunityId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

/* ==================================================================
 | Shared presentation
 * ==================================================================*/

function rq_styles(): void
{
    static $printed = false;
    if ($printed) return;
    $printed = true;
    ?>
<style>
.rq-stats{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:14px;margin-bottom:22px}
.rq-stat{padding:18px;border-radius:16px;background:rgba(127,127,127,.08);border:1px solid rgba(127,127,127,.18);color:inherit;text-decoration:none;display:block}
.rq-stat strong{display:block;font-size:26px;line-height:1}
.rq-stat span{display:block;margin-top:8px;font-size:13px;opacity:.75}
.rq-toolbar{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;margin-bottom:16px}
.rq-toolbar label,.rq-field label{display:flex;flex-direction:column;gap:6px;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;opacity:.85}
.rq-input,.rq-select,.rq-textarea{box-sizing:border-box;padding:10px 12px;border-radius:10px;border:1px solid rgba(127,127,127,.35);background:transparent;color:inherit;font:inherit;min-width:200px;width:100%}
.rq-toolbar .rq-input,.rq-toolbar .rq-select{width:auto}
.rq-textarea{min-height:110px;resize:vertical}
.rq-select option{color:#172b4d}
.rq-cell small{display:block;opacity:.65;margin-top:3px}
.rq-warn{color:#d97706;font-weight:700}
.rq-pri{display:inline-block;padding:2px 9px;border-radius:999px;font-size:11px;font-weight:700;background:rgba(127,127,127,.14)}
.rq-pri--high{background:rgba(217,119,6,.18);color:#d97706}
.rq-pri--urgent{background:rgba(220,38,38,.16);color:#dc2626}
.rq-form{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px}
.rq-field{display:flex;flex-direction:column;gap:6px}
.rq-field--wide{grid-column:1/-1}
.rq-field--two{grid-column:span 2}
.rq-field small{font-size:12px;opacity:.65;font-weight:400;text-transform:none;letter-spacing:0}
.rq-section{grid-column:1/-1;margin:8px 0 -4px;padding-top:14px;border-top:1px solid rgba(127,127,127,.2);font-size:13px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;opacity:.8}
.rq-section:first-child{border-top:0;padding-top:0;margin-top:0}
.rq-actions{display:flex;flex-wrap:wrap;gap:10px;align-items:center}
.rq-errors{margin:0 0 18px;padding:14px 18px;border-radius:12px;background:rgba(220,38,38,.10);border:1px solid rgba(220,38,38,.35);color:#b91c1c}
.rq-errors ul{margin:6px 0 0 18px;padding:0}
.rq-dl{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px 22px;margin:0}
.rq-dl div{min-width:0}
.rq-dl dt{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;opacity:.6;margin-bottom:4px}
.rq-dl dd{margin:0;overflow-wrap:anywhere}
.rq-prose{white-space:pre-wrap;line-height:1.55}
.rq-timeline{list-style:none;margin:0;padding:0}
.rq-timeline li{position:relative;display:flex;gap:14px;padding:0 0 20px 0}
.rq-timeline li:not(:last-child)::before{content:"";position:absolute;left:15px;top:32px;bottom:2px;width:2px;background:rgba(127,127,127,.25)}
.rq-dot{flex:0 0 32px;height:32px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:13px;background:rgba(127,127,127,.18)}
.rq-dot--approved{background:rgba(22,163,74,.2);color:#16a34a}
.rq-dot--pending{background:rgba(36,84,216,.2);color:#3b6cf0}
.rq-dot--rejected{background:rgba(220,38,38,.2);color:#dc2626}
.rq-dot--changes_requested{background:rgba(217,119,6,.22);color:#d97706}
.rq-timeline strong{display:block}
.rq-timeline small{display:block;opacity:.7;margin-top:2px}
.rq-quote{margin-top:6px;padding:8px 12px;border-left:3px solid rgba(127,127,127,.4);background:rgba(127,127,127,.08);border-radius:0 8px 8px 0;font-size:13px}
.rq-decision{display:grid;gap:10px}
.rq-decision textarea{min-height:80px}
.rq-queue{display:grid;gap:16px}
.rq-queue__item{border:1px solid rgba(127,127,127,.22);border-radius:16px;padding:18px;display:grid;grid-template-columns:minmax(0,1.4fr) minmax(0,1fr);gap:20px}
.rq-queue__meta{display:flex;flex-wrap:wrap;gap:8px 16px;font-size:13px;opacity:.8;margin:8px 0}
.rq-btn-danger{background:#dc2626!important;border-color:#dc2626!important;color:#fff!important}
.rq-btn-warn{background:transparent!important;border:1px solid #d97706!important;color:#d97706!important}
.rq-grid2{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr);gap:20px;align-items:start}
@media(max-width:1100px){.rq-stats{grid-template-columns:repeat(3,minmax(0,1fr))}.rq-grid2,.rq-queue__item{grid-template-columns:1fr}}
@media(max-width:760px){.rq-form,.rq-dl{grid-template-columns:repeat(2,minmax(0,1fr))}.rq-field--two{grid-column:1/-1}.rq-stats{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:520px){.rq-form,.rq-dl,.rq-stats{grid-template-columns:1fr}}
</style>
    <?php
}

function rq_priority_badge(string $p): string
{
    $label = RQ_PRIORITIES[$p] ?? ucfirst($p);
    return '<span class="rq-pri rq-pri--' . e(preg_replace('/[^a-z]/', '', $p)) . '">' . e($label) . '</span>';
}

function rq_wait_days(?string $since): ?int
{
    if (!$since) return null;
    $ts = strtotime($since);
    return $ts ? max(0, (int)floor((time() - $ts) / 86400)) : null;
}
