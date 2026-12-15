<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('assessor');
$user = current_user();
$flashes = render_flashes();
$currentPage = 'sessions';
$pageTitle = 'Edit Session';
require_once __DIR__ . '/_helpers.php';
require_once __DIR__ . '/_sessions.php';
$conn = Database::getConnection();
sess_ensure_schema($conn);

$assessorId = (int)($user['id'] ?? $user['user_id'] ?? 0);
if ($assessorId <= 0) { http_response_code(403); exit('Invalid Assessor account.'); }

$sessionId = (int)($_GET['id'] ?? 0);
$isNew     = $sessionId === 0;
$session   = null;

if (!$isNew) {
    $session = sess_load_session($conn, $sessionId, $assessorId);
    if (!$session) { http_response_code(404); exit('Session not found.'); }
}

/* ----------------------------------------------------------------------
 * POST actions
 * -------------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    /* ---- save_session ------------------------------------------------ */
    if ($action === 'save_session') {
        $code    = trim((string)($_POST['session_code'] ?? ''));
        $title   = trim((string)($_POST['title'] ?? ''));
        $outcome = (int)($_POST['outcome_id'] ?? 0) ?: null;
        $date    = trim((string)($_POST['scheduled_date'] ?? ''));
        $start   = trim((string)($_POST['start_time'] ?? ''));
        $end     = trim((string)($_POST['end_time'] ?? ''));
        $loc     = trim((string)($_POST['location'] ?? ''));
        $room    = trim((string)($_POST['room'] ?? ''));
        $cap     = max(1, (int)($_POST['capacity'] ?? 12));
        $status  = in_array($_POST['status'] ?? 'draft', sess_status_choices(), true) ? $_POST['status'] : 'draft';
        $notes   = trim((string)($_POST['notes'] ?? ''));

        if ($code === '') $code = 'SESS-' . strtoupper(bin2hex(random_bytes(3)));

        if ($title === '' || $date === '' || $start === '' || $end === '') {
            flash('error', 'Please fill in the required session fields.');
        } else {
            try {
                if ($isNew) {
                    $stmt = $conn->prepare(
                        "INSERT INTO assessment_sessions
                         (session_code,title,outcome_id,assessor_id,scheduled_date,start_time,end_time,
                          location,room,capacity,status,notes)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?)"
                    );
                    $stmt->bind_param(
                        'ssiisssssiss',
                        $code, $title, $outcome, $assessorId, $date, $start, $end,
                        $loc, $room, $cap, $status, $notes
                    );
                    $stmt->execute();
                    $sessionId = (int)$conn->insert_id;
                    $stmt->close();
                    sess_seed_checklist($conn, $sessionId);
                } else {
                    $stmt = $conn->prepare(
                        "UPDATE assessment_sessions
                            SET session_code=?,title=?,outcome_id=?,scheduled_date=?,start_time=?,end_time=?,
                                location=?,room=?,capacity=?,status=?,notes=?
                          WHERE id=? AND assessor_id=?"
                    );
                    $stmt->bind_param(
                        'ssisssssissii',
                        $code, $title, $outcome, $date, $start, $end,
                        $loc, $room, $cap, $status, $notes, $sessionId, $assessorId
                    );
                    $stmt->execute();
                    $stmt->close();
                }
                sess_refresh_readiness($conn, $sessionId);
                flash('success', $isNew ? 'Session created.' : 'Session updated.');
                redirect('assessor/session_edit.php?id=' . $sessionId);
            } catch (Throwable $ex) {
                error_log('[save_session] ' . $ex->getMessage());
                flash('error', 'Could not save session. Please try again.');
            }
        }
    }

    /* ---- add_resource ------------------------------------------------ */
    if ($sessionId > 0 && $action === 'add_resource') {
        $type  = in_array($_POST['resource_type'] ?? '', ['equipment','material','personnel','facility','other'], true) ? $_POST['resource_type'] : 'other';
        $name  = trim((string)($_POST['resource_name'] ?? ''));
        $qty   = max(1, (int)($_POST['quantity'] ?? 1));
        $stat  = in_array($_POST['status'] ?? '', ['pending','available','unavailable','substituted'], true) ? $_POST['status'] : 'pending';
        $owner = trim((string)($_POST['owner'] ?? ''));
        $note  = trim((string)($_POST['notes'] ?? ''));
        if ($name !== '') {
            $ins = $conn->prepare("INSERT INTO session_resources (session_id,resource_type,resource_name,quantity,status,owner,notes) VALUES (?,?,?,?,?,?,?)");
            $ins->bind_param('ississs', $sessionId, $type, $name, $qty, $stat, $owner, $note);
            $ins->execute();
            $ins->close();
            sess_refresh_readiness($conn, $sessionId);
            flash('success', 'Resource added.');
        }
        redirect('assessor/session_edit.php?id=' . $sessionId . '#resources');
    }

    if ($sessionId > 0 && $action === 'update_resource') {
        $rid  = (int)($_POST['resource_id'] ?? 0);
        $stat = in_array($_POST['status'] ?? '', ['pending','available','unavailable','substituted'], true) ? $_POST['status'] : 'pending';
        $upd  = $conn->prepare("UPDATE session_resources SET status=? WHERE id=? AND session_id=?");
        $upd->bind_param('sii', $stat, $rid, $sessionId);
        $upd->execute();
        $upd->close();
        sess_refresh_readiness($conn, $sessionId);
        flash('success', 'Resource updated.');
        redirect('assessor/session_edit.php?id=' . $sessionId . '#resources');
    }

    if ($sessionId > 0 && $action === 'delete_resource') {
        $rid = (int)($_POST['resource_id'] ?? 0);
        $del = $conn->prepare("DELETE FROM session_resources WHERE id=? AND session_id=?");
        $del->bind_param('ii', $rid, $sessionId);
        $del->execute();
        $del->close();
        sess_refresh_readiness($conn, $sessionId);
        flash('success', 'Resource removed.');
        redirect('assessor/session_edit.php?id=' . $sessionId . '#resources');
    }

    /* ---- candidates -------------------------------------------------- */
    if ($sessionId > 0 && $action === 'add_candidate') {
        $pid = (int)($_POST['participant_id'] ?? 0);
        $att = (int)($_POST['attempt_id'] ?? 0) ?: null;
        if ($pid > 0) {
            $ins = $conn->prepare("INSERT IGNORE INTO session_candidates (session_id,participant_id,attempt_id,attendance_status) VALUES (?,?,?,'invited')");
            $ins->bind_param('iii', $sessionId, $pid, $att);
            $ins->execute();
            $ins->close();
            sess_refresh_readiness($conn, $sessionId);
            flash('success', 'Candidate invited.');
        }
        redirect('assessor/session_edit.php?id=' . $sessionId . '#candidates');
    }

    if ($sessionId > 0 && $action === 'update_candidate') {
        $cid = (int)($_POST['candidate_id'] ?? 0);
        $att = in_array($_POST['attendance_status'] ?? '', ['invited','confirmed','declined','attended','absent','withdrawn'], true) ? $_POST['attendance_status'] : 'invited';
        $conf = in_array($att, ['confirmed','attended'], true) ? date('Y-m-d H:i:s') : null;
        $upd = $conn->prepare("UPDATE session_candidates SET attendance_status=?, confirmed_at=? WHERE id=? AND session_id=?");
        $upd->bind_param('ssii', $att, $conf, $cid, $sessionId);
        $upd->execute();
        $upd->close();
        sess_refresh_readiness($conn, $sessionId);
        flash('success', 'Attendance updated.');
        redirect('assessor/session_edit.php?id=' . $sessionId . '#candidates');
    }

    if ($sessionId > 0 && $action === 'remove_candidate') {
        $cid = (int)($_POST['candidate_id'] ?? 0);
        $del = $conn->prepare("DELETE FROM session_candidates WHERE id=? AND session_id=?");
        $del->bind_param('ii', $cid, $sessionId);
        $del->execute();
        $del->close();
        sess_refresh_readiness($conn, $sessionId);
        flash('success', 'Candidate removed.');
        redirect('assessor/session_edit.php?id=' . $sessionId . '#candidates');
    }

    /* ---- checklist --------------------------------------------------- */
    if ($sessionId > 0 && $action === 'toggle_checklist') {
        $chk  = (int)($_POST['checklist_id'] ?? 0);
        $cur  = (int)($_POST['current'] ?? 0);
        $new  = $cur ? 0 : 1;
        $done = $new ? date('Y-m-d H:i:s') : null;
        $upd  = $conn->prepare("UPDATE session_checklist SET is_complete=?, completed_by=?, completed_at=? WHERE id=? AND session_id=?");
        $upd->bind_param('iisii', $new, $assessorId, $done, $chk, $sessionId);
        $upd->execute();
        $upd->close();
        sess_refresh_readiness($conn, $sessionId);
        redirect('assessor/session_edit.php?id=' . $sessionId . '#checklist');
    }

    /* ---- delete_session --------------------------------------------- */
    if ($sessionId > 0 && $action === 'delete_session') {
        foreach (['session_resources','session_candidates','session_checklist'] as $tbl) {
            $conn->query("DELETE FROM {$tbl} WHERE session_id = " . (int)$sessionId);
        }
        $del = $conn->prepare("DELETE FROM assessment_sessions WHERE id=? AND assessor_id=?");
        $del->bind_param('ii', $sessionId, $assessorId);
        $del->execute();
        $del->close();
        flash('success', 'Session deleted.');
        redirect('assessor/sessions.php');
    }
}

/* ----------------------------------------------------------------------
 * Load fresh data
 * -------------------------------------------------------------------- */
if (!$isNew) {
    $session = sess_load_session($conn, $sessionId, $assessorId) ?? $session;
}
$resources  = $sessionId > 0 ? sess_load_resources($conn, $sessionId) : [];
$candidates = $sessionId > 0 ? sess_load_candidates($conn, $sessionId) : [];
$checklist  = $sessionId > 0 ? sess_load_checklist($conn, $sessionId) : [];
$readiness  = $session ? sess_compute_readiness($session, $resources, $candidates, $checklist) : null;

$outcomes = [];
if (as_has_table($conn, 'assessment_outcomes')) {
    if ($r = $conn->query("SELECT id, code, title FROM assessment_outcomes ORDER BY code")) {
        while ($row = $r->fetch_assoc()) $outcomes[] = $row;
    }
}

$attemptOptions = [];
if (as_has_table($conn, 'assessment_attempts')) {
    $q = $conn->prepare(
        "SELECT aa.id attempt_id, aa.participant_id, u.first_name, u.last_name, u.email, ao.code
           FROM assessment_attempts aa
           JOIN users u ON u.id = aa.participant_id
           JOIN assessment_outcomes ao ON ao.id = aa.outcome_id
          WHERE aa.assessor_id = ?
          ORDER BY u.last_name, u.first_name LIMIT 300"
    );
    if ($q) {
        $q->bind_param('i', $assessorId);
        $q->execute();
        $res = $q->get_result();
        while ($row = $res->fetch_assoc()) $attemptOptions[] = $row;
        $q->close();
    }
}

require __DIR__ . '/_layout_start.php';
sess_render_styles();
?>

<div class="sess-toolbar">
  <a class="sess-btn sess-btn--ghost" href="<?=url('assessor/sessions.php')?>"><i class="fas fa-arrow-left"></i> Back to sessions</a>
  <?php if (!$isNew && $readiness): $rClass = sess_readiness_class($readiness['score']); ?>
    <span class="sess-ready <?=e($rClass)?>"><i class="fas fa-gauge-high"></i> Readiness <?=$readiness['score']?>%</span>
  <?php endif; ?>
</div>

<section class="as-card" style="margin-bottom:18px">
  <div class="as-card__header">
    <div><h3><?=$isNew ? 'Create assessment session' : 'Edit session details'?></h3>
      <p>Save once to unlock resources, candidates and checklist.</p></div>
  </div>

  <form method="post" class="sess-form">
    <input type="hidden" name="action" value="save_session">
    <label>Session code
      <input type="text" name="session_code" maxlength="64"
             value="<?=e($session['session_code'] ?? 'SESS-' . strtoupper(bin2hex(random_bytes(2))))?>">
    </label>
    <label>Title <input type="text" name="title" required value="<?=e($session['title'] ?? '')?>"></label>
    <label>Linked outcome
      <select name="outcome_id">
        <option value="0">— none —</option>
        <?php foreach ($outcomes as $o): ?>
          <option value="<?=(int)$o['id']?>" <?=!empty($session['outcome_id']) && (int)$session['outcome_id']===(int)$o['id']?'selected':''?>>
            <?=e($o['code'].' · '.$o['title'])?>
          </option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Status
      <select name="status">
        <?php foreach (sess_status_choices() as $st): ?>
          <option value="<?=e($st)?>" <?=($session['status'] ?? 'draft')===$st?'selected':''?>><?=e(sess_label($st))?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Date <input type="date" name="scheduled_date" required value="<?=e($session['scheduled_date'] ?? '')?>"></label>
    <label>Capacity <input type="number" min="1" name="capacity" value="<?=(int)($session['capacity'] ?? 12)?>"></label>
    <label>Start time <input type="time" name="start_time" required value="<?=e(substr($session['start_time'] ?? '09:00',0,5))?>"></label>
    <label>End time <input type="time" name="end_time" required value="<?=e(substr($session['end_time'] ?? '12:00',0,5))?>"></label>
    <label>Location <input type="text" name="location" value="<?=e($session['location'] ?? '')?>"></label>
    <label>Room <input type="text" name="room" value="<?=e($session['room'] ?? '')?>"></label>
    <label class="full">Notes <textarea name="notes"><?=e($session['notes'] ?? '')?></textarea></label>
    <div class="full sess-actions">
      <?php if (!$isNew): ?>
        <button type="submit" name="action" value="delete_session" class="sess-btn sess-btn--danger"
                onclick="return confirm('Delete this session and its resources, candidates and checklist?')">
          <i class="fas fa-trash"></i> Delete
        </button>
      <?php endif; ?>
      <button type="submit" class="sess-btn"><i class="fas fa-floppy-disk"></i> <?=$isNew?'Create Session':'Save Changes'?></button>
    </div>
  </form>
</section>

<?php if (!$isNew): ?>
  <?php if ($readiness): $rClass = sess_readiness_class($readiness['score']); ?>
    <section class="as-card" style="margin-bottom:18px">
      <div class="as-card__header">
        <div><h3>Readiness breakdown</h3><p>Recomputed automatically whenever you save.</p></div>
        <span class="sess-ready <?=e($rClass)?>"><i class="fas fa-gauge-high"></i> <?=$readiness['score']?>%</span>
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
    </section>

    <section class="as-card" style="margin-bottom:18px" id="checklist">
      <div class="as-card__header"><div><h3>Readiness checklist</h3><p>Confirm each essential item.</p></div></div>
      <?php if (!$checklist): ?>
        <div class="sess-empty">No checklist yet — saving the session seeds one automatically.</div>
      <?php else: foreach ($checklist as $c): ?>
        <form method="post" class="sess-check">
          <input type="hidden" name="action" value="toggle_checklist">
          <input type="hidden" name="checklist_id" value="<?=(int)$c['id']?>">
          <input type="hidden" name="current" value="<?=(int)$c['is_complete']?>">
          <input type="checkbox" id="chk-<?=(int)$c['id']?>" <?=(int)$c['is_complete']?'checked':''?> onchange="this.form.submit()">
          <label for="chk-<?=(int)$c['id']?>"><?=e($c['item_label'])?></label>
        </form>
      <?php endforeach; endif; ?>
    </section>

    <section class="as-card" style="margin-bottom:18px" id="resources">
      <div class="as-card__header"><div><h3>Resources</h3><p>Equipment, materials, personnel and facilities.</p></div></div>

      <form method="post" class="sess-form" style="margin-bottom:16px">
        <input type="hidden" name="action" value="add_resource">
        <label>Type
          <select name="resource_type">
            <option value="equipment">Equipment</option>
            <option value="material">Material</option>
            <option value="personnel">Personnel</option>
            <option value="facility">Facility</option>
            <option value="other">Other</option>
          </select>
        </label>
        <label>Name <input type="text" name="resource_name" required placeholder="e.g. Simulated workstation"></label>
        <label>Quantity <input type="number" name="quantity" min="1" value="1"></label>
        <label>Status
          <select name="status">
            <option value="pending">Pending</option>
            <option value="available">Available</option>
            <option value="substituted">Substituted</option>
            <option value="unavailable">Unavailable</option>
          </select>
        </label>
        <label>Owner / supplier <input type="text" name="owner"></label>
        <label class="full">Notes <textarea name="notes"></textarea></label>
        <div class="full sess-actions"><button class="sess-btn" type="submit"><i class="fas fa-plus"></i> Add Resource</button></div>
      </form>

      <?php if (!$resources): ?>
        <div class="sess-empty">No resources recorded yet.</div>
      <?php else: foreach ($resources as $r): ?>
        <div class="sess-row">
          <div class="sess-row__main">
            <strong><?=e($r['resource_name'])?> × <?=(int)$r['quantity']?></strong>
            <span><?=e(ucfirst($r['resource_type']))?><?=!empty($r['owner'])?' · '.e($r['owner']):''?></span>
          </div>
          <span class="sess-badge sess-badge--<?=e($r['status'])?>"><?=e(ucfirst($r['status']))?></span>
          <form method="post" style="display:flex;gap:6px;align-items:center">
            <input type="hidden" name="action" value="update_resource">
            <input type="hidden" name="resource_id" value="<?=(int)$r['id']?>">
            <select name="status" onchange="this.form.submit()" style="padding:6px 8px;border-radius:8px;border:1px solid rgba(127,127,127,.2);background:transparent;color:inherit;font-size:12px">
              <?php foreach (['pending','available','substituted','unavailable'] as $s): ?>
                <option value="<?=e($s)?>" <?=$r['status']===$s?'selected':''?>><?=e(ucfirst($s))?></option>
              <?php endforeach; ?>
            </select>
          </form>
          <form method="post" class="sess-inline-form" onsubmit="return confirm('Remove this resource?')">
            <input type="hidden" name="action" value="delete_resource">
            <input type="hidden" name="resource_id" value="<?=(int)$r['id']?>">
            <button type="submit" title="Remove"><i class="fas fa-trash"></i></button>
          </form>
        </div>
      <?php endforeach; endif; ?>
    </section>

    <section class="as-card" style="margin-bottom:18px" id="candidates">
      <div class="as-card__header"><div><h3>Candidates</h3><p>Invite candidates and track confirmations.</p></div></div>

      <form method="post" class="sess-form" style="margin-bottom:16px">
        <input type="hidden" name="action" value="add_candidate">
        <label class="full">Add candidate (from your assessment attempts)
          <select name="participant_id" required>
            <option value="">— choose —</option>
            <?php foreach ($attemptOptions as $a): ?>
              <option value="<?=(int)$a['participant_id']?>">
                <?=e(trim(($a['first_name']??'').' '.($a['last_name']??'')))?> · <?=e($a['code'])?> · <?=e($a['email'])?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
        <div class="full sess-actions"><button class="sess-btn" type="submit"><i class="fas fa-user-plus"></i> Invite Candidate</button></div>
      </form>

      <?php if (!$candidates): ?>
        <div class="sess-empty">No candidates invited yet.</div>
      <?php else: foreach ($candidates as $c): ?>
        <div class="sess-row">
          <div class="sess-row__main">
            <strong><?=e(trim(($c['first_name']??'').' '.($c['last_name']??'')) ?: 'Participant #'.(int)$c['participant_id'])?></strong>
            <span><?=e($c['email'] ?? '')?></span>
          </div>
          <span class="sess-badge sess-badge--<?=e($c['attendance_status'])?>"><?=e(ucfirst($c['attendance_status']))?></span>
          <form method="post" style="display:flex;gap:6px;align-items:center">
            <input type="hidden" name="action" value="update_candidate">
            <input type="hidden" name="candidate_id" value="<?=(int)$c['id']?>">
            <select name="attendance_status" onchange="this.form.submit()" style="padding:6px 8px;border-radius:8px;border:1px solid rgba(127,127,127,.2);background:transparent;color:inherit;font-size:12px">
              <?php foreach (['invited','confirmed','declined','attended','absent','withdrawn'] as $s): ?>
                <option value="<?=e($s)?>" <?=$c['attendance_status']===$s?'selected':''?>><?=e(ucfirst($s))?></option>
              <?php endforeach; ?>
            </select>
          </form>
          <form method="post" class="sess-inline-form" onsubmit="return confirm('Remove this candidate?')">
            <input type="hidden" name="action" value="remove_candidate">
            <input type="hidden" name="candidate_id" value="<?=(int)$c['id']?>">
            <button type="submit" title="Remove"><i class="fas fa-trash"></i></button>
          </form>
        </div>
      <?php endforeach; endif; ?>
    </section>
  <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/_layout_end.php'; ?>