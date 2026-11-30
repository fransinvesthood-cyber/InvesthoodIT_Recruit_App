<?php
/**
 * Assessor Performance & Assessment Quality Analytics helpers.
 * PHP 7.1+ safe: no arrow functions, no nullable-union types, all
 * queries wrapped in try/catch so a missing column can never blank the page.
 */

/* ----------------------------- Formatting ------------------------------ */

if (!function_exists('apa_format_duration')) {
    function apa_format_duration($hours) {
        if ($hours === null || $hours === '' || $hours < 0) return '—';
        $hours = (float)$hours;
        if ($hours < 1)  return max(1, (int)round($hours * 60)) . 'm';
        if ($hours < 24) return number_format($hours, 1) . 'h';
        return number_format($hours / 24, 1) . 'd';
    }
}
if (!function_exists('apa_format_pct')) {
    function apa_format_pct($value, $dp = 1) {
        return ($value === null || $value === '') ? '—' : number_format((float)$value, $dp) . '%';
    }
}

/* ----------------------------- Statistics ------------------------------ */

if (!function_exists('apa_median')) {
    function apa_median(array $values) {
        $values = array_values(array_filter($values, function ($v) { return $v !== null && $v !== ''; }));
        if (!$values) return null;
        sort($values, SORT_NUMERIC);
        $n = count($values); $mid = intdiv($n, 2);
        return $n % 2 ? (float)$values[$mid] : ((float)$values[$mid - 1] + (float)$values[$mid]) / 2.0;
    }
}
if (!function_exists('apa_percentile')) {
    function apa_percentile(array $values, $p) {
        $values = array_values(array_filter($values, function ($v) { return $v !== null; }));
        if (!$values) return null;
        sort($values, SORT_NUMERIC);
        $n = count($values);
        if ($n === 1) return (float)$values[0];
        $rank = ($p / 100.0) * ($n - 1);
        $lo = (int)floor($rank); $hi = (int)ceil($rank);
        if ($lo === $hi) return (float)$values[$lo];
        $frac = $rank - $lo;
        return (float)$values[$lo] + ((float)$values[$hi] - (float)$values[$lo]) * $frac;
    }
}

/* ------------------------ Safe query primitives ------------------------ */

if (!function_exists('apa_query_simple')) {
    function apa_query_simple($conn, $sql) {
        try {
            $res = $conn->query($sql);
            if (!$res) return [];
            $rows = [];
            while ($row = $res->fetch_assoc()) $rows[] = $row;
            $res->free();
            return $rows;
        } catch (Throwable $e) {
            error_log('[apa_query_simple] ' . $e->getMessage() . ' | SQL: ' . $sql);
            return [];
        }
    }
}
if (!function_exists('apa_query_prepared')) {
    function apa_query_prepared($conn, $sql, $types = '', array $params = []) {
        try {
            $st = $conn->prepare($sql);
            if (!$st) return [];
            if ($types !== '' && $params) {
                $st->bind_param($types, ...$params);
            }
            $st->execute();
            $res = $st->get_result();
            $rows = [];
            while ($row = $res->fetch_assoc()) $rows[] = $row;
            $st->close();
            return $rows;
        } catch (Throwable $e) {
            error_log('[apa_query_prepared] ' . $e->getMessage() . ' | SQL: ' . $sql);
            return [];
        }
    }
}

/* ---------------------------- Table columns ---------------------------- */

if (!function_exists('apa_table_columns')) {
    function apa_table_columns($conn, $table) {
        $cols = [];
        try {
            $r = $conn->query("SELECT * FROM `$table` LIMIT 0");
            if ($r) {
                foreach ($r->fetch_fields() as $f) $cols[strtolower($f->name)] = $f->name;
                $r->free();
            }
        } catch (Throwable $e) {
            error_log('[apa_table_columns] ' . $e->getMessage());
        }
        return $cols;
    }
}

/* --------------------------- Schema discovery -------------------------- */

if (!function_exists('apa_resolve_grouping')) {
    function apa_resolve_grouping($conn) {
        $info = ['attempt_programme'=>false,'attempt_cohort'=>false,'outcome_programme'=>false,'outcome_cohort'=>false];
        $aCols = apa_table_columns($conn, 'assessment_attempts');
        $oCols = apa_table_columns($conn, 'assessment_outcomes');
        if (isset($aCols['programme_id']) || isset($aCols['program_id'])) $info['attempt_programme'] = true;
        if (isset($aCols['cohort_id'])) $info['attempt_cohort'] = true;
        if (isset($oCols['programme_id']) || isset($oCols['program_id'])) $info['outcome_programme'] = true;
        if (isset($oCols['cohort_id'])) $info['outcome_cohort'] = true;
        return $info;
    }
}

if (!function_exists('apa_build_filters')) {
    function apa_build_filters(array $grouping, $programmeId, $cohortId, $alias = 'aa') {
        $where = []; $types = ''; $params = [];
        if ($programmeId) {
            if ($grouping['attempt_programme']) {
                $where[] = "{$alias}.programme_id = ?"; $types .= 'i'; $params[] = (int)$programmeId;
            } elseif ($grouping['outcome_programme']) {
                $where[] = "{$alias}.outcome_id IN (SELECT id FROM assessment_outcomes WHERE programme_id = ?)";
                $types .= 'i'; $params[] = (int)$programmeId;
            }
        }
        if ($cohortId) {
            if ($grouping['attempt_cohort']) {
                $where[] = "{$alias}.cohort_id = ?"; $types .= 'i'; $params[] = (int)$cohortId;
            } elseif ($grouping['outcome_cohort']) {
                $where[] = "{$alias}.outcome_id IN (SELECT id FROM assessment_outcomes WHERE cohort_id = ?)";
                $types .= 'i'; $params[] = (int)$cohortId;
            }
        }
        return [$where, $types, $params];
    }
}

/* ------------------------------ Targets -------------------------------- */

if (!function_exists('apa_targets')) {
    function apa_targets($conn) {
        $defaults = ['turnaround_days'=>3.0,'pass_rate_pct'=>null,'moderation_override_pct'=>null,'backlog_max'=>20];
        if (!as_has_table($conn, 'assessor_performance_targets')) return $defaults;
        $rows = apa_query_simple($conn, "SELECT * FROM assessor_performance_targets WHERE scope='global' ORDER BY id ASC LIMIT 1");
        if (!$rows) return $defaults;
        $row = $rows[0];
        return [
            'turnaround_days'         => (float)($row['target_turnaround_days'] ?? 3.0),
            'pass_rate_pct'           => $row['target_pass_rate_pct'] !== null ? (float)$row['target_pass_rate_pct'] : null,
            'moderation_override_pct' => $row['target_moderation_override_pct'] !== null ? (float)$row['target_moderation_override_pct'] : null,
            'backlog_max'             => (int)($row['target_backlog_max'] ?? 20),
        ];
    }
}

/* --------------------------- Assessor directory ------------------------ */

if (!function_exists('apa_get_assessors')) {
    function apa_get_assessors($conn) {
        $out = [];
        if (!as_has_table($conn, 'users') || !as_has_table($conn, 'assessment_attempts')) return $out;
        $rows = apa_query_simple($conn,
            "SELECT DISTINCT u.id, u.first_name, u.last_name, u.email
             FROM users u
             JOIN assessment_attempts aa ON aa.assessor_id = u.id
             ORDER BY u.first_name, u.last_name");
        foreach ($rows as $row) $out[(int)$row['id']] = $row;
        return $out;
    }
}

/* --------------------------- Workload aggregate ------------------------ */

if (!function_exists('apa_workload_summary')) {
    function apa_workload_summary($conn, array $ids, array $grouping, $programmeId, $cohortId) {
        if (!as_has_table($conn, 'assessment_attempts') || !$ids) return [];

        $cols = apa_table_columns($conn, 'assessment_attempts');
        $hasModResult  = isset($cols['moderator_result']);
        $hasAssResult  = isset($cols['assessor_result']);
        $hasSubmitted  = isset($cols['submitted_at']);
        $hasModStatus  = isset($cols['moderation_status']);

        $in = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids));
        $params = array_map('intval', $ids);
        list($where, $extraTypes, $extraParams) = apa_build_filters($grouping, $programmeId, $cohortId);
        $whereSql = implode(' AND ', array_merge(["aa.assessor_id IN ($in)"], $where));

        $awaitModExpr  = $hasModStatus ? "SUM(CASE WHEN aa.status='awaiting_moderation' THEN 1 ELSE 0 END)" : "0";
        $compExpr      = $hasAssResult ? "SUM(CASE WHEN aa.assessor_result='competent' THEN 1 ELSE 0 END)" : "0";
        $nycExpr       = $hasAssResult ? "SUM(CASE WHEN aa.assessor_result='not_yet_competent' THEN 1 ELSE 0 END)" : "0";
        $modExpr       = $hasModResult ? "SUM(CASE WHEN aa.moderator_result IS NOT NULL THEN 1 ELSE 0 END)" : "0";
        $overriddenExpr = ($hasModResult && $hasAssResult)
            ? "SUM(CASE WHEN aa.moderator_result IS NOT NULL AND aa.assessor_result IS NOT NULL AND aa.moderator_result != aa.assessor_result THEN 1 ELSE 0 END)"
            : "0";
        $oldestExpr    = $hasSubmitted
            ? "MIN(CASE WHEN aa.status IN ('submitted','in_review') THEN aa.submitted_at END)"
            : "NULL";

        $sql = "SELECT aa.assessor_id AS id,
                    COUNT(*) AS total,
                    SUM(CASE WHEN aa.status IN ('submitted','in_review') THEN 1 ELSE 0 END) AS open_pending,
                    SUM(CASE WHEN aa.status='submitted' THEN 1 ELSE 0 END) AS awaiting_review,
                    SUM(CASE WHEN aa.status='in_review' THEN 1 ELSE 0 END) AS in_review,
                    {$awaitModExpr} AS awaiting_moderation,
                    {$compExpr} AS competent,
                    {$nycExpr} AS nyc,
                    {$modExpr} AS moderated,
                    {$overriddenExpr} AS overridden,
                    {$oldestExpr} AS oldest_pending_at
                FROM assessment_attempts aa
                WHERE $whereSql
                GROUP BY aa.assessor_id";

        $rows = apa_query_prepared($conn, $sql, $types . $extraTypes, array_merge($params, $extraParams));
        $out = [];
        foreach ($rows as $row) $out[(int)$row['id']] = $row;
        return $out;
    }
}

/* --------------------------- Ageing buckets ---------------------------- */

if (!function_exists('apa_ageing_buckets')) {
    function apa_ageing_buckets($conn, array $ids, array $grouping, $programmeId, $cohortId, $targetHours = 72) {
        if (!as_has_table($conn, 'assessment_attempts') || !$ids) return [];
        $cols = apa_table_columns($conn, 'assessment_attempts');
        if (!isset($cols['submitted_at'])) return [];

        $in = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids));
        $params = array_map('intval', $ids);
        list($where, $extraTypes, $extraParams) = apa_build_filters($grouping, $programmeId, $cohortId);
        $where[] = "aa.status IN ('submitted','in_review')";
        $whereSql = implode(' AND ', array_merge(["aa.assessor_id IN ($in)"], $where));
        $targetHours = max(0, (int)$targetHours);

        $sql = "SELECT aa.assessor_id AS id,
                    SUM(CASE WHEN TIMESTAMPDIFF(HOUR, aa.submitted_at, NOW()) < 24 THEN 1 ELSE 0 END) AS b0_1,
                    SUM(CASE WHEN TIMESTAMPDIFF(HOUR, aa.submitted_at, NOW()) BETWEEN 24 AND 71 THEN 1 ELSE 0 END) AS b1_3,
                    SUM(CASE WHEN TIMESTAMPDIFF(HOUR, aa.submitted_at, NOW()) BETWEEN 72 AND 167 THEN 1 ELSE 0 END) AS b3_7,
                    SUM(CASE WHEN TIMESTAMPDIFF(HOUR, aa.submitted_at, NOW()) >= 168 THEN 1 ELSE 0 END) AS b7p,
                    SUM(CASE WHEN TIMESTAMPDIFF(HOUR, aa.submitted_at, NOW()) > $targetHours THEN 1 ELSE 0 END) AS overdue
                FROM assessment_attempts aa
                WHERE $whereSql
                GROUP BY aa.assessor_id";

        $rows = apa_query_prepared($conn, $sql, $types . $extraTypes, array_merge($params, $extraParams));
        $out = [];
        foreach ($rows as $row) {
            $out[(int)$row['id']] = [
                '0-1' => (int)$row['b0_1'], '1-3' => (int)$row['b1_3'],
                '3-7' => (int)$row['b3_7'], '7+'  => (int)$row['b7p'],
                'overdue' => (int)$row['overdue'],
            ];
        }
        return $out;
    }
}

/* ----------------------- Turnaround raw data (team) -------------------- */

if (!function_exists('apa_team_turnaround_rows')) {
    function apa_team_turnaround_rows($conn, array $grouping, $programmeId, $cohortId, $days = 30, $limit = 20000) {
        if (!as_has_table($conn, 'assessment_attempts')) return [];
        $cols = apa_table_columns($conn, 'assessment_attempts');
        if (!isset($cols['submitted_at']) || !isset($cols['assessed_at'])) return [];

        list($where, $types, $params) = apa_build_filters($grouping, $programmeId, $cohortId);
        $where[] = "aa.assessed_at IS NOT NULL AND aa.submitted_at IS NOT NULL AND aa.assessor_id IS NOT NULL";
        if ($days > 0) { $where[] = "aa.assessed_at >= DATE_SUB(NOW(), INTERVAL ? DAY)"; $types .= 'i'; $params[] = (int)$days; }
        $whereSql = implode(' AND ', $where);
        $limit = max(1, (int)$limit);

        $sql = "SELECT aa.assessor_id, aa.submitted_at, aa.assessed_at
                FROM assessment_attempts aa
                WHERE $whereSql
                ORDER BY aa.assessed_at DESC
                LIMIT $limit";
        $rows = apa_query_prepared($conn, $sql, $types, $params);

        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'assessor_id' => (int)$row['assessor_id'],
                'hours'       => max(0.0, (strtotime($row['assessed_at']) - strtotime($row['submitted_at'])) / 3600.0),
            ];
        }
        return $out;
    }
}

/* ---------------------------- Appeal signals --------------------------- */

if (!function_exists('apa_appeals_stats')) {
    function apa_appeals_stats($conn, array $ids) {
        if (!as_has_table($conn, 'assessment_appeals') || !$ids) return [];
        $cols = apa_table_columns($conn, 'assessment_appeals');
        if (!isset($cols['assigned_assessor_id'])) return [];

        $in = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids));
        $params = array_map('intval', $ids);
        $overExpr = isset($cols['status']) ? "SUM(CASE WHEN status='overturned' THEN 1 ELSE 0 END)" : "0";

        $sql = "SELECT assigned_assessor_id AS id, COUNT(*) AS appeals, {$overExpr} AS overturned
                FROM assessment_appeals
                WHERE assigned_assessor_id IN ($in)
                GROUP BY assigned_assessor_id";
        $rows = apa_query_prepared($conn, $sql, $types, $params);

        $out = [];
        foreach ($rows as $row) $out[(int)$row['id']] = $row;
        return $out;
    }
}

/* ----------------------- Programme / outcome breakdown ----------------- */

if (!function_exists('apa_programme_breakdown')) {
    function apa_programme_breakdown($conn, array $ids, array $grouping, $programmeId, $cohortId, $days = 30) {
        if (!as_has_table($conn, 'assessment_attempts') || !$ids) return ['rows'=>[], 'group_label'=>'outcome'];
        $cols = apa_table_columns($conn, 'assessment_attempts');

        $in = implode(',', array_fill(0, count($ids), '?'));
        $types = str_repeat('i', count($ids));
        $params = array_map('intval', $ids);
        list($where, $extraTypes, $extraParams) = apa_build_filters($grouping, $programmeId, $cohortId);
        if ($days > 0 && isset($cols['assessed_at'])) {
            $where[] = "aa.assessed_at >= DATE_SUB(NOW(), INTERVAL ? DAY)";
            $extraTypes .= 'i'; $extraParams[] = (int)$days;
        }
        $whereSql = implode(' AND ', array_merge(["aa.assessor_id IN ($in)"], $where));

        $groupCol = 'aa.outcome_id'; $groupLabel = 'outcome';
        if ($grouping['attempt_programme'] && isset($cols['programme_id'])) { $groupCol = 'aa.programme_id'; $groupLabel = 'programme'; }
        elseif ($grouping['outcome_programme'])                             { $groupCol = 'ao.programme_id';  $groupLabel = 'programme'; }
        $join = "LEFT JOIN assessment_outcomes ao ON ao.id = aa.outcome_id";

        $hasAssResult = isset($cols['assessor_result']);
        $hasModResult = isset($cols['moderator_result']);
        $hasAssessed  = isset($cols['assessed_at']) && isset($cols['submitted_at']);

        $compExpr = $hasAssResult ? "SUM(CASE WHEN aa.assessor_result='competent' THEN 1 ELSE 0 END)" : "0";
        $nycExpr  = $hasAssResult ? "SUM(CASE WHEN aa.assessor_result='not_yet_competent' THEN 1 ELSE 0 END)" : "0";
        $overExpr = ($hasModResult && $hasAssResult)
            ? "SUM(CASE WHEN aa.moderator_result IS NOT NULL AND aa.assessor_result IS NOT NULL AND aa.moderator_result != aa.assessor_result THEN 1 ELSE 0 END)"
            : "0";
        $modExpr  = $hasModResult ? "SUM(CASE WHEN aa.moderator_result IS NOT NULL THEN 1 ELSE 0 END)" : "0";
        $tatExpr  = $hasAssessed
            ? "AVG(CASE WHEN aa.assessed_at IS NOT NULL AND aa.submitted_at IS NOT NULL THEN TIMESTAMPDIFF(SECOND, aa.submitted_at, aa.assessed_at) END)"
            : "NULL";

        $sql = "SELECT COALESCE($groupCol, 0) AS group_id,
                    COUNT(*) AS total,
                    {$compExpr} AS competent,
                    {$nycExpr} AS nyc,
                    {$overExpr} AS overrides,
                    {$modExpr} AS moderated,
                    {$tatExpr} AS avg_turnaround_s
                FROM assessment_attempts aa
                $join
                WHERE $whereSql
                GROUP BY $groupCol
                ORDER BY total DESC
                LIMIT 100";
        $rows = apa_query_prepared($conn, $sql, $types . $extraTypes, array_merge($params, $extraParams));
        return ['rows'=>$rows, 'group_label'=>$groupLabel];
    }
}

/* --------------------------- Label lookups ----------------------------- */

if (!function_exists('apa_programme_names')) {
    function apa_programme_names($conn) {
        foreach (['programmes','programs'] as $t) {
            if (!as_has_table($conn, $t)) continue;
            $cols = apa_table_columns($conn, $t);
            $nameCol = $cols['title'] ?? $cols['name'] ?? $cols['code'] ?? null;
            if (!$nameCol) continue;
            $rows = apa_query_simple($conn, "SELECT id, `$nameCol` AS name FROM `$t`");
            $out = [];
            foreach ($rows as $row) $out[(int)$row['id']] = $row['name'];
            return $out;
        }
        return [];
    }
}
if (!function_exists('apa_outcome_names')) {
    function apa_outcome_names($conn) {
        if (!as_has_table($conn, 'assessment_outcomes')) return [];
        $rows = apa_query_simple($conn, "SELECT id, code, title FROM assessment_outcomes");
        $out = [];
        foreach ($rows as $row) $out[(int)$row['id']] = ($row['code'] ? $row['code'].' — ' : '') . ($row['title'] ?? '');
        return $out;
    }
}