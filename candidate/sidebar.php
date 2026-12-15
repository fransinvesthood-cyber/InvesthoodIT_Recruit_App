<?php
/** Single reusable candidate sidebar. Requires bootstrap helpers (e(), url()). */
$cpCurrent = isset($currentPage) ? (string)$currentPage : pathinfo($_SERVER['SCRIPT_NAME'] ?? '', PATHINFO_FILENAME);
$cpUser = isset($user) && is_array($user) ? $user : (function_exists('current_user') ? (current_user() ?: []) : []);
$cpItems = [
 ['dashboard','dashboard.php','grid','Dashboard'], ['opportunities','opportunities.php','briefcase','Opportunities'],
 ['applications','applications.php','file','Applications'], ['learning','learning.php','book','My Learning'],
 ['skills','skills.php','star','Skills'], ['assessment_practice','assessment_practice.php','gamepad','Assessment Practice'],
 ['interviews','interviews.php','calendar','Interviews'], ['interview_preparation','interview_preparation.php','message','Interview Preparation'],
 ['offers','offers.php','mail','Offers'], ['deliverables','deliverables.php','tasks','Deliverables'],
 ['certifications','certifications.php','award','Certifications'], ['career_development','career_development.php','chart','Career Development'],
 ['appeals','appeals.php','scale','My Appeals'], ['profile','profile.php','user','My Profile'], ['settings','settings.php','settings','Settings'],
];
$cpSvg = [
 'grid'=>'<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
 'briefcase'=>'<rect x="3" y="7" width="18" height="14" rx="2"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M3 12h18M10 12v2h4v-2"/>',
 'file'=>'<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h8"/>',
 'book'=>'<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>',
 'star'=>'<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2L3 9.6l6.2-.9z"/>',
 'gamepad'=>'<path d="M6 11h4m-2-2v4m8-1h.01M18 10h.01M7 7h10a4 4 0 0 1 3.9 3.2l1 5A3 3 0 0 1 17 18l-3-3H10l-3 3a3 3 0 0 1-4.9-2.8l1-5A4 4 0 0 1 7 7z"/>',
 'calendar'=>'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18"/>',
 'message'=>'<path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.4 8.4 0 0 1 3.8-.9h.5a8.5 8.5 0 0 1 8 8z"/>',
 'mail'=>'<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
 'tasks'=>'<path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01"/>',
 'award'=>'<circle cx="12" cy="8" r="6"/><path d="m8.2 13-1 8 4.8-2.5 4.8 2.5-1-8"/>',
 'chart'=>'<path d="M3 3v18h18M18 17V9M13 17V5M8 17v-3"/>',
 'scale'=>'<path d="m16 16 3-8 3 8a5 5 0 0 1-6 0ZM2 16l3-8 3 8a5 5 0 0 1-6 0ZM12 3v18M8 21h8M5 8h14"/>',
 'user'=>'<circle cx="12" cy="8" r="4"/><path d="M5 21a7 7 0 0 1 14 0"/>',
 'settings'=>'<circle cx="12" cy="12" r="3"/><path d="m19.4 15 .1.1 1.4 1.1-1.4 2.4-1.7-.6a8 8 0 0 1-1.7 1l-.3 1.8h-2.8l-.3-1.8a8 8 0 0 1-1.7-1l-1.7.6-1.4-2.4 1.4-1.1a8 8 0 0 1 0-2l-1.4-1.1 1.4-2.4 1.7.6a8 8 0 0 1 1.7-1l.3-1.8h2.8l.3 1.8a8 8 0 0 1 1.7 1l1.7-.6 1.4 2.4-1.4 1.1a8 8 0 0 1 0 2z"/>',
];
?>
<aside class="sidebar" id="sidebar">
 <div class="sidebar__header"><a href="<?= e(url('candidate/dashboard.php')) ?>" class="logo"><span class="logo__icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M8 5 3 12l5 7M16 5l5 7-5 7M14 3l-4 18"/></svg></span><span class="logo__text">Investhood <span class="logo__accent">IT</span></span></a><button type="button" class="sidebar__close" id="sidebarClose" aria-label="Close sidebar"><svg viewBox="0 0 24 24"><path d="m18 6-12 12M6 6l12 12"/></svg></button></div>
 <nav class="sidebar__nav" aria-label="Candidate navigation"><div class="sidebar__section-label">Candidate Portal</div><ul class="sidebar__menu">
 <?php foreach ($cpItems as [$key,$file,$icon,$label]): $active = ($cpCurrent === $key) || ($key === 'applications' && str_starts_with($cpCurrent, 'application_')) || ($key === 'interviews' && $cpCurrent === 'interview_preparation'); ?>
 <li><a href="<?= e(url('candidate/'.$file)) ?>" class="sidebar__link<?= $active ? ' active' : '' ?>"<?= $active ? ' aria-current="page"' : '' ?>><svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true"><?= $cpSvg[$icon] ?></svg><span><?= e($label) ?></span></a></li>
 <?php endforeach; ?>
 </ul></nav>
 <div class="sidebar__footer"><div class="sidebar__user"><div class="sidebar__user-avatar"><img src="<?= e(url('candidate/avatar.php')) ?>" alt="Profile"></div><div class="sidebar__user-info"><span class="sidebar__user-name"><?= e($cpUser['fullname'] ?? $cpUser['name'] ?? 'Candidate') ?></span><span class="sidebar__user-role">Candidate</span></div></div><a href="<?= e(url('auth/logout.php')) ?>" class="sidebar__logout"><svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M10 17l5-5-5-5M15 12H3M12 3h7a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-7"/></svg> Sign Out</a></div>
</aside>
