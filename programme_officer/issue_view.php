<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('programme_officer');
require_once __DIR__ . '/_helpers.php';

$user = current_user();
$conn = Database::getConnection();
$officerId = (int) ($user['id'] ?? $user['user_id'] ?? 0);
$issueId = (int) (filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT) ?: 0);
if ($officerId <= 0 || $issueId <= 0) {
    http_response_code(400);
    exit('Invalid request.');
}
if (!po_issue_tables_exist($conn)) {
    http_response_code(503);
    exit('The issue management module is not installed.');
}

$currentPage = 'issues';
$pageTitle = 'Issue Details';
$flashes = render_flashes();
$errors = [];

$scope = po_scope($conn, 'p', 'c');
if (po_scope_mode($scope) === 'none') {
    http_response_code(403);
    exit('Access scope unavailable.');
}
$scopeCondition = po_scope_condition($scope);

$statuses = po_issue_statuses();
$severities = po_issue_severities();
$categories = po_issue_categories();
$types = po_issue_types();
$closedStates = po_issue_closed_states();

/* ------------------------------------------------------------- load the issue */
$stmt = $conn->prepare("
    SELECT i.*, p.name AS programme_name, c.name AS cohort_name,
           TRIM(CONCAT_WS(' ', ru.first_name, ru.last_name)) AS reporter_name,
           TRIM(CONCAT_WS(' ', au.first_name, au.last_name)) AS assignee_name,
           TRIM(CONCAT_WS(' ', eu.first_name, eu.last_name)) AS escalated_name,
           TRIM(CONCAT_WS(' ', xu.first_name, xu.last_name)) AS resolver_name,
           TRIM(CONCAT_WS(' ', cu.first_name, cu.last_name)) AS candidate_name,
           act.title AS activity_title
    FROM programme_issues i
    INNER JOIN programmes p ON p.id = i.programme_id
    LEFT JOIN cohorts c ON c.id = i.cohort_id
    LEFT JOIN users ru ON ru.id = i.reported_by
    LEFT JOIN users au ON au.id = i.assigned_to
    LEFT JOIN users eu ON eu.id = i.escalated_to
    LEFT JOIN users xu ON xu.id = i.resolved_by
    LEFT JOIN users cu ON cu.id = i.candidate_id
    LEFT JOIN programme_activities act ON act.id = i.activity_id
    WHERE i.id = ? AND {$scopeCondition}
    LIMIT 1
");
if (!$stmt) {
    // programme_activities may not be installed: retry without the activity join.
    $stmt = $conn->prepare("
        SELECT i.*, p.name AS programme_name, c.name AS cohort_name,
               TRIM(CONCAT_WS(' ', ru.first_name, ru.last_name)) AS reporter_name,
               TRIM(CONCAT_WS(' ', au.first_name, au.last_name)) AS assignee_name,
               TRIM(CONCAT_WS(' ', eu.first_name, eu.last_name)) AS escalated_name,
               TRIM(CONCAT_WS(' ', xu.first_name, xu.last_name)) AS resolver_name,
               TRIM(CONCAT_WS(' ', cu.first_name, cu.last_name)) AS candidate_name,
               NULL AS activity_title
        FROM programme_issues i
        INNER JOIN programmes p ON p.id = i.programme_id
        LEFT JOIN cohorts c ON c.id = i.cohort_id
        LEFT JOIN users ru ON ru.id = i.reported_by
        LEFT JOIN users au ON au.id = i.assigned_to
        LEFT JOIN users eu ON eu.id = i.escalated_to
        LEFT JOIN users xu ON xu.id = i.resolved_by
        LEFT JOIN users cu ON cu.id = i.candidate_id
        WHERE i.id = ? AND {$scopeCondition}
        LIMIT 1
    ");
}
if (!$stmt) {
    throw new RuntimeException('Unable to prepare issue query: ' . $conn->error);
}
$stmt->bind_param('ii', $issueId, $officerId);
$stmt->execute();
$issue = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$issue) {
    http_response_code(404);
    exit('Issue not found or you do not have permission to access it.');
}

/* -------------------------------------------------------------------- staff */
$staff = [];
$staffNames = [];
$staffResult = $conn->query("
    SELECT u.id, u.first_name, u.last_name, r.name AS role_name
    FROM users u
    INNER JOIN roles r ON r.id = u.role_id
    WHERE u.status = 'active' AND r.slug <> 'candidate'
    ORDER BY u.first_name, u.last_name
");
if ($staffResult) {
    $staff = $staffResult->fetch_all(MYSQLI_ASSOC);
    foreach ($staff as $s) {
        $staffNames[(int) $s['id']] = trim($s['first_name'] . ' ' . $s['last_name']);
    }
}

/* ---------------------------------------------------------- workflow actions */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    $comment = trim((string) ($_POST['comment'] ?? ''));
    $flashTitle = '';
    $flashMessage = '';

    if (!validate_csrf()) {
        $errors[] = 'Your session validation failed. Refresh the page and try again.';
    }
    if (mb_strlen($comment) > 5000) {
        $errors[] = 'Comments must be 5,000 characters or fewer.';
    }

    if (!$errors) {
        $conn->begin_transaction();
        try {
            $run = function (string $sql, string $types, array $values) use ($conn): void {
                $q = $conn->prepare($sql);
                if (!$q) {
                    throw new RuntimeException($conn->error);
                }
                $q->bind_param($types, ...$values);
                if (!$q->execute()) {
                    $err = $q->error;
                    $q->close();
                    throw new RuntimeException($err);
                }
                $q->close();
            };

            // Lock the row so concurrent reviewers cannot apply conflicting transitions.
            $q = $conn->prepare('SELECT status, escalation_level, assigned_to, due_date, severity, category FROM programme_issues WHERE id = ? FOR UPDATE');
            if (!$q) {
                throw new RuntimeException($conn->error);
            }
            $q->bind_param('i', $issueId);
            $q->execute();
            $cur = $q->get_result()->fetch_assoc();
            $q->close();
            if (!$cur) {
                throw new RuntimeException('Issue disappeared.');
            }
            $curStatus = (string) $cur['status'];
            $curLevel = (int) $cur['escalation_level'];
            $isClosed = in_array($curStatus, $closedStates, true);

            switch ($action) {
                case 'comment':
                    if ($comment === '') {
                        $errors[] = 'Enter a note before saving.';
                        break;
                    }
                    po_issue_log($conn, $issueId, $officerId, 'comment', null, null, $comment);
                    $flashTitle = 'Note added';
                    $flashMessage = 'Your note was added to the issue history.';
                    break;

                case 'assign':
                    $assignee = (int) ($_POST['assigned_to'] ?? 0);
                    $dueRaw = trim((string) ($_POST['due_date'] ?? ''));
                    if ($isClosed) {
                        $errors[] = 'Reopen the issue before changing its assignment.';
                    }
                    if (!isset($staffNames[$assignee])) {
                        $errors[] = 'Choose an active staff member.';
                    }
                    if ($dueRaw !== '') {
                        $d = DateTime::createFromFormat('!Y-m-d', $dueRaw);
                        if (!$d || $d->format('Y-m-d') !== $dueRaw) {
                            $errors[] = 'Choose a valid target date.';
                        }
                    }
                    if ($errors) {
                        break;
                    }
                    $newStatus = $curStatus === 'open' ? 'assigned' : $curStatus;
                    $oldDue = !empty($cur['due_date']) ? (string) $cur['due_date'] : null;
                    $due = $dueRaw !== '' ? $dueRaw : $oldDue;
                    $assigneeChanged = (int) ($cur['assigned_to'] ?? 0) !== $assignee;
                    $dueChanged = $due !== $oldDue;
                    if (!$assigneeChanged && !$dueChanged) {
                        $errors[] = 'Nothing to change: choose a different assignee or target date.';
                        break;
                    }
                    $run(
                        'UPDATE programme_issues SET assigned_to = ?, status = ?, due_date = ? WHERE id = ?',
                        'issi',
                        [$assignee, $newStatus, $due, $issueId]
                    );
                    $from = !empty($cur['assigned_to']) ? ($staffNames[(int) $cur['assigned_to']] ?? 'Previous assignee') : 'Unassigned';
                    if ($assigneeChanged) {
                        po_issue_log($conn, $issueId, $officerId, 'assigned', $from, $staffNames[$assignee], $comment);
                    }
                    if ($dueChanged) {
                        po_issue_log(
                            $conn, $issueId, $officerId, 'due_date_changed',
                            $oldDue ? po_date($oldDue) : 'No target',
                            $due ? po_date($due) : 'No target',
                            $assigneeChanged ? null : $comment
                        );
                    }
                    $flashTitle = 'Issue updated';
                    $flashMessage = ($assigneeChanged ? 'Assigned to ' . $staffNames[$assignee] . '. ' : '')
                        . ($dueChanged ? 'Target date updated.' : '');
                    break;

                case 'status':
                    $new = (string) ($_POST['new_status'] ?? '');
                    $allowed = array_values(array_diff(po_issue_transitions()[$curStatus] ?? [], ['assigned', 'escalated']));
                    $resolution = trim((string) ($_POST['resolution_summary'] ?? ''));
                    if (!in_array($new, $allowed, true)) {
                        $errors[] = 'That status change is not allowed from the current status.';
                        break;
                    }
                    if ($new === 'resolved' && ($resolution === '' || mb_strlen($resolution) > 5000)) {
                        $errors[] = 'A resolution summary is required to resolve an issue (maximum 5,000 characters).';
                    }
                    if (($new === 'on_hold' || ($isClosed && $new === 'in_progress')) && $comment === '') {
                        $errors[] = $new === 'on_hold' ? 'Explain why the issue is being put on hold.' : 'Explain why the issue is being reopened.';
                    }
                    if ($errors) {
                        break;
                    }
                    $sets = ['status = ?'];
                    $bindTypes = 's';
                    $values = [$new];
                    if ($new === 'resolved') {
                        $sets[] = 'resolution_summary = ?';
                        $sets[] = 'resolved_by = ?';
                        $sets[] = 'resolved_at = NOW()';
                        $sets[] = 'closed_at = NULL';
                        $bindTypes .= 'si';
                        array_push($values, $resolution, $officerId);
                    } elseif ($new === 'closed') {
                        $sets[] = 'closed_at = NOW()';
                    } elseif ($isClosed) {
                        $sets[] = 'resolution_summary = NULL';
                        $sets[] = 'resolved_by = NULL';
                        $sets[] = 'resolved_at = NULL';
                        $sets[] = 'closed_at = NULL';
                    }
                    if ($new === 'in_progress' && empty($cur['assigned_to'])) {
                        $sets[] = 'assigned_to = ?';
                        $bindTypes .= 'i';
                        $values[] = $officerId;
                    }
                    $bindTypes .= 'i';
                    $values[] = $issueId;
                    $run('UPDATE programme_issues SET ' . implode(', ', $sets) . ' WHERE id = ?', $bindTypes, $values);
                    po_issue_log(
                        $conn, $issueId, $officerId,
                        $isClosed && $new === 'in_progress' ? 'reopened' : 'status_changed',
                        $statuses[$curStatus] ?? $curStatus,
                        $statuses[$new] ?? $new,
                        $new === 'resolved' ? $resolution : $comment
                    );
                    $flashTitle = 'Status updated';
                    $flashMessage = 'The issue is now ' . strtolower($statuses[$new] ?? $new) . '.';
                    break;

                case 'escalate':
                    $target = (int) ($_POST['escalate_to'] ?? 0);
                    if ($isClosed) {
                        $errors[] = 'Resolved or closed issues cannot be escalated. Reopen the issue first.';
                    }
                    if ($curLevel >= 3) {
                        $errors[] = 'This issue is already at the highest escalation level.';
                    }
                    if (!isset($staffNames[$target])) {
                        $errors[] = 'Choose an active staff member to escalate to.';
                    }
                    if ($comment === '') {
                        $errors[] = 'Provide the reason for escalation.';
                    }
                    if ($errors) {
                        break;
                    }
                    $run(
                        "UPDATE programme_issues SET status = 'escalated', escalation_level = ?, escalated_to = ?, escalated_at = NOW() WHERE id = ?",
                        'iii',
                        [$curLevel + 1, $target, $issueId]
                    );
                    po_issue_log(
                        $conn, $issueId, $officerId, 'escalated',
                        $curLevel > 0 ? 'Level ' . $curLevel : 'Not escalated',
                        'Level ' . ($curLevel + 1) . ' → ' . $staffNames[$target],
                        $comment
                    );
                    $flashTitle = 'Issue escalated';
                    $flashMessage = 'Escalated to ' . $staffNames[$target] . ' (level ' . ($curLevel + 1) . ').';
                    break;

                case 'reclassify':
                    $newSev = (string) ($_POST['severity'] ?? '');
                    $newCat = (string) ($_POST['category'] ?? '');
                    if ($isClosed) {
                        $errors[] = 'Reopen the issue before changing its classification.';
                    }
                    if (!isset($severities[$newSev]) || !isset($categories[$newCat])) {
                        $errors[] = 'Choose a valid severity and category.';
                    }
                    if ($errors) {
                        break;
                    }
                    $sevChanged = $newSev !== (string) $cur['severity'];
                    $catChanged = $newCat !== (string) $cur['category'];
                    if (!$sevChanged && !$catChanged) {
                        $errors[] = 'Nothing to change: pick a different severity or category.';
                        break;
                    }
                    if ($sevChanged && $comment === '') {
                        $errors[] = 'Explain why the severity is changing.';
                        break;
                    }
                    $run('UPDATE programme_issues SET severity = ?, category = ? WHERE id = ?', 'ssi', [$newSev, $newCat, $issueId]);
                    if ($sevChanged) {
                        po_issue_log(
                            $conn, $issueId, $officerId, 'severity_changed',
                            $severities[(string) $cur['severity']] ?? (string) $cur['severity'],
                            $severities[$newSev], $comment
                        );
                    }
                    if ($catChanged) {
                        po_issue_log(
                            $conn, $issueId, $officerId, 'category_changed',
                            $categories[(string) $cur['category']] ?? (string) $cur['category'],
                            $categories[$newCat], $sevChanged ? null : $comment
                        );
                    }
                    $flashTitle = 'Classification updated';
                    $flashMessage = ($sevChanged ? 'Severity is now ' . strtolower($severities[$newSev]) . '. ' : '')
                        . ($catChanged ? 'Category updated.' : '');
                    break;

                default:
                    $errors[] = 'Unknown action.';
            }

            if ($errors) {
                $conn->rollback();
            } else {
                $conn->commit();
            }
        } catch (Throwable $ex) {
            $conn->rollback();
            error_log('[Issues] action failed: ' . $ex->getMessage());
            $errors[] = 'The action could not be saved. Please try again.';
        }

        if (!$errors) {
            po_issue_audit(
                $conn, $officerId, 'issue_' . $action,
                $flashTitle . ': ' . po_issue_reference($issueId, (string) $issue['issue_type']) . ' ' . $issue['title'],
                $issueId
            );
            set_flash('success', $flashTitle, $flashMessage);
            safe_redirect('programme_officer/issue_view.php?id=' . $issueId);
        }
    }
}

/* ------------------------------------------------------------------ history */
$stmt = $conn->prepare("
    SELECT h.*, TRIM(CONCAT_WS(' ', u.first_name, u.last_name)) AS actor_name
    FROM programme_issue_history h
    LEFT JOIN users u ON u.id = h.user_id
    WHERE h.issue_id = ?
    ORDER BY h.created_at DESC, h.id DESC
");
$history = [];
if ($stmt) {
    $stmt->bind_param('i', $issueId);
    $stmt->execute();
    $history = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

$historyIcons = [
    'reported' => 'fa-flag', 'assigned' => 'fa-user-check', 'status_changed' => 'fa-arrows-rotate',
    'escalated' => 'fa-arrow-up-right-dots', 'reopened' => 'fa-rotate-left', 'comment' => 'fa-comment',
    'due_date_changed' => 'fa-calendar-day', 'severity_changed' => 'fa-scale-balanced', 'category_changed' => 'fa-tag',
];
$historyLabels = [
    'reported' => 'Reported', 'assigned' => 'Assigned', 'status_changed' => 'Status changed',
    'escalated' => 'Escalated', 'reopened' => 'Reopened', 'comment' => 'Note added',
    'due_date_changed' => 'Target date changed', 'severity_changed' => 'Severity changed', 'category_changed' => 'Category changed',
];

$status = (string) $issue['status'];
$isClosed = in_array($status, $closedStates, true);
$overdue = po_issue_is_overdue($issue);
$ref = po_issue_reference((int) $issue['id'], (string) $issue['issue_type']);
$statusOptions = array_values(array_diff(po_issue_transitions()[$status] ?? [], ['assigned', 'escalated']));
$level = (int) $issue['escalation_level'];

require __DIR__ . '/_layout_start.php';
?>
<link rel="stylesheet" href="<?= url('programme_officer/issues.css') ?>?v=1">

<div class="po-breadcrumb"><a href="<?= url('programme_officer/issues.php') ?>">Issues &amp; Incidents</a><i class="fas fa-chevron-right"></i><span><?= e($ref) ?></span></div>

<section class="po-detail-hero">
    <div>
        <span class="po-detail-hero__eyebrow"><?= e($ref) ?> · <?= e($issue['programme_name']) ?> · <?= e($issue['cohort_name'] ?: 'Programme-wide') ?></span>
        <h2><?= e($issue['title']) ?></h2>
        <div class="po-detail-hero__meta">
            <span class="po-status po-status--<?= e(po_issue_status_class($status)) ?>"><?= e($statuses[$status] ?? $status) ?></span>
            <span class="po-sev po-sev--<?= e($issue['severity']) ?>"><?= e($severities[$issue['severity']] ?? '') ?> severity</span>
            <span><i class="fas fa-tag"></i> <?= e($categories[$issue['category']] ?? '') ?> · <?= e($types[$issue['issue_type']] ?? '') ?></span>
            <?php if ($level > 0 && !$isClosed): ?><span class="po-sev po-sev--high">Escalation level <?= $level ?></span><?php endif; ?>
            <?php if ($overdue): ?><span class="po-status po-status--danger">Overdue</span><?php endif; ?>
        </div>
    </div>
</section>

<?php foreach ($errors as $error): ?>
    <div class="po-alert"><i class="fas fa-circle-exclamation"></i><div><strong><?= e($error) ?></strong></div></div>
<?php endforeach; ?>

<div class="po-issue-layout">
    <div class="po-issue-main">
        <section class="po-card">
            <div class="po-card__header"><div><h3>Description</h3><p>Reported <?= e(po_datetime($issue['created_at'])) ?><?= $issue['reporter_name'] ? ' by ' . e($issue['reporter_name']) : '' ?></p></div></div>
            <div class="po-card__body po-issue-text">
                <p><?= nl2br(e($issue['description'])) ?></p>
                <?php if (!empty($issue['impact_summary'])): ?><p><strong>Impact:</strong> <?= e($issue['impact_summary']) ?></p><?php endif; ?>
            </div>
        </section>

        <section class="po-card">
            <div class="po-card__header"><div><h3>Resolution tracking</h3><p>Ownership, deadlines and outcome.</p></div></div>
            <div class="po-card__body">
                <div class="po-detail-list">
                    <div><span>Assigned to</span><strong><?= e($issue['assignee_name'] ?: 'Unassigned') ?></strong></div>
                    <div><span>Target resolution</span><strong><?= e(po_date($issue['due_date'] ?? null, 'No target set')) ?><?= $overdue ? ' (overdue)' : '' ?></strong></div>
                    <div><span>Escalation</span><strong><?= $level > 0 ? 'Level ' . $level . ($issue['escalated_name'] ? ' → ' . e($issue['escalated_name']) : '') : 'Not escalated' ?></strong></div>
                    <?php if (!empty($issue['activity_title'])): ?><div><span>Related activity</span><strong><?= e($issue['activity_title']) ?></strong></div><?php endif; ?>
                    <?php if (!empty($issue['candidate_name'])): ?><div><span>Affected participant</span><strong><?= e($issue['candidate_name']) ?></strong></div><?php endif; ?>
                    <div><span><?= $isClosed ? 'Time to resolve' : 'Open for' ?></span><strong><?= e(po_issue_age($issue['created_at'], $isClosed ? ($issue['resolved_at'] ?? null) : null)) ?></strong></div>
                    <?php if (!empty($issue['resolved_at'])): ?><div><span>Resolved</span><strong><?= e(po_datetime($issue['resolved_at'])) ?><?= $issue['resolver_name'] ? ' by ' . e($issue['resolver_name']) : '' ?></strong></div><?php endif; ?>
                    <?php if (!empty($issue['closed_at'])): ?><div><span>Closed</span><strong><?= e(po_datetime($issue['closed_at'])) ?></strong></div><?php endif; ?>
                </div>
                <?php if (!empty($issue['resolution_summary'])): ?>
                    <div class="po-issue-resolution"><strong>Resolution summary</strong><p><?= nl2br(e($issue['resolution_summary'])) ?></p></div>
                <?php endif; ?>
            </div>
        </section>

        <section class="po-card">
            <div class="po-card__header"><div><h3>Action history</h3><p><?= number_format(count($history)) ?> recorded action(s), newest first.</p></div></div>
            <?php if (!$history): ?>
                <div class="po-empty"><div class="po-empty__icon"><i class="fas fa-clock-rotate-left"></i></div><strong>No history</strong><span>Actions will appear here.</span></div>
            <?php else: ?>
                <div class="po-activity-list">
                    <?php foreach ($history as $h): ?>
                        <article class="po-activity">
                            <div class="po-activity__icon"><i class="fas <?= e($historyIcons[$h['action']] ?? 'fa-bolt') ?>"></i></div>
                            <div class="po-activity__body">
                                <div class="po-activity__title"><strong><?= e($historyLabels[$h['action']] ?? po_status_label($h['action'])) ?></strong><span><?= e(po_datetime($h['created_at'])) ?></span></div>
                                <?php if ($h['from_value'] !== null || $h['to_value'] !== null): ?>
                                    <p class="po-issue-change"><?= e((string) ($h['from_value'] ?? '—')) ?> <i class="fas fa-arrow-right"></i> <strong><?= e((string) ($h['to_value'] ?? '—')) ?></strong></p>
                                <?php endif; ?>
                                <?php if (!empty($h['comment'])): ?><p><?= nl2br(e($h['comment'])) ?></p><?php endif; ?>
                                <div class="po-activity__meta"><span><i class="fas fa-user"></i> <?= e($h['actor_name'] ?: 'System') ?></span></div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <aside class="po-issue-side">
        <?php if (!$isClosed): ?>
        <section class="po-card">
            <div class="po-card__header"><div><h3>Assign</h3><p>Set the owner and target date.</p></div></div>
            <form method="post" class="po-issue-form">
                <?= csrf_field() ?><input type="hidden" name="action" value="assign">
                <label for="assignTo">Assign to</label>
                <select id="assignTo" name="assigned_to" required>
                    <option value="">Select staff member</option>
                    <?php foreach ($staff as $s): ?><option value="<?= (int) $s['id'] ?>" <?= (int) $issue['assigned_to'] === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['first_name'] . ' ' . $s['last_name'] . ' — ' . $s['role_name']) ?></option><?php endforeach; ?>
                </select>
                <label for="assignDue">Target resolution</label>
                <input id="assignDue" type="date" name="due_date" value="<?= e((string) ($issue['due_date'] ?? '')) ?>">
                <label for="assignNote">Note <span>(optional)</span></label>
                <textarea id="assignNote" name="comment" rows="2" maxlength="5000"></textarea>
                <button class="po-btn po-btn--secondary" type="submit"><i class="fas fa-user-check"></i> Save assignment</button>
            </form>
        </section>

        <?php if ($level < 3): ?>
        <section class="po-card">
            <div class="po-card__header"><div><h3>Escalate</h3><p>Raise to a more senior owner (level <?= $level + 1 ?> of 3).</p></div></div>
            <form method="post" class="po-issue-form" onsubmit="return confirm('Escalate this issue?');">
                <?= csrf_field() ?><input type="hidden" name="action" value="escalate">
                <label for="escTo">Escalate to</label>
                <select id="escTo" name="escalate_to" required>
                    <option value="">Select staff member</option>
                    <?php foreach ($staff as $s): ?><option value="<?= (int) $s['id'] ?>"><?= e($s['first_name'] . ' ' . $s['last_name'] . ' — ' . $s['role_name']) ?></option><?php endforeach; ?>
                </select>
                <label for="escReason">Reason</label>
                <textarea id="escReason" name="comment" rows="2" maxlength="5000" required placeholder="Why does this need escalating?"></textarea>
                <button class="po-btn po-btn--secondary" type="submit"><i class="fas fa-arrow-up-right-dots"></i> Escalate</button>
            </form>
        </section>
        <?php endif; ?>
        <?php endif; ?>

        <?php if (!$isClosed): ?>
        <section class="po-card">
            <div class="po-card__header"><div><h3>Re-rate</h3><p>Change severity or category. A reason is required for severity.</p></div></div>
            <form method="post" class="po-issue-form">
                <?= csrf_field() ?><input type="hidden" name="action" value="reclassify">
                <label for="rateSeverity">Severity</label>
                <select id="rateSeverity" name="severity">
                    <?php foreach ($severities as $k => $l): ?><option value="<?= e($k) ?>" <?= $issue['severity'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                </select>
                <label for="rateCategory">Category</label>
                <select id="rateCategory" name="category">
                    <?php foreach ($categories as $k => $l): ?><option value="<?= e($k) ?>" <?= $issue['category'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                </select>
                <label for="rateNote">Reason <span>(required if severity changes)</span></label>
                <textarea id="rateNote" name="comment" rows="2" maxlength="5000"></textarea>
                <button class="po-btn po-btn--secondary" type="submit"><i class="fas fa-scale-balanced"></i> Save classification</button>
            </form>
        </section>
        <?php endif; ?>

        <?php if ($statusOptions): ?>
        <section class="po-card">
            <div class="po-card__header"><div><h3><?= $isClosed ? 'Reopen or close' : 'Update status' ?></h3><p>Current: <?= e($statuses[$status] ?? $status) ?></p></div></div>
            <form method="post" class="po-issue-form" id="statusForm">
                <?= csrf_field() ?><input type="hidden" name="action" value="status">
                <label for="newStatus">New status</label>
                <select id="newStatus" name="new_status" required>
                    <?php foreach ($statusOptions as $opt): ?><option value="<?= e($opt) ?>"><?= e(($isClosed && $opt === 'in_progress') ? 'Reopen (In Progress)' : ($statuses[$opt] ?? $opt)) ?></option><?php endforeach; ?>
                </select>
                <div id="resolutionBox" hidden>
                    <label for="resolutionSummary">Resolution summary</label>
                    <textarea id="resolutionSummary" name="resolution_summary" rows="3" maxlength="5000" placeholder="What was done to resolve this, and what prevents it recurring?"></textarea>
                </div>
                <label for="statusNote">Note <span id="statusNoteHint">(optional)</span></label>
                <textarea id="statusNote" name="comment" rows="2" maxlength="5000"></textarea>
                <button class="po-btn po-btn--primary" type="submit"><i class="fas fa-floppy-disk"></i> Update status</button>
            </form>
        </section>
        <?php endif; ?>

        <section class="po-card">
            <div class="po-card__header"><div><h3>Add a note</h3><p>Record progress without changing status.</p></div></div>
            <form method="post" class="po-issue-form">
                <?= csrf_field() ?><input type="hidden" name="action" value="comment">
                <textarea name="comment" rows="3" maxlength="5000" required placeholder="Update, finding or decision"></textarea>
                <button class="po-btn po-btn--secondary" type="submit"><i class="fas fa-comment"></i> Add note</button>
            </form>
        </section>
    </aside>
</div>

<script>
(function () {
    var sel = document.getElementById('newStatus');
    if (!sel) return;
    var box = document.getElementById('resolutionBox');
    var summary = document.getElementById('resolutionSummary');
    var note = document.getElementById('statusNote');
    var hint = document.getElementById('statusNoteHint');
    var closed = <?= json_encode($isClosed) ?>;
    function sync() {
        var v = sel.value;
        var resolving = v === 'resolved';
        box.hidden = !resolving;
        summary.required = resolving;
        var needsNote = v === 'on_hold' || (closed && v === 'in_progress');
        note.required = needsNote;
        hint.textContent = needsNote ? '(required)' : '(optional)';
    }
    sel.addEventListener('change', sync);
    sync();
})();
</script>
<?php require __DIR__ . '/_layout_end.php'; ?>