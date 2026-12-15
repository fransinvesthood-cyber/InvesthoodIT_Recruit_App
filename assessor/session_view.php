<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('assessor');
$user = current_user();
$flashes = render_flashes();
$currentPage = 'sessions';
$pageTitle = 'Session';
require_once __DIR__ . '/_helpers.php';
require_once __DIR__ . '/_sessions.php';
$conn = Database::getConnection();
sess_ensure_schema($conn);

$assessorId = (int)($user['id'] ?? $user['user_id'] ?? 0);
if ($assessorId <= 0) { http_response_code(403); exit('Invalid Assessor account.'); }

$sessionId = (int)($_GET['id'] ?? 0);
$session = sess_load_session($conn, $sessionId, $assessorId);
if (!$session) { http_response_code(404); exit('Session not found.'); }

$resources  = sess_load_resources($conn, $sessionId);
$candidates = sess_load_candidates($conn, $sessionId);
$checklist  = sess_load_checklist($conn, $sessionId);
$readiness  = sess_compute_readiness($session, $resources, $candidates, $checklist);
$rClass     = sess_readiness_class($readiness['score']);

require __DIR__ . '/_layout_start.php';
sess_render_styles();
?>

<div class="sess-toolbar">
  <a class="sess-btn sess-btn--ghost" href="<?=url('assessor/sessions.php')?>"><i class="fas fa-arrow-left"></i> All sessions</a>
  <a class="sess-btn" href="<?=url('assessor/session_edit.php?id='.(int)$session['id'])?>"><i class="fas fa-pen"></i> Edit Session</a>
</div>

<section class="as-card" style="margin-bottom:18px">
  <div class="as-card__header">
    <div>
      <h3><?=e($session['title'])?></h3>
      <p><span class="sess-code"><?=e($session['session_code'])?></span>
        · <?=e(date('D j M Y', strtotime($session['scheduled_date'])))?>
        · <?=e(substr($session['start_time'],0,5))?> – <?=e(substr($session['end_time'],0,5))?>
        <?php if (!empty($session['location'])): ?> · <?=e($session['location'])?><?php endif; ?>
        <?php if (!empty($session['room'])): ?> · Room <?=e($session['room'])?><?php endif; ?>
      </p>
    </div>
    <span class="sess-ready <?=e($rClass)?>"><i class="fas fa-gauge-high"></i> Readiness <?=$readiness['score']?>%</span>
  </div>

  <div class="sess-grid">
    <?php foreach ($readiness['checks'] as $c): $cl = $c['points']===$c['max']?'ok':($c['points']>0?'warn':'bad'); ?>
      <div class="sess-panel">
        <h4><?=e($c['label'])?></h4>
        <div style="display:flex;align-items:center;gap:10px;margin-top:6px">
          <div class="sess-ready__bar" style="flex:1;width:auto;height:8px">
            <span class="sess-ready__fill sess-ready__fill--<?=$cl?>" style="width:<?=$c['max']>0?round(($c['points']/$c['max'])*100):0?>%"></span>
          </div>
          <strong style="font-size:13px"><?=$c['points']?>/<?=$c['max']?></strong>
        </div>
        <p class="hint" style="margin-top:6px"><?=$c['done']?> of <?=$c['total']?> complete</p>
      </div>
    <?php endforeach; ?>
  </div>

  <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:16px">
    <span class="as-status as-status--<?=e(sess_class($session['status']))?>"><?=e(sess_label($session['status']))?></span>
    <span class="sess-ready" style="background:rgba(127,127,127,.1);color:inherit">Capacity <?=(int)$session['capacity']?></span>
    <span class="sess-ready" style="background:rgba(127,127,127,.1);color:inherit"><i class="fas fa-user-group"></i> <?=count($candidates)?> candidates</span>
    <span class="sess-ready" style="background:rgba(127,127,127,.1);color:inherit"><i class="fas fa-box"></i> <?=count($resources)?> resources</span>
  </div>
</section>

<section class="sess-grid">
  <div class="as-card">
    <div class="as-card__header"><div><h3>Resources</h3><p>Equipment, materials, personnel and facilities.</p></div></div>
    <?php if (!$resources): ?>
      <div class="sess-empty">None recorded.</div>
    <?php else: foreach ($resources as $r): ?>
      <div class="sess-row">
        <div class="sess-row__main">
          <strong><?=e($r['resource_name'])?> × <?=(int)$r['quantity']?></strong>
          <span><?=e(ucfirst($r['resource_type']))?><?=!empty($r['owner'])?' · '.e($r['owner']):''?></span>
        </div>
        <span class="sess-badge sess-badge--<?=e($r['status'])?>"><?=e(ucfirst($r['status']))?></span>
      </div>
    <?php endforeach; endif; ?>
  </div>

  <div class="as-card">
    <div class="as-card__header"><div><h3>Candidates</h3><p>Invited participants and attendance.</p></div></div>
    <?php if (!$candidates): ?>
      <div class="sess-empty">None invited.</div>
    <?php else: foreach ($candidates as $c): ?>
      <div class="sess-row">
        <div class="sess-row__main">
          <strong><?=e(trim(($c['first_name']??'').' '.($c['last_name']??'')) ?: 'Participant #'.(int)$c['participant_id'])?></strong>
          <span><?=e($c['email'] ?? '')?></span>
        </div>
        <span class="sess-badge sess-badge--<?=e($c['attendance_status'])?>"><?=e(ucfirst($c['attendance_status']))?></span>
      </div>
    <?php endforeach; endif; ?>
  </div>
</section>

<section class="as-card" style="margin-top:18px">
  <div class="as-card__header"><div><h3>Readiness checklist</h3><p>Completed items are ticked off.</p></div></div>
  <?php if (!$checklist): ?><div class="sess-empty">No checklist yet.</div>
  <?php else: foreach ($checklist as $c): ?>
    <div class="sess-check">
      <input type="checkbox" disabled <?=(int)$c['is_complete']?'checked':''?>>
      <label style="<?=(int)$c['is_complete']?'text-decoration:line-through;opacity:.65':''?>"><?=e($c['item_label'])?></label>
    </div>
  <?php endforeach; endif; ?>
</section>

<?php require __DIR__ . '/_layout_end.php'; ?>