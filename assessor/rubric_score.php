<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('assessor');
$user        = current_user();
$flashes     = render_flashes();
$currentPage = 'rubric_score';
$pageTitle   = 'Rubric Scoring';
require_once __DIR__ . '/_helpers.php';
require_once __DIR__ . '/rubric_helpers.php';

$conn       = Database::getConnection();
$assessorId = (int)($user['id'] ?? $user['user_id'] ?? 0);
if ($assessorId <= 0) { http_response_code(403); exit('Invalid Assessor account.'); }

$ready     = as_has_table($conn, 'assessment_rubrics')
          && as_has_table($conn, 'rubric_criteria')
          && as_has_table($conn, 'rubric_scores')
          && as_has_table($conn, 'rubric_results');

$attemptId = (int)($_GET['attempt_id'] ?? $_POST['attempt_id'] ?? 0);
$rubricId  = (int)($_GET['rubric_id']  ?? $_POST['rubric_id']  ?? 0);

/* ------------------------- POST: save scores --------------------------- */
if ($ready && $_SERVER['REQUEST_METHOD'] === 'POST' && rubric_csrf_ok()
    && ($_POST['action'] ?? '') === 'save_scores' && $attemptId > 0 && $rubricId > 0) {

    // Authorization: attempt must belong to this assessor
    $st = $conn->prepare("SELECT id, assessor_id FROM assessment_attempts WHERE id=? LIMIT 1");
    $st->bind_param('i', $attemptId);
    $st->execute();
    $attempt = $st->get_result()->fetch_assoc() ?: null;
    $st->close();

    if (!$attempt || (int)$attempt['assessor_id'] !== $assessorId) {
        rubric_flash('error', 'You are not authorised to score this attempt.');
    } else {
        $criteria = rubric_load_criteria($conn, $rubricId);
        $inputs   = $_POST['score']    ?? [];
        $levels   = $_POST['level']    ?? [];
        $feedback = $_POST['feedback'] ?? [];

        // Upsert per-criterion score
        foreach ($criteria as $c) {
            $cid       = (int)$c['id'];
            $levelId   = isset($levels[$cid])   && $levels[$cid]   !== '' ? (int)$levels[$cid]   : null;
            $rawScore  = isset($inputs[$cid])   ? (float)$inputs[$cid]   : 0.0;
            $cmax      = (float)$c['max_points'];
            $score     = null;

            if ($levelId !== null) {
                // Verify level belongs to this criterion, use its score
                $lv = $conn->prepare("SELECT score FROM rubric_levels WHERE id=? AND criterion_id=? LIMIT 1");
                $lv->bind_param('ii', $levelId, $cid);
                $lv->execute();
                if ($lrow = $lv->get_result()->fetch_assoc()) {
                    $score = (float)$lrow['score'];
                }
                $lv->close();
            }
            if ($score === null) $score = $rawScore;
            $score = max(0.0, min($cmax, $score));
            $fb    = trim((string)($feedback[$cid] ?? ''));

            // Upsert
            $st = $conn->prepare("INSERT INTO rubric_scores
                (attempt_id, rubric_id, criterion_id, level_id, score, feedback, scored_by)
                VALUES (?,?,?,?,?,?,?)
                ON DUPLICATE KEY UPDATE
                    level_id = VALUES(level_id),
                    score    = VALUES(score),
                    feedback = VALUES(feedback),
                    scored_by = VALUES(scored_by)");
            $st->bind_param('iiiidsi', $attemptId, $rubricId, $cid, $levelId, $score, $fb, $assessorId);
            $st->execute();
            $st->close();
        }

        // Reload and compute result
        $scoreMap = [];
        $st = $conn->prepare("SELECT criterion_id, score, level_id FROM rubric_scores WHERE attempt_id=? AND rubric_id=?");
        $st->bind_param('ii', $attemptId, $rubricId);
        $st->execute();
        $res = $st->get_result();
        while ($row = $res->fetch_assoc()) {
            $scoreMap[(int)$row['criterion_id']] = ['score' => (float)$row['score'], 'level_id' => $row['level_id']];
        }
        $st->close();

        // Fetch pass threshold / method
        $rb = $conn->prepare("SELECT scoring_method, passing_score FROM assessment_rubrics WHERE id=? LIMIT 1");
        $rb->bind_param('i', $rubricId);
        $rb->execute();
        $rubricRow = $rb->get_result()->fetch_assoc() ?: ['scoring_method' => 'weighted_sum', 'passing_score' => 50];
        $rb->close();

        $computed = rubric_compute_result(
            $criteria,
            $scoreMap,
            (string)$rubricRow['scoring_method'],
            (float)$rubricRow['passing_score']
        );

        // Upsert result
        $st = $conn->prepare("INSERT INTO rubric_results
            (attempt_id, rubric_id, total_score, max_score, percentage, outcome, computed_by)
            VALUES (?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE
                total_score = VALUES(total_score),
                max_score   = VALUES(max_score),
                percentage  = VALUES(percentage),
                outcome     = VALUES(outcome),
                computed_by = VALUES(computed_by)");
        $st->bind_param('iiddssi',
            $attemptId, $rubricId, $computed['total'], $computed['max'],
            $computed['percentage'], $computed['outcome'], $assessorId);
        $st->execute();
        $st->close();

        rubric_flash('success', 'Scores saved. Computed result: '
            . number_format($computed['percentage'], 2) . '% — '
            . str_replace('_', ' ', ucfirst($computed['outcome'])));
    }
    rubric_redirect('assessor/rubric_score.php?attempt_id=' . $attemptId . '&rubric_id=' . $rubricId);
}

/* --------------------------- Load context ------------------------------ */
$rubric = null; $criteria = []; $existingScores = []; $existingResult = null; $attempt = null; $participantName = '';

if ($ready && $rubricId > 0) {
    $st = $conn->prepare("SELECT * FROM assessment_rubrics WHERE id=? LIMIT 1");
    $st->bind_param('i', $rubricId);
    $st->execute();
    $rubric = $st->get_result()->fetch_assoc() ?: null;
    $st->close();
    if ($rubric) $criteria = rubric_load_criteria($conn, $rubricId);
}

if ($ready && $attemptId > 0 && $rubric) {
    $st = $conn->prepare("SELECT aa.id, aa.attempt_number, aa.status, aa.assessor_id,
                                 aa.outcome_id, aa.participant_id,
                                 u.first_name, u.last_name, u.email,
                                 ao.code outcome_code, ao.title outcome_title
                          FROM assessment_attempts aa
                          JOIN users u ON u.id = aa.participant_id
                          LEFT JOIN assessment_outcomes ao ON ao.id = aa.outcome_id
                          WHERE aa.id = ? LIMIT 1");
    $st->bind_param('i', $attemptId);
    $st->execute();
    $attempt = $st->get_result()->fetch_assoc() ?: null;
    $st->close();
    if ($attempt) {
        $participantName = trim((string)$attempt['first_name'] . ' ' . (string)$attempt['last_name']);
        if ($participantName === '') $participantName = 'Participant';

        $st = $conn->prepare("SELECT criterion_id, score, level_id, feedback FROM rubric_scores WHERE attempt_id=? AND rubric_id=?");
        $st->bind_param('ii', $attemptId, $rubricId);
        $st->execute();
        $res = $st->get_result();
        while ($row = $res->fetch_assoc()) $existingScores[(int)$row['criterion_id']] = $row;
        $st->close();

        if (as_has_table($conn, 'rubric_results')) {
            $st = $conn->prepare("SELECT * FROM rubric_results WHERE attempt_id=? AND rubric_id=? LIMIT 1");
            $st->bind_param('ii', $attemptId, $rubricId);
            $st->execute();
            $existingResult = $st->get_result()->fetch_assoc() ?: null;
            $st->close();
        }
    }
}

/* --------------------------- Pickers ----------------------------------- */
$rubrics = $attempts = [];
if ($ready && !$rubric) {
    if ($res = $conn->query("SELECT id, code, title, scoring_method, passing_score
                             FROM assessment_rubrics WHERE status='active'
                             ORDER BY title ASC")) {
        while ($r = $res->fetch_assoc()) $rubrics[] = $r;
    }
}

if ($ready && $rubric && !$attempt) {
    $st = $conn->prepare("SELECT aa.id, aa.attempt_number, aa.status, aa.submitted_at,
                                 u.first_name, u.last_name,
                                 ao.code outcome_code
                          FROM assessment_attempts aa
                          JOIN users u ON u.id = aa.participant_id
                          LEFT JOIN assessment_outcomes ao ON ao.id = aa.outcome_id
                          WHERE aa.assessor_id = ?
                            AND aa.status IN ('submitted','in_review','awaiting_moderation','competent','not_yet_competent')
                          ORDER BY aa.status='submitted' DESC, aa.id DESC
                          LIMIT 100");
    $st->bind_param('i', $assessorId);
    $st->execute();
    $res = $st->get_result();
    while ($row = $res->fetch_assoc()) $attempts[] = $row;
    $st->close();
}

require __DIR__ . '/_layout_start.php';
?>
<style>
.rs-wrap{max-width:1100px;margin:0 auto}
.rs-block{background:rgba(127,127,127,.02);border:1px solid rgba(127,127,127,.14);border-radius:18px;padding:20px;margin-bottom:18px}
.rs-block h3{margin:0 0 6px;font-size:16px}
.rs-block .hint{margin:0 0 16px;font-size:13px;opacity:.68}
.rs-list{display:grid;gap:10px}
.rs-pick{display:flex;justify-content:space-between;gap:12px;align-items:center;padding:14px 16px;
         border-radius:12px;background:rgba(127,127,127,.05);text-decoration:none;color:inherit}
.rs-pick:hover{background:rgba(26,86,219,.08)}
.rs-pick strong{display:block;font-size:14px}
.rs-pick span{font-size:12px;opacity:.65}
.rs-btn{display:inline-flex;align-items:center;gap:6px;padding:9px 14px;border-radius:9px;
        border:1px solid rgba(127,127,127,.18);background:rgba(127,127,127,.06);
        font-size:13px;font-weight:700;color:inherit;cursor:pointer;text-decoration:none}
.rs-btn:hover{background:rgba(26,86,219,.08);border-color:rgba(26,86,219,.35)}
.rs-btn--primary{background:#1a56db;border-color:#1a56db;color:#fff}
.rs-btn--primary:hover{background:#1d4ed8}
.rs-crit{border:1px solid rgba(127,127,127,.16);border-radius:14px;padding:16px;margin-bottom:12px}
.rs-crit__head{display:flex;justify-content:space-between;gap:10px;align-items:flex-start;margin-bottom:10px}
.rs-crit__title{font-size:14px;font-weight:800}
.rs-crit__meta{font-size:12px;opacity:.65;margin-top:3px}
.rs-levels{display:grid;gap:8px;margin:10px 0}
.rs-level{display:flex;gap:10px;align-items:flex-start;padding:10px 12px;border-radius:10px;
          background:rgba(127,127,127,.04);cursor:pointer;border:1px solid transparent}
.rs-level:hover{background:rgba(26,86,219,.06)}
.rs-level input[type=radio]{margin-top:3px}
.rs-level__body{flex:1}
.rs-level__body strong{display:block;font-size:13px}
.rs-level__body small{display:block;font-size:12px;opacity:.65;margin-top:2px}
.rs-score{margin-top:8px;display:flex;gap:10px;align-items:center;flex-wrap:wrap;font-size:12px}
.rs-score input{padding:8px 10px;border-radius:8px;border:1px solid rgba(127,127,127,.25);
                background:transparent;color:inherit;font:inherit;font-size:13px}
.rs-score input[type=number]{width:100px}
.rs-feedback{width:100%;padding:8px 10px;border-radius:8px;border:1px solid rgba(127,127,127,.25);
             background:transparent;color:inherit;font:inherit;font-size:13px;min-height:56px;margin-top:8px;resize:vertical}
.rs-summary{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px}
.rs-summary__cell{padding:14px;border-radius:12px;background:rgba(127,127,127,.06)}
.rs-summary__cell strong{display:block;font-size:22px;line-height:1.1}
.rs-summary__cell span{font-size:11px;opacity:.65;text-transform:uppercase;letter-spacing:.06em}
.rs-summary__cell--ok strong{color:#16a34a}
.rs-summary__cell--bad strong{color:#dc2626}
.rs-alert{padding:11px 14px;border-radius:12px;margin-bottom:14px;font-size:13px;font-weight:600}
.rs-alert--success{background:rgba(22,163,74,.1);color:#166534}
.rs-alert--error{background:rgba(185,28,28,.1);color:#991b1b}
.rs-empty{padding:32px;text-align:center;opacity:.7;font-size:13px}
</style>

<div class="rs-wrap">
  <?= rubric_render_flashes() ?>

  <?php if (!$ready): ?>
    <div class="rs-block"><div class="rs-empty">
      <i class="fas fa-database"></i><br>
      <strong>Rubric module not installed</strong><br>
      <span>Run <code>sql/rubric_module.sql</code> to enable rubric scoring.</span>
    </div></div>

  <?php elseif (!$rubric): ?>
    <!-- Rubric picker -->
    <div class="as-hero" style="margin-bottom:20px">
      <div class="as-hero__content">
        <span class="as-hero__eyebrow"><i class="fas fa-star-half-stroke"></i> Rubric Scoring</span>
        <h2>Choose a rubric to score with</h2>
        <p>Only active rubrics can be used for scoring. Pick one, then select the attempt you want to evaluate.</p>
      </div>
    </div>
    <div class="rs-block">
      <?php if (!$rubrics): ?>
        <div class="rs-empty">No active rubrics yet. <a href="<?=url('assessor/rubrics.php')?>" style="color:inherit;text-decoration:underline">Create one</a>.</div>
      <?php else: ?>
        <div class="rs-list">
          <?php foreach ($rubrics as $r): ?>
            <a class="rs-pick" href="<?=url('assessor/rubric_score.php?rubric_id='.(int)$r['id'])?>">
              <div>
                <strong><?=e($r['code'])?> — <?=e($r['title'])?></strong>
                <span><?=e(rubric_scoring_methods()[$r['scoring_method']] ?? $r['scoring_method'])?> · pass ≥ <?=number_format((float)$r['passing_score'],1)?>%</span>
              </div>
              <i class="fas fa-chevron-right"></i>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

  <?php elseif (!$attempt): ?>
    <!-- Attempt picker -->
    <div class="as-hero" style="margin-bottom:20px">
      <div class="as-hero__content">
        <span class="as-hero__eyebrow"><i class="fas fa-clipboard-list"></i> <?=e($rubric['code'])?></span>
        <h2><?=e($rubric['title'])?></h2>
        <p>Select one of your assigned attempts to score against this rubric.</p>
        <div class="as-hero__actions">
          <a class="as-btn as-btn--light" href="<?=url('assessor/rubric_score.php')?>"><i class="fas fa-arrow-left"></i> Change rubric</a>
        </div>
      </div>
    </div>
    <div class="rs-block">
      <?php if (!$attempts): ?>
        <div class="rs-empty">You have no assigned attempts available for scoring yet.</div>
      <?php else: ?>
        <div class="rs-list">
          <?php foreach ($attempts as $a):
              $nm = trim((string)$a['first_name'].' '.(string)$a['last_name']) ?: 'Participant'; ?>
            <a class="rs-pick" href="<?=url('assessor/rubric_score.php?rubric_id='.(int)$rubric['id'].'&attempt_id='.(int)$a['id'])?>">
              <div>
                <strong><?=e($nm)?> — Attempt <?=(int)$a['attempt_number']?></strong>
                <span><?=e($a['outcome_code'] ?? '')?> · <?=e($a['status'])?><?php if(!empty($a['submitted_at'])):?> · <?=e(as_datetime($a['submitted_at']))?><?php endif;?></span>
              </div>
              <i class="fas fa-chevron-right"></i>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

  <?php else: ?>
    <!-- Scoring form -->
    <div class="as-hero" style="margin-bottom:20px">
      <div class="as-hero__content">
        <span class="as-hero__eyebrow"><i class="fas fa-star-half-stroke"></i> Rubric Scoring</span>
        <h2><?=e($rubric['title'])?></h2>
        <p><?=e($participantName)?> · Attempt <?=(int)$attempt['attempt_number']?> · <?=e($attempt['outcome_code'] ?? '')?> — <?=e($attempt['outcome_title'] ?? '')?></p>
        <div class="as-hero__actions">
          <a class="as-btn as-btn--light" href="<?=url('assessor/rubric_score.php?rubric_id='.(int)$rubric['id'])?>"><i class="fas fa-arrow-left"></i> Choose another attempt</a>
          <a class="as-btn as-btn--glass" href="<?=url('assessor/review_assessment.php?id='.(int)$attempt['id'])?>"><i class="fas fa-up-right-from-square"></i> Open full assessment</a>
        </div>
      </div>
    </div>

    <?php if ($existingResult): ?>
      <div class="rs-block">
        <h3>Current computed result</h3>
        <p class="hint">Recomputed automatically every time you save scores.</p>
        <div class="rs-summary">
          <div class="rs-summary__cell"><span>Total</span><strong><?=number_format((float)$existingResult['total_score'], 2)?> / <?=number_format((float)$existingResult['max_score'], 2)?></strong></div>
          <div class="rs-summary__cell"><span>Percentage</span><strong><?=number_format((float)$existingResult['percentage'], 2)?>%</strong></div>
          <div class="rs-summary__cell <?=$existingResult['outcome']==='competent'?'rs-summary__cell--ok':($existingResult['outcome']==='not_yet_competent'?'rs-summary__cell--bad':'')?>">
            <span>Outcome</span>
            <strong><?=e(str_replace('_',' ',ucfirst((string)$existingResult['outcome'])))?></strong>
          </div>
        </div>
      </div>
    <?php endif; ?>

    <form method="post" class="rs-block">
      <?=rubric_csrf_field()?>
      <input type="hidden" name="action" value="save_scores">
      <input type="hidden" name="attempt_id" value="<?=(int)$attempt['id']?>">
      <input type="hidden" name="rubric_id" value="<?=(int)$rubric['id']?>">

      <h3>Score each criterion</h3>
      <p class="hint">
        Scoring method: <strong><?=e(rubric_scoring_methods()[$rubric['scoring_method']] ?? $rubric['scoring_method'])?></strong>
        · Pass threshold: <strong><?=number_format((float)$rubric['passing_score'], 1)?>%</strong>
      </p>

      <?php foreach ($criteria as $c):
          $cid     = (int)$c['id'];
          $saved   = $existingScores[$cid] ?? null;
          $current = $saved ? (float)$saved['score'] : 0.0;
          $curLvl  = $saved ? (int)$saved['level_id'] : 0;
          $curFb   = (string)($saved['feedback'] ?? '');
      ?>
        <div class="rs-crit">
          <div class="rs-crit__head">
            <div>
              <div class="rs-crit__title"><?=e($c['title'])?></div>
              <div class="rs-crit__meta">
                weight <?=number_format((float)$c['weight'], 2)?> ·
                max <?=number_format((float)$c['max_points'], 2)?> ·
                <?=!empty($c['is_mandatory'])?'mandatory':'optional'?>
              </div>
            </div>
            <div style="font-size:12px;opacity:.7"><?=number_format($current, 2)?></div>
          </div>

          <?php if (!empty($c['description'])): ?>
            <p style="font-size:13px;opacity:.7;margin:4px 0 10px"><?=e($c['description'])?></p>
          <?php endif; ?>

          <?php if (!empty($c['levels'])): ?>
            <div class="rs-levels">
              <?php foreach ($c['levels'] as $L): ?>
                <label class="rs-level">
                  <input type="radio"
                         name="level[<?=$cid?>]"
                         value="<?=(int)$L['id']?>"
                         <?=$curLvl === (int)$L['id'] ? 'checked' : ''?>>
                  <div class="rs-level__body">
                    <strong><?=e($L['label'])?> — <?=number_format((float)$L['score'], 2)?> pts</strong>
                    <?php if (!empty($L['descriptor'])): ?><small><?=e($L['descriptor'])?></small><?php endif; ?>
                  </div>
                </label>
              <?php endforeach; ?>
              <!-- Allow numeric override -->
              <div class="rs-score">
                <span>Or override score (0 – <?=number_format((float)$c['max_points'], 2)?>):</span>
                <input type="number" step="0.1" min="0" max="<?=e((string)$c['max_points'])?>"
                       name="score[<?=$cid?>]" value="<?=e((string)$current)?>">
              </div>
            </div>
          <?php else: ?>
            <div class="rs-score">
              <span>Score (0 – <?=number_format((float)$c['max_points'], 2)?>):</span>
              <input type="number" step="0.1" min="0" max="<?=e((string)$c['max_points'])?>"
                     name="score[<?=$cid?>]" value="<?=e((string)$current)?>" required>
            </div>
          <?php endif; ?>

          <textarea class="rs-feedback" name="feedback[<?=$cid?>]" placeholder="Criterion-level feedback for the candidate…"><?=e($curFb)?></textarea>
        </div>
      <?php endforeach; ?>

      <?php if (!$criteria): ?>
        <div class="rs-empty">This rubric has no criteria yet — <a href="<?=url('assessor/rubric_edit.php?id='.(int)$rubric['id'])?>" style="color:inherit;text-decoration:underline">add criteria</a> before scoring.</div>
      <?php else: ?>
        <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:8px">
          <button type="submit" class="rs-btn rs-btn--primary"><i class="fas fa-floppy-disk"></i> Save &amp; compute result</button>
        </div>
      <?php endif; ?>
    </form>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/_layout_end.php'; ?>