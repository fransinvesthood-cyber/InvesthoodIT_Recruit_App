<?php

require_once __DIR__ . '/../includes/bootstrap.php';

require_role('recruiter');

$user        = current_user();
$flashes     = render_flashes();
$currentPage = 'sla_monitoring';
$pageTitle   = 'SLA & Turnaround Monitoring';

require_once __DIR__ . '/_helpers.php';
require_once __DIR__ . '/_sla_helpers.php';

$conn = Database::getConnection();

$recruiterId = (int)($user['id'] ?? $user['user_id'] ?? 0);
if ($recruiterId <= 0) {
    http_response_code(403);
    exit('Invalid Recruiter account.');
}

$self   = url('recruiter/sla_monitoring.php');
$stages = sla_stages();

/* ==================================================================
 | Policies (and saving them)
 * ==================================================================*/

[$policies, $policiesPersisted] = sla_load_policies($conn);
$canEdit = SLA_RECRUITERS_CAN_EDIT && $policiesPersisted;
$notice  = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_policies') {
    if (!$canEdit) {
        $notice = ['ok' => false, 'msg' => 'You do not have permission to change SLA targets.'];
    } elseif (!sla_csrf_ok($_POST['csrf'] ?? null)) {
        $notice = ['ok' => false, 'msg' => 'Your session expired. Reload the page and try again.'];
    } else {
        $notice = sla_save_policies($conn, $_POST, $recruiterId);
        if ($notice['ok']) {
            header('Location: ' . $self . '?saved=1#policies');
            exit;
        }
    }
    // Keep what the user typed so a validation error does not lose their edits.
    foreach ($stages as $k => $s) {
        if (isset($_POST['target'][$k])) $policies[$k]['target_days'] = (float)$_POST['target'][$k];
        if (isset($_POST['warn'][$k]))   $policies[$k]['warning_pct'] = (int)$_POST['warn'][$k];
        if (isset($_POST['type'][$k]))   $policies[$k]['day_type']    = $_POST['type'][$k] === 'calendar' ? 'calendar' : 'business';
        $policies[$k]['is_active'] = isset($_POST['active'][$k]) ? 1 : 0;
    }
} elseif (isset($_GET['saved'])) {
    $notice = ['ok' => true, 'msg' => 'SLA targets saved. They apply to every timer immediately.'];
}

/* ==================================================================
 | Filters
 * ==================================================================*/

$range = (int)($_GET['range'] ?? 90);
if (!in_array($range, SLA_RANGES, true)) $range = 90;

$scope = ($_GET['scope'] ?? 'all') === 'mine' ? 'mine' : 'all';
$oppId = max(0, (int)($_GET['opp'] ?? 0));
$stage = (string)($_GET['stage'] ?? '');
if (!isset($stages[$stage])) $stage = '';
$show  = in_array($_GET['show'] ?? '', ['breached', 'at_risk', 'all'], true) ? $_GET['show'] : 'attention';

$window = date('Y-m-d 00:00:00', strtotime('-' . $range . ' days'));

/* ==================================================================
 | Collect, evaluate, summarise
 * ==================================================================*/

$sources = [];
$timers  = sla_collect($conn, [
    'window' => $window, 'opp' => $oppId, 'scope' => $scope, 'recruiter' => $recruiterId,
], $sources);
$timers  = sla_evaluate($timers, $policies);

$summary = sla_summarise($timers);
$trend   = sla_trend($timers, $range);
$byVac   = sla_by_vacancy($timers);

// Overall numbers.
$closedTotal = $metTotal = $openBreached = $atRisk = $openTotal = 0;
foreach ($summary as $k => $s) {
    if (empty($policies[$k]['is_active'])) continue;
    $closedTotal  += $s['closed'];
    $metTotal     += $s['met'];
    $openBreached += $s['open_breached'];
    $atRisk       += $s['at_risk'];
    $openTotal    += $s['open'];
}
$complianceDen = $closedTotal + $openBreached;
$compliance    = $complianceDen > 0 ? (int)round(($metTotal / $complianceDen) * 100) : null;

// Count only vacancies with a currently running breach (not historical ones).
$vacRunning = [];
foreach ($timers as $t) {
    if (!$t['closed'] && $t['status'] === 'breached' && $t['opp_id'] > 0) $vacRunning[$t['opp_id']] = true;
}
$vacOffTrack = count($vacRunning);

// Bottleneck = the stage losing the most days to delay.
$bottleneck = null;
foreach ($summary as $k => $s) {
    if (empty($policies[$k]['is_active']) || $s['over'] <= 0) continue;
    if ($bottleneck === null || $s['over'] > $summary[$bottleneck]['over']) $bottleneck = $k;
}

// Worklist: running timers that need action.
$work = array_values(array_filter($timers, static function (array $t) use ($stage, $show): bool {
    if ($t['closed']) return false;
    if ($stage !== '' && $t['stage'] !== $stage) return false;
    if ($show === 'breached') return $t['status'] === 'breached';
    if ($show === 'at_risk')  return $t['status'] === 'at_risk';
    if ($show === 'all')      return true;
    return in_array($t['status'], ['breached', 'at_risk'], true);
}));
usort($work, static function (array $a, array $b): int {
    $rank = ['breached' => 0, 'at_risk' => 1, 'on_track' => 2];
    return [$rank[$a['status']], -$a['over'], -$a['pct']] <=> [$rank[$b['status']], -$b['over'], -$b['pct']];
});
$workTotal = count($work);
$workShown = array_slice($work, 0, 50);

/* ==================================================================
 | CSV export (before any output)
 * ==================================================================*/

if (($_GET['export'] ?? '') === 'csv') {
    $statusLabel = ['met' => 'Met SLA', 'breached' => 'Breached', 'at_risk' => 'At risk', 'on_track' => 'On track'];
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="sla-turnaround-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Stage', 'Subject', 'Reference', 'Vacancy', 'Started', 'Completed', 'State', 'Elapsed (days)', 'Target (days)', 'Day type', 'SLA status', 'Overdue by (days)']);
    foreach ($timers as $t) {
        if ($stage !== '' && $t['stage'] !== $stage) continue;
        fputcsv($out, array_map('sla_csv_cell', [
            $stages[$t['stage']]['label'], $t['subject'], $t['sub'], $t['opp_title'],
            $t['start'], $t['end'] ?? '', $t['closed'] ? 'Completed' : 'Running',
            round($t['elapsed'], 1), $t['target'], $t['day_type'],
            $statusLabel[$t['status']] ?? $t['status'], round($t['over'], 1),
        ]));
    }
    fclose($out);
    exit;
}

/* ==================================================================
 | Vacancy matrix data
 * ==================================================================*/

$matrixAll = array_filter($byVac, static fn(array $v): bool => $v['breach'] > 0 || $v['risk'] > 0);
$matrix    = array_slice($matrixAll, 0, 25, true);

$vacMeta = [];
if ($matrix && sla_has_table($conn, 'opportunities')) {
    $ids = array_keys($matrix);
    foreach (sla_rows(
        $conn,
        'SELECT id, status, application_close_date FROM opportunities WHERE id IN (' . sla_ph($ids) . ')',
        str_repeat('i', count($ids)),
        $ids
    ) as $r) {
        $vacMeta[(int)$r['id']] = $r;
    }
}

// Vacancy dropdown.
$vacancyOptions = sla_has_table($conn, 'opportunities')
    ? sla_rows($conn, "SELECT id, title FROM opportunities WHERE status <> 'draft' ORDER BY id DESC LIMIT 300")
    : [];

/* ==================================================================
 | View helpers
 * ==================================================================*/

$statusText = ['met' => 'Met', 'breached' => 'Breached', 'at_risk' => 'At risk', 'on_track' => 'On track'];
$dayWord    = static fn(string $t): string => $t === 'business' ? 'business days' : 'calendar days';
$tone       = static function (?int $pct): string {
    if ($pct === null) return 'is-none';
    return $pct >= 90 ? 'is-good' : ($pct >= 75 ? 'is-warn' : 'is-bad');
};
$qs = static function (array $over = []) use ($range, $scope, $oppId, $stage, $show): string {
    $q = array_merge(['range' => $range, 'scope' => $scope, 'opp' => $oppId ?: null, 'stage' => $stage ?: null, 'show' => $show === 'attention' ? null : $show], $over);
    return http_build_query(array_filter($q, static fn($v) => $v !== null && $v !== ''));
};
$csrf = sla_csrf_token();

require __DIR__ . '/_layout_start.php';
?>

<style>
.sl-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px;margin-bottom:22px}
.sl-stat{padding:20px;border-radius:18px;background:rgba(127,127,127,.08);border:1px solid rgba(127,127,127,.18)}
.sl-stat i{display:block;margin-bottom:12px;font-size:20px}
.sl-stat strong{display:block;font-size:28px;line-height:1}
.sl-stat span{display:block;margin-top:8px;font-size:13px;opacity:.75}
.sl-stat small{display:block;margin-top:5px;font-size:11px;opacity:.6}
.sl-stat.is-good strong{color:#16a34a}.sl-stat.is-warn strong{color:#d97706}.sl-stat.is-bad strong{color:#dc2626}
.sl-filters{display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;margin-bottom:18px}
.sl-filters label{display:flex;flex-direction:column;gap:4px;font-size:12px;font-weight:700;opacity:.9}
.sl-filters select{padding:8px 10px;border-radius:10px;border:1px solid rgba(127,127,127,.35);background:transparent;color:inherit;font:inherit;font-size:13px;min-width:150px;max-width:260px}
.sl-filters select option{color:#111}
.sl-filters .rc-btn{align-self:flex-end}
.sl-banner{display:flex;gap:12px;align-items:flex-start;padding:14px 16px;border-radius:14px;margin-bottom:18px;border:1px solid rgba(127,127,127,.25);background:rgba(127,127,127,.07);font-size:14px}
.sl-banner i{margin-top:3px}
.sl-banner.is-bad{border-color:rgba(220,38,38,.5)}.sl-banner.is-bad i{color:#dc2626}
.sl-banner.is-good{border-color:rgba(22,163,74,.5)}.sl-banner.is-good i{color:#16a34a}
.sl-banner small{display:block;opacity:.7;margin-top:3px}
.sl-cell small{display:block;opacity:.65;margin-top:3px}
.sl-badge{display:inline-block;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:700;white-space:nowrap}
.sl-badge.is-met,.sl-badge.is-on_track{background:rgba(22,163,74,.16);color:#16a34a}
.sl-badge.is-at_risk{background:rgba(217,119,6,.18);color:#d97706}
.sl-badge.is-breached{background:rgba(220,38,38,.16);color:#dc2626}
.sl-bar{height:8px;border-radius:999px;background:rgba(127,127,127,.2);overflow:hidden;min-width:110px;margin-bottom:4px}
.sl-bar>span{display:block;height:100%;border-radius:999px;background:#16a34a}
.sl-bar.is-warn>span{background:#d97706}.sl-bar.is-bad>span{background:#dc2626}.sl-bar.is-none>span{background:rgba(127,127,127,.4)}
.sl-bottleneck{background:rgba(220,38,38,.1);color:#dc2626;font-size:11px;font-weight:800;padding:2px 8px;border-radius:999px;margin-left:6px;white-space:nowrap}
.sl-danger{color:#dc2626;font-weight:700}.sl-warn{color:#d97706;font-weight:700}.sl-muted{opacity:.55}
.sl-heat{display:inline-block;min-width:34px;padding:4px 8px;border-radius:8px;text-align:center;font-weight:700;font-size:13px;background:rgba(127,127,127,.1)}
.sl-heat.is-bad{background:rgba(220,38,38,.18);color:#dc2626}.sl-heat.is-risk{background:rgba(217,119,6,.2);color:#d97706}
.sl-trend{display:flex;align-items:flex-end;gap:6px;height:150px;padding:8px 0}
.sl-trend>div{flex:1;min-width:14px;display:flex;flex-direction:column;justify-content:flex-end;align-items:center;height:100%}
.sl-trend span{display:block;width:100%;border-radius:4px 4px 0 0;background:#16a34a;min-height:2px}
.sl-trend span.is-warn{background:#d97706}.sl-trend span.is-bad{background:#dc2626}.sl-trend span.is-none{background:rgba(127,127,127,.3)}
.sl-trend small{font-size:10px;opacity:.6;margin-top:4px;white-space:nowrap}
.sl-policy{display:grid;grid-template-columns:minmax(180px,2fr) 110px 150px 110px 80px;gap:10px 14px;align-items:center}
.sl-policy>.sl-head{font-size:12px;font-weight:800;opacity:.7}
.sl-policy input[type=number],.sl-policy select{width:100%;padding:8px 10px;border-radius:10px;border:1px solid rgba(127,127,127,.35);background:transparent;color:inherit;font:inherit;font-size:13px}
.sl-policy select option{color:#111}
.sl-policy small{display:block;opacity:.65;margin-top:2px;font-size:12px}
.sl-note{margin-top:14px;font-size:12px;opacity:.65}
.sl-src li{margin:6px 0;font-size:13px}
.sl-src .is-unavailable{color:#dc2626;font-weight:700}.sl-src .is-partial{color:#d97706;font-weight:700}.sl-src .is-ok{color:#16a34a;font-weight:700}
.sl-pills{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:14px}
.sl-pill{padding:6px 14px;border-radius:999px;border:1px solid rgba(127,127,127,.35);color:inherit;text-decoration:none;font-size:13px;font-weight:700}
.sl-pill.is-active{background:rgba(127,127,127,.22)}
@media(max-width:1000px){.sl-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.sl-policy{grid-template-columns:1fr 1fr}.sl-policy>.sl-head{display:none}}
@media(max-width:560px){.sl-stats{grid-template-columns:1fr}}
</style>

<section class="rc-hero">
    <div>
        <span class="rc-eyebrow"><i class="fas fa-stopwatch"></i> Service levels</span>
        <h2>SLA &amp; Turnaround Monitoring</h2>
        <p>
            Track how long each recruitment stage takes against its agreed SLA, see where delays
            build up, and keep every vacancy moving within its expected timeline.
        </p>
        <div class="rc-hero__actions">
            <a class="rc-btn rc-btn--glass" href="<?= e($self . '?' . $qs(['export' => 'csv'])) ?>"><i class="fas fa-file-csv"></i> Export CSV</a>
            <a class="rc-btn rc-btn--glass" href="#policies"><i class="fas fa-sliders"></i> SLA targets</a>
            <a class="rc-btn rc-btn--glass" href="<?= e(url('recruiter/pipeline_bottlenecks.php')) ?>"><i class="fas fa-filter"></i> Pipeline bottlenecks</a>
        </div>
    </div>
</section>

<?php if ($notice): ?>
    <div class="sl-banner <?= $notice['ok'] ? 'is-good' : 'is-bad' ?>" role="status">
        <i class="fas <?= $notice['ok'] ? 'fa-circle-check' : 'fa-triangle-exclamation' ?>"></i>
        <div><?= e($notice['msg']) ?></div>
    </div>
<?php endif; ?>

<form class="sl-filters" method="get" action="<?= e($self) ?>" aria-label="Filters">
    <label>Period
        <select name="range" onchange="this.form.submit()">
            <?php foreach (SLA_RANGES as $r): ?>
                <option value="<?= (int)$r ?>" <?= $r === $range ? 'selected' : '' ?>>Last <?= (int)$r ?> days</option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>Vacancy
        <select name="opp" onchange="this.form.submit()">
            <option value="0">All vacancies</option>
            <?php foreach ($vacancyOptions as $o): ?>
                <option value="<?= (int)$o['id'] ?>" <?= (int)$o['id'] === $oppId ? 'selected' : '' ?>><?= e((string)$o['title']) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>Stage
        <select name="stage" onchange="this.form.submit()">
            <option value="">All stages</option>
            <?php foreach ($stages as $k => $s): ?>
                <option value="<?= e($k) ?>" <?= $k === $stage ? 'selected' : '' ?>><?= e($s['label']) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>Interview outcomes
        <select name="scope" onchange="this.form.submit()">
            <option value="all"  <?= $scope === 'all' ? 'selected' : '' ?>>Whole team</option>
            <option value="mine" <?= $scope === 'mine' ? 'selected' : '' ?>>Only mine</option>
        </select>
    </label>
    <?php if ($show !== 'attention'): ?><input type="hidden" name="show" value="<?= e($show) ?>"><?php endif; ?>
    <noscript><button class="rc-btn rc-btn--primary" type="submit">Apply</button></noscript>
</form>

<!-- ===================== Headline ===================== -->
<?php if ($openBreached > 0): ?>
    <div class="sl-banner is-bad" role="alert">
        <i class="fas fa-triangle-exclamation"></i>
        <div>
            <strong><?= number_format($openBreached) ?> item<?= $openBreached === 1 ? ' is' : 's are' ?> past SLA right now</strong>
            across <?= number_format($vacOffTrack) ?> vacanc<?= $vacOffTrack === 1 ? 'y' : 'ies' ?>.
            <?php if ($bottleneck !== null): ?>
                <small>Most delay is building up at <strong><?= e($stages[$bottleneck]['label']) ?></strong>
                    (<?= e(sla_fmt_days($summary[$bottleneck]['over'])) ?> over target in total).</small>
            <?php endif; ?>
        </div>
    </div>
<?php elseif ($timers): ?>
    <div class="sl-banner is-good">
        <i class="fas fa-circle-check"></i>
        <div><strong>Nothing is past SLA right now.</strong>
            <?php if ($atRisk > 0): ?><small><?= number_format($atRisk) ?> item<?= $atRisk === 1 ? ' is' : 's are' ?> close to breaching.</small><?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<section class="sl-stats" aria-label="SLA summary">
    <div class="sl-stat <?= $tone($compliance) ?>">
        <i class="fas fa-bullseye"></i>
        <strong><?= $compliance === null ? '—' : $compliance . '%' ?></strong>
        <span>SLA compliance</span>
        <small><?= number_format($metTotal) ?> of <?= number_format($complianceDen) ?> measured within target</small>
    </div>
    <div class="sl-stat <?= $openBreached > 0 ? 'is-bad' : 'is-good' ?>">
        <i class="fas fa-circle-exclamation"></i>
        <strong><?= number_format($openBreached) ?></strong>
        <span>Running past SLA</span>
        <small>Need action now</small>
    </div>
    <div class="sl-stat <?= $atRisk > 0 ? 'is-warn' : '' ?>">
        <i class="fas fa-hourglass-half"></i>
        <strong><?= number_format($atRisk) ?></strong>
        <span>At risk of breaching</span>
        <small>Past their warning threshold</small>
    </div>
    <div class="sl-stat <?= $vacOffTrack > 0 ? 'is-bad' : 'is-good' ?>">
        <i class="fas fa-briefcase"></i>
        <strong><?= number_format($vacOffTrack) ?></strong>
        <span>Vacancies off track</span>
        <small><?= number_format($openTotal) ?> timers running in total</small>
    </div>
</section>

<!-- ===================== Stage performance ===================== -->
<section class="rc-card rc-space" id="stages">
    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">Turnaround</span>
            <h3>Performance by stage</h3>
            <p>Compliance counts completed timers that met their target; breaches still running count against it. Stage with the most days lost to delay is flagged.</p>
        </div>
    </div>
    <div class="rc-card__body">
        <div class="rc-table-wrap">
            <table class="rc-table">
                <thead>
                    <tr>
                        <th>Stage</th><th>SLA target</th><th>Compliance</th>
                        <th>Average</th><th>Median</th><th>90th pct</th>
                        <th>Running</th><th>Past SLA</th><th>At risk</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($stages as $k => $s):
                    $p = $policies[$k]; $m = $summary[$k]; $src = $sources[$k] ?? ['unavailable', 'No data source.'];
                    $active = !empty($p['is_active']);
                ?>
                    <tr class="<?= $active ? '' : 'sl-muted' ?>">
                        <td class="sl-cell">
                            <strong><i class="fas <?= e($s['icon']) ?>"></i> <?= e($s['label']) ?></strong>
                            <?php if ($bottleneck === $k): ?><span class="sl-bottleneck">BOTTLENECK</span><?php endif; ?>
                            <small><?= e($s['clock']) ?></small>
                        </td>
                        <td class="sl-cell">
                            <?= $active ? e(sla_fmt_days((float)$p['target_days'])) : '—' ?>
                            <small><?= $active ? e($dayWord($p['day_type'])) : 'Not monitored' ?></small>
                        </td>
                        <?php if (!$active): ?>
                            <td colspan="6"><small>Switched off in SLA targets.</small></td>
                        <?php elseif ($src[0] === 'unavailable'): ?>
                            <td colspan="6"><small class="sl-danger"><i class="fas fa-database"></i> Not measurable — <?= e($src[1]) ?></small></td>
                        <?php else: $t = $tone($m['compliance']); ?>
                            <td class="sl-cell">
                                <?php if ($m['compliance'] === null): ?>
                                    <small>No completed timers yet</small>
                                <?php else: ?>
                                    <div class="sl-bar <?= e(str_replace('is-good', '', $t)) ?>" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int)$m['compliance'] ?>"><span style="width:<?= (int)$m['compliance'] ?>%"></span></div>
                                    <strong><?= (int)$m['compliance'] ?>%</strong>
                                    <small><?= (int)$m['met'] ?> met · <?= (int)$m['closed_breached'] ?> late</small>
                                <?php endif; ?>
                            </td>
                            <td><?= $m['closed'] ? e(sla_fmt_days($m['avg'])) : '—' ?></td>
                            <td><?= $m['closed'] ? e(sla_fmt_days($m['median'])) : '—' ?></td>
                            <td><?= $m['closed'] ? e(sla_fmt_days($m['p90'])) : '—' ?></td>
                            <td><?= number_format($m['open']) ?></td>
                            <td><span class="<?= $m['open_breached'] > 0 ? 'sl-danger' : '' ?>"><?= number_format($m['open_breached']) ?></span></td>
                            <td><span class="<?= $m['at_risk'] > 0 ? 'sl-warn' : '' ?>"><?= number_format($m['at_risk']) ?></span></td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<!-- ===================== Trend ===================== -->
<section class="rc-card rc-space" id="trend">
    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">Trend</span>
            <h3>Compliance over time</h3>
            <p>Share of timers completed within SLA, by <?= $range <= 90 ? 'week' : 'month' ?> of completion.</p>
        </div>
    </div>
    <div class="rc-card__body">
        <?php $trendHas = array_sum(array_column($trend, 'n')) > 0; ?>
        <?php if (!$trendHas): ?>
            <div class="rc-empty"><i class="fas fa-chart-column"></i><strong>No completed timers in this period</strong><span>Trend appears once stages have been completed.</span></div>
        <?php else: ?>
            <div class="sl-trend" aria-label="Compliance trend">
                <?php foreach ($trend as $b):
                    $pct = $b['n'] > 0 ? (int)round(($b['met'] / $b['n']) * 100) : null;
                    $cls = $b['n'] === 0 ? 'is-none' : ($pct >= 90 ? '' : ($pct >= 75 ? 'is-warn' : 'is-bad')); ?>
                    <div title="<?= e($b['label'] . ': ' . ($pct === null ? 'no completions' : $pct . '% (' . $b['met'] . ' of ' . $b['n'] . ')')) ?>">
                        <span class="<?= e($cls) ?>" style="height:<?= $pct === null ? 2 : max(2, $pct) ?>%"></span>
                        <small><?= e($b['label']) ?></small>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- ===================== Vacancy delays ===================== -->
<section class="rc-card rc-space" id="vacancies">
    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">Vacancies</span>
            <h3>Where vacancies are delayed</h3>
            <p>Breached timers per stage (running or completed late), worst vacancies first.
                <?= count($matrixAll) > 25 ? 'Showing 25 of ' . number_format(count($matrixAll)) . '.' : '' ?></p>
        </div>
    </div>
    <div class="rc-card__body">
        <?php if (!$matrix): ?>
            <div class="rc-empty"><i class="fas fa-circle-check"></i><strong>No delayed vacancies</strong><span>No vacancy has breached or is close to breaching an SLA in this period.</span></div>
        <?php else: ?>
            <div class="rc-table-wrap">
                <table class="rc-table">
                    <thead>
                        <tr>
                            <th>Vacancy</th>
                            <?php foreach ($stages as $k => $s): if ($k === 'vacancy_fill' || empty($policies[$k]['is_active'])) continue; ?>
                                <th title="<?= e($s['clock']) ?>"><?= e($s['label']) ?></th>
                            <?php endforeach; ?>
                            <th>Time to fill</th>
                            <th>Closing</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($matrix as $id => $v):
                        $meta = $vacMeta[$id] ?? null;
                        $close = $meta['application_close_date'] ?? null;
                        $isOpen = $meta && in_array((string)$meta['status'], SLA_OPEN_STATUSES, true);
                        $days = null;
                        if ($close) { try { $days = (int)(new DateTimeImmutable('today'))->diff(new DateTimeImmutable(substr((string)$close, 0, 10)))->format('%r%a'); } catch (Throwable $e) {} }
                        $fill = $v['fill'];
                    ?>
                        <tr>
                            <td class="sl-cell">
                                <strong><?= e((string)$v['title']) ?></strong>
                                <small><?= (int)$v['breach'] ?> breached<?= $v['risk'] ? ' · ' . (int)$v['risk'] . ' at risk' : '' ?> · <?= e(sla_fmt_days($v['over'])) ?> over target</small>
                            </td>
                            <?php foreach ($stages as $k => $s): if ($k === 'vacancy_fill' || empty($policies[$k]['is_active'])) continue;
                                $c = $v['stages'][$k] ?? null; ?>
                                <td>
                                    <?php if (!$c || ($c['breach'] === 0 && $c['risk'] === 0)): ?>
                                        <span class="sl-heat">0</span>
                                    <?php elseif ($c['breach'] > 0): ?>
                                        <span class="sl-heat is-bad" title="Worst: <?= e(sla_fmt_days($c['worst'])) ?> over"><?= (int)$c['breach'] ?></span>
                                    <?php else: ?>
                                        <span class="sl-heat is-risk" title="At risk"><?= (int)$c['risk'] ?>!</span>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                            <td class="sl-cell">
                                <?php if ($fill && !empty($policies['vacancy_fill']['is_active'])):
                                    $fp = (int)min(100, round($fill['pct'])); $fc = $fill['status'] === 'breached' ? 'is-bad' : ($fill['status'] === 'at_risk' ? 'is-warn' : ''); ?>
                                    <div class="sl-bar <?= $fc ?>"><span style="width:<?= $fp ?>%"></span></div>
                                    <?= e(sla_fmt_days($fill['elapsed'])) ?> of <?= e(sla_fmt_days($fill['target'])) ?>
                                    <small><?= $fill['closed'] ? 'Filled' : 'Still open' ?></small>
                                <?php else: ?><small>—</small><?php endif; ?>
                            </td>
                            <td class="sl-cell">
                                <?= $close ? e(rc_date((string)$close, '')) : '<small>Not set</small>' ?>
                                <?php if ($days !== null && $isOpen): ?>
                                    <small class="<?= $days < 0 ? 'sl-danger' : ($days <= 7 ? 'sl-warn' : '') ?>"><?= $days < 0 ? e(abs($days) . ' day' . (abs($days) === 1 ? '' : 's') . ' past closing, still open') : e($days === 0 ? 'Closes today' : $days . ' day' . ($days === 1 ? '' : 's') . ' left') ?></small>
                                <?php endif; ?>
                            </td>
                            <td><a class="rc-btn rc-btn--primary rc-btn--small" href="<?= e(url('recruiter/vacancy_view.php?id=' . (int)$id)) ?>"><i class="fas fa-arrow-right"></i> Open</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- ===================== Worklist ===================== -->
<section class="rc-card rc-space" id="worklist">
    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">Act now</span>
            <h3>Running timers needing attention</h3>
            <p><?= number_format($workTotal) ?> item<?= $workTotal === 1 ? '' : 's' ?><?= $stage !== '' ? ' in ' . e($stages[$stage]['label']) : '' ?>, most overdue first.</p>
        </div>
    </div>
    <div class="rc-card__body">
        <div class="sl-pills" role="group" aria-label="Worklist filter">
            <?php foreach (['attention' => 'Past SLA + at risk', 'breached' => 'Past SLA', 'at_risk' => 'At risk', 'all' => 'All running'] as $key => $label): ?>
                <a class="sl-pill <?= $show === $key ? 'is-active' : '' ?>" href="<?= e($self . '?' . $qs(['show' => $key === 'attention' ? null : $key]) . '#worklist') ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </div>
        <?php if (!$workShown): ?>
            <div class="rc-empty"><i class="fas fa-circle-check"></i><strong>All clear</strong><span>No running timers match this filter.</span></div>
        <?php else: ?>
            <div class="rc-table-wrap">
                <table class="rc-table">
                    <thead><tr><th>Stage</th><th>Item</th><th>Vacancy</th><th>Started</th><th>Elapsed / target</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($workShown as $t): ?>
                        <tr>
                            <td><?= e($stages[$t['stage']]['label']) ?></td>
                            <td class="sl-cell"><strong><?= e($t['subject']) ?></strong><?php if ($t['sub'] !== ''): ?><small><?= e($t['sub']) ?></small><?php endif; ?></td>
                            <td><?= e($t['opp_title']) ?></td>
                            <td class="sl-cell"><?= e(rc_date($t['start'], '')) ?></td>
                            <td class="sl-cell">
                                <?= e(sla_fmt_days($t['elapsed'])) ?> / <?= e(sla_fmt_days($t['target'])) ?>
                                <small class="<?= $t['over'] > 0 ? 'sl-danger' : '' ?>"><?= $t['over'] > 0 ? e(sla_fmt_days($t['over'])) . ' overdue' : (int)round($t['pct']) . '% of target used' ?> · <?= e($t['day_type'] === 'business' ? 'business' : 'calendar') ?></small>
                            </td>
                            <td><span class="sl-badge is-<?= e($t['status']) ?>"><?= e($statusText[$t['status']]) ?></span></td>
                            <td><a class="rc-btn rc-btn--glass rc-btn--small" href="<?= e($t['link']) ?>">Open</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($workTotal > count($workShown)): ?>
                <p class="sl-note">Showing the 50 most overdue of <?= number_format($workTotal) ?>. <a href="<?= e($self . '?' . $qs(['export' => 'csv'])) ?>">Export CSV</a> for the full list.</p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>

<!-- ===================== Policies ===================== -->
<section class="rc-card rc-space" id="policies">
    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">Service levels</span>
            <h3>SLA targets</h3>
            <p>The maximum time each stage should take. A timer turns <em>at risk</em> once it uses the warning percentage of its target, and <em>breached</em> when it goes over.</p>
        </div>
    </div>
    <div class="rc-card__body">
        <?php if (!$policiesPersisted): ?>
            <div class="sl-banner is-bad"><i class="fas fa-database"></i><div>
                The <code>recruiter_sla_policies</code> table could not be created, so default targets are in use and cannot be edited.
                Run <code>sla_schema.sql</code> once with a database user that can create tables.</div></div>
        <?php endif; ?>

        <form method="post" action="<?= e($self) ?>#policies">
            <input type="hidden" name="action" value="save_policies">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <div class="sl-policy">
                <div class="sl-head">Stage</div><div class="sl-head">Target (days)</div><div class="sl-head">Counted in</div><div class="sl-head">Warn at (%)</div><div class="sl-head">Monitor</div>
                <?php foreach ($stages as $k => $s): $p = $policies[$k]; ?>
                    <div><strong><?= e($s['label']) ?></strong><small><?= e($s['clock']) ?></small></div>
                    <div><input type="number" name="target[<?= e($k) ?>]" min="0.5" max="365" step="0.5" value="<?= e((string)(float)$p['target_days']) ?>" <?= $canEdit ? '' : 'disabled' ?> aria-label="<?= e($s['label']) ?> target in days"></div>
                    <div>
                        <select name="type[<?= e($k) ?>]" <?= $canEdit ? '' : 'disabled' ?> aria-label="<?= e($s['label']) ?> day type">
                            <option value="business" <?= $p['day_type'] === 'business' ? 'selected' : '' ?>>Business days</option>
                            <option value="calendar" <?= $p['day_type'] === 'calendar' ? 'selected' : '' ?>>Calendar days</option>
                        </select>
                    </div>
                    <div><input type="number" name="warn[<?= e($k) ?>]" min="50" max="99" step="1" value="<?= (int)$p['warning_pct'] ?>" <?= $canEdit ? '' : 'disabled' ?> aria-label="<?= e($s['label']) ?> warning threshold"></div>
                    <div><input type="checkbox" name="active[<?= e($k) ?>]" value="1" <?= !empty($p['is_active']) ? 'checked' : '' ?> <?= $canEdit ? '' : 'disabled' ?> aria-label="Monitor <?= e($s['label']) ?>"></div>
                <?php endforeach; ?>
            </div>
            <?php if ($canEdit): ?>
                <div style="margin-top:18px"><button class="rc-btn rc-btn--primary" type="submit"><i class="fas fa-floppy-disk"></i> Save SLA targets</button></div>
            <?php endif; ?>
        </form>
        <p class="sl-note">Business days skip weekends and the public holidays listed in <code>SLA_HOLIDAYS</code> (<code>_sla_helpers.php</code>). Changing a target re-evaluates all timers, including past ones.</p>
    </div>
</section>

<!-- ===================== Data sources ===================== -->
<section class="rc-card rc-space" id="sources">
    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">Transparency</span>
            <h3>How each stage is measured</h3>
            <p>Which timestamps feed each clock, and any stage that cannot be measured accurately yet.</p>
        </div>
    </div>
    <div class="rc-card__body">
        <ul class="sl-src" style="list-style:none;padding:0;margin:0">
            <?php foreach ($stages as $k => $s): $src = $sources[$k] ?? ['unavailable', 'No data source.']; ?>
                <li>
                    <span class="is-<?= e($src[0]) ?>"><?= $src[0] === 'ok' ? 'Measured' : ($src[0] === 'partial' ? 'Partly measured' : 'Not measurable') ?></span>
                    · <strong><?= e($s['label']) ?></strong> — <?= e($src[1]) ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <p class="sl-note">
            A completed timer is counted in the period when it finished. Running timers are always included, whatever their start date.
            Interview-outcome timers can be limited to your own interviews; every other stage covers the whole team.
        </p>
    </div>
</section>

<?php require __DIR__ . '/_layout_end.php'; ?>
