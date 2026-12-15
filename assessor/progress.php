<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');
// ... rest of the file unchanged ...
//<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('assessor');

$user         = current_user();
$flashes      = render_flashes();
$currentPage  = 'progress';
$pageTitle    = 'Assessment Progress Tracker';

require_once __DIR__ . '/_helpers.php';

$conn       = Database::getConnection();
$assessorId = (int)($user['id'] ?? $user['user_id'] ?? 0);
if ($assessorId <= 0) { http_response_code(403); exit('Invalid Assessor account.'); }

$viewId = (int)($_GET['id'] ?? 0);

/* =====================================================================
 * Helpers
 * ================================================================== */
if (!function_exists('progress_stage_of')) {
    /** Classify an attempt into one of four workflow states. */
    function progress_stage_of(array $row): string {
        if (!empty($row['final_approved_at'])) return 'complete';
        $needs  = (int)($row['ev_needs_more'] ?? 0) + (int)($row['ev_rejected'] ?? 0)
                + (int)($row['doc_outstanding'] ?? 0);
        $hasEv  = (int)($row['ev_total'] ?? 0);
        if ($needs > 0 || ($hasEv === 0 && !empty($row['submitted_at']))) return 'follow_up';
        if (!empty($row['assessor_result'])) return 'ready';
        return 'in_progress';
    }
}

if (!function_exists('progress_calc')) {
    /** Weighted stage checklist used for the progress bar. */
    function progress_calc(array $row): array {
        $stages = []; $done = 0; $total = 0;
        $add = function (string $k, string $label, bool $ok, int $w, string $detail = '')
                use (&$stages, &$done, &$total) {
            $stages[$k] = ['label' => $label, 'done' => $ok, 'detail' => $detail];
            $total += $w; $done += $ok ? $w : 0;
        };

        $submitted = !empty($row['submitted_at']);
        $add('submitted', 'Submitted', $submitted, 10, $submitted ? 'Received' : 'Pending');

        $evTotal    = (int)($row['ev_total'] ?? 0);
        $evPending  = (int)($row['ev_pending'] ?? 0);
        $evNeeds    = (int)($row['ev_needs_more'] ?? 0);
        $evRej      = (int)($row['ev_rejected'] ?? 0);
        $evVerified = (int)($row['ev_verified'] ?? 0);
        $evOk       = $evTotal > 0 && $evPending === 0 && $evNeeds === 0 && $evRej === 0;
        $add('evidence', 'Evidence verified', $evOk, 25,
             $evTotal === 0 ? 'None uploaded' : "{$evVerified}/{$evTotal} verified");

        $docOut = (int)($row['doc_outstanding'] ?? 0);
        $add('documents', 'Documents cleared', $docOut === 0, 15,
             $docOut === 0 ? 'All clear' : "{$docOut} outstanding");

        $rrTotal  = (int)($row['rr_total'] ?? 0);
        $rrScored = (int)($row['rr_scored'] ?? 0);
        $rrOk     = $rrTotal > 0 && $rrScored === $rrTotal;
        $add('scoring', 'Rubric scored', $rrOk, 20,
             $rrTotal === 0 ? 'Not started' : "{$rrScored}/{$rrTotal} criteria");

        $decOk = !empty($row['assessor_result']);
        $add('decision', 'Decision recorded', $decOk, 15,
             $decOk ? as_label($row['assessor_result']) : 'Pending');

        $modDone = !empty($row['moderated_at'])
                 || in_array((string)($row['moderation_status'] ?? ''),
                     ['approved','rejected','complete','completed','agreed'], true);
        $add('moderation', 'Moderation', $modDone, 10, $modDone ? 'Complete' : 'Pending');

        $finOk = !empty($row['final_approved_at']);
        $add('approval', 'Final approval', $finOk, 5, $finOk ? 'Approved' : 'Pending');

        return ['pct' => $total > 0 ? (int)round($done / $total * 100) : 0, 'stages' => $stages];
    }
}

if (!function_exists('progress_outstanding')) {
    /** Return outstanding requirements with severity + action target. */
    function progress_outstanding(array $row): array {
        $items = [];
        $id      = (int)$row['attempt_id'];
        $evTotal = (int)($row['ev_total'] ?? 0);
        $evPend  = (int)($row['ev_pending'] ?? 0);
        $evNeed  = (int)($row['ev_needs_more'] ?? 0);
        $evRej   = (int)($row['ev_rejected'] ?? 0);
        $docOut  = (int)($row['doc_outstanding'] ?? 0);
        $rrTotal = (int)($row['rr_total'] ?? 0);
        $rrScore = (int)($row['rr_scored'] ?? 0);

        if ($evTotal === 0 && !empty($row['submitted_at'])) {
            $items[] = ['severity'=>'high','text'=>'No evidence uploaded by candidate',
                        'action'=>'Open evidence queue','url'=>url('assessor/evidence.php'),'follow'=>true];
        }
        if ($evNeed > 0) {
            $items[] = ['severity'=>'high','text'=>"$evNeed evidence item(s) need more information",
                        'action'=>'Request from candidate','url'=>url('assessor/evidence.php?status=needs_more'),'follow'=>true];
        }
        if ($evRej > 0) {
            $items[] = ['severity'=>'medium','text'=>"$evRej evidence item(s) rejected",
                        'action'=>'Review','url'=>url('assessor/evidence.php?status=rejected'),'follow'=>false];
        }
        if ($docOut > 0) {
            $items[] = ['severity'=>'high','text'=>"$docOut candidate document(s) outstanding",
                        'action'=>'Open document queue','url'=>url('assessor/documents.php?status=outstanding'),'follow'=>true];
        }
        if ($evPend > 0) {
            $items[] = ['severity'=>'medium','text'=>"$evPend evidence item(s) awaiting your review",
                        'action'=>'Review evidence','url'=>url('assessor/evidence.php?status=pending'),'follow'=>false];
        }
        if ($rrTotal === 0 && !empty($row['submitted_at'])) {
            $items[] = ['severity'=>'medium','text'=>'Rubric scoring not started',
                        'action'=>'Start scoring','url'=>url('assessor/rubric_score.php?attempt='.$id),'follow'=>false];
        } elseif ($rrScore < $rrTotal) {
            $items[] = ['severity'=>'medium','text'=>($rrTotal - $rrScore).' criterion(a) not yet scored',
                        'action'=>'Continue scoring','url'=>url('assessor/rubric_score.php?attempt='.$id),'follow'=>false];
        }
        if (empty($row['assessor_result']) && $rrTotal > 0 && $rrScore >= $rrTotal) {
            $items[] = ['severity'=>'low','text'=>'Final decision not recorded',
                        'action'=>'Record decision','url'=>url('assessor/finalize_assessment.php?id='.$id),'follow'=>false];
        }
        if (!empty($row['assessor_result']) && empty($row['moderated_at'])
            && !in_array((string)($row['moderation_status'] ?? ''),
                ['approved','rejected','complete','completed','agreed'], true)) {
            $items[] = ['severity'=>'low','text'=>'Awaiting moderation',
                        'action'=>'View moderation','url'=>url('assessor/moderation.php'),'follow'=>false];
        }
        return $items;
    }
}

/* =====================================================================
 * Load attempts (single or list) + aggregates
 * ================================================================== */
$attempts = [];
if (as_has_table($conn, 'assessment_attempts')) {
    $cols = [];
    if ($r0 = $conn->query("SELECT * FROM assessment_attempts LIMIT 0")) {
        foreach ($r0->fetch_fields() as $f) $cols[strtolower($f->name)] = true;
        $r0->free();
    }
    $col = static function (string $n) use ($cols): string {
        return isset($cols[strtolower($n)]) ? "aa.`{$n}`" : "NULL";
    };

    $hasEvidence = as_has_table($conn, 'assessment_evidence');
    $hasRR       = as_has_table($conn, 'rubric_results');

    /* Detect the participant column on candidate_documents once */
    $docCol = null;
    if (as_has_table($conn, 'candidate_documents')) {
        if ($r = $conn->query("SELECT * FROM candidate_documents LIMIT 0")) {
            foreach ($r->fetch_fields() as $f) {
                $ln = strtolower($f->name);
                if (in_array($ln, ['participant_id','user_id','candidate_id'], true)) { $docCol = $ln; break; }
            }
            $r->free();
        }
    }

    $evSql = $hasEvidence ? ",
        (SELECT COUNT(*) FROM assessment_evidence WHERE attempt_id = aa.id)                            ev_total,
        (SELECT COUNT(*) FROM assessment_evidence WHERE attempt_id = aa.id AND status='verified')     ev_verified,
        (SELECT COUNT(*) FROM assessment_evidence WHERE attempt_id = aa.id AND status='pending')      ev_pending,
        (SELECT COUNT(*) FROM assessment_evidence WHERE attempt_id = aa.id AND status='needs_more')   ev_needs_more,
        (SELECT COUNT(*) FROM assessment_evidence WHERE attempt_id = aa.id AND status='rejected')     ev_rejected"
        : ", 0 ev_total, 0 ev_verified, 0 ev_pending, 0 ev_needs_more, 0 ev_rejected";

    $rrSql = $hasRR ? ",
        (SELECT COUNT(*) FROM rubric_results WHERE attempt_id = aa.id)                       rr_total,
        (SELECT COUNT(*) FROM rubric_results WHERE attempt_id = aa.id AND outcome IS NOT NULL) rr_scored"
        : ", 0 rr_total, 0 rr_scored";

    $docSql = $docCol ? ",
        (SELECT COUNT(*) FROM candidate_documents
          WHERE `{$docCol}` = aa.participant_id
            AND status IN ('pending','outstanding','rejected')) doc_outstanding"
        : ", 0 doc_outstanding";

    $sql = "SELECT aa.id attempt_id, aa.attempt_number, aa.status,
                {$col('assessor_result')}    AS assessor_result,
                {$col('moderation_status')}  AS moderation_status,
                {$col('submitted_at')}       AS submitted_at,
                {$col('assessed_at')}        AS assessed_at,
                {$col('moderated_at')}       AS moderated_at,
                {$col('final_approved_at')}  AS final_approved_at,
                u.id participant_id, u.first_name, u.last_name, u.email,
                ao.code outcome_code, ao.title outcome_title
                $evSql $rrSql $docSql
            FROM assessment_attempts aa
            JOIN users u               ON u.id  = aa.participant_id
            JOIN assessment_outcomes ao ON ao.id = aa.outcome_id
            WHERE aa.assessor_id = ?" . ($viewId > 0 ? " AND aa.id = ?" : "") . "
            ORDER BY aa.id DESC" . ($viewId > 0 ? " LIMIT 1" : "");

    $stmt = $conn->prepare($sql);
    if (!$stmt) throw new RuntimeException('Progress query failed: ' . $conn->error);
    if ($viewId > 0) $stmt->bind_param('ii', $assessorId, $viewId);
    else             $stmt->bind_param('i', $assessorId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $row['_stage']       = progress_stage_of($row);
        $row['_progress']    = progress_calc($row);
        $row['_outstanding'] = progress_outstanding($row);
        $attempts[] = $row;
    }
    $stmt->close();
}

$detail = $viewId > 0 ? ($attempts[0] ?? null) : null;

/* =====================================================================
 * Filters / summary (list mode only)
 * ================================================================== */
$summary = ['in_progress' => 0, 'follow_up' => 0, 'ready' => 0, 'complete' => 0];
foreach ($attempts as $a) $summary[$a['_stage']]++;

$stageFilter = trim((string)($_GET['stage'] ?? ''));
$search      = trim((string)($_GET['q'] ?? ''));
$sort        = trim((string)($_GET['sort'] ?? 'progress'));
if (!in_array($stageFilter, ['', 'in_progress', 'follow_up', 'ready', 'complete'], true)) $stageFilter = '';
if (!in_array($sort, ['progress', 'submitted', 'name', 'outcome'], true)) $sort = 'progress';

$filtered = [];
if (!$detail) {
    foreach ($attempts as $a) {
        if ($stageFilter !== '' && $a['_stage'] !== $stageFilter) continue;
        if ($search !== '') {
            $hay = strtolower(($a['first_name'] ?? '') . ' ' . ($a['last_name'] ?? '') . ' '
                . ($a['email'] ?? '') . ' ' . ($a['outcome_code'] ?? '') . ' ' . ($a['outcome_title'] ?? ''));
            if (strpos($hay, strtolower($search)) === false) continue;
        }
        $filtered[] = $a;
    }
    usort($filtered, function ($x, $y) use ($sort) {
        switch ($sort) {
            case 'name':      return strcmp(($x['first_name'] ?? '') . ' ' . ($x['last_name'] ?? ''),
                                            ($y['first_name'] ?? '') . ' ' . ($y['last_name'] ?? ''));
            case 'submitted': return strcmp((string)($y['submitted_at'] ?? ''), (string)($x['submitted_at'] ?? ''));
            case 'outcome':   return strcmp((string)($x['outcome_code'] ?? ''), (string)($y['outcome_code'] ?? ''));
            case 'progress':
            default:          return $x['_progress']['pct'] <=> $y['_progress']['pct'];
        }
    });
}

require __DIR__ . '/_layout_start.php';
?>

<style>
.progress-summary{display:grid;grid-template-columns:repeat(5,1fr);gap:14px;margin:6px 0 20px}
.progress-summary a{display:block;padding:16px 18px;border-radius:16px;background:#fff;border:1px solid rgba(127,127,127,.15);text-decoration:none;color:inherit;transition:all .18s ease}
.progress-summary a:hover{transform:translateY(-2px);box-shadow:0 8px 24px rgba(0,0,0,.06)}
.progress-summary a.active{border-color:#4f46e5;box-shadow:0 0 0 3px rgba(79,70,229,.14)}
.progress-summary strong{display:block;font-size:26px;line-height:1.1}
.progress-summary span{display:block;margin-top:4px;font-size:12px;opacity:.65}
.progress-summary small{display:block;margin-top:2px;font-size:10px;opacity:.45;letter-spacing:.03em;text-transform:uppercase}

.progress-filter{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:16px;align-items:center}
.progress-filter input,.progress-filter select{padding:9px 12px;border-radius:10px;border:1px solid rgba(127,127,127,.25);background:transparent;font-size:13px;color:inherit}
.progress-filter .btn{padding:9px 16px;border:0;border-radius:10px;background:#4f46e5;color:#fff;font-weight:700;font-size:13px;cursor:pointer}

.progress-list{display:flex;flex-direction:column}
.progress-row{display:grid;grid-template-columns:minmax(0,1fr) 220px 130px;gap:18px;padding:16px 6px;border-bottom:1px solid rgba(127,127,127,.12);align-items:center;color:inherit;text-decoration:none;transition:background .15s ease}
.progress-row:hover{background:rgba(79,70,229,.05)}
.progress-row__name{font-weight:700;font-size:15px}
.progress-row__outcome{font-size:12px;opacity:.68;margin-top:3px}
.progress-row__meta{font-size:11px;opacity:.55;margin-top:6px;display:flex;gap:12px;flex-wrap:wrap}
.progress-bar{height:8px;border-radius:4px;background:rgba(127,127,127,.15);overflow:hidden}
.progress-bar>span{display:block;height:100%;border-radius:4px;transition:width .4s ease}
.progress-bar__label{font-size:11px;margin-top:6px;display:flex;justify-content:space-between;opacity:.7}
.progress-badge{display:inline-block;padding:5px 11px;border-radius:99px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.03em;text-align:center}
.progress-badge--in_progress{background:rgba(37,99,235,.12);color:#2563eb}
.progress-badge--follow_up  {background:rgba(245,158,11,.16);color:#b45309}
.progress-badge--ready      {background:rgba(79,70,229,.12);color:#4f46e5}
.progress-badge--complete   {background:rgba(16,185,129,.12);color:#059669}

.progress-stages{display:flex;flex-direction:column;gap:10px;margin-top:18px}
.progress-stage{display:flex;align-items:flex-start;gap:12px;padding:13px 15px;border-radius:12px;background:rgba(127,127,127,.05)}
.progress-stage.done{background:rgba(16,185,129,.08)}
.progress-stage__icon{width:26px;height:26px;flex:0 0 26px;border-radius:50%;display:grid;place-items:center;background:rgba(127,127,127,.18);color:#64748b;font-size:11px;font-weight:800}
.progress-stage.done .progress-stage__icon{background:#10b981;color:#fff}
.progress-stage__label{font-weight:700;font-size:14px}
.progress-stage__detail{font-size:12px;opacity:.7;margin-top:2px}

.progress-outstanding{margin-top:22px}
.progress-outstanding h4{margin:0 0 10px;font-size:14px;letter-spacing:.03em;text-transform:uppercase;opacity:.7}
.progress-outstanding__item{display:flex;align-items:center;gap:12px;padding:13px 15px;border-radius:12px;margin-bottom:8px}
.progress-outstanding__item.high  {background:rgba(239,68,68,.08);border-left:3px solid #ef4444}
.progress-outstanding__item.medium{background:rgba(245,158,11,.1);border-left:3px solid #f59e0b}
.progress-outstanding__item.low   {background:rgba(37,99,235,.06);border-left:3px solid #2563eb}
.progress-outstanding__item i{opacity:.7;font-size:15px}
.progress-outstanding__body{flex:1;min-width:0;font-size:13px}
.progress-outstanding__item a{font-size:12px;font-weight:700;color:#4f46e5;text-decoration:none;white-space:nowrap}
.progress-outstanding__item.follow{background-image:linear-gradient(transparent,transparent)}
.progress-outstanding__flag{font-size:10px;padding:2px 7px;border-radius:99px;background:rgba(245,158,11,.2);color:#b45309;font-weight:700;margin-left:6px}

.progress-detail__header{display:flex;align-items:flex-start;justify-content:space-between;gap:18px;margin-bottom:18px}
.progress-detail__avatar{width:54px;height:54px;flex:0 0 54px;border-radius:50%;display:grid;place-items:center;background:rgba(79,70,229,.1);font-weight:800;font-size:14px;color:#4f46e5}
.progress-detail__bar{height:10px;border-radius:6px;background:rgba(127,127,127,.15);overflow:hidden;margin-top:10px}
.progress-detail__bar>span{display:block;height:100%;border-radius:6px}
.progress-detail__actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:20px}
.progress-detail__actions a,.progress-detail__actions button{padding:10px 16px;border-radius:10px;border:0;font-weight:700;font-size:13px;text-decoration:none;cursor:pointer}
.progress-detail__actions a.primary,.progress-detail__actions button.primary{background:#4f46e5;color:#fff}
.progress-detail__actions a.secondary,.progress-detail__actions button.secondary{background:rgba(127,127,127,.12);color:inherit}

.progress-empty{min-height:280px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:10px;text-align:center;opacity:.7}
.progress-empty i{font-size:34px;opacity:.5}

body.dark-mode .progress-summary a,
html[data-theme="dark"] .progress-summary a{background:#111827;border-color:rgba(255,255,255,.08)}

@media(max-width:900px){.progress-summary{grid-template-columns:repeat(2,1fr)}.progress-row{grid-template-columns:1fr;gap:10px}}
</style>

<?php if ($detail): /* ================================================== DETAIL VIEW */ ?>

    <?php
        $p   = $detail['_progress'];
        $barColor = [
            'complete'    => '#10b981',
            'follow_up'   => '#f59e0b',
            'ready'       => '#4f46e5',
            'in_progress' => '#2563eb',
        ][$detail['_stage']] ?? '#4f46e5';
        $f = trim((string)$detail['first_name']);
        $l = trim((string)$detail['last_name']);
        $name = trim($f.' '.$l) ?: 'Participant';
    ?>

    <a class="as-link" href="<?=url('assessor/progress.php')?>" style="display:inline-block;margin-bottom:14px">
        <i class="fas fa-arrow-left"></i> Back to Progress Tracker
    </a>

    <section class="as-card">
        <div class="progress-detail__header">
            <div style="display:flex;gap:14px;align-items:center">
                <div class="progress-detail__avatar"><?=e(as_initials($f,$l))?></div>
                <div>
                    <h3 style="margin:0"><?=e($name)?></h3>
                    <p style="margin:4px 0 0;font-size:13px;opacity:.65">
                        <?=e($detail['outcome_code'])?> · <?=e($detail['outcome_title'])?>
                        · Attempt <?=(int)$detail['attempt_number']?>
                    </p>
                </div>
            </div>
            <span class="progress-badge progress-badge--<?=e($detail['_stage'])?>">
                <?=e(str_replace('_',' ', $detail['_stage']))?>
            </span>
        </div>

        <div class="progress-detail__bar">
            <span style="width:<?=(int)$p['pct']?>%;background:<?=$barColor?>"></span>
        </div>
        <div class="progress-bar__label" style="margin-top:8px">
            <span>Overall completion</span>
            <strong><?=(int)$p['pct']?>%</strong>
        </div>

        <div class="progress-stages">
            <?php foreach ($p['stages'] as $k => $st): ?>
                <div class="progress-stage <?=$st['done']?'done':''?>">
                    <div class="progress-stage__icon">
                        <?=$st['done'] ? '<i class="fas fa-check"></i>' : '<i class="fas fa-minus"></i>'?>
                    </div>
                    <div>
                        <div class="progress-stage__label"><?=e($st['label'])?></div>
                        <div class="progress-stage__detail"><?=e($st['detail'])?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if (!empty($detail['_outstanding'])): ?>
            <div class="progress-outstanding">
                <h4><i class="fas fa-triangle-exclamation"></i> Outstanding requirements</h4>
                <?php foreach ($detail['_outstanding'] as $item): ?>
                    <div class="progress-outstanding__item <?=e($item['severity'])?>">
                        <i class="fas <?=$item['follow']
                            ? 'fa-user-clock'
                            : 'fa-circle-info'?>"></i>
                        <div class="progress-outstanding__body">
                            <?=e($item['text'])?>
                            <?php if ($item['follow']): ?>
                                <span class="progress-outstanding__flag">Follow-up</span>
                            <?php endif; ?>
                        </div>
                        <a href="<?=e($item['url'])?>"><?=e($item['action'])?> <i class="fas fa-arrow-right"></i></a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="progress-detail__actions">
            <a class="primary" href="<?=url('assessor/review_assessment.php?id='.(int)$detail['attempt_id'])?>">
                <i class="fas fa-clipboard-check"></i> Open assessment
            </a>
            <a class="secondary" href="<?=url('assessor/rubric_score.php?attempt='.(int)$detail['attempt_id'])?>">
                <i class="fas fa-star-half-stroke"></i> Scoring
            </a>
            <a class="secondary" href="<?=url('assessor/evidence.php')?>">
                <i class="fas fa-fingerprint"></i> Evidence
            </a>
            <a class="secondary" href="<?=url('assessor/documents.php')?>">
                <i class="fas fa-file-shield"></i> Documents
            </a>
        </div>
    </section>

<?php else: /* ================================================== LIST VIEW */ ?>

    <div class="progress-summary">
        <a href="<?=url('assessor/progress.php')?>" class="<?=$stageFilter===''?'active':''?>">
            <strong><?=number_format(count($attempts))?></strong>
            <span>All assessments</span>
            <small>Total assigned</small>
        </a>
        <a href="<?=url('assessor/progress.php?stage=in_progress')?>" class="<?=$stageFilter==='in_progress'?'active':''?>">
            <strong><?=number_format($summary['in_progress'])?></strong>
            <span>In progress</span>
            <small>Being assessed</small>
        </a>
        <a href="<?=url('assessor/progress.php?stage=follow_up')?>" class="<?=$stageFilter==='follow_up'?'active':''?>">
            <strong><?=number_format($summary['follow_up'])?></strong>
            <span>Needs follow-up</span>
            <small>Candidate action</small>
        </a>
        <a href="<?=url('assessor/progress.php?stage=ready')?>" class="<?=$stageFilter==='ready'?'active':''?>">
            <strong><?=number_format($summary['ready'])?></strong>
            <span>Ready to finalise</span>
            <small>Awaiting moderation</small>
        </a>
        <a href="<?=url('assessor/progress.php?stage=complete')?>" class="<?=$stageFilter==='complete'?'active':''?>">
            <strong><?=number_format($summary['complete'])?></strong>
            <span>Complete</span>
            <small>Fully approved</small>
        </a>
    </div>

    <form class="progress-filter" method="get" action="<?=url('assessor/progress.php')?>">
        <?php if ($stageFilter !== ''): ?>
            <input type="hidden" name="stage" value="<?=e($stageFilter)?>">
        <?php endif; ?>
        <input type="text" name="q" value="<?=e($search)?>" placeholder="Search candidate, outcome, email…" style="min-width:260px">
        <select name="sort" onchange="this.form.submit()">
            <option value="progress"  <?=$sort==='progress'?'selected':''?>>Sort: Least progressed first</option>
            <option value="submitted" <?=$sort==='submitted'?'selected':''?>>Sort: Most recently submitted</option>
            <option value="name"      <?=$sort==='name'?'selected':''?>>Sort: Candidate name</option>
            <option value="outcome"   <?=$sort==='outcome'?'selected':''?>>Sort: Outcome</option>
        </select>
        <button type="submit" class="btn"><i class="fas fa-filter"></i> Apply</button>
        <?php if ($stageFilter !== '' || $search !== ''): ?>
            <a href="<?=url('assessor/progress.php')?>" class="as-link">Clear</a>
        <?php endif; ?>
    </form>

    <section class="as-card">
        <div class="as-card__header">
            <div>
                <h3>Assessment progress</h3>
                <p><?=number_format(count($filtered))?> record(s). Click a row for the full progress breakdown.</p>
            </div>
        </div>

        <?php if (!$filtered): ?>
            <div class="progress-empty">
                <i class="fas fa-inbox"></i>
                <strong>No assessments match the current filter</strong>
                <span>Adjust the stage or search to see more.</span>
            </div>
        <?php else: ?>
            <div class="progress-list">
                <?php foreach ($filtered as $a):
                    $p = $a['_progress'];
                    $barColor = [
                        'complete'    => '#10b981',
                        'follow_up'   => '#f59e0b',
                        'ready'       => '#4f46e5',
                        'in_progress' => '#2563eb',
                    ][$a['_stage']];
                    $f = trim((string)$a['first_name']);
                    $l = trim((string)$a['last_name']);
                    $name = trim($f.' '.$l) ?: 'Participant';
                ?>
                    <a class="progress-row" href="<?=url('assessor/progress.php?id='.(int)$a['attempt_id'])?>">
                        <div class="progress-row__info">
                            <div class="progress-row__name"><?=e($name)?></div>
                            <div class="progress-row__outcome">
                                <?=e($a['outcome_code'])?> · <?=e($a['outcome_title'])?>
                            </div>
                            <div class="progress-row__meta">
                                <span><i class="fas fa-rotate"></i> Attempt <?=(int)$a['attempt_number']?></span>
                                <?php if (!empty($a['submitted_at'])): ?>
                                    <span><i class="fas fa-clock"></i> Submitted <?=e(as_datetime($a['submitted_at']))?></span>
                                <?php endif; ?>
                                <?php if (!empty($a['_outstanding'])): ?>
                                    <span><i class="fas fa-triangle-exclamation"></i>
                                        <?=count($a['_outstanding'])?> outstanding
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div>
                            <div class="progress-bar">
                                <span style="width:<?=(int)$p['pct']?>%;background:<?=$barColor?>"></span>
                            </div>
                            <div class="progress-bar__label">
                                <span>Progress</span><strong><?=(int)$p['pct']?>%</strong>
                            </div>
                        </div>
                        <div style="text-align:right">
                            <span class="progress-badge progress-badge--<?=e($a['_stage'])?>">
                                <?=e(str_replace('_',' ', $a['_stage']))?>
                            </span>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

<?php endif; ?>

<?php require __DIR__ . '/_layout_end.php'; ?>