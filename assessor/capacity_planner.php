<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('assessor');
$user = current_user();
$flashes = render_flashes();
$currentPage = 'capacity_planner';
$pageTitle = 'Capacity Planner';
require_once __DIR__ . '/_helpers.php';

/* ------------------------------------------------------------------
 * Self-healing workload helpers.
 * Loads _workload_helpers.php when present, but also inlines every
 * constant and function the page needs, guarded so nothing is ever
 * redefined. Fixes: Undefined constant "WL_DEFAULT_WEEKLY_HOURS".
 * ------------------------------------------------------------------ */
if (is_file(__DIR__ . '/_workload_helpers.php')) {
    require_once __DIR__ . '/_workload_helpers.php';
}

if (!defined('WL_HOURS_PER_ATTEMPT'))    define('WL_HOURS_PER_ATTEMPT', 1.5);
if (!defined('WL_DEFAULT_WEEKLY_HOURS')) define('WL_DEFAULT_WEEKLY_HOURS', 20.0);

if (!function_exists('wl_util_band')) {
    function wl_util_band(float $pct): array {
        if ($pct >= 100) return ['danger', 'Overloaded'];
        if ($pct >= 80)  return ['warn',   'Near capacity'];
        if ($pct >= 50)  return ['ok',     'Healthy'];
        return ['low', 'Available'];
    }
}
if (!function_exists('wl_format_hours')) {
    function wl_format_hours(?float $h): string {
        if ($h === null || $h <= 0) return '—';
        if ($h < 24) return number_format($h, 1) . 'h';
        return number_format($h / 24, 1) . 'd';
    }
}
if (!function_exists('wl_tat_from_row')) {
    function wl_tat_from_row($seconds): ?float {
        return $seconds === null ? null : round(((float) $seconds) / 3600, 1);
    }
}
if (!function_exists('wl_period_label')) {
    function wl_period_label(int $days): string {
        return match ($days) {
            7   => 'Last 7 days',
            30  => 'Last 30 days',
            90  => 'Last 90 days',
            180 => 'Last 6 months',
            default => 'Last ' . $days . ' days',
        };
    }
}

$conn = Database::getConnection();
$assessorId = (int)($user['id'] ?? $user['user_id'] ?? 0);
if ($assessorId <= 0) { http_response_code(403); exit('Invalid Assessor account.'); }

/* ------------------------------ Filters ------------------------------ */
$period = isset($_GET['period']) ? (int)$_GET['period'] : 30;
if (!in_array($period, [7, 30, 90, 180], true)) $period = 30;

$sort = $_GET['sort'] ?? 'utilization';
if (!in_array($sort, ['utilization', 'name', 'open', 'overdue', 'tat'], true)) $sort = 'utilization';

$hasAttempts = as_has_table($conn, 'assessment_attempts');
$hasCapacity = as_has_table($conn, 'assessor_capacity');
$hasOutcomes = as_has_table($conn, 'assessment_outcomes');

/* -------------------------- Gather assessors ------------------------- */
$assessors = [];
if ($hasAttempts) {
    $r = $conn->query(
        "SELECT u.id, u.first_name, u.last_name, u.email
           FROM users u
          WHERE u.id IN (SELECT DISTINCT assessor_id FROM assessment_attempts WHERE assessor_id IS NOT NULL)
          ORDER BY u.first_name, u.last_name"
    );
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $assessors[(int)$row['id']] = [
                'id' => (int)$row['id'],
                'first_name' => (string)($row['first_name'] ?? ''),
                'last_name'  => (string)($row['last_name'] ?? ''),
                'email'      => (string)($row['email'] ?? ''),
            ];
        }
    }
}
if (!isset($assessors[$assessorId])) {
    $assessors[$assessorId] = [
        'id' => $assessorId,
        'first_name' => (string)($user['first_name'] ?? 'Assessor'),
        'last_name'  => (string)($user['last_name'] ?? ''),
        'email'      => (string)($user['email'] ?? ''),
    ];
}

/* -------------------------- Seed workload map ------------------------ */
$workload = [];
foreach ($assessors as $aid => $a) {
    $workload[$aid] = [
        'id'             => $aid,
        'name'           => trim($a['first_name'] . ' ' . $a['last_name']) ?: 'Assessor',
        'first_name'     => $a['first_name'],
        'last_name'      => $a['last_name'],
        'email'          => $a['email'],
        'assigned_total' => 0,
        'open_pending'   => 0,
        'submitted'      => 0,
        'in_review'      => 0,
        'overdue'        => 0,
        'completed'      => 0,
        'competent'      => 0,
        'nyc'            => 0,
        'avg_tat_hours'  => null,
        'capacity_hours' => WL_DEFAULT_WEEKLY_HOURS,
        'allocated_hours' => 0.0,
        'utilization_pct' => 0.0,
        'band'            => 'low',
        'band_label'      => 'Available',
        'capacity_source' => 'default',
    ];
}

/* ---------------------- Current open workload ------------------------ */
if ($hasAttempts) {
    $r = $conn->query(
        "SELECT assessor_id,
                COUNT(*) assigned_total,
                SUM(CASE WHEN status IN ('submitted','in_review') THEN 1 ELSE 0 END) open_pending,
                SUM(CASE WHEN status = 'submitted' THEN 1 ELSE 0 END) submitted,
                SUM(CASE WHEN status = 'in_review' THEN 1 ELSE 0 END) in_review,
                SUM(CASE WHEN status IN ('submitted','in_review')
                          AND submitted_at IS NOT NULL
                          AND TIMESTAMPDIFF(HOUR, submitted_at, NOW()) > 72 THEN 1 ELSE 0 END) overdue
           FROM assessment_attempts
          WHERE assessor_id IS NOT NULL
          GROUP BY assessor_id"
    );
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $aid = (int)$row['assessor_id'];
            if (!isset($workload[$aid])) continue;
            $workload[$aid]['assigned_total'] = (int)$row['assigned_total'];
            $workload[$aid]['open_pending']   = (int)$row['open_pending'];
            $workload[$aid]['submitted']      = (int)$row['submitted'];
            $workload[$aid]['in_review']      = (int)$row['in_review'];
            $workload[$aid]['overdue']        = (int)$row['overdue'];
        }
    }

    /* ------------------- Period throughput + TAT -------------------- */
    $r = $conn->query(
        "SELECT assessor_id,
                COUNT(*) completed,
                SUM(CASE WHEN assessor_result='competent' THEN 1 ELSE 0 END) comp,
                SUM(CASE WHEN assessor_result='not_yet_competent' THEN 1 ELSE 0 END) nyc,
                AVG(CASE WHEN assessed_at IS NOT NULL AND submitted_at IS NOT NULL
                         THEN TIMESTAMPDIFF(SECOND, submitted_at, assessed_at) END) avg_s
           FROM assessment_attempts
          WHERE assessor_id IS NOT NULL
            AND assessed_at >= DATE_SUB(NOW(), INTERVAL {$period} DAY)
          GROUP BY assessor_id"
    );
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $aid = (int)$row['assessor_id'];
            if (!isset($workload[$aid])) continue;
            $workload[$aid]['completed']     = (int)$row['completed'];
            $workload[$aid]['competent']     = (int)$row['comp'];
            $workload[$aid]['nyc']           = (int)$row['nyc'];
            $workload[$aid]['avg_tat_hours'] = wl_tat_from_row($row['avg_s'] ?? null);
        }
    }
}

/* --------------------------- Capacity data --------------------------- */
if ($hasCapacity) {
    $r = $conn->query("SELECT assessor_id, weekly_hours FROM assessor_capacity");
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            $aid = (int)$row['assessor_id'];
            if (isset($workload[$aid]) && (float)$row['weekly_hours'] > 0) {
                $workload[$aid]['capacity_hours'] = (float)$row['weekly_hours'];
                $workload[$aid]['capacity_source'] = 'configured';
            }
        }
    }
}

/* ---------------------- Compute utilisation -------------------------- */
foreach ($workload as $aid => $w) {
    $allocated = round($w['open_pending'] * WL_HOURS_PER_ATTEMPT, 1);
    $cap       = $w['capacity_hours'] > 0 ? $w['capacity_hours'] : WL_DEFAULT_WEEKLY_HOURS;
    $pct       = $cap > 0 ? round(($allocated / $cap) * 100, 1) : 0.0;
    [$band, $label] = wl_util_band($pct);

    $workload[$aid]['allocated_hours'] = $allocated;
    $workload[$aid]['capacity_hours']  = $cap;
    $workload[$aid]['utilization_pct'] = $pct;
    $workload[$aid]['band']            = $band;
    $workload[$aid]['band_label']      = $label;
}

/* ---------------------------- Team totals ---------------------------- */
$team = [
    'assessors'      => count($workload),
    'open_total'     => 0,
    'overdue_total'  => 0,
    'capacity_total' => 0.0,
    'allocated_total'=> 0.0,
    'utilization_pct'=> 0.0,
    'completed'      => 0,
    'competent'      => 0,
    'nyc'            => 0,
    'tat_weighted'   => 0.0,
    'at_risk'        => 0,
    'available'      => 0,
    'avg_tat_hours'  => null,
];
foreach ($workload as $w) {
    $team['open_total']     += $w['open_pending'];
    $team['overdue_total']  += $w['overdue'];
    $team['capacity_total'] += $w['capacity_hours'];
    $team['allocated_total']+= $w['allocated_hours'];
    $team['completed']      += $w['completed'];
    $team['competent']      += $w['competent'];
    $team['nyc']            += $w['nyc'];
    if ($w['utilization_pct'] >= 80) $team['at_risk']++;
    if ($w['utilization_pct'] < 50)  $team['available']++;
    if ($w['avg_tat_hours'] !== null && $w['completed'] > 0) {
        $team['tat_weighted'] += $w['avg_tat_hours'] * $w['completed'];
    }
}
if ($team['capacity_total'] > 0) {
    $team['utilization_pct'] = round(($team['allocated_total'] / $team['capacity_total']) * 100, 1);
}
if ($team['completed'] > 0) {
    $team['avg_tat_hours'] = round($team['tat_weighted'] / $team['completed'], 1);
}

/* ------------------------- Sorted assessor list ---------------------- */
$rows = array_values($workload);
usort($rows, function ($a, $b) use ($sort) {
    return match ($sort) {
        'name'    => strcmp($a['name'], $b['name']),
        'open'    => $b['open_pending']   <=> $a['open_pending'],
        'overdue' => $b['overdue']        <=> $a['overdue'],
        'tat'     => ($b['avg_tat_hours'] ?? 0) <=> ($a['avg_tat_hours'] ?? 0),
        default   => $b['utilization_pct']<=> $a['utilization_pct'],
    };
});

/* ------------------------ Bottleneck outcomes ------------------------ */
$bottlenecks = [];
if ($hasAttempts && $hasOutcomes) {
    $r = $conn->query(
        "SELECT ao.code, ao.title,
                COUNT(*) pending,
                SUM(CASE WHEN aa.submitted_at IS NOT NULL
                          AND TIMESTAMPDIFF(HOUR, aa.submitted_at, NOW()) > 72
                         THEN 1 ELSE 0 END) overdue
           FROM assessment_attempts aa
           JOIN assessment_outcomes ao ON ao.id = aa.outcome_id
          WHERE aa.status IN ('submitted','in_review')
          GROUP BY ao.id, ao.code, ao.title
          ORDER BY pending DESC
          LIMIT 6"
    );
    if ($r) while ($row = $r->fetch_assoc()) $bottlenecks[] = $row;
}

/* -------------------------- Turnaround trend ------------------------- */
$trend = [];
if ($hasAttempts) {
    $r = $conn->query(
        "SELECT DATE_FORMAT(assessed_at, '%x-W%v') week,
                COUNT(*) completed,
                AVG(TIMESTAMPDIFF(HOUR, submitted_at, assessed_at)) avg_h
           FROM assessment_attempts
          WHERE assessed_at >= DATE_SUB(NOW(), INTERVAL 8 WEEK)
            AND submitted_at IS NOT NULL
          GROUP BY week
          ORDER BY week ASC"
    );
    if ($r) while ($row = $r->fetch_assoc()) $trend[] = $row;
}

$first = trim((string)($user['first_name'] ?? 'Assessor'));
require __DIR__ . '/_layout_start.php';
?>

<style>
.wl-stat__hint { display:block;margin-top:5px;font-size:10px;opacity:.52 }
.wl-filters { display:flex;flex-wrap:wrap;gap:12px;align-items:end;padding:14px 18px;border-radius:16px;background:rgba(127,127,127,.06);margin-bottom:18px }
.wl-filters label { display:block;font-size:11px;font-weight:700;letter-spacing:.05em;text-transform:uppercase;opacity:.55;margin-bottom:5px }
.wl-filters select { padding:9px 12px;border-radius:9px;border:1px solid rgba(127,127,127,.25);background:transparent;color:inherit;font-size:13px;min-width:150px }
.wl-bars { display:flex;flex-direction:column;gap:12px;padding:4px }
.wl-bar-row { display:grid;grid-template-columns:200px 1fr 60px;gap:12px;align-items:center;padding:6px 0 }
.wl-bar-row__name { display:flex;align-items:center;gap:8px;font-size:13px;font-weight:600 }
.wl-bar-row__avatar { width:26px;height:26px;border-radius:50%;background:rgba(79,70,229,.12);display:grid;place-items:center;font-size:10px;font-weight:800;flex:0 0 26px }
.wl-bar { height:12px;border-radius:8px;background:rgba(127,127,127,.1);overflow:hidden;position:relative }
.wl-bar__fill { height:100%;border-radius:8px;transition:width .35s ease;min-width:3px }
.wl-bar__fill--low    { background:linear-gradient(90deg,#64748b,#94a3b8) }
.wl-bar__fill--ok     { background:linear-gradient(90deg,#10b981,#34d399) }
.wl-bar__fill--warn   { background:linear-gradient(90deg,#f59e0b,#fbbf24) }
.wl-bar__fill--danger { background:linear-gradient(90deg,#ef4444,#f87171) }
.wl-bar-row__pct { font-size:12px;font-weight:800;text-align:right;font-variant-numeric:tabular-nums }
.wl-bar-row__pct--danger { color:#ef4444 }.wl-bar-row__pct--warn { color:#f59e0b }
.wl-bar-row__pct--ok     { color:#10b981 }
.wl-table { width:100%;border-collapse:collapse;font-size:13px }
.wl-table th { text-align:left;padding:10px 8px;font-size:11px;text-transform:uppercase;letter-spacing:.05em;font-weight:700;opacity:.55;border-bottom:1px solid rgba(127,127,127,.15) }
.wl-table td { padding:12px 8px;border-bottom:1px solid rgba(127,127,127,.08);vertical-align:middle }
.wl-table tr:last-child td { border-bottom:0 }
.wl-table__num { text-align:right;font-variant-numeric:tabular-nums;font-weight:700 }
.wl-pill { display:inline-block;padding:3px 9px;border-radius:999px;font-size:10px;font-weight:800;letter-spacing:.04em;text-transform:uppercase }
.wl-pill--low    { background:rgba(100,116,139,.15);color:#475569 }
.wl-pill--ok     { background:rgba(16,185,129,.15);color:#047857 }
.wl-pill--warn   { background:rgba(245,158,11,.18);color:#b45309 }
.wl-pill--danger { background:rgba(239,68,68,.18);color:#b91c1c }
.wl-pill--source { background:rgba(79,70,229,.12);color:#4338ca }
.wl-overdue { color:#ef4444;font-weight:800 }
.wl-trend { display:flex;align-items:flex-end;gap:10px;padding:18px 4px 8px;min-height:180px }
.wl-trend__col { flex:1;display:flex;flex-direction:column;align-items:center;gap:6px;min-width:0 }
.wl-trend__bar { width:100%;max-width:44px;border-radius:8px 8px 0 0;background:linear-gradient(180deg,#6366f1,#4f46e5);min-height:4px;transition:height .35s ease }
.wl-trend__label { font-size:10px;opacity:.6;writing-mode:vertical-rl;transform:rotate(180deg);height:64px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap }
.wl-trend__val { font-size:11px;font-weight:800 }
.wl-bottleneck { display:flex;flex-direction:column }
.wl-bottleneck__row { display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 4px;border-bottom:1px solid rgba(127,127,127,.1);text-decoration:none;color:inherit }
.wl-bottleneck__row:last-child { border-bottom:0 }
.wl-bottleneck__code { font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:11px;padding:2px 7px;border-radius:6px;background:rgba(79,70,229,.1);color:#4338ca;font-weight:700 }
.wl-bottleneck__title { font-size:12px;opacity:.7;margin-top:3px }
.wl-bottleneck__count { text-align:right;font-weight:800;font-variant-numeric:tabular-nums }
.wl-bottleneck__count span { display:block;font-size:10px;font-weight:600;opacity:.55 }
body.dark-mode .wl-bar, html[data-theme="dark"] .wl-bar { background:rgba(255,255,255,.08) }
</style>

<section class="as-hero">
  <div class="as-hero__content">
    <span class="as-hero__eyebrow"><i class="fas fa-gauge-high"></i> Capacity &amp; Workload Intelligence</span>
    <h2>Capacity Planner</h2>
    <p>Team-wide visibility of assessment load, capacity utilisation, turnaround time and bottlenecks — so you can rebalance work before it becomes a blocker.</p>
    <div class="as-hero__actions">
      <a class="as-btn as-btn--light" href="<?= url('assessor/capacity_management.php') ?>"><i class="fas fa-calendar-plus"></i> Manage Capacity</a>
      <a class="as-btn as-btn--glass" href="<?= url('assessor/assessments.php') ?>"><i class="fas fa-list-check"></i> Open Queue</a>
    </div>
  </div>
  <div class="as-hero__visual">
    <div class="as-quality-orb">
      <div class="as-quality-orb__icon"><i class="fas fa-gauge-high"></i></div>
      <strong><?= number_format($team['utilization_pct'], 1) ?>%</strong>
      <span>Team utilisation</span>
    </div>
  </div>
</section>

<section class="as-stats as-stats--4">
  <article class="as-stat">
    <span class="as-stat__icon as-stat__icon--blue"><i class="fas fa-users"></i></span>
    <strong><?= number_format($team['assessors']) ?></strong>
    <span>Active assessors</span>
    <small class="wl-stat__hint"><?= number_format($team['available']) ?> available · <?= number_format($team['at_risk']) ?> at risk</small>
  </article>
  <article class="as-stat">
    <span class="as-stat__icon as-stat__icon--orange"><i class="fas fa-hourglass-half"></i></span>
    <strong><?= number_format($team['open_total']) ?></strong>
    <span>Team open assessments</span>
    <small class="wl-stat__hint"><?= number_format($team['allocated_total'], 1) ?>h allocated of <?= number_format($team['capacity_total'], 1) ?>h capacity</small>
  </article>
  <article class="as-stat">
    <span class="as-stat__icon as-stat__icon--red"><i class="fas fa-triangle-exclamation"></i></span>
    <strong><?= number_format($team['overdue_total']) ?></strong>
    <span>Overdue (&gt; 3 days)</span>
    <small class="wl-stat__hint">Across the whole team snapshot</small>
  </article>
  <article class="as-stat">
    <span class="as-stat__icon as-stat__icon--green"><i class="fas fa-clock"></i></span>
    <strong><?= wl_format_hours($team['avg_tat_hours']) ?></strong>
    <span>Avg turnaround</span>
    <small class="wl-stat__hint"><?= number_format($team['completed']) ?> completed · <?= wl_period_label($period) ?></small>
  </article>
</section>

<form method="get" class="wl-filters">
  <div>
    <label for="period">Reporting period</label>
    <select id="period" name="period" onchange="this.form.submit()">
      <?php foreach ([7, 30, 90, 180] as $p): ?>
        <option value="<?= $p ?>" <?= $period === $p ? 'selected' : '' ?>><?= wl_period_label($p) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div>
    <label for="sort">Sort assessors by</label>
    <select id="sort" name="sort" onchange="this.form.submit()">
      <option value="utilization" <?= $sort === 'utilization' ? 'selected' : '' ?>>Utilisation %</option>
      <option value="open"        <?= $sort === 'open'        ? 'selected' : '' ?>>Open assessments</option>
      <option value="overdue"     <?= $sort === 'overdue'     ? 'selected' : '' ?>>Overdue items</option>
      <option value="tat"         <?= $sort === 'tat'         ? 'selected' : '' ?>>Turnaround time</option>
      <option value="name"        <?= $sort === 'name'        ? 'selected' : '' ?>>Name</option>
    </select>
  </div>
  <div style="margin-left:auto;font-size:11px;opacity:.6">
    <?= number_format(WL_HOURS_PER_ATTEMPT, 1) ?>h per attempt · <?= number_format(WL_DEFAULT_WEEKLY_HOURS, 0) ?>h/week default capacity
  </div>
</form>

<div class="as-grid as-grid--main">
  <section class="as-card">
    <div class="as-card__header">
      <div><h3>Workload distribution</h3><p>Live utilisation of each assessor against their configured capacity.</p></div>
    </div>
    <?php if (!$rows): ?>
      <div class="as-empty"><div class="as-empty__icon"><i class="fas fa-users-slash"></i></div><strong>No assessor data yet</strong><span>Workload appears once assessment attempts are assigned.</span></div>
    <?php else: ?>
      <div class="wl-bars">
        <?php foreach ($rows as $w): ?>
          <div class="wl-bar-row">
            <div class="wl-bar-row__name">
              <span class="wl-bar-row__avatar"><?= e(as_initials($w['first_name'], $w['last_name'])) ?></span>
              <span><?= e($w['name']) ?></span>
            </div>
            <div class="wl-bar" title="<?= e($w['open_pending'] . ' open · ' . $w['allocated_hours'] . 'h / ' . $w['capacity_hours'] . 'h') ?>">
              <div class="wl-bar__fill wl-bar__fill--<?= e($w['band']) ?>" style="width:<?= min(100, (float)$w['utilization_pct']) ?>%"></div>
            </div>
            <div class="wl-bar-row__pct wl-bar-row__pct--<?= e($w['band']) ?>"><?= number_format($w['utilization_pct'], 1) ?>%</div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <section class="as-card">
    <div class="as-card__header">
      <div><h3>Bottleneck outcomes</h3><p>Outcomes with the largest pending backlog.</p></div>
      <a class="as-link" href="<?= url('assessor/assessments.php') ?>">Open queue <i class="fas fa-arrow-right"></i></a>
    </div>
    <?php if (!$bottlenecks): ?>
      <div class="as-empty" style="min-height:140px"><div class="as-empty__icon"><i class="fas fa-circle-check"></i></div><strong>No bottlenecks</strong><span>No pending assessments across outcomes.</span></div>
    <?php else: ?>
      <div class="wl-bottleneck">
        <?php foreach ($bottlenecks as $b): ?>
          <a class="wl-bottleneck__row" href="<?= url('assessor/assessments.php?outcome=' . urlencode((string)$b['code'])) ?>">
            <div>
              <span class="wl-bottleneck__code"><?= e($b['code']) ?></span>
              <div class="wl-bottleneck__title"><?= e($b['title']) ?></div>
            </div>
            <div class="wl-bottleneck__count">
              <?= number_format((int)$b['pending']) ?>
              <span><?= (int)$b['overdue'] > 0 ? $b['overdue'] . ' overdue' : 'pending' ?></span>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
</div>

<section class="as-card" style="margin-top:18px">
  <div class="as-card__header">
    <div><h3>Assessor capacity &amp; workload</h3><p>Per-assessor snapshot of assignments, capacity and turnaround.</p></div>
    <a class="as-link" href="<?= url('assessor/capacity_management.php') ?>">Manage capacity <i class="fas fa-arrow-right"></i></a>
  </div>
  <div style="overflow-x:auto">
    <table class="wl-table">
      <thead>
        <tr>
          <th>Assessor</th>
          <th style="text-align:right">Assigned</th>
          <th style="text-align:right">Open</th>
          <th style="text-align:right">Overdue</th>
          <th style="text-align:right">Capacity</th>
          <th style="text-align:right">Allocated</th>
          <th style="text-align:right">Utilisation</th>
          <th style="text-align:right">Avg TAT</th>
          <th style="text-align:right">Completed</th>
          <th>Status</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $w): ?>
          <tr>
            <td>
              <div style="display:flex;align-items:center;gap:10px">
                <span class="wl-bar-row__avatar" style="width:32px;height:32px;flex:0 0 32px;font-size:11px"><?= e(as_initials($w['first_name'], $w['last_name'])) ?></span>
                <div>
                  <strong><?= e($w['name']) ?></strong>
                  <div style="font-size:11px;opacity:.6"><?= e($w['email']) ?></div>
                </div>
              </div>
            </td>
            <td class="wl-table__num"><?= number_format($w['assigned_total']) ?></td>
            <td class="wl-table__num"><?= number_format($w['open_pending']) ?></td>
            <td class="wl-table__num <?= $w['overdue'] > 0 ? 'wl-overdue' : '' ?>"><?= number_format($w['overdue']) ?></td>
            <td class="wl-table__num"><?= number_format($w['capacity_hours'], 0) ?>h</td>
            <td class="wl-table__num"><?= number_format($w['allocated_hours'], 1) ?>h</td>
            <td class="wl-table__num"><?= number_format($w['utilization_pct'], 1) ?>%</td>
            <td class="wl-table__num"><?= wl_format_hours($w['avg_tat_hours']) ?></td>
            <td class="wl-table__num"><?= number_format($w['completed']) ?></td>
            <td>
              <span class="wl-pill wl-pill--<?= e($w['band']) ?>"><?= e($w['band_label']) ?></span>
              <?php if ($w['capacity_source'] === 'default'): ?>
                <span class="wl-pill wl-pill--source" title="No explicit capacity configured">default</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?>
          <tr><td colspan="10" style="text-align:center;padding:30px;opacity:.55">No assessor workload recorded.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<section class="as-card" style="margin-top:18px">
  <div class="as-card__header">
    <div><h3>Turnaround trend</h3><p>Average time from submission to assessment decision, per week.</p></div>
  </div>
  <?php if (!$trend): ?>
    <div class="as-empty" style="min-height:150px"><div class="as-empty__icon"><i class="fas fa-chart-line"></i></div><strong>Not enough data</strong><span>Turnaround trends appear after assessments are completed.</span></div>
  <?php else: ?>
    <?php
      $max = 1.0;
      foreach ($trend as $t) $max = max($max, (float)$t['avg_h']);
    ?>
    <div class="wl-trend">
      <?php foreach ($trend as $t):
        $h = (float)$t['avg_h'];
        $height = max(6, (int)round(($h / $max) * 150));
      ?>
        <div class="wl-trend__col" title="<?= e($t['week']) ?>: <?= number_format($h, 1) ?>h avg · <?= (int)$t['completed'] ?> completed">
          <div class="wl-trend__val"><?= $h > 0 ? number_format($h, 1) . 'h' : '—' ?></div>
          <div class="wl-trend__bar" style="height:<?= $height ?>px"></div>
          <div class="wl-trend__label"><?= e($t['week']) ?></div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<div class="as-security">
  <i class="fas fa-fingerprint"></i>
  <div>
    <strong>Capacity decisions are derived from live assignment data</strong>
    <span>Utilisation = allocated hours ÷ configured weekly capacity. Configure per-assessor capacity in Capacity Management to improve accuracy.</span>
  </div>
</div>

<?php require __DIR__ . '/_layout_end.php'; ?>