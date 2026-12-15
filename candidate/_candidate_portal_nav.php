<?php
/** Canonical candidate portal navigation. Included inside each candidate sidebar nav. */
$portalCurrent = basename((string)($_SERVER['PHP_SELF'] ?? ''));
$portalItems = [
 ['label'=>'Dashboard','href'=>'candidate/dashboard.php','files'=>['dashboard.php'],'icon'=>'<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>'],
 ['label'=>'Opportunities','href'=>'candidate/opportunities.php','files'=>['opportunities.php','opportunity_detail.php'],'icon'=>'<rect x="3" y="7" width="18" height="14" rx="2"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M3 12h18M10 12v2h4v-2"/>'],
 ['label'=>'Applications','href'=>'candidate/applications.php','files'=>['applications.php','application_detail.php','application_form.php','application_review.php','application_start.php','application_submit.php','application_confirmation.php'],'icon'=>'<path d="M6 2h8l4 4v16H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2z"/><path d="M14 2v5h5M8 12h8M8 16h8"/>'],
 ['label'=>'Application Tracker','href'=>'candidate/application_tracker.php','files'=>['application_tracker.php'],'icon'=>'<circle cx="12" cy="12" r="9"/><path d="M12 7v5l4 2"/>'],
 ['label'=>'My Learning','href'=>'candidate/learning.php','files'=>['learning.php','course.php'],'icon'=>'<path d="m2 9 10-5 10 5-10 5L2 9z"/><path d="M6 11v5c3 3 9 3 12 0v-5M22 9v6"/>'],
 ['label'=>'Skills','href'=>'candidate/skills.php','files'=>['skills.php'],'icon'=>'<path d="m12 2 3 6 7 .9-5 4.8 1.2 7L12 17.4 5.8 21l1.2-7-5-4.8L9 8l3-6z"/>'],
 ['label'=>'Assessment Practice','href'=>'candidate/assessment_practice.php','files'=>['assessment_practice.php'],'icon'=>'<path d="M6 9h12a4 4 0 0 1 3.8 5l-1 4a2 2 0 0 1-3.3 1l-3-2.5h-5l-3 2.5a2 2 0 0 1-3.3-1l-1-4A4 4 0 0 1 6 9z"/><path d="M8 11v5M5.5 13.5h5M16 12h.01M19 15h.01"/>'],
 ['label'=>'Interviews','href'=>'candidate/interviews.php','files'=>['interviews.php'],'icon'=>'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18m4 5 2 2 5-5"/>'],
 ['label'=>'Interview Preparation','href'=>'candidate/interview_preparation.php','files'=>['interview_preparation.php'],'icon'=>'<path d="M4 4h16v12H7l-3 3V4z"/><path d="M8 8h8M8 12h5"/>'],
 ['label'=>'Offers','href'=>'candidate/offers.php','files'=>['offers.php','offer_detail.php'],'icon'=>'<path d="M3 7h18v13H3zM3 7l9 7 9-7M8 4h8"/>'],
 ['label'=>'Notifications','href'=>'candidate/notifications.php','files'=>['notifications.php'],'icon'=>'<path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>'],
 ['label'=>'Deliverables','href'=>'candidate/deliverables.php','files'=>['deliverables.php'],'icon'=>'<path d="M4 4h16v16H4zM8 8h8M8 12h8M8 16h5"/>'],
 ['label'=>'Certifications','href'=>'candidate/certifications.php','files'=>['certifications.php'],'icon'=>'<circle cx="12" cy="8" r="5"/><path d="m8 12-1 9 5-3 5 3-1-9"/>'],
 ['label'=>'Career Development','href'=>'candidate/career_development.php','files'=>['career_development.php'],'icon'=>'<path d="M3 17 9 11l4 4 8-9M15 6h6v6"/>'],
 ['label'=>'Placements','href'=>'candidate/dashboard.php#dashboard-placements','files'=>['placement_detail.php'],'icon'=>'<path d="M3 21h18M5 21V7l7-4 7 4v14M9 10h1m4 0h1m-6 4h1m4 0h1m-5 7v-4h4v4"/>'],
 ['label'=>'My Appeals','href'=>'candidate/appeals.php','files'=>['appeals.php','appeal_view.php'],'icon'=>'<path d="M12 3v18M5 7h14M7 7l-3 6h6L7 7zm10 0-3 6h6l-3-6zM8 21h8"/>'],
 ['label'=>'My Profile','href'=>'candidate/profile.php','files'=>['profile.php'],'icon'=>'<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>'],
 ['label'=>'Settings','href'=>'candidate/settings.php','files'=>['settings.php'],'icon'=>'<circle cx="12" cy="12" r="3"/><path d="m19.4 15 .1.1 1.4 1.1-1.4 2.4-1.7-.6a8 8 0 0 1-1.7 1l-.3 1.8h-2.8l-.3-1.8a8 8 0 0 1-1.7-1l-1.7.6-1.4-2.4 1.4-1.1a8 8 0 0 1 0-2l-1.4-1.1 1.4-2.4 1.7.6a8 8 0 0 1 1.7-1l.3-1.8h2.8l.3 1.8a8 8 0 0 1 1.7 1l1.7-.6 1.4 2.4-1.4 1.1a8 8 0 0 1 0 2z"/>'],
];
echo '<div class="sidebar__section-label portal-nav-label">Portal navigation</div><ul class="sidebar__menu portal-nav-menu">';
foreach ($portalItems as $item) {
    $active = in_array($portalCurrent, $item['files'], true);
    $href = url($item['href']);
    echo '<li><a href="' . e($href) . '" class="sidebar__link portal-nav-link' . ($active ? ' active' : '') . '"' . ($active ? ' aria-current="page"' : '') . '><svg class="portal-nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . $item['icon'] . '</svg><span>' . e($item['label']) . '</span></a></li>';
}
echo '</ul>';
