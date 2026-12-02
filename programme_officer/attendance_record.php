<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('programme_officer');
require_once __DIR__ . '/_helpers.php';

$user = current_user();
$conn = Database::getConnection();
$officerId = (int) ($user['id'] ?? $user['user_id'] ?? 0);
$activityId = (int) (filter_var($_GET['activity_id'] ?? null, FILTER_VALIDATE_INT) ?: 0);
if ($officerId <= 0 || $activityId <= 0) {
    http_response_code(400);
    exit('Invalid request.');
}
if (!po_att_tables_exist($conn) || !po_has_column($conn, 'programme_activities', 'scheduled_date')) {
    http_response_code(503);
    exit('The attendance module is not installed.');
}

$currentPage = 'attendance';
$pageTitle = 'Attendance Register';
$flashes = render_flashes();
$errors = [];

$scope = po_scope($conn, 'p', 'c');
if (po_scope_mode($scope) === 'none') {
    http_response_code(403);
    exit('Access scope unavailable.');
}
$scopeCondition = po_scope_condition($scope);

$statuses = po_att_statuses();
$levels = po_att_participation_levels();
$sessionTypes = po_att_session_types();

/* ------------------------------------------------------------ load activity */
$stmt = $conn->prepare("
    SELECT a.*, p.name AS programme_name, c.name AS cohort_name
    FROM programme_activities a
    INNER JOIN programmes p ON p.id = a.programme_id
    LEFT JOIN cohorts c ON c.id = a.cohort_id
    WHERE a.id = ? AND {$scopeCondition}
    LIMIT 1
");
if (!$stmt) {
    throw new RuntimeException('Unable to prepare activity query: ' . $conn->error);
}
$stmt->bind_param('ii', $activityId, $officerId);
$stmt->execute();
$activity = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$activity) {
    http_response_code(404);
    exit('Activity not found or you do not have permission to access it.');
}
$programmeId = (int) $activity['programme_id'];
$activityCohort = (int) ($activity['cohort_id'] ?? 0);

/* ------------------------------------------------------------ participants */
$stmt = $conn->prepare("
    SELECT u.id, u.first_name, u.last_name, u.email, c.id AS cohort_id, c.name AS cohort_name
    FROM cohort_participants cp
    INNER JOIN users u ON u.id = cp.user_id
    INNER JOIN cohorts c ON c.id = cp.cohort_id
    INNER JOIN programmes p ON p.id = c.programme_id
    WHERE c.programme_id = ? AND (? = 0 OR c.id = ?) AND cp.status <> 'withdrawn' AND {$scopeCondition}
    ORDER BY u.first_name, u.last_name
");
$participants = [];
if ($stmt) {
    $stmt->bind_param('iiii', $programmeId, $activityCohort, $activityCohort, $officerId);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        $participants[(int) $row['id']] ??= $row;
    }
    $stmt->close();
}

/* ----------------------------------------------------- existing register data */
$existing = [];
$stmt = $conn->prepare('SELECT candidate_id, status, participation, notes FROM programme_attendance_records WHERE activity_id = ?');
if ($stmt) {
    $stmt->bind_param('i', $activityId);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
        $existing[(int) $row['candidate_id']] = $row;
    }
    $stmt->close();
}
$session = ['session_type' => 'training', 'is_compulsory' => 1];
$stmt = $conn->prepare('SELECT session_type, is_compulsory FROM programme_attendance_sessions WHERE activity_id = ?');
if ($stmt) {
    $stmt->bind_param('i', $activityId);
    $stmt->execute();
    $found = $stmt->get_result()->fetch_assoc();
    if ($found) {
        $session = $found;
    }
    $stmt->close();
}

/* --------------------------------------------------------------------- save */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postStatus = is_array($_POST['status'] ?? null) ? $_POST['status'] : [];
    $postPart = is_array($_POST['participation'] ?? null) ? $_POST['participation'] : [];
    $postNote = is_array($_POST['note'] ?? null) ? $_POST['note'] : [];
    $type = (string) ($_POST['session_type'] ?? '');
    $compulsory = !empty($_POST['is_compulsory']) ? 1 : 0;

    if (!validate_csrf()) {
        $errors[] = 'Your session validation failed. Refresh the page and try again.';
    }
    if (!isset($sessionTypes[$type])) {
        $errors[] = 'Choose a valid session type.';
    }

    $toSave = [];
    $toClear = [];
    foreach ($participants as $uid => $person) {
        $st = (string) ($postStatus[$uid] ?? '');
        if ($st === '') {
            if (isset($existing[$uid])) {
                $toClear[] = $uid;
            }
            continue;
        }
        if (!isset($statuses[$st])) {
            $errors[] = 'Invalid attendance status supplied.';
            break;
        }
        $pr = (string) ($postPart[$uid] ?? '');
        $prValue = null;
        if ($pr !== '' && in_array($st, ['present', 'late'], true)) {
            if (!ctype_digit($pr) || !isset($levels[(int) $pr])) {
                $errors[] = 'Invalid participation level supplied.';
                break;
            }
            $prValue = (int) $pr;
        }
        $note = trim((string) ($postNote[$uid] ?? ''));
        if (mb_strlen($note) > 500) {
            $errors[] = 'Notes must be 500 characters or fewer.';
            break;
        }
        $toSave[$uid] = [$st, $prValue, $note !== '' ? $note : null, (int) $person['cohort_id']];
    }

    if (!$errors) {
        $conn->begin_transaction();
        try {
            $q = $conn->prepare("
                INSERT INTO programme_attendance_sessions (activity_id, session_type, is_compulsory)
                VALUES (?, ?, ?)
                ON DUPLICATE KEY UPDATE session_type = VALUES(session_type), is_compulsory = VALUES(is_compulsory)
            ");
            if (!$q) {
                throw new RuntimeException($conn->error);
            }
            $q->bind_param('isi', $activityId, $type, $compulsory);
            $q->execute();
            $q->close();

            $q = $conn->prepare("
                INSERT INTO programme_attendance_records
                    (activity_id, candidate_id, cohort_id, status, participation, notes, recorded_by)
                VALUES (?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE cohort_id = VALUES(cohort_id), status = VALUES(status),
                    participation = VALUES(participation), notes = VALUES(notes), recorded_by = VALUES(recorded_by)
            ");
            if (!$q) {
                throw new RuntimeException($conn->error);
            }
            foreach ($toSave as $uid => [$st, $prValue, $note, $cohortId]) {
                $q->bind_param('iiisisi', $activityId, $uid, $cohortId, $st, $prValue, $note, $officerId);
                if (!$q->execute()) {
                    throw new RuntimeException($q->error);
                }
            }
            $q->close();

            if ($toClear) {
                $q = $conn->prepare('DELETE FROM programme_attendance_records WHERE activity_id = ? AND candidate_id = ?');
                if (!$q) {
                    throw new RuntimeException($conn->error);
                }
                foreach ($toClear as $uid) {
                    $q->bind_param('ii', $activityId, $uid);
                    $q->execute();
                }
                $q->close();
            }
            $conn->commit();
        } catch (Throwable $ex) {
            $conn->rollback();
            error_log('[Attendance] save failed: ' . $ex->getMessage());
            $errors[] = 'The register could not be saved. Please try again.';
        }

        if (!$errors) {
            po_att_audit($conn, $officerId, 'attendance_recorded', 'Recorded attendance for ' . $activity['title'] . ' (' . count($toSave) . ' candidates)', $activityId, 'programme_activity');
            set_flash('success', 'Register saved', count($toSave) . ' attendance record(s) saved.');
            safe_redirect('programme_officer/attendance_record.php?activity_id=' . $activityId);
        }
    }

    // Re-display what the officer submitted.
    foreach ($participants as $uid => $person) {
        $st = (string) ($postStatus[$uid] ?? '');
        $existing[$uid] = [
            'status' => $st,
            'participation' => ($postPart[$uid] ?? '') === '' ? null : $postPart[$uid],
            'notes' => (string) ($postNote[$uid] ?? ''),
        ];
    }
    $session = ['session_type' => $type, 'is_compulsory' => $compulsory];
}

$isFuture = $activity['scheduled_date'] > date('Y-m-d');
require __DIR__ . '/_layout_start.php';
?>
<link rel="stylesheet" href="<?= url('programme_officer/attendance.css') ?>?v=1">

<div class="po-breadcrumb"><a href="<?= url('programme_officer/attendance.php') ?>">Attendance &amp; Participation</a><i class="fas fa-chevron-right"></i><span><?= e($activity['title']) ?></span></div>

<section class="po-detail-hero">
    <div>
        <span class="po-detail-hero__eyebrow"><?= e($activity['programme_name']) ?> · <?= e($activity['cohort_name'] ?: 'Programme-wide') ?></span>
        <h2><?= e($activity['title']) ?></h2>
        <div class="po-detail-hero__meta">
            <span><i class="fas fa-calendar"></i> <?= e(po_date($activity['scheduled_date'])) ?></span>
            <?php if (!empty($activity['location'])): ?><span><i class="fas fa-location-dot"></i> <?= e($activity['location']) ?></span><?php endif; ?>
            <span><i class="fas fa-users"></i> <?= number_format(count($participants)) ?> participant(s)</span>
            <?php if ($isFuture): ?><span class="po-status po-status--warning">Upcoming</span><?php endif; ?>
        </div>
    </div>
</section>

<?php foreach ($errors as $error): ?>
    <div class="po-alert"><i class="fas fa-circle-exclamation"></i><div><strong><?= e($error) ?></strong></div></div>
<?php endforeach; ?>

<form method="post" class="po-card" id="registerForm">
    <?= csrf_field() ?>
    <div class="po-card__header"><div><h3>Register</h3><p>Leave a candidate as "Not recorded" to skip them. Participation applies to present and late candidates.</p></div></div>

    <div class="po-att-settings">
        <div class="po-issue-form" style="padding:0;grid-template-columns:repeat(auto-fit,minmax(200px,1fr))">
            <div><label for="sessionType">Session type</label>
                <select id="sessionType" name="session_type">
                    <?php foreach ($sessionTypes as $k => $l): ?><option value="<?= e($k) ?>" <?= $session['session_type'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                </select></div>
            <label class="po-att-check"><input type="checkbox" name="is_compulsory" value="1" <?= (int) $session['is_compulsory'] ? 'checked' : '' ?>> Compulsory (counts toward compliance)</label>
        </div>
        <div class="po-att-bulk">
            <button type="button" class="po-btn po-btn--secondary po-btn--sm" id="markAllPresent"><i class="fas fa-check-double"></i> Mark all present</button>
            <button type="button" class="po-btn po-btn--secondary po-btn--sm" id="clearAll">Clear all</button>
            <span class="po-table-sub" id="registerTally"></span>
        </div>
    </div>

    <?php if (!$participants): ?>
        <div class="po-empty"><div class="po-empty__icon"><i class="fas fa-users"></i></div><strong>No participants</strong><span>There are no non-withdrawn candidates in this activity's cohort.</span></div>
    <?php else: ?>
        <div class="po-table-wrap">
            <table class="po-table po-att-table">
                <thead><tr><th>Candidate</th><th>Attendance</th><th>Participation</th><th>Note</th></tr></thead>
                <tbody>
                <?php foreach ($participants as $uid => $person):
                    $rec = $existing[$uid] ?? ['status' => '', 'participation' => null, 'notes' => ''];
                    $name = trim($person['first_name'] . ' ' . $person['last_name']); ?>
                    <tr>
                        <td><div class="po-person"><div class="po-avatar"><?= e(po_initials((string) $person['first_name'], (string) $person['last_name'])) ?></div><div><strong><?= e($name !== '' ? $name : 'Candidate') ?></strong><span><?= e($person['cohort_name']) ?></span></div></div></td>
                        <td>
                            <select class="po-att-status" name="status[<?= (int) $uid ?>]" aria-label="Attendance for <?= e($name) ?>">
                                <option value="">Not recorded</option>
                                <?php foreach ($statuses as $k => $l): ?><option value="<?= e($k) ?>" <?= $rec['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                            </select>
                        </td>
                        <td>
                            <select class="po-att-part" name="participation[<?= (int) $uid ?>]" aria-label="Participation for <?= e($name) ?>">
                                <option value="">—</option>
                                <?php foreach ($levels as $k => $l): ?><option value="<?= (int) $k ?>" <?= ($rec['participation'] !== null && $rec['participation'] !== '' && (int) $rec['participation'] === $k) ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                            </select>
                        </td>
                        <td><input type="text" name="note[<?= (int) $uid ?>]" maxlength="500" value="<?= e((string) ($rec['notes'] ?? '')) ?>" placeholder="Optional note" aria-label="Note for <?= e($name) ?>"></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="po-att-actions">
            <button class="po-btn po-btn--primary" type="submit"><i class="fas fa-floppy-disk"></i> Save register</button>
            <a class="po-btn po-btn--secondary" href="<?= url('programme_officer/attendance.php') ?>">Back</a>
        </div>
    <?php endif; ?>
</form>

<script>
(function () {
    var form = document.getElementById('registerForm');
    if (!form) return;
    var selects = form.querySelectorAll('.po-att-status');
    var tally = document.getElementById('registerTally');
    function update() {
        var c = {present: 0, late: 0, absent: 0, excused: 0, '': 0};
        selects.forEach(function (s) {
            c[s.value] = (c[s.value] || 0) + 1;
            var part = s.closest('tr').querySelector('.po-att-part');
            var on = s.value === 'present' || s.value === 'late';
            part.disabled = !on;
            if (!on) part.value = '';
        });
        if (tally) tally.textContent = c.present + ' present · ' + c.late + ' late · ' + c.absent + ' absent · ' + c.excused + ' excused · ' + c[''] + ' not recorded';
    }
    selects.forEach(function (s) { s.addEventListener('change', update); });
    document.getElementById('markAllPresent').addEventListener('click', function () {
        selects.forEach(function (s) { if (s.value === '') s.value = 'present'; });
        update();
    });
    document.getElementById('clearAll').addEventListener('click', function () {
        selects.forEach(function (s) { s.value = ''; });
        update();
    });
    update();
})();
</script>
<?php require __DIR__ . '/_layout_end.php'; ?>
