<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('assessor');

$user = current_user();
$flashes = render_flashes();
$currentPage = 'integrity_report';
$pageTitle = 'Report an irregularity';
require_once __DIR__.'/_helpers.php';
require_once __DIR__ . '/../includes/integrity_helpers.php';

$assessorId = (int)($user['id'] ?? $user['user_id'] ?? 0);
if ($assessorId <= 0) { http_response_code(403); exit('Invalid Assessor account.'); }

$conn = Database::getConnection();
integrity_ensure_schema($conn);

$categories = integrity_categories();
$severities = integrity_severities();
$evTypes    = integrity_evidence_types();

$prefillAttempt = (int)($_GET['attempt_id'] ?? 0);

$form = [
    'attempt_id'  => $prefillAttempt,
    'category'    => '',
    'severity'    => 'medium',
    'title'       => '',
    'description' => '',
    'observed_at' => date('Y-m-d\TH:i'),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!integrity_verify_csrf()) {
        integrity_flash('error', 'Security token expired. Please try again.');
        header('Location: ' . url('assessor/integrity_report.php')); exit;
    }
    $form['attempt_id']  = (int)($_POST['attempt_id'] ?? 0);
    $form['category']    = trim((string)($_POST['category'] ?? ''));
    $form['severity']    = trim((string)($_POST['severity'] ?? 'medium'));
    $form['title']       = trim((string)($_POST['title'] ?? ''));
    $form['description'] = trim((string)($_POST['description'] ?? ''));
    $form['observed_at'] = trim((string)($_POST['observed_at'] ?? ''));

    $errors = [];
    if ($form['attempt_id'] <= 0)                  $errors[] = 'Select the assessment attempt the irregularity relates to.';
    if (!isset($categories[$form['category']]))    $errors[] = 'Choose a valid irregularity category.';
    if (!isset($severities[$form['severity']]))    $form['severity'] = 'medium';
    if ($form['title'] === '' || mb_strlen($form['title']) > 255) $errors[] = 'Provide a short title (max 255 characters).';
    if (mb_strlen($form['description']) < 20)      $errors[] = 'Describe the irregularity in at least 20 characters.';

    $attemptOk = false;
    if ($form['attempt_id'] > 0) {
        if ($chk = $conn->prepare("SELECT assessor_id FROM assessment_attempts WHERE id = ? LIMIT 1")) {
            $chk->bind_param('i', $form['attempt_id']);
            $chk->execute();
            $row = $chk->get_result()->fetch_assoc();
            $chk->close();
            $attemptOk = $row && (int)$row['assessor_id'] === $assessorId;
        }
        if (!$attemptOk) $errors[] = 'That assessment attempt is not assigned to you.';
    }

    if ($errors) {
        foreach ($errors as $er) integrity_flash('error', $er);
    } else {
        $observedAt = $form['observed_at'] !== '' ? date('Y-m-d H:i:s', strtotime($form['observed_at'])) : null;
        $ins = $conn->prepare(
            "INSERT INTO assessment_irregularities
                (attempt_id, assessor_id, reported_by, category, severity, title, description, observed_at, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'reported')"
        );
        if ($ins) {
            $ins->bind_param('iiisssss',
                $form['attempt_id'], $assessorId, $assessorId,
                $form['category'], $form['severity'], $form['title'], $form['description'], $observedAt);
            if ($ins->execute()) {
                $newId = (int)$conn->insert_id;
                integrity_log_action($conn, $newId, $assessorId, 'note', 'Irregularity reported.', null, 'reported');

                if (!empty($_FILES['evidence_file']['name'])) {
                    $stored = integrity_store_upload($_FILES['evidence_file'], $newId);
                    if ($stored) {
                        $et = trim((string)($_POST['evidence_type'] ?? 'document'));
                        if (!isset($evTypes[$et])) $et = 'document';
                        if ($ev = $conn->prepare(
                            "INSERT INTO assessment_irregularity_evidence
                                (irregularity_id, uploaded_by, evidence_type, file_path, file_name, mime_type, file_size, description)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
                        )) {
                            $evDesc = trim((string)($_POST['evidence_description'] ?? 'Initial evidence'));
                            $ev->bind_param('iissssis',
                                $newId, $assessorId, $et, $stored['file_path'], $stored['file_name'],
                                $stored['mime_type'], $stored['file_size'], $evDesc);
                            $ev->execute();
                            $ev->close();
                            integrity_log_action($conn, $newId, $assessorId, 'evidence_added', 'Initial evidence uploaded: ' . $stored['file_name']);
                        }
                    }
                }
                integrity_flash('success', 'Irregularity report created.');
                header('Location: ' . url('assessor/integrity_review.php?id=' . $newId)); exit;
            } else {
                integrity_flash('error', 'Could not save the irregularity. Please try again.');
            }
            $ins->close();
        } else {
            integrity_flash('error', 'Database error.');
        }
    }
}

$attempts = [];
if ($as = $conn->prepare(
    "SELECT aa.id, aa.attempt_number, aa.status, u.first_name, u.last_name, ao.code, ao.title
       FROM assessment_attempts aa
       JOIN users u ON u.id = aa.participant_id
       JOIN assessment_outcomes ao ON ao.id = aa.outcome_id
      WHERE aa.assessor_id = ?
      ORDER BY aa.id DESC LIMIT 300"
)) {
    $as->bind_param('i', $assessorId);
    $as->execute();
    $res = $as->get_result();
    while ($r = $res->fetch_assoc()) $attempts[] = $r;
    $as->close();
}

require __DIR__ . '/_layout_start.php';
echo integrity_styles();
?>
<section class="as-hero">
  <div class="as-hero__content">
    <span class="as-hero__eyebrow"><i class="fas fa-shield-halved"></i> Assessment Integrity</span>
    <h2>Report an irregularity</h2>
    <p>Document what you observed, link it to the candidate's attempt and attach any supporting evidence. The report can be investigated further and escalated for review.</p>
    <div class="as-hero__actions">
      <a class="as-btn as-btn--glass" href="<?=url('assessor/integrity.php')?>"><i class="fas fa-arrow-left"></i> Back to register</a>
    </div>
  </div>
</section>

<?php foreach ($flashes as $f): ?>
  <div class="ir-flash ir-flash--<?=e($f['type'] ?? 'success')?>"><?=e($f['message'] ?? '')?></div>
<?php endforeach; ?>

<section class="as-card" style="margin-top:18px">
  <div class="as-card__header"><div><h3>Irregularity details</h3><p>All fields marked * are required.</p></div></div>

  <?php if (!$attempts): ?>
    <div class="as-empty">
      <div class="as-empty__icon"><i class="fas fa-clipboard-check"></i></div>
      <strong>No assigned attempts</strong>
      <span>You don't currently have assessment attempts assigned, so there is nothing to report against yet.</span>
    </div>
  <?php else: ?>
    <form method="post" enctype="multipart/form-data" class="ir-form">
      <?=integrity_csrf_field()?>

      <div class="ir-field">
        <label for="attempt_id">Assessment attempt *</label>
        <select name="attempt_id" id="attempt_id" required>
          <option value="">— Select an attempt —</option>
          <?php foreach ($attempts as $a):
              $nm = trim(($a['first_name'] ?? '').' '.($a['last_name'] ?? '')) ?: 'Participant';
          ?>
            <option value="<?=(int)$a['id']?>" <?=$form['attempt_id']===(int)$a['id']?'selected':''?>>
              #<?=(int)$a['id']?> · <?=e($nm)?> · <?=e($a['code'])?> · Attempt <?=(int)$a['attempt_number']?> · <?=e($a['status'])?>
            </option>
          <?php endforeach; ?>
        </select>
        <p class="ir-help">The candidate and outcome will be linked automatically.</p>
      </div>

      <div class="ir-detail-grid">
        <div class="ir-field">
          <label for="category">Category *</label>
          <select name="category" id="category" required>
            <option value="">— Select category —</option>
            <?php foreach ($categories as $k => $v): ?>
              <option value="<?=e($k)?>" <?=$form['category']===$k?'selected':''?>><?=e($v)?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="ir-field">
          <label for="severity">Severity *</label>
          <select name="severity" id="severity" required>
            <?php foreach ($severities as $k => $v): ?>
              <option value="<?=e($k)?>" <?=$form['severity']===$k?'selected':''?>><?=e($v)?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="ir-field">
        <label for="title">Short title *</label>
        <input type="text" name="title" id="title" maxlength="255" required
               value="<?=e($form['title'])?>" placeholder="e.g. Candidate accessed notes during timed section">
      </div>

      <div class="ir-field">
        <label for="observed_at">Observed at</label>
        <input type="datetime-local" name="observed_at" id="observed_at" value="<?=e($form['observed_at'])?>">
      </div>

      <div class="ir-field">
        <label for="description">Description *</label>
        <textarea name="description" id="description" required minlength="20"
                  placeholder="Describe what you observed, when, where and any contextual factors (at least 20 characters)."><?=e($form['description'])?></textarea>
      </div>

      <hr style="border:0;border-top:1px solid rgba(127,127,127,.15);margin:6px 0">
      <h4 style="margin:0;font-size:14px">Initial evidence (optional)</h4>
      <p class="ir-help">Attach a screenshot, log, document or video supporting the report (max 10 MB).</p>

      <div class="ir-detail-grid">
        <div class="ir-field">
          <label for="evidence_type">Evidence type</label>
          <select name="evidence_type" id="evidence_type">
            <?php foreach ($evTypes as $k => $v): ?>
              <option value="<?=e($k)?>"><?=e($v)?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="ir-field">
          <label for="evidence_file">File</label>
          <input type="file" name="evidence_file" id="evidence_file">
        </div>
      </div>
      <div class="ir-field">
        <label for="evidence_description">Evidence description</label>
        <input type="text" name="evidence_description" id="evidence_description" placeholder="Optional caption">
      </div>

      <div class="ir-form__actions">
        <button type="submit" class="ir-btn ir-btn--primary"><i class="fas fa-paper-plane"></i> Submit report</button>
        <a class="ir-btn ir-btn--ghost" href="<?=url('assessor/integrity.php')?>">Cancel</a>
      </div>
    </form>
  <?php endif; ?>
</section>

<?php require __DIR__ . '/_layout_end.php'; ?>