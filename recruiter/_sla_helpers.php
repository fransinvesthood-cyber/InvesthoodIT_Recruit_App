<?php
/**
 * SLA & Turnaround helpers.
 *
 * Every function is prefixed sla_ and guarded so the file is safe to require
 * more than once. Nothing here throws: a failing query is logged and yields an
 * empty result so the page always renders.
 *
 * Concept
 * -------
 * A "timer" is one clock that starts at a recruitment event and stops at the
 * next one (e.g. application submitted -> first reviewed). A timer with no end
 * is still running ("open"). Each timer belongs to a stage, and each stage has
 * an SLA policy (target days, calendar or business days, warning threshold).
 */

/* ==================================================================
 | Configuration (adjust to match your data)
 * ==================================================================*/

// Who may edit SLA targets. Set to false to make the policy panel read-only.
const SLA_RECRUITERS_CAN_EDIT = true;

// Safety cap on rows pulled per stage query.
const SLA_ROW_CAP = 5000;

// Reporting windows (days) a recruiter can pick.
const SLA_RANGES = [30, 90, 180, 365];

// Vacancy statuses that mean "open for applications".
const SLA_OPEN_STATUSES = ['published', 'closing_soon'];

// Vacancy statuses that mean "created but not yet published".
const SLA_PREPUBLISH_STATUSES = ['draft', 'pending', 'pending_approval', 'awaiting_approval', 'approved'];

// Application statuses where a recruiter still owes a first review.
const SLA_AWAITING_REVIEW = ['submitted', 'under_review'];

// Application statuses with no further recruiter work.
const SLA_FINISHED_APP = ['draft', 'rejected', 'withdrawn', 'offer_accepted', 'offer_declined'];

// Offer statuses that stop the offer-response clock.
const SLA_OFFER_DEAD = ['draft', 'withdrawn', 'cancelled', 'expired', 'rescinded'];

// Public holidays (Y-m-d) skipped by business-day SLAs. Maintain every year
// and verify against the official gazette.
const SLA_HOLIDAYS = [
    '2026-01-01', '2026-04-03', '2026-04-06', '2026-04-27', '2026-05-01',
    '2026-06-16', '2026-08-10', '2026-09-24', '2026-12-16', '2026-12-25',
];

/* ==================================================================
 | Stage catalogue
 * ==================================================================*/

if (!function_exists('sla_stages')) {
    /** The stages monitored, with default SLA policy. */
    function sla_stages(): array
    {
        return [
            'vacancy_publish' => [
                'label' => 'Vacancy publication', 'subject' => 'vacancy', 'icon' => 'fa-bullhorn',
                'clock' => 'Vacancy created → published',
                'target' => 3, 'type' => 'business', 'warn' => 80,
            ],
            'app_review' => [
                'label' => 'Application review', 'subject' => 'application', 'icon' => 'fa-inbox',
                'clock' => 'Application submitted → first review',
                'target' => 3, 'type' => 'business', 'warn' => 80,
            ],
            'app_interview' => [
                'label' => 'Interview scheduling', 'subject' => 'application', 'icon' => 'fa-calendar-plus',
                'clock' => 'Reviewed → first interview scheduled',
                'target' => 10, 'type' => 'business', 'warn' => 80,
            ],
            'interview_outcome' => [
                'label' => 'Interview outcome', 'subject' => 'interview', 'icon' => 'fa-gavel',
                'clock' => 'Interview held → outcome recorded',
                'target' => 2, 'type' => 'business', 'warn' => 75,
            ],
            'offer_response' => [
                'label' => 'Offer response', 'subject' => 'offer', 'icon' => 'fa-file-signature',
                'clock' => 'Offer issued → candidate response',
                'target' => 5, 'type' => 'business', 'warn' => 80,
            ],
            'vacancy_fill' => [
                'label' => 'Time to fill', 'subject' => 'vacancy', 'icon' => 'fa-flag-checkered',
                'clock' => 'Vacancy published → all positions filled',
                'target' => 45, 'type' => 'calendar', 'warn' => 85,
            ],
        ];
    }
}

/* ==================================================================
 | Query helpers
 * ==================================================================*/

if (!function_exists('sla_rows')) {
    function sla_rows(mysqli $conn, string $sql, string $types = '', array $params = []): array
    {
        try {
            if ($types === '') {
                $res = $conn->query($sql);
                if (!$res) {
                    error_log('sla: ' . $conn->error);
                    return [];
                }
                $rows = [];
                while ($r = $res->fetch_assoc()) $rows[] = $r;
                $res->free();
                return $rows;
            }
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                error_log('sla: ' . $conn->error);
                return [];
            }
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $res  = $stmt->get_result();
            $rows = [];
            while ($r = $res->fetch_assoc()) $rows[] = $r;
            $stmt->close();
            return $rows;
        } catch (Throwable $t) {
            error_log('sla: ' . $t->getMessage());
            return [];
        }
    }
}

if (!function_exists('sla_ph')) {
    function sla_ph(array $values): string
    {
        return implode(',', array_fill(0, count($values), '?'));
    }
}

if (!function_exists('sla_has_table')) {
    function sla_has_table(mysqli $conn, string $table): bool
    {
        static $cache = [];
        if (array_key_exists($table, $cache)) return $cache[$table];
        $rows = sla_rows(
            $conn,
            'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1',
            's',
            [$table]
        );
        return $cache[$table] = (bool)$rows;
    }
}

if (!function_exists('sla_has_column')) {
    function sla_has_column(mysqli $conn, string $table, string $column): bool
    {
        static $cache = [];
        $key = $table . '.' . $column;
        if (array_key_exists($key, $cache)) return $cache[$key];
        $rows = sla_rows(
            $conn,
            'SELECT 1 FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1',
            'ss',
            [$table, $column]
        );
        return $cache[$key] = (bool)$rows;
    }
}

if (!function_exists('sla_first_column')) {
    /** First candidate column that exists on the table, or null. Candidates are hard-coded, never user input. */
    function sla_first_column(mysqli $conn, string $table, array $candidates): ?string
    {
        foreach ($candidates as $c) {
            if (sla_has_column($conn, $table, $c)) return $c;
        }
        return null;
    }
}

/* ==================================================================
 | Policies
 * ==================================================================*/

if (!function_exists('sla_ensure_schema')) {
    /** Creates the policy table and seeds defaults. Returns false when the DB user cannot do so. */
    function sla_ensure_schema(mysqli $conn): bool
    {
        static $done = null;
        if ($done !== null) return $done;

        try {
            if (!sla_has_table($conn, 'recruiter_sla_policies')) {
                $ok = $conn->query(
                    "CREATE TABLE IF NOT EXISTS recruiter_sla_policies (
                        stage_key   VARCHAR(40)  NOT NULL PRIMARY KEY,
                        target_days DECIMAL(6,1) NOT NULL,
                        day_type    ENUM('business','calendar') NOT NULL DEFAULT 'business',
                        warning_pct TINYINT UNSIGNED NOT NULL DEFAULT 80,
                        is_active   TINYINT(1)   NOT NULL DEFAULT 1,
                        updated_by  INT NULL,
                        updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
                );
                if (!$ok) {
                    error_log('sla: cannot create policy table: ' . $conn->error);
                    return $done = false;
                }
            }

            $stmt = $conn->prepare(
                'INSERT IGNORE INTO recruiter_sla_policies (stage_key, target_days, day_type, warning_pct, is_active)
                 VALUES (?, ?, ?, ?, 1)'
            );
            if (!$stmt) return $done = false;
            foreach (sla_stages() as $key => $s) {
                $t = (float)$s['target'];
                $d = (string)$s['type'];
                $w = (int)$s['warn'];
                $stmt->bind_param('sdsi', $key, $t, $d, $w);
                $stmt->execute();
            }
            $stmt->close();
            return $done = true;
        } catch (Throwable $t) {
            error_log('sla: ' . $t->getMessage());
            return $done = false;
        }
    }
}

if (!function_exists('sla_load_policies')) {
    /** @return array{0: array<string,array>, 1: bool} policies by stage key, and whether they are persisted */
    function sla_load_policies(mysqli $conn): array
    {
        $policies = [];
        foreach (sla_stages() as $key => $s) {
            $policies[$key] = [
                'target_days' => (float)$s['target'],
                'day_type'    => (string)$s['type'],
                'warning_pct' => (int)$s['warn'],
                'is_active'   => 1,
            ];
        }

        $persisted = sla_ensure_schema($conn);
        if ($persisted) {
            foreach (sla_rows($conn, 'SELECT stage_key, target_days, day_type, warning_pct, is_active FROM recruiter_sla_policies') as $r) {
                $k = (string)$r['stage_key'];
                if (!isset($policies[$k])) continue;
                $policies[$k] = [
                    'target_days' => (float)$r['target_days'],
                    'day_type'    => $r['day_type'] === 'calendar' ? 'calendar' : 'business',
                    'warning_pct' => max(1, min(99, (int)$r['warning_pct'])),
                    'is_active'   => (int)$r['is_active'] === 1 ? 1 : 0,
                ];
            }
        }
        return [$policies, $persisted];
    }
}

if (!function_exists('sla_save_policies')) {
    /** @return array{ok: bool, msg: string} */
    function sla_save_policies(mysqli $conn, array $post, int $userId): array
    {
        if (!sla_ensure_schema($conn)) {
            return ['ok' => false, 'msg' => 'The policy table is not available, so targets cannot be saved.'];
        }

        $clean = [];
        foreach (sla_stages() as $key => $s) {
            $target = filter_var($post['target'][$key] ?? null, FILTER_VALIDATE_FLOAT);
            $warn   = filter_var($post['warn'][$key] ?? null, FILTER_VALIDATE_INT);
            $type   = (string)($post['type'][$key] ?? '');

            if ($target === false || $target < 0.5 || $target > 365) {
                return ['ok' => false, 'msg' => $s['label'] . ': target must be between 0.5 and 365 days.'];
            }
            if ($warn === false || $warn < 50 || $warn > 99) {
                return ['ok' => false, 'msg' => $s['label'] . ': warning threshold must be between 50 and 99 percent.'];
            }
            if (!in_array($type, ['business', 'calendar'], true)) {
                return ['ok' => false, 'msg' => $s['label'] . ': choose business or calendar days.'];
            }
            $clean[$key] = [round((float)$target, 1), $type, (int)$warn, isset($post['active'][$key]) ? 1 : 0];
        }

        try {
            $stmt = $conn->prepare(
                'INSERT INTO recruiter_sla_policies (stage_key, target_days, day_type, warning_pct, is_active, updated_by)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE target_days = VALUES(target_days), day_type = VALUES(day_type),
                     warning_pct = VALUES(warning_pct), is_active = VALUES(is_active), updated_by = VALUES(updated_by)'
            );
            if (!$stmt) return ['ok' => false, 'msg' => 'Could not save the policies.'];
            foreach ($clean as $key => [$t, $d, $w, $a]) {
                $stmt->bind_param('sdsiii', $key, $t, $d, $w, $a, $userId);
                $stmt->execute();
            }
            $stmt->close();
        } catch (Throwable $t) {
            error_log('sla: ' . $t->getMessage());
            return ['ok' => false, 'msg' => 'Could not save the policies.'];
        }
        return ['ok' => true, 'msg' => 'SLA targets saved. They apply to every timer immediately.'];
    }
}

/* ==================================================================
 | CSRF (self-contained)
 * ==================================================================*/

if (!function_exists('sla_csrf_token')) {
    function sla_csrf_token(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) @session_start();
        if (empty($_SESSION['sla_csrf'])) $_SESSION['sla_csrf'] = bin2hex(random_bytes(32));
        return (string)$_SESSION['sla_csrf'];
    }
}

if (!function_exists('sla_csrf_ok')) {
    function sla_csrf_ok(?string $token): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE) @session_start();
        return is_string($token) && !empty($_SESSION['sla_csrf']) && hash_equals((string)$_SESSION['sla_csrf'], $token);
    }
}

/* ==================================================================
 | Time maths
 * ==================================================================*/

if (!function_exists('sla_elapsed_days')) {
    /**
     * Elapsed time in days. Business days skip weekends and SLA_HOLIDAYS and
     * count partial days proportionally.
     */
    function sla_elapsed_days(int $start, int $end, string $type): float
    {
        if ($end <= $start) return 0.0;
        if ($type !== 'business') return ($end - $start) / 86400;

        static $holidays = null;
        if ($holidays === null) $holidays = array_flip(SLA_HOLIDAYS);

        $secs = 0;
        $day  = strtotime('midnight', $start);
        for ($i = 0; $day < $end && $i < 1500; $i++) {
            $next = strtotime('+1 day', $day);
            if ((int)date('N', $day) <= 5 && !isset($holidays[date('Y-m-d', $day)])) {
                $a = max($start, $day);
                $b = min($end, $next);
                if ($b > $a) $secs += $b - $a;
            }
            $day = $next;
        }
        return $secs / 86400;
    }
}

if (!function_exists('sla_fmt_days')) {
    function sla_fmt_days(float $d): string
    {
        if ($d < 0.05) return '0d';
        return rtrim(rtrim(number_format($d, $d < 10 ? 1 : 0), '0'), '.') . 'd';
    }
}

if (!function_exists('sla_percentile')) {
    function sla_percentile(array $sorted, float $p): float
    {
        $n = count($sorted);
        if ($n === 0) return 0.0;
        $i = (int)max(0, min($n - 1, ceil($p * $n) - 1));
        return (float)$sorted[$i];
    }
}

if (!function_exists('sla_person')) {
    function sla_person(array $row): string
    {
        $n = trim((string)($row['first_name'] ?? '') . ' ' . (string)($row['last_name'] ?? ''));
        return $n !== '' ? $n : 'Candidate';
    }
}

/* ==================================================================
 | Timer collection
 * ==================================================================*/

if (!function_exists('sla_timer')) {
    function sla_timer(string $stage, string $subject, string $sub, int $oppId, ?string $oppTitle, $start, $end, string $link): ?array
    {
        $start = $start === null ? '' : (string)$start;
        $end   = $end === null ? '' : (string)$end;
        if ($start === '' || strtotime($start) === false) return null;
        return [
            'stage'     => $stage,
            'subject'   => $subject,
            'sub'       => $sub,
            'opp_id'    => $oppId,
            'opp_title' => $oppTitle !== null && $oppTitle !== '' ? $oppTitle : 'Vacancy not linked',
            'start'     => $start,
            'end'       => ($end !== '' && strtotime($end) !== false) ? $end : null,
            'link'      => $link,
        ];
    }
}

if (!function_exists('sla_status_history')) {
    /** Finds an application status-history table, if the platform has one. */
    function sla_status_history(mysqli $conn): ?array
    {
        foreach (['application_status_history', 'application_status_logs', 'application_history', 'application_status_changes'] as $t) {
            if (!sla_has_table($conn, $t) || !sla_has_column($conn, $t, 'application_id')) continue;
            $status = sla_first_column($conn, $t, ['to_status', 'new_status', 'status']);
            $time   = sla_first_column($conn, $t, ['created_at', 'changed_at']);
            if ($status && $time) return [$t, $status, $time];
        }
        return null;
    }
}

if (!function_exists('sla_review_expr')) {
    /** SQL expression for "first reviewed at" for application alias a, or null when not recorded anywhere. */
    function sla_review_expr(mysqli $conn, ?string &$source = null): ?string
    {
        $col = sla_first_column($conn, 'applications', ['first_reviewed_at', 'reviewed_at', 'review_started_at']);
        if ($col) {
            $source = 'applications.' . $col;
            return 'a.' . $col;
        }
        $h = sla_status_history($conn);
        if ($h) {
            [$t, $s, $c] = $h;
            $source = $t . ' (first status after submitted)';
            return "(SELECT MIN(h.$c) FROM $t h WHERE h.application_id = a.id AND h.$s NOT IN ('draft','submitted'))";
        }
        $source = null;
        return null;
    }
}

if (!function_exists('sla_collect')) {
    /**
     * Collects timers for every stage.
     *
     * @param array $opt  window (Y-m-d H:i:s), opp (int), scope ('all'|'mine'), recruiter (int)
     * @param array $sources  filled with per-stage data-source notes: [stage => [level, note]]
     */
    function sla_collect(mysqli $conn, array $opt, array &$sources): array
    {
        $window = (string)$opt['window'];
        $opp    = (int)($opt['opp'] ?? 0);
        $now    = date('Y-m-d H:i:s');
        $timers = [];
        $cap    = (int)SLA_ROW_CAP;

        $hasOpp = sla_has_table($conn, 'opportunities');
        $hasApp = sla_has_table($conn, 'applications');
        $hasIv  = sla_has_table($conn, 'recruiter_interviews');

        $oppSql    = $opp > 0 ? ' AND o.id = ?' : '';
        $oppTypes  = $opp > 0 ? 'i' : '';
        $oppParams = $opp > 0 ? [$opp] : [];

        $vacLink = static fn(int $id): string => url('recruiter/vacancy_view.php?id=' . $id);

        $unavailable = static function (string $stage, string $why) use (&$sources): void {
            $sources[$stage] = ['unavailable', $why];
        };

        /* ---------- Vacancy publication ---------- */
        if (!$hasOpp) {
            $unavailable('vacancy_publish', 'The opportunities table was not found.');
        } else {
            $pub     = sla_first_column($conn, 'opportunities', ['published_at', 'publish_date', 'published_on', 'date_published']);
            $created = sla_first_column($conn, 'opportunities', ['created_at']);
            if (!$pub || !$created) {
                $unavailable('vacancy_publish', 'Needs opportunities.created_at and a published-at column (published_at).');
            } else {
                $pre = SLA_PREPUBLISH_STATUSES;
                $rows = sla_rows(
                    $conn,
                    "SELECT o.id, o.title, o.organisation, o.$created AS t_start, o.$pub AS t_end
                     FROM opportunities o
                     WHERE ((o.$pub IS NOT NULL AND o.$pub >= ?) OR (o.$pub IS NULL AND o.status IN (" . sla_ph($pre) . ")))
                       $oppSql
                     ORDER BY (o.$pub IS NULL) DESC, o.$created ASC LIMIT $cap",
                    's' . str_repeat('s', count($pre)) . $oppTypes,
                    array_merge([$window], $pre, $oppParams)
                );
                foreach ($rows as $r) {
                    $t = sla_timer('vacancy_publish', (string)($r['title'] ?? 'Vacancy'), (string)($r['organisation'] ?? ''),
                        (int)$r['id'], (string)$r['title'], $r['t_start'], $r['t_end'], $vacLink((int)$r['id']));
                    if ($t) $timers[] = $t;
                }
                $sources['vacancy_publish'] = ['ok', 'opportunities.' . $created . ' → opportunities.' . $pub];
            }
        }

        /* ---------- Application review & interview scheduling ---------- */
        $reviewSource = null;
        $reviewExpr   = ($hasApp ? sla_review_expr($conn, $reviewSource) : null);
        $subExpr      = ($hasApp && sla_has_column($conn, 'applications', 'submitted_at'))
            ? 'COALESCE(a.submitted_at, a.created_at)' : 'a.created_at';

        if (!$hasApp || !$hasOpp) {
            $unavailable('app_review', 'The applications / opportunities tables were not found.');
            $unavailable('app_interview', 'The applications / opportunities tables were not found.');
        } else {
            $base = "a.id, a.application_reference AS ref, a.status, a.opportunity_id, u.first_name, u.last_name, o.title AS opp_title";
            $from = "FROM applications a
                     INNER JOIN opportunities o ON o.id = a.opportunity_id
                     LEFT JOIN users u ON u.id = a.candidate_id
                     WHERE a.status <> 'draft' $oppSql";
            $aw = SLA_AWAITING_REVIEW;

            if ($reviewExpr !== null) {
                $rows = sla_rows(
                    $conn,
                    "SELECT * FROM (SELECT $base, $subExpr AS t_start, $reviewExpr AS t_end $from) x
                     WHERE (x.t_end IS NULL AND x.status IN (" . sla_ph($aw) . ")) OR x.t_end >= ?
                     ORDER BY (x.t_end IS NULL) DESC, x.t_start ASC LIMIT $cap",
                    $oppTypes . str_repeat('s', count($aw)) . 's',
                    array_merge($oppParams, $aw, [$window])
                );
                $sources['app_review'] = ['ok', 'Submitted time → ' . $reviewSource];
            } else {
                $rows = sla_rows(
                    $conn,
                    "SELECT $base, $subExpr AS t_start, NULL AS t_end $from AND a.status IN (" . sla_ph($aw) . ")
                     ORDER BY t_start ASC LIMIT $cap",
                    $oppTypes . str_repeat('s', count($aw)),
                    array_merge($oppParams, $aw)
                );
                $sources['app_review'] = ['partial',
                    'No first-review timestamp or status history exists, so only applications still waiting can be measured. '
                    . 'Completed reviews cannot. Add applications.reviewed_at (or a status-history table) to measure them.'];
            }
            foreach ($rows as $r) {
                $t = sla_timer('app_review', sla_person($r), (string)($r['ref'] ?? ''), (int)$r['opportunity_id'],
                    (string)$r['opp_title'], $r['t_start'], $r['t_end'], $vacLink((int)$r['opportunity_id']));
                if ($t) $timers[] = $t;
            }

            // Interview scheduling.
            if (!$hasIv || !sla_has_column($conn, 'recruiter_interviews', 'created_at')) {
                $unavailable('app_interview', 'Needs recruiter_interviews.created_at to know when an interview was scheduled.');
            } else {
                $startExpr = $reviewExpr !== null ? "COALESCE($reviewExpr, $subExpr)" : $subExpr;
                $excl = array_values(array_unique(array_merge(SLA_FINISHED_APP, SLA_AWAITING_REVIEW)));
                $rows = sla_rows(
                    $conn,
                    "SELECT * FROM (
                        SELECT $base, $startExpr AS t_start,
                               (SELECT MIN(ri.created_at) FROM recruiter_interviews ri
                                 WHERE ri.application_id = a.id AND ri.status <> 'cancelled') AS t_end
                        $from
                     ) x
                     WHERE (x.t_end IS NULL AND x.status NOT IN (" . sla_ph($excl) . ") AND x.status NOT LIKE '%offer%')
                        OR x.t_end >= ?
                     ORDER BY (x.t_end IS NULL) DESC, x.t_start ASC LIMIT $cap",
                    $oppTypes . str_repeat('s', count($excl)) . 's',
                    array_merge($oppParams, $excl, [$window])
                );
                foreach ($rows as $r) {
                    $t = sla_timer('app_interview', sla_person($r), (string)($r['ref'] ?? ''), (int)$r['opportunity_id'],
                        (string)$r['opp_title'], $r['t_start'], $r['t_end'], $vacLink((int)$r['opportunity_id']));
                    if ($t) $timers[] = $t;
                }
                $sources['app_interview'] = $reviewExpr !== null
                    ? ['ok', $reviewSource . ' → first non-cancelled interview created']
                    : ['partial', 'No review timestamp exists, so the clock starts at submission and includes review time.'];
            }
        }

        /* ---------- Interview outcome ---------- */
        if (!$hasIv || !sla_has_column($conn, 'recruiter_interviews', 'outcome')) {
            $unavailable('interview_outcome', 'The recruiter_interviews table (with an outcome column) was not found.');
        } else {
            $outCol = sla_first_column($conn, 'recruiter_interviews', ['outcome_recorded_at', 'outcome_at', 'decided_at', 'outcome_date']);
            $approx = false;
            if ($outCol === null && sla_has_column($conn, 'recruiter_interviews', 'updated_at')) {
                $outCol = 'updated_at';
                $approx = true;
            }
            if ($outCol === null) {
                $unavailable('interview_outcome', 'Needs a column recording when the outcome was set (e.g. outcome_recorded_at).');
            } else {
                if ($hasApp) {
                    $join   = 'LEFT JOIN applications ap ON ap.id = ri.application_id
                               LEFT JOIN opportunities o ON o.id = COALESCE(ri.opportunity_id, ap.opportunity_id)';
                    $oppExp = 'COALESCE(ri.opportunity_id, ap.opportunity_id)';
                } else {
                    $join   = 'LEFT JOIN opportunities o ON o.id = ri.opportunity_id';
                    $oppExp = 'ri.opportunity_id';
                }
                $scopeSql = ($opt['scope'] ?? 'all') === 'mine' ? ' AND ri.recruiter_id = ?' : '';
                $scopeTy  = $scopeSql !== '' ? 'i' : '';
                $scopePa  = $scopeSql !== '' ? [(int)$opt['recruiter']] : [];
                $oppIvSql = $opp > 0 ? " AND $oppExp = ?" : '';

                $rows = sla_rows(
                    $conn,
                    "SELECT ri.id, ri.round_label, ri.scheduled_at AS t_start, ri.status, ri.outcome,
                            CASE WHEN ri.status = 'completed' AND ri.outcome IS NOT NULL AND ri.outcome <> 'pending'
                                 THEN ri.$outCol ELSE NULL END AS t_end,
                            u.first_name, u.last_name, o.id AS opp_id, o.title AS opp_title
                     FROM recruiter_interviews ri
                     LEFT JOIN users u ON u.id = ri.candidate_id
                     $join
                     WHERE ri.status IN ('completed','scheduled') AND ri.scheduled_at < ?
                       $scopeSql $oppIvSql
                       AND ((ri.outcome IS NULL OR ri.outcome = 'pending')
                            OR (ri.status = 'completed' AND ri.$outCol >= ?))
                     ORDER BY ri.scheduled_at ASC LIMIT $cap",
                    's' . $scopeTy . $oppTypes . 's',
                    array_merge([$now], $scopePa, $oppParams, [$window])
                );
                foreach ($rows as $r) {
                    $t = sla_timer('interview_outcome', sla_person($r), (string)($r['round_label'] ?? 'Interview'),
                        (int)($r['opp_id'] ?? 0), (string)($r['opp_title'] ?? ''), $r['t_start'], $r['t_end'],
                        url('recruiter/interviews.php'));
                    if ($t) $timers[] = $t;
                }
                $sources['interview_outcome'] = [$approx ? 'partial' : 'ok',
                    $approx
                        ? 'Outcome time is taken from recruiter_interviews.updated_at, which later edits can move. Add outcome_recorded_at for exact figures.'
                        : 'recruiter_interviews.scheduled_at → recruiter_interviews.' . $outCol];
            }
        }

        /* ---------- Offer response ---------- */
        $offer = null;
        foreach (['offers', 'recruiter_offers', 'job_offers', 'application_offers'] as $t) {
            if (!sla_has_table($conn, $t) || !sla_has_column($conn, $t, 'application_id')) continue;
            $issued = sla_first_column($conn, $t, ['issued_at', 'sent_at', 'created_at']);
            if ($issued) {
                $offer = [
                    $t, $issued,
                    sla_first_column($conn, $t, ['responded_at', 'accepted_at', 'decided_at']),
                    sla_has_column($conn, $t, 'status'),
                ];
                break;
            }
        }
        if (!$offer || !$hasApp || !$hasOpp) {
            $unavailable('offer_response', 'No offers table with application_id and an issued-at column was found.');
        } else {
            [$ot, $oIssued, $oResp, $oStatus] = $offer;
            $dead = SLA_OFFER_DEAD;
            if ($oResp !== null) {
                $cond  = "(ofr.$oResp IS NULL" . ($oStatus ? " AND ofr.status NOT IN (" . sla_ph($dead) . ")" : '') . ") OR ofr.$oResp >= ?";
                $ty    = ($oStatus ? str_repeat('s', count($dead)) : '') . 's';
                $pa    = array_merge($oStatus ? $dead : [], [$window]);
                $endEx = "ofr.$oResp";
            } else {
                $cond  = $oStatus ? "ofr.status NOT IN (" . sla_ph($dead) . ")" : '1=1';
                $ty    = $oStatus ? str_repeat('s', count($dead)) : '';
                $pa    = $oStatus ? $dead : [];
                $endEx = 'NULL';
            }
            $rows = sla_rows(
                $conn,
                "SELECT ofr.id, a.application_reference AS ref, a.opportunity_id, u.first_name, u.last_name,
                        o.title AS opp_title, ofr.$oIssued AS t_start, $endEx AS t_end
                 FROM $ot ofr
                 INNER JOIN applications a ON a.id = ofr.application_id
                 INNER JOIN opportunities o ON o.id = a.opportunity_id
                 LEFT JOIN users u ON u.id = a.candidate_id
                 WHERE ofr.$oIssued IS NOT NULL AND ($cond) $oppSql
                 ORDER BY ofr.$oIssued ASC LIMIT $cap",
                $ty . $oppTypes,
                array_merge($pa, $oppParams)
            );
            foreach ($rows as $r) {
                $t = sla_timer('offer_response', sla_person($r), (string)($r['ref'] ?? ''), (int)$r['opportunity_id'],
                    (string)$r['opp_title'], $r['t_start'], $r['t_end'], url('recruiter/offers.php'));
                if ($t) $timers[] = $t;
            }
            $sources['offer_response'] = $oResp !== null
                ? ['ok', $ot . '.' . $oIssued . ' → ' . $ot . '.' . $oResp]
                : ['partial', 'The offers table has no responded-at column, so only offers still awaiting a response can be measured.'];
        }

        /* ---------- Time to fill ---------- */
        if (!$hasOpp || !$hasApp) {
            $unavailable('vacancy_fill', 'The opportunities / applications tables were not found.');
        } else {
            $pub     = sla_first_column($conn, 'opportunities', ['published_at', 'publish_date', 'published_on', 'date_published']);
            $startEx = $pub ? "COALESCE(o.$pub, o.created_at)" : 'o.created_at';
            $accCol  = sla_first_column($conn, 'applications', ['accepted_at', 'offer_accepted_at', 'updated_at']);
            $accEx   = $accCol ? "a.$accCol" : 'a.created_at';
            $open    = SLA_OPEN_STATUSES;

            $rows = sla_rows(
                $conn,
                "SELECT * FROM (
                    SELECT o.id, o.title, o.organisation, o.status, o.available_positions,
                           $startEx AS t_start,
                           (SELECT COUNT(*) FROM applications a WHERE a.opportunity_id = o.id AND a.status = 'offer_accepted') AS accepted,
                           (SELECT MAX($accEx) FROM applications a WHERE a.opportunity_id = o.id AND a.status = 'offer_accepted') AS last_accept
                    FROM opportunities o WHERE 1=1 $oppSql
                 ) x
                 WHERE (x.available_positions > 0 AND x.accepted >= x.available_positions AND x.last_accept >= ?)
                    OR (x.status IN (" . sla_ph($open) . ") AND NOT (x.available_positions > 0 AND x.accepted >= x.available_positions))
                 ORDER BY x.t_start ASC LIMIT $cap",
                $oppTypes . 's' . str_repeat('s', count($open)),
                array_merge($oppParams, [$window], $open)
            );
            foreach ($rows as $r) {
                $filled = (int)$r['available_positions'] > 0 && (int)$r['accepted'] >= (int)$r['available_positions'];
                $t = sla_timer('vacancy_fill', (string)$r['title'], (string)($r['organisation'] ?? ''), (int)$r['id'],
                    (string)$r['title'], $r['t_start'], $filled ? $r['last_accept'] : null, $vacLink((int)$r['id']));
                if ($t) $timers[] = $t;
            }
            $sources['vacancy_fill'] = ['ok',
                ($pub ? 'opportunities.' . $pub : 'opportunities.created_at') . ' → last accepted offer'
                . ($accCol === 'updated_at' ? ' (approximated by applications.updated_at)' : '')
                . '. A vacancy is filled when accepted offers reach available_positions.'];
            if ($accCol === 'updated_at') $sources['vacancy_fill'][0] = 'partial';
        }

        return $timers;
    }
}

/* ==================================================================
 | Evaluation
 * ==================================================================*/

if (!function_exists('sla_evaluate')) {
    /**
     * Adds elapsed / target / pct / status to each timer; drops inactive stages.
     * status: met | breached (closed) or on_track | at_risk | breached (open).
     */
    function sla_evaluate(array $timers, array $policies): array
    {
        $now = time();
        $out = [];
        foreach ($timers as $t) {
            $p = $policies[$t['stage']] ?? null;
            if (!$p || empty($p['is_active'])) continue;

            $s = strtotime($t['start']);
            $closed = $t['end'] !== null;
            $e = $closed ? strtotime($t['end']) : $now;
            if ($s === false || $e === false || ($closed && $e < $s)) continue;

            $target  = (float)$p['target_days'];
            $elapsed = sla_elapsed_days($s, $e, (string)$p['day_type']);
            $pct     = $target > 0 ? ($elapsed / $target) * 100 : 0;

            if ($closed)                                   $status = $elapsed <= $target ? 'met' : 'breached';
            elseif ($elapsed > $target)                    $status = 'breached';
            elseif ($pct >= (int)$p['warning_pct'])        $status = 'at_risk';
            else                                           $status = 'on_track';

            $t['closed']   = $closed;
            $t['elapsed']  = $elapsed;
            $t['target']   = $target;
            $t['day_type'] = (string)$p['day_type'];
            $t['pct']      = $pct;
            $t['status']   = $status;
            $t['over']     = max(0.0, $elapsed - $target);
            $out[] = $t;
        }
        return $out;
    }
}

if (!function_exists('sla_summarise')) {
    /** Per-stage statistics. */
    function sla_summarise(array $timers): array
    {
        $sum = [];
        foreach (array_keys(sla_stages()) as $k) {
            $sum[$k] = [
                'n' => 0, 'closed' => 0, 'met' => 0, 'closed_breached' => 0,
                'open' => 0, 'open_breached' => 0, 'at_risk' => 0, 'on_track' => 0,
                'over' => 0.0, 'avg' => 0.0, 'median' => 0.0, 'p90' => 0.0, 'compliance' => null,
                '_el' => [],
            ];
        }
        foreach ($timers as $t) {
            $s = &$sum[$t['stage']];
            $s['n']++;
            if ($t['closed']) {
                $s['closed']++;
                $s['_el'][] = $t['elapsed'];
                if ($t['status'] === 'met') $s['met']++; else $s['closed_breached']++;
            } else {
                $s['open']++;
                if ($t['status'] === 'breached')    $s['open_breached']++;
                elseif ($t['status'] === 'at_risk') $s['at_risk']++;
                else                                $s['on_track']++;
            }
            $s['over'] += $t['over'];
            unset($s);
        }
        foreach ($sum as $k => &$s) {
            sort($s['_el']);
            if ($s['_el']) {
                $s['avg']    = array_sum($s['_el']) / count($s['_el']);
                $s['median'] = sla_percentile($s['_el'], 0.5);
                $s['p90']    = sla_percentile($s['_el'], 0.9);
            }
            // Compliance counts breaches still in flight as misses.
            $den = $s['closed'] + $s['open_breached'];
            $s['compliance'] = $den > 0 ? (int)round(($s['met'] / $den) * 100) : null;
            unset($s['_el']);
        }
        unset($s);
        return $sum;
    }
}

if (!function_exists('sla_trend')) {
    /** Compliance of completed timers bucketed by completion date (weekly up to 90 days, monthly beyond). */
    function sla_trend(array $timers, int $range): array
    {
        $weekly = $range <= 90;
        $keyOf  = static function (int $ts) use ($weekly): string {
            return $weekly ? date('Y-m-d', strtotime('monday this week', $ts)) : date('Y-m', $ts);
        };

        $buckets = [];
        $cursor  = strtotime('-' . $range . ' days');
        if (!$weekly) $cursor = strtotime(date('Y-m-01', $cursor));   // month starts only, so +1 month never skips one
        $end     = time();
        while ($cursor <= $end) {
            $k = $keyOf($cursor);
            if (!isset($buckets[$k])) {
                $buckets[$k] = ['label' => $weekly ? date('d M', strtotime($k)) : date('M Y', strtotime($k . '-01')), 'met' => 0, 'n' => 0];
            }
            $cursor = strtotime($weekly ? '+7 days' : '+1 month', $cursor);
        }
        $k = $keyOf($end);   // stepping can overshoot the current period, so make sure it exists
        if (!isset($buckets[$k])) {
            $buckets[$k] = ['label' => $weekly ? date('d M', strtotime($k)) : date('M Y', strtotime($k . '-01')), 'met' => 0, 'n' => 0];
        }
        foreach ($timers as $t) {
            if (!$t['closed']) continue;
            $k = $keyOf(strtotime($t['end']));
            if (!isset($buckets[$k])) continue;
            $buckets[$k]['n']++;
            if ($t['status'] === 'met') $buckets[$k]['met']++;
        }
        return array_values($buckets);
    }
}

if (!function_exists('sla_by_vacancy')) {
    /** Roll-up of breaches and risk per vacancy. */
    function sla_by_vacancy(array $timers): array
    {
        $by = [];
        foreach ($timers as $t) {
            $id = (int)$t['opp_id'];
            if ($id <= 0) continue;
            if (!isset($by[$id])) {
                $by[$id] = ['id' => $id, 'title' => $t['opp_title'], 'stages' => [], 'breach' => 0, 'risk' => 0, 'over' => 0.0, 'fill' => null];
            }
            $v = &$by[$id];
            $k = $t['stage'];
            if (!isset($v['stages'][$k])) $v['stages'][$k] = ['breach' => 0, 'risk' => 0, 'worst' => 0.0];

            if ($t['status'] === 'breached') {
                $v['stages'][$k]['breach']++;
                $v['breach']++;
                $v['over'] += $t['over'];
                $v['stages'][$k]['worst'] = max($v['stages'][$k]['worst'], $t['over']);
            } elseif ($t['status'] === 'at_risk') {
                $v['stages'][$k]['risk']++;
                $v['risk']++;
            }
            if ($k === 'vacancy_fill') $v['fill'] = $t;
            unset($v);
        }
        uasort($by, static function (array $a, array $b): int {
            return [$b['over'], $b['breach'], $b['risk']] <=> [$a['over'], $a['breach'], $a['risk']];
        });
        return $by;
    }
}

if (!function_exists('sla_csv_cell')) {
    /** Neutralises spreadsheet formula injection. */
    function sla_csv_cell($v): string
    {
        $s = (string)$v;
        return ($s !== '' && strpos("=+-@\t\r", $s[0]) !== false) ? "'" . $s : $s;
    }
}
