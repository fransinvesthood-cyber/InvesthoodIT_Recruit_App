<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('assessor');

$user = current_user();
$flashes = render_flashes();
$currentPage = 'integrity_review';
$pageTitle = 'Investigate irregularity';
require_once __DIR__.'/_helpers.php';
require_once __DIR__ . '/../includes/integrity_helpers.php';

$assessorId = (int)($user['id'] ?? $user['user_id'] ?? 0);
if ($assessorId <= 0) { http_response_code(403); exit('Invalid Assessor account.'); }

$conn = Database::getConnection();
integrity_ensure_schema($conn);

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
if ($id <= 0) { http_response_code(404); exit('Irregularity not found.'); }

$irr = integrity_fetch($conn, $id);
if (!$irr) { http_response_code(404); exit('Irregularity not found.'); }

$isOwner = ((int)$irr['assessor_id'] === $assessorId) || ((int)$irr['reported_by'] === $assessorId);
if (!$isOwner) { http_response_code(403); exit('You do not have access to this irregularity.'); }

$statuses = integrity_statuses();
$outcomes = integrity_outcomes();
$evTypes  = integrity_evidence_types();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!integrity_verify_csrf()) {
        integrity_flash('error', 'Security token expired. Please try again.');
        header('Location: ' . url('assessor/integrity_review.php?id=' . $id)); exit;
    }
    $action = trim((string)($_POST['action'] ?? ''));
    $note   = trim((string)($_POST['note'] ?? ''));
    $ok     = false;

    if ($action === 'add_note' && $note !== '') {
        integrity_log_action($conn, $id, $assessorId, 'note', $note);
        $ok = true;
    }

    elseif ($action === 'add_evidence') {
        if (!empty($_FILES['evidence_file']['name'])) {
            $stored = integrity_store_upload($_FILES['evidence_file'], $id);
            if ($stored) {
                $et = trim((string)($_POST['evidence_type'] ?? 'document'));
                if (!isset($evTypes[$et])) $et = 'document';
                if ($ev = $conn->prepare(
                    "INSERT INTO assessment_irregularity_evidence
                        (irregularity_id, uploaded_by, evidence_type, file_path, file_name, mime_type, file_size, description)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
                )) {
                    $desc = trim((string)($_POST['evidence_description'] ?? ''));
                    $ev->bind_param('iissssis',
                        $id, $assessorId, $et, $stored['file_path'], $stored['file_name'],
                        $stored['mime_type'], $stored['file_size'], $desc);
                    $ev->execute(); $ev->close();
                    integrity_log_action($conn, $id, $assessorId, 'evidence_added', 'Evidence uploaded: ' . $stored['file_name']);
                    $ok = true;
                }
            } else {
                integrity_flash('error', 'File could not be stored (check size / type).');
            }
        } else {
            integrity_flash('error', 'Please choose a file to upload.');
        }
    }

    elseif ($action === 'update_status') {
        $newStatus = trim((string)($_POST['status'] ?? ''));
        $newOutcome = trim((string)($_POST['outcome'] ?? ''));
        if (isset($statuses[$newStatus])) {
            $from = (string)$irr['status'];
            $sets = ['status = ?']; $types = 's'; $params = [$newStatus];
            if ($newStatus === 'closed') { $sets[] = 'closed_at = NOW()'; }
            if ($newOutcome !== '' && isset($outcomes[$newOutcome])) {
                $sets[] = 'outcome = ?'; $types .= 's'; $params[] = $newOutcome;
            }
            $types .= 'i'; $params[] = $id;
            if ($st = $conn->prepare("UPDATE assessment_irregularities SET " . implode(', ', $sets) . " WHERE id = ?")) {
                $st->bind_param($types, ...$params);
                $st->execute(); $st->close();
                integrity_log_action($conn, $id, $assessorId, 'status_change',
                    $note !== '' ? $note : null, $from, $newStatus,
                    ['outcome' => $newOutcome ?: null]);
                $ok = true;
            }
        } else {
            integrity_flash('error', 'Invalid status.');
        }
    }

    elseif ($action === 'escalate') {
        $to = trim((string)($_POST['escalate_to'] ?? ''));
        if ($to === '') {
            integrity_flash('error', 'Please specify who the case is being escalated to.');
        } else {
            $from = (string)$irr['status'];
            $st = $conn->prepare(
                "UPDATE assessment_irregularities
                    SET status='escalated', escalate_to=?, escalated_at=NOW()
                  WHERE id=?"
            );
            if ($st) {
                $st->bind_param('si', $to, $id);
                $st->execute(); $st->close();
                integrity_log_action($conn, $id, $assessorId, 'escalation',
                    $note !== '' ? $note : null, $from, 'escalated',
                    ['escalate_to' => $to]);
                $ok = true;
            }
        }
    }

    if ($ok) {
        integrity_flash('success', 'Investigation updated.');
    }
    header('Location: ' . url('assessor/integrity_review.php?id=' . $id)); exit;
}

$irr = integrity_fetch($conn, $id);

$evidence = [];
if ($ev = $conn->prepare(
    "SELECT e.*, u.first_name, u.last_name
       FROM assessment_irregularity_evidence e
       LEFT JOIN users u ON u.id = e.uploaded_by
      WHERE e.irregularity_id = ?
      ORDER BY e.created_at DESC, e.id DESC"
)) {
    $ev->bind_param('i', $id);
    $ev->execute();
    $res = $ev->get_result();
    while ($r = $res->fetch_assoc()) $evidence[] = $r;
    $ev->close();
}
$timeline = [];
if ($tl = $conn->prepare(
    "SELECT a.*, u.first_name, u.last_name
       FROM assessment_irregularity_actions a
       LEFT JOIN users u ON u.id = a.actor_id
      WHERE a.irregularity_id = ?
      ORDER BY a.created_at ASC, a.id ASC"
)) {
    $tl->bind_param('i', $id);
    $tl->execute();
    $res = $tl->get_result();
    while ($r = $res->fetch_assoc()) $timeline[] = $r;
    $tl->close();
}

$candidateName = trim(($irr['first_name'] ?? '').' '.($irr['last_name'] ?? '')) ?: 'Participant';
$isClosed = in_array($irr['status'], ['closed','substantiated','unsubstantiated'], true);

require __DIR__ . '/_layout_start.php';
echo integrity_styles();
?>
<section class="as-hero">
  <div class="as-hero__content">
    <span class="as-hero__eyebrow"><i class="fas fa-shield-halved"></i> Integrity Investigation</span>
    <h2><?=e($irr['title'])?></h2>
    <p>
      <span class="ir-badge <?=e(integrity_status_class($irr['status']))?>"><?=e(integrity_status_label($irr['status']))?></span>
      <span class="ir-badge <?=e(integrity_severity_class($irr['severity']))?>"><?=e(integrity_severity_label($irr['severity']))?></span>
      <span class="ir-badge"><?=e(integrity_category_label($irr['category']))?></span>
    </p>
    <div class="as-hero__actions">
      <a class="as-btn as-btn--glass" href="<?=url('assessor/integrity.php')?>"><i class="fas fa-arrow-left"></i> Back to register</a>
      <a class="as-btn as-btn--light" href="<?=url('assessor/review_assessment.php?id='.(int)$irr['attempt_id'])?>"><i class="fas fa-clipboard-check"></i> Open linked assessment</a>
    </div>
  </div>
</section>

<?php foreach ($flashes as $f): ?>
  <div class="ir-flash ir-flash--<?=e($f['type'] ?? 'success')?>"><?=e($f['message'] ?? '')?></div>
<?php endforeach; ?>

<div class="ir-panel">
  <div>
    <section class="as-card">
      <div class="as-card__header"><div><h3>Case details</h3><p>Reference: IR-<?=str_pad((string)$irr['id'], 5, '0', STR_PAD_LEFT)?></p></div></div>
      <div class="ir-detail-grid">
        <div class="ir-detail"><span>Candidate</span><strong><?=e($candidateName)?></strong></div>
        <div class="ir-detail"><span>Email</span><strong><?=e($irr['email'] ?? '—')?></strong></div>
        <div class="ir-detail"><span>Outcome</span><strong><?=e($irr['outcome_code'])?> · <?=e($irr['outcome_title'])?></strong></div>
        <div class="ir-detail"><span>Attempt</span><strong>#<?=(int)$irr['attempt_number']?> · <?=e($irr['attempt_status'])?></strong></div>
        <div class="ir-detail"><span>Observed</span><strong><?=!empty($irr['observed_at']) ? e(date('d M Y H:i', strtotime((string)$irr['observed_at']))) : '—'?></strong></div>
        <div class="ir-detail"><span>Reported</span><strong><?=e(date('d M Y H:i', strtotime((string)$irr['created_at'])))?></strong></div>
        <?php if (!empty($irr['escalate_to'])): ?>
          <div class="ir-detail"><span>Escalated to</span><strong><?=e($irr['escalate_to'])?></strong></div>
        <?php endif; ?>
        <?php if (!empty($irr['outcome'])): ?>
          <div class="ir-detail"><span>Outcome decision</span><strong><?=e(integrity_outcomes()[$irr['outcome']] ?? $irr['outcome'])?></strong></div>
        <?php endif; ?>
      </div>
      <h4 style="margin:18px 0 6px">Description</h4>
      <p style="white-space:pre-wrap;margin:0;font-size:13px;line-height:1.6"><?=e($irr['description'])?></p>
    </section>

    <section class="as-card" style="margin-top:18px">
      <div class="as-card__header"><div><h3>Supporting evidence</h3><p>Files captured against this case.</p></div></div>
      <?php if (!$evidence): ?>
        <div class="as-empty" style="min-height:160px">
          <div class="as-empty__icon"><i class="fas fa-paperclip"></i></div>
          <strong>No evidence attached yet</strong>
          <span>Use the form on the right to attach supporting files.</span>
        </div>
      <?php else: ?>
        <div class="ir-evidence">
          <?php foreach ($evidence as $e): ?>
            <div class="ir-evidence__item">
              <div class="ir-evidence__icon"><i class="fas fa-file-lines"></i></div>
              <div class="ir-evidence__body">
                <strong><?=e($e['file_name'] ?? 'Untitled')?></strong>
                <span>
                  <?=e(ucfirst($e['evidence_type']))?>
                  · <?=number_format(((int)$e['file_size'])/1024, 1)?> KB
                  · <?=e(date('d M Y H:i', strtotime((string)$e['created_at'])))?>
                  <?php $up = trim(($e['first_name'] ?? '').' '.($e['last_name'] ?? '')); if ($up !== ''): ?> · by <?=e($up)?><?php endif; ?>
                </span>
                <?php if (!empty($e['description'])): ?>
                  <span style="opacity:.85"><?=e($e['description'])?></span>
                <?php endif; ?>
              </div>
              <?php if (!empty($e['file_path'])): ?>
                <div class="ir-evidence__actions">
                  <a href="<?=url('assessor/integrity_download.php?eid='.(int)$e['id'])?>"><i class="fas fa-download"></i> Download</a>
                </div>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php if (!$isClosed): ?>
        <h4 style="margin:18px 0 6px">Attach new evidence</h4>
        <form method="post" enctype="multipart/form-data" class="ir-form">
          <?=integrity_csrf_field()?>
          <input type="hidden" name="action" value="add_evidence">
          <div class="ir-detail-grid">
            <div class="ir-field">
              <label>Evidence type</label>
              <select name="evidence_type">
                <?php foreach ($evTypes as $k => $v): ?>
                  <option value="<?=e($k)?>"><?=e($v)?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="ir-field">
              <label>File</label>
              <input type="file" name="evidence_file" required>
            </div>
          </div>
          <div class="ir-field">
            <label>Description</label>
            <input type="text" name="evidence_description" placeholder="Optional caption">
          </div>
          <div class="ir-form__actions">
            <button type="submit" class="ir-btn ir-btn--primary"><i class="fas fa-paperclip"></i> Upload evidence</button>
          </div>
        </form>
      <?php endif; ?>
    </section>

    <section class="as-card" style="margin-top:18px">
      <div class="as-card__header"><div><h3>Investigation timeline</h3><p>Every action is retained for audit.</p></div></div>
      <?php if (!$timeline): ?>
        <p class="ir-help">No activity recorded yet.</p>
      <?php else: ?>
        <div class="ir-timeline">
          <?php foreach ($timeline as $t):
              $actor = trim(($t['first_name'] ?? '').' '.($t['last_name'] ?? '')) ?: 'System';
          ?>
            <div class="ir-timeline__item">
              <span class="ir-timeline__dot"></span>
              <div class="ir-timeline__head">
                <strong><?=e(ucwords(str_replace('_',' ', (string)$t['action_type'])))?></strong>
                <?php if (!empty($t['from_status']) || !empty($t['to_status'])): ?>
                  <span class="ir-badge"><?=e(integrity_status_label($t['from_status'] ?: '—'))?> → <?=e(integrity_status_label($t['to_status'] ?: '—'))?></span>
                <?php endif; ?>
              </div>
              <div class="ir-timeline__meta"><?=e($actor)?> · <?=e(date('d M Y H:i', strtotime((string)$t['created_at'])))?></div>
              <?php if (!empty($t['note'])): ?>
                <div class="ir-timeline__body"><p><?=e($t['note'])?></p></div>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  </div>

  <div>
    <?php if ($isClosed): ?>
      <section class="as-card">
        <div class="as-card__header"><div><h3>Case closed</h3><p>This irregularity has been resolved and is retained for audit.</p></div></div>
        <p class="ir-help">Re-open the case by updating its status back to “Under investigation”.</p>
      </section>
    <?php endif; ?>

    <section class="as-card">
      <div class="as-card__header"><div><h3>Update case status</h3><p>Move the investigation forward and record the outcome.</p></div></div>
      <form method="post" class="ir-form">
        <?=integrity_csrf_field()?>
        <input type="hidden" name="action" value="update_status">
        <div class="ir-field">
          <label>Status</label>
          <select name="status" required>
            <?php foreach ($statuses as $k => $v): ?>
              <option value="<?=e($k)?>" <?=$irr['status']===$k?'selected':''?>><?=e($v)?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="ir-field">
          <label>Outcome decision</label>
          <select name="outcome">
            <option value="">— None —</option>
            <?php foreach ($outcomes as $k => $v): ?>
              <option value="<?=e($k)?>" <?=($irr['outcome'] ?? '')===$k?'selected':''?>><?=e($v)?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="ir-field">
          <label>Investigator note</label>
          <textarea name="note" placeholder="Summarise the rationale for the change (optional)."></textarea>
        </div>
        <div class="ir-form__actions">
          <button type="submit" class="ir-btn ir-btn--primary"><i class="fas fa-arrow-right"></i> Save update</button>
        </div>
      </form>
    </section>

    <section class="as-card" style="margin-top:18px">
      <div class="as-card__header"><div><h3>Escalate for review</h3><p>Route a suspected misconduct to an independent reviewer or committee.</p></div></div>
      <form method="post" class="ir-form">
        <?=integrity_csrf_field()?>
        <input type="hidden" name="action" value="escalate">
        <div class="ir-field">
          <label>Escalate to *</label>
          <input type="text" name="escalate_to" required
                 value="<?=e($irr['escalate_to'] ?? '')?>"
                 placeholder="e.g. Assessment Integrity Committee / Head of Quality">
        </div>
        <div class="ir-field">
          <label>Note</label>
          <textarea name="note" placeholder="Context for the reviewer."></textarea>
        </div>
        <div class="ir-form__actions">
          <button type="submit" class="ir-btn ir-btn--danger"><i class="fas fa-arrow-up-right-from-square"></i> Escalate</button>
        </div>
        <p class="ir-help">Once escalated, the case will appear in the reviewer's queue and will be flagged as awaiting decision.</p>
      </form>
    </section>

    <section class="as-card" style="margin-top:18px">
      <div class="as-card__header"><div><h3>Add a note</h3><p>Append a note to the audit trail without changing status.</p></div></div>
      <form method="post" class="ir-form">
        <?=integrity_csrf_field()?>
        <input type="hidden" name="action" value="add_note">
        <div class="ir-field">
          <label>Note *</label>
          <textarea name="note" required placeholder="e.g. Called candidate for clarification."></textarea>
        </div>
        <div class="ir-form__actions">
          <button type="submit" class="ir-btn ir-btn--ghost"><i class="fas fa-pen"></i> Add note</button>
        </div>
      </form>
    </section>
  </div>
</div>

<?php require __DIR__ . '/_layout_end.php'; ?>