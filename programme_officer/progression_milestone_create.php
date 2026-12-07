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

$currentPage = 'progression_milestone_create';
$pageTitle = 'Create Programme Milestone';
$flashes = render_flashes();
$errors = [];
$scope = po_scope($conn, 'p', 'c');
$scopeMode = po_scope_mode($scope);
$scopeCondition = po_scope_condition($scope);
$moduleReady = po_prog_table_exists($conn, 'programme_milestones');
if ($scopeMode === 'none') {
    http_response_code(403);
    exit('Access scope unavailable.');
}

$form = [
    'title' => '',
    'description' => '',
    'programme_id' => 0,
    'cohort_id' => 0,
    'due_date' => '',
    'priority' => 'normal',
];
$priorities = ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent'];
$programmes = [];
$cohorts = [];
$programmeIds = [];

if ($moduleReady) {
    $stmt = $conn->prepare("
        SELECT DISTINCT p.id, p.name
        FROM programmes p
        LEFT JOIN cohorts c ON c.programme_id = p.id
        WHERE {$scopeCondition}
        ORDER BY p.name
    ");
    if (!$stmt) {
        throw new RuntimeException('Unable to load programmes: ' . $conn->error);
    }
    $stmt->bind_param('i', $officerId);
    $stmt->execute();
    $programmes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    foreach ($programmes as $programme) {
        $programmeIds[(int) $programme['id']] = true;
    }

    $stmt = $conn->prepare("
        SELECT c.id, c.name, c.programme_id, p.name AS programme_name
        FROM cohorts c
        INNER JOIN programmes p ON p.id = c.programme_id
        WHERE {$scopeCondition}
        ORDER BY p.name, c.name
    ");
    if (!$stmt) {
        throw new RuntimeException('Unable to load cohorts: ' . $conn->error);
    }
    $stmt->bind_param('i', $officerId);
    $stmt->execute();
    $cohorts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $moduleReady) {
    $form['title'] = trim((string) ($_POST['title'] ?? ''));
    $form['description'] = trim((string) ($_POST['description'] ?? ''));
    $form['programme_id'] = (int) ($_POST['programme_id'] ?? 0);
    $form['cohort_id'] = (int) ($_POST['cohort_id'] ?? 0);
    $form['due_date'] = trim((string) ($_POST['due_date'] ?? ''));
    $form['priority'] = (string) ($_POST['priority'] ?? 'normal');

    if (!validate_csrf()) {
        $errors[] = 'Your session validation failed. Refresh the page and try again.';
    }
    if ($form['title'] === '' || mb_strlen($form['title']) > 180) {
        $errors[] = 'Enter a milestone title of up to 180 characters.';
    }
    if (mb_strlen($form['description']) > 5000) {
        $errors[] = 'The description must be 5,000 characters or fewer.';
    }
    if (!isset($priorities[$form['priority']])) {
        $errors[] = 'Choose a valid milestone priority.';
    }
    $dueDate = DateTime::createFromFormat('!Y-m-d', $form['due_date']);
    if (!$dueDate || $dueDate->format('Y-m-d') !== $form['due_date']) {
        $errors[] = 'Choose a valid due date.';
    }
    if ($form['programme_id'] <= 0 || !isset($programmeIds[$form['programme_id']])) {
        $errors[] = 'Choose a programme within your permitted scope.';
    }
    if ($scopeMode === 'cohort' && $form['cohort_id'] <= 0) {
        $errors[] = 'Choose a cohort assigned to your Programme Officer account.';
    }
    if ($form['cohort_id'] > 0) {
        $validCohort = false;
        foreach ($cohorts as $cohort) {
            if ((int) $cohort['id'] === $form['cohort_id'] && (int) $cohort['programme_id'] === $form['programme_id']) {
                $validCohort = true;
                break;
            }
        }
        if (!$validCohort) {
            $errors[] = 'Choose a cohort from the selected programme and your permitted scope.';
        }
    }

    if (!$errors) {
        $cohortId = $form['cohort_id'] > 0 ? $form['cohort_id'] : null;
        $description = $form['description'] !== '' ? $form['description'] : null;
        $stmt = $conn->prepare("
            INSERT INTO programme_milestones
                (programme_id, cohort_id, created_by, title, description, due_date, priority)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        if (!$stmt) {
            throw new RuntimeException('Unable to prepare milestone creation: ' . $conn->error);
        }
        $stmt->bind_param(
            'iiissss',
            $form['programme_id'],
            $cohortId,
            $officerId,
            $form['title'],
            $description,
            $form['due_date'],
            $form['priority']
        );
        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            error_log('[Progression] milestone creation failed: ' . $error);
            $errors[] = 'The milestone could not be created. Please try again.';
        } else {
            $milestoneId = (int) $conn->insert_id;
            $stmt->close();
            po_prog_audit($conn, $officerId, 'milestone_created', 'Created milestone: ' . $form['title'], $milestoneId, 'programme_milestone');
            set_flash('success', 'Milestone created', $form['title'] . ' is ready for candidate progression tracking.');
            safe_redirect('programme_officer/progression_milestone.php?id=' . $milestoneId);
        }
    }
}

require __DIR__ . '/_layout_start.php';
?>
<link rel="stylesheet" href="<?= url('programme_officer/progression.css') ?>?v=1">

<div class="po-breadcrumb"><a href="<?= url('programme_officer/progression.php') ?>">Candidate Progression</a><i class="fas fa-chevron-right"></i><span>Create milestone</span></div>
<div class="po-page-header">
    <div><span class="po-page-header__eyebrow">Programme Delivery</span><h2>Create a milestone</h2><p>Set a programme or cohort target that candidate progression can track.</p></div>
    <a class="po-btn po-btn--secondary" href="<?= url('programme_officer/progression.php') ?>">Back to progression</a>
</div>

<?php foreach ($errors as $error): ?>
    <div class="po-alert"><i class="fas fa-circle-exclamation"></i><div><strong><?= e($error) ?></strong></div></div>
<?php endforeach; ?>

<?php if (!$moduleReady): ?>
    <div class="po-alert"><i class="fas fa-database"></i><div><strong>Milestones are not installed.</strong><span>Import <code>database/programme_milestones.sql</code> before creating milestones.</span></div></div>
<?php elseif (!$programmes): ?>
    <div class="po-alert"><i class="fas fa-diagram-project"></i><div><strong>No programmes are available.</strong><span>There are no programmes in your permitted scope.</span></div></div>
<?php else: ?>
<form method="post" class="po-card po-progression-form">
    <?= csrf_field() ?>
    <div class="po-field po-progression-form__wide"><label for="milestone-title">Milestone title</label><input id="milestone-title" name="title" maxlength="180" required value="<?= e($form['title']) ?>" placeholder="e.g. Complete core technical training"></div>
    <div class="po-field po-progression-form__wide"><label for="milestone-description">Description <span>(optional)</span></label><textarea id="milestone-description" name="description" rows="4" maxlength="5000"><?= e($form['description']) ?></textarea></div>
    <div class="po-field"><label for="milestone-programme">Programme</label><select id="milestone-programme" name="programme_id" required><option value="0">Select programme</option><?php foreach ($programmes as $programme): ?><option value="<?= (int) $programme['id'] ?>" <?= (int) $form['programme_id'] === (int) $programme['id'] ? 'selected' : '' ?>><?= e($programme['name']) ?></option><?php endforeach; ?></select></div>
    <div class="po-field"><label for="milestone-cohort">Cohort <?php if ($scopeMode !== 'cohort'): ?><span>(optional)</span><?php endif; ?></label><select id="milestone-cohort" name="cohort_id" <?= $scopeMode === 'cohort' ? 'required' : '' ?>><option value="0"><?= $scopeMode === 'cohort' ? 'Select cohort' : 'All cohorts' ?></option><?php foreach ($cohorts as $cohort): ?><option value="<?= (int) $cohort['id'] ?>" data-programme="<?= (int) $cohort['programme_id'] ?>" <?= (int) $form['cohort_id'] === (int) $cohort['id'] ? 'selected' : '' ?>><?= e($cohort['programme_name'] . ' — ' . $cohort['name']) ?></option><?php endforeach; ?></select></div>
    <div class="po-field"><label for="milestone-due">Due date</label><input id="milestone-due" type="date" name="due_date" required value="<?= e($form['due_date']) ?>"></div>
    <div class="po-field"><label for="milestone-priority">Priority</label><select id="milestone-priority" name="priority"><?php foreach ($priorities as $key => $label): ?><option value="<?= e($key) ?>" <?= $form['priority'] === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
    <div class="po-progression-form__actions"><button class="po-btn po-btn--primary" type="submit"><i class="fas fa-flag"></i> Create milestone</button><a class="po-btn po-btn--secondary" href="<?= url('programme_officer/progression.php') ?>">Cancel</a></div>
</form>
<?php endif; ?>

<script>
(function () {
    var programme = document.getElementById('milestone-programme');
    var cohort = document.getElementById('milestone-cohort');
    if (!programme || !cohort) return;
    function filterCohorts() {
        Array.prototype.forEach.call(cohort.options, function (option) {
            if (!option.value || option.value === '0') return;
            option.hidden = option.getAttribute('data-programme') !== programme.value;
            if (option.hidden && option.selected) cohort.value = '0';
        });
    }
    programme.addEventListener('change', filterCohorts);
    filterCohorts();
})();
</script>
<?php require __DIR__ . '/_layout_end.php'; ?>
