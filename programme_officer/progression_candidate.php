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
if (!po_prog_tables_exist($conn)) {
    http_response_code(503);
    exit('The progression module is not installed.');
}

$currentPage = 'progression';
$pageTitle = 'Candidate Progression';
$flashes = render_flashes();
$errors = [];

$scope = po_scope($conn, 'p', 'c');
if (po_scope_mode($scope) === 'none') {
    http_response_code(403);
    exit('Access scope unavailable.');
}
$scopeCondition = po_scope_condition($scope);

$states = po_prog_states();
$statusLabels = po_prog_status_labels();
$stages = po_prog_stages();

$data = po_prog_build($conn, $officerId, $scopeCondition, ['candidate_id' => $candidateId, 'cohort_id' => $cohortId]);
$cand = null;
foreach ($data['candidates'] as $row) {
    if ((int) $row['candidate_id'] === $candidateId && (int) $row['cohort_id'] === $cohortId) {
        $cand = $row;
        break;
    }
}
if (!$cand) {
    http_response_code(404);
    exit('Candidate not found or you do not have permission to access this candidate.');
}
$name = trim($cand['first_name'] . ' ' . $cand['last_name']);
if ($name === '') {
    $name = 'Candidate';
}

$delayItems = array_values(array_filter(
    $cand['milestones'],
    static fn(array $item): bool => $item['overdue']
));
$staffInPortalNotificationsAvailable = po_prog_staff_notifications_available($conn);
$staffNotificationsAvailable = $staffInPortalNotificationsAvailable || class_exists('Mailer');
$delayStaff = $staffNotificationsAvailable ? po_risk_staff($conn) : [];
if (!$staffInPortalNotificationsAvailable && $staffNotificationsAvailable && $delayStaff) {
    $staffEmailResult = $conn->query("SELECT id, email FROM users WHERE status = 'active'");
    if (!$staffEmailResult) {
        error_log('[Progression] Unable to load staff notification email addresses: ' . $conn->error);
        $delayStaff = [];
    } else {
        $staffEmailIds = [];
        while ($staffEmail = $staffEmailResult->fetch_assoc()) {
            if (filter_var((string) $staffEmail['email'], FILTER_VALIDATE_EMAIL)) {
                $staffEmailIds[(int) $staffEmail['id']] = true;
            }
        }
        $delayStaff = array_values(array_filter(
            $delayStaff,
            static fn(array $member): bool => isset($staffEmailIds[(int) $member['id']])
        ));
    }
}
$delayStaffById = [];
foreach ($delayStaff as $member) {
    $delayStaffById[(int) $member['id']] = trim($member['first_name'] . ' ' . $member['last_name']);
}

/* --------------------------------------------------------------------- save */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['action'] ?? '') === 'notify_delay') {
    if (!validate_csrf()) {
        $errors[] = 'Your session validation failed. Refresh the page and try again.';
    }

    $delayMilestoneId = (int) ($_POST['milestone_id'] ?? 0);
    $recipientType = (string) ($_POST['recipient_type'] ?? 'candidate');
    $recipientId = (int) ($_POST['recipient_id'] ?? 0);
    $delayItem = null;
    foreach ($delayItems as $item) {
        if ($item['milestone_id'] === $delayMilestoneId) {
            $delayItem = $item;
            break;
        }
    }
    if (!$delayItem) {
        $errors[] = 'Select an overdue milestone for this candidate.';
    }
    if (!in_array($recipientType, ['candidate', 'staff'], true)) {
        $errors[] = 'Choose a valid notification recipient.';
    }
    if ($recipientType === 'staff' && !isset($delayStaffById[$recipientId])) {
        $errors[] = 'Choose an active staff member to notify.';
    }

    if (!$errors && $delayItem) {
        $dueLabel = $delayItem['due_date'] ? po_date($delayItem['due_date']) : 'an earlier date';
        if ($recipientType === 'candidate') {
            $message = 'Your milestone "' . $delayItem['title'] . '" was due ' . $dueLabel . ' and is now overdue. Please review your programme deliverables and contact your Programme Officer if you need support.';
            $dedupeKey = 'progression-delay-' . $candidateId . '-' . $delayMilestoneId . '-' . date('YmdHis');
            $sent = class_exists('CandidateNotification')
                && CandidateNotification::create(
                    $candidateId,
                    'deliverables',
                    'Programme milestone overdue',
                    $message,
                    'deliverables',
                    null,
                    $dedupeKey
                );
        } else {
            $message = $name . ' (' . $cand['programme_name'] . ' · ' . $cand['cohort_name'] . ') has an overdue milestone: "' . $delayItem['title'] . '" (due ' . $dueLabel . '). Please follow up with the candidate.';
            $sent = po_prog_notify_staff($conn, $recipientId, 'Candidate milestone overdue', $message);
        }

        if ($sent) {
            set_flash('success', 'Delay notification sent', $recipientType === 'candidate'
                ? 'The candidate has been notified in their portal.'
                : 'The selected staff member has been notified through the available staff channel.');
            safe_redirect('programme_officer/progression_candidate.php?id=' . $candidateId . '&cohort_id=' . $cohortId);
        }
        $errors[] = $recipientType === 'candidate'
            ? 'The candidate notification could not be saved. Check the notification feed and try again.'
            : 'The staff notification could not be saved. Check the staff notification setup and try again.';
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postStatus = is_array($_POST['status'] ?? null) ? $_POST['status'] : [];
    $postDate = is_array($_POST['achieved_on'] ?? null) ? $_POST['achieved_on'] : [];
    $postNote = is_array($_POST['note'] ?? null) ? $_POST['note'] : [];

    if (!validate_csrf()) {
        $errors[] = 'Your session validation failed. Refresh the page and try again.';
    }

    $changes = [];
    foreach ($cand['milestones'] as $item) {
        $mid = $item['milestone_id'];
        if (!isset($postStatus[$mid])) {
            continue;
        }
        $st = (string) $postStatus[$mid];
        if ($st !== 'auto' && !isset($states[$st])) {
            $errors[] = 'Invalid milestone status supplied.';
            break;
        }
        $note = trim((string) ($postNote[$mid] ?? ''));
        if (mb_strlen($note) > 500) {
            $errors[] = 'Notes must be 500 characters or fewer.';
            break;
        }
        if ($st === 'waived' && $note === '') {
            $errors[] = 'Give a reason in the note when waiving "' . $item['title'] . '".';
            break;
        }
        $date = trim((string) ($postDate[$mid] ?? ''));
        if ($st === 'achieved' && $date !== '') {
            $d = DateTime::createFromFormat('!Y-m-d', $date);
            if (!$d || $d->format('Y-m-d') !== $date || $date > date('Y-m-d')) {
                $errors[] = 'The achieved date for "' . $item['title'] . '" must be a valid date that is not in the future.';
                break;
            }
        }
        $changes[$mid] = [$st, $date !== '' ? $date : null, $note !== '' ? $note : null];
    }

    if (!$errors) {
        $changed = 0;
        $conn->begin_transaction();
        try {
            foreach ($changes as $mid => [$st, $date, $note]) {
                if (po_prog_save($conn, (int) $mid, $candidateId, $cohortId, $st, $date, $note, $officerId)) {
                    $changed++;
                }
            }
            $conn->commit();
        } catch (Throwable $ex) {
            $conn->rollback();
            error_log('[Progression] save failed: ' . $ex->getMessage());
            $errors[] = 'The progress could not be saved. Please try again.';
        }
        if (!$errors) {
            if ($changed > 0) {
                po_prog_audit($conn, $officerId, 'milestone_progress_updated', 'Updated ' . $changed . ' milestone record(s) for ' . $name, $candidateId, 'candidate');
            }
            set_flash('success', $changed > 0 ? 'Progress saved' : 'No changes', $changed > 0 ? $changed . ' milestone record(s) updated.' : 'Nothing was different from what is already recorded.');
            safe_redirect('programme_officer/progression_candidate.php?id=' . $candidateId . '&cohort_id=' . $cohortId);
        }
    }
}

/* ------------------------------------------------------------- change log */
$log = [];
$stmt = $conn->prepare("
    SELECT l.from_status, l.to_status, l.notes, l.created_at, m.title,
           TRIM(CONCAT_WS(' ', u.first_name, u.last_name)) AS actor_name
    FROM candidate_milestone_log l
    LEFT JOIN programme_milestones m ON m.id = l.milestone_id
    LEFT JOIN users u ON u.id = l.user_id
    WHERE l.candidate_id = ? AND l.cohort_id = ?
    ORDER BY l.created_at DESC, l.id DESC
    LIMIT 15
");
if ($stmt) {
    $stmt->bind_param('ii', $candidateId, $cohortId);
    $stmt->execute();
    $log = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}
$logLabel = static fn(string $s): string => $s === 'auto' ? 'Automatic' : (po_prog_states()[$s] ?? $s);

$timeline = [
    ['Selected', $cand['selected_at']],
    ['Onboarded', $cand['onboarded_at']],
    ['Completed', $cand['completed_at']],
];
$barClass = $cand['status'] === 'delayed' ? 'non_compliant' : ($cand['status'] === 'at_risk' ? 'at_risk' : 'compliant');

require __DIR__ . '/_layout_start.php';
?>
<link rel="stylesheet" href="<?= url('programme_officer/progression.css') ?>?v=1">

<div class="po-breadcrumb"><a href="<?= url('programme_officer/progression.php') ?>">Candidate Progression</a><i class="fas fa-chevron-right"></i><span><?= e($name) ?></span></div>

<div class="po-profile-hero">
    <div class="po-profile-hero__avatar"><?= e(po_initials((string) $cand['first_name'], (string) $cand['last_name'])) ?></div>
    <div class="po-profile-hero__copy">
        <span class="po-profile-hero__eyebrow"><?= e($cand['programme_name']) ?></span>
        <h2><?= e($name) ?></h2>
        <p><?= e((string) $cand['email']) ?></p>
        <div class="po-profile-hero__badges">
            <span class="po-status po-status--<?= e(po_prog_status_class($cand['status'])) ?>"><?= e($statusLabels[$cand['status']]) ?></span>
            <span class="po-status po-status--<?= e(po_status_class($cand['participant_status'])) ?>"><?= e($stages[$cand['participant_status']] ?? po_status_label($cand['participant_status'])) ?></span>
            <span class="po-chip"><i class="fas fa-layer-group"></i> <?= e($cand['cohort_name']) ?></span>
            <a class="po-chip" href="<?= url('programme_officer/candidate_view.php?id=' . $candidateId . '&cohort_id=' . $cohortId) ?>"><i class="fas fa-user"></i> Profile</a>
            <?php if (function_exists('po_att_tables_exist') && po_att_tables_exist($conn)): ?><a class="po-chip" href="<?= url('programme_officer/attendance_candidate.php?id=' . $candidateId . '&cohort_id=' . $cohortId) ?>"><i class="fas fa-user-check"></i> Attendance</a><?php endif; ?>
        </div>
    </div>
</div>

<?php foreach ($errors as $error): ?>
    <div class="po-alert"><i class="fas fa-circle-exclamation"></i><div><strong><?= e($error) ?></strong></div></div>
<?php endforeach; ?>

<section class="po-stats po-stats--4">
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--blue"><i class="fas fa-percent"></i></span><strong><?= $cand['progress'] === null ? '—' : (int) $cand['progress'] . '%' ?></strong><span>Milestone progress<?= $cand['expected'] !== null ? ' (' . (int) $cand['expected'] . '% due by now)' : '' ?></span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--green"><i class="fas fa-flag-checkered"></i></span><strong><?= (int) $cand['achieved'] ?> / <?= (int) $cand['applicable'] - (int) $cand['waived'] ?></strong><span>Milestones achieved</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--orange"><i class="fas fa-hourglass-end"></i></span><strong><?= (int) $cand['overdue'] ?></strong><span>Overdue<?= $cand['max_days_late'] > 0 ? ' (up to ' . (int) $cand['max_days_late'] . ' days late)' : '' ?></span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--purple"><i class="fas fa-forward"></i></span><strong style="font-size:1rem"><?= $cand['next'] ? e($cand['next']['title']) : '—' ?></strong><span><?= $cand['next'] && $cand['next']['due_date'] ? 'Next due ' . e(po_date($cand['next']['due_date'])) : 'Next milestone' ?></span></article>
</section>

<div class="po-issue-layout">
    <div class="po-issue-main">
        <form method="post" class="po-card" id="progressForm">
            <?= csrf_field() ?>
            <div class="po-card__header"><div><h3>Milestones</h3><p>"Automatic" uses the candidate's verified deliverables. Choose another status to record it yourself.</p></div></div>
            <?php if (!$cand['milestones']): ?>
                <div class="po-empty"><div class="po-empty__icon"><i class="fas fa-flag"></i></div><strong>No milestones apply</strong><span>There are no milestones for this candidate's programme or cohort.</span></div>
            <?php else: ?>
                <div class="po-table-wrap">
                    <table class="po-table po-att-table">
                        <thead><tr><th>Milestone</th><th>Due</th><th>Current</th><th>Record</th><th>Achieved on</th><th>Note</th></tr></thead>
                        <tbody>
                        <?php foreach ($cand['milestones'] as $it):
                            $mid = (int) $it['milestone_id'];
                            $selected = $it['source'] === 'manual' ? $it['state'] : 'auto'; ?>
                            <tr>
                                <td><strong><?= e($it['title']) ?></strong>
                                    <?php if ($it['linked'] > 0): ?><span class="po-table-sub"><?= (int) $it['verified'] ?> of <?= (int) $it['linked'] ?> deliverable(s) verified</span><?php endif; ?></td>
                                <td><?= $it['due_date'] ? e(po_date($it['due_date'])) : '—' ?>
                                    <?php if ($it['overdue']): ?><span class="po-activity-flag"><?= (int) $it['days_late'] ?>d late</span>
                                    <?php elseif ($it['due_soon']): ?><span class="po-table-sub">Due soon</span><?php endif; ?></td>
                                <td><span class="po-status po-status--<?= e(po_prog_state_class($it['state'])) ?>"><?= e($states[$it['state']]) ?></span>
                                    <span class="po-table-sub"><?= $it['source'] === 'manual' ? 'Recorded by officer' : ($it['source'] === 'deliverables' ? 'From deliverables' : 'Automatic') ?><?= $it['late_achieved'] ? ' · achieved late' : '' ?></span></td>
                                <td>
                                    <select class="po-prog-status" name="status[<?= $mid ?>]" aria-label="Status for <?= e($it['title']) ?>">
                                        <option value="auto" <?= $selected === 'auto' ? 'selected' : '' ?>>Automatic</option>
                                        <?php foreach ($states as $k => $l): ?><option value="<?= e($k) ?>" <?= $selected === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                                    </select>
                                </td>
                                <td><input type="date" class="po-prog-date" name="achieved_on[<?= $mid ?>]" max="<?= e(date('Y-m-d')) ?>" value="<?= e((string) ($it['achieved_on'] ?? '')) ?>" aria-label="Achieved date for <?= e($it['title']) ?>"></td>
                                <td><input type="text" name="note[<?= $mid ?>]" maxlength="500" value="<?= e((string) ($it['notes'] ?? '')) ?>" placeholder="Required if waived" aria-label="Note for <?= e($it['title']) ?>"></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="po-att-actions">
                    <button class="po-btn po-btn--primary" type="submit"><i class="fas fa-floppy-disk"></i> Save progress</button>
                    <a class="po-btn po-btn--secondary" href="<?= url('programme_officer/progression.php') ?>">Back</a>
                </div>
            <?php endif; ?>
        </form>

        <section class="po-card">
            <div class="po-card__header"><div><h3>Recent changes</h3><p>Manual updates to this candidate's milestones, newest first.</p></div></div>
            <?php if (!$log): ?>
                <div class="po-empty"><div class="po-empty__icon"><i class="fas fa-clock-rotate-left"></i></div><strong>No manual changes</strong><span>Changes you record will be listed here.</span></div>
            <?php else: ?>
                <div class="po-activity-list">
                    <?php foreach ($log as $l): ?>
                        <article class="po-activity">
                            <div class="po-activity__icon"><i class="fas fa-flag"></i></div>
                            <div class="po-activity__body">
                                <div class="po-activity__title"><strong><?= e((string) ($l['title'] ?? 'Milestone')) ?></strong><span><?= e(po_datetime($l['created_at'])) ?></span></div>
                                <p class="po-issue-change"><?= e($logLabel((string) $l['from_status'])) ?> <i class="fas fa-arrow-right"></i> <strong><?= e($logLabel((string) $l['to_status'])) ?></strong></p>
                                <?php if (!empty($l['notes'])): ?><p><?= e($l['notes']) ?></p><?php endif; ?>
                                <div class="po-activity__meta"><span><i class="fas fa-user"></i> <?= e($l['actor_name'] ?: 'System') ?></span></div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <aside class="po-issue-side">
        <section class="po-card">
            <div class="po-card__header"><div><h3>Journey</h3><p>Recorded participation milestones.</p></div></div>
            <div class="po-card__body">
                <div class="po-timeline">
                    <?php foreach ($timeline as [$label, $when]): ?>
                        <div class="po-timeline__item <?= $when ? 'is-complete' : '' ?>">
                            <span class="po-timeline__dot"><i class="fas fa-check"></i></span>
                            <div><strong><?= e($label) ?></strong><span><?= e(po_datetime($when)) ?></span></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>
        <?php if ($delayItems): ?>
        <section class="po-card">
            <div class="po-card__header"><div><h3>Notify about a delay</h3><p><?= $staffInPortalNotificationsAvailable ? 'Send an in-portal reminder to the candidate or a staff member.' : 'Send an in-portal reminder to the candidate; staff reminders are sent by email.' ?></p></div></div>
            <form method="post" class="po-prog-notify-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="notify_delay">
                <label for="delay-milestone">Overdue milestone</label>
                <select id="delay-milestone" name="milestone_id" required>
                    <option value="">Select a milestone</option>
                    <?php foreach ($delayItems as $item): ?>
                        <option value="<?= (int) $item['milestone_id'] ?>"><?= e($item['title']) ?> — <?= (int) $item['days_late'] ?> day(s) overdue</option>
                    <?php endforeach; ?>
                </select>
                <label for="delay-recipient-type">Send to</label>
                <select id="delay-recipient-type" name="recipient_type">
                    <option value="candidate">Candidate</option>
                    <?php if ($staffNotificationsAvailable && $delayStaff): ?><option value="staff">Staff member</option><?php endif; ?>
                </select>
                <?php if ($staffNotificationsAvailable && $delayStaff): ?>
                    <label for="delay-recipient-id" id="delay-recipient-label" hidden>Staff member</label>
                    <select id="delay-recipient-id" name="recipient_id" hidden>
                        <option value="">Select staff member</option>
                        <?php foreach ($delayStaff as $member): ?>
                            <option value="<?= (int) $member['id'] ?>"><?= e($delayStaffById[(int) $member['id']]) ?> — <?= e($member['role_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
                <button class="po-btn po-btn--primary" type="submit"><i class="fas fa-bell"></i> Send notification</button>
            </form>
        </section>
        <?php endif; ?>
    </aside>
</div>

<script>
(function () {
    var form = document.getElementById('progressForm');
    if (!form) return;
    form.querySelectorAll('.po-prog-status').forEach(function (sel) {
        var date = sel.closest('tr').querySelector('.po-prog-date');
        function sync() { date.disabled = sel.value !== 'achieved'; }
        sel.addEventListener('change', sync);
        sync();
    });
    var recipientType = document.getElementById('delay-recipient-type');
    var recipientId = document.getElementById('delay-recipient-id');
    var recipientLabel = document.getElementById('delay-recipient-label');
    if (recipientType && recipientId && recipientLabel) {
        function syncRecipient() {
            var staffSelected = recipientType.value === 'staff';
            recipientId.hidden = !staffSelected;
            recipientId.required = staffSelected;
            recipientLabel.hidden = !staffSelected;
        }
        recipientType.addEventListener('change', syncRecipient);
        syncRecipient();
    }
})();
</script>
<?php require __DIR__ . '/_layout_end.php'; ?>
