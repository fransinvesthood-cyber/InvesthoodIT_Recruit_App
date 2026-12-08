<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('programme_officer');
require_once __DIR__ . '/_helpers.php';

$user = current_user();
$conn = Database::getConnection();
$officerId = (int) ($user['id'] ?? $user['user_id'] ?? 0);
$riskId = (int) (filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT) ?: 0);
if ($officerId <= 0 || $riskId <= 0) {
    http_response_code(400);
    exit('Invalid request.');
}
if (!po_risk_tables_exist($conn)) {
    http_response_code(503);
    exit('The Programme Risk Management module is not installed.');
}

$scope = po_scope($conn, 'p', 'c');
if (po_scope_mode($scope) === 'none') {
    http_response_code(403);
    exit('Access scope unavailable.');
}
$scopeCondition = po_scope_condition($scope);
$statuses = po_risk_statuses();
$categories = po_risk_categories();
$likelihoodLevels = po_risk_likelihood_levels();
$impactLevels = po_risk_impact_levels();
$actionTypes = po_risk_action_types();
$actionStatuses = po_risk_action_statuses();
$errors = [];
$flashes = render_flashes();
$staff = po_risk_staff($conn);
$staffNames = [];
foreach ($staff as $member) {
    $staffNames[(int) $member['id']] = trim($member['first_name'] . ' ' . $member['last_name']);
}

$loadRisk = static function () use ($conn, $riskId, $officerId, $scopeCondition): ?array {
    $stmt = $conn->prepare("
        SELECT r.*, p.name AS programme_name, c.name AS cohort_name,
               TRIM(CONCAT_WS(' ', ru.first_name, ru.last_name)) AS owner_display,
               TRIM(CONCAT_WS(' ', cu.first_name, cu.last_name)) AS creator_name,
               (r.likelihood * r.impact) AS risk_score
        FROM programme_risks r
        INNER JOIN programmes p ON p.id = r.programme_id
        LEFT JOIN cohorts c ON c.id = r.cohort_id
        LEFT JOIN users ru ON ru.id = r.owner_id
        LEFT JOIN users cu ON cu.id = r.created_by
        WHERE r.id = ? AND {$scopeCondition}
        LIMIT 1
    ");
    if (!$stmt) {
        throw new RuntimeException('Unable to prepare risk query: ' . $conn->error);
    }
    $stmt->bind_param('ii', $riskId, $officerId);
    if (!$stmt->execute()) {
        $error = $stmt->error;
        $stmt->close();
        throw new RuntimeException('Unable to load risk: ' . $error);
    }
    $risk = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();
    return $risk;
};

$risk = $loadRisk();
if (!$risk) {
    http_response_code(404);
    exit('Risk not found or you do not have permission to access it.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    $comment = trim((string) ($_POST['comment'] ?? ''));
    if (!validate_csrf()) {
        $errors[] = 'Your session validation failed. Refresh the page and try again.';
    }
    if (mb_strlen($comment) > 5000) {
        $errors[] = 'Comments must be 5,000 characters or fewer.';
    }

    $newStatus = (string) ($_POST['new_status'] ?? '');
    $likelihood = (int) ($_POST['likelihood'] ?? 0);
    $impact = (int) ($_POST['impact'] ?? 0);
    $reviewDate = trim((string) ($_POST['review_date'] ?? ''));
    if ($action === 'review') {
        if (!isset($statuses[$newStatus])) {
            $errors[] = 'Choose a valid risk status.';
        }
        if ($likelihood < 1 || $likelihood > 5 || $impact < 1 || $impact > 5) {
            $errors[] = 'Likelihood and impact must each be between 1 and 5.';
        }
        if ($reviewDate !== '') {
            $date = DateTime::createFromFormat('!Y-m-d', $reviewDate);
            if (!$date || $date->format('Y-m-d') !== $reviewDate) {
                $errors[] = 'Choose a valid next review date.';
            }
        }
        if ($newStatus === 'closed' && $comment === '') {
            $errors[] = 'Add a closing note before closing this risk.';
        }
    }

    $actionTitle = trim((string) ($_POST['action_title'] ?? ''));
    $actionDescription = trim((string) ($_POST['action_description'] ?? ''));
    $actionType = (string) ($_POST['action_type'] ?? 'corrective');
    $actionOwnerId = (int) ($_POST['action_owner_id'] ?? 0);
    $actionDueDate = trim((string) ($_POST['action_due_date'] ?? ''));
    if ($action === 'add_action') {
        if ($actionTitle === '' || mb_strlen($actionTitle) > 180) {
            $errors[] = 'Enter a corrective action title (maximum 180 characters).';
        }
        if (mb_strlen($actionDescription) > 5000) {
            $errors[] = 'Corrective action details must be 5,000 characters or fewer.';
        }
        if (!isset($actionTypes[$actionType])) {
            $errors[] = 'Choose a valid corrective action type.';
        }
        if ($actionOwnerId > 0 && !isset($staffNames[$actionOwnerId])) {
            $errors[] = 'Choose an active staff member as the action owner.';
        }
        if ($actionDueDate !== '') {
            $date = DateTime::createFromFormat('!Y-m-d', $actionDueDate);
            if (!$date || $date->format('Y-m-d') !== $actionDueDate) {
                $errors[] = 'Choose a valid corrective action due date.';
            }
        }
    }

    $actionId = (int) ($_POST['action_id'] ?? 0);
    $nextActionStatus = (string) ($_POST['action_status'] ?? '');
    if ($action === 'update_action') {
        if ($actionId <= 0 || $actionTitle === '' || mb_strlen($actionTitle) > 180) {
            $errors[] = 'Enter a corrective action title (maximum 180 characters).';
        }
        if (mb_strlen($actionDescription) > 5000) {
            $errors[] = 'Corrective action details must be 5,000 characters or fewer.';
        }
        if ($actionOwnerId > 0 && !isset($staffNames[$actionOwnerId])) {
            $errors[] = 'Choose an active staff member as the action owner.';
        }
        if ($actionDueDate !== '') {
            $date = DateTime::createFromFormat('!Y-m-d', $actionDueDate);
            if (!$date || $date->format('Y-m-d') !== $actionDueDate) {
                $errors[] = 'Choose a valid corrective action due date.';
            }
        }
    }
    if ($action === 'action_status' && ($actionId <= 0 || !isset($actionStatuses[$nextActionStatus]))) {
        $errors[] = 'Choose a valid corrective action status.';
    }

    if (!$errors) {
        $conn->begin_transaction();
        $successTitle = '';
        $successMessage = '';
        try {
            $lock = $conn->prepare("
                SELECT r.status, r.likelihood, r.impact
                FROM programme_risks r
                INNER JOIN programmes p ON p.id = r.programme_id
                LEFT JOIN cohorts c ON c.id = r.cohort_id
                WHERE r.id = ? AND {$scopeCondition}
                FOR UPDATE
            ");
            if (!$lock) {
                throw new RuntimeException($conn->error);
            }
            $lock->bind_param('ii', $riskId, $officerId);
            if (!$lock->execute()) {
                $error = $lock->error;
                $lock->close();
                throw new RuntimeException($error);
            }
            $currentRisk = $lock->get_result()->fetch_assoc();
            $lock->close();
            if (!$currentRisk) {
                throw new RuntimeException('Risk is no longer available in your permitted scope.');
            }
            $currentStatus = po_risk_normalize_status((string) $currentRisk['status']);
            $auditAction = $action;

            if ($action === 'review') {
                $allowedTransitions = po_risk_transitions()[$currentStatus] ?? [];
                if ($newStatus !== $currentStatus && !in_array($newStatus, $allowedTransitions, true)) {
                    $errors[] = 'That status change is not allowed from the current status.';
                } elseif ($newStatus === 'materialised' && $comment === '') {
                    $errors[] = 'Describe what happened when marking this risk as materialised.';
                } elseif ($newStatus === 'monitoring' && $currentStatus === 'closed' && $comment === '') {
                    $errors[] = 'Explain why this closed risk is being reopened.';
                } else {
                    $dateValue = $reviewDate !== '' ? $reviewDate : null;
                    $update = $conn->prepare("
                        UPDATE programme_risks
                        SET status = ?, likelihood = ?, impact = ?, review_date = ?
                        WHERE id = ?
                    ");
                    if (!$update) {
                        throw new RuntimeException($conn->error);
                    }
                    $update->bind_param('siisi', $newStatus, $likelihood, $impact, $dateValue, $riskId);
                    if (!$update->execute()) {
                        $error = $update->error;
                        $update->close();
                        throw new RuntimeException($error);
                    }
                    $update->close();
                    if ($newStatus !== $currentStatus) {
                        po_risk_log($conn, $riskId, $officerId, 'status_changed', $statuses[$currentStatus] ?? $currentStatus, $statuses[$newStatus], $comment);
                    }
                    if ($likelihood !== (int) $currentRisk['likelihood'] || $impact !== (int) $currentRisk['impact']) {
                        po_risk_log(
                            $conn, $riskId, $officerId, 'assessment_updated',
                            (int) $currentRisk['likelihood'] . ' × ' . (int) $currentRisk['impact'],
                            $likelihood . ' × ' . $impact,
                            $comment
                        );
                    }
                    if ($newStatus === $currentStatus && $likelihood === (int) $currentRisk['likelihood'] && $impact === (int) $currentRisk['impact']) {
                        po_risk_log($conn, $riskId, $officerId, 'reviewed', null, $reviewDate ?: 'No next review date', $comment);
                    }
                    $successTitle = 'Risk review saved';
                    $successMessage = po_risk_reference($riskId) . ' has been updated.';
                }
            } elseif ($action === 'comment') {
                if ($comment === '') {
                    $errors[] = 'Enter a note before saving.';
                } else {
                    po_risk_log($conn, $riskId, $officerId, 'comment', null, null, $comment);
                    $successTitle = 'Note added';
                    $successMessage = 'Your note was added to the risk history.';
                }
            } elseif ($action === 'add_action') {
                if ($currentStatus === 'closed') {
                    $errors[] = 'Reopen this risk before adding a corrective action.';
                } else {
                    $ownerValue = $actionOwnerId > 0 ? $actionOwnerId : null;
                    $dueValue = $actionDueDate !== '' ? $actionDueDate : null;
                    $descriptionValue = $actionDescription !== '' ? $actionDescription : null;
                    $insert = $conn->prepare("
                        INSERT INTO programme_risk_actions
                            (risk_id, action_type, title, description, owner_id, due_date, created_by)
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ");
                    if (!$insert) {
                        throw new RuntimeException($conn->error);
                    }
                    $insert->bind_param('isssisi', $riskId, $actionType, $actionTitle, $descriptionValue, $ownerValue, $dueValue, $officerId);
                    if (!$insert->execute()) {
                        $error = $insert->error;
                        $insert->close();
                        throw new RuntimeException($error);
                    }
                    $createdActionId = (int) $conn->insert_id;
                    $insert->close();
                    po_risk_log(
                        $conn, $riskId, $officerId, 'action_added',
                        null, $actionTypes[$actionType] . ': ' . $actionTitle,
                        $descriptionValue
                    );
                    $auditAction = 'action_added';
                    $successTitle = 'Corrective action added';
                    $successMessage = 'Action #' . $createdActionId . ' has been added to ' . po_risk_reference($riskId) . '.';
                }
            } elseif ($action === 'update_action') {
                $old = $conn->prepare('SELECT title, owner_id, due_date FROM programme_risk_actions WHERE id = ? AND risk_id = ? FOR UPDATE');
                if (!$old) {
                    throw new RuntimeException($conn->error);
                }
                $old->bind_param('ii', $actionId, $riskId);
                $old->execute();
                $oldAction = $old->get_result()->fetch_assoc();
                $old->close();
                if (!$oldAction) {
                    $errors[] = 'Corrective action not found.';
                } else {
                    $ownerValue = $actionOwnerId > 0 ? $actionOwnerId : null;
                    $dueValue = $actionDueDate !== '' ? $actionDueDate : null;
                    $descriptionValue = $actionDescription !== '' ? $actionDescription : null;
                    $update = $conn->prepare("
                        UPDATE programme_risk_actions
                        SET title = ?, description = ?, owner_id = ?, due_date = ?
                        WHERE id = ? AND risk_id = ?
                    ");
                    if (!$update) {
                        throw new RuntimeException($conn->error);
                    }
                    $update->bind_param('ssisii', $actionTitle, $descriptionValue, $ownerValue, $dueValue, $actionId, $riskId);
                    if (!$update->execute()) {
                        $error = $update->error;
                        $update->close();
                        throw new RuntimeException($error);
                    }
                    $update->close();
                    po_risk_log($conn, $riskId, $officerId, 'action_updated', (string) $oldAction['title'], $actionTitle, $comment);
                    $auditAction = 'action_updated';
                    $successTitle = 'Corrective action updated';
                    $successMessage = 'The action details have been saved.';
                }
            } elseif ($action === 'action_status') {
                $actionQuery = $conn->prepare('SELECT status, title FROM programme_risk_actions WHERE id = ? AND risk_id = ? FOR UPDATE');
                if (!$actionQuery) {
                    throw new RuntimeException($conn->error);
                }
                $actionQuery->bind_param('ii', $actionId, $riskId);
                $actionQuery->execute();
                $currentAction = $actionQuery->get_result()->fetch_assoc();
                $actionQuery->close();
                if (!$currentAction) {
                    $errors[] = 'Corrective action not found.';
                } elseif (!in_array($nextActionStatus, po_risk_action_transitions()[(string) $currentAction['status']] ?? [], true)) {
                    $errors[] = 'That corrective action status change is not allowed.';
                } elseif (in_array($nextActionStatus, ['cancelled', 'in_progress'], true) && $comment === '') {
                    $errors[] = 'Add a note when cancelling or reopening an action.';
                } else {
                    $completedAt = $nextActionStatus === 'completed' ? date('Y-m-d H:i:s') : null;
                    $update = $conn->prepare('UPDATE programme_risk_actions SET status = ?, completed_at = ? WHERE id = ? AND risk_id = ?');
                    if (!$update) {
                        throw new RuntimeException($conn->error);
                    }
                    $update->bind_param('ssii', $nextActionStatus, $completedAt, $actionId, $riskId);
                    if (!$update->execute()) {
                        $error = $update->error;
                        $update->close();
                        throw new RuntimeException($error);
                    }
                    $update->close();
                    po_risk_log(
                        $conn, $riskId, $officerId, 'action_status_changed',
                        $actionStatuses[(string) $currentAction['status']] ?? (string) $currentAction['status'],
                        $actionStatuses[$nextActionStatus],
                        $comment
                    );
                    $auditAction = 'action_status_changed';
                    $successTitle = 'Corrective action updated';
                    $successMessage = $actionStatuses[$nextActionStatus] . ': ' . $currentAction['title'];
                }
            } else {
                $errors[] = 'Unknown risk action.';
            }

            if ($errors) {
                $conn->rollback();
            } else {
                $conn->commit();
            }
        } catch (Throwable $exception) {
            $conn->rollback();
            error_log('[Risks] action failed: ' . $exception->getMessage());
            $errors[] = 'The requested change could not be saved. Check the database migration and try again.';
        }
        if (!$errors) {
            po_risk_audit($conn, $officerId, 'risk_' . $auditAction, $successTitle . ': ' . po_risk_reference($riskId) . ' ' . $risk['title'], $riskId);
            set_flash('success', $successTitle, $successMessage);
            safe_redirect('programme_officer/risk_view.php?id=' . $riskId . '#actions');
        }
    }
}

$risk = $loadRisk();
if (!$risk) {
    http_response_code(404);
    exit('Risk not found or you do not have permission to access it.');
}
$risk['status'] = po_risk_normalize_status((string) $risk['status']);
$score = (int) $risk['risk_score'];
$rating = po_risk_rating($score);
$overdue = po_risk_review_overdue($risk);

$actions = [];
$stmt = $conn->prepare("
    SELECT a.*, TRIM(CONCAT_WS(' ', u.first_name, u.last_name)) AS owner_name
    FROM programme_risk_actions a
    LEFT JOIN users u ON u.id = a.owner_id
    WHERE a.risk_id = ?
    ORDER BY (a.status IN ('completed','cancelled')) ASC, a.due_date ASC, a.created_at DESC
");
if ($stmt) {
    $stmt->bind_param('i', $riskId);
    $stmt->execute();
    $actions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} else {
    $errors[] = 'Corrective actions could not be loaded.';
}

$history = [];
$stmt = $conn->prepare("
    SELECT h.*, TRIM(CONCAT_WS(' ', u.first_name, u.last_name)) AS actor_name
    FROM programme_risk_history h
    LEFT JOIN users u ON u.id = h.user_id
    WHERE h.risk_id = ?
    ORDER BY h.created_at DESC, h.id DESC
");
if ($stmt) {
    $stmt->bind_param('i', $riskId);
    $stmt->execute();
    $history = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} else {
    $errors[] = 'Risk history could not be loaded.';
}

$historyLabels = [
    'identified' => 'Risk identified',
    'updated' => 'Risk details updated',
    'status_changed' => 'Status changed',
    'assessment_updated' => 'Risk assessment updated',
    'reviewed' => 'Risk reviewed',
    'comment' => 'Note added',
    'action_added' => 'Corrective action added',
    'action_updated' => 'Corrective action updated',
    'action_status_changed' => 'Action status changed',
];
$allowedRiskStatuses = po_risk_transitions()[$risk['status']] ?? [];
$currentPage = 'risk_view';
$pageTitle = 'Risk Details';

require __DIR__ . '/_layout_start.php';
?>
<link rel="stylesheet" href="<?= url('programme_officer/risks.css') ?>?v=1">

<div class="po-breadcrumb"><a href="<?= url('programme_officer/risks.php') ?>">Programme Risks</a><i class="fas fa-chevron-right"></i><span><?= e(po_risk_reference($riskId)) ?></span></div>
<section class="po-risk-detail-hero">
    <div>
        <span class="po-page-header__eyebrow"><?= e(po_risk_reference($riskId)) ?> · <?= e($risk['programme_name']) ?> · <?= e($risk['cohort_name'] ?: 'Programme-wide') ?></span>
        <h2><?= e($risk['title']) ?></h2>
        <div class="po-risk-detail-meta">
            <span class="po-status po-status--<?= e(po_risk_status_class($risk['status'])) ?>"><?= e($statuses[$risk['status']] ?? po_status_label($risk['status'])) ?></span>
            <span class="po-risk-rating po-risk-rating--<?= e($rating) ?>"><?= e(po_risk_rating_labels()[$rating]) ?> · <?= $score ?>/25</span>
            <span><?= e($categories[$risk['category']] ?? po_status_label($risk['category'])) ?></span>
            <?php if ($overdue): ?><span class="po-risk-overdue-pill">Review overdue</span><?php endif; ?>
        </div>
    </div>
    <a class="po-btn po-btn--secondary" href="<?= url('programme_officer/risks.php?edit=' . $riskId . '#riskForm') ?>"><i class="fas fa-pen"></i> Edit risk</a>
</section>

<?php foreach ($errors as $error): ?><div class="po-alert"><i class="fas fa-circle-exclamation"></i><div><?= e($error) ?></div></div><?php endforeach; ?>

<div class="po-risk-detail-grid">
    <main class="po-risk-detail-main">
        <section class="po-card">
            <div class="po-card__header"><div><h3>Risk overview</h3><p>Recorded <?= e(po_datetime($risk['created_at'])) ?><?= $risk['creator_name'] ? ' by ' . e($risk['creator_name']) : '' ?></p></div></div>
            <div class="po-card__body po-risk-overview">
                <div><h4>Description and potential effect</h4><p><?= $risk['description'] !== '' ? nl2br(e($risk['description'])) : 'No description provided.' ?></p></div>
                <div><h4>Mitigation approach</h4><p><?= $risk['mitigation_plan'] ? nl2br(e($risk['mitigation_plan'])) : 'No mitigation approach recorded.' ?></p></div>
                <div class="po-risk-facts">
                    <div><span>Likelihood</span><strong><?= (int) $risk['likelihood'] ?> — <?= e($likelihoodLevels[(int) $risk['likelihood']] ?? 'Unrated') ?></strong></div>
                    <div><span>Impact</span><strong><?= (int) $risk['impact'] ?> — <?= e($impactLevels[(int) $risk['impact']] ?? 'Unrated') ?></strong></div>
                    <div><span>Risk owner</span><strong><?= e($risk['owner_display'] ?: ($risk['owner_name'] ?: 'Unassigned')) ?></strong></div>
                    <div><span>Mitigation due</span><strong><?= e(po_date($risk['due_date'])) ?></strong></div>
                    <div><span>Next review</span><strong><?= e(po_date($risk['review_date'])) ?></strong></div>
                    <div><span>Last updated</span><strong><?= e(po_datetime($risk['updated_at'])) ?></strong></div>
                </div>
            </div>
        </section>

        <section class="po-card" id="actions">
            <div class="po-card__header"><div><h3>Corrective actions</h3><p>Assign, schedule and track the work that addresses this risk.</p></div></div>
            <?php if (!$actions): ?><div class="po-empty"><div class="po-empty__icon"><i class="fas fa-list-check"></i></div><strong>No actions recorded</strong><span>Add preventive, corrective or contingency actions to manage this risk.</span></div><?php else: ?>
            <div class="po-risk-actions">
                <?php foreach ($actions as $item): ?>
                <article class="po-risk-action">
                    <div class="po-risk-action__head">
                        <div><span class="po-risk-action__type"><?= e($actionTypes[$item['action_type']] ?? po_status_label($item['action_type'])) ?></span><h4><?= e($item['title']) ?></h4></div>
                        <span class="po-status po-status--<?= $item['status'] === 'completed' ? 'completed' : ($item['status'] === 'cancelled' ? 'neutral' : 'info') ?>"><?= e($actionStatuses[$item['status']] ?? po_status_label($item['status'])) ?></span>
                    </div>
                    <?php if (!empty($item['description'])): ?><p><?= nl2br(e($item['description'])) ?></p><?php endif; ?>
                    <div class="po-risk-action__meta"><span><i class="fas fa-user"></i> <?= e($item['owner_name'] ?: 'Unassigned') ?></span><span><i class="fas fa-calendar"></i> <?= e(po_date($item['due_date'], 'No due date')) ?></span><?php if ($item['status'] === 'completed' && $item['completed_at']): ?><span>Completed <?= e(po_datetime($item['completed_at'])) ?></span><?php endif; ?></div>
                    <details class="po-risk-action-edit"><summary>Edit action details</summary>
                        <form method="post" class="po-risk-inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="update_action"><input type="hidden" name="action_id" value="<?= (int) $item['id'] ?>">
                            <label>Title<input name="action_title" maxlength="180" required value="<?= e($item['title']) ?>"></label>
                            <label>Assigned owner<select name="action_owner_id"><option value="0">Unassigned</option><?php foreach ($staff as $member): ?><option value="<?= (int) $member['id'] ?>" <?= (int) $item['owner_id'] === (int) $member['id'] ? 'selected' : '' ?>><?= e(trim($member['first_name'] . ' ' . $member['last_name'])) ?></option><?php endforeach; ?></select></label>
                            <label>Due date<input type="date" name="action_due_date" value="<?= e($item['due_date'] ?? '') ?>"></label>
                            <label class="po-risk-action-edit__wide">Details<textarea name="action_description" rows="2" maxlength="5000"><?= e($item['description'] ?? '') ?></textarea></label>
                            <label class="po-risk-action-edit__wide">Update note<input name="comment" maxlength="5000" placeholder="Optional reason for this change"></label>
                            <button class="po-btn po-btn--secondary" type="submit">Save action</button>
                        </form>
                    </details>
                    <?php $nextStatuses = po_risk_action_transitions()[$item['status']] ?? []; if ($nextStatuses): ?>
                    <form method="post" class="po-risk-action-status"><?= csrf_field() ?><input type="hidden" name="action" value="action_status"><input type="hidden" name="action_id" value="<?= (int) $item['id'] ?>">
                        <select name="action_status" aria-label="New action status"><?php foreach ($nextStatuses as $next): ?><option value="<?= e($next) ?>"><?= e($actionStatuses[$next]) ?></option><?php endforeach; ?></select>
                        <input name="comment" maxlength="5000" placeholder="<?= in_array('cancelled', $nextStatuses, true) || in_array('in_progress', $nextStatuses, true) ? 'Note required to cancel or reopen' : 'Optional note' ?>">
                        <button class="po-btn po-btn--secondary" type="submit">Update status</button>
                    </form>
                    <?php endif; ?>
                </article>
                <?php endforeach; ?>
            </div><?php endif; ?>
            <details class="po-risk-add-action" <?= isset($_POST['action']) && $_POST['action'] === 'add_action' ? 'open' : '' ?>>
                <summary><i class="fas fa-plus"></i> Add corrective action</summary>
                <form method="post" class="po-risk-inline-form"><?= csrf_field() ?><input type="hidden" name="action" value="add_action">
                    <label>Action title<input name="action_title" maxlength="180" required value="<?= e($_POST['action_title'] ?? '') ?>" placeholder="What needs to be done?"></label>
                    <label>Action type<select name="action_type"><?php foreach ($actionTypes as $key => $label): ?><option value="<?= e($key) ?>" <?= ($_POST['action_type'] ?? 'corrective') === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
                    <label>Assigned owner<select name="action_owner_id"><option value="0">Unassigned</option><?php foreach ($staff as $member): ?><option value="<?= (int) $member['id'] ?>" <?= (int) ($_POST['action_owner_id'] ?? 0) === (int) $member['id'] ? 'selected' : '' ?>><?= e(trim($member['first_name'] . ' ' . $member['last_name'])) ?></option><?php endforeach; ?></select></label>
                    <label>Due date<input type="date" name="action_due_date" value="<?= e($_POST['action_due_date'] ?? '') ?>"></label>
                    <label class="po-risk-action-edit__wide">Details<textarea name="action_description" rows="3" maxlength="5000"><?= e($_POST['action_description'] ?? '') ?></textarea></label>
                    <button class="po-btn po-btn--primary" type="submit">Add action</button>
                </form>
            </details>
        </section>

        <section class="po-card">
            <div class="po-card__header"><div><h3>Risk history</h3><p>Changes, reviews, action tracking and notes.</p></div></div>
            <?php if (!$history): ?><div class="po-empty"><strong>No history recorded</strong></div><?php else: ?>
            <ol class="po-risk-history"><?php foreach ($history as $entry): ?>
                <li><span class="po-risk-history__dot"></span><div><strong><?= e($historyLabels[$entry['action']] ?? po_status_label($entry['action'])) ?></strong><span><?= e($entry['actor_name'] ?: 'System user') ?> · <?= e(po_datetime($entry['created_at'])) ?></span>
                    <?php if ($entry['from_value'] !== null || $entry['to_value'] !== null): ?><p><?= e((string) ($entry['from_value'] ?? '')) ?><?= $entry['from_value'] !== null && $entry['to_value'] !== null ? ' → ' : '' ?><?= e((string) ($entry['to_value'] ?? '')) ?></p><?php endif; ?>
                    <?php if (!empty($entry['comment'])): ?><p><?= nl2br(e($entry['comment'])) ?></p><?php endif; ?>
                </div></li>
            <?php endforeach; ?></ol><?php endif; ?>
            <form method="post" class="po-risk-note-form"><?= csrf_field() ?><input type="hidden" name="action" value="comment"><label for="risk-note">Add a note</label><textarea id="risk-note" name="comment" rows="3" maxlength="5000" required placeholder="Add context or a follow-up note"></textarea><button class="po-btn po-btn--secondary" type="submit">Add note</button></form>
        </section>
    </main>
    <aside class="po-risk-detail-side">
        <section class="po-card">
            <div class="po-card__header"><div><h3>Review and update status</h3><p>Record the latest assessment.</p></div></div>
            <form method="post" class="po-risk-review-form"><?= csrf_field() ?><input type="hidden" name="action" value="review">
                <label>Status<select name="new_status"><option value="<?= e($risk['status']) ?>"><?= e($statuses[$risk['status']] ?? po_status_label($risk['status'])) ?> (no change)</option><?php foreach ($allowedRiskStatuses as $next): ?><option value="<?= e($next) ?>"><?= e($statuses[$next]) ?></option><?php endforeach; ?></select></label>
                <div class="po-risk-review-form__score"><label>Likelihood<select name="likelihood"><?php foreach ($likelihoodLevels as $value => $label): ?><option value="<?= $value ?>" <?= (int) $risk['likelihood'] === $value ? 'selected' : '' ?>><?= $value ?> — <?= e($label) ?></option><?php endforeach; ?></select></label><label>Impact<select name="impact"><?php foreach ($impactLevels as $value => $label): ?><option value="<?= $value ?>" <?= (int) $risk['impact'] === $value ? 'selected' : '' ?>><?= $value ?> — <?= e($label) ?></option><?php endforeach; ?></select></label></div>
                <label>Next review date<input type="date" name="review_date" value="<?= e($risk['review_date'] ?? '') ?>"></label>
                <label>Review note<textarea name="comment" rows="3" maxlength="5000" placeholder="Required when materialising or closing"><?= e(($_POST['action'] ?? '') === 'review' ? ($_POST['comment'] ?? '') : '') ?></textarea></label>
                <button class="po-btn po-btn--primary po-btn--block" type="submit">Save review</button>
            </form>
        </section>
        <section class="po-card po-risk-score-card"><div class="po-risk-score-card__number"><?= $score ?><small>/25</small></div><strong><?= e($ratingLabels[$rating]) ?> risk</strong><span><?= e(po_risk_score_text((int) $risk['likelihood'], (int) $risk['impact'])) ?></span></section>
    </aside>
</div>
<?php require __DIR__ . '/_layout_end.php'; ?>
