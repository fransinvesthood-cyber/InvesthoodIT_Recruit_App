<?php
/**
 * Shared helpers for the Assessment Rubric & Scoring Criteria Management module.
 * Every function is function_exists()-guarded so this file can be safely
 * included from multiple entry points without fatal redeclaration errors.
 */

/* ---------------------------- Security --------------------------------- */

if (!function_exists('rubric_csrf_token')) {
    function rubric_csrf_token(): string {
        if (session_status() === PHP_SESSION_NONE) @session_start();
        if (empty($_SESSION['_rubric_csrf'])) {
            $_SESSION['_rubric_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_rubric_csrf'];
    }
}

if (!function_exists('rubric_csrf_field')) {
    function rubric_csrf_field(): string {
        return '<input type="hidden" name="_token" value="'
             . htmlspecialchars(rubric_csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
    }
}

if (!function_exists('rubric_csrf_ok')) {
    function rubric_csrf_ok(): bool {
        if (empty($_POST['_token'])) return false;
        if (session_status() === PHP_SESSION_NONE) @session_start();
        return !empty($_SESSION['_rubric_csrf'])
            && hash_equals($_SESSION['_rubric_csrf'], (string)$_POST['_token']);
    }
}

/* ---------------------------- Flash ------------------------------------ */

if (!function_exists('rubric_flash')) {
    function rubric_flash(string $type, string $message): void {
        if (function_exists('flash')) { flash($type, $message); return; }
        if (session_status() === PHP_SESSION_NONE) @session_start();
        $_SESSION['_rubric_flash'][] = ['type' => $type, 'message' => $message];
    }
}

if (!function_exists('rubric_render_flashes')) {
    function rubric_render_flashes(): string {
        if (function_exists('render_flashes')) {
            $html = (string)render_flashes();
            if ($html !== '') return $html;
        }
        if (session_status() === PHP_SESSION_NONE) @session_start();
        if (empty($_SESSION['_rubric_flash'])) return '';
        $out = '';
        foreach ($_SESSION['_rubric_flash'] as $f) {
            $t = htmlspecialchars((string)$f['type'], ENT_QUOTES, 'UTF-8');
            $m = htmlspecialchars((string)$f['message'], ENT_QUOTES, 'UTF-8');
            $out .= '<div class="rb-alert rb-alert--' . $t . '">' . $m . '</div>';
        }
        unset($_SESSION['_rubric_flash']);
        return $out;
    }
}

if (!function_exists('rubric_redirect')) {
    function rubric_redirect(string $relative): void {
        $target = function_exists('url') ? url($relative) : $relative;
        if (!headers_sent()) { header('Location: ' . $target); exit; }
        echo '<script>location.replace(' . json_encode($target) . ');</script>';
        exit;
    }
}

/* ---------------------------- Domain ----------------------------------- */

if (!function_exists('rubric_scoring_methods')) {
    function rubric_scoring_methods(): array {
        return [
            'weighted_sum' => 'Weighted sum (recommended)',
            'average'      => 'Average of criteria',
            'points'       => 'Raw points total',
            'pass_fail'    => 'Pass / fail — all mandatory criteria must pass',
        ];
    }
}

if (!function_exists('rubric_statuses')) {
    function rubric_statuses(): array {
        return ['draft' => 'Draft', 'active' => 'Active', 'archived' => 'Archived'];
    }
}

if (!function_exists('rubric_status_class')) {
    function rubric_status_class(string $s): string {
        return ['draft' => 'draft', 'active' => 'active', 'archived' => 'archived'][$s] ?? 'draft';
    }
}

/**
 * Pick the most appropriate active rubric for an attempt (exact outcome
 * match first, then any active rubric). Returns rubric row or null.
 */
if (!function_exists('rubric_resolve_rubric_for_attempt')) {
    function rubric_resolve_rubric_for_attempt($conn, int $attemptId): ?array {
        if (!as_has_table($conn, 'assessment_rubrics')) return null;
        $attempt = null;
        if (as_has_table($conn, 'assessment_attempts')) {
            $st = $conn->prepare("SELECT id, outcome_id FROM assessment_attempts WHERE id=? LIMIT 1");
            if ($st) {
                $st->bind_param('i', $attemptId);
                $st->execute();
                $attempt = $st->get_result()->fetch_assoc() ?: null;
                $st->close();
            }
        }
        if (!$attempt) return null;

        $outcomeId = (int)($attempt['outcome_id'] ?? 0);
        if ($outcomeId > 0) {
            $st = $conn->prepare("SELECT * FROM assessment_rubrics
                                  WHERE status='active' AND outcome_id=?
                                  ORDER BY version DESC, id DESC LIMIT 1");
            $st->bind_param('i', $outcomeId);
            $st->execute();
            $row = $st->get_result()->fetch_assoc() ?: null;
            $st->close();
            if ($row) return $row;
        }

        $res = $conn->query("SELECT * FROM assessment_rubrics
                             WHERE status='active' ORDER BY version DESC, id DESC LIMIT 1");
        return $res ? ($res->fetch_assoc() ?: null) : null;
    }
}

/** Load a rubric's criteria, each with its `levels` array attached. */
if (!function_exists('rubric_load_criteria')) {
    function rubric_load_criteria($conn, int $rubricId): array {
        $criteria = [];
        if (!as_has_table($conn, 'rubric_criteria')) return $criteria;

        $st = $conn->prepare("SELECT * FROM rubric_criteria WHERE rubric_id=? ORDER BY sort_order ASC, id ASC");
        if (!$st) return $criteria;
        $st->bind_param('i', $rubricId);
        $st->execute();
        $res = $st->get_result();
        while ($row = $res->fetch_assoc()) $criteria[] = $row;
        $st->close();
        if (!$criteria) return $criteria;

        if (as_has_table($conn, 'rubric_levels')) {
            $ids   = array_map(fn($c) => (int)$c['id'], $criteria);
            $in    = implode(',', array_fill(0, count($ids), '?'));
            $types = str_repeat('i', count($ids));
            $st = $conn->prepare("SELECT * FROM rubric_levels
                                  WHERE criterion_id IN ($in)
                                  ORDER BY sort_order ASC, score DESC, id ASC");
            if ($st) {
                $st->bind_param($types, ...$ids);
                $st->execute();
                $res = $st->get_result();
                $buckets = [];
                while ($lvl = $res->fetch_assoc()) $buckets[(int)$lvl['criterion_id']][] = $lvl;
                $st->close();
                foreach ($criteria as &$c) $c['levels'] = $buckets[(int)$c['id']] ?? [];
                unset($c);
            }
        }
        foreach ($criteria as &$c) if (!isset($c['levels'])) $c['levels'] = [];
        unset($c);
        return $criteria;
    }
}

/**
 * Compute a rubric result.
 * $criteria = rows from rubric_criteria (with weight, max_points, is_mandatory)
 * $scores   = map criterion_id => ['score' => float, 'level_id' => ?int]
 */
if (!function_exists('rubric_compute_result')) {
    function rubric_compute_result(array $criteria, array $scores, string $method, float $passPct): array {
        $total = 0.0; $maxTotal = 0.0;
        $weightedNum = 0.0; $weightedDen = 0.0;
        $anyScore = false; $allMandatoryPass = true;

        foreach ($criteria as $c) {
            $cid    = (int)$c['id'];
            $cmax   = (float)$c['max_points'];
            $weight = (float)($c['weight'] > 0 ? $c['weight'] : 1.0);
            $maxTotal += $cmax;

            $row = $scores[$cid] ?? null;
            if ($row === null) {
                if (!empty($c['is_mandatory'])) $allMandatoryPass = false;
                continue;
            }
            $score = max(0.0, min($cmax, (float)$row['score']));
            $total += $score;
            $anyScore = true;

            $pct = $cmax > 0 ? ($score / $cmax) : 0.0;
            $weightedNum += $pct * $weight;
            $weightedDen += $weight;

            if (!empty($c['is_mandatory']) && $pct < 0.5) $allMandatoryPass = false;
        }

        if (!$anyScore) {
            return ['total' => 0.0, 'max' => round($maxTotal, 2), 'percentage' => 0.0, 'outcome' => 'pending'];
        }

        $percentage = 0.0;
        switch ($method) {
            case 'weighted_sum':
                $percentage = $weightedDen > 0 ? ($weightedNum / $weightedDen) * 100.0 : 0.0;
                break;
            case 'average':
            case 'points':
            case 'pass_fail':
            default:
                $percentage = $maxTotal > 0 ? ($total / $maxTotal) * 100.0 : 0.0;
                break;
        }

        if ($method === 'pass_fail') {
            $outcome = ($allMandatoryPass && $percentage >= $passPct) ? 'competent' : 'not_yet_competent';
        } else {
            $outcome = $percentage >= $passPct ? 'competent' : 'not_yet_competent';
        }

        return [
            'total'      => round($total, 2),
            'max'        => round($maxTotal, 2),
            'percentage' => round($percentage, 2),
            'outcome'    => $outcome,
        ];
    }
}

/** Deep clone a rubric (meta + criteria + levels) as a new draft. */
if (!function_exists('rubric_clone')) {
    function rubric_clone($conn, int $rubricId): ?int {
        if (!as_has_table($conn, 'assessment_rubrics')) return null;
        $st = $conn->prepare("SELECT * FROM assessment_rubrics WHERE id=? LIMIT 1");
        $st->bind_param('i', $rubricId);
        $st->execute();
        $r = $st->get_result()->fetch_assoc() ?: null;
        $st->close();
        if (!$r) return null;

        $code  = $r['code'] . '-copy-' . substr(bin2hex(random_bytes(3)), 0, 6);
        $title = $r['title'] . ' (copy)';
        $now   = date('Y-m-d H:i:s');

        $desc    = (string)($r['description'] ?? '');
        $pid     = (int)($r['programme_id'] ?? 0) ?: null;
        $cid     = (int)($r['cohort_id'] ?? 0)    ?: null;
        $oid     = (int)($r['outcome_id'] ?? 0)   ?: null;
        $atype   = (string)($r['assessment_type'] ?? 'standard');
        $smethod = (string)($r['scoring_method'] ?? 'weighted_sum');
        $pass    = (float)($r['passing_score'] ?? 50);
        $max     = (float)($r['max_score'] ?? 100);
        $by      = (int)($r['created_by'] ?? 0) ?: null;

        $st = $conn->prepare("INSERT INTO assessment_rubrics
            (code, title, description, programme_id, cohort_id, outcome_id,
             assessment_type, scoring_method, passing_score, max_score,
             status, version, created_by, created_at, updated_at)
            VALUES (?,?,?,?,?,?,?,?,?,?, 'draft', 1, ?, ?, ?)");
        if (!$st) return null;
        $st->bind_param('sssiiissddiss',
            $code, $title, $desc, $pid, $cid, $oid,
            $atype, $smethod, $pass, $max, $by, $now, $now);
        if (!$st->execute()) { $st->close(); return null; }
        $newId = (int)$st->insert_id;
        $st->close();

        if (as_has_table($conn, 'rubric_criteria')) {
            $crit = $conn->prepare("SELECT * FROM rubric_criteria WHERE rubric_id=? ORDER BY sort_order ASC, id ASC");
            $crit->bind_param('i', $rubricId);
            $crit->execute();
            $cres = $crit->get_result();
            while ($c = $cres->fetch_assoc()) {
                $st = $conn->prepare("INSERT INTO rubric_criteria
                    (rubric_id, code, title, description, weight, max_points, is_mandatory, sort_order)
                    VALUES (?,?,?,?,?,?,?,?)");
                $st->bind_param('isssddii',
                    $newId, $c['code'], $c['title'], $c['description'],
                    $c['weight'], $c['max_points'], $c['is_mandatory'], $c['sort_order']);
                $st->execute();
                $newCritId = (int)$st->insert_id;
                $st->close();

                if (as_has_table($conn, 'rubric_levels')) {
                    $lvl = $conn->prepare("SELECT * FROM rubric_levels WHERE criterion_id=? ORDER BY sort_order ASC, id ASC");
                    $lvl->bind_param('i', $c['id']);
                    $lvl->execute();
                    $lres = $lvl->get_result();
                    while ($L = $lres->fetch_assoc()) {
                        $st = $conn->prepare("INSERT INTO rubric_levels
                            (criterion_id, label, score, descriptor, sort_order)
                            VALUES (?,?,?,?,?)");
                        $st->bind_param('isdss',
                            $newCritId, $L['label'], $L['score'], $L['descriptor'], $L['sort_order']);
                        $st->execute();
                        $st->close();
                    }
                    $lvl->close();
                }
            }
            $crit->close();
        }
        return $newId;
    }
}