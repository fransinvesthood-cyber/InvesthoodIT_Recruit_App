<?php
/** Candidate Interview Preparation — private workspace for the signed-in candidate. */
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('candidate');

$candidateId = (int) current_user_id();
$interviewId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
if ($interviewId < 1) { http_response_code(400); exit('Invalid interview reference.'); }

$interview = Database::fetchOne(
    "SELECT i.id, i.interview_date, i.start_time, i.end_time, i.interview_type,
            i.location, i.status, i.notes AS organiser_notes,
            a.application_reference, a.candidate_id,
            o.title AS opportunity_title, o.organisation, o.short_description, o.full_description,
            p.name AS programme_name,
            iu.first_name AS interviewer_first_name, iu.last_name AS interviewer_last_name
     FROM interviews i
     INNER JOIN applications a ON a.id = i.application_id
     INNER JOIN opportunities o ON o.id = a.opportunity_id
     INNER JOIN programmes p ON p.id = o.programme_id
     LEFT JOIN users iu ON iu.id = i.interviewer_id
     WHERE i.id = ? AND a.candidate_id = ? LIMIT 1",
    'ii', [$interviewId, $candidateId]
);
if (!$interview) { http_response_code(404); exit('Interview not found.'); }

$isUpcoming = in_array($interview['status'], ['scheduled','confirmed','rescheduled'], true)
    && (strtotime($interview['interview_date'] . ' ' . $interview['end_time']) ?: 0) >= time();

// Ensure the candidate's private preparation workspace exists.
Database::execute(
    'INSERT IGNORE INTO candidate_interview_preparations (interview_id, candidate_id) VALUES (?, ?)',
    'ii', [$interviewId, $candidateId]
);
$prep = Database::fetchOne(
    'SELECT * FROM candidate_interview_preparations WHERE interview_id = ? AND candidate_id = ? LIMIT 1',
    'ii', [$interviewId, $candidateId]
);
$prepId = (int) $prep['id'];

$defaultTasks = [
 ['research','Research the organisation and understand its work'],
 ['vacancy','Read the vacancy description and identify its key responsibilities'],
 ['examples','Prepare examples of relevant skills and achievements'],
 ['technical','Review role-specific technical or practical concepts'],
 ['questions','Prepare questions to ask the interviewer'],
 ['logistics','Confirm the interview time, venue or online meeting arrangements'],
 ['documents','Prepare your CV, certificates and any requested documents'],
 ['practice','Practise introducing yourself and answering common interview questions']
];
$existingTaskCount = Database::fetchOne('SELECT COUNT(*) AS total FROM candidate_interview_prep_tasks WHERE preparation_id = ?', 'i', [$prepId]);
if ((int)($existingTaskCount['total'] ?? 0) === 0) {
    foreach ($defaultTasks as $index => $task) {
        Database::execute('INSERT INTO candidate_interview_prep_tasks (preparation_id, category, task_title, sort_order) VALUES (?, ?, ?, ?)', 'issi', [$prepId, $task[0], $task[1], $index + 1]);
    }
}
$assessmentAreas = [
 'role_knowledge' => 'Understanding of the role',
 'technical' => 'Technical or practical knowledge',
 'experience' => 'Examples from my experience',
 'communication' => 'Communication and presentation',
 'problem_solving' => 'Problem-solving and critical thinking',
 'logistics' => 'Interview logistics and documents'
];
foreach ($assessmentAreas as $key => $label) {
    Database::execute('INSERT IGNORE INTO candidate_interview_prep_assessments (preparation_id, assessment_area, confidence_level) VALUES (?, ?, 1)', 'is', [$prepId, $key]);
}

$notice = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    if (!$isUpcoming) {
        $error = 'Preparation changes are available only for upcoming interviews.';
    } else {
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'save_notes') {
            $notes = trim((string)($_POST['preparation_notes'] ?? ''));
            $messages = trim((string)($_POST['key_messages'] ?? ''));
            Database::execute('UPDATE candidate_interview_preparations SET preparation_notes = ?, key_messages = ? WHERE id = ? AND candidate_id = ?', 'ssii', [$notes, $messages, $prepId, $candidateId]);
            $notice = 'Your preparation notes have been saved.';
        } elseif ($action === 'toggle_task') {
            $taskId = (int)($_POST['task_id'] ?? 0);
            $done = (int)($_POST['completed'] ?? 0) === 1 ? 1 : 0;
            Database::execute('UPDATE candidate_interview_prep_tasks SET is_completed = ?, completed_at = ? WHERE id = ? AND preparation_id = ?', 'isii', [$done, $done ? date('Y-m-d H:i:s') : null, $taskId, $prepId]);
            $notice = 'Preparation checklist updated.';
        } elseif ($action === 'add_task') {
            $title = trim((string)($_POST['task_title'] ?? ''));
            if ($title !== '' && mb_strlen($title) <= 180) {
                Database::execute("INSERT INTO candidate_interview_prep_tasks (preparation_id, category, task_title, sort_order) VALUES (?, 'personal', ?, 99)", 'is', [$prepId, $title]);
                $notice = 'Your preparation task has been added.';
            } else { $error = 'Enter a task title of up to 180 characters.'; }
        } elseif ($action === 'save_assessment') {
            foreach ($assessmentAreas as $key => $label) {
                $level = max(1, min(5, (int)($_POST['confidence'][$key] ?? 1)));
                $reflection = trim((string)($_POST['reflection'][$key] ?? ''));
                Database::execute('UPDATE candidate_interview_prep_assessments SET confidence_level = ?, reflection = ? WHERE preparation_id = ? AND assessment_area = ?', 'isis', [$level, $reflection, $prepId, $key]);
            }
            $notice = 'Your readiness self-assessment has been saved.';
        }
    }
    $query = http_build_query(['id' => $interviewId]);
    header('Location: ' . url('candidate/interview_preparation.php?' . $query) . ($notice ? '&saved=1' : '&updated=1'));
    exit;
}
if (isset($_GET['saved'])) $notice = 'Your changes have been saved.';
if (isset($_GET['updated'])) $notice = 'Your preparation workspace has been updated.';

$tasks = Database::fetchAll('SELECT * FROM candidate_interview_prep_tasks WHERE preparation_id = ? ORDER BY sort_order, id', 'i', [$prepId]);
$assessments = Database::fetchAll('SELECT * FROM candidate_interview_prep_assessments WHERE preparation_id = ? ORDER BY id', 'i', [$prepId]);
$assessmentByArea = [];
foreach ($assessments as $row) $assessmentByArea[$row['assessment_area']] = $row;
$completedCount = count(array_filter($tasks, static fn($t) => (int)$t['is_completed'] === 1));
$taskPercent = count($tasks) ? (int)round($completedCount / count($tasks) * 100) : 0;
$confidenceTotal = 0;
foreach ($assessmentAreas as $key => $_) $confidenceTotal += (int)($assessmentByArea[$key]['confidence_level'] ?? 1);
$readinessPercent = (int)round(($confidenceTotal / (count($assessmentAreas) * 5)) * 100);
$resourceLinks = [
 ['label' => 'How to prepare for an interview', 'url' => 'https://www.careers.govt.nz/job-hunting/interviews/'],
 ['label' => 'STAR method for interview answers', 'url' => 'https://nationalcareers.service.gov.uk/careers-advice/interview-advice'],
 ['label' => 'Interview preparation guidance', 'url' => 'https://www.indeed.com/career-advice/interviewing']
];
$user = current_user();
?>
<!DOCTYPE html>
<html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Interview Preparation | Investhood IT</title>
<link rel="stylesheet" href="<?= e(url('css/styles.css')) ?>">
<link rel="stylesheet" href="<?= e(url('css/settings.css')) ?>">
<link rel="stylesheet" href="<?= e(url('candidate/theme.css')) ?>">
<link rel="stylesheet" href="<?= e(url('css/candidate_interview_preparation.css')) ?>?v=20261204">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous">
</head><body class="dashboard-page">
<div class="dashboard">
<aside class="sidebar" id="sidebar"><div class="sidebar__header"><a href="<?= e(url('candidate/dashboard.php')) ?>" class="logo"><span class="logo__icon"><i class="fas fa-code"></i></span><span class="logo__text">Investhood <span class="logo__accent">IT</span></span></a><button class="sidebar__close" id="sidebarClose" aria-label="Close menu"><i class="fas fa-times"></i></button></div>
<nav class="sidebar__nav"><div class="sidebar__section-label">Main</div><ul class="sidebar__menu">
<li><a href="<?= e(url('candidate/dashboard.php')) ?>" class="sidebar__link"><i class="fas fa-th-large"></i> Dashboard</a></li>
<li><a href="<?= e(url('candidate/opportunities.php')) ?>" class="sidebar__link"><i class="fas fa-briefcase"></i> Opportunities</a></li>
<li><a href="<?= e(url('candidate/applications.php')) ?>" class="sidebar__link"><i class="fas fa-file-alt"></i> Applications</a></li>
<li><a href="<?= e(url('candidate/interviews.php')) ?>" class="sidebar__link active"><i class="fas fa-calendar-check"></i> Interviews</a></li>
<li><a href="<?= e(url('candidate/profile.php')) ?>" class="sidebar__link"><i class="fas fa-user"></i> My Profile</a></li></ul></nav>
<div class="sidebar__footer"><div class="sidebar__user"><div class="sidebar__user-info"><span class="sidebar__user-name"><?= e($user['fullname'] ?? 'Candidate') ?></span><span class="sidebar__user-role">Candidate</span></div></div><a href="<?= e(url('auth/logout.php')) ?>" class="sidebar__logout"><i class="fas fa-sign-out-alt"></i> Sign Out</a></div></aside>
<div class="sidebar-overlay" id="sidebarOverlay"></div>
<main class="dashboard__main"><header class="dash-header"><div class="dash-header__left"><button class="dash-header__toggle" id="sidebarToggle" aria-label="Toggle menu"><i class="fas fa-bars"></i></button><a href="<?= e(url('candidate/interviews.php')) ?>" class="prep-back"><i class="fas fa-arrow-left"></i> My Interviews</a></div></header>
<div class="dash-content prep-content">
<section class="prep-hero"><div><span class="prep-eyebrow"><i class="fas fa-graduation-cap"></i> CANDIDATE DEVELOPMENT</span><h1>Interview Preparation</h1><p>Organise your preparation, practise your key messages and check your confidence before interview day.</p></div><div class="prep-hero-icon"><i class="fas fa-clipboard-check"></i></div></section>
<?php if ($notice): ?><div class="prep-alert success"><i class="fas fa-check-circle"></i><?= e($notice) ?></div><?php endif; ?><?php if ($error): ?><div class="prep-alert error"><i class="fas fa-exclamation-circle"></i><?= e($error) ?></div><?php endif; ?>
<section class="prep-interview-card"><div><span class="prep-label">YOUR INTERVIEW</span><h2><?= e($interview['opportunity_title']) ?></h2><p><?= e($interview['organisation'] ?: $interview['programme_name']) ?> · <?= e(ucwords(str_replace('_',' ',$interview['interview_type']))) ?></p></div><div class="prep-interview-meta"><div><i class="far fa-calendar"></i><span><?= e(date('D, d M Y', strtotime($interview['interview_date']))) ?></span></div><div><i class="far fa-clock"></i><span><?= e(date('g:i A', strtotime($interview['start_time']))) ?> – <?= e(date('g:i A', strtotime($interview['end_time']))) ?></span></div><div><i class="fas fa-map-marker-alt"></i><span><?= e($interview['location'] ?: 'Location / meeting details to be confirmed') ?></span></div><div><i class="fas fa-user-tie"></i><span><?= e(trim(($interview['interviewer_first_name'] ?? '') . ' ' . ($interview['interviewer_last_name'] ?? '')) ?: 'Interviewer details not provided') ?></span></div></div><span class="prep-status <?= e($interview['status']) ?>"><?= e(ucwords(str_replace('_',' ',$interview['status']))) ?></span></section>
<div class="prep-grid"><section class="prep-panel"><div class="prep-panel-heading"><div><span class="prep-label">STAY ORGANISED</span><h2>Preparation checklist</h2></div><strong><?= $completedCount ?>/<?= count($tasks) ?></strong></div><div class="prep-progress"><span style="width:<?= $taskPercent ?>%"></span></div><p class="prep-muted">Tick off each activity as you complete it.</p>
<div class="prep-task-list"><?php foreach ($tasks as $task): ?><form method="post" class="prep-task"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="toggle_task"><input type="hidden" name="task_id" value="<?= (int)$task['id'] ?>"><input type="hidden" name="completed" value="<?= (int)!$task['is_completed'] ?>"><button type="submit" class="prep-check <?= $task['is_completed'] ? 'checked' : '' ?>" <?= !$isUpcoming ? 'disabled' : '' ?> aria-label="Toggle task"><i class="fas fa-check"></i></button><span class="<?= $task['is_completed'] ? 'done' : '' ?>"><?= e($task['task_title']) ?></span></form><?php endforeach; ?></div>
<?php if ($isUpcoming): ?><form method="post" class="prep-add-task"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="add_task"><input name="task_title" maxlength="180" placeholder="Add your own preparation task" required><button class="prep-btn small" type="submit"><i class="fas fa-plus"></i> Add</button></form><?php endif; ?></section>
<section class="prep-panel"><span class="prep-label">VACANCY-SPECIFIC GUIDANCE</span><h2>Understand the opportunity</h2><p><?= e($interview['short_description'] ?: 'Review the vacancy details and think about how your background aligns with the opportunity.') ?></p><?php if (!empty($interview['full_description'])): ?><div class="prep-vacancy-description"><?= nl2br(e($interview['full_description'])) ?></div><?php else: ?><p class="prep-muted">A detailed vacancy description has not been provided. Use the role title and any instructions shared by the recruitment team to guide your preparation.</p><?php endif; ?>
<div class="prep-guidance"><h3>Suggested focus areas</h3><ul><li>Explain why you are interested in <strong><?= e($interview['opportunity_title']) ?></strong>.</li><li>Prepare examples that demonstrate the skills and responsibilities described in the vacancy.</li><li>Use the STAR approach: Situation, Task, Action and Result.</li><li>Prepare thoughtful questions about the role, team and expected outcomes.</li></ul></div></section></div>
<div class="prep-grid"><section class="prep-panel"><span class="prep-label">YOUR READINESS</span><h2>Readiness self-assessment</h2><p class="prep-muted">Rate your current confidence from 1 (need more preparation) to 5 (very confident). This is a personal reflection, not a hiring score.</p><div class="prep-readiness-score"><strong><?= $readinessPercent ?>%</strong><span>Self-reported confidence</span></div><form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_assessment">
<?php foreach ($assessmentAreas as $key => $label): $assessment = $assessmentByArea[$key] ?? []; ?><div class="prep-assessment-row"><label for="confidence-<?= e($key) ?>"><?= e($label) ?></label><select id="confidence-<?= e($key) ?>" name="confidence[<?= e($key) ?>]" <?= !$isUpcoming ? 'disabled' : '' ?>><?php for($n=1;$n<=5;$n++): ?><option value="<?= $n ?>" <?= (int)($assessment['confidence_level'] ?? 1)===$n?'selected':'' ?>><?= $n ?> / 5</option><?php endfor; ?></select><textarea name="reflection[<?= e($key) ?>]" rows="2" maxlength="1500" placeholder="What do you still need to practise?" <?= !$isUpcoming ? 'disabled' : '' ?>><?= e($assessment['reflection'] ?? '') ?></textarea></div><?php endforeach; ?>
<?php if ($isUpcoming): ?><button class="prep-btn" type="submit"><i class="fas fa-save"></i> Save readiness assessment</button><?php endif; ?></form></section>
<section class="prep-panel"><span class="prep-label">PREPARATION NOTES</span><h2>My key messages and notes</h2><p class="prep-muted">Capture your introduction, achievements, examples and questions to ask.</p><form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_notes"><label class="prep-field-label" for="prep-notes">Preparation notes</label><textarea id="prep-notes" name="preparation_notes" rows="6" maxlength="10000" placeholder="What should the interviewer remember about you?" <?= !$isUpcoming ? 'readonly' : '' ?>><?= e($prep['preparation_notes'] ?? '') ?></textarea><label class="prep-field-label" for="key-messages">Key examples and questions</label><textarea id="key-messages" name="key_messages" rows="5" maxlength="10000" placeholder="List achievements, STAR examples and questions..." <?= !$isUpcoming ? 'readonly' : '' ?>><?= e($prep['key_messages'] ?? '') ?></textarea><?php if ($isUpcoming): ?><button class="prep-btn" type="submit"><i class="fas fa-save"></i> Save preparation notes</button><?php endif; ?></form></section></div>
<section class="prep-panel prep-resources"><span class="prep-label">LEARNING RESOURCES</span><h2>Interview preparation resources</h2><div class="prep-resource-grid"><?php foreach ($resourceLinks as $resource): ?><a href="<?= e($resource['url']) ?>" target="_blank" rel="noopener noreferrer"><i class="fas fa-external-link-alt"></i><span><?= e($resource['label']) ?></span></a><?php endforeach; ?></div></section>
</div></main></div>
<script>
(function(){const s=document.getElementById('sidebar'),o=document.getElementById('sidebarOverlay'),t=document.getElementById('sidebarToggle'),c=document.getElementById('sidebarClose');function close(){s&&s.classList.remove('open');o&&o.classList.remove('open');document.body.style.overflow='';}if(t)t.addEventListener('click',()=>{s&&s.classList.add('open');o&&o.classList.add('open');document.body.style.overflow='hidden';});if(c)c.addEventListener('click',close);if(o)o.addEventListener('click',close);})();
</script></body></html>
