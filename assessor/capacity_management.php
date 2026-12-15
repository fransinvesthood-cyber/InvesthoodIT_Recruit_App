<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('assessor');
$user = current_user();
$flashes = render_flashes();
$currentPage = 'scheduling_team';
$pageTitle = 'Scheduling & Workload';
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

$hasAttempts = as_has_table($conn, 'assessment_attempts');
$hasCapacity = as_has_table($conn, 'assessor_capacity');
$isManager   = in_array(strtolower((string)($user['role'] ?? '')), ['admin', 'manager', 'assessment_manager', 'super_admin'], true);

/* ------------------------- POST: save capacity ------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_capacity'])) {
    if (!$hasCapacity) {
        flash('error', 'Capacity table not available. Run the module setup SQL first.');
    } else {
        $targetId = (int)($_POST['assessor_id'] ?? $assessorId);
        if (!$isManager && $targetId !== $assessorId) {
            flash('error', 'You can only change your own capacity.');
        } else {
            $hours = (float)($_POST['weekly_hours'] ?? 0);
            $hours = max(1.0, min(80.0, $hours));
            $notes = trim((string)($_POST['notes'] ?? ''));

            $stmt = $conn->prepare(
                "INSERT INTO assessor_capacity (assessor_id, weekly_hours, notes, updated_by, updated_at)
                 VALUES (?, ?, ?, ?, NOW())
                 ON DUPLICATE KEY UPDATE
                    weekly_hours = VALUES(weekly_hours),
                    notes        = VALUES(notes),
                    updated_by   = VALUES(updated_by),
                    updated_at   = NOW()"
            );
            if ($stmt) {
                $stmt->bind_param('idsi', $targetId, $hours, $notes, $assessorId);
                $stmt->execute();
                $stmt->close();
                flash('success', 'Capacity updated.');
            } else {
                flash('error', 'Could not save capacity: ' . $conn->error);
            }
        }
    }
    redirect('assessor/capacity_management.php');
}

/* ------------------------ Assessors + workload ----------------------- */
$assessors = [];
if ($hasAttempts) {
    $r = $conn->query(
        "SELECT u.id, u.first_name, u.last_name, u.email
           FROM users u
          WHERE u.id IN (SELECT DISTINCT assessor_id FROM assessment_attempts WHERE assessor_id IS NOT NULL)
          ORDER BY u.first_name, u.last_name"
    );
    if ($r) while ($row = $r->fetch_assoc()) {
        $assessors[(int)$row['id']] = [
            'id' => (int)$row['id'],
            'first_name' => (string)($row['first_name'] ?? ''),
            'last_name'  => (string)($row['last_name'] ?? ''),
            'email'      => (string)($row['email'] ?? ''),
        ];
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

$workload = [];
foreach ($assessors as $aid => $a) {
    $workload[$aid] = [
        'id' => $aid,
        'name' => trim($a['first_name'] . ' ' . $a['last_name']) ?: 'Assessor',
        'first_name' => $a['first_name'], 'last_name' => $a['last_name'], 'email' => $a['email'],
        'open_pending' => 0, 'overdue' => 0,
        'capacity_hours' => WL_DEFAULT_WEEKLY_HOURS,
        'allocated_hours' => 0.0, 'utilization_pct' => 0.0,
        'band' => 'low', 'band_label' => 'Available',
        'capacity_source' => 'default', 'notes' => '',
    ];
}

if ($hasAttempts) {
    $r = $conn->query(
        "SELECT assessor_id,
                SUM(CASE WHEN status IN ('submitted','in_review') THEN 1 ELSE 0 END) open_pending,
                SUM(CASE WHEN status IN ('submitted','in_review') AND submitted_at IS NOT NULL
                          AND TIMESTAMPDIFF(HOUR, submitted_at, NOW()) > 72 THEN 1 ELSE 0 END) overdue
           FROM assessment_attempts
          WHERE assessor_id IS NOT NULL GROUP BY assessor_id"
    );
    if ($r) while ($row = $r->fetch_assoc()) {
        $aid = (int)$row['assessor_id'];
        if (!isset($workload[$aid])) continue;
        $workload[$aid]['open_pending'] = (int)$row['open_pending'];
        $workload[$aid]['overdue']      = (int)$row['overdue'];
    }
}

if ($hasCapacity) {
    $r = $conn->query("SELECT assessor_id, weekly_hours, notes FROM assessor_capacity");
    if ($r) while ($row = $r->fetch_assoc()) {
        $aid = (int)$row['assessor_id'];
        if (isset($workload[$aid]) && (float)$row['weekly_hours'] > 0) {
            $workload[$aid]['capacity_hours'] = (float)$row['weekly_hours'];
            $workload[$aid]['capacity_source'] = 'configured';
            $workload[$aid]['notes'] = (string)($row['notes'] ?? '');
        }
    }
}

foreach ($workload as $aid => $w) {
    $allocated = round($w['open_pending'] * WL_HOURS_PER_ATTEMPT, 1);
    $cap       = $w['capacity_hours'];
    $pct       = $cap > 0 ? round(($allocated / $cap) * 100, 1) : 0.0;
    [$band, $label] = wl_util_band($pct);
    $workload[$aid]['allocated_hours'] = $allocated;
    $workload[$aid]['utilization_pct'] = $pct;
    $workload[$aid]['band']            = $band;
    $workload[$aid]['band_label']      = $label;
}

/* ----------------------- Rebalancing suggestions ---------------------- */
$overloaded = array_filter($workload, fn($w) => $w['utilization_pct'] >= 100);
$available  = array_filter($workload, fn($w) => $w['utilization_pct'] < 60);
$suggestions = [];
foreach ($overloaded as $o) {
    $excess = (int)ceil($o['open_pending'] - ($o['capacity_hours'] / WL_HOURS_PER_ATTEMPT));
    if ($excess <= 0) continue;
    $targets = [];
    foreach ($available as $a) {
        if ($a['id'] === $o['id']) continue;
        $spare = (int)floor(($a['capacity_hours'] - $a['allocated_hours']) / WL_HOURS_PER_ATTEMPT);
        if ($spare > 0) $targets[] = ['assessor' => $a, 'spare' => $spare];
    }
    usort($targets, fn($x, $y) => $y['spare'] <=> $x['spare']);
    $suggestions[] = [
        'from' => $o, 'move_count' => $excess,
        'targets' => array_slice($targets, 0, 3),
    ];
}

/* ---------------------------- Constraints ---------------------------- */
$constraints = [];
foreach ($workload as $w) {
    if ($w['utilization_pct'] >= 100) {
        $constraints[] = [
            'severity' => 'danger',
            'assessor' => $w['name'],
            'message'  => 'Over capacity by ' . number_format($w['allocated_hours'] - $w['capacity_hours'], 1) . 'h (' . $w['open_pending'] . ' open)',
        ];
    }
    if ($w['overdue'] > 0 && $w['open_pending'] > 0 && ($w['overdue'] / max(1, $w['open_pending'])) >= 0.5) {
        $constraints[] = [
            'severity' => 'warn',
            'assessor' => $w['name'],
            'message'  => $w['overdue'] . ' of ' . $w['open_pending'] . ' open assessments are overdue',
        ];
    }
    if ($w['capacity_source'] === 'default') {
        $constraints[] = [
            'severity' => 'info',
            'assessor' => $w['name'],
            'message'  => 'Capacity not configured — using default ' . number_format(WL_DEFAULT_WEEKLY_HOURS, 0) . 'h/week',
        ];
    }
}

require __DIR__ . '/_layout_start.php';
?>

<style>
.sl-grid { display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:18px }
.sl-card { padding:18px 20px;border-radius:18px;background:rgba(127,127,127,.04) }
.sl-card h4 { margin:0 0 4px;font-size:15px }
.sl-card p { margin:0 0 14px;font-size:12px;opacity:.65 }
.sl-form-row { display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:10px }
.sl-form-row label { display:block;font-size:11px;font-weight:700;letter-spacing:.05em;text-transform:uppercase;opacity:.55;margin-bottom:5px }
.sl-form-row input, .sl-form-row select { width:100%;padding:9px 11px;border-radius:9px;border:1px solid rgba(127,127,127,.25);background:transparent;color:inherit;font-size:13px;box-sizing:border-box }
.sl-form-actions { display:flex;gap:10px;justify-content:flex-end;margin-top:8px }
.sl-btn { padding:9px 16px;border:0;border-radius:10px;background:#4f46e5;color:#fff;font-weight:700;cursor:pointer;font-size:13px }
.sl-btn:hover { background:#4338ca }
.sl-btn--ghost { background:rgba(127,127,127,.15);color:inherit }
.sl-suggestion { padding:14px 16px;border-radius:14px;background:rgba(79,70,229,.06);margin-bottom:10px;border-left:4px solid #6366f1 }
.sl-suggestion__head { display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:8px }
.sl-suggestion__head strong { font-size:13px }
.sl-suggestion__chip { display:inline-block;padding:2px 8px;border-radius:999px;font-size:10px;font-weight:800;background:rgba(99,102,241,.18);color:#4338ca;text-transform:uppercase;letter-spacing:.04em }
.sl-suggestion__targets { display:flex;flex-wrap:wrap;gap:6px }
.sl-suggestion__target { padding:4px 10px;border-radius:999px;background:rgba(16,185,129,.15);color:#047857;font-size:11px;font-weight:700 }
.sl-constraint { display:flex;align-items:flex-start;gap:10px;padding:10px 12px;border-radius:12px;margin-bottom:8px;font-size:12px }
.sl-constraint--danger { background:rgba(239,68,68,.1);color:#b91c1c }
.sl-constraint--warn   { background:rgba(245,158,11,.12);color:#b45309 }
.sl-constraint--info   { background:rgba(100,116,139,.1);color:#475569 }
.sl-constraint strong { font-weight:800;margin-right:4px }
.sl-capacity-table { width:100%;border-collapse:collapse;font-size:13px }
.sl-capacity-table th { text-align:left;font-size:11px;text-transform:uppercase;letter-spacing:.05em;opacity:.55;padding:8px;border-bottom:1px solid rgba(127,127,127,.15) }
.sl-capacity-table td { padding:10px 8px;border-bottom:1px solid rgba(127,127,127,.08) }
.sl-capacity-table tr:last-child td { border-bottom:0 }
.sl-capacity-table__num { text-align:right;font-variant-numeric:tabular-nums;font-weight:700 }
.sl-pill { display:inline-block;padding:3px 9px;border-radius:999px;font-size:10px;font-weight:800;letter-spacing:.04em;text-transform:uppercase }
.sl-pill--low { background:rgba(100,116,139,.15);color:#475569 }
.sl-pill--ok { background:rgba(16,185,129,.15);color:#047857 }
.sl-pill--warn { background:rgba(245,158,11,.18);color:#b45309 }
.sl-pill--danger { background:rgba(239,68,68,.18);color:#b91c1c }
</style>

<section class="as-hero">
  <div class="as-hero__content">
    <span class="as-hero__eyebrow"><i class="fas fa-calendar-plus"></i> Capacity &amp; Scheduling</span>
    <h2>Schedule with confidence</h2>
    <p>Set weekly capacity, spot rebalancing opportunities and resolve scheduling constraints before they impact turnaround time.</p>
    <div class="as-hero__actions">
      <a class="as-btn as-btn--light" href="<?= url('assessor/capacity_planner.php') ?>"><i class="fas fa-gauge-high"></i> Capacity Planner</a>
      <a class="as-btn as-btn--glass" href="<?= url('assessor/scheduling.php') ?>"><i class="fas fa-calendar-check"></i> My Scheduling</a>
    </div>
  </div>
  <div class="as-hero__visual">
    <div class="as-quality-orb">
      <div class="as-quality-orb__icon"><i class="fas fa-scale-balanced"></i></div>
      <strong><?= count($workload) ?></strong>
      <span>Assessors tracked</span>
    </div>
  </div>
</section>

<?php if (!empty($flashes)) echo $flashes; ?>

<div class="sl-grid">
  <!-- Capacity form -->
  <section class="as-card">
    <div class="as-card__header"><div><h3>Configure capacity</h3><p>Weekly hours available for assessment work.</p></div></div>
    <?php if (!$hasCapacity): ?>
      <div class="as-empty" style="min-height:180px"><div class="as-empty__icon"><i class="fas fa-database"></i></div><strong>Capacity table not installed</strong><span>Create <code>assessor_capacity</code> to enable per-assessor capacity settings.</span></div>
    <?php else: ?>
      <form method="post">
        <input type="hidden" name="save_capacity" value="1">
        <div class="sl-form-row">
          <div>
            <label for="assessor_id">Assessor</label>
            <select id="assessor_id" name="assessor_id" <?= $isManager ? '' : 'disabled' ?>>
              <?php foreach ($workload as $w): ?>
                <?php if (!$isManager && $w['id'] !== $assessorId) continue; ?>
                <option value="<?= (int)$w['id'] ?>" <?= $w['id'] === $assessorId ? 'selected' : '' ?>><?= e($w['name']) ?></option>
              <?php endforeach; ?>
            </select>
            <?php if (!$isManager): ?><input type="hidden" name="assessor_id" value="<?= (int)$assessorId ?>"><?php endif; ?>
          </div>
          <div>
            <label for="weekly_hours">Weekly hours</label>
            <input id="weekly_hours" name="weekly_hours" type="number" min="1" max="80" step="0.5"
                   value="<?= number_format($workload[$assessorId]['capacity_hours'] ?? WL_DEFAULT_WEEKLY_HOURS, 1, '.', '') ?>">
          </div>
        </div>
        <div class="sl-form-row" style="grid-template-columns:1fr">
          <div>
            <label for="notes">Notes (optional)</label>
            <input id="notes" name="notes" type="text" maxlength="255" placeholder="e.g. on leave 14–21 Nov, 50% other duties">
          </div>
        </div>
        <div class="sl-form-actions">
          <button type="submit" class="sl-btn"><i class="fas fa-floppy-disk"></i> Save capacity</button>
        </div>
      </form>
    <?php endif; ?>
  </section>

  <!-- Constraints -->
  <section class="as-card">
    <div class="as-card__header"><div><h3>Scheduling constraints</h3><p>Detected issues that could delay assessment turnaround.</p></div></div>
    <?php if (!$constraints): ?>
      <div class="as-empty" style="min-height:160px"><div class="as-empty__icon"><i class="fas fa-circle-check"></i></div><strong>No constraints detected</strong><span>Workload is within configured capacity.</span></div>
    <?php else: ?>
      <?php foreach ($constraints as $c): ?>
        <div class="sl-constraint sl-constraint--<?= e($c['severity']) ?>">
          <i class="fas <?= $c['severity'] === 'danger' ? 'fa-triangle-exclamation' : ($c['severity'] === 'warn' ? 'fa-clock' : 'fa-circle-info') ?>"></i>
          <div><strong><?= e($c['assessor']) ?></strong> — <?= e($c['message']) ?></div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </section>
</div>

<!-- Rebalancing suggestions -->
<section class="as-card" style="margin-top:18px">
  <div class="as-card__header">
    <div><h3>Rebalancing suggestions</h3><p>Move work from overloaded assessors to those with available capacity.</p></div>
    <a class="as-link" href="<?= url('assessor/assessments.php') ?>">Reassign in queue <i class="fas fa-arrow-right"></i></a>
  </div>
  <?php if (!$suggestions): ?>
    <div class="as-empty" style="min-height:120px"><div class="as-empty__icon"><i class="fas fa-scale-balanced"></i></div><strong>Workload is balanced</strong><span>No overloaded assessors detected.</span></div>
  <?php else: ?>
    <?php foreach ($suggestions as $s): ?>
      <div class="sl-suggestion">
        <div class="sl-suggestion__head">
          <div>
            <strong><?= e($s['from']['name']) ?></strong>
            is at <span class="sl-suggestion__chip"><?= number_format($s['from']['utilization_pct'], 1) ?>%</span>
            utilisation — consider moving <strong><?= number_format($s['move_count']) ?></strong> assessment(s).
          </div>
        </div>
        <?php if ($s['targets']): ?>
          <div class="sl-suggestion__targets">
            <?php foreach ($s['targets'] as $t): ?>
              <span class="sl-suggestion__target"><i class="fas fa-arrow-right"></i> <?= e($t['assessor']['name']) ?> · spare <?= number_format($t['spare']) ?></span>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <div style="font-size:12px;opacity:.65">No available assessors with spare capacity — consider increasing capacity or deferring lower-priority assessments.</div>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</section>

<!-- Capacity overview table -->
<section class="as-card" style="margin-top:18px">
  <div class="as-card__header"><div><h3>Capacity overview</h3><p>All assessors and their configured capacity vs. current load.</p></div></div>
  <div style="overflow-x:auto">
    <table class="sl-capacity-table">
      <thead>
        <tr>
          <th>Assessor</th>
          <th style="text-align:right">Open</th>
          <th style="text-align:right">Overdue</th>
          <th style="text-align:right">Capacity</th>
          <th style="text-align:right">Allocated</th>
          <th style="text-align:right">Utilisation</th>
          <th>Status</th>
          <th>Notes</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($workload as $w): ?>
          <tr>
            <td>
              <div style="display:flex;align-items:center;gap:8px">
                <span style="width:28px;height:28px;border-radius:50%;background:rgba(79,70,229,.12);display:grid;place-items:center;font-size:10px;font-weight:800;flex:0 0 28px"><?= e(as_initials($w['first_name'], $w['last_name'])) ?></span>
                <div><strong><?= e($w['name']) ?></strong></div>
              </div>
            </td>
            <td class="sl-capacity-table__num"><?= number_format($w['open_pending']) ?></td>
            <td class="sl-capacity-table__num" style="<?= $w['overdue'] > 0 ? 'color:#ef4444' : '' ?>"><?= number_format($w['overdue']) ?></td>
            <td class="sl-capacity-table__num"><?= number_format($w['capacity_hours'], 0) ?>h</td>
            <td class="sl-capacity-table__num"><?= number_format($w['allocated_hours'], 1) ?>h</td>
            <td class="sl-capacity-table__num"><?= number_format($w['utilization_pct'], 1) ?>%</td>
            <td><span class="sl-pill sl-pill--<?= e($w['band']) ?>"><?= e($w['band_label']) ?></span></td>
            <td style="font-size:11px;opacity:.7"><?= e($w['notes'] ?: '—') ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<div class="as-security">
  <i class="fas fa-shield-halved"></i>
  <div>
    <strong>Managerial changes are auditable</strong>
    <span>Capacity changes are recorded with the acting user and timestamp so workload planning decisions remain reviewable.</span>
  </div>
</div>

<?php require __DIR__ . '/_layout_end.php'; ?>