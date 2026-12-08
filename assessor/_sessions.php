<?php
/**
 * Assessment Session Management — schema bootstrap & shared helpers.
 * Safe to require_once from any assessor page.
 */

if (!function_exists('sess_ensure_schema')) {
    /**
     * Create the four session tables on first use.
     *
     * Fail-soft: schema problems must never blank the page. If the DB user
     * lacks CREATE TABLE permission, or any DDL fails, we log the error and
     * return. Callers see zero sessions and the module simply renders its
     * empty state until an admin grants the permission or runs the DDL
     * manually.
     */
    function sess_ensure_schema(mysqli $conn): void {
        // as_has_table() lives in _helpers.php and must be available.
        if (!function_exists('as_has_table')) return;

        // Fast path — nothing to do if all four tables already exist.
        $needed  = ['assessment_sessions', 'session_resources', 'session_candidates', 'session_checklist'];
        $missing = false;
        foreach ($needed as $t) {
            if (!as_has_table($conn, $t)) { $missing = true; break; }
        }
        if (!$missing) return;

        try {
            $conn->query("CREATE TABLE IF NOT EXISTS assessment_sessions (
                id INT AUTO_INCREMENT PRIMARY KEY,
                session_code VARCHAR(64) NOT NULL,
                title VARCHAR(255) NOT NULL,
                outcome_id INT NULL,
                assessor_id INT NOT NULL,
                moderator_id INT NULL,
                scheduled_date DATE NOT NULL,
                start_time TIME NOT NULL,
                end_time TIME NOT NULL,
                location VARCHAR(255) DEFAULT NULL,
                room VARCHAR(128) DEFAULT NULL,
                capacity INT NOT NULL DEFAULT 12,
                status ENUM('draft','scheduled','in_progress','completed','cancelled') NOT NULL DEFAULT 'draft',
                readiness_score TINYINT UNSIGNED NOT NULL DEFAULT 0,
                notes TEXT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uk_session_code (session_code),
                KEY idx_session_assessor (assessor_id),
                KEY idx_session_date (scheduled_date),
                KEY idx_session_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            $conn->query("CREATE TABLE IF NOT EXISTS session_resources (
                id INT AUTO_INCREMENT PRIMARY KEY,
                session_id INT NOT NULL,
                resource_type ENUM('equipment','material','personnel','facility','other') NOT NULL DEFAULT 'other',
                resource_name VARCHAR(255) NOT NULL,
                quantity INT NOT NULL DEFAULT 1,
                status ENUM('pending','available','unavailable','substituted') NOT NULL DEFAULT 'pending',
                owner VARCHAR(255) DEFAULT NULL,
                notes TEXT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_res_session (session_id),
                KEY idx_res_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            $conn->query("CREATE TABLE IF NOT EXISTS session_candidates (
                id INT AUTO_INCREMENT PRIMARY KEY,
                session_id INT NOT NULL,
                participant_id INT NOT NULL,
                attempt_id INT NULL,
                attendance_status ENUM('invited','confirmed','declined','attended','absent','withdrawn') NOT NULL DEFAULT 'invited',
                notes TEXT NULL,
                confirmed_at DATETIME NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uk_session_participant (session_id, participant_id),
                KEY idx_cand_session (session_id),
                KEY idx_cand_status (attendance_status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            $conn->query("CREATE TABLE IF NOT EXISTS session_checklist (
                id INT AUTO_INCREMENT PRIMARY KEY,
                session_id INT NOT NULL,
                item_key VARCHAR(64) NOT NULL,
                item_label VARCHAR(255) NOT NULL,
                is_complete TINYINT(1) NOT NULL DEFAULT 0,
                completed_by INT NULL,
                completed_at DATETIME NULL,
                sort_order INT NOT NULL DEFAULT 0,
                KEY idx_chk_session (session_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } catch (Throwable $e) {
            // Log and continue — the page will still load. The module
            // will report zero sessions until CREATE TABLE is permitted.
            error_log('[sess_ensure_schema] ' . $e->getMessage());
        }
    }
}

if (!function_exists('sess_default_checklist')) {
    function sess_default_checklist(): array {
        return [
            ['venue',     'Venue / room booked and confirmed'],
            ['resources', 'Required resources and equipment secured'],
            ['materials', 'Assessment materials and paperwork prepared'],
            ['candidates','All candidates invited and attendance confirmed'],
            ['access',    'Access and reasonable adjustments arranged'],
            ['briefing',  'Pre-session briefing issued to candidates'],
            ['moderator', 'Moderator / witness assigned (if required)'],
            ['safety',    'Safety, environment and conduct checks completed'],
        ];
    }
}

if (!function_exists('sess_seed_checklist')) {
    function sess_seed_checklist(mysqli $conn, int $sessionId): void {
        $s = $conn->prepare("SELECT COUNT(*) c FROM session_checklist WHERE session_id = ?");
        if (!$s) return;
        $s->bind_param('i', $sessionId);
        $s->execute();
        $exists = (int)($s->get_result()->fetch_assoc()['c'] ?? 0);
        $s->close();
        if ($exists > 0) return;

        $ins = $conn->prepare("INSERT INTO session_checklist (session_id,item_key,item_label,sort_order) VALUES (?,?,?,?)");
        if (!$ins) return;
        foreach (sess_default_checklist() as $i => $row) {
            $ins->bind_param('issi', $sessionId, $row[0], $row[1], $i);
            $ins->execute();
        }
        $ins->close();
    }
}

if (!function_exists('sess_load_session')) {
    function sess_load_session(mysqli $conn, int $id, int $assessorId): ?array {
        $s = $conn->prepare("SELECT * FROM assessment_sessions WHERE id = ? AND assessor_id = ? LIMIT 1");
        if (!$s) return null;
        $s->bind_param('ii', $id, $assessorId);
        $s->execute();
        $row = $s->get_result()->fetch_assoc();
        $s->close();
        return $row ?: null;
    }
}

if (!function_exists('sess_load_resources')) {
    function sess_load_resources(mysqli $conn, int $sessionId): array {
        $out = [];
        $s = $conn->prepare("SELECT * FROM session_resources WHERE session_id = ? ORDER BY resource_type, resource_name");
        if (!$s) return $out;
        $s->bind_param('i', $sessionId);
        $s->execute();
        $res = $s->get_result();
        while ($r = $res->fetch_assoc()) $out[] = $r;
        $s->close();
        return $out;
    }
}

if (!function_exists('sess_load_candidates')) {
    function sess_load_candidates(mysqli $conn, int $sessionId): array {
        $out = [];
        $s = $conn->prepare("SELECT sc.*, u.first_name, u.last_name, u.email
                             FROM session_candidates sc
                             LEFT JOIN users u ON u.id = sc.participant_id
                             WHERE sc.session_id = ? ORDER BY u.last_name, u.first_name");
        if (!$s) return $out;
        $s->bind_param('i', $sessionId);
        $s->execute();
        $res = $s->get_result();
        while ($r = $res->fetch_assoc()) $out[] = $r;
        $s->close();
        return $out;
    }
}

if (!function_exists('sess_load_checklist')) {
    function sess_load_checklist(mysqli $conn, int $sessionId): array {
        $out = [];
        $s = $conn->prepare("SELECT * FROM session_checklist WHERE session_id = ? ORDER BY sort_order");
        if (!$s) return $out;
        $s->bind_param('i', $sessionId);
        $s->execute();
        $res = $s->get_result();
        while ($r = $res->fetch_assoc()) $out[] = $r;
        $s->close();
        return $out;
    }
}

if (!function_exists('sess_compute_readiness')) {
    /**
     * Readiness = Schedule 10 + Resources 30 + Candidates 20 + Checklist 40 = 100
     * An empty section contributes 0, deliberately flagging "not defined yet".
     */
    function sess_compute_readiness(array $session, array $resources, array $candidates, array $checklist): array {
        $checks = [];

        // Schedule (10)
        $scheduled = !empty($session['scheduled_date']) && !empty($session['start_time']) && !empty($session['end_time']);
        $checks['schedule'] = [
            'label' => 'Date, time & venue set',
            'done'  => $scheduled ? 1 : 0,
            'total' => 1,
            'points'=> $scheduled ? 10 : 0,
            'max'   => 10,
            'ok'    => $scheduled,
        ];

        // Checklist (40)
        $cTotal = count($checklist);
        $cDone  = 0;
        foreach ($checklist as $c) if ((int)$c['is_complete']) $cDone++;
        $checks['checklist'] = [
            'label' => 'Readiness checklist',
            'done'  => $cDone,
            'total' => $cTotal,
            'points'=> $cTotal > 0 ? (int)round(($cDone / $cTotal) * 40) : 0,
            'max'   => 40,
            'ok'    => $cTotal > 0 && $cDone === $cTotal,
        ];

        // Resources (30)
        $rTotal = count($resources);
        $rReady = 0;
        foreach ($resources as $r) if (in_array($r['status'], ['available','substituted'], true)) $rReady++;
        $checks['resources'] = [
            'label' => 'Resources confirmed',
            'done'  => $rReady,
            'total' => $rTotal,
            'points'=> $rTotal > 0 ? (int)round(($rReady / $rTotal) * 30) : 0,
            'max'   => 30,
            'ok'    => $rTotal > 0 && $rReady === $rTotal,
        ];

        // Candidates (20)
        $caTotal = count($candidates);
        $caReady = 0;
        foreach ($candidates as $c) if (in_array($c['attendance_status'], ['confirmed','attended'], true)) $caReady++;
        $checks['candidates'] = [
            'label' => 'Candidate attendance confirmed',
            'done'  => $caReady,
            'total' => $caTotal,
            'points'=> $caTotal > 0 ? (int)round(($caReady / $caTotal) * 20) : 0,
            'max'   => 20,
            'ok'    => $caTotal > 0 && $caReady === $caTotal,
        ];

        $score = 0;
        foreach ($checks as $c) $score += $c['points'];

        return ['score' => min(100, $score), 'checks' => $checks];
    }
}

if (!function_exists('sess_refresh_readiness')) {
    function sess_refresh_readiness(mysqli $conn, int $sessionId): int {
        $session = null;
        if ($s = $conn->prepare("SELECT * FROM assessment_sessions WHERE id = ?")) {
            $s->bind_param('i', $sessionId);
            $s->execute();
            $session = $s->get_result()->fetch_assoc() ?: null;
            $s->close();
        }
        if (!$session) return 0;

        $readiness = sess_compute_readiness(
            $session,
            sess_load_resources($conn, $sessionId),
            sess_load_candidates($conn, $sessionId),
            sess_load_checklist($conn, $sessionId)
        );

        if ($u = $conn->prepare("UPDATE assessment_sessions SET readiness_score = ? WHERE id = ?")) {
            $u->bind_param('ii', $readiness['score'], $sessionId);
            $u->execute();
            $u->close();
        }
        return $readiness['score'];
    }
}

if (!function_exists('sess_label')) {
    function sess_label(string $status): string {
        return [
            'draft'       => 'Draft',
            'scheduled'   => 'Scheduled',
            'in_progress' => 'In Progress',
            'completed'   => 'Completed',
            'cancelled'   => 'Cancelled',
        ][$status] ?? ucfirst($status);
    }
}

if (!function_exists('sess_class')) {
    function sess_class(string $status): string {
        return [
            'draft'       => 'draft',
            'scheduled'   => 'pending',
            'in_progress' => 'info',
            'completed'   => 'competent',
            'cancelled'   => 'nyc',
        ][$status] ?? 'draft';
    }
}

if (!function_exists('sess_readiness_class')) {
    function sess_readiness_class(int $score): string {
        if ($score >= 80) return 'sess-ready--ok';
        if ($score >= 50) return 'sess-ready--warn';
        return 'sess-ready--bad';
    }
}

if (!function_exists('sess_status_choices')) {
    function sess_status_choices(): array {
        return ['draft','scheduled','in_progress','completed','cancelled'];
    }
}

if (!function_exists('sess_render_styles')) {
    function sess_render_styles(): void {
        static $done = false;
        if ($done) return;
        $done = true;
        ?>
        <style>
        .sess-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:14px;margin:18px 0}
        .sess-stat{padding:16px 18px;border-radius:16px;background:rgba(127,127,127,.06);display:flex;flex-direction:column;gap:4px}
        .sess-stat strong{font-size:24px;line-height:1}
        .sess-stat span{font-size:12px;opacity:.66}
        .sess-toolbar{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;margin:8px 0 14px}
        .sess-tabs{display:flex;flex-wrap:wrap;gap:6px}
        .sess-tabs a{padding:8px 14px;border-radius:999px;background:rgba(127,127,127,.08);color:inherit;text-decoration:none;font-size:13px;font-weight:600}
        .sess-tabs a.is-active{background:#4f46e5;color:#fff}
        .sess-btn{display:inline-flex;align-items:center;gap:6px;padding:9px 14px;border-radius:10px;border:0;cursor:pointer;font-weight:700;font-size:13px;background:#4f46e5;color:#fff;text-decoration:none}
        .sess-btn--ghost{background:rgba(127,127,127,.12);color:inherit}
        .sess-btn--danger{background:#dc2626;color:#fff}
        .sess-table{width:100%;border-collapse:collapse;font-size:14px}
        .sess-table th{text-align:left;padding:10px 8px;font-size:11px;text-transform:uppercase;letter-spacing:.05em;opacity:.55;border-bottom:1px solid rgba(127,127,127,.14)}
        .sess-table td{padding:12px 8px;border-bottom:1px solid rgba(127,127,127,.1);vertical-align:middle}
        .sess-table tr:hover td{background:rgba(79,70,229,.03)}
        .sess-code{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:12px;padding:2px 7px;border-radius:6px;background:rgba(79,70,229,.1);color:#4f46e5}
        .sess-ready{display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:700}
        .sess-ready--ok{background:rgba(16,185,129,.14);color:#059669}
        .sess-ready--warn{background:rgba(245,158,11,.16);color:#b45309}
        .sess-ready--bad{background:rgba(239,68,68,.14);color:#b91c1c}
        .sess-ready__bar{position:relative;height:6px;width:70px;border-radius:99px;background:rgba(127,127,127,.18);overflow:hidden}
        .sess-ready__fill{position:absolute;inset:0 auto 0 0;border-radius:99px}
        .sess-ready__fill--ok{background:#10b981}
        .sess-ready__fill--warn{background:#f59e0b}
        .sess-ready__fill--bad{background:#ef4444}
        .sess-grid{display:grid;grid-template-columns:1.3fr 1fr;gap:18px}
        @media(max-width:900px){.sess-grid{grid-template-columns:1fr}}
        .sess-panel{padding:18px;border-radius:16px;background:rgba(127,127,127,.04)}
        .sess-panel h4{margin:0 0 10px;font-size:15px}
        .sess-panel p.hint{margin:0 0 12px;font-size:12px;opacity:.6}
        .sess-form{display:grid;grid-template-columns:1fr 1fr;gap:14px}
        .sess-form label{display:flex;flex-direction:column;gap:6px;font-size:12px;font-weight:700;opacity:.75}
        .sess-form input,.sess-form select,.sess-form textarea{padding:9px 11px;border-radius:9px;border:1px solid rgba(127,127,127,.22);background:transparent;color:inherit;font:inherit;width:100%}
        .sess-form .full{grid-column:1/-1}
        .sess-form textarea{min-height:80px;resize:vertical}
        .sess-actions{display:flex;justify-content:flex-end;gap:10px;margin-top:16px}
        .sess-row{display:flex;justify-content:space-between;align-items:center;padding:10px 0;border-bottom:1px solid rgba(127,127,127,.1);gap:12px}
        .sess-row:last-child{border-bottom:0}
        .sess-row__main{flex:1;min-width:0}
        .sess-row__main strong{display:block;font-size:14px}
        .sess-row__main span{display:block;font-size:12px;opacity:.65;margin-top:2px}
        .sess-badge{font-size:11px;padding:3px 8px;border-radius:999px;font-weight:700;text-transform:uppercase;letter-spacing:.04em}
        .sess-badge--pending{background:rgba(245,158,11,.16);color:#b45309}
        .sess-badge--available{background:rgba(16,185,129,.15);color:#047857}
        .sess-badge--unavailable{background:rgba(239,68,68,.14);color:#b91c1c}
        .sess-badge--substituted{background:rgba(59,130,246,.14);color:#1d4ed8}
        .sess-badge--invited{background:rgba(127,127,127,.14);color:inherit}
        .sess-badge--confirmed{background:rgba(16,185,129,.15);color:#047857}
        .sess-badge--declined,.sess-badge--absent{background:rgba(239,68,68,.14);color:#b91c1c}
        .sess-badge--attended{background:rgba(79,70,229,.15);color:#4338ca}
        .sess-badge--withdrawn{background:rgba(127,127,127,.14);opacity:.7}
        .sess-empty{padding:32px;text-align:center;border-radius:16px;background:rgba(127,127,127,.05);opacity:.7}
        .sess-check{display:flex;align-items:center;gap:10px;padding:9px 0;border-bottom:1px solid rgba(127,127,127,.08)}
        .sess-check:last-child{border-bottom:0}
        .sess-check input{width:18px;height:18px;accent-color:#4f46e5}
        .sess-check label{font-size:13px;cursor:pointer}
        .sess-inline-form{display:inline}
        .sess-inline-form button{background:none;border:0;color:inherit;opacity:.55;cursor:pointer;padding:4px 6px;border-radius:6px}
        .sess-inline-form button:hover{opacity:1;background:rgba(127,127,127,.1)}
        body.dark-mode .sess-panel,html[data-theme="dark"] .sess-panel{background:rgba(255,255,255,.03)}
        </style>
        <?php
    }
}