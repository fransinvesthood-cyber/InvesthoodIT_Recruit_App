<?php
/** Candidate Skills Gap Analysis & Career Development */
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('candidate');

$userId = (int) current_user_id();
$error = '';
$success = '';
$levels = [1 => 'Beginner', 2 => 'Basic', 3 => 'Intermediate', 4 => 'Advanced', 5 => 'Expert'];

function career_level_from_proficiency(string $value): int {
    return ['beginner' => 1, 'intermediate' => 3, 'advanced' => 4, 'expert' => 5][$value] ?? 1;
}
function career_split_skills(?string $text): array {
    if (!$text) return [];
    $parts = preg_split('/[,;\n\r]+/', $text);
    $clean = [];
    foreach ($parts as $part) {
        $name = trim(strip_tags((string) $part));
        $name = preg_replace('/\s+/', ' ', $name);
        if ($name !== '' && strlen($name) <= 150) $clean[] = $name;
    }
    return $clean;
}

$opportunities = Database::fetchAll(
    "SELECT id, title, organisation FROM opportunities WHERE status IN ('published','closing_soon') ORDER BY application_close_date IS NULL, application_close_date ASC, title ASC"
);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf()) {
        $error = 'Your session security token has expired. Refresh the page and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        try {
            if ($action === 'run_assessment') {
                $opportunityId = (int) ($_POST['opportunity_id'] ?? 0);
                $opportunity = Database::fetchOne(
                    "SELECT o.id, o.title, o.organisation FROM opportunities o WHERE o.id = ? AND o.status IN ('published','closing_soon') LIMIT 1",
                    'i', [$opportunityId]
                );
                if (!$opportunity) throw new RuntimeException('Please select an available vacancy.');

                $requirements = Database::fetchAll(
                    "SELECT skill_name, skill_category FROM opportunity_skills WHERE opportunity_id = ? ORDER BY skill_category, skill_name",
                    'i', [$opportunityId]
                );
                $eligibility = Database::fetchOne(
                    "SELECT required_skills, preferred_skills FROM opportunity_eligibility WHERE opportunity_id = ? LIMIT 1",
                    'i', [$opportunityId]
                );
                foreach (career_split_skills($eligibility['required_skills'] ?? '') as $name) $requirements[] = ['skill_name' => $name, 'skill_category' => 'required'];
                foreach (career_split_skills($eligibility['preferred_skills'] ?? '') as $name) $requirements[] = ['skill_name' => $name, 'skill_category' => 'preferred'];

                $deduped = [];
                foreach ($requirements as $requirement) {
                    $name = trim((string) ($requirement['skill_name'] ?? ''));
                    if ($name === '') continue;
                    $key = strtolower($name);
                    $category = (string) ($requirement['skill_category'] ?? 'required');
                    $isPreferred = (strpos($category, 'preferred') !== false);
                    if (!isset($deduped[$key])) $deduped[$key] = ['name' => $name, 'category' => $isPreferred ? 'preferred' : 'required'];
                    elseif (!$isPreferred) $deduped[$key]['category'] = 'required';
                }
                if (!$deduped) throw new RuntimeException('This vacancy does not yet have skills requirements configured. Please choose another vacancy or ask the recruiter to update its requirements.');

                $candidateSkills = Database::fetchAll(
                    "SELECT s.name, cs.proficiency FROM candidate_skills cs INNER JOIN skills s ON s.id = cs.skill_id WHERE cs.user_id = ?",
                    'i', [$userId]
                );
                $candidateMap = [];
                foreach ($candidateSkills as $skill) $candidateMap[strtolower($skill['name'])] = career_level_from_proficiency((string) $skill['proficiency']);

                $items = [];
                $weightedReadiness = 0.0; $totalWeight = 0; $matched = 0; $gaps = 0;
                foreach (array_values($deduped) as $index => $requirement) {
                    $name = $requirement['name'];
                    $target = $requirement['category'] === 'preferred' ? 2 : 3;
                    $defaultCurrent = $candidateMap[strtolower($name)] ?? 1;
                    $submitted = $_POST['levels'][$index] ?? $defaultCurrent;
                    $current = filter_var($submitted, FILTER_VALIDATE_INT);
                    if ($current === false || $current < 1 || $current > 5) $current = $defaultCurrent;
                    $gap = max(0, $target - $current);
                    $status = $gap === 0 ? 'met' : ($current === 1 && !isset($candidateMap[strtolower($name)]) ? 'missing' : 'development_needed');
                    $weight = $requirement['category'] === 'required' ? 2 : 1;
                    $weightedReadiness += (min($current, $target) / $target) * $weight;
                    $totalWeight += $weight;
                    if ($status === 'met') $matched++; else $gaps++;
                    $items[] = ['name' => $name, 'category' => $requirement['category'], 'current' => $current, 'target' => $target, 'gap' => $gap, 'status' => $status];
                }
                $readiness = $totalWeight > 0 ? (int) round(($weightedReadiness / $totalWeight) * 100) : 0;
                $conn = Database::getConnection();
                Database::beginTransaction();
                try {
                    Database::execute(
                        "INSERT INTO candidate_career_assessments (candidate_id, opportunity_id, vacancy_title, organisation, readiness_percent, skills_count, matched_count, gap_count) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                        'iissiiii', [$userId, $opportunityId, $opportunity['title'], $opportunity['organisation'] ?? null, $readiness, count($items), $matched, $gaps]
                    );
                    $assessmentId = Database::lastInsertId();
                    foreach ($items as $item) {
                        Database::execute(
                            "INSERT INTO candidate_career_assessment_items (assessment_id, skill_name, skill_category, current_level, target_level, gap_level, match_status) VALUES (?, ?, ?, ?, ?, ?, ?)",
                            'issiiis', [$assessmentId, $item['name'], $item['category'], $item['current'], $item['target'], $item['gap'], $item['status']]
                        );
                    }
                    $start = date('Y-m-d'); $targetDate = date('Y-m-d', strtotime('+60 days'));
                    Database::execute(
                        "INSERT INTO candidate_development_plans (candidate_id, assessment_id, title, objective, start_date, target_date) VALUES (?, ?, ?, ?, ?, ?)",
                        'iissss', [$userId, $assessmentId, 'Career development plan: ' . $opportunity['title'], 'Close the identified skills gaps and improve readiness for ' . $opportunity['title'] . '.', $start, $targetDate]
                    );
                    $planId = Database::lastInsertId();
                    foreach ($items as $item) {
                        if ($item['gap'] <= 0) continue;
                        $priority = $item['category'] === 'required' ? 'high' : 'medium';
                        $due = date('Y-m-d', strtotime('+' . min(60, max(14, $item['gap'] * 21)) . ' days'));
                        $title = 'Develop ' . $item['name'] . ' (' . $levels[$item['target']] . ')';
                        $details = 'Current self-assessed level: ' . $levels[$item['current']] . '. Target level: ' . $levels[$item['target']] . '. Choose a course, practical project or guided exercise, then record evidence of what you learned.';
                        $itemRow = Database::fetchOne("SELECT id FROM candidate_career_assessment_items WHERE assessment_id = ? AND skill_name = ? LIMIT 1", 'is', [$assessmentId, $item['name']]);
                        Database::execute(
                            "INSERT INTO candidate_development_activities (plan_id, assessment_item_id, skill_name, title, details, priority, due_date) VALUES (?, ?, ?, ?, ?, ?, ?)",
                            'iisssss', [$planId, $itemRow['id'] ?? null, $item['name'], $title, $details, $priority, $due]
                        );
                    }
                    Database::commit();
                    $success = 'Your skills gap analysis is complete. A development plan has been created from the gaps identified.';
                } catch (Throwable $txError) {
                    Database::rollback();
                    throw $txError;
                }
            } elseif ($action === 'update_activity') {
                $activityId = (int) ($_POST['activity_id'] ?? 0);
                $status = (string) ($_POST['status'] ?? 'not_started');
                $progress = filter_var($_POST['progress_percent'] ?? 0, FILTER_VALIDATE_INT);
                $notes = trim((string) ($_POST['completion_notes'] ?? ''));
                if (!in_array($status, ['not_started','in_progress','completed'], true)) throw new RuntimeException('Invalid activity status.');
                if ($progress === false || $progress < 0 || $progress > 100) throw new RuntimeException('Progress must be between 0 and 100.');
                if ($status === 'completed') $progress = 100;
                if ($status === 'not_started') $progress = 0;
                $updated = Database::execute(
                    "UPDATE candidate_development_activities a INNER JOIN candidate_development_plans p ON p.id = a.plan_id SET a.status = ?, a.progress_percent = ?, a.completion_notes = ? WHERE a.id = ? AND p.candidate_id = ?",
                    'sisii', [$status, $progress, $notes, $activityId, $userId]
                );
                if ($updated < 0) throw new RuntimeException('The activity could not be updated.');
                $success = 'Development activity updated.';
            } elseif ($action === 'add_activity') {
                $planId = (int) ($_POST['plan_id'] ?? 0);
                $plan = Database::fetchOne("SELECT id FROM candidate_development_plans WHERE id = ? AND candidate_id = ? AND status = 'active'", 'ii', [$planId, $userId]);
                $skill = trim((string) ($_POST['skill_name'] ?? ''));
                $title = trim((string) ($_POST['title'] ?? ''));
                $details = trim((string) ($_POST['details'] ?? ''));
                $dueDate = (string) ($_POST['due_date'] ?? '');
                $date = DateTime::createFromFormat('Y-m-d', $dueDate);
                if (!$plan || $skill === '' || $title === '' || strlen($title) > 190 || !$date || $date->format('Y-m-d') !== $dueDate) throw new RuntimeException('Complete the development activity details with a valid due date.');
                Database::execute("INSERT INTO candidate_development_activities (plan_id, skill_name, title, details, due_date) VALUES (?, ?, ?, ?, ?)", 'issss', [$planId, $skill, $title, $details, $dueDate]);
                $success = 'Development activity added.';
            }
        } catch (Throwable $ex) {
            error_log('[Career Development] ' . $ex->getMessage());
            $error = $ex instanceof RuntimeException ? $ex->getMessage() : 'The request could not be completed. Please try again.';
        }
    }
}

$latestAssessment = Database::fetchOne(
    "SELECT a.*, o.title AS current_opportunity_title FROM candidate_career_assessments a LEFT JOIN opportunities o ON o.id = a.opportunity_id WHERE a.candidate_id = ? ORDER BY a.created_at DESC, a.id DESC LIMIT 1",
    'i', [$userId]
);
$assessmentItems = $latestAssessment ? Database::fetchAll("SELECT * FROM candidate_career_assessment_items WHERE assessment_id = ? ORDER BY FIELD(match_status,'missing','development_needed','met'), skill_name", 'i', [(int) $latestAssessment['id']]) : [];
$plans = Database::fetchAll("SELECT p.*, a.vacancy_title, a.readiness_percent, (SELECT COUNT(*) FROM candidate_development_activities x WHERE x.plan_id = p.id) AS activity_count, (SELECT COUNT(*) FROM candidate_development_activities x WHERE x.plan_id = p.id AND x.status = 'completed') AS completed_count FROM candidate_development_plans p INNER JOIN candidate_career_assessments a ON a.id = p.assessment_id WHERE p.candidate_id = ? ORDER BY p.created_at DESC", 'i', [$userId]);
$activities = $plans ? Database::fetchAll("SELECT x.*, p.title AS plan_title FROM candidate_development_activities x INNER JOIN candidate_development_plans p ON p.id = x.plan_id WHERE p.candidate_id = ? AND p.status = 'active' ORDER BY FIELD(x.priority,'critical','high','medium','low'), x.due_date ASC", 'i', [$userId]) : [];
$user = current_user();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Career Development | Investhood IT</title>
<link rel="stylesheet" href="<?= e(url('css/all.min.css')) ?>"><link rel="stylesheet" href="<?= e(url('css/styles.css')) ?>">
<link rel="stylesheet" href="<?= e(url('candidate/theme.css')) ?>?v=20261201-careerdev1">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<style>
.career-page .dash-content{min-width:0;width:calc(100% - 260px);margin-left:260px;box-sizing:border-box}.career-page .dash-content>.container{width:100%;max-width:1240px;margin:auto;padding:1.5rem 2rem 3rem;box-sizing:border-box}.career-page .cd-hero{padding:1.5rem;border-radius:16px;background:linear-gradient(120deg,#173b79,#2563eb);color:#fff;margin-bottom:1.25rem}.career-page .cd-hero h1{margin:0 0 .45rem;color:#fff}.career-page .cd-hero p{margin:0;color:#e5edff;max-width:760px;line-height:1.6}.career-page .cd-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:1rem;margin:1rem 0 1.3rem}.career-page .cd-stat,.career-page .cd-panel{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:1.15rem;box-shadow:0 4px 16px rgba(15,23,42,.04);min-width:0}.career-page .cd-stat strong{display:block;font-size:1.65rem;color:#1d4ed8}.career-page .cd-stat span{color:#64748b;font-size:.86rem}.career-page .cd-panel{margin-bottom:1.2rem}.career-page .cd-panel h2{font-size:1.08rem;margin:0 0 .35rem}.career-page .cd-muted{color:#64748b;font-size:.88rem;line-height:1.5}.career-page .cd-form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.9rem}.career-page .cd-field{display:flex;flex-direction:column;gap:.4rem;min-width:0}.career-page .cd-field label{font-size:.85rem;font-weight:650}.career-page .cd-field input,.career-page .cd-field select,.career-page .cd-field textarea{width:100%;max-width:100%;min-height:42px;padding:.65rem .75rem;border:1px solid #cbd5e1;border-radius:9px;background:#fff;color:#1e293b;box-sizing:border-box}.career-page .cd-field textarea{min-height:82px}.career-page .cd-btn{border:0;border-radius:9px;padding:.72rem 1rem;background:#1d4ed8;color:white;font-weight:700;cursor:pointer}.career-page .cd-btn:hover{background:#1e40af}.career-page .cd-table-wrap{overflow-x:auto}.career-page .cd-table{width:100%;border-collapse:collapse;min-width:620px}.career-page .cd-table th,.career-page .cd-table td{text-align:left;padding:.75rem .65rem;border-bottom:1px solid #e8edf4;font-size:.86rem;vertical-align:middle}.career-page .cd-table th{color:#64748b;font-size:.75rem;text-transform:uppercase;letter-spacing:.04em}.career-page .cd-pill{display:inline-block;padding:.25rem .55rem;border-radius:99px;font-size:.72rem;font-weight:700;background:#eff6ff;color:#1d4ed8}.career-page .cd-pill.gap{background:#fff7ed;color:#c2410c}.career-page .cd-pill.met{background:#ecfdf5;color:#047857}.career-page .cd-activity{border:1px solid #e5eaf1;border-radius:11px;padding:1rem;margin:.7rem 0}.career-page .cd-activity-top{display:flex;justify-content:space-between;gap:1rem;align-items:flex-start}.career-page .cd-progress{height:8px;border-radius:99px;background:#e8eef7;overflow:hidden;margin:.55rem 0}.career-page .cd-progress span{display:block;height:100%;background:#2563eb}.career-page .cd-inline-form{display:grid;grid-template-columns:1fr 150px 130px auto;gap:.55rem;align-items:end;margin-top:.7rem}.career-page .cd-inline-form input,.career-page .cd-inline-form select{min-width:0;width:100%;padding:.55rem;border:1px solid #cbd5e1;border-radius:8px}.career-page .cd-notice{padding:.8rem 1rem;border-radius:9px;margin-bottom:1rem}.career-page .cd-error{background:#fef2f2;color:#991b1b}.career-page .cd-success{background:#ecfdf5;color:#065f46}.career-page .cd-empty{padding:1.2rem;text-align:center;color:#64748b;background:#f8fafc;border-radius:10px}.career-page .cd-assessment-row{display:grid;grid-template-columns:minmax(0,1fr) 180px;gap:.8rem;align-items:center;padding:.65rem 0;border-bottom:1px solid #edf1f6}.career-page .cd-assessment-row select{width:100%;padding:.55rem;border:1px solid #cbd5e1;border-radius:8px;background:white}
body.dark-mode.career-page .cd-panel,body.dark-mode.career-page .cd-stat,body[data-theme="dark"].career-page .cd-panel,body[data-theme="dark"].career-page .cd-stat{background:#111c2e;border-color:#2b3b53;color:#e5edf8}body.dark-mode.career-page .cd-muted,body[data-theme="dark"].career-page .cd-muted{color:#aebdd1}body.dark-mode.career-page .cd-table td,body.dark-mode.career-page .cd-table th,body[data-theme="dark"].career-page .cd-table td,body[data-theme="dark"].career-page .cd-table th{border-color:#2b3b53}body.dark-mode.career-page .cd-activity,body[data-theme="dark"].career-page .cd-activity{border-color:#344761}body.dark-mode.career-page .cd-field input,body.dark-mode.career-page .cd-field select,body.dark-mode.career-page .cd-field textarea,body.dark-mode.career-page .cd-assessment-row select,body[data-theme="dark"].career-page .cd-field input,body[data-theme="dark"].career-page .cd-field select,body[data-theme="dark"].career-page .cd-field textarea,body[data-theme="dark"].career-page .cd-assessment-row select{background:#0d1727;color:#e5edf8;border-color:#40536d}
@media(max-width:900px){.career-page .dash-content{width:100%;margin-left:0}.career-page .dash-content>.container{padding:1rem}}@media(max-width:650px){.career-page .cd-grid{grid-template-columns:1fr}.career-page .cd-form-grid{grid-template-columns:1fr}.career-page .cd-inline-form{grid-template-columns:1fr}.career-page .cd-assessment-row{grid-template-columns:1fr}.career-page .cd-hero{padding:1.1rem}.career-page .cd-activity-top{display:block}}
</style>
</head>
<body class="dashboard-page career-page"><div class="dashboard">
<aside class="sidebar" id="sidebar"><div class="sidebar__header"><a href="<?= e(url('index.php')) ?>" class="logo"><span class="logo__icon"><i class="fas fa-code"></i></span><span class="logo__text">Investhood <span class="logo__accent">IT</span></span></a><button class="sidebar__close" id="sidebarClose" aria-label="Close sidebar"><i class="fas fa-times"></i></button></div>
<nav class="sidebar__nav"><div class="sidebar__section-label">Main</div><ul class="sidebar__menu">
<li><a href="<?= e(url('candidate/dashboard.php')) ?>" class="sidebar__link"><i class="fas fa-th-large"></i> Dashboard</a></li>
<li><a href="<?= e(url('candidate/opportunities.php')) ?>" class="sidebar__link"><i class="fas fa-briefcase"></i> Opportunities</a></li>
<li><a href="<?= e(url('candidate/applications.php')) ?>" class="sidebar__link"><i class="fas fa-file-alt"></i> Applications</a></li>
<li><a href="<?= e(url('candidate/learning.php')) ?>" class="sidebar__link"><i class="fas fa-graduation-cap"></i> My Learning</a></li>
<li><a href="<?= e(url('candidate/skills.php')) ?>" class="sidebar__link"><i class="fas fa-star"></i> Skills</a></li>
<li><a href="<?= e(url('candidate/career_development.php')) ?>" class="sidebar__link active"><i class="fas fa-chart-line"></i> Career Development</a></li>
<li><a href="<?= e(url('candidate/certifications.php')) ?>" class="sidebar__link"><i class="fas fa-certificate"></i> Certifications</a></li>
<li><a href="<?= e(url('candidate/profile.php')) ?>" class="sidebar__link"><i class="fas fa-user"></i> My Profile</a></li></ul></nav>
<div class="sidebar__footer"><div class="sidebar__user"><div class="sidebar__user-avatar"><img src="<?= e(url('candidate/avatar.php')) ?>" alt="Profile"></div><div class="sidebar__user-info"><span class="sidebar__user-name"><?= e($user['fullname'] ?? 'Candidate') ?></span><span class="sidebar__user-role">Candidate</span></div></div><a href="<?= e(url('auth/logout.php')) ?>" class="sidebar__logout"><i class="fas fa-sign-out-alt"></i> Sign Out</a></div></aside>
<main class="dash-content"><div class="container">
<div class="cd-hero"><h1><i class="fas fa-route"></i> Career Development & Skills Gap Analysis</h1><p>Compare your current skills with a vacancy, understand the competencies you need to strengthen, and turn those gaps into a practical development plan.</p></div>
<?php if ($error): ?><div class="cd-notice cd-error" role="alert"><?= e($error) ?></div><?php endif; ?><?php if ($success): ?><div class="cd-notice cd-success" role="status"><?= e($success) ?></div><?php endif; ?>
<div class="cd-grid"><div class="cd-stat"><strong><?= $latestAssessment ? (int) $latestAssessment['readiness_percent'] . '%' : '—' ?></strong><span>Latest vacancy readiness (self-assessed)</span></div><div class="cd-stat"><strong><?= $latestAssessment ? (int) $latestAssessment['gap_count'] : 0 ?></strong><span>Skills needing development in latest assessment</span></div><div class="cd-stat"><strong><?= count(array_filter($activities, static fn($a) => $a['status'] === 'completed')) ?>/<?= count($activities) ?></strong><span>Development activities completed</span></div></div>
<section class="cd-panel"><h2><i class="fas fa-bullseye"></i> Assess your skills against a vacancy</h2><p class="cd-muted">Choose a published vacancy. We will use its configured required and preferred skills, along with the skills in your candidate profile. You can adjust your self-assessed level before saving.</p>
<form method="get" action="<?= e(url('candidate/career_development.php')) ?>" class="cd-form-grid" style="align-items:end"><div class="cd-field"><label for="opportunity_id">Target vacancy</label><select id="opportunity_id" name="opportunity_id" required><option value="">Select a vacancy</option><?php foreach ($opportunities as $op): ?><option value="<?= (int) $op['id'] ?>" <?= (int) ($_GET['opportunity_id'] ?? 0) === (int) $op['id'] ? 'selected' : '' ?>><?= e($op['title']) ?><?= !empty($op['organisation']) ? ' — ' . e($op['organisation']) : '' ?></option><?php endforeach; ?></select></div><div><button class="cd-btn" type="submit"><i class="fas fa-list-check"></i> Load skills to assess</button></div></form>
<?php
$selectedOpportunity = null; $selectedRequirements = [];
if (!empty($_GET['opportunity_id'])) {
 $selectedOpportunity = Database::fetchOne("SELECT id,title,organisation FROM opportunities WHERE id = ? AND status IN ('published','closing_soon')", 'i', [(int) $_GET['opportunity_id']]);
 if ($selectedOpportunity) {
  $selectedRequirements = Database::fetchAll("SELECT skill_name,skill_category FROM opportunity_skills WHERE opportunity_id = ? ORDER BY skill_category,skill_name", 'i', [(int) $selectedOpportunity['id']]);
  $elig = Database::fetchOne("SELECT required_skills,preferred_skills FROM opportunity_eligibility WHERE opportunity_id = ? LIMIT 1", 'i', [(int) $selectedOpportunity['id']]);
  foreach (career_split_skills($elig['required_skills'] ?? '') as $n) $selectedRequirements[] = ['skill_name'=>$n,'skill_category'=>'required'];
  foreach (career_split_skills($elig['preferred_skills'] ?? '') as $n) $selectedRequirements[] = ['skill_name'=>$n,'skill_category'=>'preferred'];
  $tmp=[]; foreach($selectedRequirements as $r){$n=trim($r['skill_name']);if($n==='')continue;$k=strtolower($n);$pref=strpos((string)$r['skill_category'],'preferred')!==false;if(!isset($tmp[$k]))$tmp[$k]=['skill_name'=>$n,'skill_category'=>$pref?'preferred':'required'];elseif(!$pref)$tmp[$k]['skill_category']='required';} $selectedRequirements=array_values($tmp);
 }
}
if ($selectedOpportunity && $selectedRequirements):
 $known=Database::fetchAll("SELECT s.name,cs.proficiency FROM candidate_skills cs INNER JOIN skills s ON s.id=cs.skill_id WHERE cs.user_id=?",'i',[$userId]);$knownMap=[];foreach($known as $k)$knownMap[strtolower($k['name'])]=career_level_from_proficiency($k['proficiency']);
?>
<form method="post" class="cd-assessment-form" style="margin-top:1.2rem"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="run_assessment"><input type="hidden" name="opportunity_id" value="<?= (int)$selectedOpportunity['id'] ?>"><h3><?= e($selectedOpportunity['title']) ?> <small class="cd-muted">— <?= count($selectedRequirements) ?> skills</small></h3>
<?php foreach($selectedRequirements as $i=>$r):$current=$knownMap[strtolower($r['skill_name'])]??1;$target=$r['skill_category']==='preferred'?2:3; ?><div class="cd-assessment-row"><div><strong><?= e($r['skill_name']) ?></strong><div class="cd-muted"><?= e(ucfirst($r['skill_category'])) ?> requirement · Target: <?= e($levels[$target]) ?><?= isset($knownMap[strtolower($r['skill_name'])]) ? ' · In your skills profile' : ' · Not yet listed in your skills profile' ?></div></div><div><label class="cd-muted" for="level_<?= $i ?>">Your current level</label><select id="level_<?= $i ?>" name="levels[<?= $i ?>]"><?php foreach($levels as $lv=>$label):?><option value="<?= $lv ?>" <?= $current===$lv?'selected':'' ?>><?= e($label) ?></option><?php endforeach;?></select></div></div><?php endforeach; ?>
<p class="cd-muted">Your readiness result is an indicative self-assessment, not a hiring decision or guarantee of selection.</p><button class="cd-btn" type="submit"><i class="fas fa-chart-pie"></i> Calculate skills gap & create plan</button></form>
<?php elseif ($selectedOpportunity): ?><div class="cd-empty">No skill requirements are configured for this vacancy yet.</div><?php endif; ?>
</section>
<?php if ($latestAssessment): ?>
<section class="cd-panel"><h2><i class="fas fa-chart-bar"></i> Latest skills gap analysis</h2><p class="cd-muted">Assessment for <strong><?= e($latestAssessment['vacancy_title']) ?></strong> on <?= e(date('d M Y', strtotime($latestAssessment['created_at']))) ?>. Readiness is calculated from your self-reported levels against the vacancy's configured skill targets.</p><div class="cd-progress"><span style="width:<?= (int)$latestAssessment['readiness_percent'] ?>%"></span></div><p><strong><?= (int)$latestAssessment['readiness_percent'] ?>% indicative readiness</strong> · <?= (int)$latestAssessment['matched_count'] ?> met · <?= (int)$latestAssessment['gap_count'] ?> need development</p>
<div class="cd-table-wrap"><table class="cd-table"><thead><tr><th>Skill</th><th>Type</th><th>Current</th><th>Target</th><th>Gap</th><th>Status</th></tr></thead><tbody><?php foreach($assessmentItems as $item): ?><tr><td><strong><?= e($item['skill_name']) ?></strong></td><td><?= e(ucfirst($item['skill_category'])) ?></td><td><?= e($levels[(int)$item['current_level']] ?? '—') ?></td><td><?= e($levels[(int)$item['target_level']] ?? '—') ?></td><td><?= (int)$item['gap_level'] ?></td><td><span class="cd-pill <?= $item['match_status']==='met'?'met':'gap' ?>"><?= e(str_replace('_',' ',ucfirst($item['match_status']))) ?></span></td></tr><?php endforeach; ?></tbody></table></div></section>
<?php endif; ?>
<section class="cd-panel"><h2><i class="fas fa-calendar-check"></i> My development plans</h2><p class="cd-muted">Plans are generated from your assessment gaps. Update activities as you learn and add evidence or completion notes.</p>
<?php if (!$plans): ?><div class="cd-empty">You do not have a development plan yet. Select a vacancy above and complete your first skills assessment.</div><?php else: foreach($plans as $plan):$pct=(int)$plan['activity_count']>0?(int)round(((int)$plan['completed_count']/(int)$plan['activity_count'])*100):0; ?><div class="cd-activity"><div class="cd-activity-top"><div><h3 style="margin:0 0 .3rem"><?= e($plan['title']) ?></h3><div class="cd-muted">Target: <?= e(date('d M Y',strtotime($plan['target_date']))) ?> · <?= (int)$plan['completed_count'] ?>/<?= (int)$plan['activity_count'] ?> activities complete</div></div><span class="cd-pill"><?= e(ucfirst($plan['status'])) ?></span></div><div class="cd-progress"><span style="width:<?= $pct ?>%"></span></div><small class="cd-muted"><?= $pct ?>% plan progress · vacancy readiness at creation: <?= (int)$plan['readiness_percent'] ?>%</small></div><?php endforeach; endif; ?>
</section>
<section class="cd-panel"><h2><i class="fas fa-tasks"></i> Development activities</h2>
<?php if (!$activities): ?><div class="cd-empty">No outstanding activities. Complete an assessment to generate targeted activities.</div><?php else: foreach($activities as $activity): ?><div class="cd-activity"><div class="cd-activity-top"><div><strong><?= e($activity['title']) ?></strong><div class="cd-muted"><?= e($activity['skill_name']) ?> · Due <?= e(date('d M Y',strtotime($activity['due_date']))) ?> · <?= e(ucfirst($activity['priority'])) ?> priority</div></div><span class="cd-pill <?= $activity['status']==='completed'?'met':'' ?>"><?= e(str_replace('_',' ',ucfirst($activity['status']))) ?></span></div><p class="cd-muted"><?= e($activity['details'] ?? '') ?></p><div class="cd-progress"><span style="width:<?= (int)$activity['progress_percent'] ?>%"></span></div><form method="post" class="cd-inline-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="update_activity"><input type="hidden" name="activity_id" value="<?= (int)$activity['id'] ?>"><div class="cd-field"><label>Status</label><select name="status"><option value="not_started" <?= $activity['status']==='not_started'?'selected':'' ?>>Not started</option><option value="in_progress" <?= $activity['status']==='in_progress'?'selected':'' ?>>In progress</option><option value="completed" <?= $activity['status']==='completed'?'selected':'' ?>>Completed</option></select></div><div class="cd-field"><label>Progress %</label><input type="number" name="progress_percent" min="0" max="100" value="<?= (int)$activity['progress_percent'] ?>"></div><div class="cd-field"><label>Completion note</label><input type="text" name="completion_notes" maxlength="1000" value="<?= e($activity['completion_notes'] ?? '') ?>" placeholder="Course, project or evidence"></div><button class="cd-btn" type="submit">Save</button></form></div><?php endforeach; endif; ?>
<?php if ($plans): ?><form method="post" class="cd-panel" style="background:#f8fafc;margin-top:1rem"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="add_activity"><h3 style="margin:0 0 .8rem">Add your own development activity</h3><div class="cd-form-grid"><div class="cd-field"><label>Development plan</label><select name="plan_id" required><?php foreach($plans as $p):if($p['status']!=='active')continue;?><option value="<?= (int)$p['id'] ?>"><?= e($p['title']) ?></option><?php endforeach;?></select></div><div class="cd-field"><label>Skill area</label><input name="skill_name" maxlength="150" required placeholder="e.g. SQL"></div><div class="cd-field"><label>Activity title</label><input name="title" maxlength="190" required placeholder="e.g. Complete SQL fundamentals course"></div><div class="cd-field"><label>Due date</label><input type="date" name="due_date" min="<?= e(date('Y-m-d')) ?>" required></div><div class="cd-field" style="grid-column:1/-1"><label>Details / learning outcome</label><textarea name="details" maxlength="4000" placeholder="Describe the course, practice task or project you plan to complete"></textarea></div></div><button class="cd-btn" type="submit" style="margin-top:.8rem">Add activity</button></form><?php endif; ?>
</section>
</div></main></div>
<script src="<?= e(url('js/main.js')) ?>"></script>
</body></html>
