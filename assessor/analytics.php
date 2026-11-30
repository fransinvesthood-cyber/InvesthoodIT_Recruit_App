<?php
require_once __DIR__ . '/../includes/bootstrap.php';

/* Auth — matches dashboard.php exactly so it can never fail where the
   dashboard already works. Managers/coordinators can be added later by
   editing the single require_role() line below. */
require_role('assessor');

$user        = current_user();
$flashes     = render_flashes();
$currentPage = 'analytics';
$pageTitle   = 'Assessor Performance Analytics';
require_once __DIR__ . '/_helpers.php';
require_once __DIR__ . '/analytics_helpers.php';

$conn       = Database::getConnection();
$assessorId = (int)($user['id'] ?? $user['user_id'] ?? 0);
if ($assessorId <= 0) { http_response_code(403); exit('Invalid account.'); }

$first = trim((string)($user['first_name'] ?? 'Assessor'));
if ($first === '') $first = 'Assessor';

/* ---- Initialize every render variable with safe defaults --------------- */
$programmeId = (int)($_GET['programme_id'] ?? 0) ?: null;
$cohortId    = (int)($_GET['cohort_id']    ?? 0) ?: null;
$days        = (int)($_GET['days'] ?? 30);
if (!in_array($days, [7,30,90,180,365], true)) $days = 30;

$grouping    = ['attempt_programme'=>false,'attempt_cohort'=>false,'outcome_programme'=>false,'outcome_cohort'=>false];
$targets     = ['turnaround_days'=>3.0,'pass_rate_pct'=>null,'moderation_override_pct'=>null,'backlog_max'=>20];
$targetHours = 72;
$canProgramme = false;
$canCohort    = false;
$rows         = [];
$flags        = [];
$teamAvg = $teamMed = $teamP95 = null;
$teamOnTimePct = null;
$teamComp = 0; $teamNyc = 0;
$teamPassRate = null;
$totalOpen = 0; $totalOverdue = 0;
$activeAssessors = 0;
$breakdown    = ['rows'=>[], 'group_label'=>'outcome'];
$progNames    = [];
$outcomeNames = [];
$apaError     = null;

/* ---- Try to compute analytics, catch anything to avoid blank page ----- */
try {
    $grouping     = apa_resolve_grouping($conn);
    $targets      = apa_targets($conn);
    $targetHours  = max(0, (int)ceil($targets['turnaround_days'] * 24));
    $canProgramme = $grouping['attempt_programme'] || $grouping['outcome_programme'];
    $canCohort    = $grouping['attempt_cohort']    || $grouping['outcome_cohort'];

    $directory   = apa_get_assessors($conn);
    $assessorIds = array_keys($directory);
    if (!$assessorIds) $assessorIds = [$assessorId];

    $workload     = apa_workload_summary($conn, $assessorIds, $grouping, $programmeId, $cohortId);
    $ageing       = apa_ageing_buckets($conn, $assessorIds, $grouping, $programmeId, $cohortId, $targetHours);
    $turnRows     = apa_team_turnaround_rows($conn, $grouping, $programmeId, $cohortId, $days);
    $appeals      = apa_appeals_stats($conn, $assessorIds);
    $breakdown    = apa_programme_breakdown($conn, $assessorIds, $grouping, $programmeId, $cohortId, $days);
    $progNames    = apa_programme_names($conn);
    $outcomeNames = apa_outcome_names($conn);

    $hoursBy = [];
    foreach ($turnRows as $r) $hoursBy[$r['assessor_id']][] = $r['hours'];

    $allHours = [];
    foreach ($directory as $id => $u) {
        $w = $workload[$id] ?? [];
        $a = $ageing[$id]   ?? ['0-1'=>0,'1-3'=>0,'3-7'=>0,'7+'=>0,'overdue'=>0];
        $hours = $hoursBy[$id] ?? [];

        $open      = (int)($w['open_pending'] ?? 0);
        $comp      = (int)($w['competent'] ?? 0);
        $nyc       = (int)($w['nyc'] ?? 0);
        $completed = $comp + $nyc;
        $moderated = (int)($w['moderated'] ?? 0);
        $overridden = (int)($w['overridden'] ?? 0);

        $avg = $hours ? array_sum($hours) / count($hours) : null;
        $med = apa_median($hours);
        $p95 = apa_percentile($hours, 95);
        $onTime = 0;
        foreach ($hours as $h) { if ($h <= $targetHours) $onTime++; }
        $onTimePct   = $hours ? ($onTime / count($hours)) * 100 : null;
        $passRate    = $completed > 0 ? ($comp / $completed) * 100 : null;
        $overridePct = $moderated > 0 ? ($overridden / $moderated) * 100 : null;

        $ap = $appeals[$id] ?? [];
        $apTotal   = (int)($ap['appeals'] ?? 0);
        $apOver    = (int)($ap['overturned'] ?? 0);
        $apOverPct = $apTotal > 0 ? ($apOver / $apTotal) * 100 : null;

        $oldest = !empty($w['oldest_pending_at'])
                ? max(0, (time() - strtotime($w['oldest_pending_at'])) / 3600)
                : null;

        $name = trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? ''));
        if ($name === '') $name = 'Assessor #' . $id;

        $rows[] = [
            'id' => $id, 'name' => $name, 'email' => $u['email'] ?? '',
            'total' => (int)($w['total'] ?? 0), 'open_pending' => $open,
            'awaiting_review' => (int)($w['awaiting_review'] ?? 0),
            'in_review' => (int)($w['in_review'] ?? 0),
            'awaiting_moderation' => (int)($w['awaiting_moderation'] ?? 0),
            'completed' => $completed, 'competent' => $comp, 'nyc' => $nyc,
            'pass_rate' => $passRate,
            'avg_turnaround_h' => $avg, 'median_turnaround_h' => $med, 'p95_turnaround_h' => $p95,
            'on_time_pct' => $onTimePct,
            'oldest_pending_h' => $oldest,
            'overdue' => (int)($a['overdue'] ?? 0),
            'ageing' => $a,
            'moderated' => $moderated, 'overridden' => $overridden, 'override_pct' => $overridePct,
            'appeals' => $apTotal, 'appeals_overturned' => $apOver, 'overturn_pct' => $apOverPct,
        ];

        $allHours = array_merge($allHours, $hours);
        $teamComp += $comp; $teamNyc += $nyc;
        $totalOpen    += $open;
        $totalOverdue += (int)($a['overdue'] ?? 0);

        if ($oldest !== null && $oldest > $targetHours) {
            $flags[] = ['type'=>'warn','assessor_id'=>$id,
                'title'=> $name . ' — overdue assessment',
                'detail'=> 'Oldest pending attempt is ' . apa_format_duration($oldest) . ' old (target ' . number_format($targets['turnaround_days'],1) . 'd).'];
        }
        if ($overridePct !== null && $targets['moderation_override_pct'] !== null && $overridePct > $targets['moderation_override_pct']) {
            $flags[] = ['type'=>'bad','assessor_id'=>$id,
                'title'=> $name . ' — high moderation override rate',
                'detail'=> apa_format_pct($overridePct) . ' of moderated attempts were overridden (target ≤ ' . apa_format_pct($targets['moderation_override_pct']) . ').'];
        }
        if ($apOverPct !== null && $apOverPct > 30) {
            $flags[] = ['type'=>'bad','assessor_id'=>$id,
                'title'=> $name . ' — elevated appeal overturn rate',
                'detail'=> apa_format_pct($apOverPct) . ' of appeals overturned (' . $apOver . ' of ' . $apTotal . ').'];
        }
    }

    usort($rows, function ($a, $b) { return $b['open_pending'] <=> $a['open_pending']; });

    $teamAvg  = $allHours ? array_sum($allHours) / count($allHours) : null;
    $teamMed  = apa_median($allHours);
    $teamP95  = apa_percentile($allHours, 95);
    $teamOnTime = 0;
    foreach ($allHours as $h) { if ($h <= $targetHours) $teamOnTime++; }
    $teamOnTimePct = $allHours ? ($teamOnTime / count($allHours)) * 100 : null;
    $teamPassRate  = ($teamComp + $teamNyc) > 0 ? ($teamComp / ($teamComp + $teamNyc)) * 100 : null;
    $activeAssessors = count(array_filter($rows, function ($r) { return $r['total'] > 0; }));
} catch (Throwable $e) {
    $apaError = $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
    error_log('[analytics.php] ' . $apaError);
}

require __DIR__ . '/_layout_start.php';
?>
<style>
.apa-hero { background:linear-gradient(135deg,#1a56db 0%,#4f46e5 100%); color:#fff; padding:26px 28px; border-radius:18px; margin-bottom:20px; display:flex; justify-content:space-between; align-items:center; gap:20px; flex-wrap:wrap; }
.apa-hero h2 { margin:0 0 6px; font-size:22px; font-weight:800; }
.apa-hero p  { margin:0; opacity:.85; font-size:14px; }
.apa-filter { display:flex; gap:12px; flex-wrap:wrap; align-items:flex-end; padding:14px 16px; border-radius:14px; background:rgba(127,127,127,.05); margin-bottom:20px; }
.apa-filter label { display:flex; flex-direction:column; gap:5px; font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.05em; opacity:.75; }
.apa-filter select, .apa-filter input { padding:8px 10px; border-radius:8px; border:1px solid rgba(127,127,127,.25); background:transparent; color:inherit; font:inherit; font-size:13px; min-width:150px; }
.apa-filter button { padding:9px 14px; border-radius:8px; border:1px solid #1a56db; background:#1a56db; color:#fff; font-weight:700; cursor:pointer; font-size:13px; }
.apa-kpis { display:grid; grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); gap:14px; margin-bottom:20px; }
.apa-kpi { padding:16px; border-radius:16px; background:rgba(127,127,127,.04); border:1px solid rgba(127,127,127,.1); }
.apa-kpi__label { font-size:11px; letter-spacing:.06em; text-transform:uppercase; opacity:.65; font-weight:700; margin-bottom:6px; }
.apa-kpi__value { font-size:24px; font-weight:800; line-height:1.1; }
.apa-kpi__sub   { font-size:11px; opacity:.65; margin-top:4px; }
.apa-kpi--ok   { border-color:rgba(22,163,74,.35);  background:rgba(22,163,74,.06); }
.apa-kpi--warn { border-color:rgba(217,119,6,.35);  background:rgba(217,119,6,.06); }
.apa-kpi--bad  { border-color:rgba(220,38,38,.35);  background:rgba(220,38,38,.06); }
.apa-block { background:rgba(127,127,127,.02); border:1px solid rgba(127,127,127,.14); border-radius:16px; padding:18px 20px; margin-bottom:20px; }
.apa-block h3 { margin:0 0 6px; font-size:16px; }
.apa-block p.hint { margin:0 0 14px; font-size:13px; opacity:.68; }
.apa-table-wrap { overflow-x:auto; border-radius:12px; border:1px solid rgba(127,127,127,.12); }
.apa-table { width:100%; border-collapse:collapse; font-size:13px; }
.apa-table th { text-align:left; font-size:11px; text-transform:uppercase; letter-spacing:.05em; opacity:.7; padding:11px 14px; border-bottom:1px solid rgba(127,127,127,.14); background:rgba(127,127,127,.05); white-space:nowrap; }
.apa-table td { padding:11px 14px; border-bottom:1px solid rgba(127,127,127,.08); vertical-align:middle; }
.apa-table tr:last-child td { border-bottom:0; }
.apa-table tr:hover td { background:rgba(127,127,127,.03); }
.apa-table__name { font-weight:700; }
.apa-table__name a { color:inherit; text-decoration:none; }
.apa-table__name a:hover { text-decoration:underline; }
.apa-table__name small { display:block; font-size:11px; opacity:.6; font-weight:400; margin-top:2px; }
.apa-num { text-align:right; font-variant-numeric:tabular-nums; }
.apa-badge { display:inline-block; padding:3px 8px; border-radius:999px; font-size:11px; font-weight:700; background:rgba(127,127,127,.1); }
.apa-badge--ok   { background:rgba(22,163,74,.14);  color:#166534; }
.apa-badge--warn { background:rgba(217,119,6,.14);  color:#92400e; }
.apa-badge--bad  { background:rgba(220,38,38,.14);  color:#991b1b; }
.apa-bars { display:flex; flex-direction:column; gap:4px; }
.apa-bar { display:flex; align-items:center; gap:12px; padding:7px 0; border-bottom:1px solid rgba(127,127,127,.06); }
.apa-bar:last-child { border-bottom:0; }
.apa-bar__label { min-width:170px; font-size:12px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.apa-bar__track { flex:1; height:8px; border-radius:999px; background:rgba(127,127,127,.1); overflow:hidden; }
.apa-bar__fill  { height:100%; border-radius:999px; background:#1a56db; }
.apa-bar__fill--ok   { background:#16a34a; }
.apa-bar__fill--warn { background:#d97706; }
.apa-bar__fill--bad  { background:#dc2626; }
.apa-bar__value { min-width:64px; text-align:right; font-size:12px; font-variant-numeric:tabular-nums; font-weight:700; }
.apa-flags { display:flex; flex-direction:column; gap:10px; }
.apa-flag { display:flex; gap:12px; padding:12px 14px; border-radius:12px; background:rgba(127,127,127,.04); border-left:4px solid #d97706; }
.apa-flag--bad { border-left-color:#dc2626; }
.apa-flag__icon { width:32px; height:32px; border-radius:50%; background:rgba(217,119,6,.14); color:#92400e; display:grid; place-items:center; font-size:13px; flex-shrink:0; }
.apa-flag--bad .apa-flag__icon { background:rgba(220,38,38,.14); color:#991b1b; }
.apa-flag__body strong { display:block; font-size:13px; margin-bottom:2px; }
.apa-flag__body span { font-size:12px; opacity:.72; }
.apa-flag__body a { color:inherit; text-decoration:underline; }
.apa-ageing { display:grid; grid-template-columns:repeat(auto-fit,minmax(130px,1fr)); gap:10px; }
.apa-ageing__cell { padding:12px; border-radius:12px; background:rgba(127,127,127,.04); text-align:center; }
.apa-ageing__cell strong { display:block; font-size:22px; font-weight:800; line-height:1.1; }
.apa-ageing__cell span { font-size:11px; text-transform:uppercase; letter-spacing:.05em; opacity:.65; }
.apa-ageing__cell--warn { background:rgba(217,119,6,.08); }
.apa-ageing__cell--bad  { background:rgba(220,38,38,.08); }
body.dark-mode .apa-kpi, html[data-theme="dark"] .apa-kpi,
body.dark-mode .apa-block, html[data-theme="dark"] .apa-block { background:rgba(255,255,255,.02); }
</style>

<?php if ($apaError !== null): ?>
  <div class="as-card">
    <div class="as-empty" style="padding:32px">
      <div class="as-empty__icon"><i class="fas fa-triangle-exclamation"></i></div>
      <strong>Analytics could not be computed</strong>
      <span style="max-width:560px"><?=e($apaError)?></span>
      <span style="font-size:11px;margin-top:10px;opacity:.7">
        Check <code>error_log</code> for details. If the module is new, confirm
        <code>sql/analytics_module.sql</code> has been applied and that the
        <code>assessment_attempts</code> table has the expected columns.
      </span>
    </div>
  </div>
<?php else: ?>

<div class="apa-hero">
  <div>
    <h2><i class="fas fa-chart-line"></i> Assessor Performance &amp; Quality Analytics</h2>
    <p>Workload, turnaround, scoring patterns and quality signals across your assessor team.</p>
  </div>
  <div style="text-align:right;font-size:12px;opacity:.85">
    Targets: turnaround ≤ <?=number_format($targets['turnaround_days'], 1)?>d
    · pass <?=$targets['pass_rate_pct'] !== null ? '≥ '.apa_format_pct($targets['pass_rate_pct']) : 'n/a'?>
    · override <?=$targets['moderation_override_pct'] !== null ? '≤ '.apa_format_pct($targets['moderation_override_pct']) : 'n/a'?>
  </div>
</div>

<form class="apa-filter" method="get">
  <?php if ($canProgramme): ?>
  <label>Programme
    <select name="programme_id">
      <option value="0">All programmes</option>
      <?php foreach ($progNames as $id => $n): ?>
        <option value="<?=(int)$id?>" <?=$programmeId === (int)$id ? 'selected' : ''?>><?=e($n)?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <?php endif; ?>
  <?php if ($canCohort): ?>
  <label>Cohort ID
    <input type="number" name="cohort_id" min="0" value="<?=(int)$cohortId?>">
  </label>
  <?php endif; ?>
  <label>Look-back window
    <select name="days">
      <?php foreach ([7=>'Last 7 days',30=>'Last 30 days',90=>'Last 90 days',180=>'Last 180 days',365=>'Last 365 days'] as $v=>$l): ?>
        <option value="<?=$v?>" <?=$days===$v?'selected':''?>><?=e($l)?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <button type="submit"><i class="fas fa-filter"></i> Apply</button>
  <a href="<?=url('assessor/analytics.php')?>" style="align-self:center;font-size:12px;color:inherit;text-decoration:underline">Reset</a>
</form>

<section class="apa-kpis">
  <div class="apa-kpi">
    <div class="apa-kpi__label">Active assessors</div>
    <div class="apa-kpi__value"><?=number_format($activeAssessors)?></div>
    <div class="apa-kpi__sub">of <?=number_format(count($rows))?> in scope</div>
  </div>
  <div class="apa-kpi <?=$totalOpen>0?'apa-kpi--warn':''?>">
    <div class="apa-kpi__label">Open pending</div>
    <div class="apa-kpi__value"><?=number_format($totalOpen)?></div>
    <div class="apa-kpi__sub">awaiting assessor action</div>
  </div>
  <div class="apa-kpi <?=$totalOverdue>0?'apa-kpi--bad':'apa-kpi--ok'?>">
    <div class="apa-kpi__label">Overdue (&gt; <?=number_format($targets['turnaround_days'],1)?>d)</div>
    <div class="apa-kpi__value"><?=number_format($totalOverdue)?></div>
    <div class="apa-kpi__sub">breaching SLA</div>
  </div>
  <div class="apa-kpi <?=$teamAvg !== null && $teamAvg > $targetHours ? 'apa-kpi--warn' : 'apa-kpi--ok'?>">
    <div class="apa-kpi__label">Avg turnaround</div>
    <div class="apa-kpi__value"><?=apa_format_duration($teamAvg)?></div>
    <div class="apa-kpi__sub">median <?=apa_format_duration($teamMed)?> · p95 <?=apa_format_duration($teamP95)?></div>
  </div>
  <div class="apa-kpi <?=$teamOnTimePct !== null && $teamOnTimePct >= 80 ? 'apa-kpi--ok' : 'apa-kpi--warn'?>">
    <div class="apa-kpi__label">On-time rate</div>
    <div class="apa-kpi__value"><?=apa_format_pct($teamOnTimePct)?></div>
    <div class="apa-kpi__sub">within <?=number_format($targets['turnaround_days'],1)?> day target</div>
  </div>
  <div class="apa-kpi">
    <div class="apa-kpi__label">Team pass rate</div>
    <div class="apa-kpi__value"><?=apa_format_pct($teamPassRate)?></div>
    <div class="apa-kpi__sub"><?=number_format($teamComp + $teamNyc)?> assessed outcomes</div>
  </div>
</section>

<section class="apa-block">
  <h3><i class="fas fa-list-check"></i> Team workload &amp; turnaround</h3>
  <p class="hint">Click an assessor to drill into their individual performance, quality signals and outstanding items.</p>
  <?php if (!$rows): ?>
    <p class="hint">No assessors in scope for the selected filters.</p>
  <?php else: ?>
  <div class="apa-table-wrap">
    <table class="apa-table">
      <thead>
        <tr>
          <th>Assessor</th><th class="apa-num">Open</th><th class="apa-num">In review</th>
          <th class="apa-num">Await. mod.</th><th class="apa-num">Completed</th>
          <th class="apa-num">Pass rate</th><th class="apa-num">Avg TAT</th>
          <th class="apa-num">Median</th><th class="apa-num">P95</th>
          <th class="apa-num">On-time</th><th class="apa-num">Overdue</th>
          <th class="apa-num">Override</th><th></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $r):
        $passCls = $r['pass_rate'] === null ? '' : ($r['pass_rate'] >= 60 ? 'apa-badge--ok' : 'apa-badge--warn');
        $onCls   = $r['on_time_pct'] === null ? '' : ($r['on_time_pct'] >= 80 ? 'apa-badge--ok' : 'apa-badge--warn');
        $odCls   = $r['overdue'] > 0 ? 'apa-badge--bad' : 'apa-badge--ok';
        $ovCls   = $r['override_pct'] === null ? '' : ($r['override_pct'] <= 15 ? 'apa-badge--ok' : 'apa-badge--bad');
      ?>
        <tr>
          <td class="apa-table__name">
            <a href="<?=url('assessor/analytics_assessor.php?id='.(int)$r['id'].'&days='.$days)?>"><?=e($r['name'])?></a>
            <small><?=e($r['email'])?></small>
          </td>
          <td class="apa-num"><span class="apa-badge <?=$r['open_pending']>0?'apa-badge--warn':''?>"><?=number_format($r['open_pending'])?></span></td>
          <td class="apa-num"><?=number_format($r['in_review'])?></td>
          <td class="apa-num"><?=number_format($r['awaiting_moderation'])?></td>
          <td class="apa-num"><?=number_format($r['completed'])?></td>
          <td class="apa-num"><span class="apa-badge <?=$passCls?>"><?=apa_format_pct($r['pass_rate'])?></span></td>
          <td class="apa-num"><?=apa_format_duration($r['avg_turnaround_h'])?></td>
          <td class="apa-num"><?=apa_format_duration($r['median_turnaround_h'])?></td>
          <td class="apa-num"><?=apa_format_duration($r['p95_turnaround_h'])?></td>
          <td class="apa-num"><span class="apa-badge <?=$onCls?>"><?=apa_format_pct($r['on_time_pct'])?></span></td>
          <td class="apa-num"><span class="apa-badge <?=$odCls?>"><?=number_format($r['overdue'])?></span></td>
          <td class="apa-num"><span class="apa-badge <?=$ovCls?>"><?=apa_format_pct($r['override_pct'])?></span></td>
          <td style="text-align:right;white-space:nowrap">
            <a class="as-link" href="<?=url('assessor/analytics_assessor.php?id='.(int)$r['id'].'&days='.$days)?>">Drill down <i class="fas fa-arrow-right"></i></a>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(360px,1fr));gap:20px;margin-bottom:20px">
  <section class="apa-block" style="margin-bottom:0">
    <h3><i class="fas fa-clock"></i> Average turnaround by assessor</h3>
    <p class="hint">Lower is faster. Green ≤ <?=number_format($targets['turnaround_days'],1)?>d, amber ≤ 2× target, red beyond.</p>
    <div class="apa-bars">
      <?php
      $byTurn = array_filter($rows, function ($r) { return $r['avg_turnaround_h'] !== null; });
      usort($byTurn, function ($a, $b) { return $a['avg_turnaround_h'] <=> $b['avg_turnaround_h']; });
      $maxTurn = 0.0; foreach ($byTurn as $r) { $maxTurn = max($maxTurn, $r['avg_turnaround_h']); }
      foreach ($byTurn as $r):
        $pct = $maxTurn > 0 ? ($r['avg_turnaround_h'] / $maxTurn) * 100 : 0;
        $fill = $r['avg_turnaround_h'] <= $targetHours ? 'ok'
              : ($r['avg_turnaround_h'] <= $targetHours * 2 ? 'warn' : 'bad');
      ?>
        <div class="apa-bar">
          <div class="apa-bar__label" title="<?=e($r['name'])?>"><?=e($r['name'])?></div>
          <div class="apa-bar__track"><div class="apa-bar__fill apa-bar__fill--<?=$fill?>" style="width:<?=number_format($pct,1,'.','')?>%"></div></div>
          <div class="apa-bar__value"><?=apa_format_duration($r['avg_turnaround_h'])?></div>
        </div>
      <?php endforeach; ?>
      <?php if (!$byTurn): ?><p class="hint">No completed assessments in the selected window.</p><?php endif; ?>
    </div>
  </section>

  <section class="apa-block" style="margin-bottom:0">
    <h3><i class="fas fa-chart-simple"></i> Pass-rate pattern by assessor</h3>
    <p class="hint">Detect outliers vs the team mean (<?=apa_format_pct($teamPassRate)?>).</p>
    <div class="apa-bars">
      <?php
      $byPass = array_filter($rows, function ($r) { return $r['pass_rate'] !== null; });
      usort($byPass, function ($a, $b) { return $b['pass_rate'] <=> $a['pass_rate']; });
      foreach ($byPass as $r):
        $fill = $r['pass_rate'] >= 60 ? 'ok' : ($r['pass_rate'] >= 40 ? 'warn' : 'bad');
      ?>
        <div class="apa-bar">
          <div class="apa-bar__label"><?=e($r['name'])?></div>
          <div class="apa-bar__track"><div class="apa-bar__fill apa-bar__fill--<?=$fill?>" style="width:<?=number_format($r['pass_rate'],1,'.','')?>%"></div></div>
          <div class="apa-bar__value"><?=apa_format_pct($r['pass_rate'])?></div>
        </div>
      <?php endforeach; ?>
      <?php if (!$byPass): ?><p class="hint">No completed outcomes yet.</p><?php endif; ?>
    </div>
  </section>
</div>

<section class="apa-block">
  <h3><i class="fas fa-hourglass-half"></i> Ageing of open assessments</h3>
  <p class="hint">How long submissions have been waiting for assessor action across the team.</p>
  <?php
  $ageTotals = ['0-1'=>0,'1-3'=>0,'3-7'=>0,'7+'=>0];
  foreach ($rows as $r) { foreach ($ageTotals as $k => $_) { $ageTotals[$k] += (int)($r['ageing'][$k] ?? 0); } }
  ?>
  <div class="apa-ageing">
    <div class="apa-ageing__cell"><strong><?=number_format($ageTotals['0-1'])?></strong><span>0–1 day</span></div>
    <div class="apa-ageing__cell"><strong><?=number_format($ageTotals['1-3'])?></strong><span>1–3 days</span></div>
    <div class="apa-ageing__cell apa-ageing__cell--warn"><strong><?=number_format($ageTotals['3-7'])?></strong><span>3–7 days</span></div>
    <div class="apa-ageing__cell apa-ageing__cell--bad"><strong><?=number_format($ageTotals['7+'])?></strong><span>7+ days</span></div>
  </div>
</section>

<section class="apa-block">
  <h3><i class="fas fa-triangle-exclamation"></i> Quality &amp; SLA flags</h3>
  <p class="hint">Actionable signals derived from turnaround, moderation overrides and appeals.</p>
  <?php if (!$flags): ?>
    <div class="as-empty" style="padding:20px"><div class="as-empty__icon"><i class="fas fa-circle-check"></i></div><strong>No active flags</strong><span>All assessors are within their configured thresholds.</span></div>
  <?php else: ?>
    <div class="apa-flags">
      <?php foreach (array_slice($flags, 0, 15) as $f): ?>
        <div class="apa-flag apa-flag--<?=e($f['type'])?>">
          <div class="apa-flag__icon"><i class="fas <?=$f['type']==='bad'?'fa-circle-exclamation':'fa-clock'?>"></i></div>
          <div class="apa-flag__body">
            <strong><?=e($f['title'])?></strong>
            <span><?=e($f['detail'])?> — <a href="<?=url('assessor/analytics_assessor.php?id='.(int)$f['assessor_id'].'&days='.$days)?>">review</a></span>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<section class="apa-block">
  <h3><i class="fas fa-layer-group"></i> Quality by <?=e($breakdown['group_label'])?></h3>
  <p class="hint">Pass rate, moderation override rate and average turnaround grouped by <?=e($breakdown['group_label'])?>.</p>
  <?php if (!$breakdown['rows']): ?>
    <p class="hint">No data in the selected window.</p>
  <?php else: ?>
    <div class="apa-table-wrap">
      <table class="apa-table">
        <thead><tr><th><?=e(ucfirst($breakdown['group_label']))?></th><th class="apa-num">Assessed</th><th class="apa-num">Pass rate</th><th class="apa-num">Moderated</th><th class="apa-num">Overrides</th><th class="apa-num">Override %</th><th class="apa-num">Avg TAT</th></tr></thead>
        <tbody>
        <?php foreach ($breakdown['rows'] as $b):
          $completed = (int)$b['competent'] + (int)$b['nyc'];
          $passRate  = $completed > 0 ? ((int)$b['competent'] / $completed) * 100 : null;
          $mod       = (int)$b['moderated'];
          $ov        = (int)$b['overrides'];
          $ovPct     = $mod > 0 ? ($ov / $mod) * 100 : null;
          $tatH      = $b['avg_turnaround_s'] !== null ? (float)$b['avg_turnaround_s'] / 3600 : null;
          $label     = ($breakdown['group_label'] === 'programme')
              ? ($progNames[(int)$b['group_id']] ?? ('Programme #' . (int)$b['group_id']))
              : ($outcomeNames[(int)$b['group_id']] ?? ('Outcome #' . (int)$b['group_id']));
        ?>
          <tr>
            <td class="apa-table__name"><?=e($label)?></td>
            <td class="apa-num"><?=number_format($completed)?></td>
            <td class="apa-num"><span class="apa-badge <?=$passRate===null?'':($passRate>=60?'apa-badge--ok':'apa-badge--warn')?>"><?=apa_format_pct($passRate)?></span></td>
            <td class="apa-num"><?=number_format($mod)?></td>
            <td class="apa-num"><?=number_format($ov)?></td>
            <td class="apa-num"><span class="apa-badge <?=$ovPct===null?'':($ovPct<=15?'apa-badge--ok':'apa-badge--bad')?>"><?=apa_format_pct($ovPct)?></span></td>
            <td class="apa-num"><?=apa_format_duration($tatH)?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php endif; ?>
<?php require __DIR__ . '/_layout_end.php'; ?>