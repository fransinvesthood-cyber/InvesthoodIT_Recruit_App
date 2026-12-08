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

$currentPage = 'attendance';
$pageTitle = 'Attendance & Participation';
$flashes = render_flashes();
$errors = [];

$scope = po_scope($conn, 'p', 'c');
$scopeMode = po_scope_mode($scope);
$scopeCondition = po_scope_condition($scope);
$moduleReady = po_att_tables_exist($conn);
$activitiesReady = po_has_column($conn, 'programme_activities', 'scheduled_date');
$ready = $moduleReady && $activitiesReady && $scopeMode !== 'none';

$labels = po_att_compliance_labels();
$sessionTypes = po_att_session_types();

/* ------------------------------------------------------------------ lookups */
$programmes = [];
$cohorts = [];
if ($scopeMode !== 'none') {
    $stmt = $conn->prepare("
        SELECT DISTINCT p.id, p.name FROM programmes p
        LEFT JOIN cohorts c ON c.programme_id = p.id
        WHERE {$scopeCondition} ORDER BY p.name
    ");
    if ($stmt) {
        $stmt->bind_param('i', $officerId);
        $stmt->execute();
        $programmes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
    $stmt = $conn->prepare("
        SELECT c.id, c.name, c.programme_id FROM cohorts c
        INNER JOIN programmes p ON p.id = c.programme_id
        WHERE {$scopeCondition} ORDER BY c.name
    ");
    if ($stmt) {
        $stmt->bind_param('i', $officerId);
        $stmt->execute();
        $cohorts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
}

/* ------------------------------------------------------- save compliance rules */
if ($ready && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $pid = (int) ($_POST['programme_id'] ?? 0);
    $pct = (int) ($_POST['min_attendance_pct'] ?? 0);
    $maxAbs = (int) ($_POST['max_consecutive_absences'] ?? 0);
    $minPart = round((float) ($_POST['min_participation'] ?? 0), 1);

    if (!validate_csrf()) {
        $errors[] = 'Your session validation failed. Refresh the page and try again.';
    }
    if ($pct < 1 || $pct > 100) {
        $errors[] = 'The minimum attendance must be between 1% and 100%.';
    }
    if ($maxAbs < 1 || $maxAbs > 20) {
        $errors[] = 'The consecutive absence limit must be between 1 and 20.';
    }
    if ($minPart < 0 || $minPart > 3) {
        $errors[] = 'The minimum participation score must be between 0 and 3.';
    }
    $valid = false;
    $stmt = $conn->prepare("
        SELECT p.id FROM programmes p LEFT JOIN cohorts c ON c.programme_id = p.id
        WHERE p.id = ? AND {$scopeCondition} LIMIT 1
    ");
    if ($stmt) {
        $stmt->bind_param('ii', $pid, $officerId);
        $stmt->execute();
        $valid = (bool) $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }
    if (!$valid) {
        $errors[] = 'Select a programme in your permitted scope.';
    }
    if (!$errors) {
        $stmt = $conn->prepare("
            INSERT INTO programme_attendance_rules
                (programme_id, min_attendance_pct, max_consecutive_absences, min_participation, updated_by)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE min_attendance_pct = VALUES(min_attendance_pct),
                max_consecutive_absences = VALUES(max_consecutive_absences),
                min_participation = VALUES(min_participation), updated_by = VALUES(updated_by)
        ");
        $saved = false;
        if ($stmt) {
            $stmt->bind_param('iiidi', $pid, $pct, $maxAbs, $minPart, $officerId);
            $saved = $stmt->execute();
            $stmt->close();
        }
        if ($saved) {
            po_att_audit($conn, $officerId, 'attendance_rules_saved', 'Updated attendance compliance rules for programme #' . $pid, $pid, 'programme');
            set_flash('success', 'Rules saved', 'Compliance thresholds were updated for the programme.');
            safe_redirect('programme_officer/attendance.php');
        }
        $errors[] = 'The rules could not be saved.';
    }
}

/* ------------------------------------------------------------------- filters */
$fProgramme = (int) ($_GET['programme_id'] ?? 0);
$fCohort = (int) ($_GET['cohort_id'] ?? 0);
$fStatus = (string) ($_GET['status'] ?? '');
$search = trim((string) ($_GET['search'] ?? ''));

$roster = [];
$stats = ['monitored' => 0, 'compliant' => 0, 'at_risk' => 0, 'non_compliant' => 0, 'no_data' => 0, 'followups' => 0];
if ($ready) {
    $roster = po_att_roster($conn, $officerId, $scopeCondition, ['programme_id' => $fProgramme, 'cohort_id' => $fCohort]);
    foreach ($roster as $r) {
        $stats['monitored']++;
        $stats[$r['status']]++;
        $stats['followups'] += (int) $r['open_followups'];
    }
    $rows = array_values(array_filter($roster, static function (array $r) use ($fStatus, $search): bool {
        if ($fStatus === 'attention' && !in_array($r['status'], ['at_risk', 'non_compliant'], true)) {
            return false;
        }
        if (in_array($fStatus, ['compliant', 'at_risk', 'non_compliant', 'no_data'], true) && $r['status'] !== $fStatus) {
            return false;
        }
        if ($search !== '') {
            $hay = $r['first_name'] . ' ' . $r['last_name'] . ' ' . $r['email'] . ' ' . $r['cohort_name'] . ' ' . $r['programme_name'];
            if (stripos($hay, $search) === false) {
                return false;
            }
        }
        return true;
    }));
} else {
    $rows = [];
}

/* ------------------------------------------------------ recent registers list */
$registers = [];
if ($ready) {
    $stmt = $conn->prepare("
        SELECT a.id, a.title, a.scheduled_date, p.name AS programme_name, c.name AS cohort_name,
               s.session_type, COALESCE(s.is_compulsory, 1) AS is_compulsory,
               (SELECT COUNT(*) FROM programme_attendance_records ar WHERE ar.activity_id = a.id) AS recorded_count
        FROM programme_activities a
        INNER JOIN programmes p ON p.id = a.programme_id
        LEFT JOIN cohorts c ON c.id = a.cohort_id
        LEFT JOIN programme_attendance_sessions s ON s.activity_id = a.id
        WHERE {$scopeCondition} AND a.status <> 'cancelled'
          AND a.scheduled_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)
        ORDER BY a.scheduled_date DESC, a.id DESC
        LIMIT 40
    ");
    if ($stmt) {
        $stmt->bind_param('i', $officerId);
        $stmt->execute();
        $registers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
    $today = date('Y-m-d');
    usort($registers, static function (array $a, array $b) use ($today): int {
        $pa = ((int) $a['recorded_count'] === 0 && $a['scheduled_date'] <= $today) ? 0 : 1;
        $pb = ((int) $b['recorded_count'] === 0 && $b['scheduled_date'] <= $today) ? 0 : 1;
        return [$pa, $b['scheduled_date']] <=> [$pb, $a['scheduled_date']];
    });
    $registers = array_slice($registers, 0, 10);
}
$rulesMap = $ready ? po_att_rules_map($conn) : [];
$defaults = po_att_default_rules();

require __DIR__ . '/_layout_start.php';
?>
<link rel="stylesheet" href="<?= url('programme_officer/attendance.css') ?>?v=1">

<div class="po-page-header">
    <div>
        <span class="po-page-header__eyebrow">Participation &amp; Compliance</span>
        <h2>Attendance &amp; Participation</h2>
        <p>Monitor attendance, participation and engagement across sessions, identify candidates at risk and start follow-up.</p>
    </div>
    <a class="po-btn po-btn--secondary" href="<?= url('programme_officer/attendance_followups.php') ?>"><i class="fas fa-list-check"></i> Follow-ups</a>
</div>

<?php foreach ($errors as $error): ?>
    <div class="po-alert"><i class="fas fa-circle-exclamation"></i><div><?= e($error) ?></div></div>
<?php endforeach; ?>

<?php if (!$moduleReady): ?>
    <div class="po-alert"><i class="fas fa-database"></i><div><strong>Database setup required.</strong><span>Import <code>database/programme_attendance.sql</code> before using this module.</span></div></div>
<?php elseif (!$activitiesReady): ?>
    <div class="po-alert"><i class="fas fa-database"></i><div><strong>Activity Schedule is not installed.</strong><span>Attendance is recorded against scheduled activities. Import <code>database/programme_activity_scheduling.sql</code> first.</span></div></div>
<?php endif; ?>

<section class="po-stats po-stats--5">
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--blue"><i class="fas fa-users"></i></span><strong><?= number_format($stats['monitored']) ?></strong><span>Candidates monitored</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--green"><i class="fas fa-circle-check"></i></span><strong><?= number_format($stats['compliant']) ?></strong><span>Compliant</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--orange"><i class="fas fa-triangle-exclamation"></i></span><strong><?= number_format($stats['at_risk']) ?></strong><span>At risk</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--purple"><i class="fas fa-user-xmark"></i></span><strong><?= number_format($stats['non_compliant']) ?></strong><span>Non-compliant</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--cyan"><i class="fas fa-phone"></i></span><strong><?= number_format($stats['followups']) ?></strong><span>Open follow-ups</span></article>
</section>

<?php if ($ready): ?>
<section class="po-card" style="margin-bottom:18px">
    <div class="po-card__header"><div><h3>Attendance registers</h3><p>Record who attended each activity. Sessions without a register appear first.</p></div></div>
    <?php if (!$registers): ?>
        <div class="po-empty"><div class="po-empty__icon"><i class="fas fa-calendar-plus"></i></div><strong>No activities yet</strong><span>Schedule activities in the Activity Schedule, then record attendance here.</span></div>
    <?php else: ?>
        <div class="po-table-wrap">
            <table class="po-table po-att-table">
                <thead><tr><th>Activity</th><th>Programme / Cohort</th><th>Date</th><th>Type</th><th>Register</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($registers as $a):
                    $pending = (int) $a['recorded_count'] === 0 && $a['scheduled_date'] <= date('Y-m-d'); ?>
                    <tr>
                        <td><strong><?= e($a['title']) ?></strong><?php if (!(int) $a['is_compulsory']): ?><span class="po-table-sub">Not compulsory</span><?php endif; ?></td>
                        <td><?= e($a['programme_name']) ?><span class="po-table-sub"><?= e($a['cohort_name'] ?: 'Programme-wide') ?></span></td>
                        <td><?= e(po_date($a['scheduled_date'])) ?></td>
                        <td><?= e($sessionTypes[$a['session_type'] ?? ''] ?? 'Not set') ?></td>
                        <td><?php if ($pending): ?><span class="po-status po-status--warning">Not recorded</span><?php elseif ((int) $a['recorded_count'] > 0): ?><span class="po-status po-status--active"><?= (int) $a['recorded_count'] ?> recorded</span><?php else: ?><span class="po-table-sub">Upcoming</span><?php endif; ?></td>
                        <td class="po-table__action"><a class="po-btn po-btn--secondary po-btn--sm" href="<?= url('programme_officer/attendance_record.php?activity_id=' . (int) $a['id']) ?>"><?= (int) $a['recorded_count'] > 0 ? 'Edit register' : 'Record attendance' ?></a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<form class="po-filter" method="get">
    <div class="po-field po-field--grow"><label for="aSearch">Search</label>
        <div class="po-input-icon"><i class="fas fa-magnifying-glass"></i><input id="aSearch" name="search" value="<?= e($search) ?>" placeholder="Candidate, email, programme or cohort"></div></div>
    <div class="po-field"><label for="aProgramme">Programme</label>
        <select id="aProgramme" name="programme_id"><option value="0">All</option>
            <?php foreach ($programmes as $p): ?><option value="<?= (int) $p['id'] ?>" <?= $fProgramme === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?>
        </select></div>
    <div class="po-field"><label for="aCohort">Cohort</label>
        <select id="aCohort" name="cohort_id"><option value="0">All</option>
            <?php foreach ($cohorts as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $fCohort === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
        </select></div>
    <div class="po-field"><label for="aStatus">Compliance</label>
        <select id="aStatus" name="status"><option value="">All</option><option value="attention" <?= $fStatus === 'attention' ? 'selected' : '' ?>>Needs attention</option>
            <?php foreach ($labels as $k => $l): ?><option value="<?= e($k) ?>" <?= $fStatus === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
        </select></div>
    <div class="po-filter__actions">
        <button class="po-btn po-btn--primary" type="submit"><i class="fas fa-filter"></i> Apply</button>
        <a class="po-btn po-btn--secondary" href="<?= url('programme_officer/attendance.php') ?>">Reset</a>
    </div>
</form>
<?php endif; ?>

<div class="po-card">
    <div class="po-card__header"><div><h3>Compliance monitor</h3><p><?= number_format(count($rows)) ?> candidate(s) shown, worst first. Late counts as attended; excused sessions are excluded.</p></div></div>
    <?php if (!$rows): ?>
        <div class="po-empty"><div class="po-empty__icon"><i class="fas fa-user-check"></i></div><strong>No candidates to show</strong><span><?= $ready ? 'No participants matched the filters.' : 'Install the module to start monitoring attendance.' ?></span></div>
    <?php else: ?>
        <div class="po-table-wrap">
            <table class="po-table po-att-table">
                <thead><tr><th>Candidate</th><th>Programme / Cohort</th><th>Attendance</th><th>Absence run</th><th>Participation</th><th>Compliance</th><th>Follow-up</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r):
                    $name = trim($r['first_name'] . ' ' . $r['last_name']);
                    $detail = url('programme_officer/attendance_candidate.php?id=' . (int) $r['candidate_id'] . '&cohort_id=' . (int) $r['cohort_id']); ?>
                    <tr>
                        <td><div class="po-person"><div class="po-avatar"><?= e(po_initials((string) $r['first_name'], (string) $r['last_name'])) ?></div><div><strong><?= e($name !== '' ? $name : 'Candidate') ?></strong><span><?= e((string) $r['email']) ?></span></div></div></td>
                        <td><?= e($r['programme_name']) ?><span class="po-table-sub"><?= e($r['cohort_name']) ?></span></td>
                        <td>
                            <?php if ($r['rate'] === null): ?><span class="po-table-sub">No sessions recorded</span>
                            <?php else: ?>
                                <div class="po-att-rate po-att-rate--<?= e($r['status']) ?>"><strong><?= (int) $r['rate'] ?>%</strong><div class="po-att-rate__track"><span style="width:<?= (int) $r['rate'] ?>%"></span></div></div>
                                <span class="po-table-sub"><?= (int) $r['attended'] ?> of <?= (int) $r['counted'] ?> sessions<?= (int) $r['late'] > 0 ? ' · ' . (int) $r['late'] . ' late' : '' ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?= $r['counted'] > 0 ? (int) $r['streak'] : '—' ?></td>
                        <td><?= $r['participation_avg'] !== null ? e(number_format((float) $r['participation_avg'], 1)) . ' / 3' : '—' ?></td>
                        <td>
                            <span class="po-status po-status--<?= e(po_att_compliance_class($r['status'])) ?>"><?= e($labels[$r['status']]) ?></span>
                            <?php foreach ($r['reasons'] as $reason): ?><span class="po-table-sub"><?= e($reason) ?></span><?php endforeach; ?>
                        </td>
                        <td>
                            <?php if ((int) $r['open_followups'] > 0): ?><a class="po-status po-status--info" href="<?= e($detail) ?>#followups"><?= (int) $r['open_followups'] ?> open</a>
                            <?php elseif (in_array($r['status'], ['at_risk', 'non_compliant'], true)): ?><a class="po-btn po-btn--secondary po-btn--sm" href="<?= e($detail) ?>#followup-form">Start follow-up</a>
                            <?php else: ?><span class="po-table-sub">—</span><?php endif; ?>
                        </td>
                        <td class="po-table__action"><a class="po-icon-btn" href="<?= e($detail) ?>" aria-label="View attendance for <?= e($name) ?>"><i class="fas fa-arrow-right"></i></a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php if ($ready): ?>
<details class="po-card po-issue-form-card" style="margin-top:18px">
    <summary class="po-card__header"><div><h3>Compliance rules</h3><p>Set the attendance and participation thresholds for each programme.</p></div><i class="fas fa-chevron-down"></i></summary>
    <form method="post" class="po-activity-form" action="<?= url('programme_officer/attendance.php') ?>" style="padding:18px">
        <?= csrf_field() ?>
        <div class="po-activity-form__field po-activity-form__field--wide">
            <label for="rProgramme">Programme</label>
            <select id="rProgramme" name="programme_id" required>
                <option value="">Select a programme</option>
                <?php foreach ($programmes as $p): $ru = $rulesMap[(int) $p['id']] ?? $defaults; ?>
                    <option value="<?= (int) $p['id'] ?>" data-pct="<?= (int) $ru['min_attendance_pct'] ?>" data-abs="<?= (int) $ru['max_consecutive_absences'] ?>" data-part="<?= e((string) $ru['min_participation']) ?>"><?= e($p['name']) ?> (<?= (int) $ru['min_attendance_pct'] ?>% · <?= (int) $ru['max_consecutive_absences'] ?> absences · <?= e(number_format((float) $ru['min_participation'], 1)) ?> participation)<?= isset($rulesMap[(int) $p['id']]) ? '' : ' — defaults' ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="po-activity-form__field"><label for="rPct">Minimum attendance (%)</label><input id="rPct" type="number" name="min_attendance_pct" min="1" max="100" value="<?= (int) $defaults['min_attendance_pct'] ?>" required></div>
        <div class="po-activity-form__field"><label for="rAbs">Max consecutive absences</label><input id="rAbs" type="number" name="max_consecutive_absences" min="1" max="20" value="<?= (int) $defaults['max_consecutive_absences'] ?>" required></div>
        <div class="po-activity-form__field"><label for="rPart">Min average participation (0–3)</label><input id="rPart" type="number" name="min_participation" min="0" max="3" step="0.1" value="<?= e((string) $defaults['min_participation']) ?>" required></div>
        <div class="po-activity-form__actions po-activity-form__field--wide"><button class="po-btn po-btn--primary" type="submit"><i class="fas fa-floppy-disk"></i> Save rules</button></div>
    </form>
</details>
<script>
(function () {
    var sel = document.getElementById('rProgramme');
    if (!sel) return;
    sel.addEventListener('change', function () {
        var o = sel.options[sel.selectedIndex];
        if (!o || !o.value) return;
        document.getElementById('rPct').value = o.dataset.pct;
        document.getElementById('rAbs').value = o.dataset.abs;
        document.getElementById('rPart').value = o.dataset.part;
    });
})();
</script>
<?php endif; ?>
<?php require __DIR__ . '/_layout_end.php'; ?>
