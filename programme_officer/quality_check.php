<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('programme_officer');
require_once __DIR__ . '/_helpers.php';

$user = current_user();
$conn = Database::getConnection();
$officerId = (int) ($user['id'] ?? $user['user_id'] ?? 0);
$checkId = (int) (filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT) ?: 0);
if ($officerId <= 0 || $checkId <= 0) {
    http_response_code(400);
    exit('Invalid request.');
}
if (!po_qa_tables_exist($conn)) {
    http_response_code(503);
    exit('The quality assurance module is not installed.');
}

$currentPage = 'quality';
$pageTitle = 'Quality Check';
$flashes = render_flashes();
$errors = [];

$scope = po_scope($conn, 'p', 'c');
if (po_scope_mode($scope) === 'none') {
    http_response_code(403);
    exit('Access scope unavailable.');
}
$scopeCondition = po_scope_condition($scope);

$ratings = po_qa_ratings();
$categories = po_qa_categories();
$checkTypes = po_qa_check_types();
$outcomes = po_qa_outcomes();
$priorities = po_qa_priorities();
$actionStatuses = po_qa_action_statuses();

$loadCheck = static function () use ($conn, $checkId, $officerId, $scopeCondition): ?array {
    $stmt = $conn->prepare("
        SELECT q.*, p.name AS programme_name, c.name AS cohort_name,
               a.title AS activity_title, a.scheduled_date AS activity_date,
               TRIM(CONCAT_WS(' ', u.first_name, u.last_name)) AS conductor_name
        FROM programme_qa_checks q
        INNER JOIN programmes p ON p.id = q.programme_id
        LEFT JOIN cohorts c ON c.id = q.cohort_id
        LEFT JOIN programme_activities a ON a.id = q.activity_id
        LEFT JOIN users u ON u.id = q.conducted_by
        WHERE q.id = ? AND {$scopeCondition}
        LIMIT 1
    ");
    if (!$stmt) {
        throw new RuntimeException('Unable to prepare check query: ' . $conn->error);
    }
    $stmt->bind_param('ii', $checkId, $officerId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();
    return $row;
};
$loadItems = static function () use ($conn, $checkId): array {
    $stmt = $conn->prepare("
        SELECT i.*, s.description AS standard_description
        FROM programme_qa_check_items i
        LEFT JOIN programme_qa_standards s ON s.id = i.standard_id
        WHERE i.check_id = ?
        ORDER BY i.category, i.id
    ");
    if (!$stmt) {
        throw new RuntimeException('Unable to prepare items query: ' . $conn->error);
    }
    $stmt->bind_param('i', $checkId);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
};

$check = $loadCheck();
if (!$check) {
    http_response_code(404);
    exit('Quality check not found or you do not have permission to access it.');
}
$items = $loadItems();
$itemIds = array_map('intval', array_column($items, 'id'));
$staff = po_qa_staff($conn);
$staffIds = array_map('intval', array_column($staff, 'id'));
$self = 'programme_officer/quality_check.php?id=' . $checkId;
$ref = po_qa_reference($checkId);

/* ---------------------------------------------------------------- POST */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    if (!validate_csrf()) {
        $errors[] = 'Your session validation failed. Refresh the page and try again.';
    }

    if (!$errors && in_array($action, ['save', 'complete'], true)) {
        $postRating = is_array($_POST['rating'] ?? null) ? $_POST['rating'] : [];
        $postNotes = is_array($_POST['notes'] ?? null) ? $_POST['notes'] : [];
        $summary = trim((string) ($_POST['summary'] ?? ''));
        if ($check['status'] !== 'draft') {
            $errors[] = 'This check is already completed and can no longer be edited.';
        }
        if (mb_strlen($summary) > 5000) {
            $errors[] = 'The summary must be 5,000 characters or fewer.';
        }
        $updates = [];
        foreach ($items as $item) {
            $id = (int) $item['id'];
            $rating = (string) ($postRating[$id] ?? '');
            $note = trim((string) ($postNotes[$id] ?? ''));
            if ($rating !== '' && !isset($ratings[$rating])) {
                $errors[] = 'Invalid rating supplied.';
                break;
            }
            if (mb_strlen($note) > 1000) {
                $errors[] = 'Evidence notes must be 1,000 characters or fewer.';
                break;
            }
            if ($action === 'complete') {
                if ($rating === '') {
                    $errors[] = 'Rate every standard before completing the check: "' . $item['standard_title'] . '" is unrated.';
                    break;
                }
                if ($rating === 'not_met' && $note === '') {
                    $errors[] = 'Record evidence for "' . $item['standard_title'] . '" because it was rated Not met.';
                    break;
                }
            }
            $updates[$id] = ['rating' => $rating === '' ? null : $rating, 'notes' => $note !== '' ? $note : null, 'is_critical' => (int) $item['is_critical']];
        }
        $score = po_qa_score($updates);
        if ($action === 'complete' && !$errors) {
            if ($score['pct'] === null) {
                $errors[] = 'At least one standard must be applicable to complete the check.';
            }
            if ($summary === '') {
                $errors[] = 'Add an overall summary of findings before completing the check.';
            }
        }

        if (!$errors) {
            $conn->begin_transaction();
            try {
                $q = $conn->prepare('UPDATE programme_qa_check_items SET rating = ?, notes = ? WHERE id = ? AND check_id = ?');
                if (!$q) {
                    throw new RuntimeException($conn->error);
                }
                foreach ($updates as $id => $u) {
                    $q->bind_param('ssii', $u['rating'], $u['notes'], $id, $checkId);
                    if (!$q->execute()) {
                        throw new RuntimeException($q->error);
                    }
                }
                $q->close();

                $summaryValue = $summary !== '' ? $summary : null;
                if ($action === 'complete') {
                    $outcome = po_qa_outcome($score['pct'], $score['critical_failed']);
                    $q = $conn->prepare("
                        UPDATE programme_qa_checks
                        SET summary = ?, status = 'completed', score_pct = ?, overall_rating = ?, completed_at = NOW()
                        WHERE id = ? AND status = 'draft'
                    ");
                    if (!$q) {
                        throw new RuntimeException($conn->error);
                    }
                    $pct = $score['pct'];
                    $q->bind_param('sisi', $summaryValue, $pct, $outcome, $checkId);
                } else {
                    $q = $conn->prepare("UPDATE programme_qa_checks SET summary = ? WHERE id = ? AND status = 'draft'");
                    if (!$q) {
                        throw new RuntimeException($conn->error);
                    }
                    $q->bind_param('si', $summaryValue, $checkId);
                }
                if (!$q->execute()) {
                    throw new RuntimeException($q->error);
                }
                $changed = $q->affected_rows;
                $q->close();
                if ($action === 'complete' && $changed < 1) {
                    throw new RuntimeException('The check was already completed.');
                }
                $conn->commit();
            } catch (Throwable $ex) {
                $conn->rollback();
                error_log('[QA] save check failed: ' . $ex->getMessage());
                $errors[] = 'The check could not be saved. Please try again.';
            }
            if (!$errors) {
                if ($action === 'complete') {
                    po_qa_audit($conn, $officerId, 'qa_check_completed', 'Completed quality check ' . $ref . ' (' . $score['pct'] . '%)', $checkId, 'programme_qa_check');
                    set_flash('success', 'Check completed', 'Score ' . $score['pct'] . '% — ' . strtolower($outcomes[po_qa_outcome($score['pct'], $score['critical_failed'])]) . '. Add corrective actions for any gaps.');
                } else {
                    set_flash('success', 'Draft saved', 'Your ratings were saved. Complete the check when every standard is rated.');
                }
                safe_redirect($self);
            }
        }
    } elseif (!$errors && $action === 'delete_draft') {
        if ($check['status'] !== 'draft') {
            $errors[] = 'Only draft checks can be deleted.';
        } else {
            $conn->begin_transaction();
            try {
                foreach (['DELETE FROM programme_qa_check_items WHERE check_id = ?', "DELETE FROM programme_qa_checks WHERE id = ? AND status = 'draft'"] as $sql) {
                    $q = $conn->prepare($sql);
                    if (!$q) {
                        throw new RuntimeException($conn->error);
                    }
                    $q->bind_param('i', $checkId);
                    if (!$q->execute()) {
                        throw new RuntimeException($q->error);
                    }
                    $q->close();
                }
                $conn->commit();
                po_qa_audit($conn, $officerId, 'qa_check_deleted', 'Deleted draft quality check ' . $ref, $checkId, 'programme_qa_check');
                set_flash('success', 'Draft deleted', $ref . ' was removed.');
                safe_redirect('programme_officer/quality.php');
            } catch (Throwable $ex) {
                $conn->rollback();
                error_log('[QA] delete draft failed: ' . $ex->getMessage());
                $errors[] = 'The draft could not be deleted.';
            }
        }
    } elseif (!$errors && $action === 'add_action') {
        $title = trim((string) ($_POST['action_title'] ?? ''));
        $description = trim((string) ($_POST['action_description'] ?? ''));
        $priority = (string) ($_POST['priority'] ?? 'medium');
        $ownerId = (int) ($_POST['owner_id'] ?? 0);
        $due = trim((string) ($_POST['due_date'] ?? ''));
        $itemId = (int) ($_POST['item_id'] ?? 0);
        if ($check['status'] !== 'completed') {
            $errors[] = 'Complete the check before adding corrective actions.';
        }
        if ($title === '' || mb_strlen($title) > 190) {
            $errors[] = 'Enter an action title (maximum 190 characters).';
        }
        if (mb_strlen($description) > 5000) {
            $errors[] = 'The description must be 5,000 characters or fewer.';
        }
        if (!isset($priorities[$priority])) {
            $errors[] = 'Choose a valid priority.';
        }
        if ($ownerId > 0 && !in_array($ownerId, $staffIds, true)) {
            $errors[] = 'Assign the action to an active staff member.';
        }
        if ($due !== '') {
            $d = DateTime::createFromFormat('!Y-m-d', $due);
            if (!$d || $d->format('Y-m-d') !== $due) {
                $errors[] = 'Choose a valid due date.';
            }
        }
        if ($itemId > 0 && !in_array($itemId, $itemIds, true)) {
            $errors[] = 'Choose a standard from this check.';
        }
        if (!$errors) {
            $itemValue = $itemId > 0 ? $itemId : null;
            $cohortValue = $check['cohort_id'] !== null ? (int) $check['cohort_id'] : null;
            $programmeId = (int) $check['programme_id'];
            $ownerValue = $ownerId > 0 ? $ownerId : null;
            $dueValue = $due !== '' ? $due : null;
            $descValue = $description !== '' ? $description : null;
            $q = $conn->prepare("
                INSERT INTO programme_qa_actions
                    (check_id, item_id, programme_id, cohort_id, title, description, priority, owner_id, due_date, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $saved = false;
            $newId = 0;
            if ($q) {
                $q->bind_param('iiiisssisi', $checkId, $itemValue, $programmeId, $cohortValue, $title, $descValue, $priority, $ownerValue, $dueValue, $officerId);
                $saved = $q->execute();
                $newId = (int) $conn->insert_id;
                $q->close();
            }
            if ($saved) {
                po_qa_audit($conn, $officerId, 'qa_action_created', 'Added corrective action "' . $title . '" to ' . $ref, $newId, 'programme_qa_action');
                set_flash('success', 'Corrective action added', 'Track it under Corrective actions.');
                safe_redirect($self . '#actions');
            }
            $errors[] = 'The corrective action could not be saved.';
        }
    } elseif (!$errors) {
        $errors[] = 'Unknown action.';
    }

    $check = $loadCheck() ?: $check;
    if ($check['status'] === 'draft') {
        // Redisplay what was submitted when a save failed.
        $postRating = is_array($_POST['rating'] ?? null) ? $_POST['rating'] : [];
        $postNotes = is_array($_POST['notes'] ?? null) ? $_POST['notes'] : [];
        foreach ($items as &$item) {
            $id = (int) $item['id'];
            if (isset($postRating[$id])) {
                $item['rating'] = (string) $postRating[$id] === '' ? null : (string) $postRating[$id];
            }
            if (isset($postNotes[$id])) {
                $item['notes'] = (string) $postNotes[$id];
            }
        }
        unset($item);
        if (isset($_POST['summary'])) {
            $check['summary'] = (string) $_POST['summary'];
        }
    }
}

/* ------------------------------------------------------------ actions list */
$actions = [];
$stmt = $conn->prepare("
    SELECT x.*, TRIM(CONCAT_WS(' ', u.first_name, u.last_name)) AS owner_name, i.standard_title
    FROM programme_qa_actions x
    LEFT JOIN users u ON u.id = x.owner_id
    LEFT JOIN programme_qa_check_items i ON i.id = x.item_id
    WHERE x.check_id = ?
    ORDER BY (x.status IN ('completed','cancelled')) ASC, x.due_date IS NULL, x.due_date ASC, x.id DESC
");
if ($stmt) {
    $stmt->bind_param('i', $checkId);
    $stmt->execute();
    $actions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}
$actionedItems = [];
foreach ($actions as $x) {
    if ($x['item_id'] !== null && $x['status'] !== 'cancelled') {
        $actionedItems[(int) $x['item_id']] = true;
    }
}
$needsAction = array_values(array_filter($items, static function (array $i) use ($actionedItems): bool {
    return in_array($i['rating'], ['not_met', 'partial'], true) && !isset($actionedItems[(int) $i['id']]);
}));

$isDraft = $check['status'] === 'draft';
$score = po_qa_score($items);
$liveOutcome = po_qa_outcome($score['pct'], $score['critical_failed']);
$preItem = (int) ($_GET['item'] ?? 0);

require __DIR__ . '/_layout_start.php';
?>
<link rel="stylesheet" href="<?= url('programme_officer/quality.css') ?>?v=1">

<div class="po-breadcrumb"><a href="<?= url('programme_officer/quality.php') ?>">Quality Assurance</a><i class="fas fa-chevron-right"></i><span><?= e($ref) ?></span></div>

<section class="po-detail-hero">
    <div>
        <span class="po-detail-hero__eyebrow"><?= e($ref) ?> · <?= e($check['programme_name']) ?> · <?= e($check['cohort_name'] ?: 'Programme-wide') ?></span>
        <h2><?= e($checkTypes[$check['check_type']] ?? 'Quality check') ?><?= $check['activity_title'] ? ' — ' . e($check['activity_title']) : '' ?></h2>
        <div class="po-detail-hero__meta">
            <?php if ($isDraft): ?><span class="po-status po-status--warning">Draft</span>
            <?php else: ?><span class="po-status po-status--<?= e(po_qa_outcome_class($check['overall_rating'])) ?>"><?= e($outcomes[$check['overall_rating']] ?? 'Completed') ?></span><?php endif; ?>
            <span><i class="fas fa-calendar"></i> <?= e(po_date($check['check_date'])) ?></span>
            <span><i class="fas fa-user"></i> <?= e($check['conductor_name'] ?: '—') ?></span>
            <?php if ($check['activity_date']): ?><span><i class="fas fa-calendar-check"></i> Activity on <?= e(po_date($check['activity_date'])) ?></span><?php endif; ?>
        </div>
    </div>
</section>

<?php foreach ($errors as $error): ?>
    <div class="po-alert"><i class="fas fa-circle-exclamation"></i><div><strong><?= e($error) ?></strong></div></div>
<?php endforeach; ?>

<?php if (!$isDraft): ?>
<section class="po-stats po-stats--4">
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--blue"><i class="fas fa-percent"></i></span><strong><?= $check['score_pct'] === null ? '—' : (int) $check['score_pct'] . '%' ?></strong><span>Quality score</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--green"><i class="fas fa-circle-check"></i></span><strong><?= count(array_filter($items, static fn(array $i): bool => $i['rating'] === 'met')) ?> / <?= (int) $score['rated'] ?></strong><span>Standards fully met</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--orange"><i class="fas fa-triangle-exclamation"></i></span><strong><?= count(array_filter($items, static fn(array $i): bool => in_array($i['rating'], ['partial', 'not_met'], true))) ?></strong><span>Gaps identified</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--purple"><i class="fas fa-list-check"></i></span><strong><?= count(array_filter($actions, static fn(array $x): bool => in_array($x['status'], ['open', 'in_progress'], true))) ?></strong><span>Open corrective actions</span></article>
</section>
<?php endif; ?>

<form method="post" class="po-card" id="checkForm" action="<?= url($self) ?>">
    <?= csrf_field() ?>
    <div class="po-card__header"><div><h3>Standards assessment</h3><p><?= $isDraft ? 'Rate each standard. Evidence is required for "Not met". Not applicable items are excluded from the score.' : 'Completed ' . e(po_datetime($check['completed_at'])) . '. Completed checks are a locked record.' ?></p></div></div>
    <div class="po-table-wrap">
        <table class="po-table po-att-table po-qa-checklist">
            <thead><tr><th>Standard</th><th>Rating</th><th><?= $isDraft ? 'Evidence / notes' : 'Evidence' ?></th><?php if (!$isDraft): ?><th></th><?php endif; ?></tr></thead>
            <tbody>
            <?php foreach ($items as $item): $id = (int) $item['id']; ?>
                <tr>
                    <td>
                        <strong><?= e($item['standard_title']) ?></strong><?php if ((int) $item['is_critical']): ?><span class="po-qa-crit">CRITICAL</span><?php endif; ?>
                        <?php if (!empty($item['standard_description'])): ?><span class="po-qa-desc"><?= e($item['standard_description']) ?></span><?php endif; ?>
                        <span class="po-qa-cat"><?= e($categories[$item['category']] ?? $item['category']) ?></span>
                    </td>
                    <?php if ($isDraft): ?>
                        <td><select class="po-qa-rating" name="rating[<?= $id ?>]" data-critical="<?= (int) $item['is_critical'] ?>" aria-label="Rating for <?= e($item['standard_title']) ?>">
                            <option value="">Not rated</option>
                            <?php foreach ($ratings as $k => $l): ?><option value="<?= e($k) ?>" <?= (string) $item['rating'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                        </select></td>
                        <td><input type="text" name="notes[<?= $id ?>]" maxlength="1000" value="<?= e((string) ($item['notes'] ?? '')) ?>" placeholder="What did you observe?" aria-label="Evidence for <?= e($item['standard_title']) ?>"></td>
                    <?php else: ?>
                        <td><span class="po-status po-status--<?= e(po_qa_rating_class($item['rating'])) ?>"><?= e($ratings[$item['rating']] ?? '—') ?></span></td>
                        <td><?= e((string) ($item['notes'] ?? '')) ?: '—' ?></td>
                        <td class="po-table__action"><?php if (in_array($item['rating'], ['partial', 'not_met'], true)): ?>
                            <?php if (isset($actionedItems[$id])): ?><span class="po-table-sub">Action raised</span><?php else: ?><a class="po-btn po-btn--secondary po-btn--sm" href="<?= url($self . '&item=' . $id . '#actionForm') ?>">Add action</a><?php endif; ?>
                        <?php endif; ?></td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?php if ($isDraft): ?>
        <div class="po-qa-tally" id="qaTally"><span>Score: <strong id="qaScore">—</strong></span><span id="qaRated"></span><span id="qaCritical" hidden class="po-status po-status--danger">Critical standard not met</span></div>
        <div class="po-issue-form" style="padding:16px 18px 6px">
            <label for="qaSummary">Overall summary of findings <span>(required to complete)</span></label>
            <textarea id="qaSummary" name="summary" rows="3" maxlength="5000" placeholder="Key strengths, concerns and recommended follow-up"><?= e((string) ($check['summary'] ?? '')) ?></textarea>
        </div>
        <div class="po-att-actions">
            <button class="po-btn po-btn--secondary" type="submit" name="action" value="save"><i class="fas fa-floppy-disk"></i> Save draft</button>
            <button class="po-btn po-btn--primary" type="submit" name="action" value="complete" onclick="return confirm('Complete this check? It becomes a locked record and the score is calculated.');"><i class="fas fa-circle-check"></i> Complete check</button>
            <button class="po-btn po-btn--secondary" type="submit" name="action" value="delete_draft" formnovalidate onclick="return confirm('Delete this draft check? This cannot be undone.');"><i class="fas fa-trash"></i> Delete draft</button>
        </div>
    <?php elseif (!empty($check['summary'])): ?>
        <div class="po-qa-needs-action"><strong>Summary:</strong> <?= nl2br(e($check['summary'])) ?></div>
    <?php endif; ?>
</form>

<?php if (!$isDraft): ?>
<div class="po-issue-layout" style="margin-top:18px" id="actions">
    <div class="po-issue-main">
        <section class="po-card">
            <div class="po-card__header"><div><h3>Corrective actions</h3><p>Actions raised from this check. Update their status under <a href="<?= url('programme_officer/quality_actions.php?check_id=' . $checkId . '&status=all') ?>">Corrective actions</a>.</p></div></div>
            <?php if ($needsAction): ?>
                <p class="po-qa-needs-action"><i class="fas fa-triangle-exclamation"></i> <?= count($needsAction) ?> gap<?= count($needsAction) === 1 ? '' : 's' ?> without a corrective action: <?= e(implode('; ', array_map(static fn(array $i): string => $i['standard_title'], $needsAction))) ?>.</p>
            <?php endif; ?>
            <?php if (!$actions): ?>
                <div class="po-empty"><div class="po-empty__icon"><i class="fas fa-list-check"></i></div><strong>No corrective actions</strong><span><?= $needsAction ? 'Raise an action for each gap using the form.' : 'No gaps were identified, so none are required.' ?></span></div>
            <?php else: ?>
                <div class="po-activity-list">
                    <?php foreach ($actions as $x): $overdue = po_qa_action_overdue($x); ?>
                        <article class="po-activity">
                            <div class="po-activity__icon"><i class="fas fa-screwdriver-wrench"></i></div>
                            <div class="po-activity__body">
                                <div class="po-activity__title"><strong><?= e($x['title']) ?></strong><span class="po-status po-status--<?= e(po_qa_action_status_class($x['status'])) ?>"><?= e($actionStatuses[$x['status']] ?? $x['status']) ?></span></div>
                                <?php if (!empty($x['description'])): ?><p><?= nl2br(e($x['description'])) ?></p><?php endif; ?>
                                <?php if (!empty($x['standard_title'])): ?><p class="po-table-sub">Standard: <?= e($x['standard_title']) ?></p><?php endif; ?>
                                <?php if (!empty($x['outcome'])): ?><p><strong>Outcome:</strong> <?= nl2br(e($x['outcome'])) ?></p><?php endif; ?>
                                <div class="po-activity__meta">
                                    <span><i class="fas fa-flag"></i> <?= e($priorities[$x['priority']] ?? $x['priority']) ?></span>
                                    <span><i class="fas fa-user"></i> <?= e($x['owner_name'] ?: 'Unassigned') ?></span>
                                    <span><i class="fas fa-calendar"></i> <?= !empty($x['due_date']) ? 'Due ' . e(po_date($x['due_date'])) : 'No due date' ?><?= $overdue ? ' (overdue)' : '' ?></span>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
    <aside class="po-issue-side">
        <section class="po-card" id="actionForm">
            <div class="po-card__header"><div><h3>Add corrective action</h3><p>Assign an owner and a deadline.</p></div></div>
            <form method="post" class="po-issue-form" action="<?= url($self) ?>#actions">
                <?= csrf_field() ?><input type="hidden" name="action" value="add_action">
                <label for="actItem">Related standard <span>(optional)</span></label>
                <select id="actItem" name="item_id">
                    <option value="0">General / whole check</option>
                    <?php foreach ($items as $i): if (!in_array($i['rating'], ['partial', 'not_met'], true)) continue; ?>
                        <option value="<?= (int) $i['id'] ?>" <?= (int) ($_POST['item_id'] ?? $preItem) === (int) $i['id'] ? 'selected' : '' ?>><?= e($i['standard_title']) ?> (<?= e($ratings[$i['rating']]) ?>)</option>
                    <?php endforeach; ?>
                </select>
                <label for="actTitle">Action</label>
                <input id="actTitle" name="action_title" maxlength="190" required value="<?= e((string) ($_POST['action_title'] ?? '')) ?>" placeholder="What must be done?">
                <label for="actDesc">Details <span>(optional)</span></label>
                <textarea id="actDesc" name="action_description" rows="3" maxlength="5000"><?= e((string) ($_POST['action_description'] ?? '')) ?></textarea>
                <label for="actPriority">Priority</label>
                <select id="actPriority" name="priority"><?php foreach ($priorities as $k => $l): ?><option value="<?= e($k) ?>" <?= (($_POST['priority'] ?? 'medium') === $k) ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
                <label for="actOwner">Owner</label>
                <select id="actOwner" name="owner_id"><option value="0">Unassigned</option>
                    <?php foreach ($staff as $s): ?><option value="<?= (int) $s['id'] ?>" <?= (int) ($_POST['owner_id'] ?? 0) === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['first_name'] . ' ' . $s['last_name'] . ' — ' . $s['role_name']) ?></option><?php endforeach; ?>
                </select>
                <label for="actDue">Due date <span>(optional)</span></label>
                <input id="actDue" type="date" name="due_date" value="<?= e((string) ($_POST['due_date'] ?? '')) ?>">
                <button class="po-btn po-btn--primary" type="submit"><i class="fas fa-plus"></i> Add action</button>
            </form>
        </section>
    </aside>
</div>
<?php endif; ?>

<?php if ($isDraft): ?>
<script>
(function () {
    var selects = document.querySelectorAll('.po-qa-rating');
    var scoreEl = document.getElementById('qaScore');
    var ratedEl = document.getElementById('qaRated');
    var critEl = document.getElementById('qaCritical');
    function update() {
        var pts = 0, rated = 0, unrated = 0, crit = false;
        selects.forEach(function (s) {
            var v = s.value;
            if (v === '') { unrated++; return; }
            if (v === 'na') return;
            rated++;
            pts += v === 'met' ? 1 : (v === 'partial' ? 0.5 : 0);
            if (v === 'not_met' && s.getAttribute('data-critical') === '1') crit = true;
        });
        scoreEl.textContent = rated > 0 ? Math.round(pts / rated * 100) + '%' : '—';
        ratedEl.textContent = rated + ' rated · ' + unrated + ' still to rate';
        critEl.hidden = !crit;
    }
    selects.forEach(function (s) { s.addEventListener('change', update); });
    update();
})();
</script>
<?php endif; ?>
<?php require __DIR__ . '/_layout_end.php'; ?>
