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

$currentPage = 'stakeholder_communications';
$pageTitle = 'Stakeholder Communications';
$flashes = render_flashes();
$errors = [];
$scope = po_scope($conn, 'p', 'c');
$scopeMode = po_scope_mode($scope);
$scopeCondition = po_scope_condition($scope);
$channels = [
    'meeting' => 'Meeting',
    'phone' => 'Phone call',
    'email' => 'Email',
    'site_visit' => 'Site visit',
    'workshop' => 'Workshop',
    'other' => 'Other',
];
$stakeholderTypes = [
    'Partner', 'Employer', 'Training Provider', 'Government',
    'Community', 'Sponsor', 'Internal Team', 'Other',
];
$actionStatuses = [
    'open' => 'Open',
    'in_progress' => 'In progress',
    'completed' => 'Completed',
    'overdue' => 'Overdue',
];

$tablesResult = $conn->query("SHOW TABLES LIKE 'programme_stakeholders'");
if (!$tablesResult) {
    throw new RuntimeException('Unable to check stakeholder schema: ' . $conn->error);
}
$moduleReady = $tablesResult->num_rows > 0;
$tablesResult = $conn->query("SHOW TABLES LIKE 'programme_stakeholder_engagements'");
if (!$tablesResult) {
    throw new RuntimeException('Unable to check engagement schema: ' . $conn->error);
}
$moduleReady = $moduleReady && $tablesResult->num_rows > 0;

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

if ($moduleReady && $scopeMode !== 'none' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf()) {
        $errors[] = 'Your session validation failed. Refresh the page and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'update_action') {
            $engagementId = (int) ($_POST['engagement_id'] ?? 0);
            $status = (string) ($_POST['action_status'] ?? '');
            if ($engagementId <= 0 || !isset($actionStatuses[$status])) {
                $errors[] = 'Choose a valid action and status.';
            }
            if (!$errors) {
                $stmt = $conn->prepare("
                    SELECT e.id
                    FROM programme_stakeholder_engagements e
                    INNER JOIN programme_stakeholders s ON s.id = e.stakeholder_id
                    INNER JOIN programmes p ON p.id = e.programme_id
                    LEFT JOIN cohorts c ON c.id = s.cohort_id
                    WHERE e.id = ? AND e.action_required IS NOT NULL AND e.action_required <> ''
                      AND {$scopeCondition}
                    LIMIT 1
                ");
                $actionExists = false;
                if ($stmt) {
                    $stmt->bind_param('ii', $engagementId, $officerId);
                    $stmt->execute();
                    $actionExists = (bool) $stmt->get_result()->fetch_assoc();
                    $stmt->close();
                }
                if (!$actionExists) {
                    $errors[] = 'The action was not found in your permitted programme scope.';
                }
            }
            if (!$errors) {
                $stmt = $conn->prepare("
                    UPDATE programme_stakeholder_engagements e
                    INNER JOIN programme_stakeholders s ON s.id = e.stakeholder_id
                    INNER JOIN programmes p ON p.id = e.programme_id
                    LEFT JOIN cohorts c ON c.id = s.cohort_id
                    SET e.action_status = ?
                    WHERE e.id = ? AND e.action_required IS NOT NULL AND e.action_required <> ''
                      AND {$scopeCondition}
                ");
                if ($stmt) {
                    $stmt->bind_param('sii', $status, $engagementId, $officerId);
                    $saved = $stmt->execute();
                    $stmt->close();
                    if ($saved) {
                        set_flash('success', 'Action updated', 'The agreed action status has been updated.');
                        safe_redirect('programme_officer/stakeholder_communications.php');
                    }
                }
                $errors[] = 'The action could not be updated in your permitted programme scope.';
            }
        } elseif ($action === 'record_engagement') {
            $stakeholderId = (int) ($_POST['stakeholder_id'] ?? 0);
            $dateInput = trim((string) ($_POST['engagement_date'] ?? ''));
            $channel = (string) ($_POST['channel'] ?? '');
            $subject = trim((string) ($_POST['subject'] ?? ''));
            $summary = trim((string) ($_POST['engagement_summary'] ?? ''));
            $contribution = trim((string) ($_POST['contribution'] ?? ''));
            $actionRequired = trim((string) ($_POST['action_required'] ?? ''));
            $actionOwner = trim((string) ($_POST['action_owner'] ?? ''));
            $dueInput = trim((string) ($_POST['action_due'] ?? ''));

            $validStakeholder = false;
            $programmeId = 0;
            $stmt = $conn->prepare("
                SELECT s.programme_id
                FROM programme_stakeholders s
                INNER JOIN programmes p ON p.id = s.programme_id
                LEFT JOIN cohorts c ON c.id = s.cohort_id
                WHERE s.id = ? AND {$scopeCondition}
                LIMIT 1
            ");
            if ($stmt) {
                $stmt->bind_param('ii', $stakeholderId, $officerId);
                $stmt->execute();
                $stakeholder = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($stakeholder) {
                    $validStakeholder = true;
                    $programmeId = (int) $stakeholder['programme_id'];
                }
            }

            $date = DateTime::createFromFormat('!Y-m-d\TH:i', $dateInput);
            if (!$validStakeholder) {
                $errors[] = 'Select a stakeholder in your permitted programme scope.';
            }
            if (!$date || $date->format('Y-m-d\TH:i') !== $dateInput) {
                $errors[] = 'Enter a valid engagement date and time.';
            }
            if (!isset($channels[$channel])) {
                $errors[] = 'Choose a valid communication channel.';
            }
            if ($subject === '' || mb_strlen($subject) > 180) {
                $errors[] = 'Enter a subject of up to 180 characters.';
            }
            if (mb_strlen($summary) > 5000 || mb_strlen($contribution) > 3000) {
                $errors[] = 'The engagement summary must be 5,000 characters or fewer and contribution 3,000 or fewer.';
            }
            if (mb_strlen($actionRequired) > 255 || mb_strlen($actionOwner) > 160) {
                $errors[] = 'The action must be 255 characters or fewer and its owner 160 or fewer.';
            }
            if ($actionRequired !== '' && $actionOwner === '') {
                $errors[] = 'Assign an owner to every agreed follow-up action.';
            }

            $dueDate = null;
            if ($dueInput !== '') {
                $due = DateTime::createFromFormat('!Y-m-d', $dueInput);
                if (!$due || $due->format('Y-m-d') !== $dueInput) {
                    $errors[] = 'Enter a valid action due date.';
                } else {
                    $dueDate = $dueInput;
                }
            }

            if (!$errors) {
                $engagementDate = $date->format('Y-m-d H:i:s');
                $summaryValue = $summary !== '' ? $summary : null;
                $contributionValue = $contribution !== '' ? $contribution : null;
                $actionValue = $actionRequired !== '' ? $actionRequired : null;
                $ownerValue = $actionOwner !== '' ? $actionOwner : null;
                $statusValue = $actionRequired === '' ? 'not_required' : 'open';
                $stmt = $conn->prepare("
                    INSERT INTO programme_stakeholder_engagements
                        (stakeholder_id, programme_id, engagement_date, channel, subject,
                         engagement_summary, contribution, action_required, action_owner,
                         action_due, action_status, recorded_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                if ($stmt) {
                    $stmt->bind_param(
                        'iisssssssssi',
                        $stakeholderId,
                        $programmeId,
                        $engagementDate,
                        $channel,
                        $subject,
                        $summaryValue,
                        $contributionValue,
                        $actionValue,
                        $ownerValue,
                        $dueDate,
                        $statusValue,
                        $officerId
                    );
                    $saved = $stmt->execute();
                    $stmt->close();
                    if ($saved) {
                        set_flash('success', 'Engagement recorded', 'The communication and follow-up details have been saved.');
                        safe_redirect('programme_officer/stakeholder_communications.php');
                    }
                }
                $errors[] = 'The engagement could not be saved.';
            }
        } elseif ($action === 'create_stakeholder') {
            $programmeId = (int) ($_POST['programme_id'] ?? 0);
            $cohortId = (int) ($_POST['cohort_id'] ?? 0);
            $name = trim((string) ($_POST['stakeholder_name'] ?? ''));
            $organisation = trim((string) ($_POST['organisation'] ?? ''));
            $type = (string) ($_POST['stakeholder_type'] ?? '');
            $role = trim((string) ($_POST['role_responsibility'] ?? ''));
            $email = trim((string) ($_POST['email'] ?? ''));
            $phone = trim((string) ($_POST['phone'] ?? ''));
            $influence = (string) ($_POST['influence_level'] ?? 'medium');
            $interest = (string) ($_POST['interest_level'] ?? 'medium');
            $notes = trim((string) ($_POST['notes'] ?? ''));

            if ($name === '' || mb_strlen($name) > 160) {
                $errors[] = 'Enter a stakeholder name of up to 160 characters.';
            }
            if (mb_strlen($organisation) > 160 || mb_strlen($role) > 180 || mb_strlen($phone) > 60 || mb_strlen($notes) > 5000) {
                $errors[] = 'Check the maximum length for organisation, role, phone and notes.';
            }
            if (!in_array($type, $stakeholderTypes, true)) {
                $errors[] = 'Choose a valid stakeholder type.';
            }
            if ($email !== '' && (mb_strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
                $errors[] = 'Enter a valid email address of up to 190 characters.';
            }
            if (!in_array($influence, ['low', 'medium', 'high'], true) || !in_array($interest, ['low', 'medium', 'high'], true)) {
                $errors[] = 'Choose valid influence and interest levels.';
            }
            if ($scopeMode === 'cohort' && $cohortId <= 0) {
                $errors[] = 'Select a cohort assigned to your account.';
            }

            $validProgramme = false;
            $stmt = $conn->prepare("
                SELECT p.id
                FROM programmes p
                LEFT JOIN cohorts c ON c.programme_id = p.id
                WHERE p.id = ? AND {$scopeCondition}
                LIMIT 1
            ");
            if ($stmt) {
                $stmt->bind_param('ii', $programmeId, $officerId);
                $stmt->execute();
                $validProgramme = (bool) $stmt->get_result()->fetch_assoc();
                $stmt->close();
            }
            if (!$validProgramme) {
                $errors[] = 'Select a programme in your permitted scope.';
            }
            if ($cohortId > 0) {
                $stmt = $conn->prepare("
                    SELECT c.id
                    FROM cohorts c
                    INNER JOIN programmes p ON p.id = c.programme_id
                    WHERE c.id = ? AND c.programme_id = ? AND {$scopeCondition}
                    LIMIT 1
                ");
                $validCohort = false;
                if ($stmt) {
                    $stmt->bind_param('iii', $cohortId, $programmeId, $officerId);
                    $stmt->execute();
                    $validCohort = (bool) $stmt->get_result()->fetch_assoc();
                    $stmt->close();
                }
                if (!$validCohort) {
                    $errors[] = 'Select a cohort belonging to that programme and your permitted scope.';
                }
            }

            if (!$errors) {
                $cohortValue = $cohortId > 0 ? $cohortId : null;
                $organisationValue = $organisation !== '' ? $organisation : null;
                $roleValue = $role !== '' ? $role : null;
                $emailValue = $email !== '' ? $email : null;
                $phoneValue = $phone !== '' ? $phone : null;
                $notesValue = $notes !== '' ? $notes : null;
                $stmt = $conn->prepare("
                    INSERT INTO programme_stakeholders
                        (programme_id, cohort_id, stakeholder_name, organisation, stakeholder_type,
                         role_responsibility, email, phone, influence_level, interest_level, notes, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                if ($stmt) {
                    $stmt->bind_param(
                        'iisssssssssi',
                        $programmeId,
                        $cohortValue,
                        $name,
                        $organisationValue,
                        $type,
                        $roleValue,
                        $emailValue,
                        $phoneValue,
                        $influence,
                        $interest,
                        $notesValue,
                        $officerId
                    );
                    $saved = $stmt->execute();
                    $stmt->close();
                    if ($saved) {
                        set_flash('success', 'Stakeholder added', 'The stakeholder is now in your programme register.');
                        safe_redirect('programme_officer/stakeholder_communications.php');
                    }
                }
                $errors[] = 'The stakeholder could not be saved.';
            }
        } else {
            $errors[] = 'Choose a valid communication or stakeholder action.';
        }
    }
}

$stakeholders = [];
$engagements = [];
$stats = ['stakeholders' => 0, 'engagements' => 0, 'open_actions' => 0, 'overdue_actions' => 0];
if ($moduleReady && $scopeMode !== 'none') {
    $stmt = $conn->prepare("
        SELECT s.*, p.name AS programme_name, c.name AS cohort_name,
               (SELECT COUNT(*) FROM programme_stakeholder_engagements e WHERE e.stakeholder_id = s.id) AS engagement_count
        FROM programme_stakeholders s
        INNER JOIN programmes p ON p.id = s.programme_id
        LEFT JOIN cohorts c ON c.id = s.cohort_id
        WHERE {$scopeCondition}
        ORDER BY s.updated_at DESC, s.stakeholder_name
    ");
    if ($stmt) {
        $stmt->bind_param('i', $officerId);
        $stmt->execute();
        $stakeholders = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    } else {
        $errors[] = 'The stakeholder register could not be loaded.';
    }

    $stmt = $conn->prepare("
        SELECT e.*, s.stakeholder_name, s.organisation, p.name AS programme_name
        FROM programme_stakeholder_engagements e
        INNER JOIN programme_stakeholders s ON s.id = e.stakeholder_id
        INNER JOIN programmes p ON p.id = e.programme_id
        LEFT JOIN cohorts c ON c.id = s.cohort_id
        WHERE {$scopeCondition}
        ORDER BY e.engagement_date DESC, e.id DESC
        LIMIT 100
    ");
    if ($stmt) {
        $stmt->bind_param('i', $officerId);
        $stmt->execute();
        $engagements = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    } else {
        $errors[] = 'Communication history and actions could not be loaded.';
    }

    $stats['stakeholders'] = count($stakeholders);
    $stats['engagements'] = count($engagements);
    foreach ($engagements as $engagement) {
        $hasAction = trim((string) ($engagement['action_required'] ?? '')) !== '';
        $actionStatus = (string) ($engagement['action_status'] ?? '');
        $completed = $actionStatus === 'completed';
        $pastDue = !empty($engagement['action_due']) && $engagement['action_due'] < date('Y-m-d');
        if ($hasAction && !$completed) {
            $stats['open_actions']++;
            if ($actionStatus === 'overdue' || $pastDue) {
                $stats['overdue_actions']++;
            }
        }
    }
}

require __DIR__ . '/_layout_start.php';
?>
<div class="po-page-header">
    <div>
        <span class="po-page-header__eyebrow">Programme Coordination</span>
        <h2>Stakeholder Communication &amp; Actions</h2>
        <p>Keep stakeholder relationships, programme conversations, engagement activities and agreed follow-up actions visible in one place.</p>
    </div>
    <a class="po-btn po-btn--primary" href="#engagementForm"><i class="fas fa-plus"></i> Record engagement</a>
</div>

<?php foreach ($errors as $error): ?>
    <div class="po-alert"><i class="fas fa-circle-exclamation"></i><div><?= e($error) ?></div></div>
<?php endforeach; ?>

<?php if (!$moduleReady): ?>
    <div class="po-alert">
        <i class="fas fa-database"></i>
        <div><strong>Database setup required.</strong><span>Import <code>database/programme_stakeholder_benefits.sql</code> to create the shared stakeholder and engagement tables.</span></div>
    </div>
<?php elseif ($scopeMode === 'none'): ?>
    <div class="po-alert"><i class="fas fa-user-lock"></i><div><strong>Programme Officer assignment is not configured.</strong><span>Configure programme or cohort assignments before managing stakeholder records.</span></div></div>
<?php endif; ?>

<section class="po-stats po-stats--4">
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--blue"><i class="fas fa-address-book"></i></span><strong><?= number_format($stats['stakeholders']) ?></strong><span>Stakeholders in scope</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--purple"><i class="fas fa-comments"></i></span><strong><?= number_format($stats['engagements']) ?></strong><span>Recent engagements</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--orange"><i class="fas fa-list-check"></i></span><strong><?= number_format($stats['open_actions']) ?></strong><span>Open agreed actions</span></article>
    <article class="po-stat"><span class="po-stat__icon po-stat__icon--orange"><i class="fas fa-clock"></i></span><strong><?= number_format($stats['overdue_actions']) ?></strong><span>Past due actions</span></article>
</section>

<div class="po-grid po-grid--2 po-stakeholder-forms">
    <section class="po-card">
        <div class="po-card__header"><div><h3>Add programme stakeholder</h3><p>Build a shared contact register for programme coordination.</p></div><i class="fas fa-user-plus" aria-hidden="true"></i></div>
        <div class="po-card__body">
            <form method="post" class="po-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_stakeholder">
                <div class="po-field"><label for="programme_id">Programme</label><select id="programme_id" name="programme_id" required><option value="">Select programme</option><?php foreach ($programmes as $programme): ?><option value="<?= (int) $programme['id'] ?>"><?= e($programme['name']) ?></option><?php endforeach; ?></select></div>
                <div class="po-field"><label for="cohort_id">Cohort</label><select id="cohort_id" name="cohort_id" <?= $scopeMode === 'cohort' ? 'required' : '' ?>><option value="0">Programme-wide</option><?php foreach ($cohorts as $cohort): ?><option value="<?= (int) $cohort['id'] ?>"><?= e($cohort['programme_name'] . ' — ' . $cohort['name']) ?></option><?php endforeach; ?></select><small class="po-table-sub">Select a cohort for cohort-specific or cohort-assigned work.</small></div>
                <div class="po-field"><label for="stakeholder_name">Stakeholder name</label><input id="stakeholder_name" name="stakeholder_name" maxlength="160" required></div>
                <div class="po-field"><label for="organisation">Organisation</label><input id="organisation" name="organisation" maxlength="160"></div>
                <div class="po-field"><label for="stakeholder_type">Stakeholder type</label><select id="stakeholder_type" name="stakeholder_type"><?php foreach ($stakeholderTypes as $type): ?><option value="<?= e($type) ?>"><?= e($type) ?></option><?php endforeach; ?></select></div>
                <div class="po-field"><label for="role_responsibility">Role / responsibility</label><input id="role_responsibility" name="role_responsibility" maxlength="180"></div>
                <div class="po-stakeholder-form-row">
                    <div class="po-field"><label for="email">Email</label><input id="email" type="email" name="email" maxlength="190"></div>
                    <div class="po-field"><label for="phone">Phone</label><input id="phone" name="phone" maxlength="60"></div>
                </div>
                <div class="po-stakeholder-form-row">
                    <div class="po-field"><label for="influence_level">Influence</label><select id="influence_level" name="influence_level"><option value="low">Low</option><option value="medium" selected>Medium</option><option value="high">High</option></select></div>
                    <div class="po-field"><label for="interest_level">Interest</label><select id="interest_level" name="interest_level"><option value="low">Low</option><option value="medium" selected>Medium</option><option value="high">High</option></select></div>
                </div>
                <div class="po-field"><label for="notes">Relationship notes</label><textarea id="notes" name="notes" rows="3" maxlength="5000"></textarea></div>
                <button class="po-btn po-btn--primary" type="submit" <?= $moduleReady && $programmes ? '' : 'disabled' ?>>Save stakeholder</button>
            </form>
        </div>
    </section>

    <section class="po-card" id="engagementForm">
        <div class="po-card__header"><div><h3>Record communication or activity</h3><p>Log a conversation, meeting or planned engagement with clear action ownership.</p></div><i class="fas fa-comments" aria-hidden="true"></i></div>
        <div class="po-card__body">
            <form method="post" class="po-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="record_engagement">
                <div class="po-field"><label for="engagement_stakeholder">Stakeholder</label><select id="engagement_stakeholder" name="stakeholder_id" required><option value="">Select stakeholder</option><?php foreach ($stakeholders as $stakeholder): ?><option value="<?= (int) $stakeholder['id'] ?>"><?= e($stakeholder['stakeholder_name'] . ' — ' . $stakeholder['programme_name']) ?></option><?php endforeach; ?></select></div>
                <div class="po-stakeholder-form-row">
                    <div class="po-field"><label for="engagement_date">Date and time</label><input id="engagement_date" type="datetime-local" name="engagement_date" value="<?= e(date('Y-m-d\TH:i')) ?>" required></div>
                    <div class="po-field"><label for="channel">Channel</label><select id="channel" name="channel"><?php foreach ($channels as $value => $label): ?><option value="<?= e($value) ?>"><?= e($label) ?></option><?php endforeach; ?></select></div>
                </div>
                <div class="po-field"><label for="subject">Subject</label><input id="subject" name="subject" maxlength="180" required></div>
                <div class="po-field"><label for="engagement_summary">Summary / next steps</label><textarea id="engagement_summary" name="engagement_summary" rows="3" maxlength="5000"></textarea></div>
                <div class="po-field"><label for="contribution">Stakeholder contribution</label><textarea id="contribution" name="contribution" rows="2" maxlength="3000" placeholder="Advice, decisions, referrals, resources or support"></textarea></div>
                <div class="po-field"><label for="action_required">Agreed follow-up action</label><input id="action_required" name="action_required" maxlength="255"></div>
                <div class="po-stakeholder-form-row">
                    <div class="po-field"><label for="action_owner">Action owner</label><input id="action_owner" name="action_owner" maxlength="160"></div>
                    <div class="po-field"><label for="action_due">Action due date</label><input id="action_due" type="date" name="action_due"></div>
                </div>
                <button class="po-btn po-btn--primary" type="submit" <?= $moduleReady && $stakeholders ? '' : 'disabled' ?>>Save engagement</button>
            </form>
        </div>
    </section>
</div>

<section class="po-card po-stakeholder-section">
    <div class="po-card__header"><div><h3>Stakeholder register</h3><p>Contact details and relationship context for stakeholders in your permitted scope.</p></div></div>
    <div class="po-table-wrap">
        <table class="po-table po-stakeholder-table">
            <thead><tr><th>Stakeholder</th><th>Programme / cohort</th><th>Role</th><th>Contact</th><th>Influence / interest</th><th>Engagements</th></tr></thead>
            <tbody>
            <?php if (!$stakeholders): ?>
                <tr><td colspan="6"><div class="po-empty po-empty--compact"><strong>No stakeholders in scope yet</strong><span>Add a stakeholder to start building an engagement history.</span></div></td></tr>
            <?php else: foreach ($stakeholders as $stakeholder): ?>
                <tr>
                    <td><strong><?= e($stakeholder['stakeholder_name']) ?></strong><span class="po-table-sub"><?= e($stakeholder['stakeholder_type'] . ' · ' . ($stakeholder['organisation'] ?: 'No organisation')) ?></span></td>
                    <td><?= e($stakeholder['programme_name']) ?><span class="po-table-sub"><?= e($stakeholder['cohort_name'] ?? 'Programme-wide') ?></span></td>
                    <td><?= e($stakeholder['role_responsibility'] ?: '—') ?></td>
                    <td><?= e($stakeholder['email'] ?: '—') ?><span class="po-table-sub"><?= e($stakeholder['phone'] ?: '') ?></span></td>
                    <td><?= e(ucfirst($stakeholder['influence_level']) . ' / ' . ucfirst($stakeholder['interest_level'])) ?></td>
                    <td><strong><?= (int) $stakeholder['engagement_count'] ?></strong></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="po-card po-stakeholder-section">
    <div class="po-card__header"><div><h3>Engagement history &amp; action tracker</h3><p>Latest 100 communications and activities, with owner, due date and action status.</p></div></div>
    <div class="po-table-wrap">
        <table class="po-table po-stakeholder-table">
            <thead><tr><th>Date / stakeholder</th><th>Communication</th><th>Contribution</th><th>Agreed action / owner</th><th>Due / status</th></tr></thead>
            <tbody>
            <?php if (!$engagements): ?>
                <tr><td colspan="5"><div class="po-empty po-empty--compact"><strong>No engagement activity recorded</strong><span>Record a conversation or schedule an upcoming stakeholder activity to begin tracking coordination.</span></div></td></tr>
            <?php else: foreach ($engagements as $engagement):
                $hasAction = trim((string) ($engagement['action_required'] ?? '')) !== '';
                $actionStatus = (string) $engagement['action_status'];
                $pastDue = !empty($engagement['action_due']) && $engagement['action_due'] < date('Y-m-d');
                $isOverdue = false;
                if ($hasAction && $actionStatus !== 'completed') {
                    $isOverdue = $actionStatus === 'overdue' || $pastDue;
                }
                $statusLabel = $isOverdue ? 'Overdue' : ($actionStatuses[$engagement['action_status']] ?? 'No action');
                ?>
                <tr>
                    <td><strong><?= e(date('d M Y H:i', strtotime($engagement['engagement_date']))) ?></strong><span class="po-table-sub"><?= e($engagement['stakeholder_name'] . ' · ' . $engagement['programme_name']) ?></span></td>
                    <td><strong><?= e($engagement['subject']) ?></strong><span class="po-table-sub"><?= e($channels[$engagement['channel']] ?? 'Other') ?> · <?= e($engagement['engagement_summary'] ?: 'No summary') ?></span></td>
                    <td><?= e($engagement['contribution'] ?: '—') ?></td>
                    <td><?= e($engagement['action_required'] ?: 'No follow-up action') ?><span class="po-table-sub"><?= e($engagement['action_owner'] ?: '') ?></span></td>
                    <td>
                        <?= e(!empty($engagement['action_due']) ? date('d M Y', strtotime($engagement['action_due'])) : 'No due date') ?>
                        <?php if ($hasAction): ?>
                            <span class="po-stakeholder-status <?= $isOverdue ? 'is-overdue' : '' ?>"><?= e($statusLabel) ?></span>
                            <form method="post" class="po-stakeholder-action-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="update_action">
                                <input type="hidden" name="engagement_id" value="<?= (int) $engagement['id'] ?>">
                                <label class="po-sr-only" for="action_status_<?= (int) $engagement['id'] ?>">Update action status</label>
                                <select id="action_status_<?= (int) $engagement['id'] ?>" name="action_status">
                                    <?php foreach ($actionStatuses as $value => $label): ?><option value="<?= e($value) ?>" <?= $engagement['action_status'] === $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                                </select>
                                <button class="po-btn po-btn--secondary" type="submit">Update</button>
                            </form>
                        <?php else: ?>
                            <span class="po-stakeholder-status">No action</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require __DIR__ . '/_layout_end.php'; ?>
