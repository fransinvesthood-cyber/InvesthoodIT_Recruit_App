<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('assessor');

$user = current_user();
require_once __DIR__ . '/_helpers.php';

$currentPage = 'assessments';
$pageTitle   = 'Result Finalisation & Certification Readiness';
$flashes     = render_flashes();

$conn       = Database::getConnection();
$assessorId = (int)($user['id'] ?? $user['user_id'] ?? 0);
if ($assessorId <= 0) { http_response_code(403); exit('Invalid Assessor account.'); }

/**
 * Workflow switch
 * ---------------
 * true  = moderation must be approved before an assessor can finalise (segregation of duties).
 * false = assessor may finalise directly; finalisation records an approval stamp.
 */
$requireModerationApproval = false;

/* -------------------------------------------------------------------------
 * Schema capability probes (columns may differ between deployments)
 * ---------------------------------------------------------------------- */
if (!function_exists('as_has_column')) {
    function as_has_column($conn, string $table, string $column): bool
    {
        $table  = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        $column = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
        if ($table === '' || $column === '') return false;
        $res = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE '" . $conn->real_escape_string($column) . "'");
        if (!$res) return false;
        $exists = $res->num_rows > 0;
        $res->free();
        return $exists;
    }
}

$hasModerationStatus = as_has_column($conn, 'assessment_attempts', 'moderation_status');
$hasFinalisedAt      = as_has_column($conn, 'assessment_attempts', 'finalised_at');
$hasCertification    = as_has_column($conn, 'assessment_attempts', 'certification_ready');
$hasFinalNotes       = as_has_column($conn, 'assessment_attempts', 'finalisation_notes');
$hasFeedback         = as_has_column($conn, 'assessment_decisions', 'feedback');
$hasCriteriaTitle    = as_has_column($conn, 'assessment_criteria', 'title');

/* -------------------------------------------------------------------------
 * POST: finalise an assessment result
 * ---------------------------------------------------------------------- */
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'finalise') {
    $attemptId   = (int)($_POST['attempt_id'] ?? 0);
    $finalResult = (string)($_POST['final_result'] ?? '');
    $certReady   = (int)($_POST['certification_ready'] ?? 0) === 1 ? 1 : 0;
    $notes       = trim((string)($_POST['finalisation_notes'] ?? ''));

    $csrfOk = function_exists('csrf_verify') ? csrf_verify() : true;
    if (!$csrfOk) {
        $errors[] = 'Security token expired. Please reload the page and try again.';
    }

    $attempt = null;
    if (!$errors) {
        $stmt = $conn->prepare(
            "SELECT id, participant_id, outcome_id, attempt_number, status, assessor_id
             FROM assessment_attempts WHERE id = ? AND assessor_id = ?"
        );
        $stmt->bind_param('ii', $attemptId, $assessorId);
        $stmt->execute();
        $attempt = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$attempt) {
            $errors[] = 'Assessment not found or you do not have access to finalise it.';
        } elseif (($attempt['status'] ?? '') === 'final_approved') {
            $errors[] = 'This assessment has already been finalised.';
        }
    }

    $totalCriteria = 0;
    $assessed      = 0;
    $competent     = 0;

    if (!$errors) {
        $stmt = $conn->prepare(
            "SELECT COUNT(*) AS total FROM assessment_criteria WHERE outcome_id = ? AND is_active = 1"
        );
        $stmt->bind_param('i', $attempt['outcome_id']);
        $stmt->execute();
        $totalCriteria = (int)($stmt->get_result()->fetch_assoc()['total'] ?? 0);
        $stmt->close();

        $stmt = $conn->prepare(
            "SELECT COUNT(*) AS assessed, COALESCE(SUM(result = 'competent'), 0) AS competent
             FROM assessment_decisions WHERE attempt_id = ? AND assessor_id = ?"
        );
        $stmt->bind_param('ii', $attemptId, $assessorId);
        $stmt->execute();
        $agg = $stmt->get_result()->fetch_assoc() ?: ['assessed' => 0, 'competent' => 0];
        $stmt->close();

        $assessed  = (int)$agg['assessed'];
        $competent = (int)$agg['competent'];

        if (!in_array($finalResult, ['competent', 'not_yet_competent'], true)) {
            $errors[] = 'Select a valid final result (Competent or Not Yet Competent).';
        }
        if ($totalCriteria <= 0) {
            $errors[] = 'This outcome has no active criteria configured.';
        } elseif ($assessed !== $totalCriteria) {
            $errors[] = 'All active criteria must have a decision before the result can be finalised.';
        }
        if ($finalResult === 'competent' && $competent !== $totalCriteria) {
            $errors[] = 'A Competent result requires every criterion decision to be Competent.';
        }
        if ($certReady === 1 && $finalResult !== 'competent') {
            $errors[] = 'Certification readiness can only be granted for a Competent result.';
        }

        if ($hasModerationStatus && $requireModerationApproval) {
            $stmt = $conn->prepare("SELECT moderation_status FROM assessment_attempts WHERE id = ?");
            $stmt->bind_param('i', $attemptId);
            $stmt->execute();
            $mod = (string)($stmt->get_result()->fetch_assoc()['moderation_status'] ?? '');
            $stmt->close();
            if ($mod !== 'approved') {
                $errors[] = 'Moderation must be approved before this result can be finalised.';
            }
        }
    }

    if (!$errors) {
        $newStatus = $finalResult === 'competent' ? 'final_approved' : 'resubmission_required';

        $set    = "status = ?, assessor_result = ?, assessed_at = COALESCE(assessed_at, NOW())";
        $types  = 'ss';
        $params = [$newStatus, $finalResult];

        if ($hasFinalisedAt) {
            $set .= ", finalised_at = NOW()";
        }
        if ($hasCertification) {
            $set .= ", certification_ready = ?";
            $types .= 'i';
            $params[] = $certReady;
        }
        if ($hasFinalNotes) {
            $set .= ", finalisation_notes = ?";
            $types .= 's';
            $params[] = $notes;
        }
        if ($hasModerationStatus) {
            $set .= ", moderation_status = 'approved'";
        }

        $params[] = $attemptId;
        $params[] = $assessorId;
        $types   .= 'ii';

        $stmt = $conn->prepare("UPDATE assessment_attempts SET {$set} WHERE id = ? AND assessor_id = ?");
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $stmt->close();
        }

        as_activity(
            $conn,
            $assessorId,
            'assessment_result_finalised',
            'Finalised assessment result as ' . as_label($finalResult)
                . ($certReady ? ' and marked the candidate certification ready.' : ' (certification not yet ready).'),
            'assessment_attempt',
            $attemptId
        );

        as_flash(
            'success',
            'Assessment finalised. Result: ' . as_label($finalResult)
                . ' — Certification: ' . ($certReady ? 'Ready' : 'Not ready') . '.'
        );
        header('Location: ' . url('assessor/assessment.php?id=' . $attemptId));
        exit;
    }
}

/* -------------------------------------------------------------------------
 * Resolve view id (GET, or POST when re-rendering on validation error)
 * ---------------------------------------------------------------------- */
$viewId = (int)($_GET['id'] ?? 0);
if ($viewId <= 0 && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $viewId = (int)($_POST['attempt_id'] ?? 0);
}

/* -------------------------------------------------------------------------
 * Detail view
 * ---------------------------------------------------------------------- */
$viewAttempt   = null;
$viewCriteria  = [];
$viewReadiness = null;

if ($viewId > 0) {
    $stmt = $conn->prepare(
        "SELECT aa.*, u.first_name, u.last_name, u.email, u.id AS participant_id,
                ao.code AS outcome_code, ao.title AS outcome_title
         FROM assessment_attempts aa
         JOIN users u ON u.id = aa.participant_id
         JOIN assessment_outcomes ao ON ao.id = aa.outcome_id
         WHERE aa.id = ? AND aa.assessor_id = ?"
    );
    $stmt->bind_param('ii', $viewId, $assessorId);
    $stmt->execute();
    $viewAttempt = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($viewAttempt) {
        $feedbackSelect = $hasFeedback ? "COALESCE(ad.feedback, '')" : "''";
        $titleSelect    = $hasCriteriaTitle ? 'ac.title' : "CONCAT('Criterion #', ac.id)";

        $stmt = $conn->prepare(
            "SELECT ac.id, {$titleSelect} AS title,
                    COALESCE(ad.result, '') AS decision_result,
                    {$feedbackSelect} AS feedback
             FROM assessment_criteria ac
             LEFT JOIN assessment_decisions ad
                    ON ad.criterion_id = ac.id
                   AND ad.attempt_id   = ?
                   AND ad.assessor_id  = ?
             WHERE ac.outcome_id = ? AND ac.is_active = 1
             ORDER BY ac.id"
        );
        $stmt->bind_param('iii', $viewId, $assessorId, $viewAttempt['outcome_id']);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($c = $res->fetch_assoc()) { $viewCriteria[] = $c; }
        $stmt->close();

        $totalCriteria     = count($viewCriteria);
        $decidedCriteria   = 0;
        $competentCriteria = 0;
        foreach ($viewCriteria as $c) {
            if ($c['decision_result'] !== '')       $decidedCriteria++;
            if ($c['decision_result'] === 'competent') $competentCriteria++;
        }

        $moderationApproved = true;
        if ($hasModerationStatus) {
            $moderationApproved = in_array(
                (string)($viewAttempt['moderation_status'] ?? ''),
                ['approved', 'not_required'],
                true
            );
        }

        // Participant-level certification readiness (all attempts finalised & competent)
        $stmt = $conn->prepare(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(status = 'final_approved' AND assessor_result = 'competent'), 0) AS approved
             FROM assessment_attempts
             WHERE participant_id = ?"
        );
        $stmt->bind_param('i', $viewAttempt['participant_id']);
        $stmt->execute();
        $prog = $stmt->get_result()->fetch_assoc() ?: ['total' => 0, 'approved' => 0];
        $stmt->close();

        $alreadyFinal = ($viewAttempt['status'] ?? '') === 'final_approved';

        $viewReadiness = [
            'total_criteria'     => $totalCriteria,
            'decided_criteria'   => $decidedCriteria,
            'competent_criteria' => $competentCriteria,
            'all_decided'        => $totalCriteria > 0 && $decidedCriteria === $totalCriteria,
            'all_competent'      => $totalCriteria > 0 && $competentCriteria === $totalCriteria,
            'moderation_ok'      => $moderationApproved,
            'programme_total'    => (int)$prog['total'],
            'programme_approved' => (int)$prog['approved'],
            'programme_ready'    => (int)$prog['total'] > 0 && (int)$prog['approved'] === (int)$prog['total'],
            'can_finalise'       => $totalCriteria > 0
                                    && $decidedCriteria === $totalCriteria
                                    && (!$requireModerationApproval || $moderationApproved)
                                    && !$alreadyFinal,
            'already_final'      => $alreadyFinal,
        ];
    }
}

/* -------------------------------------------------------------------------
 * List view (finalisation queue)
 * ---------------------------------------------------------------------- */
$search = trim((string)($_GET['search'] ?? ''));
$status = trim((string)($_GET['status'] ?? ''));

$rows = [];
if (as_has_table($conn, 'assessment_attempts')) {
    $where  = ['aa.assessor_id = ?'];
    $params = [$assessorId];
    $types  = 'i';

    if ($search !== '') {
        $where[] = "(u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR ao.title LIKE ? OR ao.code LIKE ?)";
        $like = '%' . $search . '%';
        for ($i = 0; $i < 5; $i++) { $params[] = $like; $types .= 's'; }
    }
    if ($status !== '') {
        $where[] = 'aa.status = ?';
        $params[] = $status;
        $types .= 's';
    }

    $modSelect  = $hasModerationStatus ? 'aa.moderation_status' : 'NULL AS moderation_status';
    $finSelect  = $hasFinalisedAt      ? 'aa.finalised_at'      : 'NULL AS finalised_at';
    $certSelect = $hasCertification    ? 'aa.certification_ready' : 'NULL AS certification_ready';

    $sql = "SELECT aa.id AS attempt_id, aa.attempt_number, aa.status, aa.submitted_at, aa.assessed_at,
                   aa.assessor_result, {$modSelect}, {$finSelect}, {$certSelect},
                   u.id AS participant_id, u.first_name, u.last_name, u.email,
                   ao.code AS outcome_code, ao.title AS outcome_title,
                   (SELECT COUNT(*) FROM assessment_criteria ac
                     WHERE ac.outcome_id = ao.id AND ac.is_active = 1) AS criterion_count,
                   (SELECT COUNT(*) FROM assessment_decisions ad
                     WHERE ad.attempt_id = aa.id AND ad.assessor_id = aa.assessor_id) AS decision_count,
                   (SELECT COALESCE(SUM(ad2.result = 'competent'), 0) FROM assessment_decisions ad2
                     WHERE ad2.attempt_id = aa.id AND ad2.assessor_id = aa.assessor_id) AS competent_count
            FROM assessment_attempts aa
            JOIN users u ON u.id = aa.participant_id
            JOIN assessment_outcomes ao ON ao.id = aa.outcome_id
            WHERE " . implode(' AND ', $where) . "
              AND aa.status IN ('awaiting_moderation','final_approved','resubmission_required')
            ORDER BY CASE aa.status
                        WHEN 'awaiting_moderation' THEN 0
                        WHEN 'final_approved'      THEN 1
                        ELSE 2
                     END,
                     aa.submitted_at DESC";

    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($x = $res->fetch_assoc()) { $rows[] = $x; }
        $stmt->close();
    }
}

/* Participant-level certification readiness for the list */
$participantReadiness = [];
if ($rows) {
    $ids = array_values(array_unique(array_map(static fn($r) => (int)$r['participant_id'], $rows)));
    if ($ids) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $typesP       = str_repeat('i', count($ids));
        $stmt = $conn->prepare(
            "SELECT participant_id,
                    COUNT(*) AS total,
                    COALESCE(SUM(status = 'final_approved' AND assessor_result = 'competent'), 0) AS approved
             FROM assessment_attempts
             WHERE participant_id IN ({$placeholders})
             GROUP BY participant_id"
        );
        if ($stmt) {
            $stmt->bind_param($typesP, ...$ids);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($p = $res->fetch_assoc()) {
                $pid = (int)$p['participant_id'];
                $participantReadiness[$pid] = [
                    'total'    => (int)$p['total'],
                    'approved' => (int)$p['approved'],
                    'ready'    => (int)$p['total'] > 0 && (int)$p['approved'] === (int)$p['total'],
                ];
            }
            $stmt->close();
        }
    }
}

require __DIR__ . '/_layout_start.php';
?>

<style>
    .as-final-badge { display:inline-flex; align-items:center; gap:6px; padding:4px 10px; border-radius:999px; font-size:12px; font-weight:600; white-space:nowrap; }
    .as-final-badge--ready { background:#dcfce7; color:#166534; }
    .as-final-badge--progress { background:#fef3c7; color:#92400e; }
    .as-final-badge--locked { background:#e5e7eb; color:#374151; }
    .as-checklist { list-style:none; margin:0; padding:0; display:grid; gap:10px; }
    .as-checklist li { display:flex; align-items:flex-start; gap:10px; font-size:14px; color:#374151; }
    .as-checklist li i { margin-top:2px; }
    .as-checklist li.is-pass i { color:#16a34a; }
    .as-checklist li.is-fail i { color:#dc2626; }
    .as-checklist li.is-info i { color:#2563eb; }
    .as-checklist small { display:block; color:#6b7280; font-size:12px; margin-top:2px; }
    .as-final-panel { border:1px solid #e5e7eb; border-radius:10px; padding:18px; background:#fafafa; }
    .as-final-panel h4 { margin:0 0 12px; font-size:15px; }
    .as-final-summary { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:14px; }
    .as-final-summary div span { display:block; font-size:12px; text-transform:uppercase; letter-spacing:.4px; color:#6b7280; margin-bottom:4px; }
    .as-final-summary div strong { font-size:14px; color:#111827; }
    @media (max-width:720px){ .as-final-summary { grid-template-columns:1fr; } }
</style>

<div class="as-page-header">
    <div>
        <span class="as-page-header__eyebrow">Assessment Workflow</span>
        <h2>Result Finalisation &amp; Certification Readiness</h2>
        <p>Review completed assessments, verify that every requirement is satisfied, finalise candidate results and determine certification or programme completion readiness.</p>
    </div>
</div>

<?php if ($errors): ?>
    <div class="as-alert as-alert--danger" style="margin-bottom:18px;">
        <strong>Please correct the following:</strong>
        <ul style="margin:8px 0 0 18px;">
            <?php foreach ($errors as $err): ?>
                <li><?= e($err) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<?php if ($viewAttempt): ?>

    <!-- ============================ DETAIL VIEW ============================ -->
    <div class="as-card" style="margin-bottom:20px;">
        <div class="as-card__header">
            <div>
                <h3><?= e(trim($viewAttempt['first_name'] . ' ' . $viewAttempt['last_name']) ?: 'Participant') ?></h3>
                <p>
                    <?= e($viewAttempt['outcome_code']) ?> — <?= e($viewAttempt['outcome_title']) ?>
                    &nbsp;·&nbsp; Attempt #<?= (int)$viewAttempt['attempt_number'] ?>
                    &nbsp;·&nbsp; <span class="as-status as-status--<?= e(as_class($viewAttempt['status'])) ?>"><?= e(as_label($viewAttempt['status'])) ?></span>
                </p>
            </div>
            <a class="as-btn as-btn--secondary" href="<?= url('assessor/assessment.php') ?>">
                <i class="fas fa-arrow-left"></i> Back to finalisation queue
            </a>
        </div>
    </div>

    <?php if ($viewReadiness): ?>
        <div class="as-card" style="margin-bottom:20px;">
            <div class="as-card__header"><div><h3>Verification Checklist</h3><p>Every requirement must be satisfied before the result can be finalised.</p></div></div>
            <ul class="as-checklist">
                <li class="<?= $viewReadiness['all_decided'] ? 'is-pass' : 'is-fail' ?>">
                    <i class="fas <?= $viewReadiness['all_decided'] ? 'fa-circle-check' : 'fa-circle-xmark' ?>"></i>
                    <div>
                        All active criteria assessed
                        <small><?= (int)$viewReadiness['decided_criteria'] ?> of <?= (int)$viewReadiness['total_criteria'] ?> criteria have a decision recorded.</small>
                    </div>
                </li>
                <li class="<?= $viewReadiness['all_competent'] ? 'is-pass' : 'is-fail' ?>">
                    <i class="fas <?= $viewReadiness['all_competent'] ? 'fa-circle-check' : 'fa-circle-xmark' ?>"></i>
                    <div>
                        All criteria deemed competent
                        <small><?= (int)$viewReadiness['competent_criteria'] ?> of <?= (int)$viewReadiness['total_criteria'] ?> decisions are Competent.</small>
                    </div>
                </li>
                <?php if ($hasModerationStatus): ?>
                    <li class="<?= $viewReadiness['moderation_ok'] ? 'is-pass' : 'is-info' ?>">
                        <i class="fas <?= $viewReadiness['moderation_ok'] ? 'fa-circle-check' : 'fa-circle-info' ?>"></i>
                        <div>
                            Moderation status
                            <small>Current status: <?= e(as_label($viewAttempt['moderation_status'] ?? 'not set')) ?>
                                <?= $requireModerationApproval ? '— approval required before finalisation.' : '— finalisation records approval.' ?>
                            </small>
                        </div>
                    </li>
                <?php endif; ?>
                <li class="<?= $viewReadiness['already_final'] ? 'is-info' : 'is-pass' ?>">
                    <i class="fas <?= $viewReadiness['already_final'] ? 'fa-circle-info' : 'fa-circle-check' ?>"></i>
                    <div>
                        Attempt finalisation state
                        <small><?= $viewReadiness['already_final'] ? 'This attempt has already been finalised.' : 'This attempt has not yet been finalised.' ?></small>
                    </div>
                </li>
                <li class="<?= $viewReadiness['programme_ready'] ? 'is-pass' : 'is-info' ?>">
                    <i class="fas <?= $viewReadiness['programme_ready'] ? 'fa-circle-check' : 'fa-circle-info' ?>"></i>
                    <div>
                        Programme / certification readiness
                        <small><?= (int)$viewReadiness['programme_approved'] ?> of <?= (int)$viewReadiness['programme_total'] ?> outcome attempts are finalised and competent for this participant.</small>
                    </div>
                </li>
            </ul>
        </div>

        <div class="as-card" style="margin-bottom:20px;">
            <div class="as-card__header"><div><h3>Criterion Decisions</h3><p>Decisions captured by this assessor.</p></div></div>
            <?php if (!$viewCriteria): ?>
                <div class="as-empty"><div class="as-empty__icon"><i class="fas fa-list-check"></i></div><strong>No criteria configured</strong><span>This outcome has no active criteria.</span></div>
            <?php else: ?>
                <div class="as-table-wrap">
                    <table class="as-table">
                        <thead><tr><th>Criterion</th><th>Decision</th><th>Feedback</th></tr></thead>
                        <tbody>
                        <?php foreach ($viewCriteria as $c): ?>
                            <?php $dr = (string)$c['decision_result']; ?>
                            <tr>
                                <td><strong><?= e($c['title']) ?></strong></td>
                                <td>
                                    <?php if ($dr === ''): ?>
                                        <span class="as-status as-status--neutral">Not assessed</span>
                                    <?php else: ?>
                                        <span class="as-status as-status--<?= e(as_class($dr)) ?>"><?= e(as_label($dr)) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?= $c['feedback'] !== '' ? e($c['feedback']) : '<span class="as-muted">—</span>' ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <div class="as-card">
            <div class="as-card__header">
                <div>
                    <h3><?= $viewReadiness['already_final'] ? 'Finalised Result' : 'Finalise Result' ?></h3>
                    <p><?= $viewReadiness['already_final'] ? 'This result has been locked in.' : 'Confirm the final result and certification readiness.' ?></p>
                </div>
            </div>

            <?php if ($viewReadiness['already_final']): ?>
                <div class="as-final-panel">
                    <div class="as-final-summary">
                        <div><span>Final Result</span><strong><?= e(as_label($viewAttempt['assessor_result'] ?? '—')) ?></strong></div>
                        <div><span>Certification Readiness</span>
                            <strong>
                                <?php if ($hasCertification): ?>
                                    <?= ((int)($viewAttempt['certification_ready'] ?? 0) === 1) ? 'Ready' : 'Not ready' ?>
                                <?php else: ?>
                                    <?= $viewReadiness['programme_ready'] ? 'Ready' : 'Not ready' ?>
                                <?php endif; ?>
                            </strong>
                        </div>
                        <div><span>Assessed</span><strong><?= e(as_datetime($viewAttempt['assessed_at'] ?? null)) ?></strong></div>
                        <div><span>Finalised</span><strong><?= e(as_datetime($viewAttempt['finalised_at'] ?? null)) ?></strong></div>
                    </div>
                    <?php if ($hasFinalNotes && !empty($viewAttempt['finalisation_notes'])): ?>
                        <p style="margin-top:14px;"><strong>Finalisation notes:</strong><br><?= nl2br(e($viewAttempt['finalisation_notes'])) ?></p>
                    <?php endif; ?>
                </div>

            <?php elseif (!$viewReadiness['can_finalise']): ?>
                <div class="as-empty">
                    <div class="as-empty__icon"><i class="fas fa-lock"></i></div>
                    <strong>Finalisation locked</strong>
                    <span>
                        <?php if (!$viewReadiness['all_decided']): ?>
                            All active criteria must have a decision before finalisation.
                        <?php elseif ($hasModerationStatus && $requireModerationApproval && !$viewReadiness['moderation_ok']): ?>
                            Moderation approval is required before this result can be finalised.
                        <?php else: ?>
                            This attempt is not currently eligible for finalisation.
                        <?php endif; ?>
                    </span>
                </div>

            <?php else: ?>
                <form method="post" class="as-form">
                    <?php if (function_exists('csrf_field')) echo csrf_field(); ?>
                    <input type="hidden" name="action" value="finalise">
                    <input type="hidden" name="attempt_id" value="<?= (int)$viewAttempt['id'] ?>">

                    <div class="as-field" style="margin-bottom:14px;">
                        <label for="final_result">Final Result <span class="as-required">*</span></label>
                        <select id="final_result" name="final_result" required>
                            <option value="">Select final result</option>
                            <option value="competent">Competent</option>
                            <option value="not_yet_competent">Not Yet Competent</option>
                        </select>
                    </div>

                    <div class="as-field" style="margin-bottom:14px;">
                        <label for="certification_ready">Certification Readiness</label>
                        <select id="certification_ready" name="certification_ready">
                            <option value="0">Not yet ready</option>
                            <option value="1">Ready for certification / programme completion</option>
                        </select>
                        <small class="as-muted">A candidate can only be marked certification ready when the final result is Competent.</small>
                    </div>

                    <div class="as-field" style="margin-bottom:18px;">
                        <label for="finalisation_notes">Finalisation Notes</label>
                        <textarea id="finalisation_notes" name="finalisation_notes" rows="4" placeholder="Optional notes for the moderation / certification record..."><?= e($_POST['finalisation_notes'] ?? '') ?></textarea>
                    </div>

                    <button type="submit" class="as-btn as-btn--primary">
                        <i class="fas fa-stamp"></i> Finalise Result
                    </button>
                </form>

                <script>
                    (function () {
                        var result = document.getElementById('final_result');
                        var cert   = document.getElementById('certification_ready');
                        if (!result || !cert) return;
                        function sync() {
                            if (result.value === 'not_yet_competent') {
                                cert.value = '0';
                                cert.disabled = true;
                            } else {
                                cert.disabled = false;
                            }
                        }
                        result.addEventListener('change', sync);
                        sync();
                    })();
                </script>
            <?php endif; ?>
        </div>
    <?php endif; ?>

<?php else: ?>

    <!-- ============================ LIST VIEW ============================ -->
    <form class="as-filter" method="get" action="<?= url('assessor/assessment.php') ?>">
        <div class="as-field as-field--grow">
            <label for="search">Search</label>
            <div class="as-input-icon">
                <i class="fas fa-magnifying-glass"></i>
                <input id="search" name="search" value="<?= e($search) ?>" placeholder="Participant, email, outcome or code">
            </div>
        </div>
        <div class="as-field">
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">All finalisation statuses</option>
                <?php foreach (['awaiting_moderation','final_approved','resubmission_required'] as $x): ?>
                    <option value="<?= e($x) ?>" <?= $status === $x ? 'selected' : '' ?>><?= e(as_label($x)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="as-filter__actions">
            <button class="as-btn as-btn--primary"><i class="fas fa-filter"></i> Apply</button>
            <a class="as-btn as-btn--secondary" href="<?= url('assessor/assessment.php') ?>">Reset</a>
        </div>
    </form>

    <div class="as-card">
        <div class="as-card__header">
            <div>
                <h3>Assessments Ready for Finalisation</h3>
                <p><?= number_format(count($rows)) ?> record(s) found.</p>
            </div>
        </div>

        <?php if (!$rows): ?>
            <div class="as-empty">
                <div class="as-empty__icon"><i class="fas fa-stamp"></i></div>
                <strong>No assessments to finalise</strong>
                <span>No completed assessment attempt matched your filters.</span>
            </div>
        <?php else: ?>
            <div class="as-table-wrap">
                <table class="as-table">
                    <thead>
                        <tr>
                            <th>Participant</th>
                            <th>Outcome</th>
                            <th>Attempt</th>
                            <th>Status</th>
                            <th>Criteria</th>
                            <th>Certification</th>
                            <th>Submitted</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $x): ?>
                        <?php
                            $f  = trim((string)$x['first_name']);
                            $l  = trim((string)$x['last_name']);
                            $pr = as_percent((int)$x['decision_count'], (int)$x['criterion_count']);
                            $pid = (int)$x['participant_id'];
                            $readiness = $participantReadiness[$pid] ?? ['total' => 0, 'approved' => 0, 'ready' => false];
                        ?>
                        <tr>
                            <td>
                                <div class="as-person">
                                    <div class="as-avatar"><?= e(as_initials($f, $l)) ?></div>
                                    <div>
                                        <strong><?= e(trim($f . ' ' . $l) ?: 'Participant') ?></strong>
                                        <span><?= e($x['email']) ?></span>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <strong><?= e($x['outcome_code']) ?></strong>
                                <span class="as-table-sub"><?= e($x['outcome_title']) ?></span>
                            </td>
                            <td>#<?= (int)$x['attempt_number'] ?></td>
                            <td>
                                <span class="as-status as-status--<?= e(as_class($x['status'])) ?>"><?= e(as_label($x['status'])) ?></span>
                                <?php if ($hasModerationStatus && !empty($x['moderation_status'])): ?>
                                    <span class="as-table-sub">Moderation: <?= e(as_label($x['moderation_status'])) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="as-progress as-progress--table">
                                    <div class="as-progress__labels">
                                        <span><?= (int)$x['decision_count'] ?>/<?= (int)$x['criterion_count'] ?></span>
                                        <strong><?= $pr ?>%</strong>
                                    </div>
                                    <div class="as-progress__track"><span style="width:<?= $pr ?>%"></span></div>
                                </div>
                            </td>
                            <td>
                                <?php if ($readiness['ready']): ?>
                                    <span class="as-final-badge as-final-badge--ready"><i class="fas fa-certificate"></i> Certification Ready</span>
                                <?php else: ?>
                                    <span class="as-final-badge as-final-badge--progress"><i class="fas fa-hourglass-half"></i> <?= (int)$readiness['approved'] ?>/<?= (int)$readiness['total'] ?> approved</span>
                                <?php endif; ?>
                            </td>
                            <td><?= e(as_datetime($x['submitted_at'])) ?></td>
                            <td class="as-table__action">
                                <a class="as-btn as-btn--primary as-btn--small" href="<?= url('assessor/assessment.php?id=' . (int)$x['attempt_id']) ?>">
                                    <?= $x['status'] === 'final_approved' ? 'View' : 'Finalise' ?> <i class="fas fa-arrow-right"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

<?php endif; ?>

<?php require __DIR__ . '/_layout_end.php'; ?>