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

$currentPage = 'progression';
$pageTitle = 'Candidate Progression';
$flashes = render_flashes();

$scope = po_scope($conn, 'p', 'c');
$scopeMode = po_scope_mode($scope);
$scopeCondition = po_scope_condition($scope);
$milestonesInstalled = po_prog_table_exists($conn, 'programme_milestones');
$moduleReady = po_prog_tables_exist($conn);
$ready = $moduleReady && $scopeMode !== 'none';

$statusLabels = po_prog_status_labels();
$stages = po_prog_stages();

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
        SELECT c.id, c.name FROM cohorts c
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

/* ------------------------------------------------------------------ filters */
$fProgramme = (int) ($_GET['programme_id'] ?? 0);
$fCohort = (int) ($_GET['cohort_id'] ?? 0);
$fStatus = (string) ($_GET['status'] ?? '');
$fStage = (string) ($_GET['stage'] ?? '');
$search = trim((string) ($_GET['search'] ?? ''));

$data = ['candidates' => [], 'milestones' => []];
$stats = ['tracked' => 0, 'on_track' => 0, 'at_risk' => 0, 'delayed' => 0, 'completed' => 0, 'no_milestones' => 0];
$pipeline = array_fill_keys(array_keys($stages), 0);
$rows = [];
if ($ready) {
    $data = po_prog_build($conn, $officerId, $scopeCondition, ['programme_id' => $fProgramme, 'cohort_id' => $fCohort]);
    foreach ($data['candidates'] as $c) {
        $stats['tracked']++;
        $stats[$c['status']]++;
        if (isset($pipeline[$c['participant_status']])) {
            $pipeline[$c['participant_status']]++;
        }
    }
    $rows = array_values(array_filter($data['candidates'], static function (array $c) use ($fStatus, $fStage, $search): bool {
        if ($fStatus === 'attention' && !in_array($c['status'], ['delayed', 'at_risk'], true)) {
            return false;
        }
        if (isset(po_prog_status_labels()[$fStatus]) && $c['status'] !== $fStatus) {
            return false;
        }
        if ($fStage !== '' && $c['participant_status'] !== $fStage) {
            return false;
        }
        if ($search !== '') {
            $hay = $c['first_name'] . ' ' . $c['last_name'] . ' ' . $c['email'] . ' ' . $c['cohort_name'] . ' ' . $c['programme_name'];
            if (stripos($hay, $search) === false) {
                return false;
            }
        }
        return true;
    }));
}

/* Milestones with candidates behind schedule. */
$attention = array_filter($data['milestones'], static fn(array $m): bool => $m['stats']['overdue'] > 0);
usort($attention, static function (array $a, array $b): int {
    return [-$a['stats']['overdue'], (string) $a['due_date']] <=> [-$b['stats']['overdue'], (string) $b['due_date']];
});
$attention = array_slice($attention, 0, 8);

require __DIR__ . '/_layout_start.php';
?>
<link rel="stylesheet" href="<?= url('programme_officer/progression.css') ?>?v=1">

<div class="po-page-header">
    <div>
        <span class="po-page-header__eyebrow">Programme Delivery</span>
        <h2>Candidate Progression</h2>
        <p>Follow each candidate through their programme, see who is behind on milestones and record achievements.</p>
    </div>
    <div class="po-page-header__actions">
        <?php if ($milestonesInstalled): ?><a class="po-btn po-btn--primary" href="<?= url('programme_officer/progression_milestone_create.php') ?>"><i class="fas fa-plus"></i> Create milestone</a><?php endif; ?>
        <a class="po-btn po-btn--secondary" href="<?= url('programme_officer/milestone_progress.php') ?>"><i class="fas fa-flag"></i> Milestone progress</a>
    </div>
</div>

<?php if (!$milestonesInstalled): ?>
    <div class="po-alert"><i class="fas fa-database"></i><div><strong>Milestones are not installed.</strong><span>Progression is measured against programme milestones. Install the Deliverables &amp; Milestones module first.</span></div></div>
<?php elseif (!$moduleReady): ?>
    <div class="po-alert"><i class="fas fa-database"></i><div><strong>Database setup required.</strong><span>Import <code>database/candidate_progression.sql</code> before using this module.</span></div></div>
<?php endif; ?>

<section class="po-stats po-stats--5">
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--blue"><i class="fas fa-users"></i></span><strong><?= number_format($stats['tracked']) ?></strong><span>Candidates tracked</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--green"><i class="fas fa-route"></i></span><strong><?= number_format($stats['on_track']) ?></strong><span>On track</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--orange"><i class="fas fa-triangle-exclamation"></i></span><strong><?= number_format($stats['at_risk']) ?></strong><span>At risk</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--purple"><i class="fas fa-hourglass-end"></i></span><strong><?= number_format($stats['delayed']) ?></strong><span>Delayed</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--cyan"><i class="fas fa-flag-checkered"></i></span><strong><?= number_format($stats['completed']) ?></strong><span>All milestones met</span></article>
</section>

<?php if ($ready): ?>
<section class="po-card" style="margin-bottom:18px">
    <div class="po-card__header"><div><h3>Programme pipeline</h3><p>Where candidates currently sit in their journey (withdrawn candidates excluded).</p></div></div>
    <div class="po-prog-pipeline">
        <?php $i = 0; foreach ($stages as $key => $label): $i++; ?>
            <a class="po-prog-stage" href="<?= url('programme_officer/progression.php?stage=' . $key . ($fProgramme ? '&programme_id=' . $fProgramme : '') . ($fCohort ? '&cohort_id=' . $fCohort : '')) ?>">
                <strong><?= number_format($pipeline[$key]) ?></strong><span><?= e($label) ?></span>
            </a>
            <?php if ($i < count($stages)): ?><i class="fas fa-chevron-right po-prog-arrow"></i><?php endif; ?>
        <?php endforeach; ?>
    </div>
</section>

<?php if ($attention): ?>
<section class="po-card" style="margin-bottom:18px">
    <div class="po-card__header"><div><h3>Milestones with candidates behind</h3><p>Past their due date and not yet achieved, most affected first.</p></div></div>
    <div class="po-table-wrap">
        <table class="po-table po-att-table">
            <thead><tr><th>Milestone</th><th>Programme / Cohort</th><th>Due</th><th>Achieved</th><th>Behind</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($attention as $m):
                $s = $m['stats'];
                $den = max(1, $s['applicable'] - $s['waived']);
                $pct = (int) round(($s['achieved'] / $den) * 100); ?>
                <tr>
                    <td><strong><?= e($m['title']) ?></strong></td>
                    <td><?= e($m['programme_name']) ?><span class="po-table-sub"><?= e($m['cohort_name'] ?: 'All cohorts') ?></span></td>
                    <td><?= e(po_date($m['due_date'])) ?></td>
                    <td><div class="po-att-rate po-att-rate--compliant"><strong><?= $pct ?>%</strong><div class="po-att-rate__track"><span style="width:<?= $pct ?>%"></span></div></div><span class="po-table-sub"><?= (int) $s['achieved'] ?> of <?= (int) $s['applicable'] ?> candidates</span></td>
                    <td><span class="po-status po-status--danger"><?= (int) $s['overdue'] ?> candidate(s)</span></td>
                    <td class="po-table__action"><a class="po-btn po-btn--secondary po-btn--sm" href="<?= url('programme_officer/progression_milestone.php?id=' . (int) $m['id']) ?>">Update progress</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<form class="po-filter" method="get">
    <div class="po-field po-field--grow"><label for="pSearch">Search</label>
        <div class="po-input-icon"><i class="fas fa-magnifying-glass"></i><input id="pSearch" name="search" value="<?= e($search) ?>" placeholder="Candidate, email, programme or cohort"></div></div>
    <div class="po-field"><label for="pProgramme">Programme</label>
        <select id="pProgramme" name="programme_id"><option value="0">All</option>
            <?php foreach ($programmes as $p): ?><option value="<?= (int) $p['id'] ?>" <?= $fProgramme === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?>
        </select></div>
    <div class="po-field"><label for="pCohort">Cohort</label>
        <select id="pCohort" name="cohort_id"><option value="0">All</option>
            <?php foreach ($cohorts as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $fCohort === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
        </select></div>
    <div class="po-field"><label for="pStage">Stage</label>
        <select id="pStage" name="stage"><option value="">All</option>
            <?php foreach ($stages as $k => $l): ?><option value="<?= e($k) ?>" <?= $fStage === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
        </select></div>
    <div class="po-field"><label for="pStatus">Progress</label>
        <select id="pStatus" name="status"><option value="">All</option><option value="attention" <?= $fStatus === 'attention' ? 'selected' : '' ?>>Needs attention</option>
            <?php foreach ($statusLabels as $k => $l): ?><option value="<?= e($k) ?>" <?= $fStatus === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
        </select></div>
    <div class="po-filter__actions">
        <button class="po-btn po-btn--primary" type="submit"><i class="fas fa-filter"></i> Apply</button>
        <a class="po-btn po-btn--secondary" href="<?= url('programme_officer/progression.php') ?>">Reset</a>
    </div>
</form>
<?php endif; ?>

<div class="po-card">
    <div class="po-card__header"><div><h3>Candidate progress</h3><p><?= number_format(count($rows)) ?> candidate(s) shown, most delayed first.</p></div></div>
    <?php if (!$rows): ?>
        <div class="po-empty"><div class="po-empty__icon"><i class="fas fa-route"></i></div><strong>No candidates to show</strong><span><?= $ready ? 'No participants matched the filters.' : 'Install the module to start tracking progression.' ?></span></div>
    <?php else: ?>
        <div class="po-table-wrap">
            <table class="po-table po-att-table">
                <thead><tr><th>Candidate</th><th>Programme / Cohort</th><th>Stage</th><th>Milestones</th><th>Next milestone</th><th>Progress</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($rows as $c):
                    $name = trim($c['first_name'] . ' ' . $c['last_name']);
                    $detail = url('programme_officer/progression_candidate.php?id=' . (int) $c['candidate_id'] . '&cohort_id=' . (int) $c['cohort_id']);
                    $barClass = $c['status'] === 'delayed' ? 'non_compliant' : ($c['status'] === 'at_risk' ? 'at_risk' : 'compliant'); ?>
                    <tr>
                        <td><div class="po-person"><div class="po-avatar"><?= e(po_initials((string) $c['first_name'], (string) $c['last_name'])) ?></div><div><strong><?= e($name !== '' ? $name : 'Candidate') ?></strong><span><?= e((string) $c['email']) ?></span></div></div></td>
                        <td><?= e($c['programme_name']) ?><span class="po-table-sub"><?= e($c['cohort_name']) ?></span></td>
                        <td><span class="po-status po-status--<?= e(po_status_class($c['participant_status'])) ?>"><?= e($stages[$c['participant_status']] ?? po_status_label($c['participant_status'])) ?></span></td>
                        <td>
                            <?php if ($c['applicable'] === 0): ?><span class="po-table-sub">None assigned</span>
                            <?php else: ?>
                                <div class="po-att-rate po-att-rate--<?= e($barClass) ?>"><strong><?= (int) $c['progress'] ?>%</strong><div class="po-att-rate__track"><span style="width:<?= (int) $c['progress'] ?>%"></span></div></div>
                                <span class="po-table-sub"><?= (int) $c['achieved'] ?> of <?= (int) $c['applicable'] - (int) $c['waived'] ?> achieved<?= $c['expected'] !== null ? ' · ' . (int) $c['expected'] . '% due by now' : '' ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($c['next']): ?>
                                <strong><?= e($c['next']['title']) ?></strong>
                                <span class="po-table-sub"><?= $c['next']['due_date'] ? 'Due ' . e(po_date($c['next']['due_date'])) : 'No due date' ?><?= $c['next']['overdue'] ? ' · ' . (int) $c['next']['days_late'] . ' day(s) late' : '' ?></span>
                            <?php else: ?><span class="po-table-sub">—</span><?php endif; ?>
                        </td>
                        <td>
                            <span class="po-status po-status--<?= e(po_prog_status_class($c['status'])) ?>"><?= e($statusLabels[$c['status']]) ?></span>
                            <?php if ($c['overdue'] > 0): ?><span class="po-table-sub"><?= (int) $c['overdue'] ?> overdue milestone(s)</span><?php endif; ?>
                        </td>
                        <td class="po-table__action"><a class="po-icon-btn" href="<?= e($detail) ?>" aria-label="View progression for <?= e($name) ?>"><i class="fas fa-arrow-right"></i></a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/_layout_end.php'; ?>
