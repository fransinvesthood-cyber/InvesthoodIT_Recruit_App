<?php
/**
 * ================================================
 * INVESTHOOD IT - Candidate Application Start
 * ================================================
 * Displays a simple application introduction page
 * after a Draft application has been created.
 */

require_once __DIR__ . '/../includes/bootstrap.php';

require_role('candidate');

$candidateId   = (int) current_user_id();
$user          = current_user();
$applicationId = (int) ($_GET['id'] ?? 0);

// Fetch the application with ownership verification
$application = CandidateApplicationsController::show($candidateId, $applicationId);

if (!$application) {
    set_flash('error', 'Application not found.', 'The requested application does not exist.');
    redirect('candidate/applications.php');
}

// Only Draft status should be shown here for now
if ($application['status'] !== 'draft') {
    redirect('candidate/application_detail.php?id=' . (int) $application['id']);
}

$opportunityId = (int) $application['opportunity_id'];

// Get opportunity context (title, programme, cohort) via relationship
$opportunity = CandidateOpportunitiesController::getOpportunityDetail($opportunityId);
if (!$opportunity) {
    set_flash('error', 'Opportunity not found', 'The related opportunity could not be found.');
    redirect('candidate/applications.php');
}

$flashes = render_flashes();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="Start Your Application - Investhood IT">
  <title>Start Your Application | Investhood IT</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous">
  <link rel="stylesheet" href="<?= url('css/styles.css') ?>">
  <link rel="stylesheet" href="<?= url('css/settings.css') ?>">
  <link rel="stylesheet" href="<?= url('css/applications.css') ?>">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <script>window.APP_URL = <?= json_encode(APP_URL) ?>;</script>
  <link rel="stylesheet" href="<?= url('candidate/theme.css') ?>?v=20261112-profilemenu1">
</head>
<body class="dashboard-page application-start-page">

  <div class="dashboard">

    <!-- ===== SIDEBAR ===== -->
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- ===== MAIN ===== -->
    <main class="dashboard__main">
      <?php require __DIR__ . '/navbar.php'; ?>

      <div class="dash-content">

        <!-- ===== FLASH MESSAGES ===== -->
        <?= $flashes ?>

        <!-- ===== APPLICATION START HERO ===== -->
        <section class="settings-hero">
          <div class="settings-hero__inner">
            <div class="settings-hero__text">
              <span class="settings-hero__badge"><i class="fas fa-file-alt"></i> Application</span>
              <h1 class="settings-hero__title">Start Your Application</h1>
              <p class="settings-hero__subtitle">Begin your application for this opportunity.</p>
            </div>
            <div class="settings-hero__actions">
              <span class="settings-hero__badge"><?= e(Application::label($application['status'])) ?></span>
            </div>
          </div>
        </section>

        <!-- ===== APPLICATION START CARD ===== -->
        <section class="app-start">
          <div class="app-start__card">

            <div class="app-start__header">
              <div class="app-start__status">
                <span class="badge badge--muted"><?= e(Application::label($application['status'])) ?></span>
              </div>
              <h2 class="app-start__title"><?= e($opportunity['title']) ?></h2>
            </div>

            <div class="app-start__info-grid">
              <div class="app-start__info">
                <span class="app-start__label">Opportunity</span>
                <span class="app-start__value"><?= e($opportunity['title']) ?></span>
              </div>
              <div class="app-start__info">
                <span class="app-start__label">Programme</span>
                <span class="app-start__value"><?= e($opportunity['programme_name']) ?></span>
              </div>
              <div class="app-start__info">
                <span class="app-start__label">Cohort</span>
                <span class="app-start__value"><?= e($opportunity['cohort_name'] ?? '—') ?></span>
              </div>
              <div class="app-start__info">
                <span class="app-start__label">Application Status</span>
                <span class="app-start__value">Draft</span>
              </div>
              <div class="app-start__info">
                <span class="app-start__label">Application Closing Date</span>
                <span class="app-start__value">
                  <?= !empty($opportunity['application_close_date'])
                      ? e(format_date($opportunity['application_close_date'], 'd M Y'))
                      : 'No fixed date' ?>
                </span>
              </div>
              <?php if (!empty($application['application_reference'])): ?>
              <div class="app-start__info">
                <span class="app-start__label">Application Reference</span>
                <span class="app-start__value"><?= e($application['application_reference']) ?></span>
              </div>
              <?php endif; ?>
            </div>

            <p class="app-start__message">
              <i class="fas fa-info-circle"></i>
              You can save your application and return to complete it later.
            </p>

            <div class="app-start__actions">
              <a href="<?= url('candidate/application_form.php?id=' . (int) $application['id']) ?>" class="btn btn--primary">
                <i class="fas fa-arrow-right"></i> Continue Application
              </a>
              <a href="<?= url('candidate/opportunity_detail.php?id=' . (int) $opportunityId) ?>" class="btn btn--outline">
                <i class="fas fa-briefcase"></i> Back to Opportunity
              </a>
            </div>

          </div>
        </section>

      </div>
    </main>

  </div>

  <!-- ===== SCRIPTS ===== -->
  <script src="<?= url('js/applications.js') ?>"></script>

  <script src="<?= url('candidate/theme.js') ?>?v=20261112-profilemenu1" defer></script>
</body>
</html>