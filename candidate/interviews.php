<?php
/**
 * ================================================
 * INVESTHOOD IT - Candidate Interview Management
 * ================================================
 * Lists every interview belonging to the logged-in candidate
 * (reached via applications.candidate_id). Provides upcoming and
 * previous views, a dynamic "Join Interview" button driven by the
 * real meeting link, and full interview details via secure modals.
 *
 * No candidate can see another candidate's interviews: every record
 * is filtered through the authenticated user's applications.
 */

require_once __DIR__ . '/../includes/bootstrap.php';

require_role('candidate');

$candidateId = (int) current_user_id();
$user        = current_user();

// Real interview data from the database (Candidate -> Application -> Interview)
$interviewStats = Interview::candidateStatusCounts($candidateId);

// Upcoming = active statuses whose scheduled end time hasn't passed
$upcoming = Interview::candidateUpcoming($candidateId, 100);

// Previous = everything else (completed, cancelled, no-show, rescheduled,
// or active interviews whose slot has already passed)
$all        = Interview::forCandidate($candidateId);
$upcomingIds = array_column($upcoming, 'id', 'id');
$previous   = [];
foreach ($all as $iv) {
    if (isset($upcomingIds[(int) $iv['id']])) {
        continue;
    }
    $previous[] = $iv;
}

$flashes = render_flashes();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="My Interviews - Investhood IT">
  <title>My Interviews | Investhood IT</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous">
  <link rel="stylesheet" href="<?= url('css/styles.css') ?>">
  <link rel="stylesheet" href="<?= url('css/settings.css') ?>">
  <link rel="stylesheet" href="<?= url('css/applications.css') ?>">
  <link rel="stylesheet" href="<?= url('css/candidate_interview_preparation.css') ?>?v=20261204">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <script>window.APP_URL = <?= json_encode(APP_URL) ?>;</script>
  <link rel="stylesheet" href="<?= url('candidate/theme.css') ?>?v=20261112-profilemenu1">
</head>
<body class="dashboard-page applications-page interviews-page">
  <?php $currentPage = 'interviews'; $pageTitle = 'Interviews'; ?>
<div class="dashboard">
<?php require __DIR__ . '/sidebar.php'; ?>
<div class="sidebar-overlay" id="sidebarOverlay"></div>
    <!-- ===== MAIN ===== -->
    <main class="dashboard__main">
      <?php require __DIR__ . '/navbar.php'; ?>
      <div class="interviews-search-strip"><label class="sr-only" for="interviewSearch">Search interviews</label><input type="search" id="interviewSearch" class="dash-header__search-input" placeholder="Search interviews..." aria-label="Search interviews"></div>
      <div class="dash-content">
        <!-- ===== PAGE HERO ===== -->
        <section class="settings-hero">
          <div class="settings-hero__inner">
            <div class="settings-hero__text">
              <h1 class="settings-hero__title">Interview Management</h1>
              <p class="settings-hero__subtitle">View your upcoming and previous interviews, join online interviews, and review interview details.</p>
            </div>
          </div>
        </section>
        <?= $flashes ?>
        <!-- ===== STATS ===== -->
        <section class="app-stats">
          <div class="app-stats__grid">
            <div class="stat-card"><span class="stat-card__number" data-count="<?= (int) ($interviewStats['total'] ?? 0) ?>"><?= (int) ($interviewStats['total'] ?? 0) ?></span><span class="stat-card__label">Total Interviews</span></div>
            <div class="stat-card"><span class="stat-card__number" data-count="<?= (int) ($interviewStats['upcoming'] ?? 0) ?>"><?= (int) ($interviewStats['upcoming'] ?? 0) ?></span><span class="stat-card__label">Upcoming Interviews</span></div>
            <div class="stat-card"><span class="stat-card__number" data-count="<?= (int) ($interviewStats['completed'] ?? 0) ?>"><?= (int) ($interviewStats['completed'] ?? 0) ?></span><span class="stat-card__label">Completed Interviews</span></div>
            <div class="stat-card"><span class="stat-card__number" data-count="<?= (int) ($interviewStats['cancelled'] ?? 0) ?>"><?= (int) ($interviewStats['cancelled'] ?? 0) ?></span><span class="stat-card__label">Cancelled Interviews</span></div>
          </div>
        </section>
        <!-- ===== UPCOMING INTERVIEWS ===== -->
        <section class="app-section" id="interviews-upcoming">
          <h2 class="section__title" style="font-size:1.25rem;">Upcoming Interviews</h2>
          <?php if (empty($upcoming)): ?>
            <div class="empty-state">
              <div class="empty-state__icon"><i class="fas fa-calendar-times"></i></div>
              <h3>No upcoming interviews</h3>
              <p>You don't have any upcoming interviews at the moment.</p>
            </div>
          <?php else: ?>
            <div class="interview-grid">
              <?php foreach ($upcoming as $iv): ?>
                <div class="interview-prep-card-wrap">
                  <?= candidate_interview_card($iv, true) ?>
                  <a class="prep-workspace-link" href="<?= e(url('candidate/interview_preparation.php?id=' . (int) $iv['id'])) ?>"><i class="fas fa-clipboard-check"></i> Prepare for interview</a>
                </div>
                <?= candidate_interview_modal($iv) ?>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </section>
        <!-- ===== PREVIOUS INTERVIEWS ===== -->
        <section class="app-section" id="interviews-previous">
          <h2 class="section__title" style="font-size:1.25rem;">Previous Interviews</h2>
          <?php if (empty($previous)): ?>
            <div class="empty-state">
              <div class="empty-state__icon"><i class="fas fa-history"></i></div>
              <h3>No previous interviews</h3>
              <p>Your interview history will appear here once interviews are completed, cancelled, or no-shows.</p>
            </div>
          <?php else: ?>
            <div class="interview-grid">
              <?php foreach ($previous as $iv): ?>
                <div class="interview-prep-card-wrap">
                  <?= candidate_interview_card($iv, false) ?>
                  <a class="prep-workspace-link" href="<?= e(url('candidate/interview_preparation.php?id=' . (int) $iv['id'])) ?>"><i class="fas fa-clipboard-check"></i> View preparation</a>
                </div>
                <?= candidate_interview_modal($iv) ?>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </section>
      </div>
    </main>
  </div>
  <script src="<?= url('js/candidate_interviews.js') ?>"></script>
  <script src="<?= url('candidate/theme.js') ?>?v=20261112-profilemenu1" defer></script>
</body>
</html>