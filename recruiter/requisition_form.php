<?php

require_once __DIR__ . '/../includes/bootstrap.php';

require_role('recruiter');

$user        = current_user();
$flashes     = render_flashes();
$currentPage = 'requisition_form';
$pageTitle   = 'Recruitment Requisition';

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
    exit('Requisition tables could not be created: ' . e((string)$schemaError));
}

$list = url('recruiter/requisitions.php');
$id   = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

$existing = null;
if ($id > 0) {
    $existing = rq_fetch($conn, $id);
    if (!$existing || (int)$existing['requested_by'] !== $userId) {
        rc_flash('danger', 'Requisition not found.');
        header('Location: ' . $list);
        exit;
    }
    if (!in_array($existing['status'], RQ_EDITABLE, true)) {
        rc_flash('info', 'This requisition has been submitted and can no longer be edited.');
        header('Location: ' . url('recruiter/requisition_view.php?id=' . $id));
        exit;
    }
}

$cols        = rc_has_table($conn, 'opportunities') ? vm_columns($conn) : [];
$typeOptions = vm_enum_options($cols, 'type');
$hmPool      = rq_staff_pool($conn, RQ_HM_ROLE_SLUGS);
$apPool      = rq_staff_pool($conn, RQ_APPROVER_ROLE_SLUGS);
unset($hmPool[$userId], $apPool[$userId]);   // you cannot approve your own request

$errors = [];

// Values shown in the form: stored row, or what was just posted.
$form = $existing ? rq_row_to_input($existing) : ['priority' => 'normal', 'reason' => 'new_role', 'positions' => 1];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    rc_verify_csrf();

    $action = (string)($_POST['action'] ?? 'save_draft');
    $mode   = $action === 'save_submit' ? 'submit' : 'draft';
    $form   = $_POST;

    [$clean, $errors] = rq_validate($_POST, $mode, $hmPool, $apPool, $userId, $typeOptions);

    if (!$errors) {
        try {
            $savedId = rq_save($conn, $clean, $existing ? $id : null, $userId);
            rc_activity(
                $conn, $userId, $existing ? 'requisition_updated' : 'requisition_created',
                ($existing ? 'Updated' : 'Created') . ' requisition: ' . $clean['title'],
                'vacancy_requisition', $savedId
            );

            if ($mode === 'submit') {
                [$ok, $msg] = rq_submit($conn, $savedId, $userId);
                if ($ok) {
                    rc_activity($conn, $userId, 'requisition_submitted', 'Submitted requisition #' . $savedId . ' for approval', 'vacancy_requisition', $savedId);
                    rc_flash('success', $msg);
                } else {
                    rc_flash('danger', $msg . ' Your changes were saved as a draft.');
                }
            } else {
                rc_flash('success', 'Draft saved.');
            }
            header('Location: ' . url('recruiter/requisition_view.php?id=' . $savedId));
            exit;
        } catch (Throwable $t) {
            error_log('requisition_form.php: ' . $t->getMessage());
            $errors[] = 'Something went wrong while saving. Please try again.';
        }
    }
}

$v = static fn(string $k, $default = '') => (string)($form[$k] ?? $default);

require __DIR__ . '/_layout_start.php';
rq_styles();
?>

<section class="rc-hero">
    <div>
        <span class="rc-eyebrow"><i class="fas fa-file-circle-plus"></i> Requisition</span>
        <h2><?= $existing ? 'Edit ' . e((string)($existing['reference'] ?: 'requisition')) : 'New recruitment requisition' ?></h2>
        <p>
            <?php if ($existing && $existing['status'] === 'changes_requested'): ?>
                An approver asked for changes. Update the details, then resubmit to start a new approval round.
            <?php else: ?>
                Describe the vacancy you need and choose who must authorise it. Nothing is published until every approver signs off.
            <?php endif; ?>
        </p>
    </div>
    <a class="rc-btn rc-btn--secondary" href="<?= e($existing ? url('recruiter/requisition_view.php?id=' . $id) : $list) ?>"><i class="fas fa-arrow-left"></i> Back</a>
</section>

<?php if ($existing && $existing['status'] === 'changes_requested' && $existing['decision_note']): ?>
    <div class="rc-card rc-space"><div class="rc-card__body">
        <strong><i class="fas fa-rotate-left"></i> Requested changes</strong>
        <div class="rq-quote"><?= e((string)$existing['decision_note']) ?></div>
    </div></div>
<?php endif; ?>

<section class="rc-card rc-space">
    <div class="rc-card__body">

        <?php if ($errors): ?>
            <div class="rq-errors" role="alert">
                <strong>Please fix the following:</strong>
                <ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
            </div>
        <?php endif; ?>

        <form class="rq-form" method="post" action="<?= e(url('recruiter/requisition_form.php' . ($existing ? '?id=' . $id : ''))) ?>" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e(rc_csrf()) ?>">
            <?php if ($existing): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>

            <div class="rq-section">The vacancy</div>

            <div class="rq-field rq-field--two">
                <label for="rqTitle">Vacancy title *</label>
                <input class="rq-input" id="rqTitle" name="title" maxlength="255" value="<?= e($v('title')) ?>" required>
            </div>
            <div class="rq-field">
                <label for="rqPositions">Number of positions</label>
                <input class="rq-input" id="rqPositions" name="positions" type="number" min="1" max="10000" step="1" value="<?= e($v('positions')) ?>">
            </div>

            <div class="rq-field">
                <label for="rqDept">Department / unit</label>
                <input class="rq-input" id="rqDept" name="department" maxlength="150" value="<?= e($v('department')) ?>">
            </div>
            <div class="rq-field">
                <label for="rqOrg">Organisation</label>
                <input class="rq-input" id="rqOrg" name="organisation" maxlength="255" value="<?= e($v('organisation')) ?>">
            </div>
            <div class="rq-field">
                <label for="rqType">Vacancy type</label>
                <?php if ($typeOptions !== null): ?>
                    <select class="rq-select" id="rqType" name="vacancy_type">
                        <option value="">Not specified</option>
                        <?php foreach ($typeOptions as $opt): ?>
                            <option value="<?= e($opt) ?>" <?= $v('vacancy_type') === $opt ? 'selected' : '' ?>><?= e(rc_label($opt)) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php else: ?>
                    <input class="rq-input" id="rqType" name="vacancy_type" maxlength="100" value="<?= e($v('vacancy_type')) ?>">
                <?php endif; ?>
            </div>

            <div class="rq-field">
                <label for="rqProv">Province</label>
                <input class="rq-input" id="rqProv" name="province" maxlength="100" value="<?= e($v('province')) ?>">
            </div>
            <div class="rq-field">
                <label for="rqCity">City</label>
                <input class="rq-input" id="rqCity" name="city" maxlength="100" value="<?= e($v('city')) ?>">
            </div>
            <div class="rq-field">
                <label for="rqBudget">Budget / compensation note</label>
                <input class="rq-input" id="rqBudget" name="budget_note" maxlength="255" value="<?= e($v('budget_note')) ?>" placeholder="e.g. R18,000 stipend, cost centre 4410">
            </div>

            <div class="rq-field">
                <label for="rqOpen">Target opening date</label>
                <input class="rq-input" id="rqOpen" name="target_open_date" type="date" value="<?= e($v('target_open_date')) ?>">
            </div>
            <div class="rq-field">
                <label for="rqClose">Target closing date</label>
                <input class="rq-input" id="rqClose" name="target_close_date" type="date" value="<?= e($v('target_close_date')) ?>">
            </div>
            <div class="rq-field">
                <label for="rqPri">Priority</label>
                <select class="rq-select" id="rqPri" name="priority">
                    <?php foreach (RQ_PRIORITIES as $k => $label): ?>
                        <option value="<?= e($k) ?>" <?= $v('priority', 'normal') === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="rq-section">Why it is needed</div>

            <div class="rq-field">
                <label for="rqReason">Reason for request</label>
                <select class="rq-select" id="rqReason" name="reason">
                    <?php foreach (RQ_REASONS as $k => $label): ?>
                        <option value="<?= e($k) ?>" <?= $v('reason', 'new_role') === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="rq-field rq-field--wide">
                <label for="rqJust">Business justification</label>
                <textarea class="rq-textarea" id="rqJust" name="justification" maxlength="5000"><?= e($v('justification')) ?></textarea>
                <small>Required to submit. Explain the need, the impact of not filling it and any funding confirmation.</small>
            </div>
            <div class="rq-field rq-field--wide">
                <label for="rqSummary">Role summary</label>
                <textarea class="rq-textarea" id="rqSummary" name="job_summary" maxlength="5000"><?= e($v('job_summary')) ?></textarea>
                <small>Carried to the vacancy when it is activated, if the vacancy record has a description field.</small>
            </div>
            <div class="rq-field rq-field--wide">
                <label for="rqReq">Requirements</label>
                <textarea class="rq-textarea" id="rqReq" name="requirements" maxlength="5000"><?= e($v('requirements')) ?></textarea>
            </div>

            <div class="rq-section">Approval chain</div>

            <div class="rq-field">
                <label for="rqHm">Hiring manager (reviews first)</label>
                <select class="rq-select" id="rqHm" name="hiring_manager_id">
                    <option value="">Choose…</option>
                    <?php foreach ($hmPool as $p): ?>
                        <option value="<?= (int)$p['id'] ?>" <?= (int)$v('hiring_manager_id', '0') === (int)$p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="rq-field">
                <label for="rqA1">Authorised approver</label>
                <select class="rq-select" id="rqA1" name="approver_1">
                    <option value="">Choose…</option>
                    <?php foreach ($apPool as $p): ?>
                        <option value="<?= (int)$p['id'] ?>" <?= (int)$v('approver_1', '0') === (int)$p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="rq-field">
                <label for="rqA2">Second approver (optional)</label>
                <select class="rq-select" id="rqA2" name="approver_2">
                    <option value="">None</option>
                    <?php foreach ($apPool as $p): ?>
                        <option value="<?= (int)$p['id'] ?>" <?= (int)$v('approver_2', '0') === (int)$p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="rq-field rq-field--wide">
                <small>
                    Reviews happen in this order: hiring manager, then the approver(s). Everyone must be a different person and you
                    cannot approve your own requisition.
                    <?php if (!$hmPool || !$apPool): ?><strong class="rq-warn"> No eligible <?= !$hmPool ? 'hiring managers' : 'approvers' ?> were found; check the role settings in <code>_requisition_helpers.php</code>.</strong><?php endif; ?>
                </small>
            </div>

            <div class="rq-field rq-field--wide">
                <div class="rq-actions">
                    <button class="rc-btn rc-btn--secondary" type="submit" name="action" value="save_draft"><i class="fas fa-floppy-disk"></i> Save draft</button>
                    <button class="rc-btn rc-btn--primary" type="submit" name="action" value="save_submit"><i class="fas fa-paper-plane"></i> <?= $existing && $existing['status'] === 'changes_requested' ? 'Save &amp; resubmit' : 'Save &amp; submit for approval' ?></button>
                </div>
            </div>
        </form>
    </div>
</section>

<?php require __DIR__ . '/_layout_end.php'; ?>
