<?php
/**
 * Candidate Assessment Practice: technical and soft-skills MCQ games.
 * All scoring is performed server-side; question ownership and answers are
 * loaded from the database, never trusted from submitted form data.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('candidate');

$candidateId = (int) current_user_id();
$category = (string) ($_GET['category'] ?? $_POST['category'] ?? 'technical');
$category = in_array($category, ['technical', 'soft'], true) ? $category : 'technical';
$mode = (string) ($_GET['mode'] ?? 'practice');
$mode = in_array($mode, ['practice', 'timed'], true) ? $mode : 'practice';
$error = '';
$result = null;
$questions = [];

function assessment_questions(string $category, int $limit = 10): array {
    return Database::fetchAll(
        "SELECT id, category, topic, question_text, option_a, option_b, option_c, option_d, explanation
         FROM candidate_assessment_questions
         WHERE category = ? AND is_active = 1
         ORDER BY RAND() LIMIT " . max(1, min(20, $limit)),
        's', [$category]
    );
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_quiz') {
    if (!validate_csrf()) {
        $error = 'Your session security token has expired. Refresh the page and try again.';
    } else {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['question_ids'] ?? [])))));
        $answers = (array) ($_POST['answers'] ?? []);
        if (!$ids || count($ids) > 20) {
            $error = 'The quiz could not be submitted. Please start a new practice round.';
        } else {
            $marks = 0;
            $review = [];
            foreach ($ids as $qid) {
                $q = Database::fetchOne(
                    "SELECT id, category, topic, question_text, option_a, option_b, option_c, option_d, correct_option, explanation
                     FROM candidate_assessment_questions WHERE id = ? AND category = ? AND is_active = 1",
                    'is', [$qid, $category]
                );
                if (!$q) continue;
                $selected = strtoupper((string) ($answers[$qid] ?? ''));
                if (!in_array($selected, ['A','B','C','D'], true)) $selected = '';
                $correct = strtoupper((string) $q['correct_option']);
                $isCorrect = ($selected !== '' && hash_equals($correct, $selected));
                if ($isCorrect) $marks++;
                $review[] = [
                    'question' => $q['question_text'],
                    'selected' => $selected,
                    'correct' => $correct,
                    'correct_text' => $q['option_' . strtolower($correct)],
                    'explanation' => $q['explanation'],
                    'is_correct' => $isCorrect
                ];
            }
            $total = count($review);
            if ($total > 0) {
                Database::execute(
                    "INSERT INTO candidate_assessment_attempts (candidate_id, category, mode, total_questions, score, completed_at)
                     VALUES (?, ?, ?, ?, ?, NOW())",
                    'issii', [$candidateId, $category, $mode, $total, $marks]
                );
                $attemptId = Database::lastInsertId();
                foreach ($review as $item) {
                    Database::execute(
                        "INSERT INTO candidate_assessment_attempt_answers (attempt_id, question_text, selected_option, correct_option, is_correct)
                         VALUES (?, ?, ?, ?, ?)",
                        'isssi', [$attemptId, $item['question'], $item['selected'], $item['correct'], $item['is_correct'] ? 1 : 0]
                    );
                }
                $result = ['score' => $marks, 'total' => $total, 'percent' => (int) round(($marks / $total) * 100), 'review' => $review];
            } else {
                $error = 'No valid questions were submitted. Please start again.';
            }
        }
    }
}

if (!$result) {
    $questions = assessment_questions($category, 20);
    if (!$questions && !$error) $error = 'There are no active questions in this category yet. Please try again later.';
}
$history = Database::fetchAll(
    "SELECT category, mode, total_questions, score, completed_at
     FROM candidate_assessment_attempts WHERE candidate_id = ?
     ORDER BY completed_at DESC LIMIT 8",
    'i', [$candidateId]
);
$categoryLabel = $category === 'technical' ? 'Technical skills' : 'Soft skills';

// Build MEANDER vocabulary from the active technical and soft-skills assessment bank.
// Words are sampled from real question content; clues retain the source topic/category.
$meanderRows = Database::fetchAll(
    "SELECT category, topic, question_text, explanation, option_a, option_b, option_c, option_d
     FROM candidate_assessment_questions WHERE is_active = 1 AND category IN ('technical','soft')
     ORDER BY RAND() LIMIT 250"
);
$meanderBuckets = [3 => [], 4 => [], 5 => [], 6 => []];
$meanderStop = array_fill_keys(preg_split('/\\s+/', 'THE AND FOR ARE BUT NOT YOU ALL ANY CAN HAD HER WAS ONE OUR OUT DAY GET HAS HIM HIS HOW ITS LET NEW NOW OLD SEE WAY WHO DID OWN SAY SHE TOO USE THAT THIS WITH FROM HAVE WERE THEY BEEN WILL EACH MAKE LIKE LONG LOOK MANY SOME THEN THEM WHAT WHEN YOUR ABOUT AFTER AGAIN ALSO BACK BEING BOTH COME DOES DOWN EVEN EVERY FIND FIRST GOOD INTO JUST KNOW LAST MADE MORE MOST MUCH MUST ONLY OTHER OVER SUCH TAKE THAN THERE THESE THOSE THROUGH UNDER VERY WHERE WHICH WHILE WOULD WORK YOURSELF QUESTION ANSWER SELECT OPTION CORRECT'), true);
foreach ($meanderRows as $row) {
    $cat = ($row['category'] ?? '') === 'technical' ? 'Technical skills' : 'Soft skills';
    $topic = trim((string) ($row['topic'] ?? 'General')) ?: 'General';
    $source = trim(implode(' ', array_map(static fn($v) => (string) $v, [
        $row['topic'] ?? '', $row['question_text'] ?? '', $row['explanation'] ?? '',
        $row['option_a'] ?? '', $row['option_b'] ?? '', $row['option_c'] ?? '', $row['option_d'] ?? ''
    ])));
    preg_match_all('/[A-Za-z]{3,6}/', $source, $matches);
    foreach (array_unique($matches[0] ?? []) as $token) {
        $word = strtoupper($token);
        $len = strlen($word);
        if (!isset($meanderBuckets[$len]) || isset($meanderStop[strtoupper($token)])) continue;
        if (count(array_unique(str_split($word))) < 2) continue;
        $clue = $cat . ' · ' . $topic . ': identify a key term from this assessment area.';
        $meanderBuckets[$len][$word] = ['answer' => $word, 'clue' => $clue];
    }
}
$meanderWordPacks = [];
$meanderUsedWords = [];
for ($setNo = 0; $setNo < 5; $setNo++) {
    $pack = [];
    foreach ([3, 4, 5, 6] as $wordLength) {
        $available = array_values(array_filter($meanderBuckets[$wordLength], static fn($item) => !isset($meanderUsedWords[$item['answer']])));
        if (!$available) $available = array_values($meanderBuckets[$wordLength]);
        if (!$available) continue;
        $pick = $available[random_int(0, count($available) - 1)];
        $meanderUsedWords[$pick['answer']] = true;
        $pack[] = $pick;
    }
    if (count($pack) === 4) $meanderWordPacks[] = $pack;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Assessment Practice | Investhood IT</title>
<link rel="stylesheet" href="<?= e(url('css/all.min.css')) ?>">
<link rel="stylesheet" href="<?= e(url('css/styles.css')) ?>">
<link rel="stylesheet" href="<?= e(url('candidate/theme.css')) ?>?v=20261207-assessment1">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<style>
.assessment-page .dash-content{flex:1 1 auto;min-width:0;width:auto;margin:0 0 0 260px;padding:0;box-sizing:border-box;max-width:none;overflow-x:hidden}
.assessment-page .assess-wrap{width:100%;box-sizing:border-box}
.assess-wrap{max-width:1100px;margin:0 auto;padding:28px 22px 60px;min-width:0}
.assess-hero{padding:26px;border-radius:18px;background:linear-gradient(125deg,#102a56,#2457a7);color:#fff;margin-bottom:22px}
.assess-hero h1{margin:0 0 8px;font-size:clamp(1.45rem,3vw,2rem)}.assess-hero p{margin:0;opacity:.9;max-width:720px;line-height:1.6}
.assess-tabs{display:flex;gap:10px;flex-wrap:wrap;margin:18px 0}.assess-tabs a{padding:10px 15px;border:1px solid #d7dfeb;border-radius:10px;text-decoration:none;color:inherit;font-weight:700;background:#fff}
.assess-tabs a.active{background:#eaf1ff;border-color:#7ba5ed;color:#174a9a}
.assess-grid{display:grid;grid-template-columns:minmax(0,1fr) 300px;gap:20px;align-items:start}
.assess-card{background:#fff;border:1px solid #e1e7ef;border-radius:15px;padding:20px;margin-bottom:16px;box-shadow:0 4px 14px rgba(15,23,42,.04);min-width:0}
.assess-q{padding:17px 0;border-bottom:1px solid #edf0f5}.assess-q:last-child{border:0}.assess-q h3{font-size:1rem;line-height:1.5;margin:0 0 12px}
.assess-option{display:flex;gap:10px;align-items:flex-start;padding:11px 12px;border:1px solid #dfe5ee;border-radius:10px;margin:8px 0;cursor:pointer;line-height:1.45}
.assess-option:hover{border-color:#7ba5ed;background:#f7faff}.assess-option input{margin-top:3px;flex:0 0 auto}
.assess-btn{border:0;border-radius:10px;background:#2457a7;color:#fff;padding:12px 18px;font-weight:750;cursor:pointer}.assess-btn:disabled{opacity:.55;cursor:not-allowed}
.assess-muted{color:#64748b;font-size:.9rem}.assess-stat{font-size:1.7rem;font-weight:800}.assess-result{border-left:5px solid #2457a7}
.assess-review{padding:12px;border-radius:10px;background:#f7f9fc;margin:10px 0}.assess-review.good{border-left:4px solid #15945a}.assess-review.bad{border-left:4px solid #d97706}
.assess-alert{padding:12px 14px;border-radius:10px;margin-bottom:14px;background:#fff1f0;color:#9f2922}
.assess-history{width:100%;border-collapse:collapse}.assess-history th,.assess-history td{text-align:left;padding:9px;border-bottom:1px solid #edf0f5;font-size:.88rem}

.game-hub-head{display:flex;justify-content:space-between;gap:12px;align-items:flex-start;flex-wrap:wrap}
.game-score-pill{background:#edf4ff;color:#174a9a;border-radius:999px;padding:7px 12px;font-size:.82rem;font-weight:800}
.game-cards{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px;margin:18px 0}
.game-tile{border:1px solid #dfe5ee;background:#fff;border-radius:12px;padding:13px 10px;text-align:left;cursor:pointer;color:inherit;min-width:0}
.game-tile.active,.game-tile:hover{border-color:#6794e5;background:#f3f7ff}
.game-tile strong,.game-tile small{display:block}.game-tile strong{font-size:.9rem;margin:7px 0}.game-tile small{font-size:.78rem;color:#64748b;line-height:1.4}
.game-icon{font-size:1.25rem;color:#2457a7}
.game-stage{border-top:1px solid #e8edf4;padding-top:16px;min-height:110px}
.game-fullscreen{margin-left:auto}.game-stage:fullscreen{background:#f8fafc;color:#0f172a;padding:clamp(16px,4vw,44px);overflow:auto}.game-stage:fullscreen .chess-board{width:min(78vh, min(78vw,680px))}.game-stage:fullscreen .crossword-shell,.game-stage:fullscreen .zip-shell{max-width:900px;margin:auto}
.chess-layout{display:grid;grid-template-columns:minmax(0,1fr) minmax(220px,.65fr);gap:18px;align-items:start}.chess-panel{padding:14px;border:1px solid #dbe3ef;border-radius:14px;background:#f8fafc}.chess-square{user-select:none}.crossword-shell{padding:clamp(14px,3vw,24px);border-radius:18px;background:linear-gradient(135deg,#eff6ff,#f5f3ff);border:1px solid #dbeafe}.crossword-grid{grid-template-columns:repeat(7,minmax(34px,52px));gap:4px}.crossword-cell{width:100%;height:auto;aspect-ratio:1;border-radius:8px;font-size:clamp(.95rem,2vw,1.3rem);box-shadow:0 2px 5px #0f172a12}.crossword-cell:focus{outline:3px solid #60a5fa;z-index:1}.crossword-clues{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.crossword-clue-card{padding:12px;border:1px solid #dbe3ef;border-radius:12px;background:#fff}.crossword-clue-card h4{margin:0 0 8px}.crossword-clue{display:block;padding:5px 0;font-size:.9rem}.zip-grid{grid-template-columns:repeat(6,minmax(40px,66px));gap:5px}.zip-cell{position:relative;border-radius:14px;font-size:1rem;transition:background .12s,border-color .12s}.zip-cell.path{background:#bbf7d0;border:2px solid #16a34a;color:#14532d}.zip-cell.path:before{content:"";position:absolute;inset:5px;border:3px solid #22c55e;border-radius:45%;opacity:.55}.zip-cell.endpoint{background:#dbeafe;border:2px solid #2563eb}.zip-cell.wrong{background:#fee2e2!important;border:2px solid #dc2626!important;color:#991b1b!important}.zip-cell.current{box-shadow:0 0 0 3px #16a34a}.zip-cell.path:after{content:"";position:absolute;width:10px;height:10px;border-radius:50%;background:#15803d;right:5px;bottom:5px}
@media(max-width:760px){.chess-layout{grid-template-columns:1fr}.crossword-clues{grid-template-columns:1fr}.crossword-grid{grid-template-columns:repeat(7,minmax(30px,1fr))}.zip-grid{grid-template-columns:repeat(6,minmax(34px,1fr))}}
.game-stage h3{margin:0 0 8px}.game-stage .game-question{font-size:1.05rem;font-weight:750;margin:12px 0}
.game-actions{display:flex;gap:9px;flex-wrap:wrap;margin-top:14px}
.game-choice{display:block;width:100%;text-align:left;padding:11px 13px;margin:8px 0;border:1px solid #dfe5ee;background:#fff;border-radius:10px;cursor:pointer;color:inherit}
.game-choice:hover{border-color:#6794e5;background:#f5f8ff}
.game-feedback{padding:10px 12px;border-radius:9px;background:#f0f6ff;margin-top:12px}
.game-pair-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px}
.game-pair{padding:10px;border:1px solid #dfe5ee;border-radius:9px;background:#fff;cursor:pointer;color:inherit;min-height:52px}
.game-pair.selected{border-color:#2457a7;background:#eaf1ff}.game-pair.matched{opacity:.5;cursor:default}
.game-step{display:flex;gap:8px;align-items:center;padding:9px;border:1px solid #dfe5ee;border-radius:9px;margin:7px 0;background:#fff}
.game-step button{border:1px solid #dfe5ee;border-radius:7px;background:#f8fafc;padding:5px 9px;cursor:pointer}
body.dark-mode .game-tile,body.dark-mode .game-choice,body.dark-mode .game-pair,body.dark-mode .game-step,body[data-theme="dark"] .game-tile,body[data-theme="dark"] .game-choice,body[data-theme="dark"] .game-pair,body[data-theme="dark"] .game-step{background:#111c2e;border-color:#40536d;color:#e5edf8}
body.dark-mode .game-tile.active,body.dark-mode .game-tile:hover,body[data-theme="dark"] .game-tile.active,body[data-theme="dark"] .game-tile:hover{background:#172b49}
@media(max-width:900px){.game-cards{grid-template-columns:repeat(2,minmax(0,1fr))}}
.chess-board{display:grid;grid-template-columns:repeat(8,minmax(0,1fr));width:min(100%,480px);border:3px solid #334155;border-radius:8px;overflow:hidden}
.chess-square{aspect-ratio:1;border:0;display:grid;place-items:center;font-size:clamp(1.4rem,5vw,2.8rem);cursor:pointer;padding:0}
.chess-square.light{background:#f0d9b5}.chess-square.dark{background:#b58863}.chess-square.selected{box-shadow:inset 0 0 0 4px #facc15}.chess-square.legal:after{content:"";width:25%;height:25%;border-radius:50%;background:#166534;opacity:.65}
.crossword-grid{display:grid;grid-template-columns:repeat(7,42px);gap:2px;margin:14px 0}
.crossword-cell{width:42px;height:42px;text-align:center;text-transform:uppercase;font-weight:800;font-size:1.1rem;border:1px solid #94a3b8;border-radius:4px;background:#fff;color:#0f172a}
.crossword-cell.block{background:#1e293b;border-color:#1e293b}
.zip-grid{position:relative;display:grid;grid-template-columns:repeat(6,minmax(36px,1fr));gap:0;margin:18px auto;max-width:540px;padding:10px;border-radius:20px;background:radial-gradient(circle at top,#172554,#0b1224);box-shadow:inset 0 0 30px #020617;touch-action:manipulation;isolation:isolate}
.zip-cell{position:relative;aspect-ratio:1;border:0;border-radius:50%;background:transparent;color:#dbeafe;font-weight:900;font-size:clamp(1rem,3vw,1.45rem);cursor:pointer;display:grid;place-items:center;z-index:1}
.zip-cell:empty:before{content:'';width:7px;height:7px;border-radius:50%;background:#334155;opacity:.8}
.zip-cell.path{color:#052e16;background:radial-gradient(circle,#86efac 0 34%,#16a34a 37% 58%,transparent 61%);text-shadow:none}
.zip-cell.endpoint{color:#fff;background:radial-gradient(circle,#2563eb 0 34%,#1d4ed8 38% 58%,transparent 61%)}
.zip-cell.current{filter:drop-shadow(0 0 8px #4ade80)}.zip-cell.wrong{color:#fff!important;background:radial-gradient(circle,#fca5a5 0 34%,#dc2626 38% 58%,transparent 61%)!important}
.zip-stats{display:flex;gap:10px;flex-wrap:wrap;align-items:center}.zip-stat{padding:9px 14px;border-radius:12px;background:#e0f2fe;color:#075985;font-weight:800}
.zip-leaderboard{width:100%;border-collapse:collapse;margin-top:12px}.zip-leaderboard td,.zip-leaderboard th{padding:9px;border-bottom:1px solid #334155;text-align:left}
body.dashboard-page.dark-mode,body.dashboard-page[data-theme="dark"]{background:#080f1d;color:#e5edf8}
body.dark-mode .assessment-page .assess-wrap,body[data-theme="dark"] .assessment-page .assess-wrap{color:#e5edf8}
body.dark-mode .assessment-page .assess-tabs a,body[data-theme="dark"] .assessment-page .assess-tabs a{background:#111c2e;color:#dbeafe;border-color:#40536d}
body.dark-mode .assessment-page .assess-muted,body[data-theme="dark"] .assessment-page .assess-muted{color:#9fb0c7}
body.dark-mode .assessment-page .crossword-shell,body[data-theme="dark"] .assessment-page .crossword-shell{background:linear-gradient(135deg,#111c2e,#1b2340);border-color:#40536d;color:#e5edf8}
body.dark-mode .assessment-page .crossword-clue-card,body[data-theme="dark"] .assessment-page .crossword-clue-card,body.dark-mode .assessment-page .chess-panel,body[data-theme="dark"] .assessment-page .chess-panel{background:#111c2e;border-color:#40536d;color:#e5edf8}
body.dark-mode .assessment-page .crossword-cell,body[data-theme="dark"] .assessment-page .crossword-cell{background:#0b1220;color:#f8fafc;border-color:#475569}
body.dark-mode .assessment-page .game-feedback,body[data-theme="dark"] .assessment-page .game-feedback{background:#17263b;color:#dbeafe}
body.dark-mode .assessment-page .zip-stat,body[data-theme="dark"] .assessment-page .zip-stat{background:#172b49;color:#bfdbfe}
body.dark-mode .assessment-page .game-stage:fullscreen,body[data-theme="dark"] .assessment-page .game-stage:fullscreen{background:#080f1d;color:#e5edf8}

@media(max-width:520px){.game-cards{grid-template-columns:1fr}.game-pair-grid{grid-template-columns:1fr}}
@media(max-width:767px){.assessment-page .dash-content{width:100%;margin-left:0}}
/* Assessment Practice sidebar icon treatment */
.dashboard-page .sidebar__menu .sidebar__link { display:flex; align-items:center; gap:12px; min-height:44px; }
.dashboard-page .sidebar__menu .sidebar__link > i { display:inline-flex; align-items:center; justify-content:center; flex:0 0 22px; width:22px; min-width:22px; height:22px; margin:0; font-size:15px; line-height:1; opacity:.88; transition:transform .18s ease,opacity .18s ease,color .18s ease; }
.dashboard-page .sidebar__menu .sidebar__link:hover > i { transform:translateX(2px); opacity:1; }
.dashboard-page .sidebar__menu .sidebar__link.active > i { opacity:1; color:inherit; }
.dashboard-page .sidebar__menu .sidebar__link:focus-visible { outline:2px solid #6b9cff; outline-offset:2px; border-radius:8px; }
.dashboard-page .sidebar__menu .sidebar__link:nth-child(1) > i { color:#60a5fa; }
.dashboard-page .sidebar__menu .sidebar__link:nth-child(2) > i { color:#34d399; }
.dashboard-page .sidebar__menu .sidebar__link:nth-child(3) > i { color:#fbbf24; }
.dashboard-page .sidebar__menu .sidebar__link:nth-child(4) > i { color:#a78bfa; }
.dashboard-page .sidebar__menu .sidebar__link:nth-child(5) > i { color:#f472b6; }
.dashboard-page .sidebar__menu .sidebar__link:nth-child(6) > i { color:#38bdf8; }
.dashboard-page .sidebar__menu .sidebar__link:nth-child(7) > i { color:#fb923c; }
.dashboard-page .sidebar__menu .sidebar__link.active > i { filter:brightness(1.12); }
@media(prefers-reduced-motion:reduce){.dashboard-page .sidebar__menu .sidebar__link > i{transition:none}.dashboard-page .sidebar__menu .sidebar__link:hover > i{transform:none}}
@media(max-width:850px){.assess-grid{grid-template-columns:1fr}.assess-wrap{padding:18px 14px 40px}}
@media(max-width:520px){.assess-card{padding:15px}.assess-hero{padding:20px}.assess-tabs a{flex:1;text-align:center}}
body.dark-mode .assess-card,body[data-theme="dark"] .assess-card{background:#111c2e;border-color:#2b3b53;color:#e5edf8}
body.dark-mode .assessment-page .game-stage,body[data-theme="dark"] .assessment-page .game-stage{border-color:#2b3b53;color:#e5edf8}
body.dark-mode .assessment-page .game-pair,body[data-theme="dark"] .assessment-page .game-pair,body.dark-mode .assessment-page .game-step,body[data-theme="dark"] .assessment-page .game-step,body.dark-mode .assessment-page .game-choice,body[data-theme="dark"] .assessment-page .game-choice{background:#111c2e;border-color:#40536d;color:#e5edf8}
body.dark-mode .assessment-page .game-step button,body[data-theme="dark"] .assessment-page .game-step button{background:#17263b;border-color:#40536d;color:#e5edf8}
body.dark-mode .assessment-page input,body.dark-mode .assessment-page select,body.dark-mode .assessment-page textarea,body[data-theme="dark"] .assessment-page input,body[data-theme="dark"] .assessment-page select,body[data-theme="dark"] .assessment-page textarea{background:#0b1220!important;color:#e5edf8!important;border-color:#40536d!important}
body.dark-mode .assessment-page .crossword-clue-card,body[data-theme="dark"] .assessment-page .crossword-clue-card{background:#111c2e;border-color:#40536d;color:#e5edf8}
body.dark-mode .assessment-page .zip-leaderboard th,body.dark-mode .assessment-page .zip-leaderboard td,body[data-theme="dark"] .assessment-page .zip-leaderboard th,body[data-theme="dark"] .assessment-page .zip-leaderboard td{border-color:#40536d;color:#dbeafe}
body.dark-mode .assessment-page .zip-grid,body[data-theme="dark"] .assessment-page .zip-grid{background:radial-gradient(circle at top,#172554,#050a14)}
body.dark-mode .assess-option,body[data-theme="dark"] .assess-option{border-color:#40536d}
body.dark-mode .assess-option:hover,body[data-theme="dark"] .assess-option:hover{background:#17263b}
body.dark-mode .assess-review,body[data-theme="dark"] .assess-review{background:#17263b}

/* Assessment page theme bridge: site themes may be applied to html or body. */
html.dark-mode body.assessment-page,html[data-theme="dark"] body.assessment-page,body.assessment-page.dark-mode,body.assessment-page[data-theme="dark"],body.assessment-page.assessment-dark{background:#080f1d!important;color:#e5edf8!important;color-scheme:dark}
html.dark-mode .assessment-page .assess-card,html[data-theme="dark"] .assessment-page .assess-card,body.assessment-page.dark-mode .assess-card,body.assessment-page[data-theme="dark"] .assess-card,body.assessment-page.assessment-dark .assess-card{background:#111c2e!important;color:#e5edf8!important;border-color:#334760!important}
html.dark-mode .assessment-page .game-tile,html[data-theme="dark"] .assessment-page .game-tile,body.assessment-page.dark-mode .game-tile,body.assessment-page[data-theme="dark"] .game-tile,body.assessment-page.assessment-dark .game-tile{background:#111c2e!important;color:#e5edf8!important;border-color:#40536d!important}
html.dark-mode .assessment-page .game-tile small,html[data-theme="dark"] .assessment-page .game-tile small,body.assessment-page.dark-mode .game-tile small,body.assessment-page[data-theme="dark"] .game-tile small,body.assessment-page.assessment-dark .game-tile small{color:#a9bad0!important}
html.dark-mode .assessment-page .crossword-shell,html[data-theme="dark"] .assessment-page .crossword-shell,body.assessment-page.dark-mode .crossword-shell,body.assessment-page[data-theme="dark"] .crossword-shell,body.assessment-page.assessment-dark .crossword-shell{background:linear-gradient(135deg,#111c2e,#17243a)!important;color:#e5edf8!important;border-color:#40536d!important}
html.dark-mode .assessment-page .crossword-clue-card,html[data-theme="dark"] .assessment-page .crossword-clue-card,body.assessment-page.dark-mode .crossword-clue-card,body.assessment-page[data-theme="dark"] .crossword-clue-card,body.assessment-page.assessment-dark .crossword-clue-card{background:#17263b!important;color:#e5edf8!important;border-color:#40536d!important}
html.dark-mode .assessment-page .crossword-cell,html[data-theme="dark"] .assessment-page .crossword-cell,body.assessment-page.dark-mode .crossword-cell,body.assessment-page[data-theme="dark"] .crossword-cell,body.assessment-page.assessment-dark .crossword-cell{background:#0b1220!important;color:#f8fafc!important;border-color:#64748b!important}
html.dark-mode .assessment-page .chess-panel,html[data-theme="dark"] .assessment-page .chess-panel,body.assessment-page.dark-mode .chess-panel,body.assessment-page[data-theme="dark"] .chess-panel,html.dark-mode .assessment-page .game-feedback,html[data-theme="dark"] .assessment-page .game-feedback{background:#17263b!important;color:#dbeafe!important;border-color:#40536d!important}
html.dark-mode .assessment-page .zip-stat,html[data-theme="dark"] .assessment-page .zip-stat,body.assessment-page.dark-mode .zip-stat,body.assessment-page[data-theme="dark"] .zip-stat,body.assessment-page.assessment-dark .zip-stat{background:#172b49!important;color:#bfdbfe!important}
html.dark-mode .assessment-page .assess-tabs a,html[data-theme="dark"] .assessment-page .assess-tabs a,body.assessment-page.dark-mode .assess-tabs a,body.assessment-page[data-theme="dark"] .assess-tabs a,body.assessment-page.assessment-dark .assess-tabs a{background:#111c2e!important;color:#dbeafe!important;border-color:#40536d!important}
html.dark-mode .assessment-page .assess-muted,html[data-theme="dark"] .assessment-page .assess-muted,body.assessment-page.dark-mode .assess-muted,body.assessment-page[data-theme="dark"] .assess-muted,body.assessment-page.assessment-dark .assess-muted{color:#a9bad0!important}
html.dark-mode .assessment-page .assess-option,html[data-theme="dark"] .assessment-page .assess-option,body.assessment-page.dark-mode .assess-option,body.assessment-page[data-theme="dark"] .assess-option,body.assessment-page.assessment-dark .assess-option{background:#111c2e!important;color:#e5edf8!important;border-color:#40536d!important}
html.dark-mode .assessment-page .zip-shell,html[data-theme="dark"] .assessment-page .zip-shell,body.assessment-page.dark-mode .zip-shell,body.assessment-page[data-theme="dark"] .zip-shell,body.assessment-page.assessment-dark .zip-shell{background:#0b1424!important;color:#e5edf8!important;border-color:#334760!important}
.crossword-layout{display:grid;grid-template-columns:minmax(0,1.2fr) minmax(230px,.8fr);gap:18px;align-items:start}.crossword-toolbar{display:flex;gap:10px;flex-wrap:wrap;align-items:center}.crossword-timer{font-variant-numeric:tabular-nums;font-weight:900;font-size:1.2rem;padding:9px 13px;border-radius:12px;background:#dbeafe;color:#1e40af}.crossword-clue-card.active{border-color:#2563eb!important;box-shadow:0 0 0 2px #60a5fa33}.crossword-cell.revealed{background:#dcfce7!important;color:#14532d!important}.crossword-leaderboard{width:100%;border-collapse:collapse}.crossword-leaderboard td,.crossword-leaderboard th{padding:9px;text-align:left;border-bottom:1px solid #dbe3ef}.zip-grid{user-select:none;-webkit-user-select:none;touch-action:none;aspect-ratio:1/1;width:min(100%,620px);max-width:620px;grid-template-columns:repeat(6,minmax(0,1fr));grid-template-rows:repeat(6,minmax(0,1fr));padding:12px;gap:3px;background:#101a2e}.zip-cell{border-radius:50%;touch-action:none;pointer-events:auto}.zip-cell.path{background:radial-gradient(circle,#bbf7d0 0 35%,#16a34a 38% 60%,transparent 63%);color:#052e16}.zip-cell.wrong{background:radial-gradient(circle,#fecaca 0 35%,#dc2626 38% 62%,transparent 65%)!important}.zip-grid svg{z-index:0}.zip-cell{z-index:2}.zip-hint{font-size:.88rem;color:#64748b}
@media(max-width:760px){.crossword-layout{grid-template-columns:1fr}.crossword-grid{grid-template-columns:repeat(7,minmax(0,1fr))}.crossword-cell{width:100%;height:auto;aspect-ratio:1;min-width:0}.zip-grid{width:100%;padding:6px}.zip-cell{font-size:clamp(.85rem,4vw,1.2rem)}}


body.assessment-page.assessment-dark .sidebar{background:#0b1424!important;color:#e5edf8!important;border-color:#26364d!important}body.assessment-page.assessment-dark .sidebar a{color:#dbeafe!important}body.assessment-page.assessment-dark .dashboard,body.assessment-page.assessment-dark .dash-content{background:#080f1d!important;color:#e5edf8!important}body.assessment-page.assessment-dark .assess-hero{filter:saturate(.85)}body.assessment-page.assessment-dark .crossword-timer{background:#172b49;color:#bfdbfe}

/* MEANDER word-path board */
.wend-heading{display:flex;justify-content:space-between;align-items:center;gap:16px;margin:10px 0 18px}.wend-heading h3{font-size:clamp(2rem,5vw,3rem);font-weight:950;letter-spacing:.12em;margin:0;color:var(--text-primary,#172033)}.wend-kicker{font-size:.7rem;letter-spacing:.2em;font-weight:900;color:#64748b}.wend-heading p{max-width:600px;margin:5px 0}.wend-clock-card{display:flex;flex-direction:column;align-items:center;min-width:110px;padding:12px 18px;border-radius:16px;background:#172033;color:#fff}.wend-clock-card span,.wend-clock-card small{font-size:.68rem;letter-spacing:.1em;opacity:.75}.wend-clock-card strong{font-size:1.8rem;font-variant-numeric:tabular-nums}.wend-shell{display:grid;grid-template-columns:minmax(280px,1.1fr) minmax(260px,.9fr);gap:20px;padding:clamp(12px,2.5vw,24px);border-radius:22px;background:linear-gradient(135deg,#e9f4f5,#f8f0df);border:1px solid #d7e2e5;color:#172033}.wend-board-wrap{min-width:0}.wend-board{width:min(100%,520px);aspect-ratio:1;display:grid;grid-template-columns:repeat(5,1fr);grid-template-rows:repeat(5,1fr);gap:4px;padding:5px;background:#fff;border:3px solid #27313c;border-radius:12px;touch-action:none;user-select:none}.wend-cell{min-width:0;min-height:0;border:0;border-radius:9px;background:#f7f5ed;color:#172033;font-size:clamp(1.05rem,4vw,2rem);font-weight:900;cursor:grab;touch-action:none;position:relative;transition:transform .1s,filter .1s}.wend-cell.wend-block{background:#aeb4b8;box-shadow:inset 0 0 0 2px #8d969d;cursor:default}.wend-cell:not(.wend-block){background:#f7f5ed}.wend-cell.wend-active{outline:none}.wend-cell.wend-solved{background:#f7f5ed!important;color:#172033;box-shadow:inset 0 0 0 2px #94a3b8}.wend-cell.wend-tracing{background:var(--word-color)!important;filter:saturate(1.2);color:#172033;transform:scale(.96);box-shadow:inset 0 0 0 2px #ffffffaa}.wend-cell.wend-current{outline:3px solid #fff;box-shadow:0 0 0 4px #172033}.wend-cell.wend-hint{animation:wendPulse .8s ease-in-out 2}.wend-legend{display:flex;flex-wrap:wrap;gap:9px 14px;margin:12px 2px;font-size:.75rem;font-weight:800}.wend-legend span{display:flex;align-items:center;gap:5px}.wend-legend i,.wend-word-dot{display:inline-block;width:12px;height:12px;border-radius:50%}.wend-side{min-width:0}.wend-side h4{margin:2px 0 6px;font-size:1.05rem}.wend-word-list{display:grid;gap:8px}.wend-word-card{display:flex;align-items:center;gap:10px;text-align:left;width:100%;padding:12px;border-radius:13px;border:1px solid #d6dee4;background:#fff;color:#172033;cursor:pointer}.wend-word-card.active{border:2px solid #334155;box-shadow:0 4px 14px #0f172a18}.wend-word-card.solved{opacity:.72;background:#e9f7e9}.wend-word-info{display:flex;flex:1;flex-direction:column;gap:3px}.wend-word-info strong{font-size:.82rem}.wend-word-info small{font-size:.78rem;line-height:1.35;color:#526071}.wend-word-state{font-size:1.25rem;font-weight:900}.wend-tools{display:flex;gap:8px;flex-wrap:wrap;margin:14px 0}.wend-leaderboard{padding:14px;margin-top:14px;border-radius:14px;background:#fff;border:1px solid #d6dee4}.wend-error{color:#b91c1c!important}.wend-shake{animation:wendShake .3s}.wend-advanced-panel{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin:12px 0}.wend-metric{padding:10px;border:1px solid #d6dee4;border-radius:12px;background:#fff}.wend-metric small{display:block;color:#64748b;font-size:.7rem;font-weight:800;text-transform:uppercase;letter-spacing:.06em}.wend-metric strong{display:block;font-size:1.15rem;margin-top:3px}.wend-mode-select{padding:9px 11px;border-radius:10px;border:1px solid #cbd5e1;background:#fff;color:#172033;font-weight:700}.wend-cell:focus-visible,.wend-word-card:focus-visible{outline:3px solid #2563eb;outline-offset:2px}.wend-hint-target{outline:4px solid #f59e0b!important;outline-offset:-4px!important}.wend-shell .crossword-leaderboard{color:#172033}.wend-shell .crossword-leaderboard th{font-size:.75rem;color:#64748b}.wend-shell .crossword-leaderboard td{font-size:.85rem}.wend-shell .crossword-leaderboard td,.wend-shell .crossword-leaderboard th{border-color:#e2e8f0}@keyframes wendPulse{50%{transform:scale(.9);box-shadow:0 0 0 5px #facc15}}@keyframes wendShake{25%{transform:translateX(-4px)}75%{transform:translateX(4px)}}
@media(max-width:760px){.wend-shell{grid-template-columns:1fr}.wend-board{width:100%;gap:3px}.wend-heading{align-items:flex-start}.wend-clock-card{min-width:92px;padding:9px}.wend-clock-card strong{font-size:1.45rem}}
/* Dark theme support for the MEANDER board */
body.dark-mode .assessment-page .wend-shell,body[data-theme="dark"] .assessment-page .wend-shell,html.dark-mode .assessment-page .wend-shell,body.assessment-page.assessment-dark .wend-shell{background:linear-gradient(135deg,#111c2e,#1b2638)!important;border-color:#40536d!important;color:#e5edf8!important}
body.dark-mode .assessment-page .wend-heading h3,body[data-theme="dark"] .assessment-page .wend-heading h3,html.dark-mode .assessment-page .wend-heading h3,body.assessment-page.assessment-dark .wend-heading h3{color:#e5edf8!important}
body.dark-mode .assessment-page .wend-word-card,body[data-theme="dark"] .assessment-page .wend-word-card,html.dark-mode .assessment-page .wend-word-card,body.assessment-page.assessment-dark .wend-word-card,body.dark-mode .assessment-page .wend-leaderboard,body[data-theme="dark"] .assessment-page .wend-leaderboard,html.dark-mode .assessment-page .wend-leaderboard,body.assessment-page.assessment-dark .wend-leaderboard{background:#17263b!important;color:#e5edf8!important;border-color:#40536d!important}
body.dark-mode .assessment-page .wend-cell:not(.wend-block),body[data-theme="dark"] .assessment-page .wend-cell:not(.wend-block),html.dark-mode .assessment-page .wend-cell:not(.wend-block),body.assessment-page.assessment-dark .wend-cell:not(.wend-block){filter:brightness(.88)}


/* LinkedIn-style Zip puzzle board */
.zip-game-head{display:flex;justify-content:space-between;gap:14px;align-items:flex-start;flex-wrap:wrap;margin-bottom:12px}
.zip-shell{padding:clamp(12px,2.5vw,22px);border:1px solid #d6dde7;border-radius:18px;background:#fff;color:#172033;box-shadow:0 8px 28px rgba(15,23,42,.08)}
.zip-board-wrap{width:100%;display:flex;justify-content:center}
.zip-grid{display:grid!important;position:relative!important;width:min(100%,540px)!important;max-width:540px!important;aspect-ratio:1/1!important;padding:0!important;margin:14px auto!important;grid-template-columns:repeat(6,minmax(0,1fr))!important;grid-template-rows:repeat(6,minmax(0,1fr))!important;gap:0!important;background:transparent!important;border:1px solid transparent!important;border-radius:4px!important;overflow:hidden!important;touch-action:none!important;user-select:none!important;-webkit-user-select:none!important}
.zip-cell{position:relative!important;display:grid!important;place-items:center!important;min-width:0!important;min-height:0!important;width:100%!important;height:100%!important;aspect-ratio:auto!important;border:1px solid transparent!important;border-radius:0!important;background:transparent!important;color:#172033!important;font-size:clamp(.8rem,2.5vw,1.15rem)!important;font-weight:800!important;z-index:2!important;touch-action:none!important;cursor:crosshair!important}
.zip-cell:empty:before{display:none!important}
.zip-cell.path{background:rgba(32,166,106,.12)!important;color:#14532d!important;box-shadow:none!important}
.zip-cell.path:before,.zip-cell.path:after{display:none!important}
.zip-cell.endpoint{isolation:isolate!important;background:transparent!important;color:#fff!important;border-radius:0!important}
.zip-cell.endpoint:before{content:""!important;display:block!important;position:absolute!important;z-index:-1!important;width:58%!important;height:auto!important;aspect-ratio:1!important;inset:auto!important;border:0!important;border-radius:50%!important;background:#111827!important;opacity:1!important}
.zip-cell.current{outline:3px solid #16a34a!important;outline-offset:-4px!important;filter:none!important}
.zip-cell.wrong{background:rgba(220,38,38,.18)!important;color:#991b1b!important}
.zip-cell.wrong:before{background:#dc2626!important}
.zip-cell.zip-final-point:before{background:#0f766e!important}
.zip-grid svg{z-index:1!important}
.zip-controls{display:flex;gap:9px;flex-wrap:wrap;justify-content:center;margin:12px 0}
.zip-hint-target{outline:4px solid #f59e0b!important;outline-offset:-4px!important}
.zip-leaderboard-panel{margin-top:18px;padding:14px;border:1px solid #dbe3ef;border-radius:14px;background:#f8fafc}
.zip-leaderboard{width:100%;border-collapse:collapse;margin-top:10px}
.zip-leaderboard td,.zip-leaderboard th{padding:9px 10px;text-align:left;border-bottom:1px solid #dbe3ef}
body.dark-mode .assessment-page .zip-shell,body[data-theme="dark"] .assessment-page .zip-shell,html.dark-mode .assessment-page .zip-shell,html[data-theme="dark"] .assessment-page .zip-shell{background:#101b2d!important;color:#e5edf8!important;border-color:#334155!important}
body.dark-mode .assessment-page .zip-grid,body[data-theme="dark"] .assessment-page .zip-grid,html.dark-mode .assessment-page .zip-grid,html[data-theme="dark"] .assessment-page .zip-grid{background:transparent!important;border-color:transparent!important}
body.dark-mode .assessment-page .zip-cell,body[data-theme="dark"] .assessment-page .zip-cell,html.dark-mode .assessment-page .zip-cell,html[data-theme="dark"] .assessment-page .zip-cell{border-color:transparent!important;color:#e5edf8!important}
body.dark-mode .assessment-page .zip-cell.path,body[data-theme="dark"] .assessment-page .zip-cell.path{background:rgba(34,197,94,.16)!important;color:#bbf7d0!important}
body.dark-mode .assessment-page .zip-leaderboard-panel,body[data-theme="dark"] .assessment-page .zip-leaderboard-panel,html.dark-mode .assessment-page .zip-leaderboard-panel,html[data-theme="dark"] .assessment-page .zip-leaderboard-panel{background:#142238!important;border-color:#334155!important;color:#e5edf8!important}
body.dark-mode .assessment-page .zip-leaderboard td,body.dark-mode .assessment-page .zip-leaderboard th,body[data-theme="dark"] .assessment-page .zip-leaderboard td,body[data-theme="dark"] .assessment-page .zip-leaderboard th{border-color:#40536d!important;color:#dbeafe!important}
@media(max-width:680px){.zip-game-head{display:block}.zip-stats{margin-top:10px}.zip-grid{width:100%!important}.zip-cell{font-size:clamp(.7rem,4vw,1rem)!important}}


/* MEANDER rule-accurate presentation: neutral unsolved tiles, coloured solved paths. */
.wend-stats{display:flex;flex-wrap:wrap;gap:8px 14px;margin:10px 2px;color:#526071;font-size:.78rem;font-weight:800}
.wend-cell:not(.wend-block){background:#fff!important;color:#172033!important;border:1px solid #d7dee8!important;box-shadow:none!important}
.wend-cell.wend-block{background:#d1d5db!important;box-shadow:inset 0 0 0 1px #cbd5e1!important;color:transparent!important}
.wend-cell.wend-solved{background:var(--word-color)!important;color:#142033!important;border:1px solid color-mix(in srgb,var(--word-color),#172033 18%)!important;box-shadow:inset 0 0 0 1px #ffffff66!important}
.wend-cell.wend-invalid{background:#fecaca!important;border:2px solid #dc2626!important;color:#7f1d1d!important}.wend-cell.wend-current-path{background:#dbeafe!important;border:2px solid #2563eb!important;transform:scale(.96)}
.wend-cell.wend-hint{animation:wendPulse .75s ease-in-out 2}
.wend-word-card.solved{opacity:1!important;background:#f8fafc!important;border-color:#cbd5e1!important}
.wend-word-card.solved .wend-word-state{color:#15803d}
body.dark-mode .assessment-page .wend-cell:not(.wend-block),body[data-theme="dark"] .assessment-page .wend-cell:not(.wend-block),html.dark-mode .assessment-page .wend-cell:not(.wend-block),body.assessment-page.assessment-dark .wend-cell:not(.wend-block){background:#fff!important;color:#172033!important}
body.dark-mode .assessment-page .wend-stats,body[data-theme="dark"] .assessment-page .wend-stats,html.dark-mode .assessment-page .wend-stats,body.assessment-page.assessment-dark .wend-stats{color:#cbd5e1!important}
body.dark-mode .assessment-page .wend-cell.wend-current-path,body[data-theme="dark"] .assessment-page .wend-cell.wend-current-path,html.dark-mode .assessment-page .wend-cell.wend-current-path,body.assessment-page.assessment-dark .wend-cell.wend-invalid{background:#fecaca!important;border:2px solid #dc2626!important;color:#7f1d1d!important}.wend-cell.wend-current-path{background:#dbeafe!important;color:#172033!important}
@media(max-width:760px){.wend-stats{font-size:.72rem;justify-content:space-between}.wend-tools .assess-btn{flex:1 1 auto}}


/* Comprehensive assessment-page dark mode: cover every page surface and interactive state. */
html.dark-mode body.assessment-page,html[data-theme="dark"] body.assessment-page,body.assessment-page.assessment-dark{background:#080f1d!important;color:#e5edf8!important;color-scheme:dark}
html.dark-mode body.assessment-page .dashboard,html[data-theme="dark"] body.assessment-page .dashboard,body.assessment-page.assessment-dark .dashboard,
html.dark-mode body.assessment-page .dash-content,html[data-theme="dark"] body.assessment-page .dash-content,body.assessment-page.assessment-dark .dash-content{background:#080f1d!important;color:#e5edf8!important}
html.dark-mode body.assessment-page .sidebar,html[data-theme="dark"] body.assessment-page .sidebar,body.assessment-page.assessment-dark .sidebar{background:#0b1424!important;color:#e5edf8!important;border-color:#26364d!important}
html.dark-mode body.assessment-page .sidebar a,html[data-theme="dark"] body.assessment-page .sidebar a,body.assessment-page.assessment-dark .sidebar a{color:#dbeafe!important}
html.dark-mode body.assessment-page .assess-wrap *,html[data-theme="dark"] body.assessment-page .assess-wrap *,body.assessment-page.assessment-dark .assess-wrap *{border-color:#334760}
html.dark-mode body.assessment-page .assess-hero,html.dark-mode body.assessment-page .assess-card,html.dark-mode body.assessment-page .assess-panel,
html[data-theme="dark"] body.assessment-page .assess-hero,html[data-theme="dark"] body.assessment-page .assess-card,html[data-theme="dark"] body.assessment-page .assess-panel,
body.assessment-page.assessment-dark .assess-hero,body.assessment-page.assessment-dark .assess-card,body.assessment-page.assessment-dark .assess-panel{background:#111c2e!important;color:#e5edf8!important;border-color:#334760!important}
html.dark-mode body.assessment-page .assess-wrap p,html.dark-mode body.assessment-page .assess-wrap label,html.dark-mode body.assessment-page .assess-wrap h1,html.dark-mode body.assessment-page .assess-wrap h2,html.dark-mode body.assessment-page .assess-wrap h3,html.dark-mode body.assessment-page .assess-wrap h4,
html[data-theme="dark"] body.assessment-page .assess-wrap p,html[data-theme="dark"] body.assessment-page .assess-wrap label,html[data-theme="dark"] body.assessment-page .assess-wrap h1,html[data-theme="dark"] body.assessment-page .assess-wrap h2,html[data-theme="dark"] body.assessment-page .assess-wrap h3,html[data-theme="dark"] body.assessment-page .assess-wrap h4,
body.assessment-page.assessment-dark .assess-wrap p,body.assessment-page.assessment-dark .assess-wrap label,body.assessment-page.assessment-dark .assess-wrap h1,body.assessment-page.assessment-dark .assess-wrap h2,body.assessment-page.assessment-dark .assess-wrap h3,body.assessment-page.assessment-dark .assess-wrap h4{color:#e5edf8!important}
html.dark-mode body.assessment-page .assess-wrap input,html.dark-mode body.assessment-page .assess-wrap select,html.dark-mode body.assessment-page .assess-wrap textarea,
html[data-theme="dark"] body.assessment-page .assess-wrap input,html[data-theme="dark"] body.assessment-page .assess-wrap select,html[data-theme="dark"] body.assessment-page .assess-wrap textarea,
body.assessment-page.assessment-dark .assess-wrap input,body.assessment-page.assessment-dark .assess-wrap select,body.assessment-page.assessment-dark .assess-wrap textarea{background:#0b1424!important;color:#e5edf8!important;border-color:#40536d!important}
html.dark-mode body.assessment-page .wend-word-card,html[data-theme="dark"] body.assessment-page .wend-word-card,body.assessment-page.assessment-dark .wend-word-card{background:#17263b!important;color:#e5edf8!important;border-color:#40536d!important}
html.dark-mode body.assessment-page .wend-word-card small,html[data-theme="dark"] body.assessment-page .wend-word-card small,body.assessment-page.assessment-dark .wend-word-card small{color:#b8c7da!important}
html.dark-mode body.assessment-page .wend-leaderboard,html[data-theme="dark"] body.assessment-page .wend-leaderboard,body.assessment-page.assessment-dark .wend-leaderboard{background:#111c2e!important;color:#e5edf8!important;border-color:#40536d!important}


/* Final theme integration: the assessment page itself is the body element. */
body.assessment-page.assessment-dark{background:#080f1d!important;color:#e5edf8!important;color-scheme:dark}
body.assessment-page.assessment-dark .dashboard,
body.assessment-page.assessment-dark .dash-content,
body.assessment-page.assessment-dark main{background:#080f1d!important;color:#e5edf8!important}
body.assessment-page.assessment-dark .sidebar{background:#0b1424!important;color:#e5edf8!important;border-color:#26364d!important}
body.assessment-page.assessment-dark .sidebar a{color:#dbeafe!important}
body.assessment-page.assessment-dark .assess-card,
body.assessment-page.assessment-dark .wend-shell,
body.assessment-page.assessment-dark .zip-shell,
body.assessment-page.assessment-dark .crossword-shell,
body.assessment-page.assessment-dark .chess-panel,
body.assessment-page.assessment-dark .wend-leaderboard,
body.assessment-page.assessment-dark .zip-leaderboard-panel{background:#111c2e!important;color:#e5edf8!important;border-color:#40536d!important}
body.assessment-page.assessment-dark .wend-word-card,
body.assessment-page.assessment-dark .game-tile,
body.assessment-page.assessment-dark .game-choice,
body.assessment-page.assessment-dark .game-pair,
body.assessment-page.assessment-dark .game-step,
body.assessment-page.assessment-dark .crossword-clue-card{background:#17263b!important;color:#e5edf8!important;border-color:#40536d!important}
body.assessment-page.assessment-dark .wend-word-card small,
body.assessment-page.assessment-dark .game-tile small,
body.assessment-page.assessment-dark .assess-muted{color:#b8c7da!important}
body.assessment-page.assessment-dark .assess-wrap h1,
body.assessment-page.assessment-dark .assess-wrap h2,
body.assessment-page.assessment-dark .assess-wrap h3,
body.assessment-page.assessment-dark .assess-wrap h4,
body.assessment-page.assessment-dark .assess-wrap p,
body.assessment-page.assessment-dark .assess-wrap label{color:#e5edf8!important}
body.assessment-page.assessment-dark .assess-wrap input,
body.assessment-page.assessment-dark .assess-wrap select,
body.assessment-page.assessment-dark .assess-wrap textarea{background:#0b1424!important;color:#e5edf8!important;border-color:#40536d!important}
body.assessment-page.assessment-dark .assess-tabs a{background:#17263b!important;color:#dbeafe!important;border-color:#40536d!important}
body.assessment-page.assessment-dark .assess-option{background:#17263b!important;color:#e5edf8!important;border-color:#40536d!important}
body.assessment-page.assessment-dark .assess-review,
body.assessment-page.assessment-dark .game-feedback{background:#17263b!important;color:#e5edf8!important}
body.assessment-page.assessment-dark .zip-stat{background:#172b49!important;color:#bfdbfe!important}
body.assessment-page.assessment-dark .zip-leaderboard td,
body.assessment-page.assessment-dark .zip-leaderboard th,
body.assessment-page.assessment-dark .assess-history td,
body.assessment-page.assessment-dark .assess-history th{color:#dbeafe!important;border-color:#40536d!important}
body.assessment-page.assessment-dark .wend-stats{color:#cbd5e1!important}
/* Keep MEANDER's unsolved letter tiles neutral and readable in either theme. */
body.assessment-page.assessment-dark .wend-cell:not(.wend-block){background:#f8fafc!important;color:#172033!important;border-color:#cbd5e1!important}
body.assessment-page.assessment-dark .wend-cell.wend-solved{background:var(--word-color)!important;color:#142033!important}
body.assessment-page.assessment-dark .wend-cell.wend-current-path{background:#dbeafe!important;color:#172033!important}
body.assessment-page.assessment-dark .wend-cell.wend-invalid{background:#fecaca!important;color:#7f1d1d!important}
body.assessment-page.assessment-dark .wend-cell.wend-block{background:#d1d5db!important;color:transparent!important}

.zip-mode-label{display:inline-flex;align-items:center;gap:8px;margin-top:8px;font-size:.85rem;font-weight:800}.zip-mode-select{padding:8px 10px;border:1px solid #cbd5e1;border-radius:10px;background:#fff;color:#172033;font-weight:700}.zip-hint-target{background:rgba(245,158,11,.35)!important;outline:4px solid #f59e0b!important;outline-offset:-5px!important;z-index:4!important}.zip-stat strong{font-variant-numeric:tabular-nums}body.assessment-page.assessment-dark .zip-mode-select{background:#17263b!important;color:#e5edf8!important;border-color:#40536d!important}
</style>

<style id="meander-block-and-metric-theme-fix">
/* MEANDER blocked cells: consistent medium grey in light and dark themes. */
.assessment-page .wend-cell.wend-block,
body.assessment-page .wend-cell.wend-block{background:#b8bec5!important;box-shadow:inset 0 0 0 2px #929ba5!important;color:transparent!important;cursor:default!important}
/* Score, personal-best and completion cards follow the active page theme. */
html.dark-mode body.assessment-page .wend-metric,
html[data-theme="dark"] body.assessment-page .wend-metric,
body.dark-mode.assessment-page .wend-metric,
body[data-theme="dark"].assessment-page .wend-metric,
body.assessment-page.assessment-dark .wend-metric{background:#17263b!important;color:#e5edf8!important;border-color:#40536d!important;box-shadow:0 4px 14px #0003!important}
html.dark-mode body.assessment-page .wend-metric small,
html[data-theme="dark"] body.assessment-page .wend-metric small,
body.dark-mode.assessment-page .wend-metric small,
body[data-theme="dark"].assessment-page .wend-metric small,
body.assessment-page.assessment-dark .wend-metric small{color:#aebed2!important}
html.dark-mode body.assessment-page .wend-metric strong,
html[data-theme="dark"] body.assessment-page .wend-metric strong,
body.dark-mode.assessment-page .wend-metric strong,
body[data-theme="dark"].assessment-page .wend-metric strong,
body.assessment-page.assessment-dark .wend-metric strong{color:#f1f5f9!important}
/* Retain a comfortable three-card layout on desktop and stack cleanly on phones. */
@media(max-width:520px){body.assessment-page .wend-advanced-panel{grid-template-columns:1fr;gap:7px}body.assessment-page .wend-metric{display:flex;align-items:center;justify-content:space-between;gap:12px}body.assessment-page .wend-metric small{margin:0}body.assessment-page .wend-metric strong{margin:0}}
</style>


<style id="meander-light-grey-blocks-override">
/* MEANDER blocked cells: light grey in both light and dark application themes. */
#assessmentStage .wend-cell.wend-block, .assessment-page .wend-cell.wend-block, body.dark-mode .assessment-page .wend-cell.wend-block, body[data-theme="dark"] .assessment-page .wend-cell.wend-block, html.dark-mode .assessment-page .wend-cell.wend-block, body.assessment-page.assessment-dark .wend-cell.wend-block {
  background: #d1d5db !important;
  background-color: #d1d5db !important;
  border-color: #cbd5e1 !important;
  box-shadow: inset 0 0 0 1px #cbd5e1 !important;
  color: transparent !important;
}
</style>

<style>
/* Self-contained candidate sidebar icons: no Font Awesome font dependency. */
.dashboard-page .sidebar__menu .sidebar__link{display:flex!important;align-items:center!important;gap:12px!important;min-height:44px}
.dashboard-page .sidebar__menu .sidebar-nav-icon,.sidebar__header .sidebar-nav-icon{display:inline-block!important;flex:0 0 20px!important;width:20px!important;height:20px!important;min-width:20px!important;stroke:currentColor!important;fill:none!important;stroke-width:1.9!important;stroke-linecap:round!important;stroke-linejoin:round!important;opacity:.96}
.dashboard-page .sidebar__menu li:nth-child(1) .sidebar-nav-icon{color:#60a5fa!important}
.dashboard-page .sidebar__menu li:nth-child(2) .sidebar-nav-icon{color:#34d399!important}
.dashboard-page .sidebar__menu li:nth-child(3) .sidebar-nav-icon{color:#fbbf24!important}
.dashboard-page .sidebar__menu li:nth-child(4) .sidebar-nav-icon{color:#a78bfa!important}
.dashboard-page .sidebar__menu li:nth-child(5) .sidebar-nav-icon{color:#f472b6!important}
.dashboard-page .sidebar__menu li:nth-child(6) .sidebar-nav-icon{color:#38bdf8!important}
.dashboard-page .sidebar__menu li:nth-child(7) .sidebar-nav-icon{color:#fb923c!important}
.brand-mark-icon{width:22px;height:22px;stroke:#fff;fill:none;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.assessment-page .chess-square{color:#111827!important;font-family:"DejaVu Sans", "Segoe UI Symbol", "Noto Sans Symbols 2", sans-serif!important}
.assessment-page .chess-square.piece-white{color:#fff!important;text-shadow:0 1px 3px #334155,0 0 2px #334155!important}
.assessment-page .chess-square.piece-black{color:#111827!important;text-shadow:0 1px 1px #fff9!important}
</style>
<style id="assessment-hero-icon-size-fix">
/* Keep the title gamepad icon at icon size; do not let global SVG rules stretch it. */
.assessment-page .assess-hero h1{display:flex!important;align-items:center!important;gap:10px!important}
.assessment-page .assess-hero h1 > svg.sidebar-nav-icon{display:inline-block!important;flex:0 0 24px!important;width:24px!important;min-width:24px!important;max-width:24px!important;height:24px!important;max-height:24px!important;stroke:currentColor!important;fill:none!important;stroke-width:1.9!important;stroke-linecap:round!important;stroke-linejoin:round!important;vertical-align:middle!important}
</style>

<style id="assessment-shared-shell-fix">
/* Assessment page uses the same fixed-sidebar + flexible-main shell as the candidate portal. */
.assessment-page .dashboard{display:block;min-height:100vh;overflow-x:hidden}
.assessment-page #sidebar{position:fixed;inset:0 auto 0 0;width:260px;z-index:1100}
.assessment-page .dash-content{min-height:100vh}
.assessment-page .assessment-topbar{position:sticky;top:0;z-index:1050;display:flex;align-items:center;justify-content:space-between;gap:16px;width:100%;min-height:66px;padding:10px 22px;box-sizing:border-box;background:#fff;color:#172033;border-bottom:1px solid #dce4ef}
.assessment-page .assessment-topbar .dash-header__left,.assessment-page .assessment-topbar .dash-header__right{display:flex;align-items:center;gap:14px;min-width:0}
.assessment-page .assessment-topbar .dash-header__title{margin:0;font-size:15px;font-weight:700;color:inherit;white-space:nowrap}
.assessment-page .assessment-topbar .dash-header__toggle,.assessment-page .assessment-topbar .dash-header__icon-btn{display:inline-flex;align-items:center;justify-content:center;width:42px;height:42px;border:1px solid #dce4ef;border-radius:10px;background:#fff;color:#334155;cursor:pointer}
.assessment-page .assessment-topbar .dash-header__avatar{width:36px;height:36px;border-radius:50%;object-fit:cover}
.assessment-page .assessment-topbar .dash-header__avatar-trigger{display:inline-flex;align-items:center;gap:8px;border:0;background:transparent;color:inherit;cursor:pointer}
.assessment-page .assess-wrap{max-width:1400px;margin:0 auto;padding:28px 22px 60px;box-sizing:border-box}
html[data-theme="dark"] .assessment-page .assessment-topbar,body.dark-mode.assessment-page .assessment-topbar{background:#111d30!important;color:#e7eef8!important;border-color:#34445c!important}
html[data-theme="dark"] .assessment-page .assessment-topbar .dash-header__title,body.dark-mode.assessment-page .assessment-topbar .dash-header__title{color:#e7eef8!important}
html[data-theme="dark"] .assessment-page .assessment-topbar .dash-header__toggle,html[data-theme="dark"] .assessment-page .assessment-topbar .dash-header__icon-btn,body.dark-mode.assessment-page .assessment-topbar .dash-header__toggle,body.dark-mode.assessment-page .assessment-topbar .dash-header__icon-btn{background:#1d2c43!important;color:#e7eef8!important;border-color:#40516b!important}
html[data-theme="dark"] .assessment-page .assessment-topbar .dash-header__avatar-trigger,body.dark-mode.assessment-page .assessment-topbar .dash-header__avatar-trigger{color:#e7eef8!important}
@media(min-width:901px){.assessment-page .dashboard.sidebar-collapsed .dash-content{margin-left:0!important;width:100%!important}}
@media(max-width:900px){.assessment-page .dash-content{width:100%!important;margin-left:0!important}.assessment-page .assessment-topbar{padding:9px 14px}.assessment-page .assess-wrap{padding:20px 14px 44px}}

/* Assessment topbar icons are inline SVG: no icon-font dependency. */
.assessment-page .assessment-topbar .topbar-icon{width:20px;height:20px;display:block;flex:0 0 20px;fill:none;stroke:currentColor;stroke-width:1.9;stroke-linecap:round;stroke-linejoin:round}
.assessment-page .assessment-topbar .topbar-icon--sun{display:none}
.assessment-page .assessment-topbar #themeToggle[aria-pressed="true"] .topbar-icon--moon{display:none}
.assessment-page .assessment-topbar #themeToggle[aria-pressed="true"] .topbar-icon--sun{display:block}
.assessment-page .assessment-topbar .profile-menu__item{display:flex;align-items:center;gap:10px}
.assessment-page .assessment-topbar .profile-menu__item .topbar-icon{width:17px;height:17px;flex-basis:17px}
.assessment-page .assessment-topbar .profile-menu__chevron{width:16px;height:16px;flex-basis:16px}
</style>
</head>
<body class="dashboard-page assessment-page">
<div class="dashboard">
<?php
// Reuse the exact shared candidate sidebar used by the other portal pages.
$currentPage = 'assessment_practice';
require __DIR__ . '/sidebar.php';
?>
<div class="sidebar-overlay" id="sidebarOverlay" aria-hidden="true"></div>
<main class="dash-content">
<header class="dash-header assessment-topbar">
  <div class="dash-header__left">
    <button type="button" class="dash-header__toggle" id="sidebarToggle" aria-label="Hide menu" aria-controls="sidebar" aria-expanded="true">
      <svg class="topbar-icon topbar-icon--menu" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
    </button>
    <h1 class="dash-header__title">Assessment Practice</h1>
  </div>
  <div class="dash-header__right">
    <button type="button" class="dash-header__icon-btn" id="themeToggle" aria-label="Switch to dark mode" title="Switch to dark mode" aria-pressed="false">
      <svg class="topbar-icon topbar-icon--moon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M20.5 15.5A8.5 8.5 0 0 1 8.5 3.5 8.5 8.5 0 1 0 20.5 15.5Z"/></svg><svg class="topbar-icon topbar-icon--sun" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42"/></svg>
    </button>
    <div class="dash-header__user profile-menu" data-profile-menu>
      <button type="button" class="dash-header__avatar-trigger" data-profile-menu-toggle aria-haspopup="true" aria-expanded="false" aria-label="Open profile menu">
        <img src="<?= e(url('candidate/avatar.php')) ?>" alt="" class="dash-header__avatar">
        <svg class="topbar-icon topbar-icon--chevron profile-menu__chevron" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
      </button>
      <div class="profile-menu__panel" data-profile-menu-panel aria-hidden="true">
        <a href="<?= e(url('candidate/profile.php')) ?>" class="profile-menu__item"><svg class="topbar-icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg><span>Profile</span></a>
        <a href="<?= e(url('candidate/settings.php')) ?>" class="profile-menu__item"><svg class="topbar-icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="m19.4 15 .1.1 1.4 1.1-1.4 2.4-1.7-.7a8 8 0 0 1-1.7 1l-.3 1.8h-2.8l-.3-1.8a8 8 0 0 1-1.7-1l-1.7.7-1.4-2.4 1.4-1.1a7 7 0 0 1 0-2l-1.4-1.1 1.4-2.4 1.7.7a8 8 0 0 1 1.7-1l.3-1.8h2.8l.3 1.8a8 8 0 0 1 1.7 1l1.7-.7 1.4 2.4-1.4 1.1a7 7 0 0 1 0 2Z"/></svg><span>Settings</span></a>
        <div class="profile-menu__divider"></div>
        <a href="<?= e(url('auth/logout.php')) ?>" class="profile-menu__item profile-menu__item--logout"><svg class="topbar-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M10 17l5-5-5-5M15 12H3M12 3h7a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-7"/></svg><span>Sign out</span></a>
      </div>
    </div>
  </div>
</header>
<div class="assess-wrap">
<section class="assess-hero"><h1><svg class="sidebar-nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 9h12a4 4 0 0 1 3.8 5l-1 4a2 2 0 0 1-3.3 1l-3-2.5h-5l-3 2.5a2 2 0 0 1-3.3-1l-1-4A4 4 0 0 1 6 9z"/><path d="M8 11v5M5.5 13.5h5M16 12h.01M19 15h.01"/></svg> Assessment Practice Games</h1><p>Build confidence through short multiple-choice challenges. Practise technical knowledge and workplace soft skills, review explanations and track your progress over time.</p></section>
<?php if ($error): ?><div class="assess-alert"><?= e($error) ?></div><?php endif; ?>
<nav class="assess-tabs">
<a class="<?= $category==='technical'?'active':'' ?>" href="<?= e(url('candidate/assessment_practice.php?category=technical')) ?>"> <svg class="brand-mark-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="m8 7-5 5 5 5M16 7l5 5-5 5M14 4l-4 16"/></svg> Technical skills</a>
<a class="<?= $category==='soft'?'active':'' ?>" href="<?= e(url('candidate/assessment_practice.php?category=soft')) ?>"><i class="fas fa-people-arrows"></i> Soft skills</a>
</nav>

<section class="assess-card game-hub">
  <div class="game-hub-head">
    <div><h2 style="margin:0">Assessment games</h2><p class="assess-muted">Choose a game to practise knowledge, judgement and speed.</p></div>
    <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap"><span class="game-score-pill" id="gameBest">Personal best: 0</span><button type="button" class="assess-btn game-fullscreen" id="gameFullscreen">⛶ Full screen</button></div>
  </div>
  <div class="game-cards">
    <button type="button" class="game-tile active" data-game="technical"><span class="game-icon"><i class="fas fa-laptop-code"></i></span><strong>Technical Skills Challenge</strong><small>Timed technical multiple-choice challenge</small></button>
    <button type="button" class="game-tile" data-game="matching"><span class="game-icon"><i class="fas fa-puzzle-piece"></i></span><strong>Match the Concept</strong><small>Match technical terms to their meanings</small></button>
    <button type="button" class="game-tile" data-game="scenario"><span class="game-icon"><i class="fas fa-people-arrows"></i></span><strong>Workplace Simulator</strong><small>Choose responses to workplace situations</small></button>
    <button type="button" class="game-tile" data-game="sequence"><span class="game-icon"><i class="fas fa-list-ol"></i></span><strong>Arrange the Steps</strong><small>Put processes in the correct order</small></button>
    <button type="button" class="game-tile" data-game="speed"><span class="game-icon"><i class="fas fa-stopwatch"></i></span><strong>Speed Challenge</strong><small>Answer as many quick questions as possible</small></button>
    <button type="button" class="game-tile" data-game="chess"><span class="game-icon"><i class="fas fa-chess"></i></span><strong>Chess</strong><small>Play a legal two-player chess game</small></button>
    <button type="button" class="game-tile" data-game="crossword"><span class="game-icon"><i class="fas fa-th"></i></span><strong>Crossword</strong><small>Solve IT and workplace clues</small></button>
    <button type="button" class="game-tile" data-game="zip"><span class="game-icon"><i class="fas fa-route"></i></span><strong>Zip Puzzle</strong><small>Connect numbered points in order</small></button>
  </div>
  <div id="gameStage" class="game-stage" aria-live="polite">
    <h3>Technical Skills Challenge</h3>
    <p class="assess-muted">Select a game above to start. Your existing 20-question practice quizzes remain available below.</p>
  </div>
</section>

<div class="assess-grid"><section>
<?php if ($result): ?>
<div class="assess-card assess-result"><div class="assess-muted">Your latest <?= e($categoryLabel) ?> result</div><div class="assess-stat"><?= (int)$result['percent'] ?>%</div><p>You answered <?= (int)$result['score'] ?> out of <?= (int)$result['total'] ?> questions correctly.</p><a class="assess-btn" style="display:inline-block;text-decoration:none" href="<?= e(url('candidate/assessment_practice.php?category='.$category.'&mode='.$mode)) ?>">Play another round</a></div>
<div class="assess-card"><h2>Answer review</h2><?php foreach($result['review'] as $i=>$r): ?><div class="assess-review <?= $r['is_correct']?'good':'bad' ?>"><strong><?= $i+1 ?>. <?= e($r['question']) ?></strong><p class="assess-muted">Your answer: <?= e($r['selected'] ?: 'Not answered') ?> · Correct answer: <?= e($r['correct']) ?> — <?= e($r['correct_text']) ?></p><p><?= e($r['explanation']) ?></p></div><?php endforeach; ?></div>
<?php elseif ($questions): ?>
<div class="assess-card"><div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap"><div><h2 style="margin:0"><?= e($categoryLabel) ?> challenge</h2><p class="assess-muted">20 random questions · Multiple choice · Server-scored</p></div><a href="<?= e(url('candidate/assessment_practice.php?category='.$category.'&mode='.($mode==='timed'?'practice':'timed'))) ?>" class="assess-muted"><?= $mode==='timed'?'Switch to practice mode':'Try timed mode' ?></a></div>
<form method="post" id="assessmentForm"><?= csrf_field() ?><input type="hidden" name="action" value="submit_quiz"><input type="hidden" name="category" value="<?= e($category) ?>"><input type="hidden" name="mode" value="<?= e($mode) ?>">
<?php foreach($questions as $i=>$q): ?><input type="hidden" name="question_ids[]" value="<?= (int)$q['id'] ?>"><div class="assess-q"><h3><?= $i+1 ?>. <?= e($q['question_text']) ?></h3><div class="assess-muted"><?= e($q['topic']) ?></div>
<?php foreach(['A'=>'option_a','B'=>'option_b','C'=>'option_c','D'=>'option_d'] as $letter=>$field): ?><label class="assess-option"><input type="radio" name="answers[<?= (int)$q['id'] ?>]" value="<?= $letter ?>"><span><strong><?= $letter ?>.</strong> <?= e($q[$field]) ?></span></label><?php endforeach; ?></div><?php endforeach; ?>
<div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin-top:18px"><button class="assess-btn" type="submit">Submit answers</button><span class="assess-muted" id="answeredCount">0 of <?= count($questions) ?> answered</span></div></form></div>
<?php endif; ?>
</section>
<aside><div class="assess-card"><h3>How to play</h3><p class="assess-muted">Choose one answer for each question, then submit. You will receive your score and an explanation for every answer.</p><ul><li>Technical: coding, databases, web and IT concepts.</li><li>Soft skills: communication, teamwork, problem-solving and workplace judgement.</li></ul><p class="assess-muted">Practice scores are for learning only and are not hiring decisions or verified competency results.</p></div>
<div class="assess-card"><h3>Recent attempts</h3><?php if (!$history): ?><p class="assess-muted">Your completed practice rounds will appear here.</p><?php else: ?><table class="assess-history"><thead><tr><th>Category</th><th>Score</th></tr></thead><tbody><?php foreach($history as $h): ?><tr><td><?= e(ucfirst($h['category'])) ?><br><small><?= e(format_date($h['completed_at'],'d M Y')) ?></small></td><td><?= (int)$h['score'] ?>/<?= (int)$h['total_questions'] ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></div></aside>
</div></div></main></div>
<script>
(function(){const f=document.getElementById('assessmentForm');if(!f)return;const c=document.getElementById('answeredCount');function update(){const names=new Set(Array.from(f.querySelectorAll('input[type=radio]:checked')).map(x=>x.name));c.textContent=names.size+' of '+f.querySelectorAll('input[name="question_ids[]"]').length+' answered';}f.addEventListener('change',update);f.addEventListener('submit',function(e){if(!confirm('Submit your answers and view your score?'))e.preventDefault();});update();})();
</script>

<script src="https://cdnjs.cloudflare.com/ajax/libs/chess.js/0.10.3/chess.min.js" referrerpolicy="no-referrer"></script>
<script>
(function(){
 const stage=document.getElementById('gameStage');
 // The shared candidate theme controller is the single source of truth.
 // Ignore unrelated/stale localStorage keys and legacy classes so light mode
 // cannot be overridden after the navbar changes the canonical root attribute.
 (function bindAssessmentTheme(){
  const root=document.documentElement,body=document.body;
  const sync=()=>body.classList.toggle('assessment-dark',root.getAttribute('data-theme')==='dark');
  sync();
  new MutationObserver(sync).observe(root,{attributes:true,attributeFilter:['data-theme']});
 })();
 const tiles=[...document.querySelectorAll('.game-tile')];
 if(!stage||!tiles.length)return;
 const bestKey='investhood_assessment_game_best';
 let best=Number(localStorage.getItem(bestKey)||0);
 const bestEl=document.getElementById('gameBest');
 function showBest(){bestEl.textContent='Personal best: '+best;}
 function award(points,label){if(points>best){best=points;localStorage.setItem(bestKey,String(best));showBest();}
   stage.innerHTML='<h3>Round complete</h3><p class="game-question">'+label+'</p><p>You earned <strong>'+points+' points</strong>.</p><button class="assess-btn" type="button" id="gameAgain">Play again</button>';
   document.getElementById('gameAgain').addEventListener('click',()=>start(active));
 }
 showBest();
 const matchPairs=[
  ['HTTP 201','Resource created'],['SQL HAVING','Filters grouped results'],['Git commit','Records a change'],['API','Allows systems to communicate'],['Database index','Helps retrieve records faster'],['HTTPS','Encrypted web communication']
 ];
 const scenarios=[
  {q:'A teammate is falling behind and the deadline is approaching. What is the best first response?',a:['Offer help and agree priorities together','Blame them in the team chat','Ignore the issue','Take over without discussing it'],c:0,e:'Supportive communication and shared prioritisation help the team recover.'},
  {q:'A client is upset about a delay. What should you do?',a:['Argue that it is not your fault','Listen, acknowledge the concern and explain the next steps','Promise an unrealistic delivery time','Stop responding'],c:1,e:'Listen respectfully, be transparent and communicate a realistic action plan.'},
  {q:'You receive constructive feedback on your work. What is the most professional response?',a:['Reject it immediately','Ask clarifying questions and identify improvements','Ignore the feedback','Criticise the reviewer'],c:1,e:'Treat feedback as an opportunity to learn and improve.'},
  {q:'Two urgent tasks have the same deadline. What should you do?',a:['Guess which matters','Clarify impact and urgency with your manager','Do neither','Work randomly between both'],c:1,e:'Confirm priorities with the relevant stakeholders and make a clear plan.'},
  {q:'You disagree with a colleague about an approach. What is best?',a:['Discuss evidence and listen to their reasoning','Make it personal','Escalate immediately without discussion','Avoid the colleague'],c:0,e:'Professional disagreement focuses on evidence and shared outcomes.'}
 ];
 const sequences=[
  {q:'Put these debugging steps in the correct order.',steps:['Reproduce the problem','Inspect logs and error messages','Identify the likely cause','Apply a fix and retest'],answer:[0,1,2,3]},
  {q:'Put these basic Git collaboration steps in order.',steps:['Create or switch to a working branch','Make and test changes','Commit the changes','Push and open a pull request'],answer:[0,1,2,3]},
  {q:'Put these API request handling steps in order.',steps:['Receive the request','Validate input and permissions','Process the request','Return an appropriate response'],answer:[0,1,2,3]}
 ];
 const quick=[
  {q:'Which SQL command retrieves data?',a:['SELECT','UPDATE','DELETE','INSERT'],c:0},
  {q:'Which HTTP status means Not Found?',a:['200','301','404','500'],c:2},
  {q:'Which Git command creates a commit?',a:['git push','git commit','git pull','git clone'],c:1},
  {q:'What does HTTPS add to HTTP?',a:['Encryption via TLS','Faster SQL','File compression','Version control'],c:0},
  {q:'Which PHP symbol starts a variable?',a:['#','$','@','%'],c:1},
  {q:'What is an API commonly used for?',a:['System-to-system communication','Formatting a hard drive','Replacing a database','Styling HTML'],c:0},
  {q:'Which practice helps prevent SQL injection?',a:['Prepared statements','String concatenation','Disabling validation','Using GET for everything'],c:0},
  {q:'What does CSS control?',a:['Presentation and layout','Database backups','Server routing','Git history'],c:0},
  {q:'What is a good response to feedback?',a:['Listen and consider it','Ignore it','Argue automatically','Blame others'],c:0},
  {q:'A project deadline changes. What should you do?',a:['Reassess priorities and communicate','Hide the change','Stop work','Make promises without checking'],c:0}
 ];
 let active='technical',timer=null;
 function stopTimer(){if(timer){clearInterval(timer);timer=null;}}
 function start(game){stopTimer();active=game;tiles.forEach(t=>t.classList.toggle('active',t.dataset.game===game));
  if(game==='technical')technicalGame();
  if(game==='matching')matchingGame();
  if(game==='scenario')scenarioGame();
  if(game==='sequence')sequenceGame();
  if(game==='speed')speedGame();
  if(game==='chess')chessGame();
  if(game==='crossword')crosswordGame();
  if(game==='zip')zipGame();
 }
 tiles.forEach(t=>t.addEventListener('click',()=>start(t.dataset.game)));
 const fullBtn=document.getElementById('gameFullscreen');if(fullBtn)fullBtn.addEventListener('click',async()=>{try{if(!document.fullscreenElement){await stage.requestFullscreen();}else{await document.exitFullscreen();}}catch(e){fullBtn.textContent='Full screen unavailable';}});document.addEventListener('fullscreenchange',()=>{if(fullBtn)fullBtn.textContent=document.fullscreenElement?'⤢ Exit full screen':'⛶ Full screen';let exit=stage.querySelector('#stageFullscreenExit');if(document.fullscreenElement===stage&&!exit){exit=document.createElement('button');exit.id='stageFullscreenExit';exit.className='assess-btn';exit.type='button';exit.textContent='⤢ Exit full screen';exit.style.position='sticky';exit.style.top='8px';exit.style.float='right';exit.style.zIndex='20';exit.onclick=()=>document.exitFullscreen();stage.prepend(exit);}else if(document.fullscreenElement!==stage&&exit)exit.remove();});
 function technicalGame(){let pool=[...quick].sort(()=>Math.random()-.5).slice(0,5),i=0,score=0,seconds=60;
  function draw(){if(i>=pool.length){award(score*20,'Technical challenge finished: '+score+'/'+pool.length+' correct.');return;}
   const q=pool[i];stage.innerHTML='<h3>Technical Skills Challenge</h3><p class="assess-muted">Question '+(i+1)+' of '+pool.length+' · Time: <strong id="gameClock">'+seconds+'s</strong></p><p class="game-question"></p><div id="gameOptions"></div><div class="game-feedback" id="gameFeedback" hidden></div>';
   stage.querySelector('.game-question').textContent=q.q;const opts=stage.querySelector('#gameOptions');
   q.a.forEach((a,n)=>{let b=document.createElement('button');b.className='game-choice';b.type='button';b.textContent=String.fromCharCode(65+n)+'. '+a;b.onclick=()=>{if(b.dataset.done)return;[...opts.children].forEach(x=>x.disabled=true);if(n===q.c)score++;i++;setTimeout(draw,450);};opts.appendChild(b);});
  }
  draw();timer=setInterval(()=>{seconds--;let clock=document.getElementById('gameClock');if(clock)clock.textContent=seconds+'s';if(seconds<=0){stopTimer();award(score*20,'Time is up. You answered '+score+' correctly.');}},1000);
 }
 function matchingGame(){let pairs=[...matchPairs].sort(()=>Math.random()-.5).slice(0,5),left=pairs.map((p,i)=>({text:p[0],id:i})).sort(()=>Math.random()-.5),right=pairs.map((p,i)=>({text:p[1],id:i})).sort(()=>Math.random()-.5),sel=null,done=new Set(),tries=0;
  stage.innerHTML='<h3>Match the Concept</h3><p class="assess-muted">Select a term, then select its matching definition.</p><div class="game-pair-grid" id="pairGrid"></div><p id="pairStatus" class="game-feedback">Matched: 0/'+pairs.length+'</p>';
  let grid=stage.querySelector('#pairGrid');
  function draw(){grid.innerHTML='';[...left.map(x=>({...x,side:'l'})),...right.map(x=>({...x,side:'r'}))].forEach(x=>{let b=document.createElement('button');b.className='game-pair';b.textContent=x.text;b.disabled=done.has(x.id);if(sel&&sel.side===x.side&&sel.id===x.id)b.classList.add('selected');if(done.has(x.id))b.classList.add('matched');b.onclick=()=>choose(x);grid.appendChild(b);});stage.querySelector('#pairStatus').textContent='Matched: '+done.size+'/'+pairs.length+' · Attempts: '+tries;}
  function choose(x){if(done.has(x.id))return;if(!sel){sel=x;draw();return;}if(sel.side===x.side){sel=x;draw();return;}tries++;if(sel.id===x.id){done.add(x.id);sel=null;draw();if(done.size===pairs.length)award(Math.max(0,100-(tries-pairs.length)*5),'All concepts matched in '+tries+' attempts.');}else{let old=sel;sel=null;draw();stage.querySelector('#pairStatus').textContent='Not a match. Try again.';}}
  draw();
 }
 function scenarioGame(){let i=0,score=0;function draw(){if(i>=scenarios.length){award(score*20,'Workplace scenarios: '+score+'/'+scenarios.length+' best responses.');return;}let q=scenarios[i];stage.innerHTML='<h3>Workplace Scenario Simulator</h3><p class="assess-muted">Scenario '+(i+1)+' of '+scenarios.length+'</p><p class="game-question"></p><div id="scenarioOptions"></div><div class="game-feedback" id="scenarioFeedback" hidden></div>';stage.querySelector('.game-question').textContent=q.q;q.a.forEach((a,n)=>{let b=document.createElement('button');b.className='game-choice';b.textContent=a;b.onclick=()=>{if(n===q.c)score++;stage.querySelectorAll('button.game-choice').forEach(x=>x.disabled=true);let f=stage.querySelector('#scenarioFeedback');f.hidden=false;f.textContent=q.e+' '+(n===q.c?'Good choice.':'Review the recommended approach.');let next=document.createElement('button');next.className='assess-btn';next.textContent='Next scenario';next.onclick=()=>{i++;draw();};f.appendChild(document.createElement('br'));f.appendChild(next);};stage.querySelector('#scenarioOptions').appendChild(b);});}draw();}
 function sequenceGame(){let q=sequences[Math.floor(Math.random()*sequences.length)],items=q.steps.map((s,i)=>({s,id:i})).sort(()=>Math.random()-.5);
  function draw(){stage.innerHTML='<h3>Arrange the Steps</h3><p class="assess-muted">'+q.q+' Use the arrows to reorder the steps.</p><div id="steps"></div><button class="assess-btn" id="checkSequence">Check order</button>';let box=stage.querySelector('#steps');items.forEach((it,i)=>{let row=document.createElement('div');row.className='game-step';let label=document.createElement('span');label.style.flex='1';label.textContent=(i+1)+'. '+it.s;row.appendChild(label);['↑','↓'].forEach((v,d)=>{let b=document.createElement('button');b.textContent=v;b.disabled=d===0?i===0:i===items.length-1;b.onclick=()=>{let j=d===0?i-1:i+1;[items[i],items[j]]=[items[j],items[i]];draw();};row.appendChild(b);});box.appendChild(row);});stage.querySelector('#checkSequence').onclick=()=>{let correct=items.every((x,i)=>x.id===q.answer[i]);stage.querySelector('#checkSequence').disabled=true;let p=document.createElement('p');p.className='game-feedback';p.textContent=correct?'Correct sequence!':'Not quite. Correct order: '+q.steps.join(' → ');stage.querySelector('#steps').appendChild(p);let b=document.createElement('button');b.className='assess-btn';b.textContent='Finish';b.onclick=()=>award(correct?100:0,correct?'You arranged the process correctly.':'Review the correct sequence and try again.');stage.querySelector('#steps').appendChild(b);};}
  draw();
 }
 function speedGame(){let pool=[...quick].sort(()=>Math.random()-.5),i=0,score=0,seconds=30;
  stage.innerHTML='<h3>Speed Challenge</h3><p class="assess-muted">Answer as many questions as possible in 30 seconds. Correct answers earn 10 points.</p><p class="game-question" id="speedQuestion"></p><p class="assess-muted" id="speedClock">30 seconds remaining</p><div id="speedOptions"></div>';
  function draw(){if(i>=pool.length){finish();return;}let q=pool[i];stage.querySelector('#speedQuestion').textContent=q.q;let box=stage.querySelector('#speedOptions');box.innerHTML='';q.a.forEach((a,n)=>{let b=document.createElement('button');b.className='game-choice';b.textContent=a;b.onclick=()=>{if(n===q.c)score+=10;i++;draw();};box.appendChild(b);});}
  function finish(){stopTimer();award(score,'Speed challenge complete: '+score+' points.');}
  draw();timer=setInterval(()=>{seconds--;let el=document.getElementById('speedClock');if(el)el.textContent=seconds+' seconds remaining';if(seconds<=0)finish();},1000);
 }
 function chessGame(){
  if(typeof Chess==='undefined'){stage.innerHTML='<h3>Chess</h3><p class="game-feedback">The chess rules library could not be loaded. Check your internet connection and refresh the page.</p>';return;}
  let game=new Chess(),selected=null,targets=[],robot=true,robotSide='b',difficulty='medium',busy=false;
  const glyph={w:{k:'♔',q:'♕',r:'♖',b:'♗',n:'♘',p:'♙'},b:{k:'♚',q:'♛',r:'♜',b:'♝',n:'♞',p:'♟'}};
  stage.innerHTML='<h3>♟ Chess Arena</h3><p class="assess-muted">Choose a local game against the computer or send a challenge invitation to another candidate.</p><div class="game-actions"><label>Opponent <select id="chessMode" class="assess-btn"><option value="robot">Play against robot</option><option value="local">Two-player local</option></select></label><label>Choose your pieces <select id="chessSide" class="assess-btn" aria-label="Choose which chess colour to play as"><option value="w">♔ White pieces</option><option value="b">♚ Black pieces</option></select></label><label>Robot level <select id="chessLevel" class="assess-btn"><option value="easy">Easy</option><option value="medium" selected>Medium</option><option value="hard">Hard</option></select></label></div><div class="chess-layout"><div><p class="assess-muted" id="chessStatus">White to move</p><div class="chess-board" id="chessBoard"></div><div class="game-actions"><button class="assess-btn" id="chessUndo">Undo move</button><button class="assess-btn" id="chessReset">Restart</button></div></div><aside class="chess-panel"><h4>Challenge a candidate</h4><p class="assess-muted">Choose a registered candidate by name.</p><div class="game-actions"><select id="challengeCandidate" class="assess-btn" style="max-width:100%;background:#fff;color:#0f172a"><option value="">Loading registered candidates…</option></select><button class="assess-btn" id="sendChessChallenge">Send challenge</button></div><p id="challengeFeedback" class="game-feedback" aria-live="polite">Challenge invitations require the game-challenges database migration.</p><h4>Incoming challenges</h4><div id="incomingChallenges" class="assess-muted">Checking for invitations…</div></aside></div><p class="assess-muted">Select a piece, then a highlighted legal destination. The robot uses legal chess moves and a material-based search. Online invitations are stored for candidates to accept or decline; live move synchronisation is a separate multiplayer feature.</p>';
  const board=stage.querySelector('#chessBoard');let inboxTimer=null;const sideSelect=stage.querySelector('#chessSide');sideSelect.title='Choose whether you control White or Black. The board rotates to keep your pieces at the bottom.';
  function evaluate(g){const values={p:100,n:320,b:330,r:500,q:900,k:20000};let score=0;g.board().forEach(row=>row.forEach(p=>{if(p)score+=(p.color==='w'?1:-1)*values[p.type];}));if(g.in_check())score+=(g.turn()==='w'?-25:25);return score;}
  function minimax(g,depth,alpha,beta,maximizing){if(depth===0||g.game_over())return evaluate(g);const moves=g.moves({verbose:true});moves.sort((a,b)=>(b.captured?1:0)-(a.captured?1:0));if(maximizing){let best=-Infinity;for(const m of moves){g.move(m);best=Math.max(best,minimax(g,depth-1,alpha,beta,false));g.undo();alpha=Math.max(alpha,best);if(beta<=alpha)break;}return best;}let best=Infinity;for(const m of moves){g.move(m);best=Math.min(best,minimax(g,depth-1,alpha,beta,true));g.undo();beta=Math.min(beta,best);if(beta<=alpha)break;}return best;}
  function robotMove(){if(!robot||game.game_over()||game.turn()!==robotSide||busy)return;busy=true;setTimeout(()=>{let moves=game.moves({verbose:true});if(!moves.length){busy=false;draw();return;}let chosen;if(difficulty==='easy')chosen=moves[Math.floor(Math.random()*moves.length)];else if(difficulty==='medium'){moves.sort((a,b)=>((b.captured?1:0)+(b.san.includes('+')?0.5:0))-((a.captured?1:0)+(a.san.includes('+')?0.5:0)));chosen=moves[Math.floor(Math.random()*Math.min(4,moves.length))];}else{let best=robotSide==='w'?-Infinity:Infinity;for(const m of moves){game.move(m);let val=minimax(game,1,-Infinity,Infinity,robotSide==='b');game.undo();if((robotSide==='w'&&val>best)||(robotSide==='b'&&val<best)){best=val;chosen=m;}}}game.move({from:chosen.from,to:chosen.to,promotion:'q'});busy=false;selected=null;targets=[];draw();},220);}
  function draw(){board.innerHTML='';const b=game.board();const flip=robot&&robotSide==='w'?true:(!robot&&stage.querySelector('#chessSide').value==='b');for(let vr=0;vr<8;vr++)for(let vc=0;vc<8;vc++){const r=flip?7-vr:vr,c=flip?7-vc:vc,sq='abcdefgh'[c]+(8-r),piece=b[r][c],btn=document.createElement('button');btn.type='button';btn.className='chess-square '+((r+c)%2?'dark':'light');if(selected===sq)btn.classList.add('selected');if(targets.includes(sq))btn.classList.add('legal');btn.textContent=piece?glyph[piece.color][piece.type]:'';if(piece)btn.classList.add(piece.color==='w'?'piece-white':'piece-black');btn.setAttribute('aria-label',sq+(piece?' '+piece.color+' '+piece.type:''));btn.onclick=()=>tap(sq);board.appendChild(btn);}let status=game.in_checkmate()?'Checkmate — '+(game.turn()==='w'?'Black':'White')+' wins.':game.in_draw()?'Draw — '+(game.in_stalemate()?'stalemate':'draw condition')+'.':(game.turn()==='w'?'White':'Black')+' to move'+(game.in_check()?' · Check':'');if(robot&&!game.game_over()&&game.turn()===robotSide)status+=' · Robot thinking…';stage.querySelector('#chessStatus').textContent=status;stage.querySelector('#chessUndo').disabled=game.history().length===0;}
  function tap(sq){if(game.game_over()||busy||(robot&&game.turn()===robotSide))return;const piece=game.get(sq);if(selected){let move=null;try{move=game.move({from:selected,to:sq,promotion:'q'});}catch(e){}if(move){selected=null;targets=[];draw();robotMove();return;}}if(piece&&piece.color===game.turn()){selected=sq;targets=game.moves({square:sq,verbose:true}).map(m=>m.to);}else{selected=null;targets=[];}draw();}
  function reset(){game.reset();selected=null;targets=[];busy=false;draw();if(robot&&robotSide==='w')robotMove();}
  stage.querySelector('#chessMode').onchange=e=>{robot=e.target.value==='robot';stage.querySelector('#chessSide').disabled=!robot;stage.querySelector('#chessLevel').disabled=!robot;reset();};stage.querySelector('#chessSide').onchange=e=>{robotSide=e.target.value==='w'?'b':'w';reset();};stage.querySelector('#chessLevel').onchange=e=>difficulty=e.target.value;
  stage.querySelector('#chessUndo').onclick=()=>{game.undo();if(robot&&game.history().length)game.undo();selected=null;targets=[];draw();};stage.querySelector('#chessReset').onclick=reset;
  const csrf=document.querySelector('meta[name="csrf-token"]')?.content||'';
  async function challenge(action,data={}){const f=stage.querySelector('#challengeFeedback');try{const res=await fetch('assessment_game_challenges.php',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},body:JSON.stringify({action,...data})});const out=await res.json();if(!res.ok||!out.success)throw Error(out.message||'Challenge request failed.');if(f)f.textContent=out.message;return out;}catch(err){if(f)f.textContent=err.message+' Apply the supplied database migration and ensure the endpoint is installed.';return null;}}
  async function loadCandidates(){const select=stage.querySelector('#challengeCandidate');const out=await challenge('candidates');if(!out)return;select.innerHTML='<option value="">Select a candidate</option>';out.candidates.forEach(c=>{const opt=document.createElement('option');opt.value=c.id;opt.textContent=c.name;select.appendChild(opt);});if(!out.candidates.length)select.innerHTML='<option value="">No other registered candidates found</option>'; }
  stage.querySelector('#sendChessChallenge').onclick=async()=>{const id=Number(stage.querySelector('#challengeCandidate').value);if(!id){stage.querySelector('#challengeFeedback').textContent='Select a candidate from the list.';return;}await challenge('send',{opponent_id:id});};
  async function loadInbox(){const box=stage.querySelector('#incomingChallenges');if(!box)return;const out=await challenge('inbox');if(!out)return;box.innerHTML='';if(!out.challenges.length){box.textContent='No pending invitations.';return;}out.challenges.forEach(ch=>{const row=document.createElement('div');row.className='game-step';const label=document.createElement('span');label.textContent=(ch.challenger_name||'A candidate')+' challenged you';label.style.flex='1';row.appendChild(label);['Accept','Decline'].forEach((txt,i)=>{const b=document.createElement('button');b.textContent=txt;b.onclick=async()=>{await challenge('respond',{challenge_id:ch.id,decision:i?'declined':'accepted'});loadInbox();};row.appendChild(b);});box.appendChild(row);});}
  draw();if(robot&&robotSide==='w')robotMove();loadCandidates();loadInbox();timer=setInterval(()=>{if(active==='chess'){loadInbox();}},15000);const oldStop=stopTimer; // Keep inbox polling scoped to this game view.
 }
 function crosswordGame(){
  // MEANDER: 5x5 word-path puzzle. Four answers (3/4/5/6 letters)
  // occupy 18 open cells; the remaining seven cells are impassable walls.
  const palette=['#3b82f6','#16a34a','#eab308','#a855f7'];
  const basePaths=[
   [[0,0],[1,0],[2,0]],
   [[1,1],[2,1],[3,1],[3,0],[4,0]],
   [[1,2],[1,3],[2,3],[2,4],[1,4],[0,4]],
   [[3,2],[3,3],[3,4],[4,4]]
  ];
  const wordPacks=<?= json_encode($meanderWordPacks, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) ?>;
  if(!wordPacks.length){stage.innerHTML='<div class="assess-card"><h3>MEANDER vocabulary unavailable</h3><p>Add active technical and soft-skills assessment questions before playing.</p></div>';return;}
  const size=5,totalTiles=18;
  let packIndex=0,words=wordPacks[0],letters=new Map(),solved=new Map(),selected=0,trace=[],dragging=false,pointerMoved=false;
  let hints=0,mistakes=0,backtracks=0,startedAt=null,clockHandle=null,finished=false,invalidKeys=new Set(),difficulty='standard',hintCursor=0;
  const profileKey='investhood_meander_profile_v1';
  function readProfile(){try{return JSON.parse(localStorage.getItem(profileKey)||'{"completed":0,"best":null,"points":0}');}catch(_){return {completed:0,best:null,points:0};}}
  function saveProfile(seconds,points){const p=readProfile();p.completed=(Number(p.completed)||0)+1;p.points=(Number(p.points)||0)+points;if(!p.best||seconds<p.best)p.best=seconds;try{localStorage.setItem(profileKey,JSON.stringify(p));}catch(_){}return p;}
  function currentScore(){const elapsedPenalty=Math.floor(elapsed()/12);const modeBonus=difficulty==='expert'?40:(difficulty==='relaxed'?0:20);return Math.max(0,100+modeBonus-hints*(difficulty==='expert'?18:(difficulty==='relaxed'?6:10))-mistakes*(difficulty==='expert'?5:(difficulty==='relaxed'?1:2))-backtracks-elapsedPenalty);}
  function updateProfile(){const p=readProfile();const score=stage.querySelector('#wendScore');if(score)score.textContent=String(currentScore());const best=stage.querySelector('#wendBest');if(best)best.textContent=p.best?clockText(Number(p.best)):'—';const done=stage.querySelector('#wendCompleted');if(done)done.textContent=String(Number(p.completed)||0);}
  const gridId='crosswordGrid';
  const key=(r,c)=>r+','+c;
  const adjacent=(a,b)=>Math.abs(a.r-b.r)+Math.abs(a.c-b.c)===1;
  const clockText=sec=>Math.floor(sec/60).toString().padStart(2,'0')+':'+(sec%60).toString().padStart(2,'0');
  const elapsed=()=>startedAt?Math.floor((Date.now()-startedAt)/1000):0;
  function startClock(){if(startedAt||finished)return;startedAt=Date.now();clockHandle=setInterval(()=>{const el=stage.querySelector('#crosswordClock');if(el)el.textContent=clockText(elapsed());},250);}
  function stopClock(){if(clockHandle){clearInterval(clockHandle);clockHandle=null;}}
  function transform(pt,rot,flip){let r=pt[0],c=pt[1];if(flip)c=4-c;for(let i=0;i<rot;i++){const nr=c,nc=4-r;r=nr;c=nc;}return {r,c};}
  function buildBoard(){
   letters=new Map();solved.clear();trace=[];selected=0;
   const rot=Math.floor(Math.random()*4),flip=Math.random()<.5;
   const pathsByLength=new Map();
   basePaths.forEach(path=>{const n=path.length;if(!pathsByLength.has(n))pathsByLength.set(n,[]);pathsByLength.get(n).push(path);});
   const assignment=words.map((w,wi)=>({w,wi,path:(pathsByLength.get(w.answer.length)||[]).shift()}));
   assignment.forEach(({w,wi,path})=>{w.color=palette[wi];if(!path)return;const shuffledPath=path.map(pt=>transform(pt,rot,flip));shuffledPath.forEach((pt,i)=>letters.set(key(pt.r,pt.c),{letter:w.answer[i],r:pt.r,c:pt.c}));});
  }
  buildBoard();
  stage.innerHTML='<div class="wend-heading"><div><span class="wend-kicker">DAILY WORD-PATH CHALLENGE</span><h3>MEANDER</h3><p class="assess-muted">Find four hidden words in the 5 × 5 grid. Connect neighbouring letters horizontally or vertically. Use every open letter tile exactly once.</p></div><div class="wend-clock-card"><span>YOUR TIME</span><strong id="crosswordClock">00:00</strong><small id="crosswordProgress">0 / 18 tiles</small></div></div><div class="wend-shell"><div class="wend-board-wrap"><div class="wend-board" id="crosswordGrid" role="grid" aria-label="MEANDER five by five word path puzzle"></div><div class="wend-stats"><span id="wendUsed">0 / 18 letters used</span><span id="wendMistakes">Mistakes: 0</span><span id="wendBacktracks">Backtracks: 0</span></div><div class="wend-advanced-panel"><div class="wend-metric"><small>Current score</small><strong id="wendScore">0</strong></div><div class="wend-metric"><small>Personal best</small><strong id="wendBest">—</strong></div><div class="wend-metric"><small>Completed</small><strong id="wendCompleted">0</strong></div></div></div><aside class="wend-side"><h4>Find these words</h4><p class="assess-muted">Select a clue, then trace its letters. Words are only coloured after a correct submission.</p><div id="crosswordClues" class="wend-word-list"></div><div class="wend-tools"><label for="wendDifficulty" class="assess-muted">Difficulty</label><select id="wendDifficulty" class="wend-mode-select"><option value="relaxed">Relaxed</option><option value="standard" selected>Standard</option><option value="expert">Expert</option></select><button class="assess-btn" id="crosswordUndo" type="button">↶ Undo</button><button class="assess-btn" id="crosswordHint" type="button">💡 Hint</button><button class="assess-btn" id="crosswordRestart" type="button">↻ Reset</button><button class="assess-btn" id="crosswordNext" type="button" disabled>Next word set</button></div><p class="game-feedback" id="crosswordFeedback" aria-live="polite">Choose a clue and start tracing. Drag across tiles or tap letters in sequence.</p><section class="wend-leaderboard"><h4>Today&#39;s fastest players</h4><p class="assess-muted">Daily MEANDER leaderboard · fastest complete solve first</p><div id="crosswordLeaderboard">Loading today&#39;s times…</div></section></aside></div>';
  const grid=stage.querySelector('#'+gridId),clueBox=stage.querySelector('#crosswordClues');
  function feedback(msg,bad=false){const el=stage.querySelector('#crosswordFeedback');el.textContent=msg;el.classList.toggle('wend-error',bad);}
  function updateStats(){const used=[...solved.values()].reduce((n,cells)=>n+cells.length,0);stage.querySelector('#crosswordProgress').textContent=used+' / 18 tiles';stage.querySelector('#wendUsed').textContent=used+' / 18 letters used';stage.querySelector('#wendMistakes').textContent='Mistakes: '+mistakes;stage.querySelector('#wendBacktracks').textContent='Backtracks: '+backtracks;updateProfile();}
  function render(){
   grid.innerHTML='';
   for(let r=0;r<size;r++)for(let c=0;c<size;c++){
    const k=key(r,c),data=letters.get(k),cell=document.createElement('button');cell.type='button';cell.className='wend-cell'+(!data?' wend-block':'');cell.dataset.r=r;cell.dataset.c=c;
    if(data){cell.textContent=data.letter;if(invalidKeys.has(key(r,c)))cell.classList.add('wend-invalid');if(trace.some(p=>p.r===r&&p.c===c))cell.classList.add('wend-current-path');let solvedWord=null;for(const [wi,cells] of solved){if(cells.some(p=>p.r===r&&p.c===c)){solvedWord=wi;break;}}if(solvedWord!==null){cell.classList.add('wend-solved');cell.style.setProperty('--word-color',words[solvedWord].color);}else if(trace.some(p=>p.r===r&&p.c===c)){cell.classList.add('wend-tracing');}cell.setAttribute('aria-label',data.letter+' row '+(r+1)+' column '+(c+1));}
    cell.addEventListener('pointerdown',e=>onTileDown(e,{r,c}));cell.addEventListener('click',e=>e.preventDefault());grid.appendChild(cell);
   }
   clueBox.innerHTML='';words.forEach((w,i)=>{const card=document.createElement('button');card.type='button';card.className='wend-word-card'+(selected===i?' active':'')+(solved.has(i)?' solved':'');card.innerHTML='<span class="wend-word-dot" style="background:'+(solved.has(i)?w.color:'#cbd5e1')+'"></span><span class="wend-word-info"><strong>'+w.answer.length+' letters · Word '+(i+1)+'</strong><small>'+w.clue+'</small></span><span class="wend-word-state">'+(solved.has(i)?'✓':'›')+'</span>';card.disabled=solved.has(i)||finished;card.onclick=()=>{if(solved.has(i)||finished)return;selected=i;trace=[];render();feedback('Clue selected. Find the '+w.answer.length+'-letter word anywhere on the board.');};clueBox.appendChild(card);});
   stage.querySelector('#crosswordNext').disabled=solved.size!==4||packIndex>=wordPacks.length-1;stage.querySelector('#crosswordNext').textContent=packIndex===wordPacks.length-1?'All sets completed':'Next word set ('+(packIndex+1)+'/'+wordPacks.length+')';updateStats();
  }
  function solvedCell(r,c){for(const cells of solved.values())if(cells.some(p=>p.r===r&&p.c===c))return true;return false;}
  function appendTile(pt){
   const data=letters.get(key(pt.r,pt.c));
   if(!data||solvedCell(pt.r,pt.c))return false;
   if(trace.some(p=>p.r===pt.r&&p.c===pt.c))return false;
   if(trace.length&&!adjacent(trace[trace.length-1],pt))return false;
   trace.push(pt);
   const state=validateTrace();
   if(state==='invalid')return true;
   render();
   return true;
  }
  function onTileDown(e,pt){
   if(finished||solved.has(selected)||!letters.has(key(pt.r,pt.c)))return;
   if(solvedCell(pt.r,pt.c)){feedback('That letter belongs to a completed word. Choose an unused white tile.',true);return;}
   e.preventDefault();startClock();pointerMoved=false;dragging=true;
   try{grid.setPointerCapture?.(e.pointerId);}catch(_){/* Pointer capture is optional on older browsers. */}
   if(trace.length===0){appendTile(pt);return;}
   if(!appendTile(pt)){
    if(trace.some(p=>p.r===pt.r&&p.c===pt.c))return;
    feedback('Choose an unused letter next to the last selected letter. Your current path is preserved.',true);
   }
  }
  function tileAtPoint(x,y){const el=document.elementFromPoint(x,y)?.closest('.wend-cell');if(!el||!grid.contains(el)||el.classList.contains('wend-block'))return null;return {r:Number(el.dataset.r),c:Number(el.dataset.c)};}
  grid.addEventListener('pointermove',e=>{
   if(!dragging||finished)return;
   const pt=tileAtPoint(e.clientX,e.clientY);if(!pt)return;
   const last=trace[trace.length-1];if(last&&last.r===pt.r&&last.c===pt.c)return;
   pointerMoved=true;
   if(!appendTile(pt)){
    if(trace.some(p=>p.r===pt.r&&p.c===pt.c))return;
    // Do not erase a valid partial path when the pointer briefly crosses a wall,
    // an already-used cell, or skips over a neighbouring tile between events.
    feedback('Keep the path on adjacent, unused letters. Your current selection is preserved.',true);
   }
  });
  function flashWrong(cells){invalidKeys=new Set((cells||trace).map(p=>key(p.r,p.c)));render();grid.classList.add('wend-shake');setTimeout(()=>{invalidKeys.clear();grid.classList.remove('wend-shake');render();},520);}
  function validateTrace(){
   const answer=trace.map(p=>letters.get(key(p.r,p.c))?.letter||'').join('');
   const matchIndex=words.findIndex((w,i)=>!solved.has(i)&&w.answer===answer);
   if(matchIndex!==-1){
    const solvedPath=trace.slice();solved.set(matchIndex,solvedPath);trace=[];dragging=false;selected=words.findIndex((_,i)=>!solved.has(i));
    render();
    if(solved.size===4){feedback('All four words solved. Every open tile has been used exactly once.');finish();}
    else feedback('Correct word! You may now find any of the remaining words, in any order.');
    return 'solved';
   }
   const canContinue=words.some((w,i)=>!solved.has(i)&&w.answer.startsWith(answer));
   if(!canContinue){
    const bad=trace.slice();mistakes++;trace=[];dragging=false;flashWrong(bad);
    feedback('That letter path is not a remaining answer. Try another route.',true);updateStats();return 'invalid';
   }
   return 'partial';
  }
  grid.addEventListener('pointerup',()=>{dragging=false;if(trace.length>1&&pointerMoved){feedback('Path paused. Continue with an adjacent letter, or use Undo.',false);}});
  grid.addEventListener('pointercancel',()=>{dragging=false;});
  stage.querySelector('#crosswordUndo').onclick=()=>{if(!trace.length||finished)return;trace.pop();backtracks++;render();feedback('Last letter removed. Continue tracing.');};
  stage.querySelector('#crosswordHint').onclick=()=>{if(finished||solved.size===4)return;startClock();hints++;const candidates=words.map((w,i)=>({w,i})).filter(x=>!solved.has(x.i));const chosen=candidates[hintCursor%candidates.length];hintCursor++;const first=chosen.w.answer[0];const cells=[...grid.querySelectorAll('.wend-cell')].filter(c=>c.textContent===first&&!c.classList.contains('wend-solved'));feedback('Hint '+hints+': Word '+(chosen.i+1)+' begins with '+first+'. The highlighted tile is a possible starting letter. Hints reduce your final score.');cells.forEach(c=>c.classList.add('wend-hint'));setTimeout(()=>cells.forEach(c=>c.classList.remove('wend-hint')),1500);updateStats();};
  stage.querySelector('#wendDifficulty').onchange=e=>{difficulty=e.target.value;feedback('Difficulty set to '+difficulty+'. '+(difficulty==='expert'?'Higher score potential, but mistakes and hints carry heavier penalties.':difficulty==='relaxed'?'Explore at your own pace with lighter scoring pressure.':'Balanced scoring and challenge selected.'));updateStats();};
  stage.querySelector('#crosswordRestart').onclick=()=>{stopClock();startedAt=null;finished=false;hints=0;mistakes=0;backtracks=0;solved.clear();trace=[];dragging=false;buildBoard();stage.querySelector('#crosswordClock').textContent='00:00';render();feedback('Puzzle reset. All 18 open letters are available again.');};
  stage.querySelector('#crosswordNext').onclick=()=>{if(solved.size!==4||packIndex>=wordPacks.length-1)return;stopClock();packIndex++;words=wordPacks[packIndex];hints=0;mistakes=0;backtracks=0;startedAt=null;finished=false;buildBoard();stage.querySelector('#crosswordClock').textContent='00:00';render();feedback('New MEANDER word set unlocked. Four new hidden words await.');};
  async function leaderboard(){const box=stage.querySelector('#crosswordLeaderboard');try{const res=await fetch('assessment_game_challenges.php?action=crossword_leaderboard',{credentials:'same-origin',cache:'no-store'});const out=await res.json();if(!res.ok||!out.success)throw Error(out.message||'Unavailable');if(!out.results.length){box.textContent='No completed times yet today. Be the first solver!';return;}const table=document.createElement('table');table.className='crossword-leaderboard';const head=document.createElement('tr');['#','Candidate','Time'].forEach(t=>{const th=document.createElement('th');th.textContent=t;head.appendChild(th);});table.appendChild(head);out.results.forEach((row,i)=>{const tr=document.createElement('tr');[String(i+1),row.candidate_name,clockText(Number(row.duration_seconds))].forEach(t=>{const td=document.createElement('td');td.textContent=t;tr.appendChild(td);});table.appendChild(tr);});box.innerHTML='';box.appendChild(table);}catch(e){box.textContent='Leaderboard unavailable. Check the candidate game database migration.';}}
  async function finish(){if(finished)return;const used=[...solved.values()].reduce((n,cells)=>n+cells.length,0);if(used!==totalTiles||solved.size!==4)return;finished=true;stopClock();const seconds=Math.max(1,elapsed());const finalPoints=currentScore();const profile=saveProfile(seconds,finalPoints);updateProfile();feedback('MEANDER complete! '+finalPoints+' points · '+clockText(seconds)+' · '+hints+' hints · '+mistakes+' mistakes. Personal best: '+clockText(Number(profile.best))+'. Saving your time…');try{const csrf=document.querySelector('meta[name="csrf-token"]')?.content||'';const res=await fetch('assessment_game_challenges.php',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},credentials:'same-origin',body:JSON.stringify({action:'crossword_score',duration_seconds:seconds,hints_used:hints,mistakes,backtracks,word_set:packIndex+1})});const out=await res.json();if(!res.ok||!out.success)throw Error(out.message||'Save failed');feedback('MEANDER completed in '+clockText(seconds)+'! Your time is on today’s leaderboard.');await leaderboard();}catch(e){feedback('MEANDER completed in '+clockText(seconds)+', but your time could not be saved. Check the database migration.',true);}award(finalPoints,'MEANDER completed: '+finalPoints+' points in '+clockText(seconds)+' with '+hints+' hints, '+mistakes+' mistakes and '+backtracks+' backtracks.');render();feedback('Puzzle complete! Final score: '+finalPoints+' points. Personal best: '+clockText(Number(profile.best))+'. Choose Next word set to continue, or reset to replay.');}
  render();leaderboard();updateProfile();
 }
 function zipGame(){
  const size=6,total=size*size;
  let last=7,solution=[],points=[],path=[],wrongCell=null,startedAt=null,clockHandle=null,finished=false,dragging=false,hintTimer=null,difficulty='standard',mistakes=0,hints=0,moves=0,paused=false,pausedAt=null,pausedTotal=0,score=0;
  const key=(r,c)=>r+','+c;
  function stopClock(){if(clockHandle){clearInterval(clockHandle);clockHandle=null;}}
  function elapsed(){return startedAt?Math.floor(((paused?pausedAt:Date.now())-startedAt-pausedTotal)/1000):0;}
  function calculateScore(){const base=difficulty==='expert'?1800:difficulty==='relaxed'?900:1300;return Math.max(0,base-elapsed()*2-mistakes*(difficulty==='expert'?35:20)-hints*(difficulty==='expert'?100:60)-Math.max(0,moves-36)*3);}
  function clockText(sec){return Math.floor(sec/60).toString().padStart(2,'0')+':'+(sec%60).toString().padStart(2,'0');}
  function makeSolution(){
   // Randomised Hamiltonian-path search. Every cell is visited once, but the route
   // changes shape between rounds rather than repeating a visible row-by-row snake.
   const totalCells=size*size,dirs=[[1,0],[-1,0],[0,1],[0,-1]];
   const starts=Array.from({length:totalCells},(_,i)=>i).sort(()=>Math.random()-.5);
   let visited=new Set(),route=[],nodes=0;
   function degree(r,c){let n=0;for(const [dr,dc] of dirs){const rr=r+dr,cc=c+dc;if(rr>=0&&cc>=0&&rr<size&&cc<size&&!visited.has(rr*size+cc))n++;}return n;}
   function walk(idx){
    visited.add(idx);route.push({r:Math.floor(idx/size),c:idx%size});
    if(route.length===totalCells)return true;
    if(++nodes>180000){visited.delete(idx);route.pop();return false;}
    const r=Math.floor(idx/size),c=idx%size;
    const next=dirs.map(([dr,dc])=>[r+dr,c+dc]).filter(([rr,cc])=>rr>=0&&cc>=0&&rr<size&&cc<size&&!visited.has(rr*size+cc))
      .map(([rr,cc])=>({r:rr,c:cc,idx:rr*size+cc,rank:0,noise:Math.random()}));
    next.forEach(p=>{visited.add(p.idx);p.rank=degree(p.r,p.c);visited.delete(p.idx);});
    next.sort((a,b)=>a.rank-b.rank||a.noise-b.noise);
    for(const p of next)if(walk(p.idx))return true;
    visited.delete(idx);route.pop();return false;
   }
   for(const start of starts){visited=new Set();route=[];nodes=0;if(walk(start))return route;}
   // Guaranteed fallback: a rotated/reversed serpentine Hamiltonian route.
   const fallback=[];for(let r=0;r<size;r++){const cols=Array.from({length:size},(_,c)=>c);if(r%2)cols.reverse();cols.forEach(c=>fallback.push({r,c}));}
   return Math.random()<.5?fallback:fallback.reverse();
  }
  function makePuzzle(){
   const ranges={relaxed:[7,9],standard:[10,12],expert:[13,15]},range=ranges[difficulty]||ranges.standard;last=Math.floor(Math.random()*(range[1]-range[0]+1))+range[0];
   solution=makeSolution();
   const indexes=[0],pool=Array.from({length:total-2},(_,i)=>i+1);
   for(let i=pool.length-1;i>0;i--){const j=Math.floor(Math.random()*(i+1));[pool[i],pool[j]]=[pool[j],pool[i]];}
   indexes.push(...pool.slice(0,last-2).sort((a,b)=>a-b),total-1);
   points=indexes.map((idx,i)=>({...solution[idx],n:i+1}));
   path=[];wrongCell=null;startedAt=null;finished=false;dragging=false;paused=false;pausedAt=null;pausedTotal=0;mistakes=0;hints=0;moves=0;score=0;stopClock();
   if(hintTimer){clearTimeout(hintTimer);hintTimer=null;}
  }
  stage.innerHTML='<div class="zip-game-head"><div><h3>Zip · Connect the numbers</h3><p class="assess-muted">Trace one continuous path through all 36 cells. Reach every numbered checkpoint in order, move horizontally or vertically, and never revisit a cell.</p><label class="zip-mode-label">Difficulty <select id="zipDifficulty" class="zip-mode-select"><option value="relaxed">Relaxed · 7–9 checkpoints</option><option value="standard" selected>Standard · 10–12 checkpoints</option><option value="expert">Expert · 13–15 checkpoints</option></select></label></div><div class="zip-stats"><span class="zip-stat">Checkpoints <strong id="zipLast">'+last+'</strong></span><span class="zip-stat">Filled <strong id="zipProgress">0 / 36</strong></span><span class="zip-stat">Time <strong id="zipClock">00:00</strong></span><span class="zip-stat">Mistakes <strong id="zipMistakes">0</strong></span><span class="zip-stat">Score <strong id="zipScore">0</strong></span></div></div><div class="zip-shell"><div class="zip-board-wrap"><div class="zip-grid" id="zipGrid" role="application" aria-label="Zip number path puzzle. Drag from number one through all cells and checkpoints in order."></div></div><div class="zip-controls"><button type="button" class="assess-btn" id="zipUndo">Undo</button><button type="button" class="assess-btn" id="zipHint">Show next step</button><button type="button" class="assess-btn" id="zipPause">Pause</button><button type="button" class="assess-btn" id="zipReset">New puzzle</button></div><p class="game-feedback" id="zipStatus" aria-live="polite">Choose a difficulty and drag from checkpoint 1.</p><section class="zip-leaderboard-panel"><h4>Today’s fastest players</h4><p class="assess-muted">Daily leaderboard · fastest completed puzzle first</p><div id="zipLeaderboard">Loading today’s results…</div></section></div></div>';
  const grid=stage.querySelector('#zipGrid');
  function draw(){
   grid.innerHTML='';
   const line=document.createElementNS('http://www.w3.org/2000/svg','svg');
   line.setAttribute('viewBox','0 0 600 600');line.setAttribute('preserveAspectRatio','none');line.setAttribute('aria-hidden','true');
   line.style.cssText='position:absolute;inset:0;width:100%;height:100%;pointer-events:none;z-index:1;overflow:visible';
   if(path.length){
    const poly=document.createElementNS('http://www.w3.org/2000/svg','polyline');
    poly.setAttribute('points',path.map(p=>((p.c+.5)*100)+','+((p.r+.5)*100)).join(' '));
    poly.setAttribute('fill','none');poly.setAttribute('stroke','#20a66a');poly.setAttribute('stroke-width','66');poly.setAttribute('stroke-linecap','round');poly.setAttribute('stroke-linejoin','round');line.appendChild(poly);
   }
   if(wrongCell&&path.length){
    const prev=path[path.length-1],red=document.createElementNS('http://www.w3.org/2000/svg','line');
    red.setAttribute('x1',(prev.c+.5)*100);red.setAttribute('y1',(prev.r+.5)*100);red.setAttribute('x2',(wrongCell.c+.5)*100);red.setAttribute('y2',(wrongCell.r+.5)*100);red.setAttribute('stroke','#e23b3b');red.setAttribute('stroke-width','66');red.setAttribute('stroke-linecap','round');line.appendChild(red);
   }
   grid.appendChild(line);
   for(let r=0;r<size;r++)for(let c=0;c<size;c++){
    const point=points.find(p=>p.r===r&&p.c===c),idx=path.findIndex(p=>p.r===r&&p.c===c),b=document.createElement('button');
    b.type='button';b.className='zip-cell'+(idx>=0?' path':'')+(point?' endpoint':'')+(wrongCell&&wrongCell.r===r&&wrongCell.c===c?' wrong':'')+(idx===path.length-1&&idx>=0?' current':'');
    b.textContent=point?String(point.n):'';b.dataset.r=r;b.dataset.c=c;
    b.setAttribute('aria-label',point?'Checkpoint '+point.n:(idx>=0?'Filled path cell':'Empty cell'));
    if(point&&point.n===points.length)b.classList.add('zip-final-point');
    grid.appendChild(b);
   }
   stage.querySelector('#zipUndo').disabled=path.length<=1||finished;
   stage.querySelector('#zipProgress').textContent=path.length+' / '+total;
   stage.querySelector('#zipClock').textContent=paused?'PAUSED':clockText(elapsed());
   stage.querySelector('#zipMistakes').textContent=mistakes;stage.querySelector('#zipScore').textContent=calculateScore();
   stage.querySelector('#zipPause').textContent=paused?'Resume':'Pause';
   stage.querySelector('#zipLast').textContent=last;
  }
  function startClock(){if(startedAt)return;startedAt=Date.now();clockHandle=setInterval(()=>{const el=stage.querySelector('#zipClock');if(el&&!finished&&!paused){el.textContent=clockText(elapsed());stage.querySelector('#zipScore').textContent=calculateScore();}},250);}
  function togglePause(){if(finished)return;if(!startedAt){stage.querySelector('#zipStatus').textContent='Start the puzzle before pausing.';return;}if(!paused){paused=true;pausedAt=Date.now();dragging=false;}else{pausedTotal+=Date.now()-pausedAt;paused=false;pausedAt=null;}draw();stage.querySelector('#zipStatus').textContent=paused?'Puzzle paused. Resume when you are ready.':'Puzzle resumed. Continue your path.';}
  function flashWrong(r,c,msg){
   mistakes++;wrongCell={r,c};draw();const status=stage.querySelector('#zipStatus');if(status)status.textContent=msg||'That move is not valid. Continue with an adjacent empty cell and the next checkpoint in order.';
   setTimeout(()=>{wrongCell=null;if(!finished)draw();},450);
  }
  function addCell(r,c){
   if(finished||paused)return;
   if(!Number.isInteger(r)||!Number.isInteger(c)||r<0||c<0||r>=size||c>=size)return;
   if(!path.length){
    const first=points[0];if(r!==first.r||c!==first.c){flashWrong(r,c,'Start by dragging from checkpoint 1.');return;}
    startClock();path.push({r,c});draw();stage.querySelector('#zipStatus').textContent='Good start. Find checkpoint 2 while filling the grid.';return;
   }
   const prev=path[path.length-1];
   if(r===prev.r&&c===prev.c)return;
   if(path.length>1&&r===path[path.length-2].r&&c===path[path.length-2].c){path.pop();draw();return;}
   if(Math.abs(r-prev.r)+Math.abs(c-prev.c)!==1){flashWrong(r,c,'Red: move one square horizontally or vertically. Diagonal jumps are not allowed.');return;}
   if(path.some(p=>p.r===r&&p.c===c)){flashWrong(r,c,'Red: the path cannot cross itself or revisit a square.');return;}
   const point=points.find(p=>p.r===r&&p.c===c);
   const nextNumber=path.reduce((n,p)=>n+(points.some(q=>q.r===p.r&&q.c===p.c)?1:0),0)+1;
   if(point&&point.n!==nextNumber){flashWrong(r,c,'Red: checkpoint '+point.n+' is out of order. Find '+nextNumber+' next.');return;}
   if(point&&point.n===last&&path.length!==total-1){flashWrong(r,c,'Checkpoint '+last+' must be the final square. Fill the remaining cells first.');return;}
   path.push({r,c});moves++;wrongCell=null;draw();
   if(point)stage.querySelector('#zipStatus').textContent='Green: checkpoint '+point.n+' connected. Continue the path.';
   else stage.querySelector('#zipStatus').textContent='Path connected · '+path.length+' of '+total+' squares filled.';
   if(path.length===total){
    const visited=points.every(p=>path.some(q=>q.r===p.r&&q.c===p.c));
    if(visited&&point&&point.n===last)complete();
    else{flashWrong(r,c,'The grid is full, but the checkpoints were not completed in order. Undo and correct the path.');}
   }
  }
  function cellFromPoint(x,y){
   const el=document.elementFromPoint(x,y),cell=el&&el.closest?el.closest('.zip-cell'):null;
   if(!cell||!grid.contains(cell))return null;
   return {r:Number(cell.dataset.r),c:Number(cell.dataset.c)};
  }
  grid.addEventListener('pointerdown',e=>{
   const cell=cellFromPoint(e.clientX,e.clientY);if(!cell||finished)return;
   e.preventDefault();
   if(!path.length){const first=points[0];if(cell.r!==first.r||cell.c!==first.c){flashWrong(cell.r,cell.c,'Start by dragging from checkpoint 1.');return;}}
   dragging=true;try{grid.setPointerCapture(e.pointerId);}catch(_){}
   addCell(cell.r,cell.c);
  });
  grid.addEventListener('pointermove',e=>{
   if(!dragging||finished)return;
   const cell=cellFromPoint(e.clientX,e.clientY);if(cell)addCell(cell.r,cell.c);
  });
  function endDrag(){dragging=false;}
  grid.addEventListener('pointerup',endDrag);grid.addEventListener('pointercancel',endDrag);grid.addEventListener('lostpointercapture',endDrag);
  async function leaderboard(){
   const box=stage.querySelector('#zipLeaderboard');try{
    const res=await fetch('assessment_game_challenges.php?action=zip_leaderboard',{credentials:'same-origin',cache:'no-store'}),out=await res.json();
    if(!res.ok||!out.success)throw Error(out.message||'Unable to load leaderboard');
    if(!out.results.length){box.textContent='No completed times yet today. Be the first solver!';return;}
    const table=document.createElement('table');table.className='zip-leaderboard';const head=document.createElement('tr');
    ['Rank','Candidate','Time'].forEach(t=>{const th=document.createElement('th');th.textContent=t;head.appendChild(th);});table.appendChild(head);
    out.results.forEach((row,i)=>{const tr=document.createElement('tr');[String(i+1),row.candidate_name,clockText(Number(row.duration_seconds))].forEach(t=>{const td=document.createElement('td');td.textContent=t;tr.appendChild(td);});table.appendChild(tr);});
    box.innerHTML='';box.appendChild(table);
   }catch(e){box.textContent='Today’s leaderboard is unavailable until the game database migration is installed.';}
  }
  async function complete(){
   if(finished)return;finished=true;stopClock();dragging=false;const seconds=Math.max(1,elapsed());score=calculateScore();
   stage.querySelector('#zipStatus').textContent='Puzzle completed in '+clockText(seconds)+'. Saving your time…';
   try{
    const csrf=document.querySelector('meta[name="csrf-token"]')?.content||'';
    const res=await fetch('assessment_game_challenges.php',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},credentials:'same-origin',body:JSON.stringify({action:'zip_score',duration_seconds:seconds,checkpoint_count:last})});
    const out=await res.json();if(!res.ok||!out.success)throw Error(out.message||'Time could not be saved');
    stage.querySelector('#zipStatus').textContent='Excellent! All 36 squares filled and checkpoints 1–'+last+' connected in '+clockText(seconds)+'. Your time is on today’s leaderboard.';
    await leaderboard();
   }catch(e){stage.querySelector('#zipStatus').textContent='Completed in '+clockText(seconds)+', but the time could not be saved. Check the database migration.';}
   award(Math.max(50,score),'Zip puzzle completed in '+clockText(seconds)+' with '+score+' points.');
   stage.querySelector('#zipStatus').textContent+=' Final score: '+score+' · Mistakes: '+mistakes+' · Hints: '+hints+'.';
  }
  stage.querySelector('#zipUndo').onclick=()=>{if(path.length>1&&!finished&&!paused){path.pop();moves++;draw();stage.querySelector('#zipStatus').textContent='Last square undone. Keep connecting the checkpoints in order.';}};
  stage.querySelector('#zipHint').onclick=()=>{
   if(finished||paused)return;startClock();hints++;
   const followsSolution=path.every((p,i)=>solution[i]&&solution[i].r===p.r&&solution[i].c===p.c);const next=followsSolution?solution[path.length]:points.find(p=>p.n===path.reduce((n,q)=>n+(points.some(t=>t.r===q.r&&t.c===q.c)?1:0),0)+1);if(!next)return;
   const cell=grid.children[1+next.r*size+next.c];if(cell){cell.classList.add('zip-hint-target');stage.querySelector('#zipStatus').textContent=followsSolution?'Next-step hint: the highlighted cell continues one valid complete route.':'Checkpoint hint: the highlighted cell is the next numbered checkpoint. Hints reduce your score.';if(hintTimer)clearTimeout(hintTimer);hintTimer=setTimeout(()=>cell.classList.remove('zip-hint-target'),1600);stage.querySelector('#zipScore').textContent=calculateScore();}
  };
  stage.querySelector('#zipPause').onclick=togglePause;
  stage.querySelector('#zipDifficulty').onchange=e=>{difficulty=e.target.value;makePuzzle();draw();stage.querySelector('#zipStatus').textContent='Difficulty changed to '+difficulty+'. A fresh puzzle has been generated.';};
  stage.querySelector('#zipReset').onclick=()=>{makePuzzle();draw();stage.querySelector('#zipStatus').textContent='New '+difficulty+' puzzle generated. Start at 1 and connect every checkpoint in order.';leaderboard();};
  makePuzzle();draw();leaderboard();
 }

})();
</script>


<script src="<?= e(url('candidate/theme.js')) ?>?v=20261214-assessment-shell"></script>
</body></html>
