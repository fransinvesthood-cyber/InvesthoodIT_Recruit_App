<?php
/**
 * ================================================
 * INVESTHOOD IT - Candidate Talent Pool
 * ================================================
 */

require_once __DIR__ . '/../includes/bootstrap.php';

require_role('candidate');

$userId = (int) current_user_id();
$user = current_user();
$profile = CandidateProfile::ensureForUser($userId);
$fullName = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
$email = $user['email'] ?? '';
$phone = $user['phone'] ?? '';
$flashes = render_flashes();

$talentPoolRecord = TalentPool::findByCandidate($userId);
$isActiveMember = TalentPool::isActive($userId);
$isRegistered = $talentPoolRecord !== null;
$preferences = $isRegistered ? TalentPool::getPreferencesForCandidate($userId) : [];
$consentState = Consent::findForUser($userId, CONSENT_TALENT_POOL);

$qualifications = Qualification::forUser($userId);
$highestQual = $qualifications[0]['name'] ?? '';
$institution = $qualifications[0]['institution'] ?? '';
$gradYear = $qualifications[0]['year_completed'] ?? '';

$provinces = ALLOWED_PROVINCES;
$programmeInterests = PROGRAMME_TYPE_LABELS;
$employmentTypes = [
    'full-time' => 'Full-time',
    'part-time' => 'Part-time',
    'internship' => 'Internship',
    'graduate_programme' => 'Graduate Programme',
    'contract' => 'Contract',
];
$areasOfInterest = [
    'software_development' => 'Software Development',
    'information_technology' => 'Information Technology',
    'data_analytics' => 'Data Analytics',
    'cybersecurity' => 'Cybersecurity',
    'business_analysis' => 'Business Analysis',
    'project_management' => 'Project Management',
    'other' => 'Other',
];

$selectedLocation = $preferences['preferred_location'] ?? '';
if (is_array($selectedLocation)) {
    $selectedLocation = $selectedLocation[0] ?? '';
}
$selectedEmploymentType = $preferences['employment_type'] ?? '';
if (is_array($selectedEmploymentType)) {
    $selectedEmploymentType = $selectedEmploymentType[0] ?? '';
}
$savedCareerInterests = $preferences['career_interests'] ?? ($profile['career_interests'] ?? '');
if (is_array($savedCareerInterests)) {
    $savedCareerInterests = $savedCareerInterests[0] ?? '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="Manage your Investhood IT Talent Pool membership and preferences.">
  <title>Talent Pool | Investhood IT</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous">
  <link rel="stylesheet" href="<?= url('css/styles.css') ?>">
  <link rel="stylesheet" href="<?= url('css/settings.css') ?>">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <script>window.APP_URL = <?= json_encode(APP_URL) ?>;</script>
  <link rel="stylesheet" href="<?= url('candidate/theme.css') ?>?v=20261112-profilemenu1">
  <link rel="stylesheet" href="<?= url('candidate/talent_pool.css') ?>?v=20261202">
</head>
<body class="dashboard-page talent-pool-page">
  <div class="dashboard">
    <aside class="sidebar" id="sidebar">
      <div class="sidebar__header">
        <a href="<?= url('index.php') ?>" class="logo">
          <span class="logo__icon"><i class="fas fa-code"></i></span>
          <span class="logo__text">Investhood <span class="logo__accent">IT</span></span>
        </a>
        <button class="sidebar__close" id="sidebarClose" aria-label="Close sidebar"><i class="fas fa-times"></i></button>
      </div>
      <nav class="sidebar__nav">
        <div class="sidebar__section-label">Main</div>
        <ul class="sidebar__menu">
          <li><a href="<?= url('candidate/dashboard.php') ?>" class="sidebar__link"><i class="fas fa-th-large"></i> Dashboard</a></li>
          <li><a href="<?= url('candidate/opportunities.php') ?>" class="sidebar__link"><i class="fas fa-briefcase"></i> Opportunities</a></li>
          <li><a href="<?= url('candidate/applications.php') ?>" class="sidebar__link"><i class="fas fa-file-alt"></i> Applications</a></li>
          <li><a href="<?= url('candidate/talent_pool.php') ?>" class="sidebar__link active"><i class="fas fa-users"></i> Talent Pool</a></li>
          <li><a href="<?= url('candidate/profile.php') ?>" class="sidebar__link"><i class="fas fa-user"></i> Profile</a></li>
          <li><a href="<?= url('candidate/programmes.php') ?>" class="sidebar__link"><i class="fas fa-graduation-cap"></i> Programmes</a></li>
        </ul>
        <div class="sidebar__section-label">Quick Actions</div>
        <ul class="sidebar__menu">
          <?php if (!$isActiveMember): ?>
          <li><a href="#talent-join" class="sidebar__link"><i class="fas fa-bolt"></i> Join Talent Pool</a></li>
          <?php endif; ?>
          <?php if ($isRegistered): ?>
          <li><a href="#talent-preferences" class="sidebar__link"><i class="fas fa-check-circle"></i> Update Preferences</a></li>
          <?php endif; ?>
        </ul>
      </nav>
      <div class="sidebar__footer">
        <div class="sidebar__user">
          <div class="sidebar__user-avatar"><img src="<?= url('candidate/avatar.php') ?>" alt="Profile"></div>
          <div class="sidebar__user-info">
            <span class="sidebar__user-name"><?= e($user['fullname'] ?? ($fullName ?: 'Candidate')) ?></span>
            <span class="sidebar__user-role"><?= e($user['role_name'] ?? 'Candidate') ?></span>
          </div>
        </div>
        <a href="<?= url('auth/logout.php') ?>" class="sidebar__logout"><i class="fas fa-sign-out-alt"></i> Sign Out</a>
      </div>
    </aside>

    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <main class="dashboard__main">
      <header class="dash-header">
        <div class="dash-header__left">
          <button type="button" class="dash-header__toggle" id="sidebarToggle" aria-label="Show or hide menu" aria-controls="sidebar" aria-expanded="false"><i class="fas fa-bars"></i></button>
        </div>
        <div class="dash-header__right">
          <button class="dash-header__icon-btn" id="themeToggle" aria-label="Toggle dark mode"><i class="fas fa-moon"></i></button>
          <div class="dash-header__user profile-menu" data-profile-menu>
            <button type="button" class="dash-header__avatar-trigger" data-profile-menu-toggle aria-haspopup="true" aria-expanded="false" aria-label="Open profile menu">
              <img src="<?= url('candidate/avatar.php') ?>" alt="Profile" class="dash-header__avatar">
              <span class="profile-menu__chevron" aria-hidden="true"><i class="fas fa-chevron-down"></i></span>
            </button>
            <div class="profile-menu__panel" data-profile-menu-panel aria-hidden="true">
              <a href="<?= url('candidate/profile.php') ?>" class="profile-menu__item"><i class="fas fa-user"></i><span>Profile</span></a>
              <a href="<?= url('candidate/settings.php') ?>" class="profile-menu__item"><i class="fas fa-cog"></i><span>Settings</span></a>
              <div class="profile-menu__divider"></div>
              <a href="<?= url('auth/logout.php') ?>" class="profile-menu__item profile-menu__item--logout"><i class="fas fa-sign-out-alt"></i><span>Logout</span></a>
            </div>
          </div>
        </div>
      </header>

      <div class="dash-content" id="dashContent">
        <div class="settings-hero">
          <div class="settings-hero__inner">
            <div class="settings-hero__text">
              <h1 class="settings-hero__title">Talent Pool</h1>
              <p class="settings-hero__subtitle"><?= $isActiveMember
                  ? 'Your profile is in the InvesthoodIT Talent Pool and can be considered for opportunities that match your goals.'
                  : 'Connect your skills and ambitions with future career opportunities through the InvesthoodIT Talent Pool.' ?></p>
            </div>
            <div class="settings-hero__actions">
              <a href="#talent-status" class="btn btn--outline"><i class="fas fa-id-card"></i> Membership Status</a>
              <a href="<?= $isActiveMember ? '#talent-preferences' : '#talent-join' ?>" class="btn btn--primary">
                <i class="fas <?= $isActiveMember ? 'fa-sliders-h' : 'fa-user-plus' ?>"></i>
                <?= $isActiveMember ? 'Update Preferences' : 'Join Talent Pool' ?>
              </a>
            </div>
          </div>
        </div>

        <?= $flashes ?>

        <section class="dash-section" id="talent-status">
          <?php if ($isActiveMember): ?>
          <div class="tp-card tp-status-panel tp-status-panel--active">
            <div class="tp-status-panel__icon"><i class="fas fa-check"></i></div>
            <div class="tp-status-panel__body">
              <div class="tp-status-panel__heading">
                <div>
                  <span class="tp-card-kicker">Membership status</span>
                  <h2>You're in the talent pool</h2>
                </div>
                <span class="tp-status-badge tp-status-active"><i class="fas fa-circle"></i> Active member</span>
              </div>
              <p>Your profile is available for consideration by authorised recruitment personnel.</p>
              <div class="tp-status-panel__meta">
                <span><i class="far fa-calendar-check"></i> Joined <?= e(!empty($talentPoolRecord['joined_at']) ? format_date($talentPoolRecord['joined_at'], 'd M Y') : '—') ?></span>
                <span><i class="fas fa-shield-alt"></i> Consent <?= ($consentState['status'] ?? '') === 'granted' ? 'granted' : 'pending' ?></span>
                <?php if (!empty($consentState['granted_at'])): ?>
                <span><i class="far fa-clock"></i> <?= e(format_date($consentState['granted_at'], 'd M Y H:i')) ?></span>
                <?php endif; ?>
              </div>
            </div>
            <button type="button" class="btn btn--outline btn--sm tp-status-panel__action" onclick="confirmWithdraw()"><i class="fas fa-user-times"></i> Withdraw</button>
          </div>
          <?php elseif ($isRegistered): ?>
          <div class="tp-card tp-status-panel tp-status-panel--inactive">
            <div class="tp-status-panel__icon"><i class="fas fa-pause"></i></div>
            <div class="tp-status-panel__body">
              <span class="tp-card-kicker">Membership status</span>
              <h2>Your registration is paused</h2>
            <?php $registrationStatus = $talentPoolRecord['status'] ?? 'inactive'; ?>
              <span class="tp-status-badge tp-status-<?= e($registrationStatus) ?>"><i class="fas fa-circle"></i> <?= e(ucfirst($registrationStatus)) ?></span>
              <p>Your registration is inactive. Re-join below to provide fresh consent and become visible for matching opportunities again.</p>
            </div>
          </div>
          <?php endif; ?>
        </section>

        <?php if (!$isActiveMember): ?>
        <section class="dash-section" id="talent-join">
          <div class="tp-card tp-form-card">
            <div class="tp-card__header">
              <div class="tp-card__heading-icon"><i class="fas fa-user-plus"></i></div>
              <div>
                <span class="tp-card-kicker"><?= $isRegistered ? 'Welcome back' : 'Get started' ?></span>
                <h2><?= $isRegistered ? 'Re-join the talent pool' : 'Build your opportunity profile' ?></h2>
                <p>Tell us what you’re looking for. You can update your preferences whenever you need.</p>
              </div>
            </div>
            <form method="post" action="<?= url('candidate/talent_pool_action.php') ?>" class="form tp-form tp-form--join" id="talentPoolForm">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="join">

              <div class="tp-form-section">
                <span>01</span>
                <div><h3>Your profile</h3><p>These details help recruiters understand your background.</p></div>
              </div>
              <div class="tp-pref-group tp-pref-group--third">
                <label for="fullName">Full Name</label>
                <input id="fullName" type="text" class="form-input" value="<?= e($fullName) ?>" readonly>
              </div>
              <div class="tp-pref-group tp-pref-group--third">
                <label for="email">Email Address</label>
                <input id="email" type="email" class="form-input" value="<?= e($email) ?>" readonly>
              </div>
              <div class="tp-pref-group tp-pref-group--third">
                <label for="phone">Contact Number</label>
                <input id="phone" type="tel" class="form-input" value="<?= e($phone) ?>" readonly>
              </div>
              <div class="tp-pref-group tp-pref-group--wide tp-profile-note">
                <span class="tp-profile-note__icon"><i class="fas fa-graduation-cap"></i></span>
                <div>
                <label>Profile Qualifications</label>
                <p><?= e($highestQual ?: 'No qualification added') ?><?= $institution ? ' — ' . e($institution) : '' ?><?= $gradYear ? ' (' . e((string) $gradYear) . ')' : '' ?></p>
                <a href="<?= url('candidate/profile.php') ?>">Manage qualifications, experience, and skills <i class="fas fa-arrow-right"></i></a>
                </div>
              </div>

              <div class="tp-form-section">
                <span>02</span>
                <div><h3>Your goals</h3><p>Add a little more about the work and opportunities that interest you.</p></div>
              </div>
              <div class="tp-pref-group">
                <label for="professionalTitle">Professional Title</label>
                <input id="professionalTitle" type="text" class="form-input" name="professional_title" value="<?= e($profile['professional_title'] ?? '') ?>" placeholder="e.g. Software Developer">
              </div>
              <div class="tp-pref-group tp-pref-group--wide">
                <label for="professionalSummary">Professional Summary</label>
                <textarea id="professionalSummary" class="form-input" name="professional_summary" rows="3" placeholder="A brief summary of your professional background..."><?= e($profile['professional_summary'] ?? '') ?></textarea>
              </div>
              <div class="tp-pref-group tp-pref-group--wide">
                <label for="joinCareerInterests">Career Interests</label>
                <textarea id="joinCareerInterests" class="form-input" name="career_interests" rows="2" placeholder="e.g. Back-end development, cloud computing, data analysis"><?= e($profile['career_interests'] ?? '') ?></textarea>
              </div>
              <div class="tp-pref-group tp-pref-group--wide">
                <label>Programme Interests</label>
                <div class="tp-checkbox-list">
                  <?php foreach ($programmeInterests as $slug => $label): ?>
                  <label class="tp-checkbox-item"><input type="checkbox" name="programme_interests[]" value="<?= e($slug) ?>"> <span><?= e($label) ?></span></label>
                  <?php endforeach; ?>
                </div>
              </div>
              <div class="tp-pref-group tp-pref-group--wide">
                <label>Areas of Interest</label>
                <div class="tp-checkbox-list">
                  <?php foreach ($areasOfInterest as $slug => $label): ?>
                  <label class="tp-checkbox-item"><input type="checkbox" name="areas_of_interest[]" value="<?= e($slug) ?>"> <span><?= e($label) ?></span></label>
                  <?php endforeach; ?>
                </div>
              </div>
              <div class="tp-form-section">
                <span>03</span>
                <div><h3>Where you want to go</h3><p>Choose the location and employment type that suit you best.</p></div>
              </div>
              <div class="tp-pref-group">
                <label for="joinLocation">Preferred Location</label>
                <select id="joinLocation" class="form-input form-input--select" name="preferred_location">
                  <option value="">Select a province</option>
                  <?php foreach ($provinces as $province): ?>
                  <option value="<?= e($province) ?>"><?= e(ucwords(str_replace('-', ' ', $province))) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="tp-pref-group">
                <label for="joinEmploymentType">Preferred Employment Type</label>
                <select id="joinEmploymentType" class="form-input form-input--select" name="employment_type">
                  <option value="">Select employment type</option>
                  <?php foreach ($employmentTypes as $slug => $label): ?>
                  <option value="<?= e($slug) ?>"><?= e($label) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="tp-consent-box tp-pref-group--wide">
                <span class="tp-consent-box__icon"><i class="fas fa-shield-alt"></i></span>
                <label>
                  <input type="checkbox" name="consent" value="1" required>
                  <span><strong>I consent to InvesthoodIT storing and processing my profile information for future recruitment and programme opportunities.</strong>
                  <small>Your information may be reviewed by authorised recruitment personnel. You may withdraw your consent at any time.</small></span>
                </label>
              </div>
              <div class="tp-btn-group tp-pref-group--wide">
                <button type="submit" class="btn btn--primary"><i class="fas fa-user-plus"></i> Join Talent Pool</button>
                <a href="<?= url('candidate/dashboard.php') ?>" class="btn btn--outline">Maybe later</a>
              </div>
            </form>
          </div>
        </section>
        <?php endif; ?>

        <?php if ($isRegistered): ?>
        <section class="dash-section" id="talent-preferences">
          <div class="tp-card tp-form-card">
            <div class="tp-card__header">
              <div class="tp-card__heading-icon tp-card__heading-icon--cyan"><i class="fas fa-sliders-h"></i></div>
              <div>
                <span class="tp-card-kicker">Keep it current</span>
                <h2>Fine-tune your preferences</h2>
                <p>Update your interests to help us find opportunities that fit.</p>
              </div>
            </div>
            <form method="post" action="<?= url('candidate/talent_pool_action.php') ?>" class="form tp-form tp-form--preferences">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="update_preferences">

              <div class="tp-pref-group tp-pref-group--wide">
                <label>Programme Interests</label>
                <div class="tp-checkbox-list">
                  <?php foreach ($programmeInterests as $slug => $label): ?>
                  <label class="tp-checkbox-item">
                    <input type="checkbox" name="programme_interests[]" value="<?= e($slug) ?>" <?= in_array($slug, $preferences['programme_interest'] ?? [], true) ? 'checked' : '' ?>>
                    <span><?= e($label) ?></span>
                  </label>
                  <?php endforeach; ?>
                </div>
              </div>
              <div class="tp-pref-group tp-pref-group--wide">
                <label>Areas of Interest</label>
                <div class="tp-checkbox-list">
                  <?php foreach ($areasOfInterest as $slug => $label): ?>
                  <label class="tp-checkbox-item">
                    <input type="checkbox" name="areas_of_interest[]" value="<?= e($slug) ?>" <?= in_array($slug, $preferences['areas_of_interest'] ?? [], true) ? 'checked' : '' ?>>
                    <span><?= e($label) ?></span>
                  </label>
                  <?php endforeach; ?>
                </div>
              </div>
              <div class="tp-pref-group">
                <label for="preferredLocation">Preferred Location</label>
                <select id="preferredLocation" class="form-input form-input--select" name="preferred_location">
                  <option value="">Select a province</option>
                  <?php foreach ($provinces as $province): ?>
                  <option value="<?= e($province) ?>" <?= $selectedLocation === $province ? 'selected' : '' ?>><?= e(ucwords(str_replace('-', ' ', $province))) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="tp-pref-group">
                <label for="preferredEmploymentType">Preferred Employment Type</label>
                <select id="preferredEmploymentType" class="form-input form-input--select" name="employment_type">
                  <option value="">Select employment type</option>
                  <?php foreach ($employmentTypes as $slug => $label): ?>
                  <option value="<?= e($slug) ?>" <?= $selectedEmploymentType === $slug ? 'selected' : '' ?>><?= e($label) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="tp-pref-group">
                <label for="savedCareerInterests">Career Interests</label>
                <textarea id="savedCareerInterests" class="form-input" name="career_interests" rows="2"><?= e($savedCareerInterests) ?></textarea>
              </div>
              <div class="tp-consent-box tp-consent-box--status tp-pref-group--wide">
                <span class="tp-consent-box__icon"><i class="fas fa-lock"></i></span>
                <div>
                  <strong>Consent status</strong>
                  <p><span class="tag tag-<?= ($consentState['status'] ?? '') === 'granted' ? 'green' : 'amber' ?>"><?= e(ucfirst($consentState['status'] ?? 'never')) ?></span>
                  <?= !empty($consentState['granted_at']) ? 'Granted on ' . e(format_date($consentState['granted_at'], 'd M Y H:i')) : '' ?></p>
                </div>
              </div>
              <div class="tp-btn-group tp-pref-group--wide">
                <button type="submit" class="btn btn--primary"><i class="fas fa-save"></i> Save Preferences</button>
              </div>
            </form>
          </div>
        </section>
        <?php endif; ?>
      </div>
    </main>
  </div>

  <?php if ($isActiveMember): ?>
  <div class="modal-overlay" id="withdrawModal" role="dialog" aria-modal="true" aria-hidden="true">
    <div class="modal">
      <div class="modal__icon modal__icon--warning"><i class="fas fa-user-times"></i></div>
      <h2>Withdraw from Talent Pool?</h2>
      <p>Your profile will no longer appear in active talent pool searches, but your account and application history will be preserved.</p>
      <div class="tp-btn-group">
        <button type="button" class="btn btn--ghost" id="withdrawCancel"><i class="fas fa-times"></i> Cancel</button>
        <form method="post" action="<?= url('candidate/talent_pool_action.php') ?>" style="margin:0;">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="withdraw">
          <button type="submit" class="btn btn--primary"><i class="fas fa-user-times"></i> Withdraw</button>
        </form>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <script>
    function confirmWithdraw() {
      var modal = document.getElementById('withdrawModal');
      if (modal) {
        modal.classList.add('active');
        modal.setAttribute('aria-hidden', 'false');
      }
    }

    var withdrawCancel = document.getElementById('withdrawCancel');
    var withdrawModal = document.getElementById('withdrawModal');
    if (withdrawCancel && withdrawModal) {
      withdrawCancel.addEventListener('click', function() {
        withdrawModal.classList.remove('active');
        withdrawModal.setAttribute('aria-hidden', 'true');
      });
      withdrawModal.addEventListener('click', function(event) {
        if (event.target === withdrawModal) {
          withdrawModal.classList.remove('active');
          withdrawModal.setAttribute('aria-hidden', 'true');
        }
      });
    }
  </script>
  <script src="<?= url('candidate/theme.js') ?>?v=20261112-profilemenu1" defer></script>
</body>
</html>
