<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('programme_officer');
require_once __DIR__ . '/_helpers.php';

$user = current_user();
$conn = Database::getConnection();
$officerId = (int) ($user['id'] ?? $user['user_id'] ?? 0);
if ($officerId <= 0) {
    http_response_code(403);
    exit('Invalid Programme Officer account.');
}

$currentPage = 'issues';
$pageTitle = 'Issues & Incidents';
$flashes = render_flashes();
$errors = [];

$scope = po_scope($conn, 'p', 'c');
$scopeMode = po_scope_mode($scope);
$scopeCondition = po_scope_condition($scope);
$moduleReady = po_issue_tables_exist($conn);

$statuses = po_issue_statuses();
$severities = po_issue_severities();
$categories = po_issue_categories();
$types = po_issue_types();
$closedStates = po_issue_closed_states();

/* ------------------------------------------------------------------ lookups */
$programmes = [];
$cohorts = [];
$activities = [];
$candidates = [];
$staff = [];

if ($scopeMode !== 'none') {
    $stmt = $conn->prepare("
        SELECT DISTINCT p.id, p.name
        FROM programmes p
        LEFT JOIN cohorts c ON c.programme_id = p.id
        WHERE {$scopeCondition}
        ORDER BY p.name
    ");
    if ($stmt) {
        $stmt->bind_param('i', $officerId);
        $stmt->execute();
        $programmes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }

    $stmt = $conn->prepare("
        SELECT c.id, c.name, c.programme_id
        FROM cohorts c
        INNER JOIN programmes p ON p.id = c.programme_id
        WHERE {$scopeCondition}
        ORDER BY c.name
    ");
    if ($stmt) {
        $stmt->bind_param('i', $officerId);
        $stmt->execute();
        $cohorts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }

    if (po_has_column($conn, 'programme_activities', 'scheduled_date')) {
        $stmt = $conn->prepare("
            SELECT a.id, a.title, a.programme_id, COALESCE(a.cohort_id, 0) AS cohort_id
            FROM programme_activities a
            INNER JOIN programmes p ON p.id = a.programme_id
            LEFT JOIN cohorts c ON c.id = a.cohort_id
            WHERE {$scopeCondition} AND a.status <> 'cancelled'
            ORDER BY a.scheduled_date DESC
            LIMIT 200
        ");
        if ($stmt) {
            $stmt->bind_param('i', $officerId);
            $stmt->execute();
            $activities = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }
    }

    $stmt = $conn->prepare("
        SELECT DISTINCT u.id, u.first_name, u.last_name, c.id AS cohort_id, c.programme_id
        FROM cohort_participants cp
        INNER JOIN users u ON u.id = cp.user_id
        INNER JOIN cohorts c ON c.id = cp.cohort_id
        INNER JOIN programmes p ON p.id = c.programme_id
        WHERE {$scopeCondition} AND cp.status <> 'withdrawn'
        ORDER BY u.first_name, u.last_name
    ");
    if ($stmt) {
        $stmt->bind_param('i', $officerId);
        $stmt->execute();
        $candidates = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
}

$staffResult = $conn->query("
    SELECT u.id, u.first_name, u.last_name, r.name AS role_name
    FROM users u
    INNER JOIN roles r ON r.id = u.role_id
    WHERE u.status = 'active' AND r.slug <> 'candidate'
    ORDER BY u.first_name, u.last_name
");
if ($staffResult) {
    $staff = $staffResult->fetch_all(MYSQLI_ASSOC);
}
$staffIds = array_map('intval', array_column($staff, 'id'));

/* --------------------------------------------------------------- report form */
$form = [
    'title' => '', 'description' => '', 'impact_summary' => '',
    'issue_type' => 'issue', 'category' => 'other', 'severity' => 'medium',
    'programme_id' => 0, 'cohort_id' => 0, 'activity_id' => 0, 'candidate_id' => 0,
    'assigned_to' => 0, 'due_date' => '',
];

if ($moduleReady && $scopeMode !== 'none' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['title', 'description', 'impact_summary', 'issue_type', 'category', 'severity', 'due_date'] as $field) {
        $form[$field] = trim((string) ($_POST[$field] ?? $form[$field]));
    }
    foreach (['programme_id', 'cohort_id', 'activity_id', 'candidate_id', 'assigned_to'] as $field) {
        $form[$field] = (int) ($_POST[$field] ?? 0);
    }

    if (!validate_csrf()) {
        $errors[] = 'Your session validation failed. Refresh the page and try again.';
    }
    if ($form['title'] === '' || mb_strlen($form['title']) > 190) {
        $errors[] = 'Enter a title (maximum 190 characters).';
    }
    if ($form['description'] === '' || mb_strlen($form['description']) > 5000) {
        $errors[] = 'Describe what happened (maximum 5,000 characters).';
    }
    if (mb_strlen($form['impact_summary']) > 1000) {
        $errors[] = 'The impact summary must be 1,000 characters or fewer.';
    }
    if (!isset($types[$form['issue_type']])) {
        $errors[] = 'Choose whether this is an issue or an incident.';
    }
    if (!isset($categories[$form['category']])) {
        $errors[] = 'Choose a valid category.';
    }
    if (!isset($severities[$form['severity']])) {
        $errors[] = 'Choose a valid severity.';
    }
    if ($form['due_date'] !== '') {
        $d = DateTime::createFromFormat('!Y-m-d', $form['due_date']);
        if (!$d || $d->format('Y-m-d') !== $form['due_date']) {
            $errors[] = 'Choose a valid target resolution date.';
        }
    }
    if ($form['assigned_to'] > 0 && !in_array($form['assigned_to'], $staffIds, true)) {
        $errors[] = 'Assign the issue to an active staff member.';
    }
    if ($form['programme_id'] <= 0) {
        $errors[] = 'Select a programme.';
    }
    if ($scopeMode === 'cohort' && $form['cohort_id'] <= 0) {
        $errors[] = 'Select a cohort assigned to your account.';
    }

    if ($form['programme_id'] > 0) {
        $stmt = $conn->prepare("
            SELECT p.id FROM programmes p
            LEFT JOIN cohorts c ON c.programme_id = p.id
            WHERE p.id = ? AND {$scopeCondition} LIMIT 1
        ");
        $ok = false;
        if ($stmt) {
            $stmt->bind_param('ii', $form['programme_id'], $officerId);
            $stmt->execute();
            $ok = (bool) $stmt->get_result()->fetch_assoc();
            $stmt->close();
        }
        if (!$ok) {
            $errors[] = 'You can only report issues for programmes in your permitted scope.';
        }
    }

    if ($form['cohort_id'] > 0) {
        $stmt = $conn->prepare("
            SELECT c.id FROM cohorts c
            INNER JOIN programmes p ON p.id = c.programme_id
            WHERE c.id = ? AND c.programme_id = ? AND {$scopeCondition} LIMIT 1
        ");
        $ok = false;
        if ($stmt) {
            $stmt->bind_param('iii', $form['cohort_id'], $form['programme_id'], $officerId);
            $stmt->execute();
            $ok = (bool) $stmt->get_result()->fetch_assoc();
            $stmt->close();
        }
        if (!$ok) {
            $errors[] = 'Select a cohort that belongs to the chosen programme and your scope.';
        }
    }

    if ($form['activity_id'] > 0) {
        $stmt = $conn->prepare("
            SELECT a.id FROM programme_activities a
            INNER JOIN programmes p ON p.id = a.programme_id
            LEFT JOIN cohorts c ON c.id = a.cohort_id
            WHERE a.id = ? AND a.programme_id = ? AND {$scopeCondition} LIMIT 1
        ");
        $ok = false;
        if ($stmt) {
            $stmt->bind_param('iii', $form['activity_id'], $form['programme_id'], $officerId);
            $stmt->execute();
            $ok = (bool) $stmt->get_result()->fetch_assoc();
            $stmt->close();
        }
        if (!$ok) {
            $errors[] = 'Select an activity from the chosen programme.';
        }
    }

    if ($form['candidate_id'] > 0) {
        $stmt = $conn->prepare("
            SELECT cp.user_id FROM cohort_participants cp
            INNER JOIN cohorts c ON c.id = cp.cohort_id
            INNER JOIN programmes p ON p.id = c.programme_id
            WHERE cp.user_id = ? AND c.programme_id = ? AND {$scopeCondition} LIMIT 1
        ");
        $ok = false;
        if ($stmt) {
            $stmt->bind_param('iii', $form['candidate_id'], $form['programme_id'], $officerId);
            $stmt->execute();
            $ok = (bool) $stmt->get_result()->fetch_assoc();
            $stmt->close();
        }
        if (!$ok) {
            $errors[] = 'Select a participant from the chosen programme.';
        }
    }

    if (!$errors) {
        $cohortValue = $form['cohort_id'] > 0 ? $form['cohort_id'] : null;
        $activityValue = $form['activity_id'] > 0 ? $form['activity_id'] : null;
        $candidateValue = $form['candidate_id'] > 0 ? $form['candidate_id'] : null;
        $assigneeValue = $form['assigned_to'] > 0 ? $form['assigned_to'] : null;
        $impactValue = $form['impact_summary'] !== '' ? $form['impact_summary'] : null;
        $dueValue = $form['due_date'] !== '' ? $form['due_date'] : null;
        $status = $assigneeValue ? 'assigned' : 'open';

        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("
                INSERT INTO programme_issues
                    (programme_id, cohort_id, activity_id, candidate_id, title, description, impact_summary,
                     issue_type, category, severity, status, reported_by, assigned_to, due_date)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            if (!$stmt) {
                throw new RuntimeException($conn->error);
            }
            $stmt->bind_param(
                'iiiisssssssiis',
                $form['programme_id'], $cohortValue, $activityValue, $candidateValue,
                $form['title'], $form['description'], $impactValue,
                $form['issue_type'], $form['category'], $form['severity'], $status,
                $officerId, $assigneeValue, $dueValue
            );
            if (!$stmt->execute()) {
                $err = $stmt->error;
                $stmt->close();
                throw new RuntimeException($err);
            }
            $issueId = (int) $conn->insert_id;
            $stmt->close();

            po_issue_log($conn, $issueId, $officerId, 'reported', null, $severities[$form['severity']], $form['description']);
            if ($assigneeValue) {
                $name = '';
                foreach ($staff as $s) {
                    if ((int) $s['id'] === $assigneeValue) {
                        $name = trim($s['first_name'] . ' ' . $s['last_name']);
                    }
                }
                po_issue_log($conn, $issueId, $officerId, 'assigned', 'Unassigned', $name, 'Assigned when reported.');
            }
            $conn->commit();
        } catch (Throwable $ex) {
            $conn->rollback();
            error_log('[Issues] create failed: ' . $ex->getMessage());
            $issueId = 0;
            $errors[] = 'The issue could not be saved. Check the database migration and try again.';
        }

        if (!$errors && $issueId > 0) {
            po_issue_audit($conn, $officerId, 'issue_reported', 'Reported ' . $form['issue_type'] . ': ' . $form['title'], $issueId);
            set_flash('success', ucfirst($form['issue_type']) . ' reported', po_issue_reference($issueId, $form['issue_type']) . ' has been logged.');
            safe_redirect('programme_officer/issue_view.php?id=' . $issueId);
        }
    }
}

/* ------------------------------------------------------------------ filters */
$search = trim((string) ($_GET['search'] ?? ''));
$fStatus = (string) ($_GET['status'] ?? '');
$fSeverity = (string) ($_GET['severity'] ?? '');
$fCategory = (string) ($_GET['category'] ?? '');
$fProgramme = (int) ($_GET['programme_id'] ?? 0);
$fMine = !empty($_GET['mine']);
$fOverdue = !empty($_GET['overdue']);

$rows = [];
$stats = ['total' => 0, 'open' => 0, 'critical' => 0, 'escalated' => 0, 'overdue' => 0, 'resolved' => 0];

if ($moduleReady && $scopeMode !== 'none') {
    $stmt = $conn->prepare("
        SELECT COUNT(*) AS total,
               COALESCE(SUM(i.status NOT IN ('resolved','closed')), 0) AS open_count,
               COALESCE(SUM(i.severity = 'critical' AND i.status NOT IN ('resolved','closed')), 0) AS critical_count,
               COALESCE(SUM(i.status = 'escalated'), 0) AS escalated_count,
               COALESCE(SUM(i.status NOT IN ('resolved','closed') AND i.due_date IS NOT NULL AND i.due_date < CURDATE()), 0) AS overdue_count,
               COALESCE(SUM(i.status IN ('resolved','closed')), 0) AS resolved_count
        FROM programme_issues i
        INNER JOIN programmes p ON p.id = i.programme_id
        LEFT JOIN cohorts c ON c.id = i.cohort_id
        WHERE {$scopeCondition}
    ");
    if ($stmt) {
        $stmt->bind_param('i', $officerId);
        $stmt->execute();
        $r = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();
        $stats = [
            'total' => (int) ($r['total'] ?? 0),
            'open' => (int) ($r['open_count'] ?? 0),
            'critical' => (int) ($r['critical_count'] ?? 0),
            'escalated' => (int) ($r['escalated_count'] ?? 0),
            'overdue' => (int) ($r['overdue_count'] ?? 0),
            'resolved' => (int) ($r['resolved_count'] ?? 0),
        ];
    }

    $where = [$scopeCondition];
    $params = [$officerId];
    $bind = 'i';
    if ($search !== '') {
        $where[] = '(i.title LIKE ? OR i.description LIKE ? OR p.name LIKE ? OR c.name LIKE ? OR i.id = ?)';
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like, $like, (int) preg_replace('/\D+/', '', $search));
        $bind .= 'ssssi';
    }
    if ($fStatus === 'active') {
        $where[] = "i.status NOT IN ('resolved','closed')";
    } elseif (isset($statuses[$fStatus])) {
        $where[] = 'i.status = ?';
        $params[] = $fStatus;
        $bind .= 's';
    }
    if (isset($severities[$fSeverity])) {
        $where[] = 'i.severity = ?';
        $params[] = $fSeverity;
        $bind .= 's';
    }
    if (isset($categories[$fCategory])) {
        $where[] = 'i.category = ?';
        $params[] = $fCategory;
        $bind .= 's';
    }
    if ($fProgramme > 0) {
        $where[] = 'p.id = ?';
        $params[] = $fProgramme;
        $bind .= 'i';
    }
    if ($fMine) {
        $where[] = 'i.assigned_to = ?';
        $params[] = $officerId;
        $bind .= 'i';
    }
    if ($fOverdue) {
        $where[] = "i.status NOT IN ('resolved','closed') AND i.due_date IS NOT NULL AND i.due_date < CURDATE()";
    }

    $stmt = $conn->prepare("
        SELECT i.*, p.name AS programme_name, c.name AS cohort_name,
               TRIM(CONCAT_WS(' ', au.first_name, au.last_name)) AS assignee_name
        FROM programme_issues i
        INNER JOIN programmes p ON p.id = i.programme_id
        LEFT JOIN cohorts c ON c.id = i.cohort_id
        LEFT JOIN users au ON au.id = i.assigned_to
        WHERE " . implode(' AND ', $where) . "
        ORDER BY (i.status IN ('resolved','closed')) ASC,
                 FIELD(i.severity, 'critical', 'high', 'medium', 'low'),
                 i.created_at DESC
        LIMIT 300
    ");
    if ($stmt) {
        $stmt->bind_param($bind, ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    } else {
        $errors[] = 'Issues could not be loaded.';
    }
}

$formOpen = (bool) $errors;

require __DIR__ . '/_layout_start.php';
?>
<link rel="stylesheet" href="<?= url('programme_officer/issues.css') ?>?v=1">

<div class="po-page-header">
    <div>
        <span class="po-page-header__eyebrow">Operations &amp; Risk</span>
        <h2>Issues &amp; Incidents</h2>
        <p>Report, assign, escalate and resolve operational issues affecting programme delivery, with a full audit trail.</p>
    </div>
    <?php if ($moduleReady): ?><a class="po-btn po-btn--primary" href="#issueForm" data-open-issue-form><i class="fas fa-plus"></i> Report issue</a><?php endif; ?>
</div>

<?php foreach ($errors as $error): ?>
    <div class="po-alert"><i class="fas fa-circle-exclamation"></i><div><?= e($error) ?></div></div>
<?php endforeach; ?>

<?php if (!$moduleReady): ?>
    <div class="po-alert"><i class="fas fa-database"></i><div><strong>Database setup required.</strong><span>Import <code>database/programme_issue_management.sql</code> before using this module.</span></div></div>
<?php endif; ?>

<section class="po-stats po-stats--5">
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--blue"><i class="fas fa-folder-open"></i></span><strong><?= number_format($stats['open']) ?></strong><span>Open issues</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--orange"><i class="fas fa-triangle-exclamation"></i></span><strong><?= number_format($stats['critical']) ?></strong><span>Critical</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--purple"><i class="fas fa-arrow-up-right-dots"></i></span><strong><?= number_format($stats['escalated']) ?></strong><span>Escalated</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--cyan"><i class="fas fa-clock"></i></span><strong><?= number_format($stats['overdue']) ?></strong><span>Overdue</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--green"><i class="fas fa-circle-check"></i></span><strong><?= number_format($stats['resolved']) ?></strong><span>Resolved / closed</span></article>
</section>

<?php if ($moduleReady): ?>
<details class="po-card po-issue-form-card" id="issueForm" <?= $formOpen ? 'open' : '' ?>>
    <summary class="po-card__header"><div><h3>Report an issue or incident</h3><p>Capture what happened, who is affected and who should act.</p></div><i class="fas fa-chevron-down"></i></summary>
    <form method="post" class="po-activity-form" action="<?= url('programme_officer/issues.php') ?>">
        <?= csrf_field() ?>
        <div class="po-activity-form__field po-activity-form__field--wide">
            <label for="issueTitle">Title</label>
            <input id="issueTitle" name="title" maxlength="190" required value="<?= e($form['title']) ?>" placeholder="e.g. Training venue double-booked on Friday">
        </div>
        <div class="po-activity-form__field po-activity-form__field--wide">
            <label for="issueDescription">What happened?</label>
            <textarea id="issueDescription" name="description" rows="4" maxlength="5000" required placeholder="Describe the issue, when it occurred and what is known so far"><?= e($form['description']) ?></textarea>
        </div>
        <div class="po-activity-form__field po-activity-form__field--wide">
            <label for="issueImpact">Impact <span>(optional)</span></label>
            <input id="issueImpact" name="impact_summary" maxlength="1000" value="<?= e($form['impact_summary']) ?>" placeholder="Who or what is affected, and how">
        </div>
        <div class="po-activity-form__field">
            <label for="issueType">Type</label>
            <select id="issueType" name="issue_type">
                <?php foreach ($types as $k => $l): ?><option value="<?= e($k) ?>" <?= $form['issue_type'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="po-activity-form__field">
            <label for="issueCategory">Category</label>
            <select id="issueCategory" name="category">
                <?php foreach ($categories as $k => $l): ?><option value="<?= e($k) ?>" <?= $form['category'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="po-activity-form__field">
            <label for="issueSeverity">Severity</label>
            <select id="issueSeverity" name="severity">
                <?php foreach ($severities as $k => $l): ?><option value="<?= e($k) ?>" <?= $form['severity'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="po-activity-form__field">
            <label for="issueDue">Target resolution <span>(optional)</span></label>
            <input id="issueDue" type="date" name="due_date" value="<?= e($form['due_date']) ?>">
        </div>
        <div class="po-activity-form__field">
            <label for="issueProgramme">Programme</label>
            <select id="issueProgramme" name="programme_id" required>
                <option value="">Select a programme</option>
                <?php foreach ($programmes as $p): ?><option value="<?= (int) $p['id'] ?>" <?= $form['programme_id'] === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="po-activity-form__field">
            <label for="issueCohort">Cohort <?= $scopeMode === 'cohort' ? '' : '<span>(optional)</span>' ?></label>
            <select id="issueCohort" name="cohort_id" <?= $scopeMode === 'cohort' ? 'required' : '' ?>>
                <?php if ($scopeMode === 'cohort'): ?><option value="">Select a cohort</option><?php else: ?><option value="0">Programme-wide</option><?php endif; ?>
                <?php foreach ($cohorts as $c): ?><option value="<?= (int) $c['id'] ?>" data-programme="<?= (int) $c['programme_id'] ?>" <?= $form['cohort_id'] === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="po-activity-form__field">
            <label for="issueActivity">Related activity <span>(optional)</span></label>
            <select id="issueActivity" name="activity_id">
                <option value="0">None</option>
                <?php foreach ($activities as $a): ?><option value="<?= (int) $a['id'] ?>" data-programme="<?= (int) $a['programme_id'] ?>" data-cohort="<?= (int) $a['cohort_id'] ?>" <?= $form['activity_id'] === (int) $a['id'] ? 'selected' : '' ?>><?= e($a['title']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="po-activity-form__field">
            <label for="issueCandidate">Affected participant <span>(optional)</span></label>
            <select id="issueCandidate" name="candidate_id">
                <option value="0">None</option>
                <?php foreach ($candidates as $cand): ?><option value="<?= (int) $cand['id'] ?>" data-programme="<?= (int) $cand['programme_id'] ?>" data-cohort="<?= (int) $cand['cohort_id'] ?>" <?= $form['candidate_id'] === (int) $cand['id'] ? 'selected' : '' ?>><?= e(trim($cand['first_name'] . ' ' . $cand['last_name'])) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="po-activity-form__field po-activity-form__field--wide">
            <label for="issueAssignee">Assign to <span>(optional)</span></label>
            <select id="issueAssignee" name="assigned_to">
                <option value="0">Leave unassigned</option>
                <?php foreach ($staff as $s): ?><option value="<?= (int) $s['id'] ?>" <?= $form['assigned_to'] === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['first_name'] . ' ' . $s['last_name'] . ' — ' . $s['role_name']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="po-activity-form__actions po-activity-form__field--wide">
            <button class="po-btn po-btn--primary" type="submit"><i class="fas fa-flag"></i> Submit report</button>
        </div>
    </form>
</details>

<form class="po-filter" method="get">
    <div class="po-field po-field--grow"><label for="fSearch">Search</label>
        <div class="po-input-icon"><i class="fas fa-magnifying-glass"></i><input id="fSearch" name="search" value="<?= e($search) ?>" placeholder="Title, description, programme, cohort or ID"></div>
    </div>
    <div class="po-field"><label for="fStatus">Status</label>
        <select id="fStatus" name="status"><option value="">All</option><option value="active" <?= $fStatus === 'active' ? 'selected' : '' ?>>Unresolved</option>
            <?php foreach ($statuses as $k => $l): ?><option value="<?= e($k) ?>" <?= $fStatus === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
        </select></div>
    <div class="po-field"><label for="fSeverity">Severity</label>
        <select id="fSeverity" name="severity"><option value="">All</option>
            <?php foreach ($severities as $k => $l): ?><option value="<?= e($k) ?>" <?= $fSeverity === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
        </select></div>
    <div class="po-field"><label for="fCategory">Category</label>
        <select id="fCategory" name="category"><option value="">All</option>
            <?php foreach ($categories as $k => $l): ?><option value="<?= e($k) ?>" <?= $fCategory === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
        </select></div>
    <div class="po-field"><label for="fProgramme">Programme</label>
        <select id="fProgramme" name="programme_id"><option value="0">All</option>
            <?php foreach ($programmes as $p): ?><option value="<?= (int) $p['id'] ?>" <?= $fProgramme === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?>
        </select></div>
    <div class="po-field po-issue-checks">
        <label><input type="checkbox" name="mine" value="1" <?= $fMine ? 'checked' : '' ?>> Assigned to me</label>
        <label><input type="checkbox" name="overdue" value="1" <?= $fOverdue ? 'checked' : '' ?>> Overdue</label>
    </div>
    <div class="po-filter__actions">
        <button class="po-btn po-btn--primary" type="submit"><i class="fas fa-filter"></i> Apply</button>
        <a class="po-btn po-btn--secondary" href="<?= url('programme_officer/issues.php') ?>">Reset</a>
    </div>
</form>
<?php endif; ?>

<div class="po-card">
    <div class="po-card__header"><div><h3>Register</h3><p><?= number_format(count($rows)) ?> record(s) shown of <?= number_format($stats['total']) ?> in your scope.</p></div></div>
    <?php if (!$rows): ?>
        <div class="po-empty"><div class="po-empty__icon"><i class="fas fa-shield-check"></i></div><strong>No issues found</strong><span><?= $moduleReady ? 'Nothing matched the filters, or nothing has been reported yet.' : 'Install the module to begin tracking issues.' ?></span></div>
    <?php else: ?>
        <div class="po-table-wrap">
            <table class="po-table po-issue-table">
                <thead><tr><th>Issue</th><th>Programme / Cohort</th><th>Severity</th><th>Status</th><th>Assigned</th><th>Target / Age</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($rows as $i):
                    $overdue = po_issue_is_overdue($i);
                    $isClosed = in_array($i['status'], $closedStates, true); ?>
                    <tr>
                        <td>
                            <span class="po-issue-ref"><?= e(po_issue_reference((int) $i['id'], (string) $i['issue_type'])) ?></span>
                            <strong><a href="<?= url('programme_officer/issue_view.php?id=' . (int) $i['id']) ?>"><?= e($i['title']) ?></a></strong>
                            <span class="po-table-sub"><?= e($categories[$i['category']] ?? ucfirst((string) $i['category'])) ?> · <?= e($types[$i['issue_type']] ?? 'Issue') ?></span>
                        </td>
                        <td><?= e($i['programme_name']) ?><span class="po-table-sub"><?= e($i['cohort_name'] ?: 'Programme-wide') ?></span></td>
                        <td><span class="po-sev po-sev--<?= e($i['severity']) ?>"><?= e($severities[$i['severity']] ?? ucfirst((string) $i['severity'])) ?></span></td>
                        <td>
                            <span class="po-status po-status--<?= e(po_issue_status_class($i['status'])) ?>"><?= e($statuses[$i['status']] ?? $i['status']) ?></span>
                            <?php if ((int) $i['escalation_level'] > 0 && !$isClosed): ?><span class="po-table-sub">Escalation level <?= (int) $i['escalation_level'] ?></span><?php endif; ?>
                        </td>
                        <td><?= $i['assignee_name'] !== null && $i['assignee_name'] !== '' ? e($i['assignee_name']) : '<span class="po-table-sub">Unassigned</span>' ?></td>
                        <td>
                            <?php if (!empty($i['due_date'])): ?><?= e(po_date($i['due_date'])) ?><?php else: ?><span class="po-table-sub">No target</span><?php endif; ?>
                            <?php if ($overdue): ?><span class="po-activity-flag">Overdue</span><?php endif; ?>
                            <span class="po-table-sub"><?= $isClosed && !empty($i['resolved_at']) ? 'Resolved in ' . e(po_issue_age($i['created_at'], $i['resolved_at'])) : 'Open for ' . e(po_issue_age($i['created_at'])) ?></span>
                        </td>
                        <td class="po-table__action"><a class="po-icon-btn" href="<?= url('programme_officer/issue_view.php?id=' . (int) $i['id']) ?>" aria-label="Open <?= e($i['title']) ?>"><i class="fas fa-arrow-right"></i></a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<script>
(function () {
    var prog = document.getElementById('issueProgramme');
    var coh = document.getElementById('issueCohort');
    var act = document.getElementById('issueActivity');
    var cand = document.getElementById('issueCandidate');
    var details = document.getElementById('issueForm');
    var trigger = document.querySelector('[data-open-issue-form]');
    if (trigger && details) trigger.addEventListener('click', function () { details.open = true; });
    if (!prog) return;
    function apply(sel, test) {
        if (!sel) return;
        Array.prototype.forEach.call(sel.options, function (o) {
            if (!o.value || o.value === '0') return;
            var ok = test(o);
            o.hidden = !ok;
            o.disabled = !ok;
            if (!ok && o.selected) sel.value = sel.options[0].value;
        });
    }
    function run() {
        var p = prog.value;
        apply(coh, function (o) { return p !== '' && o.dataset.programme === p; });
        var c = coh ? coh.value : '0';
        var anyCohort = (c === '' || c === '0');
        apply(act, function (o) { return p !== '' && o.dataset.programme === p && (anyCohort || o.dataset.cohort === '0' || o.dataset.cohort === c); });
        apply(cand, function (o) { return p !== '' && o.dataset.programme === p && (anyCohort || o.dataset.cohort === c); });
    }
    prog.addEventListener('change', run);
    if (coh) coh.addEventListener('change', run);
    run();
})();
</script>
<?php require __DIR__ . '/_layout_end.php'; ?>
