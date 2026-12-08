<?php
/*
|--------------------------------------------------------------------------
| Candidate Participation & Attendance Compliance helpers
|--------------------------------------------------------------------------
| Loaded from programme_officer/_helpers.php via require_once.
*/

if (!function_exists('po_att_tables_exist')) {
    function po_att_tables_exist(mysqli $conn): bool
    {
        static $ready = null;
        if ($ready !== null) {
            return $ready;
        }
        foreach (['programme_attendance_records', 'programme_attendance_sessions', 'programme_attendance_rules', 'programme_attendance_followups'] as $table) {
            $r = $conn->query("SHOW TABLES LIKE '{$table}'");
            if (!$r || $r->num_rows === 0) {
                return $ready = false;
            }
        }
        return $ready = true;
    }
}

if (!function_exists('po_att_statuses')) {
    function po_att_statuses(): array
    {
        return ['present' => 'Present', 'late' => 'Late', 'absent' => 'Absent', 'excused' => 'Excused'];
    }
}

if (!function_exists('po_att_participation_levels')) {
    function po_att_participation_levels(): array
    {
        return [0 => 'None', 1 => 'Low', 2 => 'Medium', 3 => 'High'];
    }
}

if (!function_exists('po_att_session_types')) {
    function po_att_session_types(): array
    {
        return ['training' => 'Training session', 'workshop' => 'Workshop', 'assessment' => 'Assessment', 'meeting' => 'Meeting', 'other' => 'Other'];
    }
}

if (!function_exists('po_att_followup_types')) {
    function po_att_followup_types(): array
    {
        return [
            'call' => 'Phone call', 'email' => 'Email', 'meeting' => 'One-on-one meeting',
            'warning' => 'Written warning', 'support_plan' => 'Support plan',
            'referral' => 'Referral', 'other' => 'Other',
        ];
    }
}

if (!function_exists('po_att_followup_statuses')) {
    function po_att_followup_statuses(): array
    {
        return ['open' => 'Open', 'in_progress' => 'In Progress', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
    }
}

if (!function_exists('po_att_compliance_labels')) {
    function po_att_compliance_labels(): array
    {
        return ['compliant' => 'Compliant', 'at_risk' => 'At risk', 'non_compliant' => 'Non-compliant', 'no_data' => 'No data'];
    }
}

if (!function_exists('po_att_compliance_class')) {
    function po_att_compliance_class(string $status): string
    {
        return match ($status) {
            'compliant' => 'active',
            'at_risk' => 'warning',
            'non_compliant' => 'danger',
            default => 'neutral',
        };
    }
}

if (!function_exists('po_att_default_rules')) {
    function po_att_default_rules(): array
    {
        return ['min_attendance_pct' => 80, 'max_consecutive_absences' => 3, 'min_participation' => 1.0];
    }
}

/* programme_id => rules (only programmes that have saved rules). */
if (!function_exists('po_att_rules_map')) {
    function po_att_rules_map(mysqli $conn): array
    {
        $map = [];
        $r = $conn->query('SELECT programme_id, min_attendance_pct, max_consecutive_absences, min_participation FROM programme_attendance_rules');
        while ($r && $row = $r->fetch_assoc()) {
            $map[(int) $row['programme_id']] = [
                'min_attendance_pct' => (int) $row['min_attendance_pct'],
                'max_consecutive_absences' => (int) $row['max_consecutive_absences'],
                'min_participation' => (float) $row['min_participation'],
            ];
        }
        return $map;
    }
}

/*
| Evaluate one candidate's records (already ordered oldest -> newest).
| Only compulsory sessions count toward attendance. Excused sessions are excluded from the
| denominator and do not break an absence streak. Late counts as attended.
*/
if (!function_exists('po_att_evaluate')) {
    function po_att_evaluate(array $records, array $rules): array
    {
        $attended = $late = $absent = $excused = $counted = $streak = 0;
        $pSum = $pCount = 0;

        foreach ($records as $r) {
            if ($r['participation'] !== null && $r['participation'] !== '') {
                $pSum += (int) $r['participation'];
                $pCount++;
            }
            if (!(int) $r['is_compulsory']) {
                continue;
            }
            switch ($r['status']) {
                case 'present':
                    $attended++; $counted++; $streak = 0;
                    break;
                case 'late':
                    $attended++; $late++; $counted++; $streak = 0;
                    break;
                case 'absent':
                    $absent++; $counted++; $streak++;
                    break;
                case 'excused':
                    $excused++;
                    break;
            }
        }

        $rate = $counted > 0 ? (int) round(($attended / $counted) * 100) : null;
        $avg = $pCount > 0 ? round($pSum / $pCount, 1) : null;
        $minPct = (int) $rules['min_attendance_pct'];
        $maxStreak = (int) $rules['max_consecutive_absences'];
        $minPart = (float) $rules['min_participation'];

        $status = 'no_data';
        $reasons = [];
        if ($counted > 0) {
            $status = 'compliant';
            if ($rate < $minPct) {
                $status = 'non_compliant';
                $reasons[] = "Attendance {$rate}% is below the {$minPct}% minimum";
            } elseif ($rate < min(100, $minPct + 10)) {
                $status = 'at_risk';
                $reasons[] = "Attendance {$rate}% is close to the {$minPct}% minimum";
            }
            if ($maxStreak > 0 && $streak >= $maxStreak) {
                $status = 'non_compliant';
                $reasons[] = "{$streak} consecutive absences (limit {$maxStreak})";
            } elseif ($maxStreak >= 2 && $streak === $maxStreak - 1) {
                if ($status === 'compliant') {
                    $status = 'at_risk';
                }
                $reasons[] = "{$streak} consecutive absences (limit {$maxStreak})";
            }
            if ($minPart > 0 && $avg !== null && $avg < $minPart) {
                if ($status === 'compliant') {
                    $status = 'at_risk';
                }
                $reasons[] = "Low participation (average {$avg} of 3)";
            }
        }

        return [
            'counted' => $counted, 'attended' => $attended, 'late' => $late,
            'absent' => $absent, 'excused' => $excused, 'rate' => $rate,
            'streak' => $streak, 'participation_avg' => $avg,
            'status' => $status, 'reasons' => $reasons,
        ];
    }
}

/*
| Build the compliance roster: one row per (candidate, cohort) in the officer's scope.
| $filter keys (all optional): programme_id, cohort_id, candidate_id.
*/
if (!function_exists('po_att_roster')) {
    function po_att_roster(mysqli $conn, int $officerId, string $scopeCondition, array $filter = []): array
    {
        $where = [$scopeCondition, "cp.status <> 'withdrawn'"];
        $params = [$officerId];
        $types = 'i';
        if (!empty($filter['programme_id'])) { $where[] = 'p.id = ?'; $params[] = (int) $filter['programme_id']; $types .= 'i'; }
        if (!empty($filter['cohort_id'])) { $where[] = 'c.id = ?'; $params[] = (int) $filter['cohort_id']; $types .= 'i'; }
        if (!empty($filter['candidate_id'])) { $where[] = 'cp.user_id = ?'; $params[] = (int) $filter['candidate_id']; $types .= 'i'; }

        $stmt = $conn->prepare("
            SELECT cp.user_id AS candidate_id, u.first_name, u.last_name, u.email,
                   c.id AS cohort_id, c.name AS cohort_name, p.id AS programme_id, p.name AS programme_name
            FROM cohort_participants cp
            INNER JOIN users u ON u.id = cp.user_id
            INNER JOIN cohorts c ON c.id = cp.cohort_id
            INNER JOIN programmes p ON p.id = c.programme_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY u.first_name, u.last_name
        ");
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $people = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        if (!$people) {
            return [];
        }

        /* Attendance records, oldest first. */
        $rWhere = [$scopeCondition];
        $rParams = [$officerId];
        $rTypes = 'i';
        if (!empty($filter['programme_id'])) { $rWhere[] = 'p.id = ?'; $rParams[] = (int) $filter['programme_id']; $rTypes .= 'i'; }
        if (!empty($filter['cohort_id'])) { $rWhere[] = 'ar.cohort_id = ?'; $rParams[] = (int) $filter['cohort_id']; $rTypes .= 'i'; }
        if (!empty($filter['candidate_id'])) { $rWhere[] = 'ar.candidate_id = ?'; $rParams[] = (int) $filter['candidate_id']; $rTypes .= 'i'; }

        $byKey = [];
        $stmt = $conn->prepare("
            SELECT ar.candidate_id, ar.cohort_id, ar.status, ar.participation,
                   COALESCE(s.is_compulsory, 1) AS is_compulsory
            FROM programme_attendance_records ar
            INNER JOIN programme_activities a ON a.id = ar.activity_id
            INNER JOIN programmes p ON p.id = a.programme_id
            LEFT JOIN cohorts c ON c.id = ar.cohort_id
            LEFT JOIN programme_attendance_sessions s ON s.activity_id = ar.activity_id
            WHERE " . implode(' AND ', $rWhere) . "
            ORDER BY a.scheduled_date ASC, ar.id ASC
        ");
        if ($stmt) {
            $stmt->bind_param($rTypes, ...$rParams);
            $stmt->execute();
            foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
                $byKey[$row['candidate_id'] . '|' . $row['cohort_id']][] = $row;
            }
            $stmt->close();
        }

        /* Open follow-ups. */
        $open = [];
        $stmt = $conn->prepare("
            SELECT f.candidate_id, f.cohort_id, COUNT(*) AS total
            FROM programme_attendance_followups f
            INNER JOIN programmes p ON p.id = f.programme_id
            LEFT JOIN cohorts c ON c.id = f.cohort_id
            WHERE {$scopeCondition} AND f.status IN ('open', 'in_progress')
            GROUP BY f.candidate_id, f.cohort_id
        ");
        if ($stmt) {
            $stmt->bind_param('i', $officerId);
            $stmt->execute();
            foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
                $open[$row['candidate_id'] . '|' . $row['cohort_id']] = (int) $row['total'];
            }
            $stmt->close();
        }

        $rulesMap = po_att_rules_map($conn);
        $defaults = po_att_default_rules();
        $rows = [];
        foreach ($people as $person) {
            $key = $person['candidate_id'] . '|' . $person['cohort_id'];
            $rules = $rulesMap[(int) $person['programme_id']] ?? $defaults;
            $eval = po_att_evaluate($byKey[$key] ?? [], $rules);
            $rows[] = $person + $eval + ['rules' => $rules, 'open_followups' => $open[$key] ?? 0];
        }

        $order = ['non_compliant' => 0, 'at_risk' => 1, 'compliant' => 2, 'no_data' => 3];
        usort($rows, static function (array $a, array $b) use ($order): int {
            return [$order[$a['status']], $a['rate'] ?? 101] <=> [$order[$b['status']], $b['rate'] ?? 101];
        });
        return $rows;
    }
}

if (!function_exists('po_att_staff')) {
    function po_att_staff(mysqli $conn): array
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

if (!function_exists('po_att_audit')) {
    function po_att_audit(mysqli $conn, int $officerId, string $action, string $description, int $entityId, string $entityType): void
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
            error_log('[Attendance] Unable to prepare activity log: ' . $conn->error);
            return;
        }
        $stmt->bind_param('isssiss', $officerId, $action, $description, $entityType, $entityId, $ip, $agent);
        if (!$stmt->execute()) {
            error_log('[Attendance] Unable to write activity log: ' . $stmt->error);
        }
        $stmt->close();
    }
}
