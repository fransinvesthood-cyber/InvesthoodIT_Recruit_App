<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('assessor');
$user=current_user(); $flashes=render_flashes(); $currentPage='dashboard'; $pageTitle='Assessor Dashboard';
require_once __DIR__.'/_helpers.php';
$conn=Database::getConnection();
$assessorId=(int)($user['id']??$user['user_id']??0);
if($assessorId<=0){http_response_code(403);exit('Invalid Assessor account.');}

$stats=['assigned'=>0,'pending'=>0,'competent'=>0,'nyc'=>0,'moderation'=>0];
$queue=[];
$modalData=['assigned'=>[],'pending'=>[],'competent'=>[],'nyc'=>[],'moderation'=>[]];

if(as_has_table($conn,'assessment_attempts')){
    $s=$conn->prepare("SELECT COUNT(*) assigned, COALESCE(SUM(status IN ('submitted','in_review')),0) pending, COALESCE(SUM(assessor_result='competent'),0) competent, COALESCE(SUM(assessor_result='not_yet_competent'),0) nyc, COALESCE(SUM(moderation_status='pending' AND status='awaiting_moderation'),0) moderation FROM assessment_attempts WHERE assessor_id=?");
    if(!$s) throw new RuntimeException('Statistics query failed: '.$conn->error);
    $s->bind_param('i',$assessorId); $s->execute(); $r=$s->get_result()->fetch_assoc()?:[];
    foreach($stats as $k=>$v){$stats[$k]=(int)($r[$k]??0);} $s->close();

    $s=$conn->prepare("SELECT aa.id attempt_id,aa.attempt_number,aa.status,aa.submitted_at,u.first_name,u.last_name,u.email,ao.code outcome_code,ao.title outcome_title FROM assessment_attempts aa JOIN users u ON u.id=aa.participant_id JOIN assessment_outcomes ao ON ao.id=aa.outcome_id WHERE aa.assessor_id=? AND aa.status IN ('submitted','in_review') ORDER BY CASE WHEN aa.status='submitted' THEN 0 ELSE 1 END,aa.submitted_at ASC,aa.id ASC LIMIT 6");
    if(!$s) throw new RuntimeException('Queue query failed: '.$conn->error);
    $s->bind_param('i',$assessorId); $s->execute(); $res=$s->get_result(); while($x=$res->fetch_assoc())$queue[]=$x; $s->close();

    /* -----------------------------------------------------------------
     * Build the attempt column list from the real table schema so that
     * optional columns (e.g. final_approved_at) can never break the page.
     * -------------------------------------------------------------- */
    $attemptCols = [];
    if ($r0 = $conn->query("SELECT * FROM assessment_attempts LIMIT 0")) {
        foreach ($r0->fetch_fields() as $f) {
            $attemptCols[strtolower($f->name)] = true;
        }
        $r0->free();
    }

    $col = static function (string $name, ?string $alias = null) use ($attemptCols): string {
        $alias = $alias ?? $name;
        return isset($attemptCols[strtolower($name)])
            ? "aa.`{$name}` AS `{$alias}`"
            : "NULL AS `{$alias}`";
    };

    $selectList = implode(",\n           ", [
        $col('id', 'attempt_id'), $col('participant_id'), $col('outcome_id'), $col('attempt_number'),
        $col('assessor_id'), $col('moderator_id'), $col('status'), $col('assessor_result'),
        $col('moderation_status'), $col('moderator_result'), $col('submitted_at'), $col('assessed_at'),
        $col('moderated_at'), $col('final_approved_at'), $col('created_at'), $col('updated_at'),
    ]);

    $base = "SELECT {$selectList},
                    u.first_name, u.last_name, u.email,
                    ao.code AS outcome_code, ao.title AS outcome_title
               FROM assessment_attempts aa
               JOIN users u  ON u.id  = aa.participant_id
               JOIN assessment_outcomes ao ON ao.id = aa.outcome_id
              WHERE aa.assessor_id = ? ";

    /* ORDER BY fragments that tolerate missing timestamp columns */
    $bySubmitted = isset($attemptCols['submitted_at'])
        ? "CASE WHEN aa.status='submitted' THEN 0 ELSE 1 END, aa.submitted_at ASC"
        : "CASE WHEN aa.status='submitted' THEN 0 ELSE 1 END";
    $byAssessed = isset($attemptCols['assessed_at']) ? "aa.assessed_at DESC" : "aa.id DESC";
    $byCreated  = isset($attemptCols['created_at'])  ? "aa.created_at DESC"  : "aa.id DESC";

    $parts = [
        'assigned'   => "ORDER BY {$byCreated}, aa.id DESC LIMIT 100",
        'pending'    => "AND aa.status IN ('submitted','in_review') ORDER BY {$bySubmitted}, aa.id ASC LIMIT 100",
        'competent'  => "AND aa.assessor_result='competent' ORDER BY {$byAssessed}, aa.id DESC LIMIT 100",
        'nyc'        => "AND aa.assessor_result='not_yet_competent' ORDER BY {$byAssessed}, aa.id DESC LIMIT 100",
        'moderation' => "AND aa.moderation_status='pending' AND aa.status='awaiting_moderation' ORDER BY {$byAssessed}, aa.id DESC LIMIT 100",
    ];

    foreach ($parts as $k => $suffix) {
        $s = $conn->prepare($base . $suffix);
        if (!$s) throw new RuntimeException('Modal query failed: ' . $conn->error);
        $s->bind_param('i', $assessorId);
        $s->execute();
        $res = $s->get_result();
        while ($x = $res->fetch_assoc()) $modalData[$k][] = $x;
        $s->close();
    }
}

/* -------------------------------------------------------------------------
 * Document verification snapshot (added in Step 5)
 * ---------------------------------------------------------------------- */
$docStats = ['pending'=>0,'outstanding'=>0,'verified'=>0,'rejected'=>0];
if (as_has_table($conn, 'candidate_documents')) {
    $res = $conn->query(
        "SELECT COALESCE(SUM(status='pending'),0)     pending,
                COALESCE(SUM(status='outstanding'),0) outstanding,
                COALESCE(SUM(status='verified'),0)    verified,
                COALESCE(SUM(status='rejected'),0)    rejected
           FROM candidate_documents"
    );
    if ($res) {
        $row = $res->fetch_assoc() ?: [];
        foreach ($docStats as $k => $_) $docStats[$k] = (int)($row[$k] ?? 0);
    }
}

/* -------------------------------------------------------------------------
 * Evidence & competency verification snapshot (Evidence module)
 * ---------------------------------------------------------------------- */
$evStats = ['pending'=>0,'needs_more'=>0,'rejected'=>0,'verified'=>0];
if (as_has_table($conn, 'assessment_evidence')) {
    $es = $conn->prepare(
        "SELECT COALESCE(SUM(ae.status='pending'),0)     pending,
                COALESCE(SUM(ae.status='needs_more'),0)  needs_more,
                COALESCE(SUM(ae.status='rejected'),0)    rejected,
                COALESCE(SUM(ae.status='verified'),0)    verified
           FROM assessment_evidence ae
           JOIN assessment_attempts aa ON aa.id = ae.attempt_id
          WHERE aa.assessor_id = ?"
    );
    if ($es) {
        $es->bind_param('i', $assessorId);
        $es->execute();
        $r = $es->get_result()->fetch_assoc() ?: [];
        foreach ($evStats as $k => $_) $evStats[$k] = (int)($r[$k] ?? 0);
        $es->close();
    }
}

/* -------------------------------------------------------------------------
 * Assessment appeals snapshot (Appeals & Reassessment module)
 * ---------------------------------------------------------------------- */
$appealStats = [
    'assigned'   => 0,   // appeals assigned to me, currently open
    'unassigned' => 0,   // appeals in the shared pool awaiting claim
    'info'       => 0,   // appeals where I've requested more info
    'scheduled'  => 0,   // reassessments I've scheduled
    'closed'     => 0,   // my appeals closed (upheld/overturned/withdrawn/closed)
];
if (as_has_table($conn, 'assessment_appeals')) {
    $q = $conn->prepare(
        "SELECT
            COALESCE(SUM(assigned_assessor_id = ? AND status IN ('submitted','under_review')),0)      assigned,
            COALESCE(SUM(assigned_assessor_id IS NULL AND status = 'submitted'),0)                    unassigned,
            COALESCE(SUM(assigned_assessor_id = ? AND status = 'info_requested'),0)                   info,
            COALESCE(SUM(assigned_assessor_id = ? AND status = 'reassessment_scheduled'),0)           scheduled,
            COALESCE(SUM(assigned_assessor_id = ? AND status IN ('upheld','overturned','closed','withdrawn')),0) closed
           FROM assessment_appeals"
    );
    if ($q) {
        $q->bind_param('iiii', $assessorId, $assessorId, $assessorId, $assessorId);
        $q->execute();
        $r = $q->get_result()->fetch_assoc() ?: [];
        foreach ($appealStats as $k => $_) $appealStats[$k] = (int)($r[$k] ?? 0);
        $q->close();
    }
}
$appealOpenTotal = $appealStats['assigned'] + $appealStats['unassigned']
                 + $appealStats['info']     + $appealStats['scheduled'];

/* =========================================================================
 * Assessment progress snapshot (Progress Tracker module)
 * ====================================================================== */
$progressStats = ['total' => 0, 'follow_up' => 0, 'ready' => 0, 'complete' => 0];
if (as_has_table($conn, 'assessment_attempts')) {
    $colExists = static function (string $n) use ($conn): bool {
        if ($r = $conn->query("SELECT * FROM assessment_attempts LIMIT 0")) {
            foreach ($r->fetch_fields() as $f) {
                if (strtolower($f->name) === strtolower($n)) { $r->free(); return true; }
            }
            $r->free();
        }
        return false;
    };
    $hasFinal = $colExists('final_approved_at');
    $hasRes   = $colExists('assessor_result');

    $totalSql = "SELECT COUNT(*) c FROM assessment_attempts WHERE assessor_id = ?";
    if ($s = $conn->prepare($totalSql)) {
        $s->bind_param('i', $assessorId); $s->execute();
        $progressStats['total'] = (int)($s->get_result()->fetch_assoc()['c'] ?? 0);
        $s->close();
    }
    if ($hasFinal) {
        if ($s = $conn->prepare("SELECT COUNT(*) c FROM assessment_attempts WHERE assessor_id = ? AND final_approved_at IS NOT NULL")) {
            $s->bind_param('i', $assessorId); $s->execute();
            $progressStats['complete'] = (int)($s->get_result()->fetch_assoc()['c'] ?? 0);
            $s->close();
        }
    }
    if ($hasRes) {
        if ($s = $conn->prepare("SELECT COUNT(*) c FROM assessment_attempts WHERE assessor_id = ? AND assessor_result IS NOT NULL")) {
            $s->bind_param('i', $assessorId); $s->execute();
            $progressStats['ready'] = (int)($s->get_result()->fetch_assoc()['c'] ?? 0);
            $s->close();
        }
    }
    if (as_has_table($conn, 'assessment_evidence')) {
        if ($s = $conn->prepare("
            SELECT COUNT(DISTINCT aa.id) c
              FROM assessment_attempts aa
              JOIN assessment_evidence ae ON ae.attempt_id = aa.id
             WHERE aa.assessor_id = ?
               AND aa.status IN ('submitted','in_review')
               AND ae.status IN ('needs_more','rejected')")) {
            $s->bind_param('i', $assessorId); $s->execute();
            $progressStats['follow_up'] = (int)($s->get_result()->fetch_assoc()['c'] ?? 0);
            $s->close();
        }
    }
}

/* =========================================================================
 * NEW: Rubric & scoring snapshot (Rubric & Scoring Criteria module)
 * ====================================================================== */
$rubricStats = ['active' => 0, 'draft' => 0, 'scored' => 0, 'competent' => 0, 'nyc' => 0];
if (as_has_table($conn, 'assessment_rubrics')) {
    $res = $conn->query("SELECT COALESCE(SUM(status='active'),0) active,
                                COALESCE(SUM(status='draft'),0)  draft
                         FROM assessment_rubrics");
    if ($res && ($row = $res->fetch_assoc())) {
        $rubricStats['active'] = (int)($row['active'] ?? 0);
        $rubricStats['draft']  = (int)($row['draft']  ?? 0);
    }
}
if (as_has_table($conn, 'rubric_results') && as_has_table($conn, 'assessment_attempts')) {
    $st = $conn->prepare("SELECT COUNT(*) scored,
                                 COALESCE(SUM(rr.outcome='competent'),0)         competent,
                                 COALESCE(SUM(rr.outcome='not_yet_competent'),0) nyc
                          FROM rubric_results rr
                          JOIN assessment_attempts aa ON aa.id = rr.attempt_id
                          WHERE aa.assessor_id = ?");
    if ($st) {
        $st->bind_param('i', $assessorId);
        $st->execute();
        $row = $st->get_result()->fetch_assoc() ?: [];
        $rubricStats['scored']    = (int)($row['scored']    ?? 0);
        $rubricStats['competent'] = (int)($row['competent'] ?? 0);
        $rubricStats['nyc']       = (int)($row['nyc']       ?? 0);
        $st->close();
    }
}

/* =========================================================================
 * NEW: Assessor performance & quality snapshot (Analytics module)
 * ====================================================================== */
$analyticsStats = ['assessors'=>0,'open'=>0,'overdue'=>0,'team_pass'=>null,'avg_tat_h'=>null];
if (as_has_table($conn, 'assessment_attempts')) {
    // Team totals across the portal
    $res = $conn->query(
        "SELECT COUNT(DISTINCT assessor_id) assessors,
                COALESCE(SUM(status IN ('submitted','in_review')),0) open_pending
           FROM assessment_attempts"
    );
    if ($res && ($row = $res->fetch_assoc())) {
        $analyticsStats['assessors'] = (int)($row['assessors'] ?? 0);
        $analyticsStats['open']      = (int)($row['open_pending'] ?? 0);
    }
    $res = $conn->query(
        "SELECT COALESCE(SUM(assessor_result='competent'),0) comp,
                COALESCE(SUM(assessor_result='not_yet_competent'),0) nyc,
                AVG(CASE WHEN assessed_at IS NOT NULL AND submitted_at IS NOT NULL
                         THEN TIMESTAMPDIFF(SECOND, submitted_at, assessed_at) END) avg_s
           FROM assessment_attempts"
    );
    if ($res && ($row = $res->fetch_assoc())) {
        $c = (int)($row['comp'] ?? 0); $n = (int)($row['nyc'] ?? 0);
        $analyticsStats['team_pass'] = ($c + $n) > 0 ? ($c / ($c + $n)) * 100 : null;
        $analyticsStats['avg_tat_h'] = $row['avg_s'] !== null ? (float)$row['avg_s'] / 3600 : null;
    }
    $res = $conn->query(
        "SELECT COUNT(*) c FROM assessment_attempts
          WHERE status IN ('submitted','in_review')
            AND submitted_at IS NOT NULL
            AND TIMESTAMPDIFF(HOUR, submitted_at, NOW()) > 72"
    );
    if ($res && ($row = $res->fetch_assoc())) {
        $analyticsStats['overdue'] = (int)($row['c'] ?? 0);
    }
}

/* =========================================================================
 * NEW: Assessment integrity snapshot (Integrity & Irregularity Monitoring)
 * ====================================================================== */
$integrityStats = ['open'=>0,'escalated'=>0,'substantiated'=>0,'closed'=>0];
if (as_has_table($conn, 'assessment_irregularities')) {
    $iq = $conn->prepare(
        "SELECT COALESCE(SUM(status IN ('reported','under_investigation','evidence_pending')),0) open_count,
                COALESCE(SUM(status='escalated'),0)      escalated,
                COALESCE(SUM(status='substantiated'),0)  substantiated,
                COALESCE(SUM(status='closed'),0)         closed
           FROM assessment_irregularities
          WHERE assessor_id = ?"
    );
    if ($iq) {
        $iq->bind_param('i', $assessorId);
        $iq->execute();
        $row = $iq->get_result()->fetch_assoc() ?: [];
        foreach ($integrityStats as $k => $_) $integrityStats[$k] = (int)($row[$k] ?? 0);
        $iq->close();
    }
}

$first=trim((string)($user['first_name']??'Assessor'));
$defs=[
 'assigned'=>['label'=>'Assigned assessment attempts','icon'=>'fas fa-list-check','empty'=>'No assigned attempts'],
 'pending'=>['label'=>'Assessments awaiting your review','icon'=>'fas fa-hourglass-half','empty'=>'No assessments awaiting review'],
 'competent'=>['label'=>'Assessments marked competent','icon'=>'fas fa-circle-check','empty'=>'No competent assessments'],
 'nyc'=>['label'=>'Assessments marked not yet competent','icon'=>'fas fa-rotate-right','empty'=>'No not yet competent assessments'],
 'moderation'=>['label'=>'Assessments awaiting moderation','icon'=>'fas fa-shield-halved','empty'=>'Nothing awaiting moderation']
];
require __DIR__.'/_layout_start.php';
?>
<style>
.as-stat--interactive{cursor:pointer;transition:transform .18s ease,box-shadow .18s ease}.as-stat--interactive:hover{transform:translateY(-4px)}.as-stat--interactive:focus-visible{outline:3px solid currentColor;outline-offset:3px}.as-stat__hint{display:block;margin-top:5px;font-size:10px;opacity:.52}
.as-dashboard-modal{position:fixed;inset:0;z-index:99999;display:none;align-items:center;justify-content:center;padding:20px}.as-dashboard-modal.is-open{display:flex}.as-dashboard-modal__backdrop{position:absolute;inset:0;background:rgba(15,23,42,.72);backdrop-filter:blur(5px)}.as-dashboard-modal__dialog{position:relative;z-index:1;width:min(900px,100%);max-height:86vh;display:flex;flex-direction:column;overflow:hidden;border-radius:24px;background:#fff;box-shadow:0 30px 90px rgba(0,0,0,.3)}
.as-dashboard-modal__header{display:flex;align-items:flex-start;justify-content:space-between;gap:18px;padding:22px 24px 18px;border-bottom:1px solid rgba(127,127,127,.14)}.as-dashboard-modal__heading{display:flex;align-items:center;gap:13px}.as-dashboard-modal__icon{width:48px;height:48px;flex:0 0 48px;display:grid;place-items:center;border-radius:15px;background:rgba(79,70,229,.1);font-size:19px}.as-dashboard-modal__header h3{margin:0}.as-dashboard-modal__header p{margin:5px 0 0;font-size:13px;opacity:.65}.as-dashboard-modal__close{width:42px;height:42px;display:grid;place-items:center;border:0;border-radius:50%;background:rgba(127,127,127,.1);color:inherit;cursor:pointer}
.as-dashboard-modal__body{flex:1;overflow-y:auto;padding:20px 24px}.as-dashboard-panel{display:none}.as-dashboard-panel.is-active{display:block}.as-modal-summary{display:flex;align-items:center;justify-content:space-between;gap:15px;margin-bottom:15px;padding:14px 16px;border-radius:15px;background:rgba(127,127,127,.06)}.as-modal-summary strong{font-size:21px}.as-modal-summary span{display:block;margin-top:3px;font-size:12px;opacity:.65}
.as-modal-list{display:flex;flex-direction:column}.as-modal-assessment{display:flex;align-items:center;gap:14px;padding:15px 4px;border-bottom:1px solid rgba(127,127,127,.12);color:inherit;text-decoration:none}.as-modal-assessment__avatar{width:44px;height:44px;flex:0 0 44px;display:grid;place-items:center;border-radius:50%;background:rgba(79,70,229,.1);font-size:12px;font-weight:800}.as-modal-assessment__body{flex:1;min-width:0}.as-modal-assessment__top{display:flex;align-items:center;gap:8px;flex-wrap:wrap}.as-modal-assessment__body>span{display:block;margin-top:4px;font-size:12px;opacity:.68}.as-modal-assessment__meta{display:flex;flex-wrap:wrap;gap:12px;margin-top:7px;font-size:11px;opacity:.6}.as-modal-assessment__result{text-align:right}.as-modal-assessment__result span{display:block;margin-top:4px;font-size:11px;opacity:.6}.as-modal-empty{min-height:260px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:8px;text-align:center}.as-modal-empty i{font-size:32px;opacity:.45}.as-dashboard-modal__footer{display:flex;justify-content:flex-end;padding:14px 24px;border-top:1px solid rgba(127,127,127,.14)}.as-modal-close-btn{padding:10px 16px;border:0;border-radius:10px;background:rgba(127,127,127,.12);color:inherit;font-weight:700;cursor:pointer}
body.dark-mode .as-dashboard-modal__dialog,html[data-theme="dark"] .as-dashboard-modal__dialog{background:#111827;color:#f8fafc}body.as-dashboard-modal-open{overflow:hidden}@media(max-width:650px){.as-dashboard-modal{align-items:flex-end;padding:0}.as-dashboard-modal__dialog{width:100%;max-height:92vh;border-radius:22px 22px 0 0}.as-modal-assessment__result{display:none}}

/* Document verification card (added in Step 5) */
.doc-dash{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;padding:6px 4px 14px}
.doc-dash a{display:flex;flex-direction:column;gap:4px;padding:12px 14px;border-radius:14px;background:rgba(127,127,127,.05);text-decoration:none;color:inherit;transition:transform .15s ease,background .15s ease}
.doc-dash a:hover{transform:translateY(-2px);background:rgba(79,70,229,.08)}
.doc-dash strong{font-size:22px;line-height:1}
.doc-dash span{font-size:12px;opacity:.65}
@media(max-width:720px){.doc-dash{grid-template-columns:repeat(2,1fr)}}

/* Appeals card (Appeals module) */
.appeal-dash{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;padding:6px 4px 14px}
.appeal-dash a{display:flex;flex-direction:column;gap:4px;padding:12px 14px;border-radius:14px;background:rgba(127,127,127,.05);text-decoration:none;color:inherit;transition:transform .15s ease,background .15s ease;position:relative}
.appeal-dash a:hover{transform:translateY(-2px);background:rgba(79,70,229,.08)}
.appeal-dash strong{font-size:22px;line-height:1}
.appeal-dash span{font-size:12px;opacity:.65}
.appeal-dash__flag{position:absolute;top:10px;right:10px;width:8px;height:8px;border-radius:50%;background:#ef4444;box-shadow:0 0 0 3px rgba(239,68,68,.15)}
.appeal-note{margin-top:4px;font-size:12px;opacity:.7}
@media(max-width:720px){.appeal-dash{grid-template-columns:repeat(2,1fr)}}
</style>

<section class="as-hero"><div class="as-hero__content"><span class="as-hero__eyebrow"><i class="fas fa-award"></i> Quality Assessment Workspace</span><h2>Welcome back, <?=e($first?:'Assessor')?>.</h2><p>Review evidence against outcomes, record criterion-level decisions, provide clear feedback and maintain a complete audit trail for every assessment.</p><div class="as-hero__actions"><a class="as-btn as-btn--light" href="<?=url('assessor/assessments.php')?>"><i class="fas fa-clipboard-check"></i> Open Assessment Queue</a><a class="as-btn as-btn--glass" href="<?=url('assessor/decisions.php')?>"><i class="fas fa-gavel"></i> View My Decisions</a></div></div><div class="as-hero__visual"><div class="as-quality-orb"><div class="as-quality-orb__icon"><i class="fas fa-scale-balanced"></i></div><strong>Consistent</strong><span>Evidence-led assessment</span></div></div></section>

<section class="as-stats as-stats--5">
<?php $cards=[
'assigned'=>['Assigned Attempts','as-stat__icon--blue','fas fa-list-check'],
'pending'=>['Awaiting Review','as-stat__icon--orange','fas fa-hourglass-half'],
'competent'=>['Competent','as-stat__icon--green','fas fa-circle-check'],
'nyc'=>['Not Yet Competent','as-stat__icon--red','fas fa-rotate-right'],
'moderation'=>['Awaiting Moderation','as-stat__icon--purple','fas fa-shield-halved']]; ?>
<?php foreach($cards as $k=>$c): ?><article class="as-stat as-stat--interactive" role="button" tabindex="0" data-assessor-modal="<?=e($k)?>"><span class="as-stat__icon <?=e($c[1])?>"><i class="<?=e($c[2])?>"></i></span><strong><?=number_format($stats[$k])?></strong><span><?=e($c[0])?></span><small class="as-stat__hint">Click to view</small></article><?php endforeach; ?>
</section>

<div class="as-grid as-grid--main"><section class="as-card"><div class="as-card__header"><div><h3>Assessment Queue</h3><p>Submissions requiring your assessment.</p></div><a class="as-link" href="<?=url('assessor/assessments.php')?>">View all <i class="fas fa-arrow-right"></i></a></div>
<?php if(!$queue): ?><div class="as-empty"><div class="as-empty__icon"><i class="fas fa-clipboard-check"></i></div><strong>No assessments waiting</strong><span>New assigned submissions will appear here.</span></div><?php else: ?><div class="as-queue"><?php foreach($queue as $x): $f=trim((string)$x['first_name']);$l=trim((string)$x['last_name']); ?><a class="as-queue-item" href="<?=url('assessor/review_assessment.php?id='.(int)$x['attempt_id'])?>"><div class="as-avatar"><?=e(as_initials($f,$l))?></div><div class="as-queue-item__body"><div class="as-queue-item__top"><strong><?=e(trim($f.' '.$l)?:'Participant')?></strong><span class="as-status as-status--<?=e(as_class($x['status']))?>"><?=e(as_label($x['status']))?></span></div><span class="as-queue-item__outcome"><?=e($x['outcome_code'])?> · <?=e($x['outcome_title'])?></span><div class="as-queue-item__meta"><span><i class="fas fa-rotate"></i> Attempt <?=(int)$x['attempt_number']?></span><?php if(!empty($x['submitted_at'])):?><span><i class="fas fa-clock"></i> <?=e(as_datetime($x['submitted_at']))?></span><?php endif;?></div></div><i class="fas fa-chevron-right as-queue-item__arrow"></i></a><?php endforeach;?></div><?php endif;?></section>
<section class="as-card"><div class="as-card__header"><div><h3>Assessment Principles</h3><p>Your audit and quality safeguards.</p></div></div><div class="as-principles"><div class="as-principle"><span class="as-principle__icon as-principle__icon--blue"><i class="fas fa-list-check"></i></span><div><strong>Criterion-level decisions</strong><span>Record result and feedback against every criterion.</span></div></div><div class="as-principle"><span class="as-principle__icon as-principle__icon--purple"><i class="fas fa-shield-halved"></i></span><div><strong>Moderation segregation</strong><span>An assessor cannot moderate their own assessment.</span></div></div><div class="as-principle"><span class="as-principle__icon as-principle__icon--green"><i class="fas fa-chart-line"></i></span><div><strong>Approved progress only</strong><span>Participant progress changes only after final approval.</span></div></div></div></section></div>

<!-- ===================================================================
     Document verification card 
     =================================================================== -->
<section class="as-card" style="margin-top:18px">
  <div class="as-card__header">
    <div>
      <h3>Document verification</h3>
      <p>Supporting documents submitted by candidates and awaiting your review.</p>
    </div>
    <a class="as-link" href="<?=url('assessor/documents.php')?>">Open queue <i class="fas fa-arrow-right"></i></a>
  </div>
  <div class="doc-dash">
    <a href="<?=url('assessor/documents.php?status=pending')?>">
      <strong><?=number_format($docStats['pending'])?></strong>
      <span><i class="fas fa-hourglass-half"></i> Pending review</span>
    </a>
    <a href="<?=url('assessor/documents.php?status=outstanding')?>">
      <strong><?=number_format($docStats['outstanding'])?></strong>
      <span><i class="fas fa-triangle-exclamation"></i> Outstanding</span>
    </a>
    <a href="<?=url('assessor/documents.php?status=rejected')?>">
      <strong><?=number_format($docStats['rejected'])?></strong>
      <span><i class="fas fa-circle-xmark"></i> Rejected</span>
    </a>
    <a href="<?=url('assessor/documents.php?status=verified')?>">
      <strong><?=number_format($docStats['verified'])?></strong>
      <span><i class="fas fa-circle-check"></i> Verified</span>
    </a>
  </div>
</section>

<!-- ===================================================================
     Evidence & competency verification card (Evidence module)
     =================================================================== -->
<section class="as-card" style="margin-top:18px">
  <div class="as-card__header">
    <div>
      <h3>Evidence &amp; verification</h3>
      <p>Candidate evidence captured against your assessment attempts and its verification state.</p>
    </div>
    <a class="as-link" href="<?=url('assessor/evidence.php')?>">Open queue <i class="fas fa-arrow-right"></i></a>
  </div>
  <div class="doc-dash">
    <a href="<?=url('assessor/evidence.php?status=pending')?>">
      <strong><?=number_format($evStats['pending'])?></strong>
      <span><i class="fas fa-hourglass-half"></i> Pending review</span>
    </a>
    <a href="<?=url('assessor/evidence.php?status=needs_more')?>">
      <strong><?=number_format($evStats['needs_more'])?></strong>
      <span><i class="fas fa-circle-info"></i> Needs more info</span>
    </a>
    <a href="<?=url('assessor/evidence.php?status=rejected')?>">
      <strong><?=number_format($evStats['rejected'])?></strong>
      <span><i class="fas fa-circle-xmark"></i> Rejected</span>
    </a>
    <a href="<?=url('assessor/evidence.php?status=verified')?>">
      <strong><?=number_format($evStats['verified'])?></strong>
      <span><i class="fas fa-circle-check"></i> Verified</span>
    </a>
  </div>
</section>

<!-- ===================================================================
     Assessment appeals card (Appeals & Reassessment module)
     =================================================================== -->
<section class="as-card" style="margin-top:18px">
  <div class="as-card__header">
    <div>
      <h3>Assessment appeals</h3>
      <p>Challenges to assessment outcomes that you are reviewing, plus unclaimed appeals in the shared pool.</p>
    </div>
    <a class="as-link" href="<?=url('assessor/appeals.php')?>">Open queue <i class="fas fa-arrow-right"></i></a>
  </div>
  <?php if ($appealOpenTotal === 0): ?>
    <div class="appeal-note"><i class="fas fa-circle-check"></i> Nothing awaiting your attention — you have no open appeals.</div>
  <?php endif; ?>
  <div class="appeal-dash">
    <a href="<?=url('assessor/appeals.php?tab=assigned')?>">
      <strong><?=number_format($appealStats['assigned'])?></strong>
      <span><i class="fas fa-user-check"></i> Assigned to me</span>
    </a>
    <a href="<?=url('assessor/appeals.php?tab=unassigned')?>">
      <?php if ($appealStats['unassigned'] > 0): ?><span class="appeal-dash__flag" aria-hidden="true"></span><?php endif; ?>
      <strong><?=number_format($appealStats['unassigned'])?></strong>
      <span><i class="fas fa-inbox"></i> Unassigned</span>
    </a>
    <a href="<?=url('assessor/appeals.php?tab=info')?>">
      <strong><?=number_format($appealStats['info'])?></strong>
      <span><i class="fas fa-circle-info"></i> Info requested</span>
    </a>
    <a href="<?=url('assessor/appeals.php?tab=scheduled')?>">
      <strong><?=number_format($appealStats['scheduled'])?></strong>
      <span><i class="fas fa-calendar-plus"></i> Reassessments</span>
    </a>
  </div>
  <div class="appeal-note">
    <i class="fas fa-shield-halved"></i> You cannot review an appeal against your own original decision.
    <?php if ($appealStats['closed'] > 0): ?>
      · <a href="<?=url('assessor/appeals.php?tab=closed')?>" style="color:inherit;text-decoration:underline">
        <?=number_format($appealStats['closed'])?> recently closed
      </a>
    <?php endif; ?>
  </div>
</section>

<!-- ===================================================================
     Assessment progress tracker card (Progress Tracker module)
     =================================================================== -->
<section class="as-card" style="margin-top:18px">
  <div class="as-card__header">
    <div>
      <h3>Assessment progress</h3>
      <p>Real-time visibility of candidates progressing through evidence, scoring and finalisation.</p>
    </div>
    <a class="as-link" href="<?=url('assessor/progress.php')?>">Open tracker <i class="fas fa-arrow-right"></i></a>
  </div>
  <div class="doc-dash">
    <a href="<?=url('assessor/progress.php?stage=in_progress')?>">
      <strong><?=number_format(max(0, $progressStats['total'] - $progressStats['ready'] - $progressStats['complete']))?></strong>
      <span><i class="fas fa-bars-progress"></i> In progress</span>
    </a>
    <a href="<?=url('assessor/progress.php?stage=follow_up')?>">
      <?php if ($progressStats['follow_up'] > 0): ?>
        <span class="appeal-dash__flag" aria-hidden="true"></span>
      <?php endif; ?>
      <strong><?=number_format($progressStats['follow_up'])?></strong>
      <span><i class="fas fa-user-clock"></i> Needing follow-up</span>
    </a>
    <a href="<?=url('assessor/progress.php?stage=ready')?>">
      <strong><?=number_format($progressStats['ready'])?></strong>
      <span><i class="fas fa-clipboard-check"></i> Ready to finalise</span>
    </a>
    <a href="<?=url('assessor/progress.php?stage=complete')?>">
      <strong><?=number_format($progressStats['complete'])?></strong>
      <span><i class="fas fa-circle-check"></i> Complete</span>
    </a>
  </div>
</section>

<!-- ===================================================================
     Rubric & scoring criteria card (Rubric module)
     =================================================================== -->
<section class="as-card" style="margin-top:18px">
  <div class="as-card__header">
    <div>
      <h3>Rubric &amp; scoring criteria</h3>
      <p>Standardised rubrics and how they affect the attempts assigned to you.</p>
    </div>
    <a class="as-link" href="<?=url('assessor/rubrics.php')?>">Open library <i class="fas fa-arrow-right"></i></a>
  </div>
  <div class="appeal-dash">
    <a href="<?=url('assessor/rubrics.php?status=active')?>">
      <strong><?=number_format($rubricStats['active'])?></strong>
      <span><i class="fas fa-circle-check"></i> Active rubrics</span>
    </a>
    <a href="<?=url('assessor/rubrics.php?status=draft')?>">
      <strong><?=number_format($rubricStats['draft'])?></strong>
      <span><i class="fas fa-pen-ruler"></i> Draft rubrics</span>
    </a>
    <a href="<?=url('assessor/rubric_score.php')?>">
      <strong><?=number_format($rubricStats['scored'])?></strong>
      <span><i class="fas fa-star-half-stroke"></i> Attempts scored</span>
    </a>
    <a href="<?=url('assessor/rubrics.php')?>">
      <strong><?=number_format($rubricStats['competent'])?> / <?=number_format($rubricStats['nyc'])?></strong>
      <span><i class="fas fa-scale-balanced"></i> Competent / NYC</span>
    </a>
  </div>
</section>

<!-- ===================================================================
     Team performance & quality analytics card (Analytics module)
     =================================================================== -->
<section class="as-card" style="margin-top:18px">
  <div class="as-card__header">
    <div>
      <h3>Team performance &amp; quality</h3>
      <p>Workload, turnaround and scoring pattern signals across the assessor team.</p>
    </div>
    <a class="as-link" href="<?=url('assessor/analytics.php')?>">Open analytics <i class="fas fa-arrow-right"></i></a>
  </div>
  <div class="appeal-dash">
    <a href="<?=url('assessor/analytics.php')?>">
      <strong><?=number_format($analyticsStats['assessors'])?></strong>
      <span><i class="fas fa-users"></i> Active assessors</span>
    </a>
    <a href="<?=url('assessor/analytics.php')?>">
      <strong><?=number_format($analyticsStats['open'])?></strong>
      <span><i class="fas fa-hourglass-half"></i> Team open pending</span>
    </a>
    <a href="<?=url('assessor/analytics.php')?>">
      <strong><?=number_format($analyticsStats['overdue'])?></strong>
      <span><i class="fas fa-triangle-exclamation"></i> Overdue (&gt; 3d)</span>
    </a>
    <a href="<?=url('assessor/analytics.php')?>">
      <strong><?=$analyticsStats['team_pass'] !== null ? number_format($analyticsStats['team_pass'], 1).'%' : '—'?></strong>
      <span><i class="fas fa-scale-balanced"></i> Team pass rate</span>
    </a>
  </div>
  <div class="appeal-note">
    <i class="fas fa-clock"></i>
    Average team turnaround:
    <strong><?=$analyticsStats['avg_tat_h'] !== null
        ? (function($h){ if($h<24) return number_format($h,1).'h'; return number_format($h/24,1).'d'; })($analyticsStats['avg_tat_h'])
        : '—'?></strong>
    · every metric is drill-down-able per assessor, programme and cohort.
  </div>
</section>

<!-- ===================================================================
     Assessment integrity & irregularities card
     =================================================================== -->
<section class="as-card" style="margin-top:18px">
  <div class="as-card__header">
    <div>
      <h3>Integrity &amp; irregularities</h3>
      <p>Suspected assessment misconduct you are investigating or have escalated for review.</p>
    </div>
    <a class="as-link" href="<?=url('assessor/integrity.php')?>">Open register <i class="fas fa-arrow-right"></i></a>
  </div>
  <?php if ($integrityStats['open'] === 0 && $integrityStats['escalated'] === 0 && $integrityStats['substantiated'] === 0 && $integrityStats['closed'] === 0): ?>
    <div class="appeal-note"><i class="fas fa-circle-check"></i> No irregularities recorded — your assessment environment is clean.</div>
  <?php endif; ?>
  <div class="appeal-dash">
    <a href="<?=url('assessor/integrity.php?status=under_investigation')?>">
      <strong><?=number_format($integrityStats['open'])?></strong>
      <span><i class="fas fa-hourglass-half"></i> Open investigations</span>
    </a>
    <a href="<?=url('assessor/integrity.php?status=escalated')?>">
      <?php if ($integrityStats['escalated'] > 0): ?><span class="appeal-dash__flag" aria-hidden="true"></span><?php endif; ?>
      <strong><?=number_format($integrityStats['escalated'])?></strong>
      <span><i class="fas fa-arrow-up-right-from-square"></i> Escalated</span>
    </a>
    <a href="<?=url('assessor/integrity.php?status=substantiated')?>">
      <strong><?=number_format($integrityStats['substantiated'])?></strong>
      <span><i class="fas fa-circle-exclamation"></i> Substantiated</span>
    </a>
    <a href="<?=url('assessor/integrity.php?status=closed')?>">
      <strong><?=number_format($integrityStats['closed'])?></strong>
      <span><i class="fas fa-lock"></i> Closed</span>
    </a>
  </div>
  <div class="appeal-note">
    <i class="fas fa-fingerprint"></i> Every irregularity report, evidence file and status change is retained in the audit trail.
    <?php if ($integrityStats['closed'] > 0): ?>
      · <a href="<?=url('assessor/integrity.php?status=closed')?>" style="color:inherit;text-decoration:underline">
        <?=number_format($integrityStats['closed'])?> resolved
      </a>
    <?php endif; ?>
  </div>
</section>

<div class="as-security"><i class="fas fa-fingerprint"></i><div><strong>Audit-ready assessment environment</strong><span>Every decision is designed to retain criterion, result, feedback, supporting evidence, attempt and assessor details.</span></div></div>

<div class="as-dashboard-modal" id="assessorDashboardModal" aria-hidden="true"><div class="as-dashboard-modal__backdrop" data-assessor-close></div><section class="as-dashboard-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="assessorDashboardModalTitle"><header class="as-dashboard-modal__header"><div class="as-dashboard-modal__heading"><span class="as-dashboard-modal__icon"><i class="fas fa-list-check" id="assessorDashboardModalIcon"></i></span><div><h3 id="assessorDashboardModalTitle">Assessment Details</h3><p id="assessorDashboardModalDescription">Assessment records assigned to you.</p></div></div><button type="button" class="as-dashboard-modal__close" data-assessor-close aria-label="Close"><i class="fas fa-xmark"></i></button></header><div class="as-dashboard-modal__body">
<?php foreach($defs as $k=>$d): ?><section class="as-dashboard-panel" data-assessor-panel="<?=e($k)?>"><div class="as-modal-summary"><div><strong><?=number_format($stats[$k])?></strong><span><?=e($d['label'])?></span></div><a class="as-btn as-btn--light" href="<?=url('assessor/assessments.php')?>"><i class="fas fa-clipboard-check"></i> Open Queue</a></div><?php if(!$modalData[$k]): ?><div class="as-modal-empty"><i class="<?=e($d['icon'])?>"></i><strong><?=e($d['empty'])?></strong><span>Relevant assessment records will appear here.</span></div><?php else:?><div class="as-modal-list"><?php foreach($modalData[$k] as $a): $f=trim((string)$a['first_name']);$l=trim((string)$a['last_name']);$name=trim($f.' '.$l)?:'Participant'; ?><a class="as-modal-assessment" href="<?=url('assessor/review_assessment.php?id='.(int)$a['attempt_id'])?>"><div class="as-modal-assessment__avatar"><?=e(as_initials($f,$l))?></div><div class="as-modal-assessment__body"><div class="as-modal-assessment__top"><strong><?=e($name)?></strong><span class="as-status as-status--<?=e(as_class($a['status']))?>"><?=e(as_label($a['status']))?></span></div><span><?=e($a['outcome_code'])?> · <?=e($a['outcome_title'])?></span><div class="as-modal-assessment__meta"><span><i class="fas fa-rotate"></i> Attempt <?=(int)$a['attempt_number']?></span><?php if(!empty($a['submitted_at'])):?><span><i class="fas fa-clock"></i> <?=e(as_datetime($a['submitted_at']))?></span><?php endif;?><?php if(!empty($a['email'])):?><span><i class="fas fa-envelope"></i> <?=e($a['email'])?></span><?php endif;?></div></div><div class="as-modal-assessment__result"><strong><?=!empty($a['assessor_result'])?e(as_label($a['assessor_result'])):'Pending'?></strong><?php if(!empty($a['moderation_status'])):?><span>Moderation: <?=e(as_label($a['moderation_status']))?></span><?php endif;?></div></a><?php endforeach;?></div><?php endif;?></section><?php endforeach;?>
</div><footer class="as-dashboard-modal__footer"><button type="button" class="as-modal-close-btn" data-assessor-close><i class="fas fa-xmark"></i> Close</button></footer></section></div>

<script>
document.addEventListener('DOMContentLoaded',function(){const modal=document.getElementById('assessorDashboardModal');if(!modal)return;const cards=document.querySelectorAll('[data-assessor-modal]'),panels=modal.querySelectorAll('[data-assessor-panel]'),closers=modal.querySelectorAll('[data-assessor-close]'),title=document.getElementById('assessorDashboardModalTitle'),desc=document.getElementById('assessorDashboardModalDescription'),icon=document.getElementById('assessorDashboardModalIcon');let last=null;const cfg={assigned:['Assigned Attempts','All assessment attempts assigned to you.','fas fa-list-check'],pending:['Awaiting Review','Submitted and in-review assessments requiring your attention.','fas fa-hourglass-half'],competent:['Competent','Assessment attempts you have marked competent.','fas fa-circle-check'],nyc:['Not Yet Competent','Assessment attempts marked not yet competent.','fas fa-rotate-right'],moderation:['Awaiting Moderation','Your assessed attempts currently awaiting moderation.','fas fa-shield-halved']};function openModal(type,trigger){if(!cfg[type])return;last=trigger;panels.forEach(p=>p.classList.toggle('is-active',p.dataset.assessorPanel===type));title.textContent=cfg[type][0];desc.textContent=cfg[type][1];icon.className=cfg[type][2];modal.classList.add('is-open');modal.setAttribute('aria-hidden','false');document.body.classList.add('as-dashboard-modal-open');const b=modal.querySelector('.as-dashboard-modal__close');if(b)b.focus()}function closeModal(){modal.classList.remove('is-open');modal.setAttribute('aria-hidden','true');document.body.classList.remove('as-dashboard-modal-open');panels.forEach(p=>p.classList.remove('is-active'));if(last)last.focus()}cards.forEach(c=>{c.addEventListener('click',()=>openModal(c.dataset.assessorModal,c));c.addEventListener('keydown',e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();openModal(c.dataset.assessorModal,c)}})});closers.forEach(b=>b.addEventListener('click',closeModal));document.addEventListener('keydown',e=>{if(e.key==='Escape'&&modal.classList.contains('is-open'))closeModal()})});
</script>
<?php require __DIR__.'/_layout_end.php'; ?>