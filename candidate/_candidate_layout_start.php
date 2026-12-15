<?php
/** Candidate portal shell for candidate pages that previously used the assessor layout. */
$layoutUser = $user ?? current_user();
$layoutPage = (string)($currentPage ?? '');
$layoutTitle = (string)($pageTitle ?? 'Candidate Portal');
$navItems = [
    ['key'=>'dashboard','href'=>'candidate/dashboard.php','icon'=>'fa-th-large','label'=>'Dashboard'],
    ['key'=>'opportunities','href'=>'candidate/opportunities.php','icon'=>'fa-briefcase','label'=>'Opportunities'],
    ['key'=>'applications','href'=>'candidate/applications.php','icon'=>'fa-file-alt','label'=>'Applications'],
    ['key'=>'learning','href'=>'candidate/learning.php','icon'=>'fa-graduation-cap','label'=>'My Learning'],
    ['key'=>'skills','href'=>'candidate/skills.php','icon'=>'fa-star','label'=>'Skills'],
    ['key'=>'assessment_practice','href'=>'candidate/assessment_practice.php','icon'=>'fa-gamepad','label'=>'Assessment Practice'],
    ['key'=>'interviews','href'=>'candidate/interviews.php','icon'=>'fa-calendar-check','label'=>'Interviews'],
    ['key'=>'appeals','href'=>'candidate/appeals.php','icon'=>'fa-scale-balanced','label'=>'My Appeals'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($layoutTitle) ?> | Investhood IT</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous">
  <link rel="stylesheet" href="<?= url('css/styles.css') ?>">
  <link rel="stylesheet" href="<?= url('candidate/theme.css') ?>?v=20261208-candidate-shell1">
  <style>
    body.candidate-appeals-page{font-family:Inter, sans-serif}
    .candidate-appeals-page .dashboard__main{min-width:0}
    .candidate-appeals-page .dash-content{padding:24px;max-width:1500px;margin:0 auto;width:100%}
    .candidate-appeals-page .dash-header{display:flex;align-items:center;justify-content:space-between;gap:16px;min-height:68px;padding:12px 24px}
    .candidate-appeals-page .dash-header__left,.candidate-appeals-page .dash-header__right{display:flex;align-items:center;gap:14px}
    .candidate-appeals-page .dash-header__toggle,.candidate-appeals-page .dash-header__icon-btn{border:0;background:transparent;color:inherit;cursor:pointer;padding:9px 11px;border-radius:10px}
    .candidate-appeals-page .dash-header__toggle:hover,.candidate-appeals-page .dash-header__icon-btn:hover{background:rgba(127,127,127,.12)}
    .candidate-appeals-page .dash-header__title{font-size:16px;font-weight:700;margin:0}
    .candidate-appeals-page .dash-header__avatar{width:34px;height:34px;border-radius:50%;object-fit:cover}
    .candidate-appeals-page .profile-menu{position:relative}
    .candidate-appeals-page .dash-header__avatar-trigger{display:flex;align-items:center;gap:8px;border:0;background:transparent;color:inherit;cursor:pointer}
    .candidate-appeals-page .profile-menu__panel{display:none;position:absolute;right:0;top:calc(100% + 10px);z-index:1000;min-width:170px;padding:8px;border:1px solid var(--candidate-border);border-radius:12px;background:var(--candidate-surface);box-shadow:0 12px 30px rgba(0,0,0,.18)}
    .candidate-appeals-page .profile-menu.is-open .profile-menu__panel{display:block}
    .candidate-appeals-page .profile-menu__item{display:flex;gap:10px;align-items:center;padding:10px;border-radius:8px;color:var(--candidate-text);text-decoration:none}
    .candidate-appeals-page .profile-menu__item:hover{background:var(--candidate-surface-alt)}
    .candidate-appeals-page .profile-menu__divider{height:1px;background:var(--candidate-border);margin:5px 0}
    @media(max-width:700px){.candidate-appeals-page .dash-content{padding:16px}.candidate-appeals-page .dash-header{padding:10px 16px}}
  </style>
</head>
<body class="dashboard-page candidate-appeals-page">
<div class="dashboard">
  <?php require __DIR__ . '/sidebar.php'; ?>
  <div class="sidebar-overlay" id="sidebarOverlay"></div>
  <main class="dashboard__main">
    <?php require __DIR__ . '/navbar.php'; ?>
    <div class="dash-content">
      <?= $flashes ?? '' ?>
