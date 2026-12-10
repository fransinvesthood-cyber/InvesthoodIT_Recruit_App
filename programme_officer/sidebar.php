<?php
$currentPage = $currentPage ?? '';
if (!isset($user) || !is_array($user)) {
    $user = current_user();
}
$name = trim((string) (
    $user['full_name']
    ?? $user['fullname']
    ?? trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''))
));
if ($name === '') {
    $name = 'Programme Officer';
}
?>
<aside class="sidebar" id="uxSidebar">
    <div class="sidebar__header">
        <a href="<?= url('index.php') ?>" class="logo">
            <span class="logo__icon"><i class="fas fa-code"></i></span>
            <span class="logo__text">Investhood <span class="logo__accent">IT</span></span>
        </a>
        <button class="sidebar__close" id="portalSidebarClose" type="button" aria-label="Close navigation">
            <i class="fas fa-times"></i>
        </button>
    </div>
    <nav class="sidebar__nav" aria-label="Programme Officer navigation">
        <div class="sidebar__section-label">Programme Officer</div>
        <div class="sidebar__section-label">Main</div>
        <ul class="sidebar__menu">
            <li><a class="sidebar__link <?= in_array($currentPage, ['dashboard'], true) ? 'active' : '' ?>" href="<?= url('programme_officer/dashboard.php') ?>"><i class="fas fa-grid-2"></i> Dashboard</a></li>
        </ul>
        <div class="sidebar__section-label">Programme Management</div>
        <ul class="sidebar__menu">
            <li><a class="sidebar__link <?= in_array($currentPage, ['activity_schedule'], true) ? 'active' : '' ?>" href="<?= url('programme_officer/activity_schedule.php') ?>"><i class="fas fa-calendar-check"></i> Activity Schedule</a></li>
            <li><a class="sidebar__link <?= in_array($currentPage, ['attendance'], true) ? 'active' : '' ?>" href="<?= url('programme_officer/attendance.php') ?>"><i class="fas fa-user-check"></i> Attendance</a></li>
            <li><a class="sidebar__link <?= in_array($currentPage, ['candidates', 'candidate_view', 'update_candidate_status'], true) ? 'active' : '' ?>" href="<?= url('programme_officer/candidates.php') ?>"><i class="fas fa-users"></i> Candidates</a></li>
            <li><a class="sidebar__link <?= in_array($currentPage, ['cohorts', 'cohort_view'], true) ? 'active' : '' ?>" href="<?= url('programme_officer/cohorts.php') ?>"><i class="fas fa-layer-group"></i> Cohorts</a></li>
            <li><a class="sidebar__link <?= in_array($currentPage, ['deliverables'], true) ? 'active' : '' ?>" href="<?= url('programme_officer/deliverables.php') ?>"><i class="fas fa-list-check"></i> Deliverables &amp; Milestones</a></li>
            <li><a class="sidebar__link <?= in_array($currentPage, ['documentation'], true) ? 'active' : '' ?>" href="<?= url('programme_officer/documentation.php') ?>"><i class="fas fa-folder-open"></i> Documentation &amp; Compliance</a></li>
            <li><a class="sidebar__link <?= in_array($currentPage, ['issues'], true) ? 'active' : '' ?>" href="<?= url('programme_officer/issues.php') ?>"><i class="fas fa-triangle-exclamation"></i> Issues &amp; Incidents</a></li>
            <li><a class="sidebar__link <?= in_array($currentPage, ['programmes'], true) ? 'active' : '' ?>" href="<?= url('programme_officer/programmes.php') ?>"><i class="fas fa-diagram-project"></i> My Programmes</a></li>
            <li><a class="sidebar__link <?= in_array($currentPage, ['risks', 'risk_view'], true) ? 'active' : '' ?>" href="<?= url('programme_officer/risks.php') ?>"><i class="fas fa-shield-halved"></i> Programme Risks</a></li>
            <li><a class="sidebar__link <?= in_array($currentPage, ['progression', 'progression_milestone_create'], true) ? 'active' : '' ?>" href="<?= url('programme_officer/progression.php') ?>"><i class="fas fa-route"></i> Progression</a></li>
            <li><a class="sidebar__link <?= in_array($currentPage, ['quality'], true) ? 'active' : '' ?>" href="<?= url('programme_officer/quality.php') ?>"><i class="fas fa-clipboard-check"></i> Quality Assurance</a></li>
            <li><a class="sidebar__link <?= $currentPage === 'quality_standards' ? 'active' : '' ?>" href="<?= url('programme_officer/quality_standards.php') ?>"><i class="fas fa-ruler-combined"></i> Quality Standards</a></li>
            <li><a class="sidebar__link <?= $currentPage === 'quality_actions' ? 'active' : '' ?>" href="<?= url('programme_officer/quality_actions.php') ?>"><i class="fas fa-screwdriver-wrench"></i> Quality Actions</a></li>
        </ul>
        <div class="sidebar__section-label">Insights</div>
        <ul class="sidebar__menu">
            <li><a class="sidebar__link <?= in_array($currentPage, ['reports'], true) ? 'active' : '' ?>" href="<?= url('programme_officer/reports.php') ?>"><i class="fas fa-chart-column"></i> Reports</a></li>
            <li><a class="sidebar__link <?= in_array($currentPage, ['activity_log'], true) ? 'active' : '' ?>" href="<?= url('programme_officer/activity_log.php') ?>"><i class="fas fa-clock-rotate-left"></i> Activity Log</a></li>
            <li><a class="sidebar__link <?= in_array($currentPage, ['notifications'], true) ? 'active' : '' ?>" href="<?= url('programme_officer/notifications.php') ?>"><i class="fas fa-bell"></i> Notifications</a></li>
        </ul>
        <div class="sidebar__section-label">Programme Communication</div>
        <ul class="sidebar__menu">
            <li><a class="sidebar__link <?= $currentPage === 'stakeholder_communications' ? 'active' : '' ?>" href="<?= url('programme_officer/stakeholder_communications.php') ?>"><i class="fas fa-handshake"></i> Stakeholders &amp; Actions</a></li>
            <li><a class="sidebar__link <?= ($currentPage ?? '') === 'announcements' ? 'active' : '' ?>" href="<?= url('communications/announcements.php') ?>"><i class="fas fa-bullhorn"></i> Announcements</a></li>
        </ul>
    </nav>
    <div class="sidebar__footer">
        <div class="sidebar__user">
            <div class="sidebar__user-avatar">
                <img src="https://ui-avatars.com/api/?name=<?= urlencode($name) ?>&amp;background=1a56db&amp;color=fff&amp;size=80" alt="">
            </div>
            <div class="sidebar__user-info">
                <span class="sidebar__user-name"><?= e($name) ?></span>
                <span class="sidebar__user-role">Programme Officer</span>
            </div>
        </div>
        <a href="<?= url('auth/logout.php') ?>" class="sidebar__logout"><i class="fas fa-sign-out-alt"></i> Sign Out</a>
    </div>
</aside>
<div class="sidebar-overlay" id="portalSidebarOverlay"></div>
