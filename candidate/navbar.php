<?php
/** Shared candidate top navigation. Expects bootstrap helpers and optional $pageTitle. */
$cpNavbarTitle = isset($pageTitle) && trim((string)$pageTitle) !== '' ? (string)$pageTitle : 'Candidate Portal';
$cpNavbarUser = isset($user) && is_array($user) ? $user : (function_exists('current_user') ? (current_user() ?: []) : []);
?>
<header class="dash-header candidate-navbar assessment-topbar" role="banner">
  <div class="dash-header__left">
    <button type="button" class="dash-header__toggle" id="sidebarToggle" aria-label="Hide menu" aria-controls="sidebar" aria-expanded="true">
      <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
    </button>
    <h1 class="dash-header__title"><?= e($cpNavbarTitle) ?></h1>
  </div>
  <div class="dash-header__right">
    <button type="button" class="dash-header__icon-btn" id="themeToggle" aria-label="Switch to dark mode" title="Switch to dark mode" aria-pressed="false">
      <svg class="nav-icon theme-icon-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20.5 15.5A8.5 8.5 0 0 1 8.5 3.5 8.5 8.5 0 1 0 20.5 15.5z"/></svg>
      <svg class="nav-icon theme-icon-sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M4.93 4.93l1.42 1.42m11.3 11.3 1.42 1.42M2 12h2m16 0h2M4.93 19.07l1.42-1.42m11.3-11.3 1.42-1.42"/></svg>
    </button>
    <div class="dash-header__user profile-menu" data-profile-menu>
      <button type="button" class="dash-header__avatar-trigger" data-profile-menu-toggle aria-haspopup="true" aria-expanded="false" aria-label="Open profile menu">
        <img src="<?= e(url('candidate/avatar.php')) ?>" alt="" class="dash-header__avatar">
        <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
      </button>
      <div class="profile-menu__panel" data-profile-menu-panel aria-hidden="true">
        <a href="<?= e(url('candidate/profile.php')) ?>" class="profile-menu__item">My Profile</a>
        <a href="<?= e(url('candidate/settings.php')) ?>" class="profile-menu__item">Settings</a>
        <div class="profile-menu__divider"></div>
        <a href="<?= e(url('auth/logout.php')) ?>" class="profile-menu__item profile-menu__item--logout">Sign out</a>
      </div>
    </div>
  </div>
</header>
