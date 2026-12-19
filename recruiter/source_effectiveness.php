<?php

require_once __DIR__ . '/../includes/bootstrap.php';

require_role('recruiter');

$user = current_user();

$isExport    = (($_GET['export'] ?? '') === 'csv');
$flashes     = $isExport ? '' : render_flashes();
$currentPage = 'source_effectiveness';
$pageTitle   = 'Source Effectiveness & Candidate Acquisition';

require_once __DIR__ . '/_helpers.php';

$conn = Database::getConnection();

$recruiterId = (int)($user['id'] ?? $user['user_id'] ?? 0);

if ($recruiterId <= 0) {
    http_response_code(403);
    exit('Invalid Recruiter account.');
}

$self = url('recruiter/source_effectiveness.php');

/* ==================================================================
 | Constants
 * ==================================================================*/

// Pipeline stages, in the order a candidate moves through them.
const SE_STAGES = [
    1 => 'Applied',
    2 => 'Under review',
    3 => 'Shortlisted',
    4 => 'Assessment',
    5 => 'Interview',
    6 => 'Selected',
    7 => 'Offer',
    8 => 'Hired',
];

// An application counts as "qualified" once it reached this stage or beyond.
const SE_QUALIFIED_STAGE   = 3;   // Shortlisted
const SE_INTERVIEW_STAGE   = 5;   // Interview
const SE_OFFER_STAGE       = 7;   // Offer
const SE_HIRED_STAGE       = 8;   // Hired

// Effectiveness score = weighted share of applications reaching each milestone.
const SE_W_QUALIFIED = 0.5;
const SE_W_INTERVIEW = 0.3;
const SE_W_HIRED     = 0.2;

// Selectable reporting windows (days of application submissions). 0 = all time.
const SE_RANGES = [30, 90, 180, 365, 0];

// Applications a channel needs before it is scored / ranked.
const SE_MIN_SAMPLE = 3;

// Hires (or interviews) a channel needs before a median time is shown.
const SE_MIN_TIME_SAMPLE = 2;

// Safety cap on applications analysed in one request.
const SE_ROW_CAP = 50000;

// Candidates listed in the "record source" panel, and months in the trend.
const SE_RECORD_LIMIT = 25;
const SE_TREND_MONTHS = 12;

const SE_UNKNOWN = 'Not recorded';

// Channels a recruiter can record for a candidate.
const SE_CHANNELS = [
    'job_board'          => 'Job board',
    'company_website'    => 'Company website',
    'employee_referral'  => 'Employee referral',
    'linkedin'           => 'LinkedIn',
    'social_media'       => 'Social media',
    'recruitment_agency' => 'Recruitment agency',
    'campus'             => 'University / campus',
    'career_fair'        => 'Career fair / event',
    'talent_pool'        => 'Talent pool / database',
    'email_campaign'     => 'Email campaign',
    'walk_in'            => 'Walk-in',
    'other'              => 'Other',
];

// Column names that may hold a source on existing tables (text columns only).
const SE_APP_SOURCE_COLUMNS = [
    'source', 'application_source', 'source_channel', 'channel',
    'referral_source', 'utm_source', 'how_heard', 'heard_about',
    'source_of_application',
];

const SE_USER_SOURCE_COLUMNS = [
    'registration_source', 'signup_source', 'source', 'source_channel',
    'referral_source', 'utm_source', 'how_heard', 'heard_about', 'channel',
];

const SE_TEXT_TYPES = ['varchar', 'char', 'text', 'tinytext', 'mediumtext', 'longtext', 'enum'];

/* ==================================================================
 | Helpers (page-local, all prefixed se_)
 * ==================================================================*/

if (!function_exists('se_rows')) {
    /** Runs a SELECT and returns all rows. Never throws: failures are logged and give []. */
    function se_rows(mysqli $conn, string $sql, string $types = '', array $params = []): array
    {
        try {
            if ($types === '') {
                $res = $conn->query($sql);
                if (!$res) {
                    error_log('source_effectiveness.php: ' . $conn->error);
                    return [];
                }
                $rows = [];
                while ($r = $res->fetch_assoc()) $rows[] = $r;
                $res->free();
                return $rows;
            }

            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                error_log('source_effectiveness.php: ' . $conn->error);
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
            error_log('source_effectiveness.php: ' . $t->getMessage());
            return [];
        }
    }
}

if (!function_exists('se_table_exists')) {
    function se_table_exists(mysqli $conn, string $table): bool
    {
        $rows = se_rows(
            $conn,
            'SELECT 1 FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1',
            's',
            [$table]
        );
        return (bool)$rows;
    }
}

if (!function_exists('se_columns')) {
    /** Column name (lower case) => data type (lower case) for a table. */
    function se_columns(mysqli $conn, string $table): array
    {
        $rows = se_rows(
            $conn,
            'SELECT COLUMN_NAME AS c, DATA_TYPE AS t FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            's',
            [$table]
        );
        $out = [];
        foreach ($rows as $r) $out[strtolower((string)$r['c'])] = strtolower((string)$r['t']);
        return $out;
    }
}

if (!function_exists('se_pick_source_column')) {
    /** First whitelisted text column present in $cols, or null. */
    function se_pick_source_column(array $cols, array $candidates): ?string
    {
        foreach ($candidates as $name) {
            if (isset($cols[$name]) && in_array($cols[$name], SE_TEXT_TYPES, true)) return $name;
        }
        return null;
    }
}

if (!function_exists('se_ensure_recorded_table')) {
    /** Creates the table that stores recruiter-recorded sources (additive, IF NOT EXISTS). */
    function se_ensure_recorded_table(mysqli $conn): bool
    {
        if (se_table_exists($conn, 'recruiter_candidate_sources')) return true;

        try {
            $conn->query(
                "CREATE TABLE IF NOT EXISTS recruiter_candidate_sources (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                    candidate_id INT UNSIGNED NOT NULL,
                    source_channel VARCHAR(80) NOT NULL,
                    source_detail VARCHAR(190) NULL,
                    recorded_by INT UNSIGNED NOT NULL,
                    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    PRIMARY KEY (id),
                    UNIQUE KEY uq_rcs_candidate (candidate_id),
                    KEY idx_rcs_channel (source_channel)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
        } catch (Throwable $t) {
            error_log('source_effectiveness.php: ' . $t->getMessage());
        }

        return se_table_exists($conn, 'recruiter_candidate_sources');
    }
}

if (!function_exists('se_norm')) {
    function se_norm(string $value): string
    {
        $value = strtolower(trim($value));
        if ($value === '') return '';
        $value = preg_replace('/[\s_\-\/]+/u', ' ', $value) ?? $value;
        return trim($value);
    }
}

if (!function_exists('se_channel')) {
    /** Groups a raw source value: ['key' => grouping key, 'label' => display label]. */
    function se_channel(?string $raw): array
    {
        static $map = null;

        if ($map === null) {
            $map = [];
            foreach (SE_CHANNELS as $slug => $label) {
                $map[se_norm($slug)]  = $label;
                $map[se_norm($label)] = $label;
            }
        }

        $n = se_norm((string)$raw);
        if ($n === '') return ['key' => '', 'label' => SE_UNKNOWN];

        if (isset($map[$n])) {
            $label = $map[$n];
        } else {
            $cut   = function_exists('mb_substr') ? mb_substr($n, 0, 60) : substr($n, 0, 60);
            $label = ucwords($cut);
        }

        return ['key' => se_norm($label), 'label' => $label];
    }
}

if (!function_exists('se_stage_of')) {
    /** Pipeline stage (1-8) a status belongs to, or null for statuses off the main path. */
    function se_stage_of(?string $status): ?int
    {
        $s = strtolower(trim((string)$status));
        if ($s === '') return null;

        switch ($s) {
            case 'submitted':           return 1;
            case 'under_review':        return 2;
            case 'shortlisted':         return 3;
            case 'assessment':          return 4;
            case 'interview_required':
            case 'interview_scheduled':
            case 'interview_completed': return 5;
            case 'selected':            return 6;
            case 'offer_sent':
            case 'offer_declined':      return 7;
            case 'offer_accepted':      return 8;
            case 'draft':
            case 'rejected':
            case 'withdrawn':
            case 'on_hold':
            case 'waitlisted':          return null;
        }

        if (strpos($s, 'hired') !== false || strpos($s, 'placed') !== false) return 8;
        if (strpos($s, 'offer') !== false)       return 7;
        if (strpos($s, 'select') !== false)      return 6;
        if (strpos($s, 'interview') !== false)   return 5;
        if (strpos($s, 'assess') !== false)      return 4;
        if (strpos($s, 'shortlist') !== false)   return 3;
        if (strpos($s, 'review') !== false)      return 2;
        return null;
    }
}

if (!function_exists('se_days_between')) {
    function se_days_between(?string $from, ?string $to): ?int
    {
        if ($from === null || $to === null || trim($from) === '' || trim($to) === '') return null;
        $a = strtotime($from);
        $b = strtotime($to);
        if ($a === false || $b === false) return null;
        return max(0, (int)floor(($b - $a) / 86400));
    }
}

if (!function_exists('se_median')) {
    function se_median(array $values): ?float
    {
        $n = count($values);
        if ($n === 0) return null;
        sort($values);
        $mid = intdiv($n, 2);
        return $n % 2 === 1
            ? (float)$values[$mid]
            : ((float)$values[$mid - 1] + (float)$values[$mid]) / 2;
    }
}

if (!function_exists('se_pct')) {
    function se_pct(int $part, int $whole): int
    {
        if ($whole <= 0) return 0;
        return (int)min(100, round(($part / $whole) * 100));
    }
}

if (!function_exists('se_pct1')) {
    function se_pct1(int $part, int $whole): float
    {
        if ($whole <= 0) return 0.0;
        return round(min(100, ($part / $whole) * 100), 1);
    }
}

if (!function_exists('se_days_text')) {
    function se_days_text(?float $days): string
    {
        if ($days === null) return 'n/a';
        $rounded = round($days, 1);
        return ($rounded == floor($rounded) ? (string)(int)$rounded : number_format($rounded, 1)) . ' d';
    }
}

if (!function_exists('se_new_bucket')) {
    function se_new_bucket(string $key, string $label): array
    {
        return [
            'key'         => $key,
            'label'       => $label,
            'apps'        => 0,
            'candidates'  => [],
            'qualified'   => 0,
            'interviewed' => 0,
            'offers'      => 0,
            'hires'       => 0,
            'hire_days'   => [],
            'iv_days'     => [],
            'compl_sum'   => 0,
            'compl_n'     => 0,
        ];
    }
}

if (!function_exists('se_csv_cell')) {
    function se_csv_cell($value)
    {
        if ($value === null) return '';
        if (is_int($value) || is_float($value)) return $value;
        $text = (string)$value;
        // Neutralise spreadsheet formula injection.
        if ($text !== '' && strpbrk($text[0], "=+-@\t\r") !== false) return "'" . $text;
        return $text;
    }
}

if (!function_exists('se_stream_csv')) {
    function se_stream_csv(string $filename, array $sections): void
    {
        while (ob_get_level() > 0) ob_end_clean();

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");      // UTF-8 BOM for Excel
        fwrite($out, "sep=;\r\n");         // same list separator as the analytics export

        $first = true;
        foreach ($sections as $section) {
            if (!$first) fwrite($out, "\n");
            $first = false;

            fputcsv($out, [se_csv_cell((string)$section['title'])], ';', '"', '\\');
            fputcsv($out, $section['headers'], ';', '"', '\\');

            foreach ($section['rows'] as $row) {
                $cells = [];
                foreach ($row as $cell) $cells[] = se_csv_cell($cell);
                fputcsv($out, $cells, ';', '"', '\\');
            }
        }

        fclose($out);
        exit;
    }
}

/* ==================================================================
 | Filters
 * ==================================================================*/

$range = isset($_GET['range']) ? (int)$_GET['range'] : 90;
if (!in_array($range, SE_RANGES, true)) $range = 90;

$vacancyId = (int)($_GET['vacancy'] ?? 0);

$today     = new DateTimeImmutable('today');
$fromDay   = $range > 0 ? $today->modify('-' . ($range - 1) . ' days') : null;
$fromStart = $fromDay ? $fromDay->format('Y-m-d 00:00:00') : null;
$toEnd     = $today->modify('+1 day')->format('Y-m-d 00:00:00');

/* ==================================================================
 | Table / column availability
 * ==================================================================*/

$hasOpp        = se_table_exists($conn, 'opportunities');
$hasApp        = se_table_exists($conn, 'applications');
$hasInterviews = se_table_exists($conn, 'recruiter_interviews');
$hasOffers     = se_table_exists($conn, 'recruiter_offers');
$hasHistTable  = se_table_exists($conn, 'application_status_history');
$hasProfiles   = se_table_exists($conn, 'candidate_profiles');
$ready         = $hasOpp && $hasApp;

$hasRecorded = $ready ? se_ensure_recorded_table($conn) : false;

$appCols  = $ready ? se_columns($conn, 'applications') : [];
$userCols = $ready ? se_columns($conn, 'users') : [];

$appSourceCol  = se_pick_source_column($appCols, SE_APP_SOURCE_COLUMNS);
$userSourceCol = se_pick_source_column($userCols, SE_USER_SOURCE_COLUMNS);
$hasUpdated    = isset($appCols['updated_at']);
$sourceReady   = $hasRecorded || $appSourceCol !== null || $userSourceCol !== null;

/* ==================================================================
 | Record sources (POST) - stores recruiter-entered sources only
 * ==================================================================*/

if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
if (empty($_SESSION['se_csrf'])) {
    $_SESSION['se_csrf'] = bin2hex(random_bytes(16));
}
$csrf = (string)$_SESSION['se_csrf'];

$backQuery = static function (array $extra = []) use ($range, $vacancyId): string {
    $q = ['range' => $range];
    if ($vacancyId > 0) $q['vacancy'] = $vacancyId;
    return http_build_query($q + $extra);
};

if ($ready && $hasRecorded && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'record_sources') {

    $token = (string)($_POST['csrf'] ?? '');

    if ($token === '' || !hash_equals($csrf, $token)) {
        http_response_code(400);
        exit('Invalid request token. Please go back, refresh the page and try again.');
    }

    $labelsBySlug = SE_CHANNELS;
    $channelPost  = isset($_POST['channel']) && is_array($_POST['channel']) ? $_POST['channel'] : [];
    $detailPost   = isset($_POST['detail']) && is_array($_POST['detail']) ? $_POST['detail'] : [];

    $wanted = [];
    foreach ($channelPost as $cid => $slug) {
        $cid  = (int)$cid;
        $slug = is_string($slug) ? trim($slug) : '';
        if ($cid <= 0 || $slug === '' || !isset($labelsBySlug[$slug])) continue;

        $detail = isset($detailPost[$cid]) && is_string($detailPost[$cid]) ? trim($detailPost[$cid]) : '';
        $detail = function_exists('mb_substr') ? mb_substr($detail, 0, 190) : substr($detail, 0, 190);

        $wanted[$cid] = [$labelsBySlug[$slug], $detail];
    }

    $saved = 0;

    if ($wanted) {
        // Only candidates who really have an application can be attributed.
        $valid = [];
        foreach (array_chunk(array_keys($wanted), 500) as $chunk) {
            $rows = se_rows(
                $conn,
                'SELECT DISTINCT candidate_id FROM applications WHERE candidate_id IN (' . implode(',', array_map('intval', $chunk)) . ')'
            );
            foreach ($rows as $r) $valid[(int)$r['candidate_id']] = true;
        }

        try {
            $stmt = $conn->prepare(
                'INSERT INTO recruiter_candidate_sources (candidate_id, source_channel, source_detail, recorded_by)
                 VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    source_channel = VALUES(source_channel),
                    source_detail  = VALUES(source_detail),
                    recorded_by    = VALUES(recorded_by)'
            );

            if ($stmt) {
                foreach ($wanted as $cid => [$label, $detail]) {
                    if (!isset($valid[$cid])) continue;
                    $detailOrNull = $detail !== '' ? $detail : null;
                    $stmt->bind_param('issi', $cid, $label, $detailOrNull, $recruiterId);
                    if ($stmt->execute()) $saved++;
                }
                $stmt->close();
            } else {
                error_log('source_effectiveness.php: ' . $conn->error);
            }
        } catch (Throwable $t) {
            error_log('source_effectiveness.php: ' . $t->getMessage());
        }

        if ($saved > 0) {
            rc_activity(
                $conn,
                $recruiterId,
                'candidate_source_recorded',
                'Recorded the acquisition source for ' . $saved . ($saved === 1 ? ' candidate.' : ' candidates.'),
                'report',
                null
            );
        }
    }

    header('Location: ' . $self . '?' . $backQuery(['saved' => $saved]) . '#record');
    exit;
}

$savedCount = isset($_GET['saved']) ? max(0, (int)$_GET['saved']) : null;

/* ==================================================================
 | Vacancy filter options
 * ==================================================================*/

$vacancyOptions = [];
if ($hasOpp) {
    $vacancyOptions = se_rows($conn, 'SELECT id, title, status FROM opportunities ORDER BY id DESC LIMIT 500');
}

$vacancyKnown = false;
foreach ($vacancyOptions as $vo) {
    if ((int)$vo['id'] === $vacancyId) { $vacancyKnown = true; break; }
}
if (!$vacancyKnown) $vacancyId = 0;

/* ==================================================================
 | Load applications in scope
 * ==================================================================*/

$appRows   = [];
$truncated = false;

if ($ready) {

    $openedExpr = 'COALESCE(a.submitted_at, a.created_at)';
    $updExpr    = $hasUpdated ? 'a.updated_at' : 'NULL';

    // Source precedence: recruiter-recorded > application column > user column.
    $srcParts = [];
    $srcJoin  = '';
    if ($hasRecorded) {
        $srcParts[] = "NULLIF(TRIM(rcs.source_channel), '')";
        $srcJoin    = 'LEFT JOIN recruiter_candidate_sources rcs ON rcs.candidate_id = a.candidate_id';
    }
    if ($appSourceCol !== null)  $srcParts[] = "NULLIF(TRIM(a.`{$appSourceCol}`), '')";
    if ($userSourceCol !== null) $srcParts[] = "NULLIF(TRIM(u.`{$userSourceCol}`), '')";
    $srcExpr = $srcParts ? 'COALESCE(' . implode(', ', $srcParts) . ')' : 'NULL';

    if ($hasProfiles) {
        $profJoin   = 'LEFT JOIN (SELECT user_id, MAX(completion_percent) AS completion_percent
                                  FROM candidate_profiles GROUP BY user_id) cp ON cp.user_id = a.candidate_id';
        $profSelect = 'cp.completion_percent';
    } else {
        $profJoin   = '';
        $profSelect = 'NULL AS completion_percent';
    }

    if ($hasInterviews) {
        $ivJoin = "LEFT JOIN (
                       SELECT application_id,
                              COUNT(*)          AS iv_n,
                              MIN(scheduled_at) AS first_iv
                       FROM recruiter_interviews
                       WHERE application_id IS NOT NULL
                         AND status IN ('scheduled', 'completed', 'no_show')
                       GROUP BY application_id
                   ) iv ON iv.application_id = a.id";
        $ivSelect = 'iv.iv_n, iv.first_iv';
    } else {
        $ivJoin   = '';
        $ivSelect = '0 AS iv_n, NULL AS first_iv';
    }

    if ($hasOffers) {
        $ofJoin = "LEFT JOIN (
                       SELECT application_id, COUNT(*) AS offer_n
                       FROM recruiter_offers
                       WHERE status IN ('sent', 'accepted', 'declined')
                       GROUP BY application_id
                   ) ofr ON ofr.application_id = a.id";
        $ofSelect = 'ofr.offer_n';
    } else {
        $ofJoin   = '';
        $ofSelect = '0 AS offer_n';
    }

    $where  = ["a.status <> 'draft'"];
    $types  = '';
    $params = [];

    if ($fromStart !== null) {
        $where[]  = "$openedExpr >= ? AND $openedExpr < ?";
        $types   .= 'ss';
        $params[] = $fromStart;
        $params[] = $toEnd;
    }
    if ($vacancyId > 0) {
        $where[]  = 'a.opportunity_id = ?';
        $types   .= 'i';
        $params[] = $vacancyId;
    }

    $rawRows = se_rows(
        $conn,
        "SELECT a.id, a.candidate_id, a.status, a.opportunity_id,
                $openedExpr AS opened_at, $updExpr AS updated_at,
                $srcExpr AS src_raw, $profSelect,
                $ivSelect, $ofSelect,
                o.title AS opportunity_title,
                u.first_name, u.last_name
         FROM applications a
         INNER JOIN opportunities o ON o.id = a.opportunity_id
         LEFT JOIN users u ON u.id = a.candidate_id
         $srcJoin
         $profJoin
         $ivJoin
         $ofJoin
         WHERE " . implode(' AND ', $where) . "
         ORDER BY a.id ASC
         LIMIT " . (int)SE_ROW_CAP,
        $types,
        $params
    );

    // Keyed by application id so an accidental duplicate join row can never double count.
    foreach ($rawRows as $r) $appRows[(int)$r['id']] = $r;

    $truncated = count($rawRows) >= SE_ROW_CAP;
}

/* ==================================================================
 | Status history (real stage transitions, when usable)
 * ==================================================================*/

$hist        = [];
$historyOk   = false;
$historyTime = false;

if ($ready && $hasHistTable && $appRows) {

    $hc = se_columns($conn, 'application_status_history');

    $timeCol = null;
    foreach (['created_at', 'changed_at', 'updated_at', 'timestamp'] as $c) {
        if (isset($hc[$c])) { $timeCol = $c; break; }
    }
    $usable = isset($hc['application_id'], $hc['previous_status'], $hc['new_status']);

    if ($usable) {
        $historyOk   = true;
        $historyTime = $timeCol !== null;

        $select = 'application_id, previous_status, new_status'
                . ($historyTime ? ', `' . $timeCol . '` AS ev_time' : ', NULL AS ev_time');

        $order = [];
        if ($historyTime)   $order[] = '`' . $timeCol . '` ASC';
        if (isset($hc['id'])) $order[] = 'id ASC';

        foreach (array_chunk(array_keys($appRows), 1000) as $chunk) {
            $rows = se_rows(
                $conn,
                "SELECT $select FROM application_status_history
                 WHERE application_id IN (" . implode(',', array_map('intval', $chunk)) . ')'
                . ($order ? ' ORDER BY ' . implode(', ', $order) : '')
            );
            foreach ($rows as $h) $hist[(int)$h['application_id']][] = $h;
        }
    }
}

/* ==================================================================
 | Aggregation by acquisition channel
 * ==================================================================*/

$buckets    = [];            // channel key => bucket
$overall    = se_new_bucket('__all', 'All channels');
$monthly    = [];            // Y-m => ['apps','qualified','hires','by' => key => n]
$unattrib   = [];            // candidate id => info (candidates without a source)
$totalApps  = count($appRows);
$attributed = 0;

foreach ($appRows as $appId => $r) {

    $status = (string)$r['status'];
    $ivN    = (int)($r['iv_n'] ?? 0);
    $offerN = (int)($r['offer_n'] ?? 0);
    $cid    = (int)($r['candidate_id'] ?? 0);
    $opened = $r['opened_at'] !== null ? (string)$r['opened_at'] : null;
    $hRows  = $hist[$appId] ?? [];

    // --- Furthest stage reached (same rules as the pipeline report) ---
    $base    = se_stage_of($status) ?? 0;
    $histMax = 0;
    foreach ($hRows as $h) {
        foreach ([$h['previous_status'] ?? null, $h['new_status'] ?? null] as $sx) {
            $sg = se_stage_of($sx === null ? null : (string)$sx);
            if ($sg !== null) $histMax = max($histMax, $sg);
        }
    }
    $evidence = 0;
    if ($ivN > 0)    $evidence = 5;
    if ($offerN > 0) $evidence = 7;

    $stage = max($base, $histMax, $evidence);
    if ($stage === 0) {
        $stage = (strtolower($status) === 'rejected' && !$hRows) ? 2 : 1;
    }

    $isQualified   = $stage >= SE_QUALIFIED_STAGE;
    $isInterviewed = $stage >= SE_INTERVIEW_STAGE;
    $isOffered     = $stage >= SE_OFFER_STAGE;
    $isHired       = $stage >= SE_HIRED_STAGE;

    // --- Time to hire ---
    $hireDays = null;
    if ($isHired) {
        $hireAt = null;
        if ($historyTime) {
            foreach ($hRows as $h) {
                if ($h['ev_time'] !== null && strtolower((string)$h['new_status']) === 'offer_accepted') {
                    $hireAt = (string)$h['ev_time'];
                    break;
                }
            }
        }
        $end      = $hireAt ?? ($r['updated_at'] !== null ? (string)$r['updated_at'] : null);
        $hireDays = se_days_between($opened, $end);
    }

    // --- Time to first interview ---
    $ivDays = null;
    if ($ivN > 0 && $r['first_iv'] !== null) {
        $ivDays = se_days_between($opened, (string)$r['first_iv']);
    }

    $completion = $r['completion_percent'] !== null ? (int)$r['completion_percent'] : null;

    // --- Channel ---
    $ch  = se_channel($r['src_raw'] !== null ? (string)$r['src_raw'] : '');
    $key = $ch['key'];

    if ($key !== '') $attributed++;

    if (!isset($buckets[$key])) $buckets[$key] = se_new_bucket($key, $ch['label']);

    foreach ([&$buckets[$key], &$overall] as &$b) {
        $b['apps']++;
        if ($cid > 0) $b['candidates'][$cid] = true;
        if ($isQualified)   $b['qualified']++;
        if ($isInterviewed) $b['interviewed']++;
        if ($isOffered)     $b['offers']++;
        if ($isHired)       $b['hires']++;
        if ($hireDays !== null) $b['hire_days'][] = $hireDays;
        if ($ivDays !== null)   $b['iv_days'][]   = $ivDays;
        if ($completion !== null) {
            $b['compl_sum'] += $completion;
            $b['compl_n']++;
        }
    }
    unset($b);

    // --- Monthly acquisition trend ---
    if ($opened !== null && preg_match('/^(\d{4}-\d{2})/', $opened, $m)) {
        $mk = $m[1];
        if (!isset($monthly[$mk])) $monthly[$mk] = ['apps' => 0, 'qualified' => 0, 'hires' => 0, 'by' => []];
        $monthly[$mk]['apps']++;
        if ($isQualified) $monthly[$mk]['qualified']++;
        if ($isHired)     $monthly[$mk]['hires']++;
        $monthly[$mk]['by'][$key] = ($monthly[$mk]['by'][$key] ?? 0) + 1;
    }

    // --- Candidates still missing a source ---
    if ($key === '' && $cid > 0) {
        if (!isset($unattrib[$cid])) {
            $person = trim((string)($r['first_name'] ?? '') . ' ' . (string)($r['last_name'] ?? ''));
            $unattrib[$cid] = [
                'id'     => $cid,
                'person' => $person !== '' ? $person : 'Candidate',
                'apps'   => 0,
                'last'   => $opened,
                'vacancy' => (string)($r['opportunity_title'] ?? ''),
            ];
        }
        $unattrib[$cid]['apps']++;
        if ($opened !== null && ($unattrib[$cid]['last'] === null || $opened > $unattrib[$cid]['last'])) {
            $unattrib[$cid]['last']    = $opened;
            $unattrib[$cid]['vacancy'] = (string)($r['opportunity_title'] ?? '');
        }
    }
}

/* ==================================================================
 | Derived metrics per channel
 * ==================================================================*/

$finalise = static function (array $b): array {
    $apps = (int)$b['apps'];

    $b['n_candidates']   = count($b['candidates']);
    $b['qualified_rate'] = se_pct1($b['qualified'], $apps);
    $b['interview_rate'] = se_pct1($b['interviewed'], $apps);
    $b['offer_rate']     = se_pct1($b['offers'], $apps);
    $b['hire_rate']      = se_pct1($b['hires'], $apps);

    $b['median_hire'] = count($b['hire_days']) >= SE_MIN_TIME_SAMPLE ? se_median($b['hire_days']) : null;
    $b['median_iv']   = count($b['iv_days']) >= SE_MIN_TIME_SAMPLE ? se_median($b['iv_days']) : null;
    $b['avg_profile'] = $b['compl_n'] > 0 ? (int)round($b['compl_sum'] / $b['compl_n']) : null;

    // Effectiveness score (0-100), only for channels with enough applications.
    $b['score'] = $apps >= SE_MIN_SAMPLE
        ? round(
            SE_W_QUALIFIED * $b['qualified_rate']
            + SE_W_INTERVIEW * $b['interview_rate']
            + SE_W_HIRED * $b['hire_rate'],
            1
        )
        : null;

    return $b;
};

$overallStats = $finalise($overall);

$channels = [];   // attributed channels, ranked
$unknownRow = null;

foreach ($buckets as $key => $b) {
    $row = $finalise($b);
    if ($key === '') {
        $unknownRow = $row;
    } else {
        $channels[] = $row;
    }
}

usort($channels, static function (array $a, array $b): int {
    $sa = $a['score'] === null ? -1.0 : (float)$a['score'];
    $sb = $b['score'] === null ? -1.0 : (float)$b['score'];
    if ($sa !== $sb) return $sb <=> $sa;
    if ($a['apps'] !== $b['apps']) return $b['apps'] <=> $a['apps'];
    return strcasecmp($a['label'], $b['label']);
});

$maxApps = 0;
foreach ($channels as $c) $maxApps = max($maxApps, $c['apps']);
if ($unknownRow) $maxApps = max($maxApps, $unknownRow['apps']);

/* ==================================================================
 | Insights
 * ==================================================================*/

$topVolume = null;
$topScore  = null;
$topQual   = null;
$topHire   = null;
$fastHire  = null;
$weakest   = null;

foreach ($channels as $c) {
    if ($topVolume === null || $c['apps'] > $topVolume['apps']) $topVolume = $c;

    if ($c['score'] === null) continue;

    if ($topScore === null || $c['score'] > $topScore['score']) $topScore = $c;
    if ($topQual === null || $c['qualified_rate'] > $topQual['qualified_rate']) $topQual = $c;
    if ($c['hires'] > 0 && ($topHire === null || $c['hire_rate'] > $topHire['hire_rate'])) $topHire = $c;
    if ($c['median_hire'] !== null && ($fastHire === null || $c['median_hire'] < $fastHire['median_hire'])) $fastHire = $c;
    if ($weakest === null || $c['qualified_rate'] < $weakest['qualified_rate']) $weakest = $c;
}

// Only call a channel "weakest" when there is a real gap and more than one channel is scored.
$scoredCount = 0;
foreach ($channels as $c) if ($c['score'] !== null) $scoredCount++;
if (
    $scoredCount < 2
    || ($weakest !== null && $topQual !== null && $weakest['key'] === $topQual['key'])
    || ($weakest !== null && $weakest['qualified_rate'] >= $overallStats['qualified_rate'])
) {
    $weakest = null;
}

$coveragePct = se_pct($attributed, $totalApps);

/* ==================================================================
 | Monthly trend rows
 * ==================================================================*/

$trend = [];

if ($monthly) {
    $keys  = array_keys($monthly);
    sort($keys);
    $first = new DateTimeImmutable($keys[0] . '-01');
    $last  = new DateTimeImmutable(end($keys) . '-01');

    $cursor = $first;
    $all    = [];
    while ($cursor <= $last) {
        $all[] = $cursor->format('Y-m');
        $cursor = $cursor->modify('+1 month');
    }
    $all = array_slice($all, -SE_TREND_MONTHS);

    $labelByKey = [];
    foreach ($buckets as $k => $b) $labelByKey[$k] = $b['label'];

    foreach ($all as $mk) {
        $m = $monthly[$mk] ?? ['apps' => 0, 'qualified' => 0, 'hires' => 0, 'by' => []];

        $topKey = null;
        $topN   = 0;
        foreach ($m['by'] as $k => $n) {
            if ($k === '') continue;
            if ($n > $topN) { $topN = $n; $topKey = $k; }
        }

        $trend[] = [
            'key'       => $mk,
            'label'     => (new DateTimeImmutable($mk . '-01'))->format('M Y'),
            'apps'      => (int)$m['apps'],
            'qualified' => (int)$m['qualified'],
            'hires'     => (int)$m['hires'],
            'top'       => $topKey !== null ? ($labelByKey[$topKey] ?? '') : '',
            'top_n'     => $topN,
        ];
    }
}

$trendMax = 0;
foreach ($trend as $t) $trendMax = max($trendMax, $t['apps']);

/* ==================================================================
 | CSV export
 * ==================================================================*/

if ($isExport) {

    $channelRowsCsv = [];
    $rank = 0;

    $csvChannels = $channels;
    if ($unknownRow) $csvChannels[] = $unknownRow;

    foreach ($csvChannels as $c) {
        $isUnknown = $c['key'] === '';
        if (!$isUnknown && $c['score'] !== null) $rank++;

        $channelRowsCsv[] = [
            (!$isUnknown && $c['score'] !== null) ? $rank : '',
            $c['label'],
            $c['apps'],
            $totalApps > 0 ? round(($c['apps'] / $totalApps) * 100, 1) : 0,
            $c['n_candidates'],
            $c['qualified'],
            $c['qualified_rate'],
            $c['interviewed'],
            $c['interview_rate'],
            $c['offers'],
            $c['hires'],
            $c['hire_rate'],
            $c['median_iv'] !== null ? round($c['median_iv'], 1) : '',
            $c['median_hire'] !== null ? round($c['median_hire'], 1) : '',
            $c['avg_profile'] ?? '',
            $c['score'] ?? '',
        ];
    }

    $trendRowsCsv = [];
    foreach ($trend as $t) {
        $trendRowsCsv[] = [$t['key'], $t['apps'], $t['qualified'], $t['hires'], $t['top']];
    }

    $scope = [
        ['Applications submitted', $range === 0 ? 'All time' : 'Last ' . $range . ' days'],
        ['Vacancy', 'All vacancies'],
        ['Generated', date('Y-m-d H:i:s')],
    ];
    foreach ($vacancyOptions as $vo) {
        if ((int)$vo['id'] === $vacancyId) $scope[1][1] = (string)$vo['title'];
    }

    se_stream_csv(
        'source-effectiveness_' . $today->format('Y-m-d') . '.csv',
        [
            ['title' => 'Source Effectiveness & Candidate Acquisition - applied filters', 'headers' => ['Filter', 'Value'], 'rows' => $scope],
            [
                'title'   => 'Channel performance',
                'headers' => [
                    'Rank', 'Channel', 'Applications', 'Share of applications %', 'Unique candidates',
                    'Qualified (shortlisted or beyond)', 'Qualified %', 'Interviewed', 'Interview %',
                    'Offers', 'Hires', 'Hire %', 'Median days to first interview',
                    'Median days to hire', 'Avg profile completion %', 'Effectiveness score',
                ],
                'rows'    => $channelRowsCsv,
            ],
            [
                'title'   => 'Monthly acquisition trend',
                'headers' => ['Month', 'Applications', 'Qualified', 'Hires', 'Top channel'],
                'rows'    => $trendRowsCsv,
            ],
        ]
    );
}

/* ==================================================================
 | View helpers
 * ==================================================================*/

$rangeLabel = static function (int $r): string {
    return $r === 0 ? 'All time' : 'Last ' . $r . ' days';
};

$palette = ['#2563eb', '#7c3aed', '#c026d3', '#db2777', '#d97706', '#0891b2', '#0d9488', '#16a34a', '#4f46e5', '#ea580c'];

$exportHref = $self . '?' . $backQuery(['export' => 'csv']);

$sourceMode = [];
if ($hasRecorded)           $sourceMode[] = 'recorded sources';
if ($appSourceCol !== null)  $sourceMode[] = 'applications.' . $appSourceCol;
if ($userSourceCol !== null) $sourceMode[] = 'users.' . $userSourceCol;

$unattribList = array_values($unattrib);
usort($unattribList, static function (array $a, array $b): int {
    return [(string)$b['last'], $a['id']] <=> [(string)$a['last'], $b['id']];
});
$unattribShown = array_slice($unattribList, 0, SE_RECORD_LIMIT);

require __DIR__ . '/_layout_start.php';
?>

<style>
.se-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px;margin-bottom:22px}
.se-stat{padding:20px;border-radius:18px;background:rgba(127,127,127,.08);border:1px solid rgba(127,127,127,.18)}
.se-stat i{display:block;margin-bottom:12px;font-size:20px}
.se-stat strong{display:block;font-size:26px;line-height:1}
.se-stat span{display:block;margin-top:8px;font-size:13px;opacity:.7}
.se-stat small{display:block;margin-top:5px;font-size:11px;opacity:.6}
.se-filters{display:flex;flex-wrap:wrap;gap:14px;align-items:flex-end;margin-bottom:18px}
.se-filters label{display:block;font-size:12px;font-weight:700;margin-bottom:5px;opacity:.75}
.se-filters select{min-width:190px;max-width:320px;padding:9px 12px;border-radius:10px;border:1px solid rgba(127,127,127,.35);background:transparent;color:inherit;font:inherit}
.se-filters select option{color:#111}
.se-insights{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.se-insight{padding:16px;border-radius:14px;border:1px solid rgba(127,127,127,.2);background:rgba(127,127,127,.06)}
.se-insight.is-best{border-color:rgba(22,163,74,.55)}
.se-insight.is-warn{border-color:rgba(217,119,6,.55)}
.se-insight small{display:block;margin-bottom:6px;font-size:12px;font-weight:700;opacity:.65}
.se-insight strong{display:block;font-size:16px}
.se-insight span{display:block;margin-top:6px;font-size:13px;opacity:.75}
.se-bar{height:10px;border-radius:999px;background:rgba(127,127,127,.2);overflow:hidden;min-width:120px}
.se-bar>span{display:block;height:100%;border-radius:999px}
.se-cell small{display:block;opacity:.65;margin-top:3px}
.se-dot{display:inline-block;width:10px;height:10px;border-radius:50%;margin-right:8px}
.se-score{display:inline-block;min-width:44px;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:700;text-align:center;background:rgba(37,99,235,.14);color:#2563eb}
.se-score.is-top{background:rgba(22,163,74,.16);color:#16a34a}
.se-score.is-low{background:rgba(220,38,38,.12);color:#dc2626}
.se-score.is-na{background:rgba(127,127,127,.15);color:inherit;opacity:.7}
.se-muted{opacity:.6}
.se-note{margin-top:14px;font-size:12px;opacity:.65}
.se-alert{margin-bottom:18px;padding:12px 16px;border-radius:12px;font-size:13px;border:1px solid rgba(127,127,127,.3);background:rgba(127,127,127,.08)}
.se-alert.is-ok{border-color:rgba(22,163,74,.5)}
.se-alert.is-warn{border-color:rgba(217,119,6,.55)}
.se-input{width:100%;min-width:140px;padding:8px 10px;border-radius:10px;border:1px solid rgba(127,127,127,.35);background:transparent;color:inherit;font:inherit}
.se-input option{color:#111}
@media(max-width:1000px){.se-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.se-insights{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:620px){.se-stats,.se-insights{grid-template-columns:1fr}}
</style>

<section class="rc-hero">
    <div>
        <span class="rc-eyebrow"><i class="fas fa-share-nodes"></i> Acquisition analytics</span>
        <h2>Source Effectiveness &amp; Candidate Acquisition</h2>
        <p>
            Compare your candidate sourcing channels, measure how well each one turns
            applicants into qualified candidates, interviews and hires, and see which
            channels are worth investing in.
        </p>
        <div class="rc-hero__actions">
            <a class="rc-btn rc-btn--glass" href="<?= e(url('recruiter/sourcing_campaigns.php')) ?>">
                <i class="fas fa-bullhorn"></i> Sourcing Campaigns
            </a>
            <a class="rc-btn rc-btn--glass" href="<?= e(url('recruiter/pipeline_bottlenecks.php')) ?>">
                <i class="fas fa-filter"></i> Pipeline Bottlenecks
            </a>
            <?php if ($ready && $totalApps > 0): ?>
                <a class="rc-btn rc-btn--glass" href="<?= e($exportHref) ?>">
                    <i class="fas fa-file-csv"></i> Export CSV
                </a>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php if (!$ready): ?>

<section class="rc-card rc-space">
    <div class="rc-card__body">
        <div class="rc-empty">
            <i class="fas fa-database"></i>
            <strong>Acquisition data not available</strong>
            <span>The <code>applications</code> and <code>opportunities</code> tables are required for this report.</span>
        </div>
    </div>
</section>

<?php else: ?>

<form method="get" class="se-filters" action="<?= e($self) ?>">
    <div>
        <label for="seRange">Applications submitted</label>
        <select id="seRange" name="range">
            <?php foreach (SE_RANGES as $rg): ?>
                <option value="<?= (int)$rg ?>" <?= $rg === $range ? 'selected' : '' ?>><?= e($rangeLabel($rg)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label for="seVacancy">Vacancy</label>
        <select id="seVacancy" name="vacancy">
            <option value="0">All vacancies</option>
            <?php foreach ($vacancyOptions as $vo): ?>
                <option value="<?= (int)$vo['id'] ?>" <?= (int)$vo['id'] === $vacancyId ? 'selected' : '' ?>>
                    <?= e((string)$vo['title']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <button type="submit" class="rc-btn rc-btn--primary"><i class="fas fa-filter"></i> Apply</button>
    </div>
</form>

<?php if ($savedCount !== null): ?>
    <div class="se-alert <?= $savedCount > 0 ? 'is-ok' : 'is-warn' ?>" role="status">
        <?= $savedCount > 0
            ? number_format($savedCount) . ' candidate source' . ($savedCount === 1 ? '' : 's') . ' saved.'
            : 'No sources were saved. Choose a channel next to at least one candidate.' ?>
    </div>
<?php endif; ?>

<?php if ($truncated): ?>
    <div class="se-alert is-warn">
        More than <?= number_format(SE_ROW_CAP) ?> applications match; only the first
        <?= number_format(SE_ROW_CAP) ?> were analysed. Narrow the period or pick a vacancy.
    </div>
<?php endif; ?>

<section class="se-stats" aria-label="Acquisition summary">
    <div class="se-stat">
        <i class="fas fa-inbox"></i><strong><?= number_format($totalApps) ?></strong>
        <span>Applications analysed</span>
        <small><?= e($rangeLabel($range)) ?> · <?= number_format($overallStats['n_candidates']) ?> unique candidate<?= $overallStats['n_candidates'] === 1 ? '' : 's' ?></small>
    </div>
    <div class="se-stat">
        <i class="fas fa-share-nodes"></i><strong><?= number_format(count($channels)) ?></strong>
        <span>Active channels</span>
        <small><?= $totalApps > 0 ? $coveragePct . '% of applications have a recorded source' : 'No applications in this view' ?></small>
    </div>
    <div class="se-stat">
        <i class="fas fa-user-check"></i>
        <strong><?= $totalApps > 0 ? e(number_format($overallStats['qualified_rate'], 1)) . '%' : '—' ?></strong>
        <span>Qualified rate (all channels)</span>
        <small><?= number_format($overallStats['qualified']) ?> shortlisted or beyond</small>
    </div>
    <div class="se-stat">
        <i class="fas fa-trophy"></i>
        <strong><?= $topScore !== null ? e($topScore['label']) : '—' ?></strong>
        <span>Most effective channel</span>
        <small>
            <?= $topScore !== null
                ? 'Score ' . e(number_format($topScore['score'], 1)) . ' · ' . number_format($topScore['apps']) . ' applications'
                : 'Needs ' . (int)SE_MIN_SAMPLE . '+ applications on a channel' ?>
        </small>
    </div>
</section>

<?php if (!$sourceReady || ($totalApps > 0 && $attributed === 0)): ?>
    <div class="se-alert is-warn">
        <strong>No acquisition sources are on record yet.</strong>
        <?php if ($hasRecorded): ?>
            Use the <a href="#record">Record candidate sources</a> panel below to tell the system where each
            candidate came from; the channel analysis fills in as you record them.
        <?php else: ?>
            The table <code>recruiter_candidate_sources</code> could not be created automatically. Run
            <code>source_effectiveness_setup.sql</code> once, then reload this page.
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($totalApps === 0): ?>

<section class="rc-card rc-space">
    <div class="rc-card__body">
        <div class="rc-empty">
            <i class="fas fa-chart-column"></i>
            <strong>No applications in this view</strong>
            <span>Try a longer period or a different vacancy.</span>
        </div>
    </div>
</section>

<?php else: ?>

<!-- ===================== Findings ===================== -->
<section class="rc-card rc-space" id="findings">
    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">Findings</span>
            <h3>Which channels bring the best candidates</h3>
            <p>Based on the applications above. Channels need at least <?= (int)SE_MIN_SAMPLE ?> applications to be judged.</p>
        </div>
    </div>
    <div class="rc-card__body">
        <div class="se-insights">

            <div class="se-insight <?= $topScore !== null ? 'is-best' : '' ?>">
                <small>Most effective overall</small>
                <?php if ($topScore === null): ?>
                    <strong>Not enough data yet</strong>
                    <span>No channel has <?= (int)SE_MIN_SAMPLE ?> applications on record.</span>
                <?php else: ?>
                    <strong><?= e($topScore['label']) ?></strong>
                    <span>
                        Effectiveness score <?= e(number_format($topScore['score'], 1)) ?>:
                        <?= e(number_format($topScore['qualified_rate'], 1)) ?>% qualified,
                        <?= e(number_format($topScore['interview_rate'], 1)) ?>% interviewed,
                        <?= e(number_format($topScore['hire_rate'], 1)) ?>% hired.
                    </span>
                <?php endif; ?>
            </div>

            <div class="se-insight">
                <small>Highest volume</small>
                <?php if ($topVolume === null): ?>
                    <strong>No attributed channel</strong>
                    <span>Record candidate sources to see volume by channel.</span>
                <?php else: ?>
                    <strong><?= e($topVolume['label']) ?></strong>
                    <span>
                        <?= number_format($topVolume['apps']) ?> applications from
                        <?= number_format($topVolume['n_candidates']) ?> candidate<?= $topVolume['n_candidates'] === 1 ? '' : 's' ?>
                        (<?= se_pct($topVolume['apps'], $totalApps) ?>% of all applications).
                    </span>
                <?php endif; ?>
            </div>

            <div class="se-insight">
                <small>Best at attracting qualified candidates</small>
                <?php if ($topQual === null): ?>
                    <strong>Not enough data yet</strong>
                    <span>Needs a channel with <?= (int)SE_MIN_SAMPLE ?>+ applications.</span>
                <?php else: ?>
                    <strong><?= e($topQual['label']) ?></strong>
                    <span>
                        <?= e(number_format($topQual['qualified_rate'], 1)) ?>% of its applications were shortlisted or went further
                        (<?= number_format($topQual['qualified']) ?> of <?= number_format($topQual['apps']) ?>).
                    </span>
                <?php endif; ?>
            </div>

            <div class="se-insight">
                <small>Best conversion to hire</small>
                <?php if ($topHire === null): ?>
                    <strong>No hires yet</strong>
                    <span>No scored channel has produced a hire in this period.</span>
                <?php else: ?>
                    <strong><?= e($topHire['label']) ?></strong>
                    <span>
                        <?= number_format($topHire['hires']) ?> hire<?= $topHire['hires'] === 1 ? '' : 's' ?>
                        from <?= number_format($topHire['apps']) ?> applications
                        (<?= e(number_format($topHire['hire_rate'], 1)) ?>%).
                    </span>
                <?php endif; ?>
            </div>

            <div class="se-insight">
                <small>Fastest to hire</small>
                <?php if ($fastHire === null): ?>
                    <strong>Not available</strong>
                    <span>Needs a channel with at least <?= (int)SE_MIN_TIME_SAMPLE ?> hires.</span>
                <?php else: ?>
                    <strong><?= e($fastHire['label']) ?></strong>
                    <span>Median <?= e(se_days_text($fastHire['median_hire'])) ?> from application to accepted offer.</span>
                <?php endif; ?>
            </div>

            <div class="se-insight <?= $weakest !== null ? 'is-warn' : '' ?>">
                <small>Needs attention</small>
                <?php if ($weakest === null): ?>
                    <strong>No weak channel flagged</strong>
                    <span>Channels are performing similarly, or too few are scored to compare.</span>
                <?php else: ?>
                    <strong><?= e($weakest['label']) ?></strong>
                    <span>
                        Lowest qualified rate: <?= e(number_format($weakest['qualified_rate'], 1)) ?>%
                        across <?= number_format($weakest['apps']) ?> applications.
                    </span>
                <?php endif; ?>
            </div>

        </div>
    </div>
</section>

<!-- ===================== Channel performance ===================== -->
<section class="rc-card rc-space" id="channels">
    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">Channel performance</span>
            <h3>Acquisition effectiveness by channel</h3>
            <p>Ranked by effectiveness score. Percentages are shares of each channel's applications.</p>
        </div>
    </div>
    <div class="rc-card__body">
        <div class="rc-table-wrap">
            <table class="rc-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Channel</th>
                        <th>Applications</th>
                        <th>Candidates</th>
                        <th>Qualified</th>
                        <th>Interviewed</th>
                        <th>Offers</th>
                        <th>Hires</th>
                        <th>Median days to hire</th>
                        <th>Avg profile</th>
                        <th>Score</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $rank = 0;
                $rows = $channels;
                if ($unknownRow) $rows[] = $unknownRow;

                foreach ($rows as $idx => $c):
                    $isUnknown = $c['key'] === '';
                    $color     = $isUnknown ? '#94a3b8' : $palette[$idx % count($palette)];
                    $ranked    = !$isUnknown && $c['score'] !== null;
                    if ($ranked) $rank++;

                    $scoreClass = 'is-na';
                    if ($ranked) {
                        $scoreClass = '';
                        if ($rank === 1 && $scoredCount > 1) $scoreClass = 'is-top';
                        elseif ($weakest !== null && $c['key'] === $weakest['key']) $scoreClass = 'is-low';
                    }
                ?>
                    <tr>
                        <td><?= $ranked ? (int)$rank : '—' ?></td>
                        <td>
                            <span class="se-dot" style="background:<?= e($color) ?>"></span><strong><?= e($c['label']) ?></strong>
                            <?php if ($isUnknown): ?><div class="se-muted" style="font-size:12px">Not ranked</div><?php endif; ?>
                        </td>
                        <td class="se-cell">
                            <strong><?= number_format($c['apps']) ?></strong>
                            <div class="se-bar"><span style="width:<?= $maxApps > 0 ? se_pct($c['apps'], $maxApps) : 0 ?>%;background:<?= e($color) ?>"></span></div>
                            <small><?= se_pct($c['apps'], $totalApps) ?>% of all</small>
                        </td>
                        <td><?= number_format($c['n_candidates']) ?></td>
                        <td class="se-cell"><strong><?= e(number_format($c['qualified_rate'], 1)) ?>%</strong><small><?= number_format($c['qualified']) ?></small></td>
                        <td class="se-cell"><strong><?= e(number_format($c['interview_rate'], 1)) ?>%</strong><small><?= number_format($c['interviewed']) ?></small></td>
                        <td class="se-cell"><strong><?= e(number_format($c['offer_rate'], 1)) ?>%</strong><small><?= number_format($c['offers']) ?></small></td>
                        <td class="se-cell"><strong><?= e(number_format($c['hire_rate'], 1)) ?>%</strong><small><?= number_format($c['hires']) ?></small></td>
                        <td><?= e(se_days_text($c['median_hire'])) ?></td>
                        <td><?= $c['avg_profile'] !== null ? (int)$c['avg_profile'] . '%' : '—' ?></td>
                        <td>
                            <?php if ($ranked): ?>
                                <span class="se-score <?= e($scoreClass) ?>"><?= e(number_format($c['score'], 1)) ?></span>
                            <?php else: ?>
                                <span class="se-score is-na" title="Needs <?= (int)SE_MIN_SAMPLE ?>+ applications and a recorded source">n/a</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="se-note">
            <strong>Qualified</strong> = reached Shortlisted or any later stage (rejected-at-review applications do not count).
            <strong>Interviewed</strong> = reached the interview stage or has an interview on record.
            <strong>Hires</strong> = accepted offers.
            <strong>Score</strong> = <?= (int)round(SE_W_QUALIFIED * 100) ?>% qualified rate +
            <?= (int)round(SE_W_INTERVIEW * 100) ?>% interview rate +
            <?= (int)round(SE_W_HIRED * 100) ?>% hire rate (0&ndash;100), shown for channels with at least
            <?= (int)SE_MIN_SAMPLE ?> applications. A candidate who applies to several vacancies counts once per application.
            Source is taken from: <?= $sourceMode ? e(implode(', ', $sourceMode)) : 'no source field found' ?>
            (in that order of precedence: recorded source first).
        </p>
    </div>
</section>

<!-- ===================== Monthly trend ===================== -->
<section class="rc-card rc-space" id="trend">
    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">Trend</span>
            <h3>Monthly candidate acquisition</h3>
            <p>Applications received each month, and the channel that supplied the most.</p>
        </div>
    </div>
    <div class="rc-card__body">
        <?php if (!$trend): ?>
            <div class="rc-empty"><i class="fas fa-chart-column"></i><strong>No dated applications</strong></div>
        <?php else: ?>
        <div class="rc-table-wrap">
            <table class="rc-table">
                <thead>
                    <tr>
                        <th>Month</th>
                        <th>Applications</th>
                        <th>Qualified</th>
                        <th>Hires</th>
                        <th>Top channel</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($trend as $t): ?>
                    <tr>
                        <td><strong><?= e($t['label']) ?></strong></td>
                        <td class="se-cell">
                            <strong><?= number_format($t['apps']) ?></strong>
                            <div class="se-bar"><span style="width:<?= $trendMax > 0 ? se_pct($t['apps'], $trendMax) : 0 ?>%;background:#2563eb"></span></div>
                        </td>
                        <td><?= number_format($t['qualified']) ?></td>
                        <td><?= number_format($t['hires']) ?></td>
                        <td>
                            <?php if ($t['top'] !== ''): ?>
                                <?= e($t['top']) ?> <span class="se-muted">(<?= number_format($t['top_n']) ?>)</span>
                            <?php else: ?>
                                <span class="se-muted">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</section>

<!-- ===================== Record sources ===================== -->
<section class="rc-card rc-space" id="record">
    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">Data quality</span>
            <h3>Record candidate sources</h3>
            <p>
                Candidates in this view with no acquisition source. Tell the system where each one came from
                so the analysis above stays accurate.
            </p>
        </div>
    </div>
    <div class="rc-card__body">

        <?php if (!$hasRecorded): ?>

            <div class="rc-empty">
                <i class="fas fa-database"></i>
                <strong>Source recording is not set up</strong>
                <span>Run <code>source_effectiveness_setup.sql</code> once to create <code>recruiter_candidate_sources</code>.</span>
            </div>

        <?php elseif (!$unattribShown): ?>

            <div class="rc-empty">
                <i class="fas fa-circle-check"></i>
                <strong>Every candidate in this view has a source</strong>
                <span>Nothing to record for the selected period.</span>
            </div>

        <?php else: ?>

            <form method="post" action="<?= e($self . '?' . $backQuery()) ?>">
                <input type="hidden" name="action" value="record_sources">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">

                <div class="rc-table-wrap">
                    <table class="rc-table">
                        <thead>
                            <tr>
                                <th>Candidate</th>
                                <th>Latest application</th>
                                <th>Channel</th>
                                <th>Detail (optional)</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($unattribShown as $u): ?>
                            <tr>
                                <td><strong><?= e($u['person']) ?></strong></td>
                                <td class="se-cell">
                                    <?= e($u['vacancy'] !== '' ? $u['vacancy'] : '—') ?>
                                    <small>
                                        <?= $u['last'] !== null ? e(rc_date((string)$u['last'])) : '' ?>
                                        <?= $u['apps'] > 1 ? ' · ' . (int)$u['apps'] . ' applications' : '' ?>
                                    </small>
                                </td>
                                <td>
                                    <select class="se-input" name="channel[<?= (int)$u['id'] ?>]" aria-label="Channel for <?= e($u['person']) ?>">
                                        <option value="">— Skip —</option>
                                        <?php foreach (SE_CHANNELS as $slug => $label): ?>
                                            <option value="<?= e($slug) ?>"><?= e($label) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td>
                                    <input class="se-input" type="text" maxlength="190"
                                           name="detail[<?= (int)$u['id'] ?>]"
                                           placeholder="e.g. campaign, referrer, event"
                                           aria-label="Detail for <?= e($u['person']) ?>">
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div style="margin-top:16px;display:flex;gap:12px;align-items:center;flex-wrap:wrap">
                    <button type="submit" class="rc-btn rc-btn--primary"><i class="fas fa-floppy-disk"></i> Save sources</button>
                    <span class="se-muted" style="font-size:12px">
                        Showing <?= number_format(count($unattribShown)) ?> of <?= number_format(count($unattribList)) ?>
                        candidate<?= count($unattribList) === 1 ? '' : 's' ?> without a source, most recent first.
                        Rows left on &ldquo;Skip&rdquo; are not changed.
                    </span>
                </div>
            </form>

        <?php endif; ?>
    </div>
</section>

<?php endif; ?>

<?php endif; ?>

<?php require __DIR__ . '/_layout_end.php'; ?>
