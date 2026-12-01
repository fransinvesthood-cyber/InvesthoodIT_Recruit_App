<?php

require_once __DIR__ . '/../includes/bootstrap.php';

require_role('recruiter');

$user        = current_user();
$flashes     = render_flashes();
$currentPage = 'requisition_approvals';
$pageTitle   = 'My Requisition Approvals';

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
$self        = url('recruiter/requisition_approvals.php');

/* ------------------------------------------------------------------
 | POST: record a decision (post -> redirect -> get)
 * ----------------------------------------------------------------*/
if ($schemaReady && $_SERVER['REQUEST_METHOD'] === 'POST') {

    rc_verify_csrf();

    $decision = (string)($_POST['decision'] ?? '');
    [$ok, $msg, $reqId] = rq_decide($conn, (int)($_POST['approval_id'] ?? 0), $userId, $decision, (string)($_POST['comment'] ?? ''));

    if ($ok) {
        rc_activity($conn, $userId, 'requisition_' . $decision, 'Decision on requisition #' . $reqId . ': ' . $decision, 'vacancy_requisition', $reqId);
    }
    rc_flash($ok ? 'success' : 'danger', $msg);
    header('Location: ' . $self);
    exit;
}

$queue  = [];
$recent = [];

if ($schemaReady) {
    $stmt = $conn->prepare(
        "SELECT a.id AS approval_id, a.stage, a.step_no, a.pending_since,
                r.id, r.reference, r.title, r.department, r.positions, r.priority, r.reason, r.justification,
                r.target_close_date, r.budget_note, r.submitted_at,
                NULLIF(TRIM(CONCAT_WS(' ', ru.first_name, ru.last_name)), '') AS requester_name,
                (SELECT COUNT(*) FROM requisition_approvals x WHERE x.requisition_id = r.id AND x.round = r.round) AS total_steps
         FROM requisition_approvals a
         INNER JOIN vacancy_requisitions r ON r.id = a.requisition_id AND r.round = a.round
         LEFT JOIN users ru ON ru.id = r.requested_by
         WHERE a.approver_id = ? AND a.status = 'pending' AND r.status IN ('pending_manager','pending_approval')
         ORDER BY FIELD(r.priority,'urgent','high','normal','low'), a.pending_since ASC"
    );
    if ($stmt) {
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) $queue[] = $r;
        $stmt->close();
    }

    $stmt = $conn->prepare(
        "SELECT a.status, a.decided_at, a.comment, r.id, r.reference, r.title, r.status AS req_status
         FROM requisition_approvals a INNER JOIN vacancy_requisitions r ON r.id = a.requisition_id
         WHERE a.approver_id = ? AND a.status IN ('approved','rejected','changes_requested')
         ORDER BY a.decided_at DESC LIMIT 15"
    );
    if ($stmt) {
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) $recent[] = $r;
        $stmt->close();
    }
}

$csrf = rc_csrf();
$decisionText = ['approved' => 'Approved', 'rejected' => 'Rejected', 'changes_requested' => 'Asked for changes'];

require __DIR__ . '/_layout_start.php';
rq_styles();
?>

<section class="rc-hero">
    <div>
        <span class="rc-eyebrow"><i class="fas fa-inbox"></i> Approvals</span>
        <h2>My Requisition Approvals</h2>
        <p>Requisitions waiting for your review as hiring manager or authorised approver, most urgent first.</p>
    </div>
    <a class="rc-btn rc-btn--secondary" href="<?= e(url('recruiter/requisitions.php')) ?>"><i class="fas fa-arrow-left"></i> All requisitions</a>
</section>

<?php if (!$schemaReady): ?>

    <div class="rc-empty"><i class="fas fa-triangle-exclamation"></i><strong>The requisition tables could not be created</strong><span><?= e((string)$schemaError) ?></span></div>

<?php else: ?>

<section class="rc-card rc-space">
    <div class="rc-card__header"><div><span class="rc-eyebrow">Waiting for you</span><h3><?= count($queue) ?> pending decision<?= count($queue) === 1 ? '' : 's' ?></h3></div></div>
    <div class="rc-card__body">
        <?php if (!$queue): ?>
            <div class="rc-empty"><i class="fas fa-circle-check"></i><strong>You're all caught up</strong><span>Nothing is waiting for your decision.</span></div>
        <?php else: ?>
            <div class="rq-queue">
            <?php foreach ($queue as $r):
                $days  = rq_wait_days($r['pending_since']);
                $stale = $days !== null && $days >= RQ_STALE_DAYS;
            ?>
                <article class="rq-queue__item">
                    <div>
                        <strong style="font-size:16px"><?= e((string)$r['title']) ?></strong>
                        <div class="rq-queue__meta">
                            <span><?= e((string)($r['reference'] ?: ('#' . $r['id']))) ?></span>
                            <span><?= rq_priority_badge((string)$r['priority']) ?></span>
                            <span><?= e(RQ_STAGES[$r['stage']] ?? '') ?> (step <?= (int)$r['step_no'] ?> of <?= (int)$r['total_steps'] ?>)</span>
                            <span class="<?= $stale ? 'rq-warn' : '' ?>"><?= $stale ? '<i class="fas fa-clock"></i> ' : '' ?>Waiting <?= (int)$days ?> day<?= (int)$days === 1 ? '' : 's' ?></span>
                        </div>
                        <div class="rq-queue__meta">
                            <span>By <?= e((string)($r['requester_name'] ?? 'Unknown')) ?></span>
                            <span><?= $r['positions'] !== null ? (int)$r['positions'] . ' position' . ((int)$r['positions'] === 1 ? '' : 's') : 'Positions not set' ?></span>
                            <?php if ($r['department'] !== ''): ?><span><?= e((string)$r['department']) ?></span><?php endif; ?>
                            <span>Closing <?= e(rc_date((string)($r['target_close_date'] ?? ''), 'not set')) ?></span>
                            <?php if ($r['budget_note'] !== ''): ?><span><?= e((string)$r['budget_note']) ?></span><?php endif; ?>
                        </div>
                        <?php if (trim((string)$r['justification']) !== ''): ?>
                            <div class="rq-quote"><?= e(mb_strimwidth((string)$r['justification'], 0, 280, '…')) ?></div>
                        <?php endif; ?>
                        <p style="margin:10px 0 0"><a href="<?= e(url('recruiter/requisition_view.php?id=' . (int)$r['id'])) ?>">View full requisition and history</a></p>
                    </div>

                    <form class="rq-decision" method="post" action="<?= e($self) ?>">
                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                        <input type="hidden" name="approval_id" value="<?= (int)$r['approval_id'] ?>">
                        <textarea class="rq-textarea" name="comment" maxlength="1000" placeholder="Comment (required unless approving)" aria-label="Comment for <?= e((string)$r['title']) ?>"></textarea>
                        <div class="rq-actions">
                            <button class="rc-btn rc-btn--primary rc-btn--small" type="submit" name="decision" value="approved"><i class="fas fa-check"></i> Approve</button>
                            <button class="rc-btn rc-btn--secondary rc-btn--small rq-btn-warn" type="submit" name="decision" value="changes_requested">Request changes</button>
                            <button class="rc-btn rc-btn--small rq-btn-danger" type="submit" name="decision" value="rejected">Reject</button>
                        </div>
                    </form>
                </article>
            <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php if ($recent): ?>
<section class="rc-card rc-space">
    <div class="rc-card__header"><div><span class="rc-eyebrow">Your recent decisions</span><h3>History</h3></div></div>
    <div class="rc-card__body">
        <div class="rc-table-wrap">
            <table class="rc-table">
                <thead><tr><th>Requisition</th><th>Your decision</th><th>Current status</th><th>Decided</th></tr></thead>
                <tbody>
                <?php foreach ($recent as $r): ?>
                    <tr>
                        <td class="rq-cell">
                            <a href="<?= e(url('recruiter/requisition_view.php?id=' . (int)$r['id'])) ?>"><strong><?= e((string)$r['title']) ?></strong></a>
                            <small><?= e((string)($r['reference'] ?: ('#' . $r['id']))) ?></small>
                        </td>
                        <td class="rq-cell"><?= e($decisionText[$r['status']] ?? (string)$r['status']) ?><?php if (trim((string)$r['comment']) !== ''): ?><small><?= e(mb_strimwidth((string)$r['comment'], 0, 90, '…')) ?></small><?php endif; ?></td>
                        <td><span class="rc-status <?= e(rq_status_class((string)$r['req_status'])) ?>"><?= e(rq_label((string)$r['req_status'])) ?></span></td>
                        <td><?= e(rc_datetime((string)$r['decided_at'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>
<?php endif; ?>

<?php endif; ?>

<?php require __DIR__ . '/_layout_end.php'; ?>
