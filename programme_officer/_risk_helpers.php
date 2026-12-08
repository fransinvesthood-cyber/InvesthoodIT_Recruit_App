<?php
/*
|--------------------------------------------------------------------------
| Programme Risk & Corrective Action helpers
|--------------------------------------------------------------------------
| Loaded from programme_officer/_helpers.php via require_once.
*/

if (!function_exists('po_risk_tables_exist')) {
    function po_risk_tables_exist(mysqli $conn): bool
    {
        static $ready = null;
        if ($ready !== null) {
            return $ready;
        }
        foreach (['programme_risks', 'programme_risk_actions', 'programme_risk_history'] as $table) {
            $r = $conn->query("SHOW TABLES LIKE '{$table}'");
            if (!$r || $r->num_rows === 0) {
                return $ready = false;
            }
        }
        return $ready = true;
    }
}

if (!function_exists('po_risk_categories')) {
    function po_risk_categories(): array
    {
        return [
            'delivery' => 'Programme delivery', 'participation' => 'Candidate participation',
            'resource' => 'Resources', 'financial' => 'Financial', 'compliance' => 'Compliance',
            'safety' => 'Health & safety', 'reputational' => 'Reputational',
            'technical' => 'Technical', 'other' => 'Other',
            'Operational' => 'Operational', 'Candidate progression' => 'Candidate progression',
            'Attendance' => 'Attendance', 'Cohort capacity' => 'Cohort capacity',
            'Staffing' => 'Staffing', 'Technology' => 'Technology',
        ];
    }
}

if (!function_exists('po_risk_statuses')) {
    function po_risk_statuses(): array
    {
        return [
            'identified' => 'Identified', 'mitigating' => 'Mitigating', 'monitoring' => 'Monitoring',
            'materialised' => 'Materialised', 'closed' => 'Closed',
        ];
    }
}

if (!function_exists('po_risk_normalize_status')) {
    function po_risk_normalize_status(string $status): string
    {
        return [
            'open' => 'identified',
            'resolved' => 'closed',
            'accepted' => 'closed',
        ][$status] ?? $status;
    }
}

if (!function_exists('po_risk_open_states')) {
    function po_risk_open_states(): array
    {
        return ['identified', 'mitigating', 'monitoring'];
    }
}

if (!function_exists('po_risk_transitions')) {
    function po_risk_transitions(): array
    {
        return [
            'identified'   => ['mitigating', 'monitoring', 'materialised', 'closed'],
            'mitigating'   => ['monitoring', 'materialised', 'closed'],
            'monitoring'   => ['mitigating', 'materialised', 'closed'],
            'materialised' => ['monitoring', 'closed'],
            'closed'       => ['monitoring'],
        ];
    }
}

if (!function_exists('po_risk_likelihood_levels')) {
    function po_risk_likelihood_levels(): array
    {
        return [1 => 'Rare', 2 => 'Unlikely', 3 => 'Possible', 4 => 'Likely', 5 => 'Almost certain'];
    }
}

if (!function_exists('po_risk_impact_levels')) {
    function po_risk_impact_levels(): array
    {
        return [1 => 'Negligible', 2 => 'Minor', 3 => 'Moderate', 4 => 'Major', 5 => 'Severe'];
    }
}

if (!function_exists('po_risk_rating')) {
    function po_risk_rating(int $score): string
    {
        return $score >= 17 ? 'critical' : ($score >= 10 ? 'high' : ($score >= 5 ? 'medium' : 'low'));
    }
}

if (!function_exists('po_risk_rating_labels')) {
    function po_risk_rating_labels(): array
    {
        return ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High', 'critical' => 'Critical'];
    }
}

if (!function_exists('po_risk_rating_range')) {
    function po_risk_rating_range(string $rating): ?array
    {
        return ['low' => [1, 4], 'medium' => [5, 9], 'high' => [10, 16], 'critical' => [17, 25]][$rating] ?? null;
    }
}

if (!function_exists('po_risk_score_text')) {
    function po_risk_score_text(?int $likelihood, ?int $impact): string
    {
        if (!$likelihood || !$impact) {
            return 'Not assessed';
        }
        $score = $likelihood * $impact;
        return $likelihood . ' × ' . $impact . ' = ' . $score . ' (' . po_risk_rating_labels()[po_risk_rating($score)] . ')';
    }
}

if (!function_exists('po_risk_status_class')) {
    function po_risk_status_class(string $status): string
    {
        return match ($status) {
            'identified' => 'warning',
            'mitigating' => 'info',
            'monitoring' => 'neutral',
            'materialised' => 'danger',
            'closed' => 'completed',
            default => 'neutral',
        };
    }
}

if (!function_exists('po_risk_action_types')) {
    function po_risk_action_types(): array
    {
        return ['preventive' => 'Preventive', 'corrective' => 'Corrective', 'contingency' => 'Contingency'];
    }
}

if (!function_exists('po_risk_action_statuses')) {
    function po_risk_action_statuses(): array
    {
        return ['planned' => 'Planned', 'in_progress' => 'In Progress', 'completed' => 'Completed', 'cancelled' => 'Cancelled'];
    }
}

if (!function_exists('po_risk_action_transitions')) {
    function po_risk_action_transitions(): array
    {
        return [
            'planned' => ['in_progress', 'completed', 'cancelled'],
            'in_progress' => ['planned', 'completed', 'cancelled'],
            'completed' => ['in_progress'],
            'cancelled' => ['planned'],
        ];
    }
}

if (!function_exists('po_risk_reference')) {
    function po_risk_reference(int $id): string
    {
        return sprintf('RSK-%05d', $id);
    }
}

if (!function_exists('po_risk_review_overdue')) {
    function po_risk_review_overdue(array $risk): bool
    {
        return in_array((string) ($risk['status'] ?? ''), po_risk_open_states(), true)
            && !empty($risk['review_date'])
            && $risk['review_date'] < date('Y-m-d');
    }
}

if (!function_exists('po_risk_staff')) {
    function po_risk_staff(mysqli $conn): array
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

if (!function_exists('po_risk_log')) {
    function po_risk_log(
        mysqli $conn,
        int $riskId,
        int $userId,
        string $action,
        ?string $from = null,
        ?string $to = null,
        ?string $comment = null
    ): void {
        $stmt = $conn->prepare("
            INSERT INTO programme_risk_history (risk_id, user_id, action, from_value, to_value, comment)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        if (!$stmt) {
            throw new RuntimeException('Unable to prepare risk history: ' . $conn->error);
        }
        $comment = ($comment !== null && $comment !== '') ? $comment : null;
        $stmt->bind_param('iissss', $riskId, $userId, $action, $from, $to, $comment);
        if (!$stmt->execute()) {
            $error = $stmt->error;
            $stmt->close();
            throw new RuntimeException('Unable to record risk history: ' . $error);
        }
        $stmt->close();
    }
}

if (!function_exists('po_risk_audit')) {
    function po_risk_audit(mysqli $conn, int $officerId, string $action, string $description, int $riskId): void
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
            VALUES (?, ?, ?, 'programme_risk', ?, ?, ?)
        ");
        if (!$stmt) {
            error_log('[Risks] Unable to prepare activity log: ' . $conn->error);
            return;
        }
        $stmt->bind_param('ississ', $officerId, $action, $description, $riskId, $ip, $agent);
        if (!$stmt->execute()) {
            error_log('[Risks] Unable to write activity log: ' . $stmt->error);
        }
        $stmt->close();
    }
}
