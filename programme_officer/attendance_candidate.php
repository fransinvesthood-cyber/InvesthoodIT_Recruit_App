<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('programme_officer');
require_once __DIR__ . '/_helpers.php';

$user = current_user();
$conn = Database::getConnection();
$officerId = (int) ($user['id'] ?? $user['user_id'] ?? 0);
$candidateId = (int) (filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT) ?: 0);
$cohortId = (int) (filter_var($_GET['cohort_id'] ?? null, FILTER_VALIDATE_INT) ?: 0);
if ($officerId <= 0 || $candidateId <= 0 || $cohortId <= 0) {
    http_response_code(400);
    exit('Invalid request.');
}
if (!po_att_tables_exist($conn) || !po_has_column($conn, 'programme_activities', 'scheduled_date')) {
    http_response_code(503);
    exit('The attendance module is not installed.');
}

$currentPage = 'attendance';
$pageTitle = 'Candidate Attendance';
$flashes = render_flashes();
$errors = [];

$scope = po_scope($conn, 'p', 'c');
if (po_scope_mode($scope) === 'none') {
    http_response_code(403);
    exit('Access scope unavailable.');
}
$scopeCondition = po_scope_condition($scope);

$labels = po_att_compliance_labels();
$statuses = po_att_statuses();
$levels = po_att_participation_levels();
$sessionTypes = po_att_session_types();
$fuTypes = po_att_followup_types();
$fuStatuses = po_att_followup_statuses();

/* Scope check: the candidate must be a participant of this cohort within the officer's scope. */
$roster = po_att_roster($conn, $officerId, $scopeCondition, ['candidate_id' => $candidateId, 'cohort_id' => $cohortId]);
if (!$roster) {
    http_response_code(404);
    exit('Candidate not found or you do not have permission to access this candidate.');
}
$cand = $roster[0];
$programmeId = (int) $cand['programme_id'];
$name = trim($cand['first_name'] . ' ' . $cand['last_name']);
if ($name === '') {
    $name = 'Candidate';
}

$staff = po_att_staff($conn);
$staffIds = array_map('intval', array_column($staff, 'id'));
$form = ['action_type' => 'call', 'notes' => '', 'assigned_to' => $officerId, 'due_date' => '', 'trigger_reason' => implode('; ', $cand['reasons'])];

/* ------------------------------------------------------ create a follow-up */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form['action_type'] = (string) ($_POST['action_type'] ?? '');
    $form['notes'] = trim((string) ($_POST['notes'] ?? ''));
    $form['assigned_to'] = (int) ($_POST['assigned_to'] ?? 0);
    $form['due_date'] = trim((string) ($_POST['due_date'] ?? ''));
    $form['trigger_reason'] = trim((string) ($_POST['trigger_reason'] ?? ''));

    if (!validate_csrf()) {
        $errors[] = 'Your session validation failed. Refresh the page and try again.';
    }
    if (!isset($fuTypes[$form['action_type']])) {
        $errors[] = 'Choose a follow-up action.';
    }
    if ($form['notes'] === '' || mb_strlen($form['notes']) > 5000) {
        $errors[] = 'Describe the follow-up (maximum 5,000 characters).';
    }
    if (mb_strlen($form['trigger_reason']) > 500) {
        $errors[] = 'The reason must be 500 characters or fewer.';
    }
    if ($form['assigned_to'] > 0 && !in_array($form['assigned_to'], $staffIds, true)) {
        $errors[] = 'Assign the follow-up to an active staff member.';
    }
    if ($form['due_date'] !== '') {
        $d = DateTime::createFromFormat('!Y-m-d', $form['due_date']);
        if (!$d || $d->format('Y-m-d') !== $form['due_date']) {
            $errors[] = 'Choose a valid due date.';
        }
    }
    if (!$errors) {
        $assignee = $form['assigned_to'] > 0 ? $form['assigned_to'] : null;
        $due = $form['due_date'] !== '' ? $form['due_date'] : null;
        $reason = $form['trigger_reason'] !== '' ? $form['trigger_reason'] : null;
        $stmt = $conn->prepare("
            INSERT INTO programme_attendance_followups
                (candidate_id, cohort_id, programme_id, trigger_reason, action_type, notes, assigned_to, due_date, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $saved = false;
        $newId = 0;
        if ($stmt) {
            $stmt->bind_param('iiisssisi', $candidateId, $cohortId, $programmeId, $reason, $form['action_type'], $form['notes'], $assignee, $due, $officerId);
            $saved = $stmt->execute();
            $newId = (int) $conn->insert_id;
            $stmt->close();
        }
        if ($saved) {
            po_att_audit($conn, $officerId, 'attendance_followup_created', 'Started ' . strtolower($fuTypes[$form['action_type']]) . ' follow-up for ' . $name, $newId, 'attendance_followup');
            set_flash('success', 'Follow-up started', 'The follow-up has been logged against ' . $name . '.');
            safe_redirect('programme_officer/attendance_candidate.php?id=' . $candidateId . '&cohort_id=' . $cohortId . '#followups');
        }
        $errors[] = 'The follow-up could not be saved.';
    }
}

/* ----------------------------------------------------------- session history */
$history = [];
$stmt = $conn->prepare("
    SELECT ar.status, ar.participation, ar.notes, a.title, a.scheduled_date,
           s.session_type, COALESCE(s.is_compulsory, 1) AS is_compulsory
    FROM programme_attendance_records ar
    INNER JOIN programme_activities a ON a.id = ar.activity_id
    LEFT JOIN programme_attendance_sessions s ON s.activity_id = ar.activity_id
    WHERE ar.candidate_id = ? AND ar.cohort_id = ? AND a.programme_id = ?
    ORDER BY a.scheduled_date DESC, ar.id DESC
");
if ($stmt) {
    $stmt->bind_param('iii', $candidateId, $cohortId, $programmeId);
    $stmt->execute();
    $history = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

/* ----------------------------------------------------------------- follow-ups */
$followups = [];
$stmt = $conn->prepare("
    SELECT f.*, TRIM(CONCAT_WS(' ', au.first_name, au.last_name)) AS assignee_name,
           TRIM(CONCAT_WS(' ', cu.first_name, cu.last_name)) AS creator_name
    FROM programme_attendance_followups f
    LEFT JOIN users au ON au.id = f.assigned_to
    LEFT JOIN users cu ON cu.id = f.created_by
    WHERE f.candidate_id = ? AND f.cohort_id = ?
    ORDER BY (f.status IN ('completed','cancelled')) ASC, f.created_at DESC
");
if ($stmt) {
    $stmt->bind_param('ii', $candidateId, $cohortId);
    $stmt->execute();
    $followups = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

$self = 'programme_officer/attendance_candidate.php?id=' . $candidateId . '&cohort_id=' . $cohortId;
require __DIR__ . '/_layout_start.php';
?>
<link rel="stylesheet" href="<?= url('programme_officer/attendance.css') ?>?v=1">

<div class="po-breadcrumb"><a href="<?= url('programme_officer/attendance.php') ?>">Attendance &amp; Participation</a><i class="fas fa-chevron-right"></i><span><?= e($name) ?></span></div>

<div class="po-profile-hero">
    <div class="po-profile-hero__avatar"><?= e(po_initials((string) $cand['first_name'], (string) $cand['last_name'])) ?></div>
    <div class="po-profile-hero__copy">
        <span class="po-profile-hero__eyebrow"><?= e($cand['programme_name']) ?></span>
        <h2><?= e($name) ?></h2>
        <p><?= e((string) $cand['email']) ?></p>
        <div class="po-profile-hero__badges">
            <span class="po-status po-status--<?= e(po_att_compliance_class($cand['status'])) ?>"><?= e($labels[$cand['status']]) ?></span>
            <span class="po-chip"><i class="fas fa-layer-group"></i> <?= e($cand['cohort_name']) ?></span>
            <a class="po-chip" href="<?= url('programme_officer/candidate_view.php?id=' . $candidateId . '&cohort_id=' . $cohortId) ?>"><i class="fas fa-user"></i> Candidate profile</a>
        </div>
    </div>
</div>

<?php foreach ($errors as $error): ?>
    <div class="po-alert"><i class="fas fa-circle-exclamation"></i><div><strong><?= e($error) ?></strong></div></div>
<?php endforeach; ?>

<section class="po-stats po-stats--4">
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--blue"><i class="fas fa-percent"></i></span><strong><?= $cand['rate'] === null ? '—' : (int) $cand['rate'] . '%' ?></strong><span>Attendance (min <?= (int) $cand['rules']['min_attendance_pct'] ?>%)</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--green"><i class="fas fa-calendar-check"></i></span><strong><?= (int) $cand['attended'] ?> / <?= (int) $cand['counted'] ?></strong><span>Sessions attended<?= (int) $cand['late'] > 0 ? ' (' . (int) $cand['late'] . ' late)' : '' ?></span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--orange"><i class="fas fa-user-xmark"></i></span><strong><?= (int) $cand['streak'] ?></strong><span>Consecutive absences (limit <?= (int) $cand['rules']['max_consecutive_absences'] ?>)</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--purple"><i class="fas fa-comments"></i></span><strong><?= $cand['participation_avg'] !== null ? e(number_format((float) $cand['participation_avg'], 1)) . ' / 3' : '—' ?></strong><span>Avg participation</span></article>
</section>

<?php if ($cand['reasons']): ?>
    <div class="po-alert"><i class="fas fa-triangle-exclamation"></i><div><strong>Compliance concerns</strong><span><?= e(implode(' · ', $cand['reasons'])) ?></span></div></div>
<?php endif; ?>

<div class="po-issue-layout">
    <div class="po-issue-main">
        <section class="po-card">
            <div class="po-card__header"><div><h3>Session history</h3><p><?= number_format(count($history)) ?> recorded session(s), newest first.</p></div></div>
            <?php if (!$history): ?>
                <div class="po-empty"><div class="po-empty__icon"><i class="fas fa-calendar-xmark"></i></div><strong>No attendance recorded</strong><span>Record attendance for activities to build this candidate's history.</span></div>
            <?php else: ?>
                <div class="po-table-wrap">
                    <table class="po-table po-att-table">
                        <thead><tr><th>Session</th><th>Date</th><th>Attendance</th><th>Participation</th><th>Note</th></tr></thead>
                        <tbody>
                        <?php foreach ($history as $h):
                            $cls = match ($h['status']) { 'present' => 'active', 'late' => 'warning', 'absent' => 'danger', default => 'neutral' }; ?>
                            <tr>
                                <td><strong><?= e($h['title']) ?></strong><span class="po-table-sub"><?= e($sessionTypes[$h['session_type'] ?? ''] ?? 'Session') ?><?= !(int) $h['is_compulsory'] ? ' · not compulsory' : '' ?></span></td>
                                <td><?= e(po_date($h['scheduled_date'])) ?></td>
                                <td><span class="po-status po-status--<?= e($cls) ?>"><?= e($statuses[$h['status']] ?? $h['status']) ?></span></td>
                                <td><?= ($h['participation'] !== null) ? e($levels[(int) $h['participation']] ?? '—') : '—' ?></td>
                                <td><?= e((string) ($h['notes'] ?? '')) ?: '—' ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="po-card" id="followups">
            <div class="po-card__header"><div><h3>Follow-up actions</h3><p>Actions taken or planned for this candidate.</p></div></div>
            <?php if (!$followups): ?>
                <div class="po-empty"><div class="po-empty__icon"><i class="fas fa-phone"></i></div><strong>No follow-ups yet</strong><span>Use the form to start one.</span></div>
            <?php else: ?>
                <div class="po-activity-list">
                    <?php foreach ($followups as $f):
                        $overdue = in_array($f['status'], ['open', 'in_progress'], true) && !empty($f['due_date']) && $f['due_date'] < date('Y-m-d');
                        $cls = match ($f['status']) { 'completed' => 'active', 'cancelled' => 'neutral', 'in_progress' => 'info', default => 'warning' }; ?>
                        <article class="po-activity">
                            <div class="po-activity__icon"><i class="fas fa-phone-volume"></i></div>
                            <div class="po-activity__body">
                                <div class="po-activity__title"><strong><?= e($fuTypes[$f['action_type']] ?? 'Follow-up') ?></strong><span class="po-status po-status--<?= e($cls) ?>"><?= e($fuStatuses[$f['status']] ?? $f['status']) ?></span></div>
                                <p><?= nl2br(e($f['notes'])) ?></p>
                                <?php if (!empty($f['trigger_reason'])): ?><p class="po-table-sub">Trigger: <?= e($f['trigger_reason']) ?></p><?php endif; ?>
                                <?php if (!empty($f['outcome'])): ?><p><strong>Outcome:</strong> <?= nl2br(e($f['outcome'])) ?></p><?php endif; ?>
                                <div class="po-activity__meta">
                                    <span><i class="fas fa-user"></i> <?= e($f['assignee_name'] ?: 'Unassigned') ?></span>
                                    <span><i class="fas fa-calendar"></i> <?= !empty($f['due_date']) ? 'Due ' . e(po_date($f['due_date'])) : 'No due date' ?><?= $overdue ? ' (overdue)' : '' ?></span>
                                    <span><i class="fas fa-clock"></i> Logged <?= e(po_datetime($f['created_at'])) ?></span>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
                <p class="po-table-sub" style="padding:0 18px 16px">To update status or record an outcome, use the <a href="<?= url('programme_officer/attendance_followups.php') ?>">Follow-ups</a> page.</p>
            <?php endif; ?>
        </section>
    </div>

    <aside class="po-issue-side">
        <section class="po-card" id="followup-form">
            <div class="po-card__header"><div><h3>Start a follow-up</h3><p>Log the action to take for this candidate.</p></div></div>
            <form method="post" class="po-issue-form" action="<?= url($self) ?>">
                <?= csrf_field() ?>
                <label for="fuType">Action</label>
                <select id="fuType" name="action_type">
                    <?php foreach ($fuTypes as $k => $l): ?><option value="<?= e($k) ?>" <?= $form['action_type'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                </select>
                <label for="fuReason">Reason <span>(pre-filled from compliance)</span></label>
                <textarea id="fuReason" name="trigger_reason" rows="2" maxlength="500"><?= e($form['trigger_reason']) ?></textarea>
                <label for="fuNotes">Plan / notes</label>
                <textarea id="fuNotes" name="notes" rows="3" maxlength="5000" required placeholder="What will be done and why"><?= e($form['notes']) ?></textarea>
                <label for="fuAssign">Assign to</label>
                <select id="fuAssign" name="assigned_to">
                    <option value="0">Unassigned</option>
                    <?php foreach ($staff as $s): ?><option value="<?= (int) $s['id'] ?>" <?= (int) $form['assigned_to'] === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['first_name'] . ' ' . $s['last_name'] . ' — ' . $s['role_name']) ?></option><?php endforeach; ?>
                </select>
                <label for="fuDue">Due date <span>(optional)</span></label>
                <input id="fuDue" type="date" name="due_date" value="<?= e($form['due_date']) ?>">
                <button class="po-btn po-btn--primary" type="submit"><i class="fas fa-phone"></i> Start follow-up</button>
            </form>
        </section>
    </aside>
</div>
<?php require __DIR__ . '/_layout_end.php'; ?>
