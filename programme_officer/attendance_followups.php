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
$pageTitle = 'Attendance Follow-ups';
$flashes = render_flashes();
$errors = [];

$scope = po_scope($conn, 'p', 'c');
$scopeMode = po_scope_mode($scope);
$scopeCondition = po_scope_condition($scope);
$moduleReady = po_att_tables_exist($conn);
$ready = $moduleReady && $scopeMode !== 'none';

$types = po_att_followup_types();
$statuses = po_att_followup_statuses();

/* ---------------------------------------------------------- update follow-up */
if ($ready && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $fid = (int) ($_POST['followup_id'] ?? 0);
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
        $errors[] = 'Record the outcome before completing a follow-up.';
    }
    if (!$errors) {
        $completedAt = $newStatus === 'completed' ? date('Y-m-d H:i:s') : null;
        $outcomeValue = $outcome !== '' ? $outcome : null;
        $stmt = $conn->prepare("
            UPDATE programme_attendance_followups f
            INNER JOIN programmes p ON p.id = f.programme_id
            LEFT JOIN cohorts c ON c.id = f.cohort_id
            SET f.status = ?, f.outcome = ?, f.completed_at = ?
            WHERE f.id = ? AND {$scopeCondition}
        ");
        $ok = false;
        $matched = false;
        $check = $conn->prepare("
            SELECT f.id FROM programme_attendance_followups f
            INNER JOIN programmes p ON p.id = f.programme_id
            LEFT JOIN cohorts c ON c.id = f.cohort_id
            WHERE f.id = ? AND {$scopeCondition} LIMIT 1
        ");
        if ($check) {
            $check->bind_param('ii', $fid, $officerId);
            $check->execute();
            $matched = (bool) $check->get_result()->fetch_assoc();
            $check->close();
        }
        if ($stmt && $matched) {
            $stmt->bind_param('sssii', $newStatus, $outcomeValue, $completedAt, $fid, $officerId);
            $ok = $stmt->execute();
            $stmt->close();
        }
        if ($ok && $matched) {
            po_att_audit($conn, $officerId, 'attendance_followup_updated', 'Follow-up #' . $fid . ' set to ' . strtolower($statuses[$newStatus]), $fid, 'attendance_followup');
            set_flash('success', 'Follow-up updated', 'The follow-up is now ' . strtolower($statuses[$newStatus]) . '.');
            safe_redirect('programme_officer/attendance_followups.php');
        }
        $errors[] = 'The follow-up could not be updated.';
    }
}

/* ------------------------------------------------------------------ filters */
$fStatus = (string) ($_GET['status'] ?? 'active');
$fType = (string) ($_GET['type'] ?? '');
$fMine = !empty($_GET['mine']);
$fOverdue = !empty($_GET['overdue']);

$rows = [];
$stats = ['open' => 0, 'in_progress' => 0, 'overdue' => 0, 'completed' => 0];
if ($ready) {
    $stmt = $conn->prepare("
        SELECT COALESCE(SUM(f.status = 'open'), 0) AS open_count,
               COALESCE(SUM(f.status = 'in_progress'), 0) AS progress_count,
               COALESCE(SUM(f.status IN ('open','in_progress') AND f.due_date IS NOT NULL AND f.due_date < CURDATE()), 0) AS overdue_count,
               COALESCE(SUM(f.status = 'completed'), 0) AS completed_count
        FROM programme_attendance_followups f
        INNER JOIN programmes p ON p.id = f.programme_id
        LEFT JOIN cohorts c ON c.id = f.cohort_id
        WHERE {$scopeCondition}
    ");
    if ($stmt) {
        $stmt->bind_param('i', $officerId);
        $stmt->execute();
        $r = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();
        $stats = [
            'open' => (int) ($r['open_count'] ?? 0), 'in_progress' => (int) ($r['progress_count'] ?? 0),
            'overdue' => (int) ($r['overdue_count'] ?? 0), 'completed' => (int) ($r['completed_count'] ?? 0),
        ];
    }

    $where = [$scopeCondition];
    $params = [$officerId];
    $bind = 'i';
    if ($fStatus === 'active') {
        $where[] = "f.status IN ('open','in_progress')";
    } elseif (isset($statuses[$fStatus])) {
        $where[] = 'f.status = ?';
        $params[] = $fStatus;
        $bind .= 's';
    }
    if (isset($types[$fType])) {
        $where[] = 'f.action_type = ?';
        $params[] = $fType;
        $bind .= 's';
    }
    if ($fMine) {
        $where[] = 'f.assigned_to = ?';
        $params[] = $officerId;
        $bind .= 'i';
    }
    if ($fOverdue) {
        $where[] = "f.status IN ('open','in_progress') AND f.due_date IS NOT NULL AND f.due_date < CURDATE()";
    }
    $stmt = $conn->prepare("
        SELECT f.*, TRIM(CONCAT_WS(' ', u.first_name, u.last_name)) AS candidate_name,
               p.name AS programme_name, c.name AS cohort_name,
               TRIM(CONCAT_WS(' ', au.first_name, au.last_name)) AS assignee_name
        FROM programme_attendance_followups f
        INNER JOIN programmes p ON p.id = f.programme_id
        LEFT JOIN cohorts c ON c.id = f.cohort_id
        INNER JOIN users u ON u.id = f.candidate_id
        LEFT JOIN users au ON au.id = f.assigned_to
        WHERE " . implode(' AND ', $where) . "
        ORDER BY (f.status IN ('completed','cancelled')) ASC, (f.due_date IS NULL) ASC, f.due_date ASC, f.id DESC
        LIMIT 200
    ");
    if ($stmt) {
        $stmt->bind_param($bind, ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
}

require __DIR__ . '/_layout_start.php';
?>
<link rel="stylesheet" href="<?= url('programme_officer/attendance.css') ?>?v=1">

<div class="po-breadcrumb"><a href="<?= url('programme_officer/attendance.php') ?>">Attendance &amp; Participation</a><i class="fas fa-chevron-right"></i><span>Follow-ups</span></div>

<div class="po-page-header">
    <div>
        <span class="po-page-header__eyebrow">Participation &amp; Compliance</span>
        <h2>Follow-up actions</h2>
        <p>Track every action taken to address attendance and participation concerns, and record the outcome.</p>
    </div>
</div>

<?php foreach ($errors as $error): ?>
    <div class="po-alert"><i class="fas fa-circle-exclamation"></i><div><?= e($error) ?></div></div>
<?php endforeach; ?>
<?php if (!$moduleReady): ?>
    <div class="po-alert"><i class="fas fa-database"></i><div><strong>Database setup required.</strong><span>Import <code>database/programme_attendance.sql</code>.</span></div></div>
<?php endif; ?>

<section class="po-stats po-stats--4">
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--blue"><i class="fas fa-folder-open"></i></span><strong><?= number_format($stats['open']) ?></strong><span>Open</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--cyan"><i class="fas fa-spinner"></i></span><strong><?= number_format($stats['in_progress']) ?></strong><span>In progress</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--orange"><i class="fas fa-clock"></i></span><strong><?= number_format($stats['overdue']) ?></strong><span>Overdue</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--green"><i class="fas fa-circle-check"></i></span><strong><?= number_format($stats['completed']) ?></strong><span>Completed</span></article>
</section>

<form class="po-filter" method="get">
    <div class="po-field"><label for="fuStatus">Status</label>
        <select id="fuStatus" name="status"><option value="active" <?= $fStatus === 'active' ? 'selected' : '' ?>>Open &amp; in progress</option><option value="all" <?= $fStatus === 'all' ? 'selected' : '' ?>>All</option>
            <?php foreach ($statuses as $k => $l): ?><option value="<?= e($k) ?>" <?= $fStatus === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
        </select></div>
    <div class="po-field"><label for="fuType">Action</label>
        <select id="fuType" name="type"><option value="">All</option>
            <?php foreach ($types as $k => $l): ?><option value="<?= e($k) ?>" <?= $fType === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
        </select></div>
    <div class="po-field po-issue-checks">
        <label><input type="checkbox" name="mine" value="1" <?= $fMine ? 'checked' : '' ?>> Assigned to me</label>
        <label><input type="checkbox" name="overdue" value="1" <?= $fOverdue ? 'checked' : '' ?>> Overdue</label>
    </div>
    <div class="po-filter__actions">
        <button class="po-btn po-btn--primary" type="submit"><i class="fas fa-filter"></i> Apply</button>
        <a class="po-btn po-btn--secondary" href="<?= url('programme_officer/attendance_followups.php') ?>">Reset</a>
    </div>
</form>

<div class="po-card">
    <div class="po-card__header"><div><h3>Follow-ups</h3><p><?= number_format(count($rows)) ?> shown.</p></div></div>
    <?php if (!$rows): ?>
        <div class="po-empty"><div class="po-empty__icon"><i class="fas fa-phone"></i></div><strong>No follow-ups found</strong><span>Start one from a candidate's attendance page.</span></div>
    <?php else: ?>
        <div class="po-activity-list">
            <?php foreach ($rows as $f):
                $overdue = in_array($f['status'], ['open', 'in_progress'], true) && !empty($f['due_date']) && $f['due_date'] < date('Y-m-d');
                $cls = match ($f['status']) { 'completed' => 'active', 'cancelled' => 'neutral', 'in_progress' => 'info', default => 'warning' };
                $detail = url('programme_officer/attendance_candidate.php?id=' . (int) $f['candidate_id'] . '&cohort_id=' . (int) $f['cohort_id']); ?>
                <article class="po-activity" style="align-items:flex-start;flex-wrap:wrap">
                    <div class="po-activity__icon"><i class="fas fa-phone-volume"></i></div>
                    <div class="po-activity__body">
                        <div class="po-activity__title">
                            <strong><a href="<?= e($detail) ?>"><?= e($f['candidate_name']) ?></a> · <?= e($types[$f['action_type']] ?? 'Follow-up') ?></strong>
                            <span class="po-status po-status--<?= e($cls) ?>"><?= e($statuses[$f['status']] ?? $f['status']) ?></span>
                        </div>
                        <p class="po-table-sub"><?= e($f['programme_name']) ?> · <?= e($f['cohort_name'] ?: '—') ?></p>
                        <p><?= nl2br(e($f['notes'])) ?></p>
                        <?php if (!empty($f['trigger_reason'])): ?><p class="po-table-sub">Trigger: <?= e($f['trigger_reason']) ?></p><?php endif; ?>
                        <div class="po-activity__meta">
                            <span><i class="fas fa-user"></i> <?= e($f['assignee_name'] ?: 'Unassigned') ?></span>
                            <span><i class="fas fa-calendar"></i> <?= !empty($f['due_date']) ? 'Due ' . e(po_date($f['due_date'])) : 'No due date' ?><?= $overdue ? ' (overdue)' : '' ?></span>
                            <?php if (!empty($f['completed_at'])): ?><span><i class="fas fa-check"></i> Completed <?= e(po_datetime($f['completed_at'])) ?></span><?php endif; ?>
                        </div>
                        <form method="post" class="po-att-inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="followup_id" value="<?= (int) $f['id'] ?>">
                            <select name="status" aria-label="Follow-up status">
                                <?php foreach ($statuses as $k => $l): ?><option value="<?= e($k) ?>" <?= $f['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                            </select>
                            <input name="outcome" maxlength="5000" value="<?= e((string) ($f['outcome'] ?? '')) ?>" placeholder="Outcome (required to complete)" aria-label="Outcome">
                            <button class="po-btn po-btn--secondary po-btn--sm" type="submit">Update</button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/_layout_end.php'; ?>
