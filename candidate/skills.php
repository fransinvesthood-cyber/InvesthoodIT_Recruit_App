<?php
/**
 * Candidate Skills Development
 */
require_once __DIR__ . '/../includes/bootstrap.php';

require_role('candidate');

$userId = (int) current_user_id();
$user = current_user();

$selfReported = Skill::forUser($userId);
$verifiedCount = (int) Skill::countVerifiedForUser($userId);
$catalogue = Skill::allByCategory();

$catalogueSkillCount = 0;
foreach ($catalogue as $catalogueItems) {
    $catalogueSkillCount += is_array($catalogueItems) ? count($catalogueItems) : 0;
}
$selfReportedCount = is_array($selfReported) ? count($selfReported) : 0;

$skillIconFor = static function ($name, $category = '') {
    $value = strtolower(trim((string) $name . ' ' . (string) $category));
    $map = [
        'database' => 'database', 'sql' => 'database', 'mysql' => 'database',
        'program' => 'code', 'coding' => 'code', 'python' => 'code', 'java' => 'code',
        'javascript' => 'js', 'web' => 'globe', 'html' => 'html5', 'css' => 'css3-alt',
        'network' => 'network-wired', 'cyber' => 'shield-alt', 'security' => 'shield-alt',
        'cloud' => 'cloud', 'design' => 'palette', 'communication' => 'comments',
        'leadership' => 'users', 'team' => 'people-group', 'problem' => 'lightbulb',
        'critical' => 'brain', 'time' => 'clock', 'adapt' => 'arrows-rotate',
        'presentation' => 'person-chalkboard', 'writing' => 'pen-nib',
        'technical' => 'microchip', 'soft' => 'handshake', 'software' => 'laptop-code',
    ];
    foreach ($map as $needle => $icon) {
        if (strpos($value, $needle) !== false) return $icon;
    }
    return (stripos((string) $category, 'soft') !== false) ? 'handshake' : 'graduation-cap';
};


$iconSvg = static function (string $name, string $extraClass = ''): string {
    // Inline SVG icons avoid dependency on Font Awesome CSS/webfont files.
    $paths = [
        'award' => '<circle cx="12" cy="8" r="5"/><path d="m8.5 12-1 9 4.5-2.5 4.5 2.5-1-9"/>',
        'bars' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'bell' => '<path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>',
        'book-open' => '<path d="M3 5.5A3.5 3.5 0 0 1 6.5 2H12v18H6.5A3.5 3.5 0 0 0 3 23zM21 5.5A3.5 3.5 0 0 0 17.5 2H12v18h5.5A3.5 3.5 0 0 1 21 23z"/>',
        'briefcase' => '<rect x="3" y="7" width="18" height="14" rx="2"/><path d="M8 7V4h8v3M3 12h18M10 12v2h4v-2"/>',
        'bullseye' => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/>',
        'certificate' => '<circle cx="12" cy="9" r="6"/><path d="m8 14-1 8 5-3 5 3-1-8"/>',
        'check-circle' => '<circle cx="12" cy="12" r="9"/><path d="m8 12 2.5 2.5L16 9"/>',
        'code' => '<path d="m8 7-5 5 5 5M16 7l5 5-5 5M14 4l-4 16"/>',
        'cog' => '<circle cx="12" cy="12" r="3"/><path d="m19.4 15 .1.1 1.4 1.1-1.4 2.4-1.7-.7a8 8 0 0 1-1.8 1l-.3 1.8h-2.8l-.3-1.8a8 8 0 0 1-1.8-1l-1.7.7-1.4-2.4L7.1 15a8 8 0 0 1 0-2l-1.4-1.1 1.4-2.4 1.7.7a8 8 0 0 1 1.8-1l.3-1.8h2.8l.3 1.8a8 8 0 0 1 1.8 1l1.7-.7 1.4 2.4-1.4 1.1a8 8 0 0 1-.1 2z"/>',
        'compass' => '<circle cx="12" cy="12" r="9"/><path d="m15.5 8.5-2 5-5 2 2-5z"/>',
        'exclamation-circle' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v6M12 17h.01"/>',
        'file-alt' => '<path d="M6 2h8l5 5v15H6zM14 2v6h5M9 13h7M9 17h7"/>',
        'gamepad' => '<path d="M7 8h10a5 5 0 0 1 4.8 6.4l-.7 2.3a2 2 0 0 1-3.2 1l-2.4-1.8h-7l-2.4 1.8a2 2 0 0 1-3.2-1l-.7-2.3A5 5 0 0 1 7 8zM8 11v4M6 13h4M16 12h.01M18 14h.01"/>',
        'graduation-cap' => '<path d="m2 9 10-5 10 5-10 5zM6 11v5c4 3 8 3 12 0v-5M22 9v7"/>',
        'info-circle' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7h.01"/>',
        'layer-group' => '<path d="m12 3 9 5-9 5-9-5zM3 12l9 5 9-5M3 16l9 5 9-5"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'plus-circle' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v10M7 12h10"/>',
        'search' => '<circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/>',
        'shield-alt' => '<path d="M12 2 20 5v6c0 5-3.5 8.5-8 11-4.5-2.5-8-6-8-11V5zM8.5 12l2.2 2.2 4.8-5"/>',
        'sign-out-alt' => '<path d="M10 4H4v16h6M14 8l4 4-4 4M8 12h10"/>',
        'star' => '<path d="m12 2 3 6.2 6.8 1-4.9 4.8 1.2 6.8-6.1-3.2-6.1 3.2 1.2-6.8-4.9-4.8 6.8-1z"/>',
        'th-large' => '<rect x="3" y="3" width="8" height="8" rx="1"/><rect x="13" y="3" width="8" height="8" rx="1"/><rect x="3" y="13" width="8" height="8" rx="1"/><rect x="13" y="13" width="8" height="8" rx="1"/>',
        'times' => '<path d="m6 6 12 12M18 6 6 18"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'user-check' => '<circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0M16 11l2 2 4-5"/>',
        'handshake' => '<path d="m3 9 4-4 5 2 3-1 6 4-3 8-4 2-4-3-3 1-4-9zM7 5l-3 4M12 7l-3 5 4 4 3-3"/>',
        'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 0 1 0 18M12 3a15 15 0 0 0 0 18"/>',
        'database' => '<ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v14c0 4 16 4 16 0V5M4 12c0 4 16 4 16 0"/>',
        'cloud' => '<path d="M7 18h11a4 4 0 0 0 .5-8A6.5 6.5 0 0 0 6 8a5 5 0 0 0 1 10z"/>',
        'palette' => '<path d="M12 3a9 9 0 1 0 0 18h1.5a2 2 0 0 0 1.5-3.3 1.7 1.7 0 0 1 1.3-2.8H19a2 2 0 0 0 2-2A9 9 0 0 0 12 3zM7.5 10h.01M10 7h.01M15 7.5h.01M17 11h.01"/>',
        'comments' => '<path d="M3 5h18v12H9l-5 4v-4H3zM7 9h10M7 13h7"/>',
        'users' => '<circle cx="9" cy="8" r="3"/><circle cx="17" cy="9" r="2.5"/><path d="M2 20a7 7 0 0 1 14 0M15 15a5 5 0 0 1 7 5"/>',
        'lightbulb' => '<path d="M9 18h6M10 21h4M8 14a7 7 0 1 1 8 0c-1 1-1 2-1 4h-6c0-2-1-3-1-4z"/>',
        'brain' => '<path d="M12 4a3 3 0 0 0-5-2 4 4 0 0 0-3 6 4 4 0 0 0 0 7 4 4 0 0 0 3 6 3 3 0 0 0 5-2zM12 4a3 3 0 0 1 5-2 4 4 0 0 1 3 6 4 4 0 0 1 0 7 4 4 0 0 1-3 6 3 3 0 0 1-5-2zM12 4v16"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'microchip' => '<rect x="6" y="6" width="12" height="12" rx="2"/><path d="M9 9h6v6H9zM9 2v4M15 2v4M9 18v4M15 18v4M2 9h4M2 15h4M18 9h4M18 15h4"/>',
        'laptop-code' => '<rect x="4" y="3" width="16" height="12" rx="1"/><path d="M2 19h20M9 8l-2 2 2 2M15 8l2 2-2 2"/>',
        'network-wired' => '<rect x="9" y="3" width="6" height="5"/><rect x="2" y="16" width="6" height="5"/><rect x="16" y="16" width="6" height="5"/><path d="M12 8v4M5 16v-4h14v4"/>',
        'pen-nib' => '<path d="m12 3 7 7-8 11-5-5zM5 16l7-5M12 3l-1 8"/>',
        'person-chalkboard' => '<circle cx="7" cy="5" r="3"/><path d="M2 21l2-9 5-3 4 3M13 7h9v11h-9zM16 11h3M16 14h3"/>',
        'arrows-rotate' => '<path d="M20 7V3l-3 3M4 17v4l3-3M5 8a7 7 0 0 1 12-2l3 2M4 17l3-2a7 7 0 0 0 12-2"/>',
        'html5' => '<path d="M4 3h16l-1.5 17L12 22l-6.5-2zM8 8h8l-.3 3H8.3l.3 5 3.4 1 3.4-1 .2-2"/>',
        'css3-alt' => '<path d="M4 3h16l-1.5 17L12 22l-6.5-2zM8 8h8M8.5 12h7l-.5 4-3 1-3-1"/>',
        'js' => '<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M13 16c0 2 3 2 3 0V9M7 16c0 2 3 2 3 0v-1"/>',
    ];
    $name = preg_replace('/[^a-z0-9-]/', '', strtolower($name));
    $body = $paths[$name] ?? $paths['star'];
    $class = $extraClass !== '' ? ' class="' . htmlspecialchars($extraClass, ENT_QUOTES, 'UTF-8') . '"' : '';
    return '<svg' . $class . ' viewBox="0 0 24 24" width="1em" height="1em" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $body . '</svg>';
};

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_skill') {
    if (!validate_csrf()) {
        $error = 'Your session security token has expired. Please refresh and try again.';
    } else {
        $skillId = (int) ($_POST['skill_id'] ?? 0);
        $proficiency = trim((string) ($_POST['proficiency'] ?? ''));

        if ($skillId <= 0) {
            $error = 'Please select a skill.';
        } elseif (!in_array($proficiency, ['beginner', 'intermediate', 'advanced'], true)) {
            $error = 'Please select a valid proficiency level.';
        } else {
            if (Skill::addToUser($userId, $skillId, $proficiency)) {
                $success = 'Skill added successfully.';
            } else {
                $error = 'This skill may already be in your profile.';
            }
            $selfReported = Skill::forUser($userId);
            $verifiedCount = (int) Skill::countVerifiedForUser($userId);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Skills Development | Investhood IT</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= url('css/all.min.css') ?>">
<link rel="stylesheet" href="<?= url('css/styles.css') ?>">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<script>window.APP_URL = <?= json_encode(APP_URL) ?>;</script>
<link rel="stylesheet" href="<?= url('candidate/theme.css') ?>?v=20261112-profilemenu1">
<style>
.skills-page { --skills-accent:#315ee8; --skills-accent-soft:#edf2ff; --skills-text:#172033; --skills-muted:#667085; --skills-line:#e5eaf2; --skills-surface:#fff; --skills-soft:#f7f9fc; }
/* The global .dashboard__main already offsets the fixed 260px sidebar.
   Keep this page content in that main column; do not apply a second sidebar offset. */
.skills-page .dashboard__main { flex:1 1 auto; min-width:0; width:calc(100% - 260px); max-width:calc(100vw - 260px); margin-left:260px; box-sizing:border-box; overflow-x:hidden; }
.skills-page .dash-content { flex:1 1 auto; min-width:0; width:100%; max-width:none; margin:0; padding:0; box-sizing:border-box; overflow-x:hidden; }
.skills-page .dash-content > .container { width:100%; max-width:1280px; margin:0 auto; padding:1.5rem 2rem 3rem; box-sizing:border-box; }
.skills-page .page-header { padding:1.5rem 0 .75rem; }
.skills-page .page-header__title { font-weight:800; letter-spacing:-.035em; }
.skills-page .skills-hero { position:relative; overflow:hidden; display:flex; align-items:center; justify-content:space-between; gap:1.5rem; padding:1.6rem; margin:0 0 1.25rem; border-radius:18px; color:#fff; background:linear-gradient(120deg,#203b83 0%,#315ee8 58%,#547df0 100%); box-shadow:0 12px 28px rgba(49,94,232,.18); }
.skills-page .skills-hero:after { content:""; position:absolute; width:230px; height:230px; right:-65px; top:-115px; border:1px solid rgba(255,255,255,.18); border-radius:50%; box-shadow:0 0 0 28px rgba(255,255,255,.05),0 0 0 58px rgba(255,255,255,.04); }
.skills-page .skills-hero__content { position:relative; z-index:1; max-width:700px; }
.skills-page .skills-hero h2 { margin:0 0 .45rem; color:#fff; font-size:clamp(1.25rem,2vw,1.7rem); font-weight:800; letter-spacing:-.025em; }
.skills-page .skills-hero p { margin:0; color:rgba(255,255,255,.86); line-height:1.6; }
.skills-page .skills-hero__icon { position:relative; z-index:1; display:grid; place-items:center; flex:0 0 76px; width:76px; height:76px; border:1px solid rgba(255,255,255,.25); border-radius:20px; background:rgba(255,255,255,.13); font-size:2rem; }
.skills-page .skills-overview { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:1rem; margin:0 0 1.4rem; }
.skills-page .skills-stat { display:flex; align-items:center; gap:.9rem; min-width:0; padding:1rem 1.1rem; border:1px solid var(--skills-line); border-radius:14px; background:var(--skills-surface); box-shadow:0 4px 15px rgba(15,23,42,.035); }
.skills-page .skills-stat__icon { display:grid; place-items:center; flex:0 0 44px; width:44px; height:44px; border-radius:12px; color:var(--skills-accent); background:var(--skills-accent-soft); font-size:1.1rem; }
.skills-page .skills-stat__value { display:block; font-size:1.35rem; font-weight:800; line-height:1.2; color:var(--skills-text); }
.skills-page .skills-stat__label { display:block; margin-top:.2rem; color:var(--skills-muted); font-size:.82rem; }
.skills-page .skills-section { margin:0 0 1.25rem; }
.skills-page .skills-section__card { padding:1.35rem; border:1px solid var(--skills-line); border-radius:15px; background:var(--skills-surface); box-shadow:0 5px 18px rgba(15,23,42,.045); }
.skills-page .skills-section__header { display:flex; align-items:flex-start; justify-content:space-between; gap:1rem; margin-bottom:1.1rem; }
.skills-page .skills-section__heading { display:flex; align-items:flex-start; gap:.75rem; min-width:0; }
.skills-page .skills-section__heading-icon { display:grid; place-items:center; flex:0 0 40px; width:40px; height:40px; border-radius:11px; color:var(--skills-accent); background:var(--skills-accent-soft); }
.skills-page .skills-section__header h3 { margin:0 0 .3rem; font-size:1.05rem; font-weight:750; color:var(--skills-text); }
.skills-page .skills-section__header p { margin:0; color:var(--skills-muted); line-height:1.55; font-size:.9rem; }
.skills-page .skills-form__row { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:1rem; margin-bottom:1rem; }
.skills-page .skills-form__field { display:flex; flex-direction:column; gap:.45rem; min-width:0; }
.skills-page .skills-form__field label { font-weight:650; color:var(--skills-text); font-size:.9rem; }
.skills-page .skills-form__field select { width:100%; min-height:46px; padding:.65rem .8rem; border:1px solid #cbd5e1; border-radius:10px; background:var(--skills-surface); color:var(--skills-text); }
.skills-page .skills-form__field select:focus,.skills-page .skills-search:focus { outline:3px solid rgba(49,94,232,.16); border-color:var(--skills-accent); }
.skills-page .skills-form__actions { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:.8rem; }
.skills-page .skills-form__note { color:var(--skills-muted); font-size:.82rem; }
.skills-page .skills-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(230px,1fr)); gap:.8rem; }
.skills-page .skill-card { display:flex; align-items:center; gap:.8rem; min-width:0; padding:.9rem; border:1px solid var(--skills-line); border-radius:12px; background:var(--skills-soft); transition:transform .18s ease,border-color .18s ease,box-shadow .18s ease; }
.skills-page .skill-card:hover { transform:translateY(-2px); border-color:#b9c9fb; box-shadow:0 7px 18px rgba(15,23,42,.06); }
.skills-page .skill-card__body { display:flex; flex:1; flex-direction:column; min-width:0; gap:.22rem; }
.skills-page .skill-card__name { font-weight:700; color:var(--skills-text); overflow-wrap:anywhere; }
.skills-page .skill-card__meta { color:var(--skills-muted); font-size:.82rem; }
.skills-page .skill-card__icon { display:grid; place-items:center; flex:0 0 42px; width:42px; height:42px; border-radius:11px; color:var(--skills-accent); background:var(--skills-accent-soft); font-size:1.05rem; }
.skills-page .skill-card__badge { margin-left:auto; }
.skills-page .catalogue-toolbar { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:.8rem; margin:0 0 1rem; }
.skills-page .skills-search-wrap { position:relative; flex:1 1 260px; max-width:420px; }
.skills-page .skills-search-wrap svg { position:absolute; left:.9rem; top:50%; transform:translateY(-50%); color:var(--skills-muted); }
.skills-page .skills-search { width:100%; min-height:43px; box-sizing:border-box; padding:.65rem .8rem .65rem 2.45rem; border:1px solid var(--skills-line); border-radius:10px; color:var(--skills-text); background:var(--skills-surface); }
.skills-page .catalogue-count { color:var(--skills-muted); font-size:.84rem; }
.skills-page .catalogue-group { margin-top:1.2rem; }
.skills-page .catalogue-group:first-of-type { margin-top:0; }
.skills-page .catalogue-group__title { display:flex; align-items:center; gap:.55rem; margin:0 0 .75rem; color:var(--skills-text); font-size:.92rem; font-weight:750; }
.skills-page .catalogue-group__title i { color:var(--skills-accent); }
.skills-page .empty-state { display:flex; align-items:center; gap:.85rem; padding:1rem; border:1px dashed var(--skills-line); border-radius:12px; background:var(--skills-soft); }
.skills-page .empty-state__icon { display:grid; place-items:center; width:42px; height:42px; border-radius:12px; color:var(--skills-accent); background:var(--skills-accent-soft); }
.skills-page .empty-state__text { margin:0; color:var(--skills-muted); }
.skills-page .notification { margin:0 0 1rem; }
.skills-page .sidebar__link { display:flex; align-items:center; gap:.75rem; }
.skills-page svg { display:inline-block; width:1.15em; height:1.15em; flex:0 0 auto; vertical-align:-.16em; }
.skills-page .sidebar__link > svg { width:1.15rem; height:1.15rem; flex:0 0 1.15rem; }
.skills-page .skills-hero__icon svg { width:2rem; height:2rem; }
.skills-page .skills-stat__icon svg, .skills-page .skills-section__heading-icon svg, .skills-page .skill-card__icon svg, .skills-page .empty-state__icon svg { width:1.1rem; height:1.1rem; }
.skills-page .sidebar__link > i.fas, .skills-page .sidebar__link > i.far, .skills-page .sidebar__link > i.fab { display:inline-flex; align-items:center; justify-content:center; width:1.15rem; min-width:1.15rem; flex:0 0 1.15rem; font-size:1rem; line-height:1; font-family:"Font Awesome 5 Free"; font-weight:900; opacity:1; }
.skills-page .sidebar__link.active > i { opacity:1; }
.skills-page .sidebar__link:hover > i { transform:translateY(-1px); }
.skills-page .skills-stat__icon > i, .skills-page .skills-section__heading-icon > i, .skills-page .skill-card__icon > i, .skills-page .empty-state__icon > i { display:inline-block; font-family:"Font Awesome 5 Free"; font-weight:900; line-height:1; }
@media(max-width:900px) { .skills-page .dashboard__main { width:100%; max-width:100vw; margin-left:0; } .skills-page .dash-content { width:100%; margin:0; } .skills-page .dash-content > .container { padding:1rem 1rem 2rem; } }
@media(max-width:680px) { .skills-page .skills-overview { grid-template-columns:1fr; gap:.65rem; } .skills-page .skills-hero { padding:1.2rem; } .skills-page .skills-hero__icon { flex-basis:58px; width:58px; height:58px; font-size:1.5rem; } .skills-page .skills-form__row { grid-template-columns:1fr; } .skills-page .skills-section__card { padding:1rem; } .skills-page .skills-section__header { align-items:flex-start; } }
@media(prefers-reduced-motion:reduce) { .skills-page .skill-card { transition:none; } .skills-page .skill-card:hover { transform:none; } }
body.dark-mode.skills-page,html[data-theme="dark"] body.skills-page,body[data-theme="dark"].skills-page,body.assessment-dark.skills-page { --skills-text:#e8eef8; --skills-muted:#aab8cc; --skills-line:#2c3c53; --skills-surface:#111c2e; --skills-soft:#17263b; --skills-accent-soft:#1d3155; color:var(--skills-text); }
body.dark-mode.skills-page .skills-section__card,html[data-theme="dark"] body.skills-page .skills-section__card,body[data-theme="dark"].skills-page .skills-section__card,body.assessment-dark.skills-page .skills-section__card { background:var(--skills-surface); border-color:var(--skills-line); color:var(--skills-text); }
body.dark-mode.skills-page .skills-section__header h3,body.dark-mode.skills-page .skill-card__name,body.dark-mode.skills-page .skills-stat__value,body.dark-mode.skills-page .skills-form__field label,body.dark-mode.skills-page .catalogue-group__title,html[data-theme="dark"] body.skills-page .skills-section__header h3,html[data-theme="dark"] body.skills-page .skill-card__name,html[data-theme="dark"] body.skills-page .skills-stat__value,html[data-theme="dark"] body.skills-page .skills-form__field label,html[data-theme="dark"] body.skills-page .catalogue-group__title { color:var(--skills-text); }
body.dark-mode.skills-page .skill-card,body.dark-mode.skills-page .skills-stat,body.dark-mode.skills-page .empty-state,html[data-theme="dark"] body.skills-page .skill-card,html[data-theme="dark"] body.skills-page .skills-stat,html[data-theme="dark"] body.skills-page .empty-state { background:var(--skills-soft); border-color:var(--skills-line); }
body.dark-mode.skills-page .skills-form__field select,body.dark-mode.skills-page .skills-search,html[data-theme="dark"] body.skills-page .skills-form__field select,html[data-theme="dark"] body.skills-page .skills-search { background:#0d1727; color:var(--skills-text); border-color:#40536d; }
body.dark-mode.skills-page .skills-stat__value,html[data-theme="dark"] body.skills-page .skills-stat__value { color:var(--skills-text); }
</style>
</head>
<body class="dashboard-page skills-page">
<div class="dashboard">
<?php require __DIR__ . '/sidebar.php'; ?>
<div class="sidebar-overlay" id="sidebarOverlay"></div>
<main class="dashboard__main">
<?php $pageTitle = $pageTitle ?? 'Skills Development'; require __DIR__ . '/navbar.php'; ?>
<div class="dash-content">
  <header class="page-header"><div class="container"><h1 class="page-header__title">Skills Development</h1><p class="page-header__subtitle">View your skills, track development, and add self-reported skills where permitted.</p></div></header>
  <div class="container">
    <section class="skills-hero" aria-label="Skills development introduction">
      <div class="skills-hero__content">
        <h2>Build skills that move your career forward</h2>
        <p>Keep your capabilities organised, highlight verified strengths, and discover new skills to develop for your next opportunity.</p>
      </div>
      <div class="skills-hero__icon" aria-hidden="true"><?= $iconSvg('award') ?></div>
    </section>

    <section class="skills-overview" aria-label="Skills overview">
      <div class="skills-stat"><div class="skills-stat__icon"><?= $iconSvg('layer-group') ?></div><div><span class="skills-stat__value"><?= (int)$selfReportedCount ?></span><span class="skills-stat__label">Skills in your profile</span></div></div>
      <div class="skills-stat"><div class="skills-stat__icon"><?= $iconSvg('shield-alt') ?></div><div><span class="skills-stat__value"><?= (int)$verifiedCount ?></span><span class="skills-stat__label">Verified skills</span></div></div>
      <div class="skills-stat"><div class="skills-stat__icon"><?= $iconSvg('book-open') ?></div><div><span class="skills-stat__value"><?= (int)$catalogueSkillCount ?></span><span class="skills-stat__label">Skills to explore</span></div></div>
    </section>

    <?php if ($error !== ''): ?><div class="notification notification--error"><div class="notification__icon"><?= $iconSvg('exclamation-circle') ?></div><div class="notification__content"><div class="notification__title">Error</div><div class="notification__message"><?= e($error) ?></div></div></div><?php endif; ?>
    <?php if ($success !== ''): ?><div class="notification notification--success"><div class="notification__icon"><?= $iconSvg('check-circle') ?></div><div class="notification__content"><div class="notification__title">Success</div><div class="notification__message"><?= e($success) ?></div></div></div><?php endif; ?>

    <section class="skills-section">
      <div class="skills-section__card">
        <div class="skills-section__header"><div class="skills-section__heading"><span class="skills-section__heading-icon"><?= $iconSvg('plus-circle') ?></span><div><h3>Add a self-reported skill</h3><p>Add skills you have developed or want to learn. Self-reported skills are not automatically verified.</p></div></div></div>
        <form method="post" class="skills-form">
          <?= csrf_field() ?><input type="hidden" name="action" value="add_skill">
          <div class="skills-form__row">
            <div class="skills-form__field"><label for="skill">Skill</label><select id="skill" name="skill_id" required><option value="">-- Choose a skill --</option>
              <?php foreach ($catalogue as $category => $items): ?><optgroup label="<?= e(ucfirst((string)$category)) ?>"><?php foreach ($items as $item): ?><option value="<?= (int)$item['id'] ?>"><?= e($item['name']) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?>
            </select></div>
            <div class="skills-form__field"><label for="proficiency">Proficiency level</label><select id="proficiency" name="proficiency" required><option value="">-- Select --</option><option value="beginner">Beginner</option><option value="intermediate">Intermediate</option><option value="advanced">Advanced</option></select></div>
          </div>
          <div class="skills-form__actions"><button type="submit" class="btn btn--primary"><?= $iconSvg('plus') ?> Add skill</button><span class="skills-form__note"><?= $iconSvg('info-circle') ?> You can update your skills as you gain experience.</span></div>
        </form>
      </div>
    </section>

    <section class="skills-section">
      <div class="skills-section__card">
        <div class="skills-section__header"><div class="skills-section__heading"><span class="skills-section__heading-icon"><?= $iconSvg('user-check') ?></span><div><h3>My skills</h3><p>Your verified and self-reported skills.</p></div></div><span class="badge badge--success"><?= $verifiedCount ?> verified</span></div>
        <?php if (!$selfReported): ?><p class="empty-state__text">You haven't added any skills yet.</p><?php else: ?>
          <div class="skills-grid"><?php foreach ($selfReported as $row): $skill = Skill::find((int)$row['skill_id']); $isVerified = (string)($row['verification_status'] ?? '') === 'verified'; ?>
            <article class="skill-card" data-skill-search="<?= e(strtolower((string)($skill['name'] ?? ''))) ?>"><div class="skill-card__icon"><?= $iconSvg($isVerified ? 'check-circle' : $skillIconFor($skill['name'] ?? '', $skill['category'] ?? '')) ?></div><div class="skill-card__body"><span class="skill-card__name"><?= e($skill['name'] ?? 'Unknown skill') ?></span><span class="skill-card__meta"><?= e(ucfirst((string)($row['proficiency'] ?? 'intermediate'))) ?></span></div><div class="skill-card__badge"><span class="badge badge--<?= $isVerified ? 'success' : 'secondary' ?>"><?= $isVerified ? 'Verified' : 'Self-reported' ?></span></div></article>
          <?php endforeach; ?></div>
        <?php endif; ?>
      </div>
    </section>

    <section class="skills-section">
      <div class="skills-section__card"><div class="skills-section__header"><div class="skills-section__heading"><span class="skills-section__heading-icon"><?= $iconSvg('bullseye') ?></span><div><h3>Skills targeted by programmes</h3><p>Skills gained through completed programmes are tracked alongside your learning achievements.</p></div></div></div><div class="empty-state"><span class="empty-state__icon"><?= $iconSvg('certificate') ?></span><p class="empty-state__text">Skills gained from completed courses are listed in the Certifications section.</p></div></div>
    </section>

    <section class="skills-section">
      <div class="skills-section__card">
        <div class="skills-section__header">
          <div class="skills-section__heading"><span class="skills-section__heading-icon"><?= $iconSvg('compass') ?></span><div><h3>Explore the skills catalogue</h3><p>Browse available technical and professional skills, then add the ones that reflect your experience or learning goals.</p></div></div>
        </div>
        <div class="catalogue-toolbar">
          <div class="skills-search-wrap"><?= $iconSvg('search') ?><input type="search" class="skills-search" id="skillsCatalogueSearch" placeholder="Search skills..." aria-label="Search skills catalogue"></div>
          <span class="catalogue-count" id="skillsCatalogueCount"><?= (int)$catalogueSkillCount ?> skills available</span>
        </div>
        <?php foreach ($catalogue as $group => $items): ?>
          <?php if (!empty($items)): ?>
            <div class="catalogue-group" data-catalogue-group>
              <h4 class="catalogue-group__title"><?= $iconSvg($skillIconFor('', $group)) ?><?= e(ucwords(str_replace(['_', '-'], ' ', (string)$group))) ?></h4>
              <div class="skills-grid">
                <?php foreach ($items as $item): ?>
                  <article class="skill-card catalogue-skill" data-skill-search="<?= e(strtolower((string)$item['name'])) ?>">
                    <div class="skill-card__icon"><?= $iconSvg($skillIconFor($item['name'] ?? '', $group)) ?></div>
                    <div class="skill-card__body"><span class="skill-card__name"><?= e($item['name']) ?></span><span class="skill-card__meta"><?= e(ucwords(str_replace(['_', '-'], ' ', (string)$group))) ?></span></div>
                  </article>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endif; ?>
        <?php endforeach; ?>
        <div class="empty-state" id="skillsCatalogueEmpty" hidden><span class="empty-state__icon"><?= $iconSvg('search') ?></span><p class="empty-state__text">No skills match your search. Try another keyword.</p></div>
      </div>
    </section>
  </div>
</div>
</main>
</div>
<script>
(function () {
  const search = document.getElementById('skillsCatalogueSearch');
  if (!search) return;
  const cards = Array.from(document.querySelectorAll('.catalogue-skill'));
  const groups = Array.from(document.querySelectorAll('[data-catalogue-group]'));
  const count = document.getElementById('skillsCatalogueCount');
  const empty = document.getElementById('skillsCatalogueEmpty');
  search.addEventListener('input', function () {
    const query = this.value.trim().toLowerCase();
    let visible = 0;
    cards.forEach(card => {
      const match = !query || (card.dataset.skillSearch || '').includes(query);
      card.hidden = !match;
      if (match) visible++;
    });
    groups.forEach(group => {
      group.hidden = !group.querySelector('.catalogue-skill:not([hidden])');
    });
    if (count) count.textContent = visible + (visible === 1 ? ' skill found' : ' skills found');
    if (empty) empty.hidden = visible !== 0;
  });
})();
</script>
<script src="<?= url('js/script.js') ?>"></script>
<script src="<?= url('js/learning.js') ?>"></script>
<script src="<?= url('candidate/theme.js') ?>?v=20261112-profilemenu1" defer></script>
</body>
</html>
