<?php


if (!function_exists('po_issue_tables_exist')) {
    function po_issue_tables_exist(mysqli $conn): bool
    {
        static $ready = null;
        if ($ready !== null) {
            return $ready;
        }
        $a = $conn->query("SHOW TABLES LIKE 'programme_issues'");
        $b = $conn->query("SHOW TABLES LIKE 'programme_issue_history'");
        return $ready = ($a && $a->num_rows > 0 && $b && $b->num_rows > 0);
    }
}

if (!function_exists('po_issue_statuses')) {
    function po_issue_statuses(): array
    {
        return [
            'open'        => 'Open',
            'assigned'    => 'Assigned',
            'in_progress' => 'In Progress',
            'escalated'   => 'Escalated',
            'on_hold'     => 'On Hold',
            'resolved'    => 'Resolved',
            'closed'      => 'Closed',
        ];
    }
}

if (!function_exists('po_issue_severities')) {
    function po_issue_severities(): array
    {
        return ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High', 'critical' => 'Critical'];
    }
}

if (!function_exists('po_issue_categories')) {
    function po_issue_categories(): array
    {
        return [
            'participant' => 'Participant',
            'activity'    => 'Activity delivery',
            'resource'    => 'Resources',
            'venue'       => 'Venue / logistics',
            'staffing'    => 'Staffing',
            'safety'      => 'Health & safety',
            'technical'   => 'Technical',
            'financial'   => 'Financial',
            'other'       => 'Other',
        ];
    }
}

if (!function_exists('po_issue_types')) {
    function po_issue_types(): array
    {
        return ['issue' => 'Issue', 'incident' => 'Incident'];
    }
}

if (!function_exists('po_issue_closed_states')) {
    function po_issue_closed_states(): array
    {
        return ['resolved', 'closed'];
    }
}

/* Allowed workflow transitions. 'assigned' and 'escalated' are reached through their own forms. */
if (!function_exists('po_issue_transitions')) {
    function po_issue_transitions(): array
    {
        return [
            'open'        => ['in_progress', 'on_hold', 'resolved'],
            'assigned'    => ['in_progress', 'on_hold', 'resolved'],
            'in_progress' => ['on_hold', 'resolved'],
            'escalated'   => ['in_progress', 'on_hold', 'resolved'],
            'on_hold'     => ['in_progress'],
            'resolved'    => ['closed', 'in_progress'],
            'closed'      => ['in_progress'],
        ];
    }
}

if (!function_exists('po_issue_status_class')) {
    function po_issue_status_class(string $status): string
    {
        return match ($status) {
            'open'                  => 'warning',
            'assigned', 'in_progress' => 'info',
            'escalated'             => 'danger',
            'resolved'              => 'active',
            'closed'                => 'completed',
            default                 => 'neutral',
        };
    }
}

if (!function_exists('po_issue_reference')) {
    function po_issue_reference(int $id, string $type = 'issue'): string
    {
        return sprintf('%s-%05d', $type === 'incident' ? 'INC' : 'ISS', $id);
    }
}

if (!function_exists('po_issue_is_overdue')) {
    function po_issue_is_overdue(array $issue): bool
    {
        return !in_array((string) ($issue['status'] ?? ''), po_issue_closed_states(), true)
            && !empty($issue['due_date'])
            && $issue['due_date'] < date('Y-m-d');
    }
}

if (!function_exists('po_issue_age')) {
    function po_issue_age(?string $from, ?string $to = null): string
    {
        $start = $from ? strtotime($from) : false;
        if (!$start) {
            return '—';
        }
        $end = $to ? (strtotime($to) ?: time()) : time();
        $seconds = max(0, $end - $start);
        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        if ($days > 0) {
            return $days . 'd ' . $hours . 'h';
        }
        if ($hours > 0) {
            return $hours . 'h ' . intdiv($seconds % 3600, 60) . 'm';
        }
        return max(1, intdiv($seconds, 60)) . 'm';
    }
}

if (!function_exists('po_issue_log')) {
    function po_issue_log(
        mysqli $conn,
        int $issueId,
        int $userId,
        string $action,
        ?string $from = null,
        ?string $to = null,
        ?string $comment = null
    ): void {
        $stmt = $conn->prepare("
            INSERT INTO programme_issue_history (issue_id, user_id, action, from_value, to_value, comment)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        if (!$stmt) {
            throw new RuntimeException('Unable to prepare issue history: ' . $conn->error);
        }
        $comment = ($comment !== null && $comment !== '') ? $comment : null;
        $stmt->bind_param('iissss', $issueId, $userId, $action, $from, $to, $comment);
        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException('Unable to record issue history: ' . $error);
        }
        $stmt->close();
    }
}

if (!function_exists('po_issue_audit')) {
    function po_issue_audit(mysqli $conn, int $officerId, string $action, string $description, int $issueId): void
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
            VALUES (?, ?, ?, 'programme_issue', ?, ?, ?)
        ");
        if (!$stmt) {
            error_log('[Issues] Unable to prepare activity log: ' . $conn->error);
            return;
        }
        $stmt->bind_param('ississ', $officerId, $action, $description, $issueId, $ip, $agent);
        if (!$stmt->execute()) {
            error_log('[Issues] Unable to write activity log: ' . $stmt->error);
        }
        $stmt->close();
    }
}
