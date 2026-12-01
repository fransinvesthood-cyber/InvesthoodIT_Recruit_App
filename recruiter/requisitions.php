<?php

require_once __DIR__ . '/../includes/bootstrap.php';

require_role('recruiter');

$user        = current_user();
$flashes     = render_flashes();
$currentPage = 'requisitions';
$pageTitle   = 'Recruitment Requisitions';

require_once __DIR__ . '/_helpers.php';
require_once __DIR__ . '/_vacancy_helpers.php';
require_once __DIR__ . '/_requisition_helpers.php';

$conn = Database::getConnection();

$userId = (int)($user['id'] ?? $user['user_id'] ?? 0);
if ($userId <= 0) {
    http_response_code(403);
    exit('Invalid Recruiter account.');
}

$schemaError = null;
$schemaReady = rq_ensure_tables($conn, $schemaError);
$self        = url('recruiter/requisitions.php');

/* ------------------------------------------------------------------
 | Filters
 * ----------------------------------------------------------------*/
$scope = (string)($_GET['scope'] ?? 'mine');
if (!in_array($scope, ['mine', 'involved', 'all'], true)) $scope = 'mine';

$statusFilter = (string)($_GET['status'] ?? 'all');
if ($statusFilter !== 'all' && $statusFilter !== 'in_review' && !isset(RQ_STATUSES[$statusFilter])) $statusFilter = 'all';

$q = trim((string)($_GET['q'] ?? ''));

$rows  = [];
$stats = ['draft' => 0, 'in_review' => 0, 'changes_requested' => 0, 'approved' => 0, 'activated' => 0];

if ($schemaReady) {

    $where  = ['1=1'];
    $types  = '';
    $params = [];

    if ($scope === 'mine') {
        $where[] = 'r.requested_by = ?';
        $types .= 'i'; $params[] = $userId;
    } elseif ($scope === 'involved') {
        $where[] = '(r.hiring_manager_id = ? OR EXISTS (SELECT 1 FROM requisition_approvals x WHERE x.requisition_id = r.id AND x.approver_id = ?))';
        $types .= 'ii'; $params[] = $userId; $params[] = $userId;
    }

    $sql = "SELECT r.id, r.reference, r.title, r.department, r.positions, r.priority, r.reason, r.status,
                   r.target_close_date, r.submitted_at, r.updated_at, r.opportunity_id, r.requested_by,
                   NULLIF(TRIM(CONCAT_WS(' ', ru.first_name, ru.last_name)), '') AS requester_name,
                   (SELECT NULLIF(TRIM(CONCAT_WS(' ', u.first_name, u.last_name)), '')
                      FROM requisition_approvals a LEFT JOIN users u ON u.id = a.approver_id
                     WHERE a.requisition_id = r.id AND a.round = r.round AND a.status = 'pending' LIMIT 1) AS waiting_on,
                   (SELECT a.pending_since FROM requisition_approvals a
                     WHERE a.requisition_id = r.id AND a.round = r.round AND a.status = 'pending' LIMIT 1) AS waiting_since
            FROM vacancy_requisitions r
            LEFT JOIN users ru ON ru.id = r.requested_by
            WHERE " . implode(' AND ', $where) . '
            ORDER BY r.id DESC LIMIT 500';

    $stmt = $conn->prepare($sql);
    if ($stmt) {
        if ($types !== '') $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $s = (string)$r['status'];
            if ($s === 'draft') $stats['draft']++;
            elseif (in_array($s, RQ_IN_REVIEW, true)) $stats['in_review']++;
            elseif (isset($stats[$s])) $stats[$s]++;

            if ($statusFilter === 'in_review' && !in_array($s, RQ_IN_REVIEW, true)) continue;
            if ($statusFilter !== 'all' && $statusFilter !== 'in_review' && $s !== $statusFilter) continue;
            if ($q !== '') {
                $hay = strtolower(implode(' ', [(string)$r['reference'], (string)$r['title'], (string)$r['department'], (string)$r['requester_name']]));
                if (!str_contains($hay, strtolower($q))) continue;
            }
            $rows[] = $r;
        }
        $stmt->close();
    }
}

$pendingForMe = $schemaReady ? rq_pending_count($conn, $userId) : 0;

require __DIR__ . '/_layout_start.php';
rq_styles();
?>

<section class="rc-hero">
    <div>
        <span class="rc-eyebrow"><i class="fas fa-file-circle-check"></i> Requisitions &amp; approvals</span>
        <h2>Recruitment Requisitions &amp; Vacancy Approval</h2>
        <p>
            Raise a recruitment request, send it through the hiring manager and authorised approvers,
            and activate the vacancy only once it is approved.
        </p>
    </div>
    <div class="rq-actions">
        <?php if ($pendingForMe > 0): ?>
            <a class="rc-btn rc-btn--secondary" href="<?= e(url('recruiter/requisition_approvals.php')) ?>">
                <i class="fas fa-inbox"></i> <?= $pendingForMe ?> awaiting my decision
            </a>
        <?php endif; ?>
        <?php if ($schemaReady): ?>
            <a class="rc-btn rc-btn--primary" href="<?= e(url('recruiter/requisition_form.php')) ?>"><i class="fas fa-plus"></i> New requisition</a>
        <?php endif; ?>
    </div>
</section>

<?php if (!$schemaReady): ?>

    <div class="rc-empty">
        <i class="fas fa-triangle-exclamation"></i>
        <strong>The requisition tables could not be created</strong>
        <span><?= e((string)$schemaError) ?></span>
    </div>

<?php else: ?>

<section class="rq-stats" aria-label="Requisition summary">
    <a class="rq-stat" href="<?= e($self . '?scope=' . $scope . '&status=draft') ?>"><strong><?= $stats['draft'] ?></strong><span>Drafts</span></a>
    <a class="rq-stat" href="<?= e($self . '?scope=' . $scope . '&status=in_review') ?>"><strong><?= $stats['in_review'] ?></strong><span>In approval</span></a>
    <a class="rq-stat" href="<?= e($self . '?scope=' . $scope . '&status=changes_requested') ?>"><strong><?= $stats['changes_requested'] ?></strong><span>Changes requested</span></a>
    <a class="rq-stat" href="<?= e($self . '?scope=' . $scope . '&status=approved') ?>"><strong><?= $stats['approved'] ?></strong><span>Approved, not yet activated</span></a>
    <a class="rq-stat" href="<?= e($self . '?scope=' . $scope . '&status=activated') ?>"><strong><?= $stats['activated'] ?></strong><span>Vacancies activated</span></a>
</section>

<section class="rc-card rc-space">
    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">Requisitions</span>
            <h3>Track authorisation</h3>
            <p>See where each request sits in the approval chain and who is holding it up.</p>
        </div>
    </div>
    <div class="rc-card__body">

        <form class="rq-toolbar" method="get" action="<?= e($self) ?>">
            <label>Search
                <input class="rq-input" type="search" name="q" value="<?= e($q) ?>" placeholder="Reference, title, department">
            </label>
            <label>Show
                <select class="rq-select" name="scope">
                    <option value="mine" <?= $scope === 'mine' ? 'selected' : '' ?>>Requested by me</option>
                    <option value="involved" <?= $scope === 'involved' ? 'selected' : '' ?>>Where I am an approver</option>
                    <option value="all" <?= $scope === 'all' ? 'selected' : '' ?>>All requisitions</option>
                </select>
            </label>
            <label>Status
                <select class="rq-select" name="status">
                    <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All statuses</option>
                    <option value="in_review" <?= $statusFilter === 'in_review' ? 'selected' : '' ?>>In approval (any step)</option>
                    <?php foreach (RQ_STATUSES as $k => $label): if (in_array($k, RQ_IN_REVIEW, true)) continue; ?>
                        <option value="<?= e($k) ?>" <?= $statusFilter === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button class="rc-btn rc-btn--secondary" type="submit"><i class="fas fa-filter"></i> Apply</button>
            <a class="rc-btn rc-btn--secondary" href="<?= e($self) ?>">Reset</a>
        </form>

        <?php if (!$rows): ?>
            <div class="rc-empty">
                <i class="fas fa-file-circle-check"></i>
                <strong>No requisitions found</strong>
                <span><?= ($q !== '' || $statusFilter !== 'all' || $scope !== 'mine') ? 'Nothing matches the current filter.' : 'Create your first requisition to start the approval process.' ?></span>
            </div>
        <?php else: ?>
            <div class="rc-table-wrap">
                <table class="rc-table">
                    <thead>
                        <tr>
                            <th>Requisition</th>
                            <th>Status</th>
                            <th>Waiting on</th>
                            <th>Positions</th>
                            <th>Target closing</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $r):
                        $s    = (string)$r['status'];
                        $days = in_array($s, RQ_IN_REVIEW, true) ? rq_wait_days($r['waiting_since']) : null;
                        $stale = $days !== null && $days >= RQ_STALE_DAYS;
                    ?>
                        <tr>
                            <td class="rq-cell">
                                <strong><?= e((string)$r['title']) ?></strong>
                                <small><?= e((string)($r['reference'] ?: ('#' . $r['id']))) ?><?= $r['department'] !== '' ? ' · ' . e((string)$r['department']) : '' ?></small>
                                <small>By <?= e((string)($r['requester_name'] ?? 'Unknown')) ?> · <?= rq_priority_badge((string)$r['priority']) ?></small>
                            </td>
                            <td class="rq-cell">
                                <span class="rc-status <?= e(rq_status_class($s)) ?>"><?= e(rq_label($s)) ?></span>
                                <?php if ($r['submitted_at']): ?><small>Submitted <?= e(rc_date((string)$r['submitted_at'], '')) ?></small><?php endif; ?>
                            </td>
                            <td class="rq-cell">
                                <?php if (in_array($s, RQ_IN_REVIEW, true) && $r['waiting_on']): ?>
                                    <?= e((string)$r['waiting_on']) ?>
                                    <small class="<?= $stale ? 'rq-warn' : '' ?>"><?= $stale ? '<i class="fas fa-clock"></i> ' : '' ?><?= (int)$days ?> day<?= (int)$days === 1 ? '' : 's' ?> waiting</small>
                                <?php elseif ($s === 'changes_requested'): ?>
                                    <span class="rq-warn">Requester</span><small>Revise and resubmit</small>
                                <?php elseif ($s === 'approved'): ?>
                                    <span class="rq-warn">Requester</span><small>Ready to activate</small>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td><?= $r['positions'] !== null ? number_format((int)$r['positions']) : '—' ?></td>
                            <td><?= e(rc_date((string)($r['target_close_date'] ?? ''), 'Not set')) ?></td>
                            <td>
                                <a class="rc-btn rc-btn--primary rc-btn--small" href="<?= e(url('recruiter/requisition_view.php?id=' . (int)$r['id'])) ?>">
                                    <i class="fas fa-eye"></i> Open
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <p class="rq-note" style="margin-top:14px;font-size:12px;opacity:.65">
            A requisition moves through the hiring manager and then each authorised approver in order. Approvals waiting
            <?= (int)RQ_STALE_DAYS ?> or more days are flagged. A vacancy is created only when an approved requisition is activated.
        </p>
    </div>
</section>

<?php endif; ?>

<?php require __DIR__ . '/_layout_end.php'; ?>
