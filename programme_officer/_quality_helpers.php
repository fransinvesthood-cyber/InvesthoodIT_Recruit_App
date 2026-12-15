<?php
/*
|--------------------------------------------------------------------------
| Programme Quality Assurance & Delivery Monitoring helpers
|--------------------------------------------------------------------------
| Loaded from programme_officer/_helpers.php via require_once.
*/

if (!function_exists('po_qa_tables_exist')) {
    function po_qa_tables_exist(mysqli $conn): bool
    {
        static $ready = null;
        if ($ready !== null) {
            return $ready;
        }
        foreach (['programme_qa_standards', 'programme_qa_checks', 'programme_qa_check_items', 'programme_qa_actions'] as $table) {
            $r = $conn->query("SHOW TABLES LIKE '{$table}'");
            if (!$r || $r->num_rows === 0) {
                return $ready = false;
            }
        }
        return $ready = true;
    }
}

if (!function_exists('po_qa_ratings')) {
    function po_qa_ratings(): array
    {
        return ['met' => 'Met', 'partial' => 'Partially met', 'not_met' => 'Not met', 'na' => 'Not applicable'];
    }
}

if (!function_exists('po_qa_rating_class')) {
    function po_qa_rating_class(?string $rating): string
    {
        return match ($rating) {
            'met' => 'active', 'partial' => 'warning', 'not_met' => 'danger', default => 'neutral',
        };
    }
}

if (!function_exists('po_qa_check_types')) {
    function po_qa_check_types(): array
    {
        return [
            'observation' => 'Session observation', 'document_review' => 'Document / records review',
            'participant_feedback' => 'Participant feedback', 'spot_check' => 'Spot check',
            'periodic_review' => 'Periodic review',
        ];
    }
}

if (!function_exists('po_qa_categories')) {
    function po_qa_categories(): array
    {
        return [
            'delivery' => 'Delivery', 'content' => 'Content & curriculum', 'facilitation' => 'Facilitation',
            'participation' => 'Participation', 'logistics' => 'Venue & logistics',
            'safety' => 'Health & safety', 'records' => 'Records & reporting',
        ];
    }
}

if (!function_exists('po_qa_outcomes')) {
    function po_qa_outcomes(): array
    {
        return ['satisfactory' => 'Satisfactory', 'needs_improvement' => 'Needs improvement', 'unsatisfactory' => 'Unsatisfactory'];
    }
}

if (!function_exists('po_qa_outcome_class')) {
    function po_qa_outcome_class(?string $outcome): string
    {
        return match ($outcome) {
            'satisfactory' => 'active', 'needs_improvement' => 'warning', 'unsatisfactory' => 'danger', default => 'neutral',
        };
    }
}

/* Score bands. Satisfactory >= 80%, needs improvement >= 60%. */
if (!function_exists('po_qa_outcome')) {
    function po_qa_outcome(?int $pct, bool $criticalFailed): ?string
    {
        if ($pct === null) {
            return null;
        }
        if ($criticalFailed || $pct < 60) {
            return 'unsatisfactory';
        }
        return $pct >= 80 ? 'satisfactory' : 'needs_improvement';
    }
}

/* Reuses the attendance rate-bar colours: compliant (green), at_risk (amber), non_compliant (red). */
if (!function_exists('po_qa_band')) {
    function po_qa_band(?int $pct): string
    {
        if ($pct === null) {
            return 'compliant';
        }
        return $pct >= 80 ? 'compliant' : ($pct >= 60 ? 'at_risk' : 'non_compliant');
    }
}

/*
| Score a set of items: met = 1, partial = 0.5, not met = 0. "Not applicable" and unrated items are excluded.
| Items need keys: rating, is_critical.
*/
if (!function_exists('po_qa_score')) {
    function po_qa_score(array $items): array
    {
        $points = 0.0;
        $rated = 0;
        $unrated = 0;
        $criticalFailed = false;
        foreach ($items as $item) {
            $rating = (string) ($item['rating'] ?? '');
            if ($rating === '') {
                $unrated++;
                continue;
            }
            if ($rating === 'na') {
                continue;
            }
            $rated++;
            $points += $rating === 'met' ? 1 : ($rating === 'partial' ? 0.5 : 0);
            if ($rating === 'not_met' && (int) ($item['is_critical'] ?? 0) === 1) {
                $criticalFailed = true;
            }
        }
        return [
            'pct' => $rated > 0 ? (int) round(($points / $rated) * 100) : null,
            'rated' => $rated,
            'unrated' => $unrated,
            'critical_failed' => $criticalFailed,
        ];
    }
}

if (!function_exists('po_qa_action_statuses')) {
    function po_qa_action_statuses(): array
    {
        return ['open' => 'Open', 'in_progress' => 'In progress', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
    }
}

if (!function_exists('po_qa_action_transitions')) {
    function po_qa_action_transitions(): array
    {
        return [
            'open' => ['in_progress', 'completed', 'cancelled'],
            'in_progress' => ['open', 'completed', 'cancelled'],
            'completed' => ['in_progress'],
            'cancelled' => ['open'],
        ];
    }
}

if (!function_exists('po_qa_action_status_class')) {
    function po_qa_action_status_class(string $status): string
    {
        return match ($status) {
            'completed' => 'active', 'in_progress' => 'info', 'cancelled' => 'neutral', default => 'warning',
        };
    }
}

if (!function_exists('po_qa_priorities')) {
    function po_qa_priorities(): array
    {
        return ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High', 'critical' => 'Critical'];
    }
}

if (!function_exists('po_qa_action_overdue')) {
    function po_qa_action_overdue(array $action): bool
    {
        return in_array((string) ($action['status'] ?? ''), ['open', 'in_progress'], true)
            && !empty($action['due_date'])
            && $action['due_date'] < date('Y-m-d');
    }
}

if (!function_exists('po_qa_reference')) {
    function po_qa_reference(int $id): string
    {
        return sprintf('QA-%05d', $id);
    }
}

/* Starter set so officers apply consistent criteria from day one. [title, description, category, critical] */
if (!function_exists('po_qa_default_standards')) {
    function po_qa_default_standards(): array
    {
        return [
            ['Session delivered as scheduled', 'The activity started and finished at the planned time and in the planned format.', 'delivery', 0],
            ['Content matches the approved plan', 'Material delivered covers the planned objectives and curriculum.', 'content', 0],
            ['Facilitator prepared and competent', 'Facilitator demonstrates subject knowledge and manages the session effectively.', 'facilitation', 0],
            ['Participants actively engaged', 'Candidates take part in discussion and exercises; engagement is sustained.', 'participation', 0],
            ['Venue and resources adequate', 'Venue, equipment, connectivity and materials are suitable and working.', 'logistics', 0],
            ['Health and safety requirements met', 'Safe environment, emergency procedures known, no unaddressed hazards.', 'safety', 1],
            ['Attendance register completed', 'Attendance is recorded accurately for the session.', 'records', 0],
            ['Participant feedback collected', 'Feedback is gathered and any concerns are logged for follow-up.', 'records', 0],
        ];
    }
}

if (!function_exists('po_qa_gap_types')) {
    /* key => [label, status class, rank (lower = more severe)] */
    function po_qa_gap_types(): array
    {
        return [
            'overdue' => ['Overdue', 'danger', 1],
            'on_hold' => ['On hold', 'warning', 2],
            'late' => ['Delivered late', 'warning', 3],
            'cancelled' => ['Cancelled', 'warning', 4],
            'no_register' => ['No attendance register', 'warning', 5],
            'unreviewed' => ['No quality check', 'info', 6],
        ];
    }
}

/*
| Compare planned activities against actual delivery.
| $filter keys (optional): programme_id, cohort_id, days (0 = all time).
| Returns ['activities' => rows with 'gaps' and 'top_gap', 'groups' => per programme/cohort, 'summary' => totals].
*/
if (!function_exists('po_qa_delivery')) {
    function po_qa_delivery(mysqli $conn, int $officerId, string $scopeCondition, array $filter = []): array
    {
        $summary = [
            'planned' => 0, 'delivered' => 0, 'on_time' => 0, 'cancelled' => 0, 'overdue' => 0,
            'on_hold' => 0, 'late' => 0, 'no_register' => 0, 'unreviewed' => 0, 'gap_activities' => 0,
            'delivery_rate' => null, 'on_time_rate' => null,
        ];
        $out = ['activities' => [], 'groups' => [], 'summary' => $summary];
        if (!po_has_column($conn, 'programme_activities', 'scheduled_date')) {
            return $out;
        }

        $today = date('Y-m-d');
        $attendance = function_exists('po_att_tables_exist') && po_att_tables_exist($conn);
        $qa = po_qa_tables_exist($conn);
        $registerSql = $attendance
            ? '(SELECT COUNT(*) FROM programme_attendance_records ar WHERE ar.activity_id = a.id)'
            : '0';
        $qaSql = $qa
            ? "(SELECT COUNT(*) FROM programme_qa_checks q WHERE q.activity_id = a.id AND q.status = 'completed')"
            : '0';

        $where = [$scopeCondition];
        $params = [$officerId];
        $types = 'i';
        if (!empty($filter['programme_id'])) {
            $where[] = 'a.programme_id = ?';
            $params[] = (int) $filter['programme_id'];
            $types .= 'i';
        }
        if (!empty($filter['cohort_id'])) {
            $where[] = '(a.cohort_id = ? OR a.cohort_id IS NULL)';
            $params[] = (int) $filter['cohort_id'];
            $types .= 'i';
        }
        if (!empty($filter['days'])) {
            $where[] = 'a.scheduled_date >= DATE_SUB(CURDATE(), INTERVAL ? DAY)';
            $params[] = (int) $filter['days'];
            $types .= 'i';
        }

        $stmt = $conn->prepare("
            SELECT a.id, a.programme_id, a.cohort_id, a.title, a.location, a.scheduled_date, a.status, a.progress,
                   a.actual_completed_on, p.name AS programme_name, c.name AS cohort_name,
                   TRIM(CONCAT_WS(' ', u.first_name, u.last_name)) AS responsible_name,
                   {$registerSql} AS register_count, {$qaSql} AS qa_count
            FROM programme_activities a
            INNER JOIN programmes p ON p.id = a.programme_id
            LEFT JOIN cohorts c ON c.id = a.cohort_id
            LEFT JOIN users u ON u.id = a.responsible_user_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY a.scheduled_date DESC, a.id DESC
        ");
        if (!$stmt) {
            return $out;
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        $ranks = po_qa_gap_types();
        $groups = [];
        foreach ($rows as $a) {
            $status = (string) $a['status'];
            $date = (string) $a['scheduled_date'];
            $gaps = [];
            $key = (int) $a['programme_id'] . '|' . (int) ($a['cohort_id'] ?? 0);
            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'programme_id' => (int) $a['programme_id'], 'cohort_id' => (int) ($a['cohort_id'] ?? 0),
                    'programme_name' => $a['programme_name'], 'cohort_name' => $a['cohort_name'] ?: 'Programme-wide',
                    'planned' => 0, 'delivered' => 0, 'on_time' => 0, 'overdue' => 0, 'cancelled' => 0, 'gaps' => 0,
                ];
            }
            $g = &$groups[$key];

            if ($status === 'cancelled') {
                $gaps[] = 'cancelled';
                $summary['cancelled']++;
                $g['cancelled']++;
            } else {
                $isDue = $date <= $today;
                if ($isDue || $status === 'completed') {
                    $summary['planned']++;
                    $g['planned']++;
                }
                if ($status === 'completed') {
                    $summary['delivered']++;
                    $g['delivered']++;
                    $actual = (string) ($a['actual_completed_on'] ?? '');
                    if ($actual !== '' && $actual > $date) {
                        $gaps[] = 'late';
                        $a['days_late'] = (int) floor((strtotime($actual) - strtotime($date)) / 86400);
                    } else {
                        $summary['on_time']++;
                        $g['on_time']++;
                    }
                    if ($attendance && (int) $a['register_count'] === 0) {
                        $gaps[] = 'no_register';
                    }
                    if ($qa && (int) $a['qa_count'] === 0) {
                        $gaps[] = 'unreviewed';
                    }
                } elseif ($status === 'on_hold' && $isDue) {
                    $gaps[] = 'on_hold';
                    if ($date < $today) {
                        $summary['overdue']++;
                        $g['overdue']++;
                    }
                } elseif ($date < $today) {
                    $gaps[] = 'overdue';
                    $summary['overdue']++;
                    $g['overdue']++;
                    $a['days_late'] = (int) floor((strtotime($today) - strtotime($date)) / 86400);
                }
            }

            foreach ($gaps as $gapKey) {
                if (isset($summary[$gapKey]) && !in_array($gapKey, ['overdue', 'cancelled'], true)) {
                    $summary[$gapKey]++;
                }
            }
            $real = array_diff($gaps, ['unreviewed']);
            if ($real) {
                $summary['gap_activities']++;
                $g['gaps']++;
            }
            unset($g);

            $top = null;
            foreach ($gaps as $gapKey) {
                if ($top === null || $ranks[$gapKey][2] < $ranks[$top][2]) {
                    $top = $gapKey;
                }
            }
            $a['gaps'] = $gaps;
            $a['top_gap'] = $top;
            $out['activities'][] = $a;
        }

        // "late" and "on_hold" were counted through the generic loop; "overdue" counted explicitly above.
        $summary['delivery_rate'] = $summary['planned'] > 0 ? (int) round($summary['delivered'] / $summary['planned'] * 100) : null;
        $summary['on_time_rate'] = $summary['delivered'] > 0 ? (int) round($summary['on_time'] / $summary['delivered'] * 100) : null;
        foreach ($groups as &$group) {
            $group['delivery_rate'] = $group['planned'] > 0 ? (int) round($group['delivered'] / $group['planned'] * 100) : null;
            $group['on_time_rate'] = $group['delivered'] > 0 ? (int) round($group['on_time'] / $group['delivered'] * 100) : null;
        }
        unset($group);
        uasort($groups, static function (array $x, array $y): int {
            return [$x['delivery_rate'] ?? 101, -$x['overdue']] <=> [$y['delivery_rate'] ?? 101, -$y['overdue']];
        });

        $out['groups'] = $groups;
        $out['summary'] = $summary;
        return $out;
    }
}

/* Average completed-check score per programme/cohort: key "programme|cohort" => ['avg' => int, 'n' => int]. */
if (!function_exists('po_qa_scores_by_group')) {
    function po_qa_scores_by_group(mysqli $conn, int $officerId, string $scopeCondition): array
    {
        $map = [];
        $stmt = $conn->prepare("
            SELECT q.programme_id, COALESCE(q.cohort_id, 0) AS cohort_id, AVG(q.score_pct) AS avg_score, COUNT(*) AS total
            FROM programme_qa_checks q
            INNER JOIN programmes p ON p.id = q.programme_id
            LEFT JOIN cohorts c ON c.id = q.cohort_id
            WHERE {$scopeCondition} AND q.status = 'completed' AND q.score_pct IS NOT NULL
            GROUP BY q.programme_id, COALESCE(q.cohort_id, 0)
        ");
        if ($stmt) {
            $stmt->bind_param('i', $officerId);
            $stmt->execute();
            foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
                $map[$row['programme_id'] . '|' . $row['cohort_id']] = ['avg' => (int) round((float) $row['avg_score']), 'n' => (int) $row['total']];
            }
            $stmt->close();
        }
        return $map;
    }
}

if (!function_exists('po_qa_staff')) {
    function po_qa_staff(mysqli $conn): array
    {
        $r = $conn->query("
            SELECT u.id, u.first_name, u.last_name, r.name AS role_name
            FROM users u INNER JOIN roles r ON r.id = u.role_id
            WHERE u.status = 'active' AND r.slug <> 'candidate'
            ORDER BY u.first_name, u.last_name
        ");
        return $r ? $r->fetch_all(MYSQLI_ASSOC) : [];
    }
}

if (!function_exists('po_qa_audit')) {
    function po_qa_audit(mysqli $conn, int $officerId, string $action, string $description, int $entityId, string $entityType): void
    {
        if (!function_exists('po_activity_table_exists') || !po_activity_table_exists($conn)) {
            return;
        }
        $description = substr($description, 0, 500);
        $ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
        $agent = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
        $stmt = $conn->prepare("
            INSERT INTO programme_officer_activity_log
                (programme_officer_id, action, description, entity_type, entity_id, ip_address, user_agent)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        if (!$stmt) {
            error_log('[QA] Unable to prepare activity log: ' . $conn->error);
            return;
        }
        $stmt->bind_param('isssiss', $officerId, $action, $description, $entityType, $entityId, $ip, $agent);
        if (!$stmt->execute()) {
            error_log('[QA] Unable to write activity log: ' . $stmt->error);
        }
        $stmt->close();
    }
}
