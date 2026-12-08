<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');
// ... rest of the file unchanged ...
//<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('assessor');
$user = current_user();
$flashes = render_flashes();
$currentPage = 'sessions';
$pageTitle = 'Assessment Sessions';
require_once __DIR__ . '/_helpers.php';
require_once __DIR__ . '/_sessions.php';
$conn = Database::getConnection();
sess_ensure_schema($conn);

$assessorId = (int)($user['id'] ?? $user['user_id'] ?? 0);
if ($assessorId <= 0) { http_response_code(403); exit('Invalid Assessor account.'); }

$filter = $_GET['status'] ?? 'upcoming';
$allowed = ['upcoming','all','draft','scheduled','in_progress','completed','cancelled'];
if (!in_array($filter, $allowed, true)) $filter = 'upcoming';

$whereStatus = '';
switch ($filter) {
    case 'draft': case 'scheduled': case 'in_progress': case 'completed': case 'cancelled':
        $whereStatus = "AND s.status = '" . $conn->real_escape_string($filter) . "'";
        break;
    case 'upcoming':
        $whereStatus = "AND s.scheduled_date >= CURDATE() AND s.status NOT IN ('completed','cancelled')";
        break;
    case 'all':
    default:
        $whereStatus = '';
}

$sessions = [];
$q = $conn->prepare(
    "SELECT s.*, ao.code outcome_code, ao.title outcome_title
       FROM assessment_sessions s
       LEFT JOIN assessment_outcomes ao ON ao.id = s.outcome_id
      WHERE s.assessor_id = ? {$whereStatus}
      ORDER BY s.scheduled_date ASC, s.start_time ASC
      LIMIT 200"
);
if ($q) {
    $q->bind_param('i', $assessorId);
    $q->execute();
    $res = $q->get_result();
    while ($r = $res->fetch_assoc()) $sessions[] = $r;
    $q->close();
}

// Quick stats
$stats = ['total'=>0,'this_week'=>0,'ready'=>0,'blocked'=>0,'completed'=>0];
$sq = $conn->prepare("SELECT COUNT(*) total,
                             COALESCE(SUM(scheduled_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)),0) this_week,
                             COALESCE(SUM(readiness_score >= 80),0) ready,
                             COALESCE(SUM(readiness_score < 50 AND status IN ('draft','scheduled')),0) blocked,
                             COALESCE(SUM(status='completed'),0) completed
                        FROM assessment_sessions WHERE assessor_id = ?");
if ($sq) {
    $sq->bind_param('i', $assessorId);
    $sq->execute();
    $row = $sq->get_result()->fetch_assoc() ?: [];
    foreach ($stats as $k => $_) $stats[$k] = (int)($row[$k] ?? 0);
    $sq->close();
}

require __DIR__ . '/_layout_start.php';
sess_render_styles();
?>

<section class="as-hero">
  <div class="as-hero__content">
    <span class="as-hero__eyebrow"><i class="fas fa-calendar-days"></i> Session Coordination</span>
    <h2>Assessment sessions &amp; resources.</h2>
    <p>Organise assessment sessions, coordinate resources, confirm candidate participation, and track readiness — all in one place.</p>
    <div class="as-hero__actions">
      <a class="as-btn as-btn--light" href="<?=url('assessor/session_edit.php')?>"><i class="fas fa-plus"></i> New Session</a>
      <a class="as-btn as-btn--glass" href="<?=url('assessor/sessions.php?status=upcoming')?>"><i class="fas fa-calendar-check"></i> Upcoming</a>
    </div>
  </div>
  <div class="as-hero__visual">
    <div class="as-quality-orb">
      <div class="as-quality-orb__icon"><i class="fas fa-calendar-days"></i></div>
      <strong><?=number_format($stats['ready'])?></strong>
      <span>Sessions ready</span>
    </div>
  </div>
</section>

<section class="sess-stats">
  <article class="sess-stat"><strong><?=number_format($stats['total'])?></strong><span>Total sessions</span></article>
  <article class="sess-stat"><strong><?=number_format($stats['this_week'])?></strong><span>Next 7 days</span></article>
  <article class="sess-stat"><strong><?=number_format($stats['ready'])?></strong><span>Ready (≥ 80%)</span></article>
  <article class="sess-stat"><strong><?=number_format($stats['blocked'])?></strong><span>Needs attention (&lt; 50%)</span></article>
  <article class="sess-stat"><strong><?=number_format($stats['completed'])?></strong><span>Completed</span></article>
</section>

<section class="as-card">
  <div class="sess-toolbar">
    <div class="sess-tabs">
      <?php foreach ([
        'upcoming'    => 'Upcoming',
        'all'         => 'All',
        'draft'       => 'Draft',
        'scheduled'   => 'Scheduled',
        'in_progress' => 'In Progress',
        'completed'   => 'Completed',
        'cancelled'   => 'Cancelled',
      ] as $key => $label): ?>
        <a class="<?=$filter === $key ? 'is-active' : ''?>"
           href="<?=url('assessor/sessions.php?status='.$key)?>"><?=e($label)?></a>
      <?php endforeach; ?>
    </div>
    <a class="sess-btn" href="<?=url('assessor/session_edit.php')?>"><i class="fas fa-plus"></i> New Session</a>
  </div>

  <?php if (!$sessions): ?>
    <div class="sess-empty">
      <i class="fas fa-calendar-xmark" style="font-size:28px;opacity:.4"></i>
      <p>No sessions in this view yet. Create your first session to start coordinating resources.</p>
    </div>
  <?php else: ?>
    <div style="overflow-x:auto">
    <table class="sess-table">
      <thead>
        <tr>
          <th>Session</th>
          <th>When</th>
          <th>Venue</th>
          <th>Status</th>
          <th>Readiness</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($sessions as $s):
        $score = (int)$s['readiness_score'];
        $rClass = sess_readiness_class($score);
        $fillClass = $score >= 80 ? 'ok' : ($score >= 50 ? 'warn' : 'bad');
      ?>
        <tr>
          <td>
            <div style="display:flex;flex-direction:column;gap:4px">
              <span class="sess-code"><?=e($s['session_code'])?></span>
              <strong><?=e($s['title'])?></strong>
              <?php if (!empty($s['outcome_code'])): ?>
                <span style="font-size:12px;opacity:.6"><?=e($s['outcome_code'])?> · <?=e($s['outcome_title'])?></span>
              <?php endif; ?>
            </div>
          </td>
          <td>
            <strong><?=e(date('D j M Y', strtotime($s['scheduled_date'])))?></strong>
            <div style="font-size:12px;opacity:.65"><?=e(substr($s['start_time'],0,5))?> – <?=e(substr($s['end_time'],0,5))?></div>
          </td>
          <td>
            <div style="font-size:13px"><?=e($s['location'] ?: '—')?></div>
            <?php if (!empty($s['room'])): ?><div style="font-size:12px;opacity:.65">Room <?=e($s['room'])?></div><?php endif; ?>
          </td>
          <td>
            <span class="as-status as-status--<?=e(sess_class($s['status']))?>"><?=e(sess_label($s['status']))?></span>
          </td>
          <td>
            <span class="sess-ready <?=e($rClass)?>">
              <span class="sess-ready__bar"><span class="sess-ready__fill sess-ready__fill--<?=$fillClass?>" style="width:<?=$score?>%"></span></span>
              <?=$score?>%
            </span>
          </td>
          <td style="text-align:right;white-space:nowrap">
            <a class="sess-btn sess-btn--ghost" href="<?=url('assessor/session_view.php?id='.(int)$s['id'])?>"><i class="fas fa-eye"></i> View</a>
            <a class="sess-btn sess-btn--ghost" href="<?=url('assessor/session_edit.php?id='.(int)$s['id'])?>"><i class="fas fa-pen"></i> Edit</a>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  <?php endif; ?>
</section>

<?php require __DIR__ . '/_layout_end.php'; ?>