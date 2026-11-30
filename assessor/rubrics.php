<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('assessor');
$user        = current_user();
$flashes     = render_flashes();
$currentPage = 'rubrics';
$pageTitle   = 'Assessment Rubrics';
require_once __DIR__ . '/_helpers.php';
require_once __DIR__ . '/rubric_helpers.php';

$conn       = Database::getConnection();
$assessorId = (int)($user['id'] ?? $user['user_id'] ?? 0);
if ($assessorId <= 0) { http_response_code(403); exit('Invalid Assessor account.'); }

$ready = as_has_table($conn, 'assessment_rubrics');

/* -------------------------------- Actions ------------------------------ */
if ($ready && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!rubric_csrf_ok()) {
        rubric_flash('error', 'Security token expired. Please retry.');
    } else {
        $action = (string)($_POST['action'] ?? '');
        $id     = (int)($_POST['id'] ?? 0);
        if ($id > 0 && $action === 'activate') {
            $st = $conn->prepare("UPDATE assessment_rubrics SET status='active' WHERE id=?");
            $st->bind_param('i', $id); $st->execute(); $st->close();
            rubric_flash('success', 'Rubric activated.');
        } elseif ($id > 0 && $action === 'archive') {
            $st = $conn->prepare("UPDATE assessment_rubrics SET status='archived' WHERE id=?");
            $st->bind_param('i', $id); $st->execute(); $st->close();
            rubric_flash('success', 'Rubric archived.');
        } elseif ($id > 0 && $action === 'delete') {
            $inUse = false;
            if (as_has_table($conn, 'rubric_scores')) {
                $chk = $conn->prepare("SELECT 1 FROM rubric_scores WHERE rubric_id=? LIMIT 1");
                $chk->bind_param('i', $id); $chk->execute(); $chk->store_result();
                $inUse = $chk->num_rows > 0; $chk->close();
            }
            if ($inUse) {
                rubric_flash('error', 'Cannot delete: rubric is already used for scoring. Archive it instead.');
            } else {
                $st = $conn->prepare("DELETE FROM assessment_rubrics WHERE id=?");
                $st->bind_param('i', $id); $st->execute(); $st->close();
                rubric_flash('success', 'Rubric deleted.');
            }
        } elseif ($id > 0 && $action === 'clone') {
            $newId = rubric_clone($conn, $id);
            if ($newId) {
                rubric_redirect('assessor/rubric_edit.php?id=' . $newId);
            }
            rubric_flash('error', 'Clone failed.');
        }
    }
    rubric_redirect('assessor/rubrics.php');
}

/* ------------------------------ Fetch list ----------------------------- */
$rubrics = [];
if ($ready) {
    $sql = "SELECT r.*,
                (SELECT COUNT(*) FROM rubric_criteria c WHERE c.rubric_id=r.id) AS criteria_count,
                (SELECT COUNT(*) FROM rubric_scores   s WHERE s.rubric_id=r.id) AS use_count
            FROM assessment_rubrics r
            ORDER BY (r.status='active') DESC, r.updated_at DESC, r.id DESC";
    if ($res = $conn->query($sql)) while ($row = $res->fetch_assoc()) $rubrics[] = $row;
}
$counts = ['total' => count($rubrics), 'active' => 0, 'draft' => 0, 'archived' => 0];
foreach ($rubrics as $r) $counts[$r['status']] = ($counts[$r['status']] ?? 0) + 1;

require __DIR__ . '/_layout_start.php';
?>
<style>
.rb-toolbar{display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin:0 0 18px}
.rb-chips{display:flex;gap:8px;flex-wrap:wrap}
.rb-chip{padding:6px 12px;border-radius:999px;background:rgba(127,127,127,.09);font-size:12px;text-decoration:none;color:inherit}
.rb-chip b{font-weight:800}
.rb-chip--active{background:#1a56db;color:#fff}
.rb-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(340px,1fr));gap:16px}
.rb-card{display:flex;flex-direction:column;gap:12px;padding:18px;border-radius:18px;
         border:1px solid rgba(127,127,127,.14);background:rgba(127,127,127,.02);transition:transform .15s ease,box-shadow .15s ease}
.rb-card:hover{transform:translateY(-2px);box-shadow:0 12px 32px rgba(15,23,42,.06)}
.rb-card__top{display:flex;justify-content:space-between;gap:10px;align-items:flex-start}
.rb-card__code{font-size:11px;letter-spacing:.08em;text-transform:uppercase;opacity:.55}
.rb-card__title{margin:2px 0 0;font-size:16px;line-height:1.25}
.rb-card__desc{margin:0;font-size:13px;opacity:.7;line-height:1.5}
.rb-card__meta{display:flex;flex-wrap:wrap;gap:14px;font-size:12px;opacity:.7}
.rb-card__meta b{color:inherit}
.rb-card__actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:auto;padding-top:8px;border-top:1px solid rgba(127,127,127,.1)}
.rb-btn{display:inline-flex;align-items:center;gap:6px;padding:8px 12px;border-radius:9px;
        border:1px solid rgba(127,127,127,.18);background:rgba(127,127,127,.06);
        font-size:12px;font-weight:700;color:inherit;text-decoration:none;cursor:pointer}
.rb-btn:hover{background:rgba(26,86,219,.08);border-color:rgba(26,86,219,.35)}
.rb-btn--primary{background:#1a56db;border-color:#1a56db;color:#fff}
.rb-btn--primary:hover{background:#1d4ed8}
.rb-btn--danger{color:#b91c1c;border-color:rgba(185,28,28,.25)}
.rb-btn--danger:hover{background:rgba(185,28,28,.08)}
.rb-pill{display:inline-flex;align-items:center;gap:5px;padding:3px 9px;border-radius:999px;font-size:11px;font-weight:800;letter-spacing:.03em;text-transform:uppercase}
.rb-pill--active{background:rgba(22,163,74,.12);color:#166534}
.rb-pill--draft{background:rgba(217,119,6,.12);color:#92400e}
.rb-pill--archived{background:rgba(120,113,108,.14);color:#57534e}
.rb-alert{padding:11px 14px;border-radius:12px;margin-bottom:14px;font-size:13px;font-weight:600}
.rb-alert--success{background:rgba(22,163,74,.1);color:#166534}
.rb-alert--error{background:rgba(185,28,28,.1);color:#991b1b}
body.dark-mode .rb-alert--success,html[data-theme="dark"] .rb-alert--success{background:rgba(22,163,74,.16);color:#86efac}
body.dark-mode .rb-alert--error,html[data-theme="dark"] .rb-alert--error{background:rgba(185,28,28,.16);color:#fca5a5}
</style>

<?= rubric_render_flashes() ?>

<section class="as-hero">
  <div class="as-hero__content">
    <span class="as-hero__eyebrow"><i class="fas fa-table-list"></i> Rubric Library</span>
    <h2>Standardised rubrics for transparent assessment</h2>
    <p>Create, version and activate rubrics against programmes, cohorts and assessment types. Every scoring decision is traceable to a criterion and a weighting rule.</p>
    <div class="as-hero__actions">
      <a class="as-btn as-btn--light" href="<?=url('assessor/rubric_edit.php')?>"><i class="fas fa-plus"></i> New Rubric</a>
      <a class="as-btn as-btn--glass" href="<?=url('assessor/rubric_score.php')?>"><i class="fas fa-star-half-stroke"></i> Score with Rubric</a>
    </div>
  </div>
  <div class="as-hero__visual">
    <div class="as-quality-orb">
      <div class="as-quality-orb__icon"><i class="fas fa-list-check"></i></div>
      <strong><?=number_format($counts['active'])?></strong>
      <span>Active rubrics</span>
    </div>
  </div>
</section>

<?php if (!$ready): ?>
  <div class="as-card">
    <div class="as-empty">
      <div class="as-empty__icon"><i class="fas fa-database"></i></div>
      <strong>Module not yet installed</strong>
      <span>Run <code>sql/rubric_module.sql</code> against the database to create the rubric tables.</span>
    </div>
  </div>
<?php else: ?>

<div class="rb-toolbar">
  <div class="rb-chips">
    <a class="rb-chip <?=!isset($_GET['status'])?'rb-chip--active':''?>" href="<?=url('assessor/rubrics.php')?>">All <b><?=$counts['total']?></b></a>
    <a class="rb-chip <?=($_GET['status']??'')==='active'?'rb-chip--active':''?>" href="<?=url('assessor/rubrics.php?status=active')?>">Active <b><?=$counts['active']?></b></a>
    <a class="rb-chip <?=($_GET['status']??'')==='draft'?'rb-chip--active':''?>" href="<?=url('assessor/rubrics.php?status=draft')?>">Draft <b><?=$counts['draft']?></b></a>
    <a class="rb-chip <?=($_GET['status']??'')==='archived'?'rb-chip--active':''?>" href="<?=url('assessor/rubrics.php?status=archived')?>">Archived <b><?=$counts['archived']?></b></a>
  </div>
  <div style="flex:1"></div>
  <a class="rb-btn rb-btn--primary" href="<?=url('assessor/rubric_edit.php')?>"><i class="fas fa-plus"></i> New rubric</a>
</div>

<?php
$filter = $_GET['status'] ?? '';
$view   = $filter ? array_filter($rubrics, fn($r) => $r['status'] === $filter) : $rubrics;
?>

<?php if (!$view): ?>
  <div class="as-card">
    <div class="as-empty">
      <div class="as-empty__icon"><i class="fas fa-table-list"></i></div>
      <strong>No rubrics here yet</strong>
      <span>Create a rubric to define criteria, weighting and scoring bands.</span>
    </div>
  </div>
<?php else: ?>
<div class="rb-grid">
<?php foreach ($view as $r): ?>
  <article class="rb-card">
    <div class="rb-card__top">
      <div>
        <div class="rb-card__code"><?=e($r['code'])?> · v<?=(int)$r['version']?></div>
        <h3 class="rb-card__title"><?=e($r['title'])?></h3>
      </div>
      <span class="rb-pill rb-pill--<?=e(rubric_status_class($r['status']))?>"><?=e(rubric_statuses()[$r['status']] ?? $r['status'])?></span>
    </div>
    <?php if (!empty($r['description'])): ?>
      <p class="rb-card__desc"><?=e(mb_strimwidth($r['description'], 0, 160, '…'))?></p>
    <?php endif; ?>
    <div class="rb-card__meta">
      <span><i class="fas fa-list-check"></i> <b><?=number_format($r['criteria_count'])?></b> criteria</span>
      <span><i class="fas fa-layer-group"></i> <?=e(rubric_scoring_methods()[$r['scoring_method']] ?? $r['scoring_method'])?></span>
      <span><i class="fas fa-gauge-high"></i> Pass ≥ <?=number_format((float)$r['passing_score'], 1)?>%</span>
      <span><i class="fas fa-clipboard-check"></i> Used <b><?=number_format($r['use_count'])?></b>×</span>
    </div>
    <div class="rb-card__actions">
      <a class="rb-btn" href="<?=url('assessor/rubric_edit.php?id='.(int)$r['id'])?>"><i class="fas fa-pen"></i> Edit</a>
      <a class="rb-btn rb-btn--primary" href="<?=url('assessor/rubric_score.php?rubric_id='.(int)$r['id'])?>"><i class="fas fa-star-half-stroke"></i> Score</a>
      <?php if ($r['status'] !== 'active'): ?>
        <form method="post" style="display:inline">
          <?=rubric_csrf_field()?>
          <input type="hidden" name="action" value="activate">
          <input type="hidden" name="id" value="<?=(int)$r['id']?>">
          <button class="rb-btn" type="submit"><i class="fas fa-circle-check"></i> Activate</button>
        </form>
      <?php endif; ?>
      <?php if ($r['status'] === 'active'): ?>
        <form method="post" style="display:inline">
          <?=rubric_csrf_field()?>
          <input type="hidden" name="action" value="archive">
          <input type="hidden" name="id" value="<?=(int)$r['id']?>">
          <button class="rb-btn" type="submit"><i class="fas fa-box-archive"></i> Archive</button>
        </form>
      <?php endif; ?>
      <form method="post" style="display:inline">
        <?=rubric_csrf_field()?>
        <input type="hidden" name="action" value="clone">
        <input type="hidden" name="id" value="<?=(int)$r['id']?>">
        <button class="rb-btn" type="submit"><i class="fas fa-clone"></i> Clone</button>
      </form>
      <?php if ((int)$r['use_count'] === 0): ?>
        <form method="post" style="display:inline" onsubmit="return confirm('Delete this rubric permanently?');">
          <?=rubric_csrf_field()?>
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="id" value="<?=(int)$r['id']?>">
          <button class="rb-btn rb-btn--danger" type="submit"><i class="fas fa-trash"></i></button>
        </form>
      <?php endif; ?>
    </div>
  </article>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/_layout_end.php'; ?>