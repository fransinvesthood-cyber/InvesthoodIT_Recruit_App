<?php
require_once __DIR__ . '/../includes/bootstrap.php';
if (function_exists('require_any_role')) {
    require_any_role(['assessor','manager','coordinator','admin']);
} else {
    require_role('assessor');
}
$user        = current_user();
$flashes     = render_flashes();
$currentPage = 'analytics_assessor';
$pageTitle   = 'Assessor Drill-down';
require_once __DIR__ . '/_helpers.php';
require_once __DIR__ . '/analytics_helpers.php';

$conn       = Database::getConnection();
$assessorId = (int)($user['id'] ?? $user['user_id'] ?? 0);
if ($assessorId <= 0) { http_response_code(403); exit('Invalid account.'); }

$targetId = (int)($_GET['id'] ?? 0);
if ($targetId <= 0) { rubric_redirect('assessor/analytics.php'); }
$days = (int)($_GET['days'] ?? 30);
if (!in_array($days, [7,30,90,180,365], true)) $days = 30;

$grouping    = apa_resolve_grouping($conn);
$targets     = apa_targets($conn);
$targetHours = max(0, (int)ceil($targets['turnaround_days'] * 24));

/* Load the assessor */
$targetAssessor = null;
if (as_has_table($conn, 'users')) {
    $st = $conn->prepare("SELECT id, first_name, last_name, email FROM users WHERE id = ? LIMIT 1");
    $st->bind_param('i', $targetId);
    $st->execute();
    $targetAssessor = $st->get_result()->fetch_assoc() ?: null;
    $st->close();
}
if (!$targetAssessor) { rubric_redirect('assessor/analytics.php'); }

$name = trim((string)$targetAssessor['first_name'] . ' ' . (string)$targetAssessor['last_name']) ?: 'Assessor #' . $targetId;

/* Filtered views for this assessor */
$workload  = apa_workload_summary($conn, [$targetId], $grouping, null, null);
$ageing    = apa_ageing_buckets($conn, [$targetId], $grouping, null, null, $targetHours);
$turnRows  = apa_team_turnaround_rows($conn, $grouping, null, null, $days);
$appeals   = apa_appeals_stats($conn, [$targetId]);

$w = $workload[$targetId] ?? [];
$a = $ageing[$targetId]   ?? ['0-1'=>0,'1-3'=>0,'3-7'=>0,'7+'=>0,'overdue'=>0];
$ap = $appeals[$targetId] ?? [];

$hours = [];
foreach ($turnRows as $r) if ($r['assessor_id'] === $targetId) $hours[] = $r['hours'];
$avg    = $hours ? array_sum($hours) / count($hours) : null;
$med    = apa_median($hours);
$p95    = apa_percentile($hours, 95);
$onTime = 0; foreach ($hours as $h) if ($h <= $targetHours) $onTime++;
$onTimePct = $hours ? ($onTime / count($hours)) * 100 : null;

$comp = (int)($w['competent'] ?? 0);
$nyc  = (int)($w['nyc'] ?? 0);
$completed = $comp + $nyc;
$passRate = $completed > 0 ? ($comp / $completed) * 100 : null;
$moderated = (int)($w['moderated'] ?? 0);
$overridden = (int)($w['overridden'] ?? 0);
$overridePct = $moderated > 0 ? ($overridden / $moderated) * 100 : null;
$apTotal = (int)($ap['appeals'] ?? 0);
$apOver  = (int)($ap['overturned'] ?? 0);
$apOverPct = $apTotal > 0 ? ($apOver / $apTotal) * 100 : null;

$oldest = !empty($w['oldest_pending_at'])
    ? max(0, (time() - strtotime($w['oldest_pending_at'])) / 3600) : null;

/* Recent attempts (last 20) */
$recent = [];
if (as_has_table($conn, 'assessment_attempts')) {
    $st = $conn->prepare("SELECT aa.id, aa.attempt_number, aa.status, aa.assessor_result,
                                 aa.moderator_result, aa.moderation_status,
                                 aa.submitted_at, aa.assessed_at,
                                 u.first_name, u.last_name,
                                 ao.code outcome_code, ao.title outcome_title
                          FROM assessment_attempts aa
                          JOIN users u ON u.id = aa.participant_id
                          LEFT JOIN assessment_outcomes ao ON ao.id = aa.outcome_id
                          WHERE aa.assessor_id = ?
                          ORDER BY aa.id DESC LIMIT 20");
    $st->bind_param('i', $targetId);
    $st->execute();
    $res = $st->get_result();
    while ($row = $res->fetch_assoc()) $recent[] = $row;
    $st->close();
}

require __DIR__ . '/_layout_start.php';
?>
<style>
.apd-hero { background:linear-gradient(135deg,#1a56db 0%,#4f46e5 100%); color:#fff; padding:24px 28px; border-radius:18px; margin-bottom:20px; }
.apd-hero h2 { margin:0 0 4px; font-size:22px; }
.apd-hero p  { margin:0; opacity:.85; font-size:13px; }
.apd-kpis { display:grid; grid-template-columns:repeat(auto-fit,minmax(160px,1fr)); gap:12px; margin-bottom:20px; }
.apd-kpi { padding:14px 16px; border-radius:14px; background:rgba(127,127,127,.04); border:1px solid rgba(127,127,127,.1); }
.apd-kpi__label { font-size:11px; letter-spacing:.05em; text-transform:uppercase; opacity:.65; font-weight:700; margin-bottom:4px; }
.apd-kpi__value { font-size:22px; font-weight:800; line-height:1.1; }
.apd-kpi__sub   { font-size:11px; opacity:.65; margin-top:3px; }
.apd-kpi--ok   { border-color:rgba(22,163,74,.35);  background:rgba(22,163,74,.06); }
.apd-kpi--warn { border-color:rgba(217,119,6,.35);  background:rgba(217,119,6,.06); }
.apd-kpi--bad  { border-color:rgba(220,38,38,.35);  background:rgba(220,38,38,.06); }
.apd-block { background:rgba(127,127,127,.02); border:1px solid rgba(127,127,127,.14); border-radius:16px; padding:18px 20px; margin-bottom:20px; }
.apd-block h3 { margin:0 0 10px; font-size:16px; }
.apd-row { display:grid; grid-template-columns:repeat(auto-fit,minmax(120px,1fr)); gap:10px; }
.apd-cell { padding:12px; border-radius:12px; background:rgba(127,127,127,.04); text-align:center; }
.apd-cell strong { display:block; font-size:20px; font-weight:800; line-height:1.1; }
.apd-cell span { font-size:11px; text-transform:uppercase; letter-spacing:.05em; opacity:.65; }
.apd-cell--warn { background:rgba(217,119,6,.08); }
.apd-cell--bad  { background:rgba(220,38,38,.08); }
.apd-table { width:100%; border-collapse:collapse; font-size:13px; }
.apd-table th { text-align:left; font-size:11px; text-transform:uppercase; letter-spacing:.05em; opacity:.7; padding:10px 12px; border-bottom:1px solid rgba(127,127,127,.14); background:rgba(127,127,127,.05); }
.apd-table td { padding:10px 12px; border-bottom:1px solid rgba(127,127,127,.08); }
.apd-table tr:last-child td { border-bottom:0; }
.apd-table .apa-num { text-align:right; }
.apd-badge { display:inline-block; padding:2px 8px; border-radius:999px; font-size:11px; font-weight:700; background:rgba(127,127,127,.1); }
.apd-badge--ok { background:rgba(22,163,74,.14); color:#166534; }
.apd-badge--warn { background:rgba(217,119,6,.14); color:#92400e; }
.apd-badge--bad { background:rgba(220,38,38,.14); color:#991b1b; }
</style>

<div class="apd-hero">
  <h2><i class="fas fa-user-check"></i> <?=e($name)?></h2>
  <p><?=e($targetAssessor['email'] ?? '')?> · Look-back window: <?=number_format($days)?> days · Targets: TAT ≤ <?=number_format($targets['turnaround_days'],1)?>d</p>
</div>

<section class="apd-kpis">
  <div class="apd-kpi <?=$w['open_pending'] ?? 0 > 0 ? 'apd-kpi--warn' : ''?>">
    <div class="apd-kpi__label">Open pending</div>
    <div class="apd-kpi__value"><?=number_format((int)($w['open_pending'] ?? 0))?></div>
    <div class="apd-kpi__sub">awaiting action</div>
  </div>
  <div class="apd-kpi">
    <div class="apd-kpi__label">Completed</div>
    <div class="apd-kpi__value"><?=number_format($completed)?></div>
    <div class="apd-kpi__sub"><?=number_format($comp)?> C / <?=number_format($nyc)?> NYC</div>
  </div>
  <div class="apd-kpi <?=$passRate!==null && $passRate>=60 ? 'apd-kpi--ok' : 'apd-kpi--warn'?>">
    <div class="apd-kpi__label">Pass rate</div>
    <div class="apd-kpi__value"><?=apa_format_pct($passRate)?></div>
    <div class="apd-kpi__sub">of completed outcomes</div>
  </div>
  <div class="apd-kpi <?=$avg!==null && $avg<=$targetHours ? 'apd-kpi--ok' : 'apd-kpi--warn'?>">
    <div class="apd-kpi__label">Avg turnaround</div>
    <div class="apd-kpi__value"><?=apa_format_duration($avg)?></div>
    <div class="apd-kpi__sub">median <?=apa_format_duration($med)?> · p95 <?=apa_format_duration($p95)?></div>
  </div>
  <div class="apd-kpi <?=$onTimePct!==null && $onTimePct>=80 ? 'apd-kpi--ok' : 'apd-kpi--warn'?>">
    <div class="apd-kpi__label">On-time</div>
    <div class="apd-kpi__value"><?=apa_format_pct($onTimePct)?></div>
    <div class="apd-kpi__sub">within target</div>
  </div>
  <div class="apd-kpi <?=$overridePct===null ? '' : ($overridePct<=15?'apd-kpi--ok':'apd-kpi--bad')?>">
    <div class="apd-kpi__label">Mod. override</div>
    <div class="apd-kpi__value"><?=apa_format_pct($overridePct)?></div>
    <div class="apd-kpi__sub"><?=number_format($overridden)?> / <?=number_format($moderated)?> moderated</div>
  </div>
  <div class="apd-kpi <?=$apOverPct===null ? '' : ($apOverPct<=30?'apd-kpi--ok':'apd-kpi--bad')?>">
    <div class="apd-kpi__label">Appeals overturned</div>
    <div class="apd-kpi__value"><?=apa_format_pct($apOverPct)?></div>
    <div class="apd-kpi__sub"><?=number_format($apOver)?> / <?=number_format($apTotal)?> appeals</div>
  </div>
  <div class="apd-kpi <?=$oldest!==null && $oldest>$targetHours ? 'apd-kpi--bad' : ''?>">
    <div class="apd-kpi__label">Oldest pending</div>
    <div class="apd-kpi__value"><?=apa_format_duration($oldest)?></div>
    <div class="apd-kpi__sub"><?=number_format((int)($a['overdue'] ?? 0))?> overdue</div>
  </div>
</section>

<section class="apd-block">
  <h3><i class="fas fa-hourglass-half"></i> Ageing of open assessments</h3>
  <div class="apd-row">
    <div class="apd-cell"><strong><?=number_format((int)($a['0-1'] ?? 0))?></strong><span>0–1 day</span></div>
    <div class="apd-cell"><strong><?=number_format((int)($a['1-3'] ?? 0))?></strong><span>1–3 days</span></div>
    <div class="apd-cell apd-cell--warn"><strong><?=number_format((int)($a['3-7'] ?? 0))?></strong><span>3–7 days</span></div>
    <div class="apd-cell apd-cell--bad"><strong><?=number_format((int)($a['7+'] ?? 0))?></strong><span>7+ days</span></div>
  </div>
</section>

<section class="apd-block">
  <h3><i class="fas fa-clock-rotate-left"></i> Recent attempts</h3>
  <?php if (!$recent): ?>
    <p style="opacity:.65;font-size:13px">No attempts assigned yet.</p>
  <?php else: ?>
    <div style="overflow-x:auto;border-radius:12px;border:1px solid rgba(127,127,127,.12)">
      <table class="apd-table">
        <thead>
          <tr>
            <th>Participant</th>
            <th>Outcome</th>
            <th class="apa-num">Attempt</th>
            <th>Status</th>
            <th>Result</th>
            <th>Moderation</th>
            <th class="apa-num">Submitted</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($recent as $r):
          $pname = trim((string)$r['first_name'] . ' ' . (string)$r['last_name']) ?: 'Participant';
          $resultCls = $r['assessor_result'] === 'competent' ? 'apd-badge--ok'
                     : ($r['assessor_result'] === 'not_yet_competent' ? 'apd-badge--bad' : '');
          $modCls = empty($r['moderator_result']) ? '' : (($r['moderator_result'] ?? '') === ($r['assessor_result'] ?? '') ? 'apd-badge--ok' : 'apd-badge--bad');
        ?>
          <tr>
            <td><strong><?=e($pname)?></strong></td>
            <td><?=e($r['outcome_code'] ?? '')?> — <?=e($r['outcome_title'] ?? '')?></td>
            <td class="apa-num"><?=(int)$r['attempt_number']?></td>
            <td><span class="apd-badge"><?=e(as_label($r['status'] ?? ''))?></span></td>
            <td><span class="apd-badge <?=$resultCls?>"><?=e(as_label($r['assessor_result'] ?? 'pending'))?></span></td>
            <td><span class="apd-badge <?=$modCls?>"><?=e(as_label($r['moderator_result'] ?? '—'))?></span></td>
            <td class="apa-num"><?=!empty($r['submitted_at']) ? e(as_datetime($r['submitted_at'])) : '—'?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<p style="text-align:right;margin-top:8px">
  <a class="as-link" href="<?=url('assessor/analytics.php?days='.$days)?>"><i class="fas fa-arrow-left"></i> Back to overview</a>
</p>

<?php require __DIR__ . '/_layout_end.php'; ?>