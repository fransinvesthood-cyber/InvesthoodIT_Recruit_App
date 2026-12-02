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

$currentPage = 'risks';
$pageTitle = 'Programme Risks';
$flashes = render_flashes();
$errors = [];
$scope = po_scope($conn, 'p', 'c');
$scopeMode = po_scope_mode($scope);
$scopeCondition = po_scope_condition($scope);
$moduleReady = po_risk_tables_exist($conn);
$categories = po_risk_categories();
$statuses = po_risk_statuses();
$ratingLabels = po_risk_rating_labels();
$staff = po_risk_staff($conn);
$staffNames = [];
foreach ($staff as $member) {
    $staffNames[(int) $member['id']] = trim($member['first_name'] . ' ' . $member['last_name']);
}

$programmes = [];
$cohorts = [];
if ($scopeMode !== 'none') {
    $stmt = $conn->prepare("
        SELECT DISTINCT p.id, p.name
        FROM programmes p
        LEFT JOIN cohorts c ON c.programme_id = p.id
        WHERE {$scopeCondition}
        ORDER BY p.name
    ");
    if ($stmt) {
        $stmt->bind_param('i', $officerId);
        $stmt->execute();
        $programmes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    } else {
        $errors[] = 'Programmes could not be loaded.';
    }
    $stmt = $conn->prepare("
        SELECT c.id, c.name, c.programme_id, p.name AS programme_name
        FROM cohorts c
        INNER JOIN programmes p ON p.id = c.programme_id
        WHERE {$scopeCondition}
        ORDER BY p.name, c.name
    ");
    if ($stmt) {
        $stmt->bind_param('i', $officerId);
        $stmt->execute();
        $cohorts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    } else {
        $errors[] = 'Cohorts could not be loaded.';
    }
}

$form = [
    'id' => 0, 'programme_id' => 0, 'cohort_id' => 0, 'title' => '',
    'description' => '', 'category' => 'delivery', 'likelihood' => 3,
    'impact' => 3, 'mitigation_plan' => '', 'owner_id' => 0,
    'due_date' => '', 'review_date' => '',
];
$editId = (int) ($_GET['edit'] ?? 0);
if ($moduleReady && $editId > 0) {
    $stmt = $conn->prepare("
        SELECT r.*
        FROM programme_risks r
        INNER JOIN programmes p ON p.id = r.programme_id
        LEFT JOIN cohorts c ON c.id = r.cohort_id
        WHERE r.id = ? AND {$scopeCondition}
        LIMIT 1
    ");
    if ($stmt) {
        $stmt->bind_param('ii', $editId, $officerId);
        $stmt->execute();
        $found = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($found) {
            $form = array_merge($form, $found);
            $form['id'] = (int) $found['id'];
            $form['owner_id'] = (int) ($found['owner_id'] ?? 0);
            if ($form['owner_id'] === 0 && !empty($found['owner_name'])) {
                $form['owner_id'] = -1;
            }
            if ($form['category'] !== '' && !isset($categories[$form['category']])) {
                $categories[$form['category']] = $form['category'];
            }
        } else {
            http_response_code(404);
            exit('Risk not found or you do not have permission to access it.');
        }
    } else {
        $errors[] = 'The risk could not be loaded for editing.';
    }
}

if ($moduleReady && $scopeMode !== 'none' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['title', 'description', 'category', 'mitigation_plan', 'due_date', 'review_date'] as $field) {
        $form[$field] = trim((string) ($_POST[$field] ?? ''));
    }
    foreach (['programme_id', 'cohort_id', 'likelihood', 'impact', 'owner_id'] as $field) {
        $form[$field] = (int) ($_POST[$field] ?? 0);
    }
    $form['id'] = (int) ($_POST['risk_id'] ?? 0);

    if (!validate_csrf()) {
        $errors[] = 'Your session validation failed. Refresh the page and try again.';
    }
    if ($form['title'] === '' || mb_strlen($form['title']) > 180) {
        $errors[] = 'Enter a risk title (maximum 180 characters).';
    }
    if (mb_strlen($form['description']) > 5000 || mb_strlen($form['mitigation_plan']) > 5000) {
        $errors[] = 'Description and mitigation plan must each be 5,000 characters or fewer.';
    }
    if (!isset($categories[$form['category']])) {
        $errors[] = 'Choose a valid risk category.';
    }
    if ($form['likelihood'] < 1 || $form['likelihood'] > 5 || $form['impact'] < 1 || $form['impact'] > 5) {
        $errors[] = 'Likelihood and impact must each be between 1 and 5.';
    }
    foreach (['due_date' => 'mitigation due date', 'review_date' => 'review date'] as $field => $label) {
        if ($form[$field] !== '') {
            $date = DateTime::createFromFormat('!Y-m-d', $form[$field]);
            if (!$date || $date->format('Y-m-d') !== $form[$field]) {
                $errors[] = 'Choose a valid ' . $label . '.';
            }
        }
    }
    if ($form['programme_id'] <= 0) {
        $errors[] = 'Select a programme.';
    }
    if ($scopeMode === 'cohort' && $form['cohort_id'] <= 0) {
        $errors[] = 'Select a cohort assigned to your Programme Officer account.';
    }
    if ($form['owner_id'] > 0 && !isset($staffNames[$form['owner_id']])) {
        $errors[] = 'Choose an active staff member as the risk owner.';
    }
    if ($form['owner_id'] < 0 && ($form['id'] <= 0 || empty($form['owner_name']))) {
        $errors[] = 'Choose an active staff member as the risk owner.';
    }

    if ($form['programme_id'] > 0) {
        $stmt = $conn->prepare("
            SELECT p.id
            FROM programmes p
            LEFT JOIN cohorts c ON c.programme_id = p.id
            WHERE p.id = ? AND {$scopeCondition}
            LIMIT 1
        ");
        $inScope = false;
        if ($stmt) {
            $stmt->bind_param('ii', $form['programme_id'], $officerId);
            $stmt->execute();
            $inScope = (bool) $stmt->get_result()->fetch_assoc();
            $stmt->close();
        }
        if (!$inScope) {
            $errors[] = 'Choose a programme within your permitted scope.';
        }
    }
    if ($form['cohort_id'] > 0) {
        $stmt = $conn->prepare("
            SELECT c.id
            FROM cohorts c
            INNER JOIN programmes p ON p.id = c.programme_id
            WHERE c.id = ? AND c.programme_id = ? AND {$scopeCondition}
            LIMIT 1
        ");
        $inScope = false;
        if ($stmt) {
            $stmt->bind_param('iii', $form['cohort_id'], $form['programme_id'], $officerId);
            $stmt->execute();
            $inScope = (bool) $stmt->get_result()->fetch_assoc();
            $stmt->close();
        }
        if (!$inScope) {
            $errors[] = 'Choose a cohort from the selected programme and your permitted scope.';
        }
    }
    if ($form['id'] > 0) {
        $stmt = $conn->prepare("
            SELECT r.id
            FROM programme_risks r
            INNER JOIN programmes p ON p.id = r.programme_id
            LEFT JOIN cohorts c ON c.id = r.cohort_id
            WHERE r.id = ? AND {$scopeCondition}
            LIMIT 1
        ");
        $inScope = false;
        if ($stmt) {
            $stmt->bind_param('ii', $form['id'], $officerId);
            $stmt->execute();
            $inScope = (bool) $stmt->get_result()->fetch_assoc();
            $stmt->close();
        }
        if (!$inScope) {
            $errors[] = 'You cannot edit a risk outside your permitted scope.';
        }
    }

    if (!$errors) {
        $cohortId = $form['cohort_id'] > 0 ? $form['cohort_id'] : null;
        $ownerId = $form['owner_id'] > 0 ? $form['owner_id'] : null;
        $ownerName = $ownerId !== null
            ? $staffNames[$ownerId]
            : ($form['owner_id'] === -1 ? (string) $form['owner_name'] : null);
        $dueDate = $form['due_date'] !== '' ? $form['due_date'] : null;
        $reviewDate = $form['review_date'] !== '' ? $form['review_date'] : null;
        $riskId = $form['id'];

        $conn->begin_transaction();
        try {
            if ($riskId > 0) {
                $stmt = $conn->prepare("
                    UPDATE programme_risks
                    SET programme_id = ?, cohort_id = ?, title = ?, description = ?, category = ?,
                        likelihood = ?, impact = ?, mitigation_plan = ?, owner_name = ?, owner_id = ?,
                        due_date = ?, review_date = ?
                    WHERE id = ?
                ");
                if (!$stmt) {
                    throw new RuntimeException($conn->error);
                }
                $stmt->bind_param(
                    'iisssiississi',
                    $form['programme_id'], $cohortId, $form['title'], $form['description'], $form['category'],
                    $form['likelihood'], $form['impact'], $form['mitigation_plan'], $ownerName, $ownerId,
                    $dueDate, $reviewDate, $riskId
                );
                $historyAction = 'updated';
                $historyComment = 'Risk details updated.';
            } else {
                $stmt = $conn->prepare("
                    INSERT INTO programme_risks
                        (programme_id, cohort_id, title, description, category, likelihood, impact,
                         mitigation_plan, owner_name, owner_id, due_date, review_date, status, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'identified', ?)
                ");
                if (!$stmt) {
                    throw new RuntimeException($conn->error);
                }
                $stmt->bind_param(
                    'iisssiississi',
                    $form['programme_id'], $cohortId, $form['title'], $form['description'], $form['category'],
                    $form['likelihood'], $form['impact'], $form['mitigation_plan'], $ownerName, $ownerId,
                    $dueDate, $reviewDate, $officerId
                );
                $historyAction = 'identified';
                $historyComment = $form['description'] !== '' ? $form['description'] : null;
            }
            if (!$stmt->execute()) {
                $error = $stmt->error;
                $stmt->close();
                throw new RuntimeException($error);
            }
            if ($riskId <= 0) {
                $riskId = (int) $conn->insert_id;
            }
            $stmt->close();
            po_risk_log($conn, $riskId, $officerId, $historyAction, null, null, $historyComment);
            $conn->commit();
        } catch (Throwable $exception) {
            $conn->rollback();
            error_log('[Risks] save failed: ' . $exception->getMessage());
            $errors[] = 'The risk could not be saved. Check the database migration and try again.';
        }
        if (!$errors) {
            po_risk_audit($conn, $officerId, $historyAction, $historyAction === 'identified'
                ? 'Identified risk: ' . $form['title']
                : 'Updated risk: ' . $form['title'], $riskId);
            set_flash('success', $historyAction === 'identified' ? 'Risk recorded' : 'Risk updated', po_risk_reference($riskId) . ' has been saved.');
            safe_redirect('programme_officer/risk_view.php?id=' . $riskId);
        }
    }
}

$search = trim((string) ($_GET['search'] ?? ''));
$filterStatus = (string) ($_GET['status'] ?? '');
$filterCategory = (string) ($_GET['category'] ?? '');
$filterRating = (string) ($_GET['rating'] ?? '');
$filterProgramme = (int) ($_GET['programme_id'] ?? 0);
$filterOverdue = !empty($_GET['overdue']);
$rows = [];
$stats = ['total' => 0, 'open' => 0, 'critical' => 0, 'overdue' => 0];

if ($moduleReady && $scopeMode !== 'none') {
    $stmt = $conn->prepare("
        SELECT COUNT(*) AS total,
               COALESCE(SUM(r.status IN ('identified','open','mitigating','monitoring')), 0) AS open_count,
               COALESCE(SUM(r.likelihood * r.impact >= 17 AND r.status IN ('identified','open','mitigating','monitoring')), 0) AS critical_count,
               COALESCE(SUM(r.status IN ('identified','open','mitigating','monitoring')
                   AND r.review_date IS NOT NULL AND r.review_date < CURDATE()), 0) AS overdue_count
        FROM programme_risks r
        INNER JOIN programmes p ON p.id = r.programme_id
        LEFT JOIN cohorts c ON c.id = r.cohort_id
        WHERE {$scopeCondition}
    ");
    if ($stmt) {
        $stmt->bind_param('i', $officerId);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();
        $stats = [
            'total' => (int) ($result['total'] ?? 0),
            'open' => (int) ($result['open_count'] ?? 0),
            'critical' => (int) ($result['critical_count'] ?? 0),
            'overdue' => (int) ($result['overdue_count'] ?? 0),
        ];
    }

    $where = [$scopeCondition];
    $params = [$officerId];
    $bindTypes = 'i';
    if ($search !== '') {
        $where[] = '(r.title LIKE ? OR r.description LIKE ? OR p.name LIKE ? OR r.id = ?)';
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like, (int) preg_replace('/\D+/', '', $search));
        $bindTypes .= 'sssi';
    }
    if (isset($statuses[$filterStatus])) {
        if ($filterStatus === 'identified') {
            $where[] = "r.status IN ('identified','open')";
        } elseif ($filterStatus === 'closed') {
            $where[] = "r.status IN ('closed','resolved','accepted')";
        } else {
            $where[] = 'r.status = ?';
            $params[] = $filterStatus;
            $bindTypes .= 's';
        }
    }
    if (isset($categories[$filterCategory])) {
        $where[] = 'r.category = ?';
        $params[] = $filterCategory;
        $bindTypes .= 's';
    }
    if ($filterRating !== '' && isset($ratingLabels[$filterRating])) {
        [$minimum, $maximum] = po_risk_rating_range($filterRating);
        $where[] = '(r.likelihood * r.impact) BETWEEN ? AND ?';
        $params[] = $minimum;
        $params[] = $maximum;
        $bindTypes .= 'ii';
    }
    if ($filterProgramme > 0) {
        $where[] = 'p.id = ?';
        $params[] = $filterProgramme;
        $bindTypes .= 'i';
    }
    if ($filterOverdue) {
        $where[] = "r.status IN ('identified','open','mitigating','monitoring') AND r.review_date IS NOT NULL AND r.review_date < CURDATE()";
    }
    $stmt = $conn->prepare("
        SELECT r.*, p.name AS programme_name, c.name AS cohort_name,
               TRIM(CONCAT_WS(' ', u.first_name, u.last_name)) AS owner_display,
               (r.likelihood * r.impact) AS risk_score,
               (SELECT COUNT(*) FROM programme_risk_actions a WHERE a.risk_id = r.id) AS action_count,
               (SELECT COUNT(*) FROM programme_risk_actions a WHERE a.risk_id = r.id AND a.status NOT IN ('completed','cancelled')) AS open_action_count
        FROM programme_risks r
        INNER JOIN programmes p ON p.id = r.programme_id
        LEFT JOIN cohorts c ON c.id = r.cohort_id
        LEFT JOIN users u ON u.id = r.owner_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY (r.status IN ('closed','resolved','accepted')) ASC,
                 (r.likelihood * r.impact) DESC,
                 r.review_date ASC,
                 r.updated_at DESC
        LIMIT 300
    ");
    if ($stmt) {
        $stmt->bind_param($bindTypes, ...$params);
        if ($stmt->execute()) {
            $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        } else {
            $errors[] = 'The risk register could not be loaded.';
        }
        $stmt->close();
    } else {
        $errors[] = 'The risk register could not be loaded.';
    }
}

require __DIR__ . '/_layout_start.php';
?>
<link rel="stylesheet" href="<?= url('programme_officer/risks.css') ?>?v=1">

<div class="po-page-header">
    <div>
        <span class="po-page-header__eyebrow">Programme assurance</span>
        <h2>Programme Risks</h2>
        <p>Identify programme-level risks, assess delivery impact, assign owners and track reviews and corrective actions.</p>
    </div>
    <?php if ($moduleReady): ?><a class="po-btn po-btn--primary" href="#riskForm"><i class="fas fa-plus"></i> Record risk</a><?php endif; ?>
</div>

<?php foreach ($errors as $error): ?>
    <div class="po-alert"><i class="fas fa-circle-exclamation"></i><div><?= e($error) ?></div></div>
<?php endforeach; ?>

<?php if (!$moduleReady): ?>
    <div class="po-alert"><i class="fas fa-database"></i><div><strong>Database setup required.</strong><span>Import <code>database/programme_officer_risk_management.sql</code> before using risk management.</span></div></div>
<?php endif; ?>
<?php if ($scopeMode === 'none'): ?>
    <div class="po-alert"><i class="fas fa-user-lock"></i><div><strong>Programme Officer assignment scope is unavailable.</strong><span>Configure programme or cohort assignment to use risk management.</span></div></div>
<?php endif; ?>

<section class="po-stats po-stats--4 po-risk-stats">
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--blue"><i class="fas fa-shield-halved"></i></span><strong><?= number_format($stats['total']) ?></strong><span>Total recorded risks</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--cyan"><i class="fas fa-list-check"></i></span><strong><?= number_format($stats['open']) ?></strong><span>Active risks</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--orange"><i class="fas fa-triangle-exclamation"></i></span><strong><?= number_format($stats['critical']) ?></strong><span>Critical rating</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--purple"><i class="fas fa-calendar-xmark"></i></span><strong><?= number_format($stats['overdue']) ?></strong><span>Reviews overdue</span></article>
</section>

<form class="po-filter po-risk-filter" method="get">
    <div class="po-field po-field--grow"><label for="risk-search">Search risks</label><input id="risk-search" name="search" value="<?= e($search) ?>" placeholder="Risk title, description or reference"></div>
    <div class="po-field"><label for="risk-status">Status</label><select id="risk-status" name="status"><option value="">All statuses</option><?php foreach ($statuses as $key => $label): ?><option value="<?= e($key) ?>" <?= $filterStatus === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
    <div class="po-field"><label for="risk-category">Category</label><select id="risk-category" name="category"><option value="">All categories</option><?php foreach ($categories as $key => $label): ?><option value="<?= e($key) ?>" <?= $filterCategory === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
    <div class="po-field"><label for="risk-rating">Rating</label><select id="risk-rating" name="rating"><option value="">All ratings</option><?php foreach ($ratingLabels as $key => $label): ?><option value="<?= e($key) ?>" <?= $filterRating === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
    <div class="po-field"><label for="risk-programme">Programme</label><select id="risk-programme" name="programme_id"><option value="0">All programmes</option><?php foreach ($programmes as $programme): ?><option value="<?= (int) $programme['id'] ?>" <?= $filterProgramme === (int) $programme['id'] ? 'selected' : '' ?>><?= e($programme['name']) ?></option><?php endforeach; ?></select></div>
    <label class="po-risk-overdue"><input type="checkbox" name="overdue" value="1" <?= $filterOverdue ? 'checked' : '' ?>> Review overdue</label>
    <div class="po-filter__actions"><button class="po-btn po-btn--primary" type="submit"><i class="fas fa-filter"></i> Filter</button><a class="po-btn po-btn--secondary" href="<?= url('programme_officer/risks.php') ?>">Reset</a></div>
</form>

<?php if ($moduleReady): ?>
<details class="po-card po-risk-form" id="riskForm" <?= $errors || $form['id'] ? 'open' : '' ?>>
    <summary class="po-card__header"><div><h3><?= $form['id'] ? 'Edit risk details' : 'Record a programme risk' ?></h3><p>Risk score is calculated from likelihood × impact (each rated 1–5).</p></div><i class="fas fa-chevron-down"></i></summary>
    <form method="post" class="po-risk-form__body" action="<?= url('programme_officer/risks.php') . ($form['id'] ? '?edit=' . (int) $form['id'] : '#riskForm') ?>">
        <?= csrf_field() ?><input type="hidden" name="risk_id" value="<?= (int) $form['id'] ?>">
        <div class="po-field"><label for="risk-programme-form">Programme</label><select id="risk-programme-form" name="programme_id" required><option value="">Select programme</option><?php foreach ($programmes as $programme): ?><option value="<?= (int) $programme['id'] ?>" <?= (int) $form['programme_id'] === (int) $programme['id'] ? 'selected' : '' ?>><?= e($programme['name']) ?></option><?php endforeach; ?></select></div>
        <div class="po-field"><label for="risk-cohort-form">Cohort (optional)</label><select id="risk-cohort-form" name="cohort_id"><option value="0">Programme-wide</option><?php foreach ($cohorts as $cohort): ?><option value="<?= (int) $cohort['id'] ?>" <?= (int) $form['cohort_id'] === (int) $cohort['id'] ? 'selected' : '' ?>><?= e($cohort['programme_name'] . ' — ' . $cohort['name']) ?></option><?php endforeach; ?></select></div>
        <div class="po-field po-risk-form__wide"><label for="risk-title">Risk title</label><input id="risk-title" name="title" maxlength="180" required value="<?= e($form['title']) ?>" placeholder="e.g. Candidate participation below target"></div>
        <div class="po-field po-risk-form__wide"><label for="risk-description">Description and potential effect</label><textarea id="risk-description" name="description" rows="3" maxlength="5000"><?= e($form['description']) ?></textarea></div>
        <div class="po-field"><label for="risk-category-form">Category</label><select id="risk-category-form" name="category"><?php foreach ($categories as $key => $label): ?><option value="<?= e($key) ?>" <?= $form['category'] === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
        <div class="po-field"><label for="risk-owner">Risk owner</label><select id="risk-owner" name="owner_id"><option value="0" <?= (int) $form['owner_id'] === 0 ? 'selected' : '' ?>>Unassigned</option><?php if ((int) $form['owner_id'] === -1): ?><option value="-1" selected>Keep existing: <?= e($form['owner_name']) ?></option><?php endif; ?><?php foreach ($staff as $member): ?><option value="<?= (int) $member['id'] ?>" <?= (int) $form['owner_id'] === (int) $member['id'] ? 'selected' : '' ?>><?= e(trim($member['first_name'] . ' ' . $member['last_name'])) ?> — <?= e($member['role_name']) ?></option><?php endforeach; ?></select></div>
        <div class="po-field"><label for="risk-likelihood">Likelihood</label><select id="risk-likelihood" name="likelihood"><?php foreach (po_risk_likelihood_levels() as $value => $label): ?><option value="<?= $value ?>" <?= (int) $form['likelihood'] === $value ? 'selected' : '' ?>><?= $value ?> — <?= e($label) ?></option><?php endforeach; ?></select></div>
        <div class="po-field"><label for="risk-impact">Impact</label><select id="risk-impact" name="impact"><?php foreach (po_risk_impact_levels() as $value => $label): ?><option value="<?= $value ?>" <?= (int) $form['impact'] === $value ? 'selected' : '' ?>><?= $value ?> — <?= e($label) ?></option><?php endforeach; ?></select></div>
        <div class="po-field"><label for="risk-due-date">Mitigation due date</label><input id="risk-due-date" type="date" name="due_date" value="<?= e($form['due_date'] ?? '') ?>"></div>
        <div class="po-field"><label for="risk-review-date">Next review date</label><input id="risk-review-date" type="date" name="review_date" value="<?= e($form['review_date'] ?? '') ?>"></div>
        <div class="po-field po-risk-form__wide"><label for="risk-mitigation">Current mitigation approach</label><textarea id="risk-mitigation" name="mitigation_plan" rows="3" maxlength="5000"><?= e($form['mitigation_plan'] ?? '') ?></textarea></div>
        <div class="po-risk-form__actions"><button class="po-btn po-btn--primary" type="submit"><?= $form['id'] ? 'Save risk details' : 'Record risk' ?></button><?php if ($form['id']): ?><a class="po-btn po-btn--secondary" href="<?= url('programme_officer/risks.php') ?>">Cancel</a><?php endif; ?></div>
    </form>
</details>
<?php endif; ?>

<section class="po-card">
    <div class="po-card__header"><div><h3>Risk register</h3><p>Prioritised by risk score and next review date.</p></div></div>
    <?php if (!$rows): ?>
        <div class="po-empty"><div class="po-empty__icon"><i class="fas fa-shield-halved"></i></div><strong>No risks found</strong><span>Record a risk or adjust the filters.</span></div>
    <?php else: ?>
    <div class="po-table-wrap"><table class="po-table po-risk-table"><thead><tr><th>Risk</th><th>Rating</th><th>Owner &amp; review</th><th>Corrective actions</th><th>Status</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $risk):
        $risk['status'] = po_risk_normalize_status((string) $risk['status']);
        $score = (int) $risk['risk_score'];
        $rating = po_risk_rating($score);
        $overdue = po_risk_review_overdue($risk);
    ?>
        <tr>
            <td><a class="po-risk-title" href="<?= url('programme_officer/risk_view.php?id=' . (int) $risk['id']) ?>"><strong><?= e($risk['title']) ?></strong><span><?= e(po_risk_reference((int) $risk['id'])) ?> · <?= e($risk['programme_name']) ?><?= $risk['cohort_name'] ? ' · ' . e($risk['cohort_name']) : ' · Programme-wide' ?></span></a><span class="po-table-sub"><?= e($categories[$risk['category']] ?? po_status_label($risk['category'])) ?></span></td>
            <td><span class="po-risk-rating po-risk-rating--<?= e($rating) ?>"><?= e($ratingLabels[$rating]) ?> · <?= $score ?>/25</span><span class="po-table-sub"><?= (int) $risk['likelihood'] ?> × <?= (int) $risk['impact'] ?></span></td>
            <td><?= e($risk['owner_display'] ?: ($risk['owner_name'] ?: 'Unassigned')) ?><span class="po-table-sub"><?= $risk['review_date'] ? 'Review ' . e(po_date($risk['review_date'])) : 'No review date' ?></span><?php if ($overdue): ?><span class="po-risk-overdue-pill">Review overdue</span><?php endif; ?></td>
            <td><a href="<?= url('programme_officer/risk_view.php?id=' . (int) $risk['id'] . '#actions') ?>"><?= (int) $risk['open_action_count'] ?> open</a><span class="po-table-sub"><?= (int) $risk['action_count'] ?> total</span></td>
            <td><span class="po-status po-status--<?= e(po_risk_status_class($risk['status'])) ?>"><?= e($statuses[$risk['status']] ?? po_status_label($risk['status'])) ?></span></td>
            <td class="po-table__action"><a class="po-icon-btn" title="View risk" aria-label="View risk" href="<?= url('programme_officer/risk_view.php?id=' . (int) $risk['id']) ?>"><i class="fas fa-arrow-up-right-from-square"></i></a><a class="po-icon-btn" title="Edit risk" aria-label="Edit risk" href="<?= url('programme_officer/risks.php?edit=' . (int) $risk['id'] . '#riskForm') ?>"><i class="fas fa-pen"></i></a></td>
        </tr>
    <?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/_layout_end.php'; ?>
