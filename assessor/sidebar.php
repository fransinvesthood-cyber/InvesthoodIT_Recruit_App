<?php 
$currentPage = $currentPage ?? '';
if (!isset($user) || !is_array($user)) $user = current_user();
$name = trim((string)($user['full_name'] ?? $user['fullname'] ?? trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''))));
if ($name === '') $name = 'Assessor';
?>
<aside class="sidebar" id="portalSidebar">
    <div class="sidebar__header">
        <a href="<?=url('index.php')?>" class="logo">
            <span class="logo__icon"><i class="fas fa-code"></i></span>
            <span class="logo__text">Investhood <span class="logo__accent">IT</span></span>
        </a>
        <button class="sidebar__close" id="portalSidebarClose" type="button"><i class="fas fa-times"></i></button>
    </div>
    
    <nav class="sidebar__nav">
        <div class="sidebar__section-label">Assessor</div>
        
        <div class="sidebar__section-label">Main</div>
        <ul class="sidebar__menu">
            <li>
                <a class="sidebar__link <?= in_array($currentPage,['dashboard'],true)?'active':'' ?>" href="<?= url('assessor/dashboard.php') ?>">
                    <i class="fas fa-table-cells-large"></i> Dashboard
                </a>
            </li>
            <!-- Personal scheduling (per-assessor sessions from earlier module) -->
            <li>
                <a class="sidebar__link <?= in_array($currentPage,['scheduling'],true)?'active':'' ?>" href="<?= url('assessor/scheduling.php') ?>">
                    <i class="fas fa-calendar-check"></i> My Scheduling
                </a>
            </li>
            <!-- Team-wide scheduling, allocation & availability -->
            <li>
                <a class="sidebar__link <?= in_array($currentPage,['scheduling_team'],true)?'active':'' ?>" href="<?= url('assessor/capacity_management.php') ?>">
                    <i class="fas fa-calendar-plus"></i> Scheduling &amp; Workload
                </a>
            </li>
            <!-- Capacity planning analytics (this module) -->
            <li>
                <a class="sidebar__link <?= in_array($currentPage,['capacity_planner'],true)?'active':'' ?>" href="<?= url('assessor/capacity_planner.php') ?>">
                    <i class="fas fa-gauge-high"></i> Capacity Planner
                </a>
            </li>
            <!-- Workload analytics (pre-existing page) -->
            <li>
                <a class="sidebar__link <?= in_array($currentPage,['workload'],true)?'active':'' ?>" href="<?= url('assessor/workload.php') ?>">
                    <i class="fas fa-chart-simple"></i> Workload Monitor
                </a>
            </li>
            <!-- Assessor performance & quality analytics -->
            <li>
                <a class="sidebar__link <?= in_array($currentPage,['analytics','analytics_assessor'],true)?'active':'' ?>"
                   href="<?= url('assessor/analytics.php') ?>">
                    <i class="fas fa-chart-line"></i> Team Performance
                </a>
            </li>
        </ul>

        <div class="sidebar__section-label">Assessments</div>
        <ul class="sidebar__menu">
            <li>
                <a class="sidebar__link <?= in_array($currentPage,['assessments','review_assessment','finalize_assessment'],true)?'active':'' ?>" href="<?= url('assessor/assessments.php') ?>">
                    <i class="fas fa-list-check"></i> Assessment Queue
                </a>
            </li>
            <li>
                <a class="sidebar__link <?= in_array($currentPage,['progress'],true)?'active':'' ?>" href="<?= url('assessor/progress.php') ?>">
                  <i class="fas fa-bars-progress"></i> Progress Tracker
                </a>
            </li>
            <li>
                <a class="sidebar__link <?= in_array($currentPage,['scoring'],true)?'active':'' ?>" href="<?= url('assessor/scoring_queue.php') ?>">
                    <i class="fas fa-star-half-stroke"></i> Scoring &amp; Evaluation
                </a>
            </li>
            <!-- Assessment Session Management & Resource Coordination -->
            <li>
                <a class="sidebar__link <?= in_array($currentPage,['sessions','session_edit','session_view'],true)?'active':'' ?>"
                   href="<?= url('assessor/sessions.php') ?>">
                    <i class="fas fa-calendar-days"></i> Assessment Sessions
                </a>
            </li>
            <!-- Rubric & Scoring Criteria Management -->
            <li>
                <a class="sidebar__link <?= in_array($currentPage,['rubrics','rubric_edit'],true)?'active':'' ?>"
                   href="<?= url('assessor/rubrics.php') ?>">
                    <i class="fas fa-table-list"></i> Rubric Library
                </a>
            </li>
            <li>
                <a class="sidebar__link <?= in_array($currentPage,['rubric_score'],true)?'active':'' ?>"
                   href="<?= url('assessor/rubric_score.php') ?>">
                    <i class="fas fa-star-half-stroke"></i> Rubric Scoring
                </a>
            </li>
            <li>
                <a class="sidebar__link <?= in_array($currentPage,['documents'],true)?'active':'' ?>" href="<?= url('assessor/documents.php') ?>">
                    <i class="fas fa-file-shield"></i> Document Verification
                </a>
            </li>
            <li>
                <a class="sidebar__link <?= in_array($currentPage,['evidence','evidence_review','evidence_download'],true)?'active':'' ?>" href="<?= url('assessor/evidence.php') ?>">
                    <i class="fas fa-fingerprint"></i> Evidence &amp; Verification
                </a>
            </li>
            <li>
                <a class="sidebar__link <?= in_array($currentPage,['eligibility'],true)?'active':'' ?>" href="<?= url('assessor/eligibility.php') ?>">
                    <i class="fas fa-clipboard-user"></i> Eligibility Checks
                </a>
            </li>
            <li>
                <a class="sidebar__link <?= in_array($currentPage,['moderation'],true)?'active':'' ?>" href="<?= url('assessor/moderation.php') ?>">
                    <i class="fas fa-scale-balanced"></i> Moderation Status
                </a>
            </li>
            <!-- Appeals & Reassessment Management -->
            <li>
                <a class="sidebar__link <?= in_array($currentPage,['appeals','appeal_review'],true)?'active':'' ?>" href="<?= url('assessor/appeals.php') ?>">
                    <i class="fas fa-gavel"></i> Appeals
                </a>
            </li>
            <!-- Assessment Integrity & Irregularity Monitoring -->
            <li>
                <a class="sidebar__link <?= in_array($currentPage,['integrity','integrity_report','integrity_review'],true)?'active':'' ?>"
                   href="<?= url('assessor/integrity.php') ?>">
                    <i class="fas fa-shield-halved"></i> Integrity &amp; Irregularities
                </a>
            </li>
        </ul>

        <div class="sidebar__section-label">Reporting</div>
        <ul class="sidebar__menu">
            <li>
                <a class="sidebar__link <?= in_array($currentPage,['reports'],true)?'active':'' ?>" href="<?= url('assessor/reports.php') ?>">
                    <i class="fas fa-chart-column"></i> Reports
                </a>
            </li>
            <li>
                <a class="sidebar__link <?= in_array($currentPage,['activity_log'],true)?'active':'' ?>" href="<?= url('assessor/activity_log.php') ?>">
                    <i class="fas fa-clock-rotate-left"></i> Activity Log
                </a>
            </li>
        </ul>
    </nav>

    <div class="sidebar__footer">
        <div class="sidebar__user">
            <div class="sidebar__user-avatar">
                <img src="https://ui-avatars.com/api/?name=<?=urlencode($name)?>&background=1a56db&color=fff&size=80" alt="">
            </div>
            <div class="sidebar__user-info">
                <span class="sidebar__user-name"><?=e($name)?></span>
                <span class="sidebar__user-role">Assessor</span>
            </div>
        </div>
        <a href="<?=url('auth/logout.php')?>" class="sidebar__logout">
            <i class="fas fa-sign-out-alt"></i> Sign Out
        </a>
    </div>
</aside>

<div class="sidebar-overlay" id="portalSidebarOverlay"></div>