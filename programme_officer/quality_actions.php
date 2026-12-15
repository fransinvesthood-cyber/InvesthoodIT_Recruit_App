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

$currentPage = 'quality_actions';
$pageTitle = 'Quality Actions';
$flashes = render_flashes();
$errors = [];

$scope = po_scope($conn, 'p', 'c');
$scopeMode = po_scope_mode($scope);
$scopeCondition = po_scope_condition($scope);
$moduleReady = po_qa_tables_exist($conn);
$ready = $moduleReady && $scopeMode !== 'none';

$statuses = po_qa_action_statuses();
$priorities = po_qa_priorities();
$transitions = po_qa_action_transitions();

/* ------------------------------------------------------------ update action */
if ($ready && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $actionId = (int) ($_POST['action_id'] ?? 0);
    $newStatus = (string) ($_POST['status'] ?? '');
    $outcome = trim((string) ($_POST['outcome'] ?? ''));

    if (!validate_csrf()) {
        $errors[] = 'Your session validation failed. Refresh the page and try again.';
    }
    if (!isset($statuses[$newStatus])) {
        $errors[] = 'Choose a valid status.';
    }
    if (mb_strlen($outcome) > 5000) {
        $errors[] = 'The outcome must be 5,000 characters or fewer.';
    }
    if ($newStatus === 'completed' && $outcome === '') {
        $errors[] = 'Record the outcome before completing an action.';
    }
    if ($newStatus === 'cancelled' && $outcome === '') {
        $errors[] = 'Give a reason before cancelling an action.';
    }

    $current = null;
    if (!$errors) {
        $stmt = $conn->prepare("
            SELECT x.id, x.status, x.title FROM programme_qa_actions x
            INNER JOIN programmes p ON p.id = x.programme_id
            LEFT JOIN cohorts c ON c.id = x.cohort_id
            WHERE x.id = ? AND {$scopeCondition} LIMIT 1
        ");
        if ($stmt) {
            $stmt->bind_param('ii', $actionId, $officerId);
            $stmt->execute();
            $current = $stmt->get_result()->fetch_assoc() ?: null;
            $stmt->close();
        }
        if (!$current) {
            $errors[] = 'The action was not found in your programme scope.';
        } elseif ($current['status'] !== $newStatus && !in_array($newStatus, $transitions[$current['status']] ?? [], true)) {
            $errors[] = 'That status change is not allowed from "' . ($statuses[$current['status']] ?? $current['status']) . '".';
        }
    }

    if (!$errors && $current) {
        $completedAt = $newStatus === 'completed' ? date('Y-m-d H:i:s') : null;
        $outcomeValue = $outcome !== '' ? $outcome : null;
        $stmt = $conn->prepare('UPDATE programme_qa_actions SET status = ?, outcome = ?, completed_at = ? WHERE id = ?');
        $ok = false;
        if ($stmt) {
            $stmt->bind_param('sssi', $newStatus, $outcomeValue, $completedAt, $actionId);
            $ok = $stmt->execute();
            $stmt->close();
        }
        if ($ok) {
            po_qa_audit($conn, $officerId, 'qa_action_updated', 'Quality action #' . $actionId . ' set to ' . strtolower($statuses[$newStatus]) . ': ' . $current['title'], $actionId, 'programme_qa_action');
            set_flash('success', 'Action updated', 'The action is now ' . strtolower($statuses[$newStatus]) . '.');
            safe_redirect('programme_officer/quality_actions.php');
        }
        $errors[] = 'The action could not be updated.';
    }
}

/* ------------------------------------------------------------------ filters */
$fStatus = (string) ($_GET['status'] ?? 'active');
$fPriority = (string) ($_GET['priority'] ?? '');
$fMine = !empty($_GET['mine']);
$fOverdue = !empty($_GET['overdue']);
$fCheck = (int) ($_GET['check_id'] ?? 0);
$fProgramme = (int) ($_GET['programme_id'] ?? 0);

$programmes = [];
$rows = [];
$stats = ['open' => 0, 'in_progress' => 0, 'overdue' => 0, 'completed' => 0];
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
        SELECT COALESCE(SUM(x.status = 'open'), 0) AS open_count,
               COALESCE(SUM(x.status = 'in_progress'), 0) AS progress_count,
               COALESCE(SUM(x.status IN ('open','in_progress') AND x.due_date IS NOT NULL AND x.due_date < CURDATE()), 0) AS overdue_count,
               COALESCE(SUM(x.status = 'completed'), 0) AS completed_count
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
        $stats = ['open' => (int) ($r['open_count'] ?? 0), 'in_progress' => (int) ($r['progress_count'] ?? 0), 'overdue' => (int) ($r['overdue_count'] ?? 0), 'completed' => (int) ($r['completed_count'] ?? 0)];
    }

    $where = [$scopeCondition];
    $params = [$officerId];
    $types = 'i';
    if ($fStatus === 'active') {
        $where[] = "x.status IN ('open','in_progress')";
    } elseif (isset($statuses[$fStatus])) {
        $where[] = 'x.status = ?';
        $params[] = $fStatus;
        $types .= 's';
    }
    if (isset($priorities[$fPriority])) {
        $where[] = 'x.priority = ?';
        $params[] = $fPriority;
        $types .= 's';
    }
    if ($fMine) {
        $where[] = 'x.owner_id = ?';
        $params[] = $officerId;
        $types .= 'i';
    }
    if ($fOverdue) {
        $where[] = "x.status IN ('open','in_progress') AND x.due_date IS NOT NULL AND x.due_date < CURDATE()";
    }
    if ($fCheck > 0) {
        $where[] = 'x.check_id = ?';
        $params[] = $fCheck;
        $types .= 'i';
    }
    if ($fProgramme > 0) {
        $where[] = 'x.programme_id = ?';
        $params[] = $fProgramme;
        $types .= 'i';
    }
    $stmt = $conn->prepare("
        SELECT x.*, p.name AS programme_name, c.name AS cohort_name,
               TRIM(CONCAT_WS(' ', u.first_name, u.last_name)) AS owner_name, i.standard_title
        FROM programme_qa_actions x
        INNER JOIN programmes p ON p.id = x.programme_id
        LEFT JOIN cohorts c ON c.id = x.cohort_id
        LEFT JOIN users u ON u.id = x.owner_id
        LEFT JOIN programme_qa_check_items i ON i.id = x.item_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY (x.status IN ('completed','cancelled')) ASC, (x.due_date IS NULL) ASC, x.due_date ASC,
                 FIELD(x.priority, 'critical', 'high', 'medium', 'low'), x.id DESC
        LIMIT 200
    ");
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
}

require __DIR__ . '/_layout_start.php';
?>
<link rel="stylesheet" href="<?= url('programme_officer/quality.css') ?>?v=1">

<div class="po-breadcrumb"><a href="<?= url('programme_officer/quality.php') ?>">Quality Assurance</a><i class="fas fa-chevron-right"></i><span>Corrective actions</span></div>

<div class="po-page-header">
    <div>
        <span class="po-page-header__eyebrow">Assurance &amp; Delivery</span>
        <h2>Corrective actions</h2>
        <p>Track every action raised from quality checks until the gap is closed and the outcome is recorded.</p>
    </div>
</div>

<?php foreach ($errors as $error): ?>
    <div class="po-alert"><i class="fas fa-circle-exclamation"></i><div><?= e($error) ?></div></div>
<?php endforeach; ?>
<?php if (!$moduleReady): ?>
    <div class="po-alert"><i class="fas fa-database"></i><div><strong>Database setup required.</strong><span>Import <code>database/programme_quality_assurance.sql</code>.</span></div></div>
<?php endif; ?>

<section class="po-stats po-stats--4">
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--blue"><i class="fas fa-folder-open"></i></span><strong><?= number_format($stats['open']) ?></strong><span>Open</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--cyan"><i class="fas fa-spinner"></i></span><strong><?= number_format($stats['in_progress']) ?></strong><span>In progress</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--orange"><i class="fas fa-clock"></i></span><strong><?= number_format($stats['overdue']) ?></strong><span>Overdue</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--green"><i class="fas fa-circle-check"></i></span><strong><?= number_format($stats['completed']) ?></strong><span>Completed</span></article>
</section>

<form class="po-filter" method="get">
    <?php if ($fCheck > 0): ?><input type="hidden" name="check_id" value="<?= $fCheck ?>"><?php endif; ?>
    <div class="po-field"><label for="aStatus">Status</label>
        <select id="aStatus" name="status"><option value="active" <?= $fStatus === 'active' ? 'selected' : '' ?>>Open &amp; in progress</option><option value="all" <?= $fStatus === 'all' ? 'selected' : '' ?>>All</option>
            <?php foreach ($statuses as $k => $l): ?><option value="<?= e($k) ?>" <?= $fStatus === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
        </select></div>
    <div class="po-field"><label for="aPriority">Priority</label>
        <select id="aPriority" name="priority"><option value="">All</option>
            <?php foreach ($priorities as $k => $l): ?><option value="<?= e($k) ?>" <?= $fPriority === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
        </select></div>
    <div class="po-field"><label for="aProgramme">Programme</label>
        <select id="aProgramme" name="programme_id"><option value="0">All</option>
            <?php foreach ($programmes as $p): ?><option value="<?= (int) $p['id'] ?>" <?= $fProgramme === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?>
        </select></div>
    <div class="po-field po-issue-checks">
        <label><input type="checkbox" name="mine" value="1" <?= $fMine ? 'checked' : '' ?>> Assigned to me</label>
        <label><input type="checkbox" name="overdue" value="1" <?= $fOverdue ? 'checked' : '' ?>> Overdue</label>
    </div>
    <div class="po-filter__actions">
        <button class="po-btn po-btn--primary" type="submit"><i class="fas fa-filter"></i> Apply</button>
        <a class="po-btn po-btn--secondary" href="<?= url('programme_officer/quality_actions.php') ?>">Reset</a>
    </div>
</form>

<div class="po-card">
    <div class="po-card__header"><div><h3>Actions</h3><p><?= number_format(count($rows)) ?> shown.</p></div></div>
    <?php if (!$rows): ?>
        <div class="po-empty"><div class="po-empty__icon"><i class="fas fa-list-check"></i></div><strong>No corrective actions found</strong><span>Actions are raised from a completed quality check.</span></div>
    <?php else: ?>
        <div class="po-activity-list">
            <?php foreach ($rows as $x):
                $overdue = po_qa_action_overdue($x);
                $next = $transitions[$x['status']] ?? []; ?>
                <article class="po-activity" style="align-items:flex-start;flex-wrap:wrap">
                    <div class="po-activity__icon"><i class="fas fa-screwdriver-wrench"></i></div>
                    <div class="po-activity__body">
                        <div class="po-activity__title">
                            <strong><?= e($x['title']) ?></strong>
                            <span class="po-status po-status--<?= e(po_qa_action_status_class($x['status'])) ?>"><?= e($statuses[$x['status']] ?? $x['status']) ?></span>
                        </div>
                        <p class="po-table-sub"><a href="<?= url('programme_officer/quality_check.php?id=' . (int) $x['check_id'] . '#actions') ?>"><?= e(po_qa_reference((int) $x['check_id'])) ?></a> · <?= e($x['programme_name']) ?> · <?= e($x['cohort_name'] ?: 'Programme-wide') ?><?= !empty($x['standard_title']) ? ' · ' . e($x['standard_title']) : '' ?></p>
                        <?php if (!empty($x['description'])): ?><p><?= nl2br(e($x['description'])) ?></p><?php endif; ?>
                        <?php if (!empty($x['outcome'])): ?><p><strong>Outcome:</strong> <?= nl2br(e($x['outcome'])) ?></p><?php endif; ?>
                        <div class="po-activity__meta">
                            <span><i class="fas fa-flag"></i> <?= e($priorities[$x['priority']] ?? $x['priority']) ?></span>
                            <span><i class="fas fa-user"></i> <?= e($x['owner_name'] ?: 'Unassigned') ?></span>
                            <span><i class="fas fa-calendar"></i> <?= !empty($x['due_date']) ? 'Due ' . e(po_date($x['due_date'])) : 'No due date' ?><?= $overdue ? ' (overdue)' : '' ?></span>
                            <?php if (!empty($x['completed_at'])): ?><span><i class="fas fa-check"></i> Completed <?= e(po_datetime($x['completed_at'])) ?></span><?php endif; ?>
                        </div>
                        <?php if ($next): ?>
                        <form method="post" class="po-qa-inline">
                            <?= csrf_field() ?><input type="hidden" name="action_id" value="<?= (int) $x['id'] ?>">
                            <select name="status" aria-label="New status">
                                <?php foreach ($next as $k): ?><option value="<?= e($k) ?>"><?= e($statuses[$k]) ?></option><?php endforeach; ?>
                            </select>
                            <input name="outcome" maxlength="5000" value="<?= e((string) ($x['outcome'] ?? '')) ?>" placeholder="Outcome (required to complete) or reason (to cancel)" aria-label="Outcome">
                            <button class="po-btn po-btn--secondary po-btn--sm" type="submit">Update</button>
                        </form>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/_layout_end.php'; ?>
