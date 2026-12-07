<?php
/**
 * ================================================
 * INVESTHOOD IT - Admin: Talent Pool Management
 * ================================================
 * Dedicated Talent Pool Management module.
 * Administrators can monitor membership statistics,
 * search and filter talent pool members, and view
 * read-only candidate profiles.
 *
 * Role: Administrator only.
 *
 * Security:
 *  - require_role('admin') restricts access to authorised administrators.
 *  - All output is escaped via e() to prevent XSS.
 *  - Membership/consent data is read-only here; no candidate can be
 *    added, reactivated, or removed from this page (consent rules).
 *
 * GET params (all optional):
 *   search, status, qualification, field_of_study, skills, location,
 *   sort (joined_desc|joined_asc|name_asc|name_desc), page
 */

require_once __DIR__ . '/../includes/bootstrap.php';

// Protect — only authorised administrators.
require_role('admin');

$user = current_user();
$adminName  = $user['fullname'] ?? 'Admin User';
$adminRole  = $user['role_name'] ?? 'Platform Administrator';
$flashes    = render_flashes();

// ------------------------------------------------------------------
// Input & sanitisation
// ------------------------------------------------------------------
$search          = trim((string) ($_GET['search'] ?? ''));
$statusFilter    = trim((string) ($_GET['status'] ?? ''));
$qualFilter      = trim((string) ($_GET['qualification'] ?? ''));
$fieldOfStudy    = trim((string) ($_GET['field_of_study'] ?? ''));
$skillsFilter    = trim((string) ($_GET['skills'] ?? ''));
$locationFilter  = trim((string) ($_GET['location'] ?? ''));
$sort            = trim((string) ($_GET['sort'] ?? 'joined_desc'));
$page            = max(1, (int) ($_GET['page'] ?? 1));
$perPage         = 15;

$allowedSorts = ['joined_desc', 'joined_asc', 'name_asc', 'name_desc'];
if (!in_array($sort, $allowedSorts, true)) {
    $sort = 'joined_desc';
}

$filters = ['include_inactive' => true]; // show active + withdrawn memberships
if ($statusFilter    !== '') $filters['status']     = $statusFilter;
if ($qualFilter      !== '') $filters['qualification'] = $qualFilter;
if ($fieldOfStudy    !== '') $filters['field_of_study'] = $fieldOfStudy;
if ($skillsFilter    !== '') $filters['skills']     = $skillsFilter;
if ($locationFilter  !== '') $filters['location']   = $locationFilter;
$hasActiveFilters = $search !== '' || $statusFilter !== '' || $qualFilter !== ''
    || $fieldOfStudy !== '' || $skillsFilter !== '' || $locationFilter !== '';

// ------------------------------------------------------------------
// Dashboard statistics (real database figures)
// ------------------------------------------------------------------
$stats = ['total' => 0, 'active' => 0, 'inactive' => 0, 'withdrawn' => 0, 'recently_joined' => 0];
try {
    $dbStats = TalentPool::stats();
    $stats['total']         = (int) ($dbStats['total'] ?? 0);
    $stats['active']        = (int) ($dbStats['active'] ?? 0);
    $stats['inactive']      = (int) ($dbStats['inactive'] ?? 0);
    $stats['withdrawn']     = (int) ($dbStats['withdrawn'] ?? 0);
} catch (Throwable $ex) {
    error_log('[TALENT POOL] stats: ' . $ex->getMessage());
}

try {
    $rjRow = Database::fetchOne(
        "SELECT COUNT(*) AS cnt FROM talent_pool
         WHERE status = 'active' AND consent_status = 'granted'
           AND joined_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"
    );
    $stats['recently_joined'] = (int) ($rjRow['cnt'] ?? 0);
} catch (Throwable $ex) {
    error_log('[TALENT POOL] recently joined: ' . $ex->getMessage());
}

// ------------------------------------------------------------------
// Members list (search, filters, pagination, sort)
// ------------------------------------------------------------------
try {
    $list = TalentPool::adminList($search, $filters, $page, $perPage, $sort);
} catch (Throwable $ex) {
    error_log('[TALENT POOL] list: ' . $ex->getMessage());
    $list = ['records' => [], 'total' => 0, 'pages' => 1, 'page' => 1, 'perPage' => $perPage];
}
$records  = $list['records']  ?? [];
$total    = (int) ($list['total'] ?? 0);
$pages    = (int) ($list['pages'] ?? 1);
$currPage = (int) ($list['page'] ?? 1);
$perPage  = (int) ($list['perPage'] ?? $perPage);

// Build URLs that preserve the current search/filter/sort state.
$baseParams = [
    'search'          => $search,
    'status'          => $statusFilter,
    'qualification'   => $qualFilter,
    'field_of_study'  => $fieldOfStudy,
    'skills'          => $skillsFilter,
    'location'        => $locationFilter,
    'sort'            => $sort,
];
$baseParams = array_filter($baseParams, fn ($v) => $v !== '' && $v !== null);
$selfUrl = url('admin/talent_pool.php');
$tpLink = function (array $overrides) use ($baseParams, $selfUrl): string {
    $params = array_merge($baseParams, $overrides);
    $params['page'] = 1;
    return $selfUrl . '?' . http_build_query($params);
};
$pageLink = function (int $p) use ($baseParams, $selfUrl): string {
    $params = array_merge($baseParams, ['page' => $p]);
    return $selfUrl . '?' . http_build_query($params);
};

// Sort toggle targets for column headers.
$sortToggle = [
    'joined_desc' => 'joined_asc',
    'joined_asc'  => 'joined_desc',
    'name_asc'    => 'name_desc',
    'name_desc'   => 'name_asc',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="Talent Pool Management - Investhood IT Administration">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <title>Talent Pool Management | Investhood IT Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous">
  <link rel="stylesheet" href="<?= url('css/styles.css') ?>">
  <script>window.APP_URL = <?= json_encode(APP_URL) ?>;</script>
  <style>
    .tp-section-header { display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:1rem;margin-bottom:1.5rem;}
    .tp-stat-grid { display:grid;grid-template-columns:repeat(4,1fr);gap:1rem;margin-bottom:1.5rem;}
    .tp-stat-card { background:var(--surface,#fff);border:1px solid var(--border,#e2e8f0);border-radius:1rem;padding:1.25rem 1.35rem;box-shadow:var(--shadow-sm);display:flex;flex-direction:column;gap:0.35rem;}
    .tp-stat-card__label { font-size:0.7rem;font-weight:700;text-transform:uppercase;letter-spacing:0.04em;color:var(--text-lighter);}
    .tp-stat-card__value { font-size:1.9rem;font-weight:800;color:var(--dark);}
    .tp-filter-bar { background:var(--surface,#fff);border:1px solid var(--border,#e2e8f0);border-radius:1rem;padding:1rem 1.25rem;box-shadow:var(--shadow-sm);margin-bottom:1.5rem;display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:0.9rem;align-items:end;}
    .tp-filter-group { display:flex;flex-direction:column;gap:0.35rem;}
    .tp-filter-group__label { font-size:0.7rem;font-weight:700;text-transform:uppercase;letter-spacing:0.04em;color:var(--text-lighter);}
    .tp-actions { display:flex;flex-wrap:wrap;gap:0.6rem;margin-top:0.5rem;}
    .tp-table-wrap { overflow-x:auto; }
    .tp-badge { font-size:0.7rem;font-weight:700;padding:0.25rem 0.6rem;border-radius:999px;display:inline-flex;align-items:center;gap:0.35rem;}
    .tp-badge--active { background:rgba(16,185,129,0.12);color:var(--success,#15803d);border:1px solid rgba(16,185,129,0.2);}
    .tp-badge--withdrawn { background:rgba(239,68,68,0.12);color:#ef4444;border:1px solid rgba(239,68,68,0.2);}
    .tp-badge--inactive { background:rgba(148,163,184,0.16);color:var(--text-light);border:1px solid rgba(148,163,184,0.2);}
    .tp-pagination { display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:0.75rem;margin-top:1.25rem;padding:0.9rem 1.25rem;border:1px solid var(--border,#e2e8f0);border-radius:1rem;background:var(--surface,#fff);}
    .tp-pagination__info { font-size:0.8rem;color:var(--text-light);}
    .tp-pagination__links { display:flex;flex-wrap:wrap;gap:0.4rem;}
    .tp-pagination__links a, .tp-pagination__links span { font-size:0.8rem;padding:0.35rem 0.7rem;border:1px solid var(--border,#e2e8f0);border-radius:0.5rem;color:var(--text);text-decoration:none;background:var(--surface,#fff);}
    .tp-pagination__links a:hover { border-color:var(--primary,#1a56db);color:var(--primary);}
    .tp-pagination__links .is-active { background:var(--primary,#1a56db);color:#fff;border-color:var(--primary,#1a56db);cursor:default;}
    @media (max-width:640px){
      .tp-stat-grid { grid-template-columns:1fr 1fr;}
      .tp-section-header { flex-direction:column;align-items:flex-start;}
    }
  </style>
</head>
<body class="dashboard-page admin-dashboard">
  <div class="dashboard">
    <!-- ===== SIDEBAR ===== -->
    <aside class="sidebar admin-sidebar" id="adminSidebar">
      <div class="sidebar__header">
        <a href="<?= url('index.php') ?>" class="logo">
          <span class="logo__icon"><i class="fas fa-code"></i></span>
          <span class="logo__text">Investhood <span class="logo__accent">IT</span></span>
        </a>
        <button class="sidebar__close" id="sidebarClose" aria-label="Close sidebar"><i class="fas fa-times"></i></button>
      </div>
      <nav class="sidebar__nav">
        <div class="sidebar__section-label">Command Centre</div>
        <ul class="sidebar__menu">
          <li><a href="<?= url('admin/dashboard.php') ?>" class="sidebar__link"><i class="fas fa-th-large"></i> Executive Overview</a></li>
        </ul>
        <div class="sidebar__section-label">Management</div>
        <ul class="sidebar__menu">
          <li><a href="<?= url('admin/programmes.php') ?>" class="sidebar__link"><i class="fas fa-graduation-cap"></i> Programmes</a></li>
          <li><a href="<?= url('admin/opportunities.php') ?>" class="sidebar__link"><i class="fas fa-briefcase"></i> Opportunities</a></li>
          <li><a href="<?= url('admin/applications.php') ?>" class="sidebar__link"><i class="fas fa-file-alt"></i> Applications</a></li>
          <li><a href="<?= url('admin/talent_pool.php') ?>" class="sidebar__link active"><i class="fas fa-users"></i> Talent Pool</a></li>
        </ul>
        <div class="sidebar__section-label">Operations</div>
        <ul class="sidebar__menu">
          <li><a href="<?= url('admin/dashboard.php') ?>" class="sidebar__link"><i class="fas fa-history"></i> Audit Log</a></li>
        </ul>
      </nav>
      <div class="sidebar__footer">
        <div class="sidebar__user">
          <div class="sidebar__user-avatar"><img src="https://ui-avatars.com/api/?name=<?= urlencode($adminName) ?>&background=1a56db&color=fff&size=40" alt="Admin"></div>
          <div class="sidebar__user-info">
            <span class="sidebar__user-name"><?= e($adminName) ?></span>
            <span class="sidebar__user-role"><?= e($adminRole) ?></span>
          </div>
        </div>
        <a href="<?= url('auth/logout.php') ?>" class="sidebar__logout"><i class="fas fa-sign-out-alt"></i> Sign Out</a>
      </div>
    </aside>
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- ===== MAIN ===== -->
    <main class="dashboard__main">
      <header class="dash-header admin-dash-header">
        <div class="dash-header__left">
          <button class="dash-header__toggle" id="sidebarToggle" aria-label="Toggle sidebar"><i class="fas fa-bars"></i></button>
          <a href="<?= url('admin/dashboard.php') ?>" class="btn btn--ghost btn--sm"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
        </div>
        <div class="dash-header__right">
          <button class="dash-header__icon-btn" id="themeToggle" aria-label="Toggle dark mode"><i class="fas fa-moon"></i></button>
          <div class="dash-header__user"><img src="https://ui-avatars.com/api/?name=<?= urlencode($adminName) ?>&background=1a56db&color=fff&size=80" alt="Profile" class="dash-header__avatar"></div>
        </div>
      </header>

      <div class="dash-content" id="adminDashContent">
        <?= $flashes ?>

        <!-- ===== TALENT POOL OVERVIEW ===== -->
        <section class="dash-section admin-section" id="admin-talent-pool" data-section="talent-pool">
          <div class="tp-section-header">
            <div>
              <span class="section__badge">Talent Pool</span>
              <h2 class="section__title" style="font-size:1.5rem;">Talent Pool <span class="text-gradient">Management</span></h2>
              <p class="section__text" style="font-size:0.9rem;">Monitor candidates who have voluntarily joined the InvesthoodIT Talent Pool.</p>
            </div>
            <a href="<?= url('admin/dashboard.php') ?>" class="btn btn--outline btn--sm"><i class="fas fa-th-large"></i> Dashboard</a>
          </div>

          <!-- Create Category section -->
          <div class="tp-create-category" style="background:var(--surface,#fff);border:1px solid var(--border,#e2e8f0);border-radius:1rem;padding:1.25rem 1.5rem;margin-bottom:1.5rem;box-shadow:var(--shadow-sm)">
            <div style="display:flex;align-items:center;justify-content:space-between;gap:0.75rem;flex-wrap:wrap">
              <div style="display:flex;align-items:center;gap:0.5rem">
                <i class="fas fa-plus-circle" style="color:var(--primary,#1a56db)"></i>
                <span>Create Talent Pool Category</span>
              </div>
              <button type="button" class="btn btn--ghost btn--sm" id="createCategoryButton" aria-label="Create talent pool category" style="padding:0.5rem 0.75rem;">
                <i class="fas fa-plus"></i>
              </button>
            </div>
          </div>

          <!-- Summary cards -->
          <div class="tp-stat-grid">
            <div class="tp-stat-card">
              <div class="tp-stat-card__label">Total Talent Pool Members</div>
              <div class="tp-stat-card__value"><?= number_format($stats['total']) ?></div>
            </div>
            <div class="tp-stat-card">
              <div class="tp-stat-card__label">Active Members</div>
              <div class="tp-stat-card__value" style="color:var(--success,#15803d);"><?= number_format($stats['active']) ?></div>
            </div>
            <div class="tp-stat-card">
              <div class="tp-stat-card__label">Withdrawn Members</div>
              <div class="tp-stat-card__value" style="color:#ef4444;font-weight:700;"><?= number_format($stats['withdrawn']) ?></div>
            </div>
            <div class="tp-stat-card">
              <div class="tp-stat-card__label">Recently Joined (30 days)</div>
              <div class="tp-stat-card__value"><?= number_format($stats['recently_joined']) ?></div>
            </div>
          </div>
          <!-- Search & filters -->
          <form method="get" action="<?= url('admin/talent_pool.php') ?>" class="tp-filter-bar" novalidate>
            <div class="tp-filter-group">
              <div class="tp-filter-group__label">Search</div>
              <input type="text" name="search" class="form-input" placeholder="Name, email, qualification or skills" value="<?= e($search) ?>">
            </div>
            <div class="tp-filter-group">
              <div class="tp-filter-group__label">Membership Status</div>
              <select name="status" class="form-input form-input--select">
                <option value=""<?= $statusFilter === '' ? ' selected' : '' ?>>All statuses</option>
                <option value="active"<?= $statusFilter === 'active' ? ' selected' : '' ?>>Active</option>
                <option value="withdrawn"<?= $statusFilter === 'withdrawn' ? ' selected' : '' ?>>Withdrawn</option>
                <option value="inactive"<?= $statusFilter === 'inactive' ? ' selected' : '' ?>>Inactive</option>
              </select>
            </div>
            <div class="tp-filter-group">
              <div class="tp-filter-group__label">Qualification</div>
              <input type="text" name="qualification" class="form-input" placeholder="e.g. Degree, Diploma" value="<?= e($qualFilter) ?>">
            </div>
            <div class="tp-filter-group">
              <div class="tp-filter-group__label">Field of Study</div>
              <input type="text" name="field_of_study" class="form-input" placeholder="e.g. Information Technology" value="<?= e($fieldOfStudy) ?>">
            </div>
            <div class="tp-filter-group">
              <div class="tp-filter-group__label">Key Skills</div>
              <input type="text" name="skills" class="form-input" placeholder="e.g. Python, Communication" value="<?= e($skillsFilter) ?>">
            </div>
            <div class="tp-filter-group">
              <div class="tp-filter-group__label">Preferred Location</div>
              <input type="text" name="location" class="form-input" placeholder="e.g. Gauteng" value="<?= e($locationFilter) ?>">
            </div>
            <div class="tp-actions">
              <button type="submit" class="btn btn--primary btn--sm"><i class="fas fa-search"></i> Search</button>
              <a href="<?= url('admin/talent_pool.php') ?>" class="btn btn--ghost btn--sm"><i class="fas fa-times"></i> Clear</a>
            </div>
          </form>
          <!-- Members list -->
          <div class="tp-table-wrap">
            <?php if (empty($records)): ?>
              <div class="admin-empty-state tp-empty">
                <div class="admin-empty-state__icon"><i class="fas fa-users"></i></div>
                <h3><?= $hasActiveFilters ? 'No matching members' : 'No talent pool members yet' ?></h3>
                <p>
                  <?php if ($hasActiveFilters): ?>
                    No candidates match your current search and filters. Try adjusting them.
                  <?php else: ?>
                    No candidates have joined the InvesthoodIT Talent Pool yet.
                  <?php endif; ?>
                </p>
              </div>
            <?php else: ?>
              <table class="admin-table" style="width:100%;border-collapse:collapse;min-width:900px;">
                <thead>
                  <tr style="border-bottom:1px solid var(--border);background:var(--bg);">
                    <th style="padding:0.75rem 1rem;font-size:0.7rem;font-weight:700;color:var(--text-lighter);text-transform:uppercase;text-align:left;">
                      <a href="<?= e($tpLink(['sort' => $sortToggle['joined_desc'], 'page' => $currPage])) ?>" style="color:var(--text-lighter);text-decoration:none;font-weight:800;display:flex;align-items:center;gap:0.3rem;">
                        Candidate Name <i class="fas fa-sort<?= $sort === 'name_asc' ? '-up' : ($sort === 'name_desc' ? '-down' : '') ?>" style="font-size:0.6rem;opacity:0.6;"></i>
                      </a>
                    </th>
                    <th style="padding:0.75rem 1rem;font-size:0.7rem;font-weight:700;color:var(--text-lighter);text-transform:uppercase;text-align:left;">Email Address</th>
                    <th style="padding:0.75rem 1rem;font-size:0.7rem;font-weight:700;color:var(--text-lighter);text-transform:uppercase;text-align:left;">Contact Number</th>
                    <th style="padding:0.75rem 1rem;font-size:0.7rem;font-weight:700;color:var(--text-lighter);text-transform:uppercase;text-align:left;">Highest Qualification</th>
                    <th style="padding:0.75rem 1rem;font-size:0.7rem;font-weight:700;color:var(--text-lighter);text-transform:uppercase;text-align:left;">Field of Study</th>
                    <th style="padding:0.75rem 1rem;font-size:0.7rem;font-weight:700;color:var(--text-lighter);text-transform:uppercase;text-align:left;">Professional Title</th>
                    <th style="padding:0.75rem 1rem;font-size:0.7rem;font-weight:700;color:var(--text-lighter);text-transform:uppercase;text-align:left;">Key Skills</th>
                    <th style="padding:0.75rem 1rem;font-size:0.7rem;font-weight:700;color:var(--text-lighter);text-transform:uppercase;text-align:left;">
                      <a href="<?= e($tpLink(['sort' => $sortToggle['joined_desc'], 'page' => $currPage])) ?>" style="color:var(--text-lighter);text-decoration:none;font-weight:800;display:flex;align-items:center;gap:0.3rem;">
                        Date Joined <i class="fas fa-sort<?= $sort === 'joined_desc' ? '-down' : ($sort === 'joined_asc' ? '-up' : '') ?>" style="font-size:0.6rem;opacity:0.6;"></i>
                      </a>
                    </th>
                    <th style="padding:0.75rem 1rem;font-size:0.7rem;font-weight:700;color:var(--text-lighter);text-transform:uppercase;text-align:left;">Membership Status</th>
                    <th style="padding:0.75rem 1rem;font-size:0.7rem;font-weight:700;color:var(--text-lighter);text-transform:uppercase;text-align:left;">Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($records as $rec): ?>
                    <?php
                    $candidateId = (int) ($rec['candidate_id'] ?? $rec['id'] ?? 0);
                    $fullName    = e($rec['full_name'] ?? trim(($rec['first_name'] ?? '') . ' ' . ($rec['last_name'] ?? '')));
                    $email       = e($rec['email'] ?? '');
                    $phone       = e($rec['phone'] ?? '');
                    $qualLevel   = e($rec['highest_qualification'] ?? '');
                    $fieldStudy  = e($rec['field_of_study'] ?? '');
                    $title       = e($rec['professional_title'] ?? '');
                    $skillsRaw   = !empty($rec['skills']) ? $rec['skills'] : [];
                    $skills      = implode(', ', array_slice(array_map('e', $skillsRaw), 0, 6));
                    $skillsMore  = !empty($rec['skills']) && count($rec['skills']) > 6 ? ' +' . (count($rec['skills']) - 6) : '';
                    $joinedAt    = !empty($rec['joined_at']) ? date('M j, Y', strtotime((string) $rec['joined_at'])) : '—';
                    $status      = strtolower((string) ($rec['status'] ?? 'active'));
                    $statusLabel = ucfirst($status);
                    $badgeClass  = 'tp-badge--' . ($status === 'active' ? 'active' : ($status === 'withdrawn' ? 'withdrawn' : 'inactive'));
                    $first       = $rec['first_name'] ?? '';
                    $last        = $rec['last_name'] ?? '';
                    $initials    = strtoupper(substr($first, 0, 1) . substr($last, 0, 1));
                    ?>
                    <tr style="border-bottom:1px solid var(--border-light);">
                      <td style="padding:0.75rem 1rem;">
                        <div class="pm-table__user" style="display:flex;align-items:center;gap:0.75rem;">
                          <div style="width:32px;height:32px;border-radius:50%;background:var(--primary-bg);color:var(--primary);display:flex;align-items:center;justify-content:center;font-size:0.75rem;font-weight:700;flex:0 0 auto;">
                            <?= e($initials) ?>
                          </div>
                          <div>
                            <a href="<?= url('admin/candidate_profile.php') ?>?user_id=<?= $candidateId ?>" class="tp-member-name" style="font-size:0.85rem;font-weight:600;color:var(--dark);text-decoration:none;"><?= $fullName ?></a>
                          </div>
                        </div>
                      </td>
                      <td style="padding:0.75rem 1rem;font-size:0.8rem;color:var(--text-light);"><?= $email ?></td>
                      <td style="padding:0.75rem 1rem;font-size:0.8rem;color:var(--text-light);"><?= $phone !== '' ? $phone : 'No information provided' ?></td>
                      <td style="padding:0.75rem 1rem;font-size:0.8rem;color:var(--text-light);"><?= $qualLevel !== '' ? e(ucfirst(str_replace('_', ' ', $qualLevel))) : '—' ?></td>
                      <td style="padding:0.75rem 1rem;font-size:0.8rem;color:var(--text-light);"><?= $fieldStudy !== '' ? $fieldStudy : '—' ?></td>
                      <td style="padding:0.75rem 1rem;font-size:0.8rem;color:var(--text-light);"><?= $title !== '' ? $title : 'No title provided' ?></td>
                      <td style="padding:0.75rem 1rem;font-size:0.78rem;color:var(--text-light);"><?= $skills !== '' ? $skills . $skillsMore : 'No skills recorded' ?></td>
                      <td style="padding:0.75rem 1rem;font-size:0.8rem;color:var(--text-light);"><?= $joinedAt ?></td>
                      <td style="padding:0.75rem 1rem;"><span class="tp-badge <?= $badgeClass ?>"><?= $statusLabel ?></span></td>
                      <td style="padding:0.75rem 1rem;">
                        <a href="<?= url('admin/candidate_profile.php') ?>?user_id=<?= $candidateId ?>" class="btn btn--outline btn--sm" title="View profile"><i class="fas fa-user"></i> View Profile</a>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
              <!-- Pagination -->
              <?php if ($pages > 1): ?>
                <div class="tp-pagination">
                  <div class="tp-pagination__info">
                    Showing <strong><?= (($currPage - 1) * $perPage) + 1 ?></strong> to <strong><?= min($currPage * $perPage, $total) ?></strong> of <strong><?= number_format($total) ?></strong> members
                  </div>
                  <div class="tp-pagination__links">
                    <?php if ($currPage > 1): ?>
                      <a href="<?= e($pageLink($currPage - 1)) ?>"><i class="fas fa-chevron-left"></i> Prev</a>
                    <?php else: ?>
                      <span style="font-size:0.8rem;padding:0.35rem 0.7rem;border:1px solid var(--border);border-radius:0.5rem;color:var(--text-lighter);background:var(--surface);"><i class="fas fa-chevron-left"></i> Prev</span>
                    <?php endif; ?>
                    <?php
                    $start = max(1, $currPage - 2);
                    $end   = min($pages, $currPage + 2);
                    for ($p = $start; $p <= $end; $p++):
                    ?>
                      <?php if ($p === $currPage): ?>
                        <span class="is-active"><?= $p ?></span>
                      <?php else: ?>
                        <a href="<?= e($pageLink($p)) ?>"><?= $p ?></a>
                      <?php endif; ?>
                    <?php endfor; ?>
                    <?php if ($currPage < $pages): ?>
                      <a href="<?= e($pageLink($currPage + 1)) ?>">Next <i class="fas fa-chevron-right"></i></a>
                    <?php else: ?>
                      <span style="font-size:0.8rem;padding:0.35rem 0.7rem;border:1px solid var(--border);border-radius:0.5rem;color:var(--text-lighter);background:var(--surface);">Next <i class="fas fa-chevron-right"></i></span>
                    <?php endif; ?>
                  </div>
                </div>
              <?php endif; ?>
            <?php endif; ?>
          </div>
        </section>

        <!-- Category Modal -->
        <div id="categoryModal" class="modal" style="display:none;">
          <div class="modal__overlay" data-close></div>
          <div class="modal__panel">
            <div class="modal__header">
              <div>
                <span class="modal__title" id="modalTitle">Create Talent Pool Category</span>
              </div>
              <button type="button" class="modal__close" data-close aria-label="Close"><i class="fas fa-times"></i></button>
            </div>
            <form method="post" action="<?= url('admin/talent_pool_actions.php') ?>" class="pm-form" novalidate>
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="create_category">
              <input type="hidden" name="category_id" id="category_id">
              
              <div class="modal__body">
                <div class="pm-form-section">
                  <div class="pm-form-section__header"><span class="pm-form-section__icon"><i class="fas fa-folder"></i></span><div><h3>Category Details</h3></div></div>
                  <div class="pm-form-section__body">
                    <div class="pm-form-row">
                      <div class="pm-form-field">
                        <label class="pm-form-label" for="category_name">Category Name <span class="pm-req">*</span></label>
                        <input type="text" id="category_name" name="category_name" class="form-input" required>
                        <span class="pm-form-error" id="category_name_error"></span>
                      </div>
                    </div>
                    <div class="pm-form-row">
                      <div class="pm-form-field">
                        <label class="pm-form-label" for="category_description">Description</label>
                        <textarea id="category_description" name="category_description" class="form-input" rows="3"></textarea>
                      </div>
                    </div>
                    <div class="pm-form-row">
                      <div class="pm-form-field">
                        <label class="pm-form-label" for="category_category">Category <span class="pm-req">*</span></label>
                        <select id="category_category" name="category_category" class="form-input form-input--select" required>
                          <option value="">Select a category</option>
                          <option value="Software Development">Software Development</option>
                          <option value="Data Analytics">Data Analytics</option>
                          <option value="IT Support">IT Support</option>
                          <option value="Business Administration">Business Administration</option>
                          <option value="Finance">Finance</option>
                          <option value="Project Management">Project Management</option>
                          <option value="General Graduate Talent">General Graduate Talent</option>
                          <option value="Other">Other</option>
                        </select>
                        <span class="pm-form-error" id="category_category_error"></span>
                      </div>
                    </div>
                    <div class="pm-form-row">
                      <div class="pm-form-field">
                        <label class="pm-form-label" for="related_programme">Related Programme</label>
                        <select id="related_programme" name="related_programme" class="form-input form-input--select">
                          <option value="">Select a programme</option>
                          <?php foreach (Programme::all() as $prog): ?>
                          <option value="<?= (int) $prog['id'] ?>"><?= e($prog['name']) ?></option>
                          <?php endforeach; ?>
                        </select>
                      </div>
                    </div>
                    <div class="pm-form-row">
                      <div class="pm-form-field">
                        <label class="pm-form-label" for="category_status">Status <span class="pm-req">*</span></label>
                        <select id="category_status" name="category_status" class="form-input form-input--select" required>
                          <option value="active">Active</option>
                          <option value="inactive">Inactive</option>
                        </select>
                        <span class="pm-form-error" id="category_status_error"></span>
                      </div>
                    </div>
                  </div>
                </div>
              </div>
      var sidebar = document.getElementById('adminSidebar');
      var sidebarToggle = document.getElementById('sidebarToggle');
      var sidebarClose = document.getElementById('sidebarClose');
      var sidebarOverlay = document.getElementById('sidebarOverlay');
      function openSidebar(){ if(sidebar) sidebar.classList.add('open'); if(sidebarOverlay) sidebarOverlay.classList.add('open'); if(document.body) document.body.classList.add('sidebar-open'); }
      function closeSidebar(){ if(sidebar) sidebar.classList.remove('open'); if(sidebarOverlay) sidebarOverlay.classList.remove('open'); if(document.body) document.body.classList.remove('sidebar-open'); }
      function openCategoryModal(){ var modal = document.getElementById('categoryModal'); if(modal) { modal.style.display = 'block'; document.body.style.overflow = 'hidden'; } }
      function closeCategoryModal(){ var modal = document.getElementById('categoryModal'); if(modal) { modal.style.display = 'none'; document.body.style.overflow = ''; } }
      if(sidebarToggle) sidebarToggle.addEventListener('click', openSidebar);
      if(sidebarClose) sidebarClose.addEventListener('click', closeSidebar);
      if(sidebarOverlay) sidebarOverlay.addEventListener('click', closeSidebar);
      var createCategoryButton = document.getElementById('createCategoryButton');
      if(createCategoryButton) createCategoryButton.addEventListener('click', openCategoryModal);
      // Close category modal when clicking overlay or close button
      var categoryModal = document.getElementById('categoryModal');
      if(categoryModal) {
        var modalOverlay = categoryModal.querySelector('.modal__overlay');
        var modalClose = categoryModal.querySelector('.modal__close');
        if(modalOverlay) modalOverlay.addEventListener('click', closeCategoryModal);
        if(modalClose) modalClose.addEventListener('click', closeCategoryModal);
      }
    })();
  </script>
</body>
</html>