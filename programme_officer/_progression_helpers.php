<?php
/*
|--------------------------------------------------------------------------
| Candidate Progression & Programme Milestone Tracking helpers
|--------------------------------------------------------------------------
| Loaded from programme_officer/_helpers.php via require_once.
*/

if (!function_exists('po_prog_table_exists')) {
    function po_prog_table_exists(mysqli $conn, string $table): bool
    {
        static $cache = [];
        if (!array_key_exists($table, $cache)) {
            $r = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
            $cache[$table] = (bool) ($r && $r->num_rows > 0);
        }
        return $cache[$table];
    }
}

if (!function_exists('po_prog_tables_exist')) {
    function po_prog_tables_exist(mysqli $conn): bool
    {
        return po_prog_table_exists($conn, 'programme_milestones')
            && po_prog_table_exists($conn, 'candidate_milestone_progress')
            && po_prog_table_exists($conn, 'candidate_milestone_log');
    }
}

if (!function_exists('po_prog_states')) {
    function po_prog_states(): array
    {
        return [
            'not_started' => 'Not started', 'in_progress' => 'In progress',
            'achieved' => 'Achieved', 'missed' => 'Missed', 'waived' => 'Waived',
        ];
    }
}

if (!function_exists('po_prog_state_class')) {
    function po_prog_state_class(string $state): string
    {
        return match ($state) {
            'achieved' => 'active', 'in_progress' => 'info', 'missed' => 'danger',
            default => 'neutral',
        };
    }
}

if (!function_exists('po_prog_status_labels')) {
    function po_prog_status_labels(): array
    {
        return [
            'on_track' => 'On track', 'at_risk' => 'At risk', 'delayed' => 'Delayed',
            'completed' => 'Completed', 'no_milestones' => 'No milestones',
        ];
    }
}

if (!function_exists('po_prog_status_class')) {
    function po_prog_status_class(string $status): string
    {
        return match ($status) {
            'on_track' => 'active', 'at_risk' => 'warning', 'delayed' => 'danger',
            'completed' => 'completed', default => 'neutral',
        };
    }
}

if (!function_exists('po_prog_stages')) {
    function po_prog_stages(): array
    {
        return ['selected' => 'Selected', 'onboarded' => 'Onboarded', 'active' => 'Active', 'completed' => 'Completed'];
    }
}

/*
| Evaluate one candidate against one milestone.
| Manual record wins; otherwise status is derived from linked deliverables
| (all verified = achieved, any submission = in progress).
*/
if (!function_exists('po_prog_eval_milestone')) {
    function po_prog_eval_milestone(array $m, ?array $manual, array $linked, array $subs, int $candidateId, string $today, string $soon): array
    {
        $linkedCount = count($linked);
        $verified = 0;
        $started = 0;
        $latestVerified = null;
        foreach ($linked as $d) {
            $s = $subs[$d['id'] . '|' . $candidateId] ?? null;
            if ($s) {
                $started++;
                if ($s['status'] === 'verified') {
                    $verified++;
                    if (!empty($s['verified_at']) && ($latestVerified === null || $s['verified_at'] > $latestVerified)) {
                        $latestVerified = $s['verified_at'];
                    }
                }
            }
        }

        $achievedOn = null;
        $notes = null;
        if ($manual) {
            $state = (string) $manual['status'];
            $source = 'manual';
            $achievedOn = $manual['achieved_on'] ?: null;
            $notes = $manual['notes'] ?? null;
        } elseif ($linkedCount > 0 && $verified === $linkedCount) {
            $state = 'achieved';
            $source = 'deliverables';
            $achievedOn = $latestVerified ? substr((string) $latestVerified, 0, 10) : null;
        } elseif ($linkedCount > 0 && $started > 0) {
            $state = 'in_progress';
            $source = 'deliverables';
        } else {
            $state = 'not_started';
            $source = 'none';
        }

        $due = !empty($m['due_date']) ? (string) $m['due_date'] : null;
        $done = in_array($state, ['achieved', 'waived'], true);
        $overdue = !$done && ($state === 'missed' || ($due !== null && $due < $today));
        $dueSoon = !$done && !$overdue && $due !== null && $due <= $soon;

        return [
            'milestone_id' => (int) $m['id'], 'title' => $m['title'], 'due_date' => $due,
            'priority' => $m['priority'] ?? null,
            'state' => $state, 'source' => $source, 'achieved_on' => $achievedOn, 'notes' => $notes,
            'linked' => $linkedCount, 'verified' => $verified,
            'done' => $done, 'overdue' => $overdue, 'due_soon' => $dueSoon,
            'at_risk' => $dueSoon && $state === 'not_started',
            'late_achieved' => $state === 'achieved' && $achievedOn !== null && $due !== null && $achievedOn > $due,
            'days_late' => ($overdue && $due !== null) ? max(0, (int) floor((strtotime($today) - strtotime($due)) / 86400)) : 0,
        ];
    }
}

/*
| Build candidate progression data for the officer's scope.
| $filter (all optional): programme_id, cohort_id, candidate_id.
| Returns ['candidates' => [...], 'milestones' => [id => milestone + stats]].
*/
if (!function_exists('po_prog_build')) {
    function po_prog_build(mysqli $conn, int $officerId, string $scopeCondition, array $filter = []): array
    {
        $out = ['candidates' => [], 'milestones' => []];
        $today = date('Y-m-d');
        $soon = date('Y-m-d', strtotime('+7 days'));

        /* Participants */
        $where = [$scopeCondition, "cp.status <> 'withdrawn'"];
        $params = [$officerId];
        $types = 'i';
        if (!empty($filter['programme_id'])) { $where[] = 'p.id = ?'; $params[] = (int) $filter['programme_id']; $types .= 'i'; }
        if (!empty($filter['cohort_id'])) { $where[] = 'c.id = ?'; $params[] = (int) $filter['cohort_id']; $types .= 'i'; }
        if (!empty($filter['candidate_id'])) { $where[] = 'cp.user_id = ?'; $params[] = (int) $filter['candidate_id']; $types .= 'i'; }
        $stmt = $conn->prepare("
            SELECT cp.user_id AS candidate_id, u.first_name, u.last_name, u.email,
                   cp.status AS participant_status, cp.selected_at, cp.onboarded_at, cp.completed_at,
                   c.id AS cohort_id, c.name AS cohort_name, p.id AS programme_id, p.name AS programme_name
            FROM cohort_participants cp
            INNER JOIN users u ON u.id = cp.user_id
            INNER JOIN cohorts c ON c.id = cp.cohort_id
            INNER JOIN programmes p ON p.id = c.programme_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY u.first_name, u.last_name
        ");
        if (!$stmt) {
            return $out;
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $people = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        /* Milestones in scope */
        $mWhere = [$scopeCondition];
        $mParams = [$officerId];
        $mTypes = 'i';
        if (!empty($filter['programme_id'])) { $mWhere[] = 'p.id = ?'; $mParams[] = (int) $filter['programme_id']; $mTypes .= 'i'; }
        $milestones = [];
        $stmt = $conn->prepare("
            SELECT m.id, m.title, m.programme_id, m.cohort_id, m.due_date, m.status, m.priority, m.progress,
                   p.name AS programme_name, c.name AS cohort_name
            FROM programme_milestones m
            INNER JOIN programmes p ON p.id = m.programme_id
            LEFT JOIN cohorts c ON c.id = m.cohort_id
            WHERE " . implode(' AND ', $mWhere) . "
            ORDER BY m.due_date ASC, m.id ASC
        ");
        if ($stmt) {
            $stmt->bind_param($mTypes, ...$mParams);
            $stmt->execute();
            foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $m) {
                $m['stats'] = ['applicable' => 0, 'not_started' => 0, 'in_progress' => 0, 'achieved' => 0, 'missed' => 0, 'waived' => 0, 'overdue' => 0];
                $milestones[(int) $m['id']] = $m;
            }
            $stmt->close();
        }

        /* Manual records */
        $manualMap = [];
        $stmt = $conn->prepare("
            SELECT cmp.milestone_id, cmp.candidate_id, cmp.status, cmp.achieved_on, cmp.notes
            FROM candidate_milestone_progress cmp
            INNER JOIN programme_milestones m ON m.id = cmp.milestone_id
            INNER JOIN programmes p ON p.id = m.programme_id
            LEFT JOIN cohorts c ON c.id = m.cohort_id
            WHERE {$scopeCondition}
        ");
        if ($stmt) {
            $stmt->bind_param('i', $officerId);
            $stmt->execute();
            foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
                $manualMap[$row['milestone_id'] . '|' . $row['candidate_id']] = $row;
            }
            $stmt->close();
        }

        /* Linked deliverables and submissions (optional modules) */
        $linkedByMilestone = [];
        $subs = [];
        if (po_prog_table_exists($conn, 'programme_deliverables') && po_prog_table_exists($conn, 'deliverable_submissions')) {
            $stmt = $conn->prepare("
                SELECT d.id, d.milestone_id, d.cohort_id
                FROM programme_deliverables d
                INNER JOIN programmes p ON p.id = d.programme_id
                LEFT JOIN cohorts c ON c.id = d.cohort_id
                WHERE {$scopeCondition} AND d.milestone_id IS NOT NULL
            ");
            if ($stmt) {
                $stmt->bind_param('i', $officerId);
                $stmt->execute();
                foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $d) {
                    $linkedByMilestone[(int) $d['milestone_id']][] = ['id' => (int) $d['id'], 'cohort_id' => $d['cohort_id'] === null ? null : (int) $d['cohort_id']];
                }
                $stmt->close();
            }
            $stmt = $conn->prepare("
                SELECT s.deliverable_id, s.candidate_id, s.status, s.verified_at
                FROM deliverable_submissions s
                INNER JOIN programme_deliverables d ON d.id = s.deliverable_id
                INNER JOIN programmes p ON p.id = d.programme_id
                LEFT JOIN cohorts c ON c.id = d.cohort_id
                WHERE {$scopeCondition} AND d.milestone_id IS NOT NULL
                ORDER BY s.id ASC
            ");
            if ($stmt) {
                $stmt->bind_param('i', $officerId);
                $stmt->execute();
                foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $s) {
                    $subs[$s['deliverable_id'] . '|' . $s['candidate_id']] = $s; // latest submission wins
                }
                $stmt->close();
            }
        }

        /* Evaluate each candidate */
        $rows = [];
        foreach ($people as $person) {
            $cid = (int) $person['candidate_id'];
            $items = [];
            $applicable = $achieved = $waived = $missed = $overdue = $atRisk = $dueByNow = 0;
            $maxLate = 0;
            $next = null;

            foreach ($milestones as $mid => &$m) {
                if ((int) $m['programme_id'] !== (int) $person['programme_id']) {
                    continue;
                }
                if ($m['cohort_id'] !== null && (int) $m['cohort_id'] !== (int) $person['cohort_id']) {
                    continue;
                }
                $linked = array_values(array_filter(
                    $linkedByMilestone[$mid] ?? [],
                    static fn(array $d): bool => $d['cohort_id'] === null || $d['cohort_id'] === (int) $person['cohort_id']
                ));
                $e = po_prog_eval_milestone($m, $manualMap[$mid . '|' . $cid] ?? null, $linked, $subs, $cid, $today, $soon);
                $items[] = $e;

                $m['stats']['applicable']++;
                $m['stats'][$e['state']]++;
                if ($e['overdue']) {
                    $m['stats']['overdue']++;
                }

                $applicable++;
                if ($e['state'] === 'achieved') { $achieved++; }
                if ($e['state'] === 'waived') { $waived++; }
                if ($e['state'] === 'missed') { $missed++; }
                if ($e['overdue']) { $overdue++; $maxLate = max($maxLate, $e['days_late']); }
                if ($e['at_risk']) { $atRisk++; }
                if ($e['state'] !== 'waived' && $e['due_date'] !== null && $e['due_date'] <= $today) { $dueByNow++; }
                if (!$e['done'] && $next === null) { $next = $e; }
            }
            unset($m);

            $denominator = $applicable - $waived;
            $progress = $applicable === 0 ? null : ($denominator > 0 ? (int) round(($achieved / $denominator) * 100) : 100);
            $expected = ($applicable === 0 || $denominator <= 0) ? null : (int) round(($dueByNow / $denominator) * 100);

            if ($applicable === 0) {
                $status = 'no_milestones';
            } elseif ($denominator <= 0 || $achieved >= $denominator) {
                $status = 'completed';
            } elseif ($overdue > 0) {
                $status = 'delayed';
            } elseif ($atRisk > 0) {
                $status = 'at_risk';
            } else {
                $status = 'on_track';
            }

            $rows[] = $person + [
                'milestones' => $items, 'applicable' => $applicable, 'achieved' => $achieved,
                'waived' => $waived, 'missed' => $missed, 'overdue' => $overdue, 'at_risk_count' => $atRisk,
                'progress' => $progress, 'expected' => $expected, 'max_days_late' => $maxLate,
                'next' => $next, 'status' => $status,
            ];
        }

        $order = ['delayed' => 0, 'at_risk' => 1, 'on_track' => 2, 'completed' => 3, 'no_milestones' => 4];
        usort($rows, static function (array $a, array $b) use ($order): int {
            return [$order[$a['status']], -$a['max_days_late']] <=> [$order[$b['status']], -$b['max_days_late']];
        });

        $out['candidates'] = $rows;
        $out['milestones'] = $milestones;
        return $out;
    }
}

/*
| Save one candidate's manual milestone status. $status 'auto' removes the manual record.
| Must be called inside a transaction. Returns true when something changed.
*/
if (!function_exists('po_prog_save')) {
    function po_prog_save(
        mysqli $conn,
        int $milestoneId,
        int $candidateId,
        int $cohortId,
        string $status,
        ?string $achievedOn,
        ?string $notes,
        int $officerId
    ): bool {
        $q = $conn->prepare('SELECT status, achieved_on, notes FROM candidate_milestone_progress WHERE milestone_id = ? AND candidate_id = ? FOR UPDATE');
        if (!$q) {
            throw new RuntimeException($conn->error);
        }
        $q->bind_param('ii', $milestoneId, $candidateId);
        $q->execute();
        $old = $q->get_result()->fetch_assoc();
        $q->close();

        $notes = ($notes !== null && trim($notes) !== '') ? trim($notes) : null;

        if ($status === 'auto') {
            if (!$old) {
                return false;
            }
            $q = $conn->prepare('DELETE FROM candidate_milestone_progress WHERE milestone_id = ? AND candidate_id = ?');
            if (!$q) {
                throw new RuntimeException($conn->error);
            }
            $q->bind_param('ii', $milestoneId, $candidateId);
            $q->execute();
            $q->close();
            po_prog_log($conn, $milestoneId, $candidateId, $cohortId, (string) $old['status'], 'auto', $notes, $officerId);
            return true;
        }

        $achievedOn = $status === 'achieved' ? ($achievedOn ?: date('Y-m-d')) : null;
        if ($old && $old['status'] === $status
            && (string) $old['achieved_on'] === (string) $achievedOn
            && (string) ($old['notes'] ?? '') === (string) ($notes ?? '')) {
            return false;
        }

        $q = $conn->prepare("
            INSERT INTO candidate_milestone_progress
                (milestone_id, candidate_id, cohort_id, status, achieved_on, notes, updated_by)
            VALUES (?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE cohort_id = VALUES(cohort_id), status = VALUES(status),
                achieved_on = VALUES(achieved_on), notes = VALUES(notes), updated_by = VALUES(updated_by)
        ");
        if (!$q) {
            throw new RuntimeException($conn->error);
        }
        $q->bind_param('iiisssi', $milestoneId, $candidateId, $cohortId, $status, $achievedOn, $notes, $officerId);
        if (!$q->execute()) {
            $err = $q->error;
            $q->close();
            throw new RuntimeException($err);
        }
        $q->close();
        po_prog_log($conn, $milestoneId, $candidateId, $cohortId, $old ? (string) $old['status'] : 'auto', $status, $notes, $officerId);
        return true;
    }
}

if (!function_exists('po_prog_log')) {
    function po_prog_log(mysqli $conn, int $milestoneId, int $candidateId, int $cohortId, string $from, string $to, ?string $notes, int $userId): void
    {
        $q = $conn->prepare('
            INSERT INTO candidate_milestone_log (milestone_id, candidate_id, cohort_id, from_status, to_status, notes, user_id)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ');
        if (!$q) {
            throw new RuntimeException($conn->error);
        }
        $q->bind_param('iiisssi', $milestoneId, $candidateId, $cohortId, $from, $to, $notes, $userId);
        if (!$q->execute()) {
            $err = $q->error;
            $q->close();
            throw new RuntimeException($err);
        }
        $q->close();
    }
}

if (!function_exists('po_prog_audit')) {
    function po_prog_audit(mysqli $conn, int $officerId, string $action, string $description, int $entityId, string $entityType): void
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
            error_log('[Progression] Unable to prepare activity log: ' . $conn->error);
            return;
        }
        $stmt->bind_param('isssiss', $officerId, $action, $description, $entityType, $entityId, $ip, $agent);
        if (!$stmt->execute()) {
            error_log('[Progression] Unable to write activity log: ' . $stmt->error);
        }
        $stmt->close();
    }
}

if (!function_exists('po_prog_staff_notifications_available')) {
    function po_prog_staff_notifications_available(mysqli $conn): bool
    {
        $tables = $conn->query("SHOW TABLES LIKE 'notifications'");
        if (!$tables) {
            error_log('[Progression] Unable to check staff notification table: ' . $conn->error);
            return false;
        }
        if ($tables->num_rows === 0) {
            return false;
        }
        $columns = $conn->query('SHOW COLUMNS FROM notifications');
        if (!$columns) {
            error_log('[Progression] Unable to inspect staff notification columns: ' . $conn->error);
            return false;
        }
        $names = [];
        while ($column = $columns->fetch_assoc()) {
            $names[$column['Field']] = true;
        }
        return (isset($names['user_id']) || isset($names['recipient_id']))
            && isset($names['title'])
            && (isset($names['message']) || isset($names['body']) || isset($names['description']));
    }
}

if (!function_exists('po_prog_notify_staff')) {
    function po_prog_notify_staff(mysqli $conn, int $staffId, string $title, string $message): bool
    {
        $tables = $conn->query("SHOW TABLES LIKE 'notifications'");
        if (!$tables || $tables->num_rows === 0) {
            return po_prog_notify_staff_by_email($conn, $staffId, $title, $message);
        }
        $columns = $conn->query('SHOW COLUMNS FROM notifications');
        if (!$columns) {
            error_log('[Progression] Unable to inspect staff notification columns: ' . $conn->error);
            return po_prog_notify_staff_by_email($conn, $staffId, $title, $message);
        }
        $names = [];
        while ($column = $columns->fetch_assoc()) {
            $names[$column['Field']] = true;
        }
        $recipientColumn = isset($names['user_id']) ? 'user_id' : (isset($names['recipient_id']) ? 'recipient_id' : null);
        $messageColumn = isset($names['message']) ? 'message' : (isset($names['body']) ? 'body' : (isset($names['description']) ? 'description' : null));
        if ($recipientColumn === null || $messageColumn === null || !isset($names['title'])) {
            error_log('[Progression] Staff notification table has an unsupported schema.');
            return po_prog_notify_staff_by_email($conn, $staffId, $title, $message);
        }

        $fields = [$recipientColumn, 'title', $messageColumn];
        $values = ['?', '?', '?'];
        if (isset($names['is_read'])) {
            $fields[] = 'is_read';
            $values[] = '0';
        }
        if (isset($names['read_at'])) {
            $fields[] = 'read_at';
            $values[] = 'NULL';
        }
        if (isset($names['created_at'])) {
            $fields[] = 'created_at';
            $values[] = 'CURRENT_TIMESTAMP';
        }

        $sqlFields = implode(', ', array_map(static fn(string $field): string => '`' . $field . '`', $fields));
        $stmt = $conn->prepare('INSERT INTO notifications (' . $sqlFields . ') VALUES (' . implode(', ', $values) . ')');
        if (!$stmt) {
            error_log('[Progression] Unable to prepare staff notification: ' . $conn->error);
            return po_prog_notify_staff_by_email($conn, $staffId, $title, $message);
        }
        $title = mb_substr(trim($title), 0, 180);
        $message = trim($message);
        $stmt->bind_param('iss', $staffId, $title, $message);
        $sent = $stmt->execute();
        if (!$sent) {
            error_log('[Progression] Unable to create staff notification: ' . $stmt->error);
        }
        $stmt->close();
        return $sent || po_prog_notify_staff_by_email($conn, $staffId, $title, $message);
    }
}

if (!function_exists('po_prog_notify_staff_by_email')) {
    function po_prog_notify_staff_by_email(mysqli $conn, int $staffId, string $title, string $message): bool
    {
        if (!class_exists('Mailer')) {
            error_log('[Progression] Staff email notifications are unavailable.');
            return false;
        }
        $stmt = $conn->prepare("
            SELECT u.email, u.first_name, u.last_name
            FROM users u
            INNER JOIN roles r ON r.id = u.role_id
            WHERE u.id = ? AND u.status = 'active' AND r.slug <> 'candidate'
            LIMIT 1
        ");
        if (!$stmt) {
            error_log('[Progression] Unable to prepare staff notification recipient lookup: ' . $conn->error);
            return false;
        }
        $stmt->bind_param('i', $staffId);
        if (!$stmt->execute()) {
            error_log('[Progression] Unable to load staff notification recipient: ' . $stmt->error);
            $stmt->close();
            return false;
        }
        $staff = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        $email = trim((string) ($staff['email'] ?? ''));
        if (!$staff || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            error_log('[Progression] Staff notification recipient has no valid email address.');
            return false;
        }

        $name = trim((string) $staff['first_name'] . ' ' . (string) $staff['last_name']);
        $safeTitle = htmlspecialchars(trim($title), ENT_QUOTES, 'UTF-8');
        $safeMessage = nl2br(htmlspecialchars(trim($message), ENT_QUOTES, 'UTF-8'));
        return Mailer::send(
            $email,
            $name,
            trim($title),
            '<!doctype html><html><body><h2>' . $safeTitle . '</h2><p>' . $safeMessage . '</p></body></html>',
            trim($message)
        );
    }
}
