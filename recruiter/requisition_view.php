<?php

require_once __DIR__ . '/../includes/bootstrap.php';

require_role('recruiter');

$user        = current_user();
$flashes     = render_flashes();
$currentPage = 'requisition_view';
$pageTitle   = 'Requisition';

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
if (!rq_ensure_tables($conn, $schemaError)) {
    http_response_code(500);
    exit('Requisition tables could not be created.');
}

$id   = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$list = url('recruiter/requisitions.php');
$self = url('recruiter/requisition_view.php?id=' . $id);

$req = $id > 0 ? rq_fetch($conn, $id) : null;
if (!$req) {
    rc_flash('danger', 'Requisition not found.');
    header('Location: ' . $list);
    exit;
}

$isOwner = (int)$req['requested_by'] === $userId;

/* ==================================================================
 | POST handling (post -> redirect -> get)
 * ==================================================================*/
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    rc_verify_csrf();
    $action = trim((string)($_POST['action'] ?? ''));

    try {
        if ($action === 'submit' && $isOwner) {
            [$ok, $msg] = rq_submit($conn, $id, $userId);
            if ($ok) rc_activity($conn, $userId, 'requisition_submitted', 'Submitted requisition #' . $id . ' for approval', 'vacancy_requisition', $id);
            rc_flash($ok ? 'success' : 'danger', $msg);

        } elseif ($action === 'cancel' && $isOwner) {
            [$ok, $msg] = rq_cancel($conn, $id, $userId, (string)($_POST['reason'] ?? ''));
            if ($ok) rc_activity($conn, $userId, 'requisition_cancelled', 'Cancelled requisition #' . $id, 'vacancy_requisition', $id);
            rc_flash($ok ? 'success' : 'danger', $msg);

        } elseif ($action === 'activate' && $isOwner) {
            [$ok, $msg, $oppId] = rq_activate($conn, $id, $userId, (string)($_POST['open_status'] ?? 'draft'));
            if ($ok) {
                rc_activity($conn, $userId, 'requisition_activated', 'Activated requisition #' . $id . ' as vacancy #' . $oppId, 'vacancy_requisition', $id);
                rc_flash('success', $msg);
            } else {
                rc_flash('danger', $msg);
            }

        } elseif ($action === 'duplicate' && $isOwner) {
            $newId = rq_duplicate($conn, $id, $userId);
            if ($newId) {
                rc_flash('success', 'A new draft was created from this requisition.');
                header('Location: ' . url('recruiter/requisition_form.php?id=' . $newId));
                exit;
            }
            rc_flash('danger', 'Only your own rejected or cancelled requisitions can be copied.');

        } elseif ($action === 'decide') {
            [$ok, $msg] = rq_decide($conn, (int)($_POST['approval_id'] ?? 0), $userId, (string)($_POST['decision'] ?? ''), (string)($_POST['comment'] ?? ''));
            $dec = (string)($_POST['decision'] ?? '');
            if ($ok) rc_activity($conn, $userId, 'requisition_' . $dec, 'Decision on requisition #' . $id . ': ' . $dec, 'vacancy_requisition', $id);
            rc_flash($ok ? 'success' : 'danger', $msg);

        } else {
            rc_flash('danger', 'That action is not available.');
        }
    } catch (Throwable $t) {
        error_log('requisition_view.php: ' . $t->getMessage());
        rc_flash('danger', 'Something went wrong. Please try again.');
    }

    header('Location: ' . $self);
    exit;
}

/* ==================================================================
 | Data for display
 * ==================================================================*/
$chain  = rq_chain($conn, $id);
$events = rq_events($conn, $id);
$status = (string)$req['status'];

$myPending = null;
if (in_array($status, RQ_IN_REVIEW, true)) {
    foreach ($chain as $step) {
        if ($step['status'] === 'pending' && (int)$step['approver_id'] === $userId) { $myPending = $step; break; }
    }
}

$opportunity = null;
if (!empty($req['opportunity_id'])) {
    $stmt = $conn->prepare('SELECT id, title, status FROM opportunities WHERE id = ? LIMIT 1');
    if ($stmt) {
        $oid = (int)$req['opportunity_id'];
        $stmt->bind_param('i', $oid);
        $stmt->execute();
        $opportunity = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }
}

$cols          = $status === 'approved' && rc_has_table($conn, 'opportunities') ? vm_columns($conn) : [];
$canPublish    = $cols ? in_array('published', vm_status_options($cols), true) : false;
$csrf          = rc_csrf();
$nameOf        = static fn(?string $n, string $fallback = 'Unknown') => $n !== null && $n !== '' ? $n : $fallback;

$stepIcon = ['approved' => 'fa-check', 'pending' => 'fa-hourglass-half', 'rejected' => 'fa-xmark', 'changes_requested' => 'fa-rotate-left', 'waiting' => 'fa-ellipsis', 'skipped' => 'fa-minus'];
$stepText = ['approved' => 'Approved', 'pending' => 'Awaiting decision', 'rejected' => 'Rejected', 'changes_requested' => 'Asked for changes', 'waiting' => 'Not yet reached', 'skipped' => 'Skipped'];

require __DIR__ . '/_layout_start.php';
rq_styles();
?>

<section class="rc-hero">
    <div>
        <span class="rc-eyebrow"><i class="fas fa-file-circle-check"></i> <?= e((string)($req['reference'] ?: ('Requisition #' . $id))) ?></span>
        <h2><?= e((string)$req['title']) ?></h2>
        <p>
            <span class="rc-status <?= e(rq_status_class($status)) ?>"><?= e(rq_label($status)) ?></span>
            &nbsp;<?= rq_priority_badge((string)$req['priority']) ?>
            &nbsp;Requested by <?= e($nameOf($req['requester_name'])) ?>
        </p>
    </div>
    <a class="rc-btn rc-btn--secondary" href="<?= e($list) ?>"><i class="fas fa-arrow-left"></i> All requisitions</a>
</section>

<?php if ($status === 'activated' && $opportunity): ?>
    <div class="rc-card rc-space"><div class="rc-card__body rq-actions">
        <span><i class="fas fa-circle-check" style="color:#16a34a"></i> This requisition created vacancy <strong><?= e((string)$opportunity['title']) ?></strong> (<?= e(rc_label((string)$opportunity['status'])) ?>).</span>
        <a class="rc-btn rc-btn--secondary rc-btn--small" href="<?= e(url('recruiter/vacancy_view.php?id=' . (int)$opportunity['id'])) ?>">Open vacancy</a>
    </div></div>
<?php endif; ?>

<?php if (in_array($status, ['rejected', 'cancelled', 'changes_requested'], true) && $req['decision_note']): ?>
    <div class="rc-card rc-space"><div class="rc-card__body">
        <strong><?= $status === 'changes_requested' ? 'Changes requested' : ($status === 'rejected' ? 'Reason for rejection' : 'Cancellation note') ?></strong>
        <div class="rq-quote"><?= e((string)$req['decision_note']) ?></div>
    </div></div>
<?php endif; ?>

<?php if ($myPending): ?>
    <section class="rc-card rc-space">
        <div class="rc-card__header"><div><span class="rc-eyebrow">Your decision</span><h3><?= e(RQ_STAGES[$myPending['stage']] ?? 'Review') ?></h3>
            <p>This requisition is waiting for you. A reason is required if you reject it or ask for changes.</p></div></div>
        <div class="rc-card__body">
            <form class="rq-decision" method="post" action="<?= e($self) ?>">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="decide">
                <input type="hidden" name="id" value="<?= $id ?>">
                <input type="hidden" name="approval_id" value="<?= (int)$myPending['id'] ?>">
                <textarea class="rq-textarea" name="comment" maxlength="1000" placeholder="Comment (required unless approving)" aria-label="Comment"></textarea>
                <div class="rq-actions">
                    <button class="rc-btn rc-btn--primary" type="submit" name="decision" value="approved"><i class="fas fa-check"></i> Approve</button>
                    <button class="rc-btn rc-btn--secondary rq-btn-warn" type="submit" name="decision" value="changes_requested"><i class="fas fa-rotate-left"></i> Request changes</button>
                    <button class="rc-btn rq-btn-danger" type="submit" name="decision" value="rejected"><i class="fas fa-xmark"></i> Reject</button>
                </div>
            </form>
        </div>
    </section>
<?php endif; ?>

<div class="rq-grid2">
<div>

<section class="rc-card rc-space">
    <div class="rc-card__header"><div><span class="rc-eyebrow">Request</span><h3>Vacancy details</h3></div></div>
    <div class="rc-card__body">
        <dl class="rq-dl">
            <div><dt>Positions</dt><dd><?= $req['positions'] !== null ? number_format((int)$req['positions']) : '—' ?></dd></div>
            <div><dt>Reason</dt><dd><?= e(RQ_REASONS[$req['reason']] ?? (string)$req['reason']) ?></dd></div>
            <div><dt>Department</dt><dd><?= e((string)($req['department'] ?: '—')) ?></dd></div>
            <div><dt>Organisation</dt><dd><?= e((string)($req['organisation'] ?: '—')) ?></dd></div>
            <div><dt>Type</dt><dd><?= $req['vacancy_type'] !== '' ? e(rc_label((string)$req['vacancy_type'])) : '—' ?></dd></div>
            <div><dt>Location</dt><dd><?= e(trim((string)$req['city'] . ', ' . (string)$req['province'], ' ,') ?: '—') ?></dd></div>
            <div><dt>Target opening</dt><dd><?= e(rc_date((string)($req['target_open_date'] ?? ''), 'Not set')) ?></dd></div>
            <div><dt>Target closing</dt><dd><?= e(rc_date((string)($req['target_close_date'] ?? ''), 'Not set')) ?></dd></div>
            <div><dt>Budget note</dt><dd><?= e((string)($req['budget_note'] ?: '—')) ?></dd></div>
        </dl>
        <?php foreach (['justification' => 'Business justification', 'job_summary' => 'Role summary', 'requirements' => 'Requirements'] as $k => $label): ?>
            <?php if (trim((string)$req[$k]) !== ''): ?>
                <h4 style="margin:22px 0 6px"><?= e($label) ?></h4>
                <div class="rq-prose"><?= e((string)$req[$k]) ?></div>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
</section>

<section class="rc-card rc-space">
    <div class="rc-card__header"><div><span class="rc-eyebrow">Audit trail</span><h3>History</h3></div></div>
    <div class="rc-card__body">
        <?php if (!$events): ?>
            <div class="rc-empty"><i class="fas fa-clock-rotate-left"></i><strong>No history yet</strong></div>
        <?php else: ?>
            <ul class="rq-timeline">
                <?php foreach ($events as $ev): ?>
                    <li>
                        <span class="rq-dot rq-dot--<?= e(preg_replace('/[^a-z_]/', '', (string)$ev['event'])) ?>"><i class="fas fa-circle" style="font-size:7px"></i></span>
                        <div>
                            <strong><?= e(RQ_EVENTS[$ev['event']] ?? ucfirst((string)$ev['event'])) ?></strong>
                            <small><?= e($nameOf($ev['actor_name'], 'System')) ?> · <?= e(rc_datetime((string)$ev['created_at'])) ?></small>
                            <?php if (trim((string)$ev['note']) !== ''): ?><div class="rq-quote"><?= e((string)$ev['note']) ?></div><?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</section>

</div>
<div>

<section class="rc-card rc-space">
    <div class="rc-card__header"><div><span class="rc-eyebrow">Authorisation</span><h3>Approval chain<?= (int)$req['round'] > 1 ? ' · round ' . (int)$req['round'] : '' ?></h3></div></div>
    <div class="rc-card__body">
        <?php if (!$chain): ?>
            <p style="opacity:.75;margin:0">
                Not submitted yet.
                <?php if ($req['hm_name']): ?>Hiring manager: <strong><?= e((string)$req['hm_name']) ?></strong>.<?php endif; ?>
                The chain starts when the requisition is submitted.
            </p>
        <?php else: ?>
            <ul class="rq-timeline">
                <?php foreach ($chain as $step):
                    $st = (string)$step['status'];
                    $wd = $st === 'pending' ? rq_wait_days($step['pending_since']) : null;
                ?>
                    <li>
                        <span class="rq-dot rq-dot--<?= e($st) ?>"><i class="fas <?= e($stepIcon[$st] ?? 'fa-circle') ?>"></i></span>
                        <div>
                            <strong><?= e($nameOf($step['approver_name'])) ?><?= (int)$step['approver_id'] === $userId ? ' (you)' : '' ?></strong>
                            <small><?= e(RQ_STAGES[$step['stage']] ?? '') ?> · <?= e($stepText[$st] ?? $st) ?></small>
                            <?php if ($step['decided_at']): ?><small><?= e(rc_datetime((string)$step['decided_at'])) ?></small><?php endif; ?>
                            <?php if ($wd !== null): ?><small class="<?= $wd >= RQ_STALE_DAYS ? 'rq-warn' : '' ?>">Waiting <?= $wd ?> day<?= $wd === 1 ? '' : 's' ?></small><?php endif; ?>
                            <?php if (trim((string)$step['comment']) !== ''): ?><div class="rq-quote"><?= e((string)$step['comment']) ?></div><?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</section>

<?php if ($isOwner): ?>
<section class="rc-card rc-space">
    <div class="rc-card__header"><div><span class="rc-eyebrow">Actions</span><h3>Next steps</h3></div></div>
    <div class="rc-card__body" style="display:grid;gap:14px">

        <?php if (in_array($status, RQ_EDITABLE, true)): ?>
            <div class="rq-actions">
                <a class="rc-btn rc-btn--secondary" href="<?= e(url('recruiter/requisition_form.php?id=' . $id)) ?>"><i class="fas fa-pen"></i> Edit details</a>
                <form method="post" action="<?= e($self) ?>">
                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <input type="hidden" name="action" value="submit">
                    <button class="rc-btn rc-btn--primary" type="submit"><i class="fas fa-paper-plane"></i> <?= $status === 'changes_requested' ? 'Resubmit for approval' : 'Submit for approval' ?></button>
                </form>
            </div>
        <?php endif; ?>

        <?php if ($status === 'approved'): ?>
            <form class="rq-decision" method="post" action="<?= e($self) ?>">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <input type="hidden" name="id" value="<?= $id ?>">
                <input type="hidden" name="action" value="activate">
                <p style="margin:0;font-size:13px;opacity:.8">Fully approved. Activating creates the vacancy record.</p>
                <select class="rq-select" name="open_status" aria-label="Starting status for the vacancy">
                    <option value="draft">Create as draft (publish later)</option>
                    <?php if ($canPublish): ?><option value="published">Create and publish now</option><?php endif; ?>
                </select>
                <button class="rc-btn rc-btn--primary" type="submit"><i class="fas fa-bolt"></i> Activate vacancy</button>
            </form>
        <?php endif; ?>

        <?php if (in_array($status, ['rejected', 'cancelled'], true)): ?>
            <form method="post" action="<?= e($self) ?>">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <input type="hidden" name="id" value="<?= $id ?>">
                <input type="hidden" name="action" value="duplicate">
                <button class="rc-btn rc-btn--secondary" type="submit"><i class="fas fa-copy"></i> Copy into a new draft</button>
            </form>
        <?php endif; ?>

        <?php if (in_array($status, RQ_CANCELLABLE, true)): ?>
            <form class="rq-decision" method="post" action="<?= e($self) ?>" onsubmit="return confirm('Cancel this requisition? Pending approvals will be stopped.');">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <input type="hidden" name="id" value="<?= $id ?>">
                <input type="hidden" name="action" value="cancel">
                <input class="rq-input" name="reason" maxlength="500" placeholder="Reason (optional)" aria-label="Cancellation reason">
                <button class="rc-btn rc-btn--secondary rq-btn-warn" type="submit"><i class="fas fa-ban"></i> Cancel requisition</button>
            </form>
        <?php endif; ?>

        <?php if (in_array($status, RQ_IN_REVIEW, true)): ?>
            <p style="margin:0;font-size:13px;opacity:.7">The requisition is locked while it is with the approvers. Cancel it to make changes.</p>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>

</div>
</div>

<?php require __DIR__ . '/_layout_end.php'; ?>
