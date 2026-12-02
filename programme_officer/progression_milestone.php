<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('programme_officer');
require_once __DIR__ . '/_helpers.php';

$user = current_user();
$conn = Database::getConnection();
$officerId = (int) ($user['id'] ?? $user['user_id'] ?? 0);
$milestoneId = (int) (filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT) ?: 0);
if ($officerId <= 0 || $milestoneId <= 0) {
    http_response_code(400);
    exit('Invalid request.');
}
if (!po_prog_tables_exist($conn)) {
    http_response_code(503);
    exit('The progression module is not installed.');
}

$currentPage = 'progression';
$pageTitle = 'Milestone Progress';
$flashes = render_flashes();
$errors = [];

$scope = po_scope($conn, 'p', 'c');
if (po_scope_mode($scope) === 'none') {
    http_response_code(403);
    exit('Access scope unavailable.');
}
$scopeCondition = po_scope_condition($scope);
$states = po_prog_states();

/* Milestone, scope-checked. */
$stmt = $conn->prepare("
    SELECT m.id, m.title, m.programme_id, m.cohort_id, m.due_date, m.status, p.name AS programme_name, c.name AS cohort_name
    FROM programme_milestones m
    INNER JOIN programmes p ON p.id = m.programme_id
    LEFT JOIN cohorts c ON c.id = m.cohort_id
    WHERE m.id = ? AND {$scopeCondition}
    LIMIT 1
");
if (!$stmt) {
    throw new RuntimeException('Unable to prepare milestone query: ' . $conn->error);
}
$stmt->bind_param('ii', $milestoneId, $officerId);
$stmt->execute();
$milestone = $stmt->get_result()->fetch_assoc();
$stmt->close();
if (!$milestone) {
    http_response_code(404);
    exit('Milestone not found or you do not have permission to access it.');
}

$filter = ['programme_id' => (int) $milestone['programme_id']];
if ($milestone['cohort_id'] !== null) {
    $filter['cohort_id'] = (int) $milestone['cohort_id'];
}
$data = po_prog_build($conn, $officerId, $scopeCondition, $filter);

/* Candidates this milestone applies to, with their evaluation of it. */
$people = [];
$counts = ['achieved' => 0, 'in_progress' => 0, 'not_started' => 0, 'missed' => 0, 'waived' => 0, 'overdue' => 0];
foreach ($data['candidates'] as $c) {
    foreach ($c['milestones'] as $item) {
        if ($item['milestone_id'] === $milestoneId) {
            $people[] = ['c' => $c, 'item' => $item];
            $counts[$item['state']]++;
            if ($item['overdue']) {
                $counts['overdue']++;
            }
            break;
        }
    }
}
usort($people, static function (array $a, array $b): int {
    return [(int) !$a['item']['overdue'], $a['c']['first_name']] <=> [(int) !$b['item']['overdue'], $b['c']['first_name']];
});

/* --------------------------------------------------------------------- save */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postStatus = is_array($_POST['status'] ?? null) ? $_POST['status'] : [];
    $postDate = is_array($_POST['achieved_on'] ?? null) ? $_POST['achieved_on'] : [];
    $postNote = is_array($_POST['note'] ?? null) ? $_POST['note'] : [];

    if (!validate_csrf()) {
        $errors[] = 'Your session validation failed. Refresh the page and try again.';
    }

    $changes = [];
    foreach ($people as $row) {
        $cid = (int) $row['c']['candidate_id'];
        if (!isset($postStatus[$cid])) {
            continue;
        }
        $st = (string) $postStatus[$cid];
        $who = trim($row['c']['first_name'] . ' ' . $row['c']['last_name']);
        if ($st !== 'auto' && !isset($states[$st])) {
            $errors[] = 'Invalid status supplied.';
            break;
        }
        $note = trim((string) ($postNote[$cid] ?? ''));
        if (mb_strlen($note) > 500) {
            $errors[] = 'Notes must be 500 characters or fewer.';
            break;
        }
        if ($st === 'waived' && $note === '') {
            $errors[] = 'Give a reason in the note when waiving this milestone for ' . $who . '.';
            break;
        }
        $date = trim((string) ($postDate[$cid] ?? ''));
        if ($st === 'achieved' && $date !== '') {
            $d = DateTime::createFromFormat('!Y-m-d', $date);
            if (!$d || $d->format('Y-m-d') !== $date || $date > date('Y-m-d')) {
                $errors[] = 'The achieved date for ' . $who . ' must be a valid date that is not in the future.';
                break;
            }
        }
        $changes[$cid] = [(int) $row['c']['cohort_id'], $st, $date !== '' ? $date : null, $note !== '' ? $note : null];
    }

    if (!$errors) {
        $changed = 0;
        $conn->begin_transaction();
        try {
            foreach ($changes as $cid => [$cohortId, $st, $date, $note]) {
                if (po_prog_save($conn, $milestoneId, (int) $cid, $cohortId, $st, $date, $note, $officerId)) {
                    $changed++;
                }
            }
            $conn->commit();
        } catch (Throwable $ex) {
            $conn->rollback();
            error_log('[Progression] bulk save failed: ' . $ex->getMessage());
            $errors[] = 'The progress could not be saved. Please try again.';
        }
        if (!$errors) {
            if ($changed > 0) {
                po_prog_audit($conn, $officerId, 'milestone_progress_updated', 'Updated ' . $changed . ' candidate(s) for milestone ' . $milestone['title'], $milestoneId, 'programme_milestone');
            }
            set_flash('success', $changed > 0 ? 'Progress saved' : 'No changes', $changed > 0 ? $changed . ' candidate record(s) updated.' : 'Nothing was different from what is already recorded.');
            safe_redirect('programme_officer/progression_milestone.php?id=' . $milestoneId);
        }
    }
}

$applicable = count($people);
$den = max(1, $applicable - $counts['waived']);
$pct = (int) round(($counts['achieved'] / $den) * 100);

require __DIR__ . '/_layout_start.php';
?>
<link rel="stylesheet" href="<?= url('programme_officer/progression.css') ?>?v=1">

<div class="po-breadcrumb"><a href="<?= url('programme_officer/progression.php') ?>">Candidate Progression</a><i class="fas fa-chevron-right"></i><span><?= e($milestone['title']) ?></span></div>

<section class="po-detail-hero">
    <div>
        <span class="po-detail-hero__eyebrow"><?= e($milestone['programme_name']) ?> · <?= e($milestone['cohort_name'] ?: 'All cohorts') ?></span>
        <h2><?= e($milestone['title']) ?></h2>
        <div class="po-detail-hero__meta">
            <span><i class="fas fa-calendar"></i> Due <?= e(po_date($milestone['due_date'] ?? null)) ?></span>
            <span><i class="fas fa-users"></i> <?= number_format($applicable) ?> candidate(s)</span>
            <?php if ($counts['overdue'] > 0): ?><span class="po-status po-status--danger"><?= (int) $counts['overdue'] ?> behind</span><?php endif; ?>
        </div>
    </div>
</section>

<?php foreach ($errors as $error): ?>
    <div class="po-alert"><i class="fas fa-circle-exclamation"></i><div><strong><?= e($error) ?></strong></div></div>
<?php endforeach; ?>

<section class="po-stats po-stats--4">
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--green"><i class="fas fa-flag-checkered"></i></span><strong><?= (int) $counts['achieved'] ?></strong><span>Achieved (<?= $pct ?>%)</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--cyan"><i class="fas fa-spinner"></i></span><strong><?= (int) $counts['in_progress'] ?></strong><span>In progress</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--orange"><i class="fas fa-circle-pause"></i></span><strong><?= (int) $counts['not_started'] ?></strong><span>Not started</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--purple"><i class="fas fa-ban"></i></span><strong><?= (int) $counts['missed'] + (int) $counts['waived'] ?></strong><span>Missed / waived</span></article>
</section>

<form method="post" class="po-card" id="progressForm">
    <?= csrf_field() ?>
    <div class="po-card__header"><div><h3>Candidate status</h3><p>"Automatic" uses verified deliverables. Pick another status to record it yourself.</p></div></div>
    <?php if (!$people): ?>
        <div class="po-empty"><div class="po-empty__icon"><i class="fas fa-users"></i></div><strong>No candidates</strong><span>No non-withdrawn candidates apply to this milestone.</span></div>
    <?php else: ?>
        <div class="po-att-settings">
            <div class="po-att-bulk">
                <button type="button" class="po-btn po-btn--secondary po-btn--sm" id="markAllAchieved"><i class="fas fa-check-double"></i> Mark all as achieved</button>
                <button type="button" class="po-btn po-btn--secondary po-btn--sm" id="resetAll">Reset to automatic</button>
                <span class="po-table-sub">These buttons only fill the form. Nothing is saved until you click Save.</span>
            </div>
        </div>
        <div class="po-table-wrap">
            <table class="po-table po-att-table">
                <thead><tr><th>Candidate</th><th>Current</th><th>Record</th><th>Achieved on</th><th>Note</th></tr></thead>
                <tbody>
                <?php foreach ($people as $row):
                    $c = $row['c'];
                    $it = $row['item'];
                    $cid = (int) $c['candidate_id'];
                    $name = trim($c['first_name'] . ' ' . $c['last_name']);
                    $selected = $it['source'] === 'manual' ? $it['state'] : 'auto'; ?>
                    <tr>
                        <td><div class="po-person"><div class="po-avatar"><?= e(po_initials((string) $c['first_name'], (string) $c['last_name'])) ?></div><div>
                            <strong><a href="<?= url('programme_officer/progression_candidate.php?id=' . $cid . '&cohort_id=' . (int) $c['cohort_id']) ?>"><?= e($name !== '' ? $name : 'Candidate') ?></a></strong>
                            <span><?= e($c['cohort_name']) ?></span></div></div></td>
                        <td><span class="po-status po-status--<?= e(po_prog_state_class($it['state'])) ?>"><?= e($states[$it['state']]) ?></span>
                            <span class="po-table-sub"><?= $it['source'] === 'manual' ? 'Recorded by officer' : ($it['source'] === 'deliverables' ? (int) $it['verified'] . ' of ' . (int) $it['linked'] . ' deliverable(s)' : 'Automatic') ?><?= $it['overdue'] ? ' · ' . (int) $it['days_late'] . 'd late' : '' ?></span></td>
                        <td>
                            <select class="po-prog-status" name="status[<?= $cid ?>]" aria-label="Status for <?= e($name) ?>">
                                <option value="auto" <?= $selected === 'auto' ? 'selected' : '' ?>>Automatic</option>
                                <?php foreach ($states as $k => $l): ?><option value="<?= e($k) ?>" <?= $selected === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                            </select>
                        </td>
                        <td><input type="date" class="po-prog-date" name="achieved_on[<?= $cid ?>]" max="<?= e(date('Y-m-d')) ?>" value="<?= e((string) ($it['achieved_on'] ?? '')) ?>" aria-label="Achieved date for <?= e($name) ?>"></td>
                        <td><input type="text" name="note[<?= $cid ?>]" maxlength="500" value="<?= e((string) ($it['notes'] ?? '')) ?>" placeholder="Required if waived" aria-label="Note for <?= e($name) ?>"></td>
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

<script>
(function () {
    var form = document.getElementById('progressForm');
    if (!form) return;
    var selects = form.querySelectorAll('.po-prog-status');
    function sync(sel) {
        var date = sel.closest('tr').querySelector('.po-prog-date');
        date.disabled = sel.value !== 'achieved';
    }
    selects.forEach(function (sel) { sel.addEventListener('change', function () { sync(sel); }); sync(sel); });
    var all = document.getElementById('markAllAchieved');
    var reset = document.getElementById('resetAll');
    if (all) all.addEventListener('click', function () {
        selects.forEach(function (s) { if (s.value !== 'waived') { s.value = 'achieved'; sync(s); } });
    });
    if (reset) reset.addEventListener('click', function () {
        selects.forEach(function (s) { s.value = 'auto'; sync(s); });
    });
})();
</script>
<?php require __DIR__ . '/_layout_end.php'; ?>
