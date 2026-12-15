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

$currentPage = 'quality';
$pageTitle = 'Quality Assurance';
$flashes = render_flashes();
$errors = [];

$scope = po_scope($conn, 'p', 'c');
$scopeMode = po_scope_mode($scope);
$scopeCondition = po_scope_condition($scope);
$moduleReady = po_qa_tables_exist($conn);
$activitiesReady = po_has_column($conn, 'programme_activities', 'scheduled_date');
$ready = $moduleReady && $activitiesReady && $scopeMode !== 'none';

$checkTypes = po_qa_check_types();
$outcomes = po_qa_outcomes();
$gapTypes = po_qa_gap_types();

/* ------------------------------------------------------------------ lookups */
$programmes = [];
$cohorts = [];
$activities = [];
$standardCounts = [];
if ($ready) {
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
    $stmt = $conn->prepare("
        SELECT a.id, a.title, a.programme_id, COALESCE(a.cohort_id, 0) AS cohort_id, a.scheduled_date
        FROM programme_activities a
        INNER JOIN programmes p ON p.id = a.programme_id
        LEFT JOIN cohorts c ON c.id = a.cohort_id
        WHERE {$scopeCondition} AND a.status <> 'cancelled'
          AND a.scheduled_date >= DATE_SUB(CURDATE(), INTERVAL 365 DAY)
        ORDER BY a.scheduled_date DESC LIMIT 300
    ");
    if ($stmt) {
        $stmt->bind_param('i', $officerId);
        $stmt->execute();
        $activities = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
    $r = $conn->query('SELECT programme_id, COUNT(*) AS total FROM programme_qa_standards WHERE is_active = 1 GROUP BY programme_id');
    while ($r && $row = $r->fetch_assoc()) {
        $standardCounts[(int) $row['programme_id']] = (int) $row['total'];
    }
}

/* ------------------------------------------------------------- create check */
$form = [
    'programme_id' => (int) ($_GET['programme_id'] ?? 0), 'cohort_id' => (int) ($_GET['cohort_id'] ?? 0),
    'activity_id' => (int) ($_GET['activity_id'] ?? 0), 'check_type' => 'observation', 'check_date' => date('Y-m-d'),
];
$prefill = false;
if ($ready && $_SERVER['REQUEST_METHOD'] !== 'POST' && $form['activity_id'] > 0) {
    foreach ($activities as $a) {
        if ((int) $a['id'] === $form['activity_id']) {
            $form['programme_id'] = (int) $a['programme_id'];
            $form['cohort_id'] = (int) $a['cohort_id'];
            $prefill = true;
            break;
        }
    }
}

if ($ready && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $form['programme_id'] = (int) ($_POST['programme_id'] ?? 0);
    $form['cohort_id'] = (int) ($_POST['cohort_id'] ?? 0);
    $form['activity_id'] = (int) ($_POST['activity_id'] ?? 0);
    $form['check_type'] = (string) ($_POST['check_type'] ?? '');
    $form['check_date'] = trim((string) ($_POST['check_date'] ?? ''));

    if (!validate_csrf()) {
        $errors[] = 'Your session validation failed. Refresh the page and try again.';
    }
    if (!isset($checkTypes[$form['check_type']])) {
        $errors[] = 'Choose a valid check type.';
    }
    $d = DateTime::createFromFormat('!Y-m-d', $form['check_date']);
    if (!$d || $d->format('Y-m-d') !== $form['check_date']) {
        $errors[] = 'Choose a valid check date.';
    } elseif ($form['check_date'] > date('Y-m-d')) {
        $errors[] = 'A quality check cannot be dated in the future.';
    }
    if ($form['programme_id'] <= 0) {
        $errors[] = 'Select a programme.';
    }
    if ($scopeMode === 'cohort' && $form['cohort_id'] <= 0 && $form['activity_id'] <= 0) {
        $errors[] = 'Select a cohort assigned to your account.';
    }

    if ($form['programme_id'] > 0) {
        $stmt = $conn->prepare("
            SELECT p.id FROM programmes p LEFT JOIN cohorts c ON c.programme_id = p.id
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
            $errors[] = 'You can only check programmes in your permitted scope.';
        }
    }
    if ($form['activity_id'] > 0 && $form['programme_id'] > 0) {
        $stmt = $conn->prepare("
            SELECT a.cohort_id FROM programme_activities a
            INNER JOIN programmes p ON p.id = a.programme_id
            LEFT JOIN cohorts c ON c.id = a.cohort_id
            WHERE a.id = ? AND a.programme_id = ? AND {$scopeCondition} LIMIT 1
        ");
        $found = null;
        if ($stmt) {
            $stmt->bind_param('iii', $form['activity_id'], $form['programme_id'], $officerId);
            $stmt->execute();
            $found = $stmt->get_result()->fetch_assoc();
            $stmt->close();
        }
        if (!$found) {
            $errors[] = 'Select an activity from the chosen programme.';
        } else {
            $actCohort = (int) ($found['cohort_id'] ?? 0);
            if ($form['cohort_id'] > 0 && $actCohort > 0 && $actCohort !== $form['cohort_id']) {
                $errors[] = 'The selected activity belongs to a different cohort.';
            } elseif ($form['cohort_id'] <= 0) {
                $form['cohort_id'] = $actCohort;
            }
        }
    }
    if ($form['cohort_id'] > 0 && $form['programme_id'] > 0) {
        $stmt = $conn->prepare("
            SELECT c.id FROM cohorts c INNER JOIN programmes p ON p.id = c.programme_id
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
            $errors[] = 'Select a cohort in the chosen programme and your permitted scope.';
        }
    }
    if (!$errors && ($standardCounts[$form['programme_id']] ?? 0) === 0) {
        $errors[] = 'This programme has no active quality standards yet. Define them under Quality Standards first.';
    }

    if (!$errors) {
        $cohortValue = $form['cohort_id'] > 0 ? $form['cohort_id'] : null;
        $activityValue = $form['activity_id'] > 0 ? $form['activity_id'] : null;
        $checkId = 0;
        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("
                INSERT INTO programme_qa_checks (programme_id, cohort_id, activity_id, check_type, check_date, conducted_by)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            if (!$stmt) {
                throw new RuntimeException($conn->error);
            }
            $stmt->bind_param('iiissi', $form['programme_id'], $cohortValue, $activityValue, $form['check_type'], $form['check_date'], $officerId);
            if (!$stmt->execute()) {
                $err = $stmt->error;
                $stmt->close();
                throw new RuntimeException($err);
            }
            $checkId = (int) $conn->insert_id;
            $stmt->close();

            $stmt = $conn->prepare("
                INSERT INTO programme_qa_check_items (check_id, standard_id, standard_title, category, is_critical)
                SELECT ?, id, title, category, is_critical
                FROM programme_qa_standards WHERE programme_id = ? AND is_active = 1
                ORDER BY sort_order, id
            ");
            if (!$stmt) {
                throw new RuntimeException($conn->error);
            }
            $stmt->bind_param('ii', $checkId, $form['programme_id']);
            if (!$stmt->execute() || $stmt->affected_rows < 1) {
                $err = $stmt->error ?: 'No standards were copied into the check.';
                $stmt->close();
                throw new RuntimeException($err);
            }
            $stmt->close();
            $conn->commit();
        } catch (Throwable $ex) {
            $conn->rollback();
            error_log('[QA] create check failed: ' . $ex->getMessage());
            $checkId = 0;
            $errors[] = 'The quality check could not be created. Check the database migration and try again.';
        }
        if ($checkId > 0) {
            po_qa_audit($conn, $officerId, 'qa_check_started', 'Started quality check ' . po_qa_reference($checkId), $checkId, 'programme_qa_check');
            safe_redirect('programme_officer/quality_check.php?id=' . $checkId);
        }
    }
}

/* ------------------------------------------------------------------ filters */
$fProgramme = (int) ($_GET['programme_id'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fProgramme = 0;
}
$fDays = (int) ($_GET['days'] ?? 90);
if (!in_array($fDays, [30, 90, 180, 365, 0], true)) {
    $fDays = 90;
}
$fGap = (string) ($_GET['gap'] ?? '');

$delivery = ['activities' => [], 'groups' => [], 'summary' => []];
$qaStats = ['completed' => 0, 'drafts' => 0, 'avg' => null, 'open_actions' => 0, 'overdue_actions' => 0];
$scoreMap = [];
$checks = [];
if ($ready) {
    $delivery = po_qa_delivery($conn, $officerId, $scopeCondition, ['programme_id' => $fProgramme, 'days' => $fDays]);
    $scoreMap = po_qa_scores_by_group($conn, $officerId, $scopeCondition);

    $stmt = $conn->prepare("
        SELECT COALESCE(SUM(q.status = 'completed'), 0) AS completed_count,
               COALESCE(SUM(q.status = 'draft'), 0) AS draft_count,
               AVG(CASE WHEN q.status = 'completed' THEN q.score_pct END) AS avg_score
        FROM programme_qa_checks q
        INNER JOIN programmes p ON p.id = q.programme_id
        LEFT JOIN cohorts c ON c.id = q.cohort_id
        WHERE {$scopeCondition}
    ");
    if ($stmt) {
        $stmt->bind_param('i', $officerId);
        $stmt->execute();
        $r = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();
        $qaStats['completed'] = (int) ($r['completed_count'] ?? 0);
        $qaStats['drafts'] = (int) ($r['draft_count'] ?? 0);
        $qaStats['avg'] = ($r['avg_score'] ?? null) !== null ? (int) round((float) $r['avg_score']) : null;
    }
    $stmt = $conn->prepare("
        SELECT COALESCE(SUM(x.status IN ('open','in_progress')), 0) AS open_count,
               COALESCE(SUM(x.status IN ('open','in_progress') AND x.due_date IS NOT NULL AND x.due_date < CURDATE()), 0) AS overdue_count
        FROM programme_qa_actions x
        INNER JOIN programmes p ON p.id = x.programme_id
        LEFT JOIN cohorts c ON c.id = x.cohort_id
        WHERE {$scopeCondition}
    ");
    if ($stmt) {
        $stmt->bind_param('i', $officerId);
        $stmt->execute();
        $r = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();
        $qaStats['open_actions'] = (int) ($r['open_count'] ?? 0);
        $qaStats['overdue_actions'] = (int) ($r['overdue_count'] ?? 0);
    }

    $where = [$scopeCondition];
    $params = [$officerId];
    $types = 'i';
    if ($fProgramme > 0) {
        $where[] = 'q.programme_id = ?';
        $params[] = $fProgramme;
        $types .= 'i';
    }
    if ($fDays > 0) {
        $where[] = 'q.check_date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)';
        $params[] = $fDays;
        $types .= 'i';
    }
    $stmt = $conn->prepare("
        SELECT q.id, q.check_type, q.check_date, q.status, q.score_pct, q.overall_rating,
               p.name AS programme_name, c.name AS cohort_name, a.title AS activity_title,
               TRIM(CONCAT_WS(' ', u.first_name, u.last_name)) AS conductor_name,
               (SELECT COUNT(*) FROM programme_qa_actions x WHERE x.check_id = q.id AND x.status IN ('open','in_progress')) AS open_actions
        FROM programme_qa_checks q
        INNER JOIN programmes p ON p.id = q.programme_id
        LEFT JOIN cohorts c ON c.id = q.cohort_id
        LEFT JOIN programme_activities a ON a.id = q.activity_id
        LEFT JOIN users u ON u.id = q.conducted_by
        WHERE " . implode(' AND ', $where) . "
        ORDER BY (q.status = 'draft') DESC, q.check_date DESC, q.id DESC
        LIMIT 25
    ");
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $checks = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
}

$sum = $delivery['summary'] ?: ['delivery_rate' => null, 'on_time_rate' => null, 'gap_activities' => 0, 'planned' => 0, 'delivered' => 0, 'unreviewed' => 0, 'overdue' => 0];
$gapRows = array_values(array_filter($delivery['activities'], static function (array $a) use ($fGap): bool {
    if ($fGap === 'any') {
        return !empty($a['gaps']);
    }
    if (isset(po_qa_gap_types()[$fGap])) {
        return in_array($fGap, $a['gaps'], true);
    }
    return (bool) array_diff($a['gaps'], ['unreviewed']);
}));
usort($gapRows, static function (array $x, array $y) use ($gapTypes): int {
    return [$gapTypes[$x['top_gap']][2] ?? 9, $x['scheduled_date']] <=> [$gapTypes[$y['top_gap']][2] ?? 9, $y['scheduled_date']];
});
$gapRows = array_slice($gapRows, 0, 40);
$formOpen = (bool) $errors || $prefill;

require __DIR__ . '/_layout_start.php';
?>
<link rel="stylesheet" href="<?= url('programme_officer/quality.css') ?>?v=1">

<div class="po-page-header">
    <div>
        <span class="po-page-header__eyebrow">Assurance &amp; Delivery</span>
        <h2>Quality Assurance &amp; Delivery Monitoring</h2>
        <p>Compare planned activities with what was actually delivered, run structured quality checks and track corrective actions.</p>
    </div>
    <div class="po-page-header__actions">
        <?php if ($ready): ?><a class="po-btn po-btn--primary" href="#checkForm" data-open-check-form><i class="fas fa-clipboard-check"></i> New quality check</a><?php endif; ?>
        <a class="po-btn po-btn--secondary" href="<?= url('programme_officer/quality_actions.php') ?>"><i class="fas fa-list-check"></i> Corrective actions</a>
        <a class="po-btn po-btn--secondary" href="<?= url('programme_officer/quality_standards.php') ?>"><i class="fas fa-ruler-combined"></i> Standards</a>
    </div>
</div>

<?php foreach ($errors as $error): ?>
    <div class="po-alert"><i class="fas fa-circle-exclamation"></i><div><?= e($error) ?></div></div>
<?php endforeach; ?>
<?php if (!$moduleReady): ?>
    <div class="po-alert"><i class="fas fa-database"></i><div><strong>Database setup required.</strong><span>Import <code>database/programme_quality_assurance.sql</code> before using this module.</span></div></div>
<?php elseif (!$activitiesReady): ?>
    <div class="po-alert"><i class="fas fa-database"></i><div><strong>Activity Schedule is not installed.</strong><span>Delivery monitoring compares against scheduled activities. Import <code>database/programme_activity_scheduling.sql</code> first.</span></div></div>
<?php elseif ($scopeMode === 'none'): ?>
    <div class="po-alert"><i class="fas fa-user-lock"></i><div><strong>Programme Officer assignment scope is unavailable.</strong></div></div>
<?php endif; ?>

<section class="po-stats po-stats--5">
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--blue"><i class="fas fa-truck-fast"></i></span><strong><?= $sum['delivery_rate'] === null ? '—' : (int) $sum['delivery_rate'] . '%' ?></strong><span>Delivered vs planned (<?= (int) $sum['delivered'] ?> of <?= (int) $sum['planned'] ?>)</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--green"><i class="fas fa-stopwatch"></i></span><strong><?= $sum['on_time_rate'] === null ? '—' : (int) $sum['on_time_rate'] . '%' ?></strong><span>Delivered on time</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--orange"><i class="fas fa-triangle-exclamation"></i></span><strong><?= number_format((int) $sum['gap_activities']) ?></strong><span>Activities with delivery gaps</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--purple"><i class="fas fa-clipboard-check"></i></span><strong><?= $qaStats['avg'] === null ? '—' : (int) $qaStats['avg'] . '%' ?></strong><span>Average quality score (<?= (int) $qaStats['completed'] ?> checks)</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--cyan"><i class="fas fa-list-check"></i></span><strong><?= number_format($qaStats['open_actions']) ?></strong><span>Open actions<?= $qaStats['overdue_actions'] > 0 ? ' (' . (int) $qaStats['overdue_actions'] . ' overdue)' : '' ?></span></article>
</section>

<?php if ($ready): ?>
<form class="po-filter" method="get">
    <div class="po-field"><label for="qProgramme">Programme</label>
        <select id="qProgramme" name="programme_id"><option value="0">All</option>
            <?php foreach ($programmes as $p): ?><option value="<?= (int) $p['id'] ?>" <?= $fProgramme === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?>
        </select></div>
    <div class="po-field"><label for="qDays">Period</label>
        <select id="qDays" name="days">
            <?php foreach ([30 => 'Last 30 days', 90 => 'Last 90 days', 180 => 'Last 6 months', 365 => 'Last 12 months', 0 => 'All time'] as $v => $l): ?><option value="<?= $v ?>" <?= $fDays === $v ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
        </select></div>
    <div class="po-field"><label for="qGap">Gap type</label>
        <select id="qGap" name="gap"><option value="">Delivery gaps</option><option value="any" <?= $fGap === 'any' ? 'selected' : '' ?>>Everything incl. no quality check</option>
            <?php foreach ($gapTypes as $k => $g): ?><option value="<?= e($k) ?>" <?= $fGap === $k ? 'selected' : '' ?>><?= e($g[0]) ?></option><?php endforeach; ?>
        </select></div>
    <div class="po-filter__actions">
        <button class="po-btn po-btn--primary" type="submit"><i class="fas fa-filter"></i> Apply</button>
        <a class="po-btn po-btn--secondary" href="<?= url('programme_officer/quality.php') ?>">Reset</a>
    </div>
</form>

<section class="po-card" style="margin-bottom:18px">
    <div class="po-card__header"><div><h3>Planned vs actual delivery</h3><p>Per programme and cohort, lowest delivery rate first. Planned = scheduled up to today (cancelled activities excluded).</p></div></div>
    <?php if (!$delivery['groups']): ?>
        <div class="po-empty"><div class="po-empty__icon"><i class="fas fa-calendar-xmark"></i></div><strong>No scheduled activities</strong><span>Nothing was scheduled in this period. Plan activities in the Activity Schedule.</span></div>
    <?php else: ?>
        <div class="po-table-wrap"><table class="po-table po-att-table">
            <thead><tr><th>Programme / Cohort</th><th>Planned</th><th>Delivered</th><th>Delivery rate</th><th>On time</th><th>Overdue</th><th>Quality score</th></tr></thead>
            <tbody>
            <?php foreach ($delivery['groups'] as $key => $g): $score = $scoreMap[$key] ?? null; ?>
                <tr>
                    <td><strong><?= e($g['programme_name']) ?></strong><span class="po-table-sub"><?= e($g['cohort_name']) ?></span></td>
                    <td><?= (int) $g['planned'] ?><?= $g['cancelled'] > 0 ? '<span class="po-table-sub">' . (int) $g['cancelled'] . ' cancelled</span>' : '' ?></td>
                    <td><?= (int) $g['delivered'] ?></td>
                    <td><?php if ($g['delivery_rate'] === null): ?><span class="po-table-sub">Nothing due yet</span><?php else: ?><div class="po-att-rate po-att-rate--<?= e(po_qa_band((int) $g['delivery_rate'])) ?>"><strong><?= (int) $g['delivery_rate'] ?>%</strong><div class="po-att-rate__track"><span style="width:<?= (int) $g['delivery_rate'] ?>%"></span></div></div><?php endif; ?></td>
                    <td><?= $g['on_time_rate'] === null ? '—' : (int) $g['on_time_rate'] . '%' ?></td>
                    <td><?= $g['overdue'] > 0 ? '<span class="po-status po-status--danger">' . (int) $g['overdue'] . '</span>' : '0' ?></td>
                    <td><?php if ($score): ?><div class="po-att-rate po-att-rate--<?= e(po_qa_band($score['avg'])) ?>"><strong><?= (int) $score['avg'] ?>%</strong><div class="po-att-rate__track"><span style="width:<?= (int) $score['avg'] ?>%"></span></div></div><span class="po-table-sub"><?= (int) $score['n'] ?> check(s)</span><?php else: ?><span class="po-table-sub">No checks yet</span><?php endif; ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</section>

<section class="po-card" style="margin-bottom:18px">
    <div class="po-card__header"><div><h3>Delivery gaps</h3><p><?= number_format(count($gapRows)) ?> activit<?= count($gapRows) === 1 ? 'y' : 'ies' ?> shown, most serious first.</p></div></div>
    <?php if (!$gapRows): ?>
        <div class="po-empty"><div class="po-empty__icon"><i class="fas fa-circle-check"></i></div><strong>No gaps found</strong><span>Delivery matches the plan for the selected filters.</span></div>
    <?php else: ?>
        <div class="po-table-wrap"><table class="po-table po-att-table">
            <thead><tr><th>Activity</th><th>Programme / Cohort</th><th>Scheduled</th><th>Responsible</th><th>Gaps</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($gapRows as $a): ?>
                <tr>
                    <td><strong><?= e($a['title']) ?></strong><span class="po-table-sub"><?= e(po_status_label($a['status'])) ?> · <?= (int) $a['progress'] ?>% progress</span></td>
                    <td><?= e($a['programme_name']) ?><span class="po-table-sub"><?= e($a['cohort_name'] ?: 'Programme-wide') ?></span></td>
                    <td><?= e(po_date($a['scheduled_date'])) ?><?php if (!empty($a['days_late'])): ?><span class="po-table-sub"><?= (int) $a['days_late'] ?> day(s) late</span><?php endif; ?></td>
                    <td><?= e($a['responsible_name'] ?: '—') ?></td>
                    <td><div class="po-qa-gaps"><?php foreach ($a['gaps'] as $gk): ?><span class="po-status po-status--<?= e($gapTypes[$gk][1]) ?>"><?= e($gapTypes[$gk][0]) ?></span><?php endforeach; ?></div></td>
                    <td class="po-table__action">
                        <a class="po-btn po-btn--secondary po-btn--sm" href="<?= url('programme_officer/quality.php?activity_id=' . (int) $a['id'] . '#checkForm') ?>">Quality check</a>
                        <a class="po-icon-btn" title="Open in Activity Schedule" aria-label="Open in Activity Schedule" href="<?= url('programme_officer/activity_schedule.php?edit=' . (int) $a['id']) ?>"><i class="fas fa-pen"></i></a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</section>

<details class="po-card po-issue-form-card" id="checkForm" <?= $formOpen ? 'open' : '' ?>>
    <summary class="po-card__header"><div><h3>Start a quality check</h3><p>The programme's active standards are copied into the check so you can rate each one.</p></div><i class="fas fa-chevron-down"></i></summary>
    <form method="post" class="po-activity-form" action="<?= url('programme_officer/quality.php') ?>">
        <?= csrf_field() ?>
        <div class="po-activity-form__field">
            <label for="cProgramme">Programme</label>
            <select id="cProgramme" name="programme_id" required>
                <option value="">Select a programme</option>
                <?php foreach ($programmes as $p): $n = $standardCounts[(int) $p['id']] ?? 0; ?>
                    <option value="<?= (int) $p['id'] ?>" <?= $form['programme_id'] === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?> (<?= $n ?> standard<?= $n === 1 ? '' : 's' ?>)</option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="po-activity-form__field">
            <label for="cCohort">Cohort <?= $scopeMode === 'cohort' ? '' : '<span>(optional)</span>' ?></label>
            <select id="cCohort" name="cohort_id" <?= $scopeMode === 'cohort' ? 'required' : '' ?>>
                <?php if ($scopeMode === 'cohort'): ?><option value="">Select a cohort</option><?php else: ?><option value="0">Programme-wide</option><?php endif; ?>
                <?php foreach ($cohorts as $c): ?><option value="<?= (int) $c['id'] ?>" data-programme="<?= (int) $c['programme_id'] ?>" <?= $form['cohort_id'] === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="po-activity-form__field po-activity-form__field--wide">
            <label for="cActivity">Activity being checked <span>(optional)</span></label>
            <select id="cActivity" name="activity_id">
                <option value="0">Not linked to a single activity</option>
                <?php foreach ($activities as $a): ?><option value="<?= (int) $a['id'] ?>" data-programme="<?= (int) $a['programme_id'] ?>" data-cohort="<?= (int) $a['cohort_id'] ?>" <?= $form['activity_id'] === (int) $a['id'] ? 'selected' : '' ?>><?= e($a['title'] . ' — ' . po_date($a['scheduled_date'])) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="po-activity-form__field">
            <label for="cType">Check type</label>
            <select id="cType" name="check_type"><?php foreach ($checkTypes as $k => $l): ?><option value="<?= e($k) ?>" <?= $form['check_type'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
        </div>
        <div class="po-activity-form__field">
            <label for="cDate">Check date</label>
            <input id="cDate" type="date" name="check_date" max="<?= e(date('Y-m-d')) ?>" required value="<?= e($form['check_date']) ?>">
        </div>
        <div class="po-activity-form__actions po-activity-form__field--wide">
            <button class="po-btn po-btn--primary" type="submit"><i class="fas fa-clipboard-check"></i> Start check</button>
        </div>
    </form>
</details>

<div class="po-card" style="margin-top:18px">
    <div class="po-card__header"><div><h3>Quality checks</h3><p>Drafts first, then newest. Open a check to rate standards, finish it or manage its corrective actions.</p></div></div>
    <?php if (!$checks): ?>
        <div class="po-empty"><div class="po-empty__icon"><i class="fas fa-clipboard-list"></i></div><strong>No quality checks yet</strong><span>Start a check to assess delivery against your standards.</span></div>
    <?php else: ?>
        <div class="po-table-wrap"><table class="po-table po-att-table">
            <thead><tr><th>Check</th><th>Programme / Cohort</th><th>Date</th><th>Score</th><th>Outcome</th><th>Open actions</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($checks as $q): ?>
                <tr>
                    <td><strong><a href="<?= url('programme_officer/quality_check.php?id=' . (int) $q['id']) ?>"><?= e(po_qa_reference((int) $q['id'])) ?> · <?= e($checkTypes[$q['check_type']] ?? $q['check_type']) ?></a></strong><span class="po-table-sub"><?= e($q['activity_title'] ?: 'Programme-level') ?> · <?= e($q['conductor_name'] ?: '—') ?></span></td>
                    <td><?= e($q['programme_name']) ?><span class="po-table-sub"><?= e($q['cohort_name'] ?: 'Programme-wide') ?></span></td>
                    <td><?= e(po_date($q['check_date'])) ?></td>
                    <td><?php if ($q['score_pct'] !== null): ?><div class="po-att-rate po-att-rate--<?= e(po_qa_band((int) $q['score_pct'])) ?>"><strong><?= (int) $q['score_pct'] ?>%</strong><div class="po-att-rate__track"><span style="width:<?= (int) $q['score_pct'] ?>%"></span></div></div><?php else: ?>—<?php endif; ?></td>
                    <td><?php if ($q['status'] === 'draft'): ?><span class="po-status po-status--warning">Draft</span><?php else: ?><span class="po-status po-status--<?= e(po_qa_outcome_class($q['overall_rating'])) ?>"><?= e($outcomes[$q['overall_rating']] ?? '—') ?></span><?php endif; ?></td>
                    <td><?= (int) $q['open_actions'] > 0 ? '<span class="po-status po-status--info">' . (int) $q['open_actions'] . ' open</span>' : '—' ?></td>
                    <td class="po-table__action"><a class="po-icon-btn" href="<?= url('programme_officer/quality_check.php?id=' . (int) $q['id']) ?>" aria-label="Open check"><i class="fas fa-arrow-right"></i></a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</div>

<script>
(function () {
    var prog = document.getElementById('cProgramme');
    var coh = document.getElementById('cCohort');
    var act = document.getElementById('cActivity');
    var details = document.getElementById('checkForm');
    var trigger = document.querySelector('[data-open-check-form]');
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
        var any = (c === '' || c === '0');
        apply(act, function (o) { return p !== '' && o.dataset.programme === p && (any || o.dataset.cohort === '0' || o.dataset.cohort === c); });
    }
    prog.addEventListener('change', run);
    if (coh) coh.addEventListener('change', run);
    run();
})();
</script>
<?php endif; ?>
<?php require __DIR__ . '/_layout_end.php'; ?>
