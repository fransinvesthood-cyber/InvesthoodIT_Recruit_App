<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('assessor');
$user        = current_user();
$flashes     = render_flashes();
$currentPage = 'rubric_edit';
$pageTitle   = 'Edit Rubric';
require_once __DIR__ . '/_helpers.php';
require_once __DIR__ . '/rubric_helpers.php';

$conn       = Database::getConnection();
$assessorId = (int)($user['id'] ?? $user['user_id'] ?? 0);
if ($assessorId <= 0) { http_response_code(403); exit('Invalid Assessor account.'); }

$ready  = as_has_table($conn, 'assessment_rubrics');
$id     = (int)($_GET['id'] ?? $_POST['rubric_id'] ?? 0);
$rubric = null;

if ($ready && $id > 0) {
    $st = $conn->prepare("SELECT * FROM assessment_rubrics WHERE id=? LIMIT 1");
    $st->bind_param('i', $id); $st->execute();
    $rubric = $st->get_result()->fetch_assoc() ?: null;
    $st->close();
}

/* --------------------------- POST handlers ----------------------------- */
if ($ready && $_SERVER['REQUEST_METHOD'] === 'POST' && rubric_csrf_ok()) {
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save_rubric') {
        $code       = trim((string)($_POST['code'] ?? ''));
        $title      = trim((string)($_POST['title'] ?? ''));
        $desc       = trim((string)($_POST['description'] ?? ''));
        $programme  = (int)($_POST['programme_id'] ?? 0) ?: null;
        $cohort     = (int)($_POST['cohort_id'] ?? 0) ?: null;
        $outcome    = (int)($_POST['outcome_id'] ?? 0) ?: null;
        $atype      = trim((string)($_POST['assessment_type'] ?? 'standard'));
        $method     = array_key_exists($_POST['scoring_method'] ?? '', rubric_scoring_methods()) ? $_POST['scoring_method'] : 'weighted_sum';
        $passing    = max(0.0, min(100.0, (float)($_POST['passing_score'] ?? 50)));
        $maxScore   = max(1.0, (float)($_POST['max_score'] ?? 100));
        $status     = array_key_exists($_POST['status'] ?? '', rubric_statuses()) ? $_POST['status'] : 'draft';

        $errors = [];
        if ($code === '')  $errors[] = 'Code is required.';
        if ($title === '') $errors[] = 'Title is required.';

        if ($errors) {
            foreach ($errors as $err) rubric_flash('error', $err);
        } else {
            if ($id > 0) {
                $st = $conn->prepare("UPDATE assessment_rubrics SET
                    code=?, title=?, description=?, programme_id=?, cohort_id=?, outcome_id=?,
                    assessment_type=?, scoring_method=?, passing_score=?, max_score=?, status=?
                    WHERE id=?");
                $st->bind_param('sssiiissddsi',
                    $code, $title, $desc, $programme, $cohort, $outcome,
                    $atype, $method, $passing, $maxScore, $status, $id);
                if ($st->execute()) { rubric_flash('success', 'Rubric updated.'); }
                else { rubric_flash('error', 'Update failed (code may already exist).'); }
                $st->close();
            } else {
                $now = date('Y-m-d H:i:s');
                $st = $conn->prepare("INSERT INTO assessment_rubrics
                    (code, title, description, programme_id, cohort_id, outcome_id,
                     assessment_type, scoring_method, passing_score, max_score,
                     status, version, created_by, created_at, updated_at)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,1,?,?,?)");
                $st->bind_param('sssiiissddsiss',
                    $code, $title, $desc, $programme, $cohort, $outcome,
                    $atype, $method, $passing, $maxScore, $status, $assessorId, $now, $now);
                if ($st->execute()) {
                    $newId = (int)$st->insert_id;
                    $st->close();
                    rubric_redirect('assessor/rubric_edit.php?id=' . $newId);
                }
                rubric_flash('error', 'Create failed (code may already exist).');
                $st->close();
            }
        }
        rubric_redirect('assessor/rubric_edit.php' . ($id > 0 ? '?id=' . $id : ''));
    }

    if ($id > 0 && $action === 'add_criterion') {
        $title = trim((string)($_POST['title'] ?? ''));
        if ($title === '') {
            rubric_flash('error', 'Criterion title is required.');
        } else {
            $code  = trim((string)($_POST['code'] ?? '')) ?: null;
            $desc  = trim((string)($_POST['description'] ?? ''));
            $w     = max(0.0, (float)($_POST['weight'] ?? 1));
            $mx    = max(0.01, (float)($_POST['max_points'] ?? 10));
            $man   = !empty($_POST['is_mandatory']) ? 1 : 0;
            $order = (int)($_POST['sort_order'] ?? 0);
            $st = $conn->prepare("INSERT INTO rubric_criteria
                (rubric_id, code, title, description, weight, max_points, is_mandatory, sort_order)
                VALUES (?,?,?,?,?,?,?,?)");
            $st->bind_param('isssddii', $id, $code, $title, $desc, $w, $mx, $man, $order);
            $st->execute(); $st->close();
            rubric_flash('success', 'Criterion added.');
        }
        rubric_redirect('assessor/rubric_edit.php?id=' . $id);
    }

    if ($id > 0 && $action === 'update_criterion') {
        $cid   = (int)($_POST['criterion_id'] ?? 0);
        $title = trim((string)($_POST['title'] ?? ''));
        if ($cid > 0 && $title !== '') {
            $code  = trim((string)($_POST['code'] ?? '')) ?: null;
            $desc  = trim((string)($_POST['description'] ?? ''));
            $w     = max(0.0, (float)($_POST['weight'] ?? 1));
            $mx    = max(0.01, (float)($_POST['max_points'] ?? 10));
            $man   = !empty($_POST['is_mandatory']) ? 1 : 0;
            $order = (int)($_POST['sort_order'] ?? 0);
            $st = $conn->prepare("UPDATE rubric_criteria
                SET code=?, title=?, description=?, weight=?, max_points=?, is_mandatory=?, sort_order=?
                WHERE id=? AND rubric_id=?");
            $st->bind_param('sssddiiii', $code, $title, $desc, $w, $mx, $man, $order, $cid, $id);
            $st->execute(); $st->close();
            rubric_flash('success', 'Criterion updated.');
        }
        rubric_redirect('assessor/rubric_edit.php?id=' . $id);
    }

    if ($id > 0 && $action === 'delete_criterion') {
        $cid = (int)($_POST['criterion_id'] ?? 0);
        if ($cid > 0) {
            $st = $conn->prepare("DELETE FROM rubric_criteria WHERE id=? AND rubric_id=?");
            $st->bind_param('ii', $cid, $id);
            $st->execute(); $st->close();
            rubric_flash('success', 'Criterion removed.');
        }
        rubric_redirect('assessor/rubric_edit.php?id=' . $id);
    }

    if ($id > 0 && $action === 'add_level') {
        $cid = (int)($_POST['criterion_id'] ?? 0);
        $lbl = trim((string)($_POST['label'] ?? ''));
        if ($cid > 0 && $lbl !== '') {
            $score = (float)($_POST['score'] ?? 0);
            $desc  = trim((string)($_POST['descriptor'] ?? ''));
            $order = (int)($_POST['sort_order'] ?? 0);
            // verify criterion belongs to rubric
            $chk = $conn->prepare("SELECT 1 FROM rubric_criteria WHERE id=? AND rubric_id=? LIMIT 1");
            $chk->bind_param('ii', $cid, $id); $chk->execute(); $chk->store_result();
            if ($chk->num_rows > 0) {
                $st = $conn->prepare("INSERT INTO rubric_levels
                    (criterion_id, label, score, descriptor, sort_order) VALUES (?,?,?,?,?)");
                $st->bind_param('isdss', $cid, $lbl, $score, $desc, $order);
                $st->execute(); $st->close();
                rubric_flash('success', 'Scoring level added.');
            }
            $chk->close();
        }
        rubric_redirect('assessor/rubric_edit.php?id=' . $id);
    }

    if ($id > 0 && $action === 'update_level') {
        $lid = (int)($_POST['level_id'] ?? 0);
        if ($lid > 0) {
            $lbl = trim((string)($_POST['label'] ?? ''));
            $score = (float)($_POST['score'] ?? 0);
            $desc  = trim((string)($_POST['descriptor'] ?? ''));
            $order = (int)($_POST['sort_order'] ?? 0);
            $st = $conn->prepare("UPDATE rubric_levels l
                                  JOIN rubric_criteria c ON c.id = l.criterion_id
                                  SET l.label=?, l.score=?, l.descriptor=?, l.sort_order=?
                                  WHERE l.id=? AND c.rubric_id=?");
            $st->bind_param('sdssii', $lbl, $score, $desc, $order, $lid, $id);
            $st->execute(); $st->close();
            rubric_flash('success', 'Scoring level updated.');
        }
        rubric_redirect('assessor/rubric_edit.php?id=' . $id);
    }

    if ($id > 0 && $action === 'delete_level') {
        $lid = (int)($_POST['level_id'] ?? 0);
        if ($lid > 0) {
            $st = $conn->prepare("DELETE l FROM rubric_levels l
                                  JOIN rubric_criteria c ON c.id = l.criterion_id
                                  WHERE l.id=? AND c.rubric_id=?");
            $st->bind_param('ii', $lid, $id);
            $st->execute(); $st->close();
            rubric_flash('success', 'Scoring level removed.');
        }
        rubric_redirect('assessor/rubric_edit.php?id=' . $id);
    }
}

$criteria = ($ready && $id > 0) ? rubric_load_criteria($conn, $id) : [];
$methods  = rubric_scoring_methods();
$statuses = rubric_statuses();

require __DIR__ . '/_layout_start.php';
?>
<style>
.rb-wrap{max-width:1200px;margin:0 auto}
.rb-block{background:rgba(127,127,127,.02);border:1px solid rgba(127,127,127,.14);border-radius:18px;padding:20px;margin-bottom:18px}
.rb-block h3{margin:0 0 6px;font-size:16px}
.rb-block p.hint{margin:0 0 16px;font-size:13px;opacity:.68}
.rb-row{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px}
.rb-field{display:flex;flex-direction:column;gap:6px;font-size:12px}
.rb-field label{font-weight:700;opacity:.8}
.rb-field input,.rb-field select,.rb-field textarea{
  width:100%;padding:9px 11px;border-radius:9px;border:1px solid rgba(127,127,127,.25);
  background:transparent;color:inherit;font:inherit;font-size:13px
}
.rb-field textarea{min-height:70px;resize:vertical}
.rb-field--wide{grid-column:1/-1}
.rb-actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:14px}
.rb-btn{display:inline-flex;align-items:center;gap:6px;padding:9px 14px;border-radius:9px;
        border:1px solid rgba(127,127,127,.18);background:rgba(127,127,127,.06);
        font-size:13px;font-weight:700;color:inherit;cursor:pointer;text-decoration:none}
.rb-btn:hover{background:rgba(26,86,219,.08);border-color:rgba(26,86,219,.35)}
.rb-btn--primary{background:#1a56db;border-color:#1a56db;color:#fff}
.rb-btn--primary:hover{background:#1d4ed8}
.rb-btn--danger{color:#b91c1c;border-color:rgba(185,28,28,.25)}
.rb-btn--danger:hover{background:rgba(185,28,28,.08)}
.rb-btn--sm{padding:6px 10px;font-size:12px}
.rb-crit{border:1px solid rgba(127,127,127,.16);border-radius:14px;padding:16px;margin-bottom:14px;background:rgba(255,255,255,.02)}
.rb-crit__head{display:flex;justify-content:space-between;gap:12px;align-items:flex-start;margin-bottom:10px}
.rb-crit__title{font-size:14px;font-weight:800}
.rb-crit__meta{font-size:12px;opacity:.65;display:flex;gap:12px;flex-wrap:wrap;margin-top:3px}
.rb-levels{margin-top:14px;border-top:1px dashed rgba(127,127,127,.2);padding-top:12px}
.rb-levels h4{margin:0 0 8px;font-size:12px;font-weight:800;text-transform:uppercase;letter-spacing:.05em;opacity:.65}
.rb-level{display:grid;grid-template-columns:2fr 90px 3fr 80px;gap:8px;align-items:center;
          padding:8px;border-radius:10px;background:rgba(127,127,127,.04);margin-bottom:8px}
.rb-level input{padding:6px 8px;border-radius:7px;border:1px solid rgba(127,127,127,.22);
                background:transparent;color:inherit;font:inherit;font-size:12px;width:100%}
.rb-level__actions{display:flex;gap:6px;justify-content:flex-end}
@media(max-width:720px){.rb-level{grid-template-columns:1fr 1fr;}}
.rb-alert{padding:11px 14px;border-radius:12px;margin-bottom:14px;font-size:13px;font-weight:600}
.rb-alert--success{background:rgba(22,163,74,.1);color:#166534}
.rb-alert--error{background:rgba(185,28,28,.1);color:#991b1b}
.rb-empty{padding:24px;text-align:center;opacity:.7;font-size:13px}
</style>

<div class="rb-wrap">
  <?= rubric_render_flashes() ?>

  <div class="as-hero" style="margin-bottom:20px">
    <div class="as-hero__content">
      <span class="as-hero__eyebrow">
        <i class="fas fa-table-list"></i> <?=$rubric ? 'Edit Rubric' : 'New Rubric'?>
      </span>
      <h2><?=$rubric ? e($rubric['title']) : 'Create a new rubric'?></h2>
      <p>Define the metadata, scoring method and pass threshold. Once saved you can attach criteria and scoring bands.</p>
      <div class="as-hero__actions">
        <a class="as-btn as-btn--light" href="<?=url('assessor/rubrics.php')?>"><i class="fas fa-arrow-left"></i> Back to Library</a>
        <?php if ($rubric): ?>
          <a class="as-btn as-btn--glass" href="<?=url('assessor/rubric_score.php?rubric_id='.(int)$rubric['id'])?>"><i class="fas fa-star-half-stroke"></i> Score an Attempt</a>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Meta form -->
  <form class="rb-block" method="post">
    <?=rubric_csrf_field()?>
    <input type="hidden" name="action" value="save_rubric">
    <input type="hidden" name="rubric_id" value="<?=$rubric ? (int)$rubric['id'] : 0?>">

    <h3><?=$rubric ? 'Rubric details' : 'Create rubric'?></h3>
    <p class="hint">Programme / cohort / outcome fields are optional; use them to scope the rubric to a specific delivery.</p>

    <div class="rb-row">
      <div class="rb-field"><label>Code *</label>
        <input name="code" value="<?=e($rubric['code'] ?? '')?>" required maxlength="60" placeholder="e.g. NET-DIP-R1">
      </div>
      <div class="rb-field"><label>Title *</label>
        <input name="title" value="<?=e($rubric['title'] ?? '')?>" required maxlength="200" placeholder="e.g. Network Engineering — Practical">
      </div>
      <div class="rb-field"><label>Assessment type</label>
        <input name="assessment_type" value="<?=e($rubric['assessment_type'] ?? 'standard')?>" maxlength="80">
      </div>
      <div class="rb-field"><label>Status</label>
        <select name="status">
          <?php foreach ($statuses as $k=>$lbl): ?>
            <option value="<?=e($k)?>" <?=($rubric['status']??'draft')===$k?'selected':''?>><?=e($lbl)?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="rb-field"><label>Programme ID</label>
        <input type="number" name="programme_id" value="<?=(int)($rubric['programme_id'] ?? 0)?>" min="0">
      </div>
      <div class="rb-field"><label>Cohort ID</label>
        <input type="number" name="cohort_id" value="<?=(int)($rubric['cohort_id'] ?? 0)?>" min="0">
      </div>
      <div class="rb-field"><label>Outcome ID</label>
        <input type="number" name="outcome_id" value="<?=(int)($rubric['outcome_id'] ?? 0)?>" min="0">
      </div>
      <div class="rb-field"><label>Scoring method</label>
        <select name="scoring_method">
          <?php foreach ($methods as $k=>$lbl): ?>
            <option value="<?=e($k)?>" <?=($rubric['scoring_method']??'weighted_sum')===$k?'selected':''?>><?=e($lbl)?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="rb-field"><label>Passing score (%)</label>
        <input type="number" step="0.1" min="0" max="100" name="passing_score" value="<?=e((string)($rubric['passing_score'] ?? 50))?>">
      </div>
      <div class="rb-field"><label>Display max score</label>
        <input type="number" step="0.1" min="1" name="max_score" value="<?=e((string)($rubric['max_score'] ?? 100))?>">
      </div>
      <div class="rb-field rb-field--wide"><label>Description</label>
        <textarea name="description" placeholder="Purpose, scope and any assessor notes."><?=e($rubric['description'] ?? '')?></textarea>
      </div>
    </div>

    <div class="rb-actions">
      <button type="submit" class="rb-btn rb-btn--primary"><i class="fas fa-floppy-disk"></i> <?=$rubric ? 'Save changes' : 'Create rubric'?></button>
    </div>
  </form>

  <?php if ($rubric): ?>
  <!-- Criteria -->
  <div class="rb-block">
    <h3>Criteria (<?=count($criteria)?>)</h3>
    <p class="hint">Each criterion is a measurable requirement. Add scoring bands so assessors pick a level instead of typing a number.</p>

    <?php if (!$criteria): ?>
      <div class="rb-empty">No criteria yet — add the first one below.</div>
    <?php endif; ?>

    <?php foreach ($criteria as $c): ?>
      <div class="rb-crit">
        <div class="rb-crit__head">
          <div>
            <div class="rb-crit__title"><?=e($c['title'])?></div>
            <div class="rb-crit__meta">
              <?php if (!empty($c['code'])): ?><span><i class="fas fa-tag"></i> <?=e($c['code'])?></span><?php endif; ?>
              <span><i class="fas fa-scale-balanced"></i> weight <?=number_format((float)$c['weight'], 2)?></span>
              <span><i class="fas fa-star"></i> max <?=number_format((float)$c['max_points'], 2)?></span>
              <span><i class="fas fa-shield-halved"></i> <?=!empty($c['is_mandatory'])?'mandatory':'optional'?></span>
              <span><i class="fas fa-list-ol"></i> order <?=(int)$c['sort_order']?></span>
            </div>
          </div>
        </div>

        <form method="post" class="rb-row">
          <?=rubric_csrf_field()?>
          <input type="hidden" name="action" value="update_criterion">
          <input type="hidden" name="criterion_id" value="<?=(int)$c['id']?>">
          <div class="rb-field"><label>Title</label><input name="title" value="<?=e($c['title'])?>" required></div>
          <div class="rb-field"><label>Code</label><input name="code" value="<?=e($c['code'] ?? '')?>"></div>
          <div class="rb-field"><label>Weight</label><input type="number" step="0.1" min="0" name="weight" value="<?=e((string)$c['weight'])?>"></div>
          <div class="rb-field"><label>Max points</label><input type="number" step="0.1" min="0.01" name="max_points" value="<?=e((string)$c['max_points'])?>"></div>
          <div class="rb-field"><label>Sort order</label><input type="number" name="sort_order" value="<?=(int)$c['sort_order']?>"></div>
          <div class="rb-field"><label>Mandatory</label>
            <select name="is_mandatory">
              <option value="1" <?=!empty($c['is_mandatory'])?'selected':''?>>Yes</option>
              <option value="0" <?=empty($c['is_mandatory'])?'selected':''?>>No</option>
            </select>
          </div>
          <div class="rb-field rb-field--wide"><label>Description</label>
            <textarea name="description"><?=e($c['description'] ?? '')?></textarea>
          </div>
          <div class="rb-field rb-field--wide" style="flex-direction:row;gap:8px">
            <button class="rb-btn rb-btn--primary rb-btn--sm" type="submit"><i class="fas fa-floppy-disk"></i> Save criterion</button>
          </div>
        </form>

        <form method="post" onsubmit="return confirm('Delete this criterion and its scoring levels?');" style="margin-top:6px">
          <?=rubric_csrf_field()?>
          <input type="hidden" name="action" value="delete_criterion">
          <input type="hidden" name="criterion_id" value="<?=(int)$c['id']?>">
          <button class="rb-btn rb-btn--danger rb-btn--sm" type="submit"><i class="fas fa-trash"></i> Delete criterion</button>
        </form>

        <div class="rb-levels">
          <h4><i class="fas fa-layer-group"></i> Scoring levels (<?=count($c['levels'])?>)</h4>

          <?php foreach ($c['levels'] as $L): ?>
            <form method="post" class="rb-level">
              <?=rubric_csrf_field()?>
              <input type="hidden" name="action" value="update_level">
              <input type="hidden" name="level_id" value="<?=(int)$L['id']?>">
              <input name="label" value="<?=e($L['label'])?>" placeholder="Level label" required>
              <input type="number" step="0.1" name="score" value="<?=e((string)$L['score'])?>" placeholder="Score">
              <input name="descriptor" value="<?=e($L['descriptor'] ?? '')?>" placeholder="Descriptor">
              <div class="rb-level__actions">
                <input type="number" name="sort_order" value="<?=(int)$L['sort_order']?>" style="width:52px">
                <button class="rb-btn rb-btn--sm" type="submit" title="Save"><i class="fas fa-check"></i></button>
              </div>
            </form>
            <form method="post" style="margin-top:-4px;margin-bottom:8px" onsubmit="return confirm('Delete this level?');">
              <?=rubric_csrf_field()?>
              <input type="hidden" name="action" value="delete_level">
              <input type="hidden" name="level_id" value="<?=(int)$L['id']?>">
              <button class="rb-btn rb-btn--danger rb-btn--sm" type="submit"><i class="fas fa-trash"></i> Remove level</button>
            </form>
          <?php endforeach; ?>

          <form method="post" class="rb-level">
            <?=rubric_csrf_field()?>
            <input type="hidden" name="action" value="add_level">
            <input type="hidden" name="criterion_id" value="<?=(int)$c['id']?>">
            <input name="label" placeholder="Level label (e.g. Competent)" required>
            <input type="number" step="0.1" name="score" placeholder="Score" required>
            <input name="descriptor" placeholder="Descriptor">
            <div class="rb-level__actions">
              <input type="number" name="sort_order" value="0" style="width:52px">
              <button class="rb-btn rb-btn--primary rb-btn--sm" type="submit"><i class="fas fa-plus"></i> Add</button>
            </div>
          </form>
        </div>
      </div>
    <?php endforeach; ?>

    <form method="post" class="rb-row" style="margin-top:18px;padding-top:18px;border-top:1px dashed rgba(127,127,127,.2)">
      <?=rubric_csrf_field()?>
      <input type="hidden" name="action" value="add_criterion">
      <div class="rb-field"><label>New criterion title *</label><input name="title" required></div>
      <div class="rb-field"><label>Code</label><input name="code"></div>
      <div class="rb-field"><label>Weight</label><input type="number" step="0.1" min="0" name="weight" value="1"></div>
      <div class="rb-field"><label>Max points</label><input type="number" step="0.1" min="0.01" name="max_points" value="10"></div>
      <div class="rb-field"><label>Sort order</label><input type="number" name="sort_order" value="0"></div>
      <div class="rb-field"><label>Mandatory</label>
        <select name="is_mandatory"><option value="1">Yes</option><option value="0">No</option></select>
      </div>
      <div class="rb-field rb-field--wide"><label>Description</label><textarea name="description"></textarea></div>
      <div class="rb-field rb-field--wide" style="flex-direction:row">
        <button class="rb-btn rb-btn--primary" type="submit"><i class="fas fa-plus"></i> Add criterion</button>
      </div>
    </form>
  </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/_layout_end.php'; ?>