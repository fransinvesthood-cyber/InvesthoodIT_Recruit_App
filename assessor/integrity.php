<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('assessor');

$user = current_user();
$flashes = render_flashes();
$currentPage = 'integrity';
$pageTitle = 'Integrity & Irregularities';
require_once __DIR__.'/_helpers.php';
require_once __DIR__ . '/../includes/integrity_helpers.php';

$assessorId = (int)($user['id'] ?? $user['user_id'] ?? 0);
if ($assessorId <= 0) { http_response_code(403); exit('Invalid Assessor account.'); }

$conn = Database::getConnection();
integrity_ensure_schema($conn);

$statuses   = integrity_statuses();
$severities = integrity_severities();
$categories = integrity_categories();

$fStatus   = trim((string)($_GET['status'] ?? ''));
$fSeverity = trim((string)($_GET['severity'] ?? ''));
$fCategory = trim((string)($_GET['category'] ?? ''));
$fSearch   = trim((string)($_GET['q'] ?? ''));

$where = ['ir.assessor_id = ?'];
$params = [$assessorId];
$types = 'i';
if ($fStatus !== '' && isset($statuses[$fStatus]))   { $where[] = 'ir.status = ?';   $params[] = $fStatus;   $types .= 's'; }
if ($fSeverity !== '' && isset($severities[$fSeverity])) { $where[] = 'ir.severity = ?'; $params[] = $fSeverity; $types .= 's'; }
if ($fCategory !== '' && isset($categories[$fCategory])) { $where[] = 'ir.category = ?'; $params[] = $fCategory; $types .= 's'; }
if ($fSearch !== '') {
    $where[] = '(ir.title LIKE ? OR ir.description LIKE ? OR CONCAT(u.first_name," ",u.last_name) LIKE ?)';
    $like = '%' . $fSearch . '%';
    array_push($params, $like, $like, $like);
    $types .= 'sss';
}

$sql = "SELECT ir.*, u.first_name, u.last_name,
               ao.code AS outcome_code, ao.title AS outcome_title,
               aa.attempt_number
          FROM assessment_irregularities ir
          JOIN assessment_attempts aa ON aa.id = ir.attempt_id
          JOIN users u ON u.id = aa.participant_id
          JOIN assessment_outcomes ao ON ao.id = aa.outcome_id
         WHERE " . implode(' AND ', $where) . "
         ORDER BY FIELD(ir.status,'escalated','under_investigation','evidence_pending','reported','substantiated','unsubstantiated','closed'),
                  FIELD(ir.severity,'critical','high','medium','low'),
                  ir.created_at DESC
         LIMIT 300";
$rows = [];
if ($stmt = $conn->prepare($sql)) {
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) $rows[] = $r;
    $stmt->close();
}

$stats = ['total'=>0,'open'=>0,'escalated'=>0,'substantiated'=>0,'closed'=>0,'stale'=>0];
if ($ss = $conn->prepare(
    "SELECT COUNT(*) total,
            COALESCE(SUM(status IN ('reported','under_investigation','evidence_pending')),0) open_count,
            COALESCE(SUM(status='escalated'),0) escalated,
            COALESCE(SUM(status='substantiated'),0) substantiated,
            COALESCE(SUM(status='closed'),0) closed,
            COALESCE(SUM(status NOT IN ('closed','substantiated','unsubstantiated')
                        AND created_at < NOW() - INTERVAL 14 DAY),0) stale
       FROM assessment_irregularities WHERE assessor_id = ?"
)) {
    $ss->bind_param('i', $assessorId); $ss->execute();
    $r = $ss->get_result()->fetch_assoc() ?: [];
    foreach ($stats as $k => $_) $stats[$k] = (int)($r[$k] ?? 0);
    $ss->close();
}

require __DIR__ . '/_layout_start.php';
echo integrity_styles();
?>

<section class="as-hero">
  <div class="as-hero__content">
    <span class="as-hero__eyebrow"><i class="fas fa-shield-halved"></i> Assessment Integrity</span>
    <h2>Integrity &amp; Irregularity Monitoring</h2>
    <p>Record suspected irregularities, capture supporting evidence, track investigations and escalate misconduct for independent review — with a complete audit trail.</p>
    <div class="as-hero__actions">
      <a class="as-btn as-btn--light" href="<?=url('assessor/integrity_report.php')?>"><i class="fas fa-plus"></i> Report irregularity</a>
      <a class="as-btn as-btn--glass" href="<?=url('assessor/assessments.php')?>"><i class="fas fa-clipboard-check"></i> Back to Assessment Queue</a>
    </div>
  </div>
  <div class="as-hero__visual">
    <div class="as-quality-orb">
      <div class="as-quality-orb__icon"><i class="fas fa-fingerprint"></i></div>
      <strong>Audit-ready</strong><span>Every action logged</span>
    </div>
  </div>
</section>

<?php if (!empty($flashes)): ?>
  <?php foreach ($flashes as $f): ?>
    <div class="ir-flash ir-flash--<?=e($f['type'] ?? 'success')?>"><?=e($f['message'] ?? '')?></div>
  <?php endforeach; ?>
<?php endif; ?>

<section class="as-stats as-stats--5">
  <article class="as-stat"><span class="as-stat__icon as-stat__icon--blue"><i class="fas fa-folder-open"></i></span><strong><?=number_format($stats['total'])?></strong><span>Total reports</span></article>
  <article class="as-stat"><span class="as-stat__icon as-stat__icon--orange"><i class="fas fa-hourglass-half"></i></span><strong><?=number_format($stats['open'])?></strong><span>Open investigations</span></article>
  <article class="as-stat"><span class="as-stat__icon as-stat__icon--red"><i class="fas fa-arrow-up-right-from-square"></i></span><strong><?=number_format($stats['escalated'])?></strong><span>Escalated</span></article>
  <article class="as-stat"><span class="as-stat__icon as-stat__icon--green"><i class="fas fa-circle-check"></i></span><strong><?=number_format($stats['substantiated'])?></strong><span>Substantiated</span></article>
  <article class="as-stat"><span class="as-stat__icon as-stat__icon--purple"><i class="fas fa-lock"></i></span><strong><?=number_format($stats['closed'])?></strong><span>Closed</span></article>
</section>

<?php if ($stats['stale'] > 0): ?>
  <div class="ir-flash ir-flash--error"><i class="fas fa-triangle-exclamation"></i> <?=number_format($stats['stale'])?> open case(s) have been dormant for more than 14 days.</div>
<?php endif; ?>

<div class="as-card" style="margin-top:18px">
  <div class="as-card__header">
    <div><h3>Irregularity register</h3><p>Every irregularity reported against attempts assigned to you.</p></div>
    <a class="as-btn as-btn--primary" href="<?=url('assessor/integrity_report.php')?>"><i class="fas fa-plus"></i> Report irregularity</a>
  </div>

  <form method="get" class="ir-filters">
    <input type="text" name="q" placeholder="Search title, description or candidate…" value="<?=e($fSearch)?>">
    <select name="status">
      <option value="">All statuses</option>
      <?php foreach ($statuses as $k => $v): ?>
        <option value="<?=e($k)?>" <?=$fStatus===$k?'selected':''?>><?=e($v)?></option>
      <?php endforeach; ?>
    </select>
    <select name="severity">
      <option value="">All severities</option>
      <?php foreach ($severities as $k => $v): ?>
        <option value="<?=e($k)?>" <?=$fSeverity===$k?'selected':''?>><?=e($v)?></option>
      <?php endforeach; ?>
    </select>
    <select name="category">
      <option value="">All categories</option>
      <?php foreach ($categories as $k => $v): ?>
        <option value="<?=e($k)?>" <?=$fCategory===$k?'selected':''?>><?=e($v)?></option>
      <?php endforeach; ?>
    </select>
    <button type="submit"><i class="fas fa-filter"></i> Filter</button>
    <a href="<?=url('assessor/integrity.php')?>">Reset</a>
  </form>

  <?php if (!$rows): ?>
    <div class="as-empty">
      <div class="as-empty__icon"><i class="fas fa-shield-halved"></i></div>
      <strong>No irregularities recorded</strong>
      <span>When you identify a suspected irregularity during an assessment, record it here so it can be investigated and escalated as needed.</span>
    </div>
  <?php else: ?>
    <div style="overflow-x:auto">
    <table class="ir-table">
      <thead>
        <tr><th>Irregularity</th><th>Candidate</th><th>Category</th><th>Severity</th><th>Status</th><th>Reported</th><th></th></tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $r):
          $name = trim(($r['first_name'] ?? '').' '.($r['last_name'] ?? '')) ?: 'Participant';
          $age  = (time() - strtotime((string)$r['created_at'])) / 86400;
      ?>
        <tr>
          <td>
            <a href="<?=url('assessor/integrity_review.php?id='.(int)$r['id'])?>"><?=e($r['title'])?></a>
            <span class="ir-table__sub"><?=e($r['outcome_code'])?> · Attempt <?=(int)$r['attempt_number']?></span>
          </td>
          <td><?=e($name)?><span class="ir-table__sub"><?=e($r['email'] ?? '')?></span></td>
          <td><?=e(integrity_category_label($r['category']))?></td>
          <td><span class="ir-badge <?=e(integrity_severity_class($r['severity']))?>"><?=e(integrity_severity_label($r['severity']))?></span></td>
          <td><span class="ir-badge <?=e(integrity_status_class($r['status']))?>"><?=e(integrity_status_label($r['status']))?></span></td>
          <td>
            <?=e(date('d M Y', strtotime((string)$r['created_at'])))?>
            <?php if ($age > 14 && !in_array($r['status'], ['closed','substantiated','unsubstantiated'], true)): ?>
              <span class="ir-table__sub" style="color:#b91c1c"><i class="fas fa-triangle-exclamation"></i> Dormant <?=floor($age)?>d</span>
            <?php endif; ?>
          </td>
          <td><a href="<?=url('assessor/integrity_review.php?id='.(int)$r['id'])?>" class="as-link">Review <i class="fas fa-arrow-right"></i></a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/_layout_end.php'; ?>