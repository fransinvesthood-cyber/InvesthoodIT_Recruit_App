<?php

require_once __DIR__ . '/../includes/bootstrap.php';

require_role('recruiter');

$user        = current_user();
$flashes     = render_flashes();
$currentPage = 'vacancy_forecast';
$pageTitle   = 'Vacancy Fulfilment Forecast';

require_once __DIR__ . '/_helpers.php';

$conn = Database::getConnection();

$recruiterId = (int)($user['id'] ?? $user['user_id'] ?? 0);

if ($recruiterId <= 0) {
    http_response_code(403);
    exit('Invalid Recruiter account.');
}

$self = url('recruiter/vacancy_forecast.php');

/* ==================================================================
 | Constants
 * ==================================================================*/

// Vacancies that are open to applications (same statuses as the other recruiter pages).
const VF_OPEN_STATUSES = ['published', 'closing_soon'];

// Pipeline stages, in the order a candidate moves through them.
const VF_STAGES = [
    1 => 'Applied',
    2 => 'Under review',
    3 => 'Shortlisted',
    4 => 'Assessment',
    5 => 'Interview',
    6 => 'Selected',
    7 => 'Offer',
    8 => 'Hired',
];

const VF_HOLD_LABEL = 'On hold / waitlisted';

// Days an application may sit untouched in a stage before it counts as stuck (0 = on hold).
const VF_STUCK_DAYS = [0 => 21, 1 => 7, 2 => 10, 3 => 7, 4 => 14, 5 => 14, 6 => 5, 7 => 7];

// Starting belief that a candidate passes each step (stage k -> k+1). It is blended with the
// real outcomes below, so thin history cannot produce extreme forecasts.
const VF_PRIOR_PASS = [1 => 0.70, 2 => 0.60, 3 => 0.70, 4 => 0.75, 5 => 0.55, 6 => 0.90, 7 => 0.80];

// How many "virtual" observations the starting belief is worth.
const VF_PRIOR_WEIGHT = 5;

// Days a candidate typically spends in a stage when there is not enough history to measure it.
const VF_DEFAULT_DAYS = [1 => 3, 2 => 5, 3 => 5, 4 => 7, 5 => 10, 6 => 3, 7 => 5];

// Applications on hold / waitlisted: share of normal hire chance kept, and days lost before they resume.
const VF_HOLD_FACTOR = 0.5;
const VF_HOLD_DELAY  = 14;

// Selectable windows (days of application submissions) used to learn conversion rates. 0 = all time.
const VF_RANGES = [180, 365, 730, 0];

// Smallest number of observations before a measured stage duration is trusted.
const VF_MIN_SAMPLE = 3;

// Recent-activity windows.
const VF_ACTIVITY_DAYS = 14;
const VF_INFLOW_DAYS   = 28;
const VF_STALL_DAYS    = 14;

// Fill-likelihood thresholds (percent) for the outlook.
const VF_ON_TRACK_PCT = 70;
const VF_AT_RISK_PCT  = 35;

// Forecasts further out than this are reported as "not forecastable".
const VF_HORIZON_DAYS = 365;

// Rows listed per table, vacancies loaded, and a safety cap on applications analysed.
const VF_LIST_LIMIT    = 50;
const VF_VACANCY_LIMIT = 1000;
const VF_ROW_CAP       = 50000;

// Possible column names (installs differ). The first one that exists is used.
const VF_COL_OPENINGS  = ['positions', 'number_of_positions', 'positions_available', 'openings', 'number_of_openings', 'headcount', 'slots'];
const VF_COL_DEADLINE  = ['deadline', 'closing_date', 'application_deadline', 'closes_at', 'close_date', 'expires_at'];
const VF_REQ_TABLES    = ['recruitment_requisitions', 'requisitions', 'recruiter_requisitions', 'job_requisitions'];
const VF_REQ_LINK      = ['opportunity_id', 'vacancy_id'];
const VF_REQ_HEADCOUNT = ['positions', 'number_of_positions', 'headcount', 'openings', 'positions_required', 'positions_needed', 'quantity'];
const VF_REQ_DATE      = ['required_by', 'required_by_date', 'required_date', 'needed_by', 'target_date', 'target_start_date', 'expected_start_date', 'start_date', 'deadline'];

/* ==================================================================
 | Helpers (page-local, all prefixed vf_)
 * ==================================================================*/

if (!function_exists('vf_rows')) {
    /**
     * Runs a prepared SELECT and returns all rows. Never throws: a failing
     * query is logged and yields an empty result so the page still renders.
     */
    function vf_rows(mysqli $conn, string $sql, string $types = '', array $params = []): array
    {
        try {
            if ($types === '') {
                $res = $conn->query($sql);
                if (!$res) {
                    error_log('vacancy_forecast.php: ' . $conn->error);
                    return [];
                }
                $rows = [];
                while ($r = $res->fetch_assoc()) $rows[] = $r;
                $res->free();
                return $rows;
            }

            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                error_log('vacancy_forecast.php: ' . $conn->error);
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
            error_log('vacancy_forecast.php: ' . $t->getMessage());
            return [];
        }
    }
}

if (!function_exists('vf_columns')) {
    /** Lower-cased column name => real column name for a table ([] when the table is missing). */
    function vf_columns(mysqli $conn, string $table): array
    {
        static $cache = [];
        if (isset($cache[$table])) return $cache[$table];

        $rows = vf_rows(
            $conn,
            'SELECT COLUMN_NAME AS col FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            's',
            [$table]
        );
        $map = [];
        foreach ($rows as $r) $map[strtolower((string)$r['col'])] = (string)$r['col'];
        return $cache[$table] = $map;
    }
}

if (!function_exists('vf_pick')) {
    /** First candidate column that exists in the column map, or null. */
    function vf_pick(array $columns, array $candidates): ?string
    {
        foreach ($candidates as $c) {
            if (isset($columns[$c])) return $columns[$c];
        }
        return null;
    }
}

if (!function_exists('vf_person')) {
    function vf_person(array $row): string
    {
        $name = trim((string)($row['first_name'] ?? '') . ' ' . (string)($row['last_name'] ?? ''));
        return $name !== '' ? $name : 'Candidate';
    }
}

if (!function_exists('vf_ts')) {
    /** Unix time for a date/time string, or null when empty or invalid. */
    function vf_ts(?string $value): ?int
    {
        if ($value === null || trim($value) === '') return null;
        $ts = strtotime($value);
        if ($ts === false || $ts <= 0) return null;
        return $ts;
    }
}

if (!function_exists('vf_end_ts')) {
    /** Like vf_ts, but a date without a time means the end of that day. */
    function vf_end_ts(?string $value): ?int
    {
        if ($value === null) return null;
        $v = trim($value);
        if ($v === '') return null;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) $v .= ' 23:59:59';
        return vf_ts($v);
    }
}

if (!function_exists('vf_days_since')) {
    /** Whole days from a timestamp to now (never negative). */
    function vf_days_since(?int $ts, int $now): ?int
    {
        if ($ts === null) return null;
        return max(0, (int)floor(($now - $ts) / 86400));
    }
}

if (!function_exists('vf_pct')) {
    function vf_pct(int $part, int $whole): int
    {
        if ($whole <= 0) return 0;
        return (int)min(100, round(($part / $whole) * 100));
    }
}

if (!function_exists('vf_prob_pct')) {
    /** Probability (0-1) as a whole percent, never showing 0% / 100% for a result that is not certain. */
    function vf_prob_pct(float $p): int
    {
        $pct = (int)round($p * 100);
        if ($p > 0 && $pct < 1)   return 1;
        if ($p < 1 && $pct > 99)  return 99;
        return max(0, min(100, $pct));
    }
}

if (!function_exists('vf_median')) {
    function vf_median(array $values): ?float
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

if (!function_exists('vf_days_text')) {
    function vf_days_text(?float $days): string
    {
        if ($days === null) return 'n/a';
        $rounded = round($days, 1);
        return ($rounded == floor($rounded) ? (string)(int)$rounded : number_format($rounded, 1)) . ' d';
    }
}

if (!function_exists('vf_plural')) {
    function vf_plural(int $n, string $one, string $many): string
    {
        return $n === 1 ? $one : $many;
    }
}

if (!function_exists('vf_stage_label')) {
    function vf_stage_label(int $stage): string
    {
        return $stage === 0 ? VF_HOLD_LABEL : (VF_STAGES[$stage] ?? 'Unknown');
    }
}

if (!function_exists('vf_stage_of')) {
    /**
     * Pipeline stage (1-8) a status belongs to, or null for statuses that do
     * not sit on the main path (rejected, withdrawn, on hold, waitlisted...).
     */
    function vf_stage_of(?string $status): ?int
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

        // Fallbacks for statuses added later.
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

if (!function_exists('vf_outcome_of')) {
    /** active (moving), paused (on hold / waitlisted), hired, exited, or other (unknown status). */
    function vf_outcome_of(string $status): string
    {
        $s = strtolower(trim($status));

        if (in_array($s, ['rejected', 'withdrawn', 'offer_declined'], true)) return 'exited';
        if (in_array($s, ['on_hold', 'waitlisted'], true))                    return 'paused';

        $stage = vf_stage_of($s);
        if ($stage === 8) return 'hired';
        if ($stage !== null) return 'active';
        return 'other';
    }
}

if (!function_exists('vf_prob_at_least')) {
    /**
     * Probability that at least $need of the independent candidates (each hired with the
     * given probability) are hired. Exact dynamic programme, O(candidates x need).
     */
    function vf_prob_at_least(array $probs, int $need): float
    {
        if ($need <= 0) return 1.0;
        if (count($probs) < $need) return 0.0;

        $dist    = array_fill(0, $need + 1, 0.0);
        $dist[0] = 1.0;

        foreach ($probs as $p) {
            $p = (float)$p;
            if ($p <= 0.0) continue;
            for ($j = $need; $j >= 0; $j--) {
                if ($j === $need) {
                    // "need or more" is absorbing: once reached it stays reached.
                    $dist[$j] = $dist[$j] + $dist[$j - 1] * $p;
                } else {
                    $dist[$j] = $dist[$j] * (1 - $p) + ($j > 0 ? $dist[$j - 1] * $p : 0.0);
                }
            }
        }
        return max(0.0, min(1.0, $dist[$need]));
    }
}

if (!function_exists('vf_model')) {
    /**
     * Turns observed funnel counts and stage durations into the forecasting model:
     * smoothed pass rate per step, chance of hire from each stage, and typical days per stage.
     *
     * @param array $reached applications that reached stage k or beyond (keys 1-8)
     * @param array $dropped applications that left the pipeline after reaching stage k (keys 1-8)
     * @param array $dwell   completed time-in-stage samples in days (keys 1-8)
     */
    function vf_model(array $reached, array $dropped, array $dwell): array
    {
        $pass   = [];
        $sample = [];
        for ($k = 1; $k <= 7; $k++) {
            $advanced  = (int)$reached[$k + 1];
            $resolved  = $advanced + (int)$dropped[$k];
            $pass[$k]  = ($advanced + VF_PRIOR_PASS[$k] * VF_PRIOR_WEIGHT) / ($resolved + VF_PRIOR_WEIGHT);
            $sample[$k] = $resolved;
        }

        $pHire = [8 => 1.0];
        for ($k = 7; $k >= 1; $k--) $pHire[$k] = $pass[$k] * $pHire[$k + 1];

        $typ    = [];
        $typSrc = [];
        for ($k = 1; $k <= 7; $k++) {
            $samples = $dwell[$k] ?? [];
            if (count($samples) >= VF_MIN_SAMPLE) {
                $typ[$k]    = max(1.0, (float)vf_median($samples));
                $typSrc[$k] = 'history';
            } else {
                $typ[$k]    = (float)VF_DEFAULT_DAYS[$k];
                $typSrc[$k] = 'default';
            }
        }

        // Days still needed from the start of stage k until the hire is complete.
        $remFull = [8 => 0.0];
        for ($k = 7; $k >= 1; $k--) $remFull[$k] = $remFull[$k + 1] + $typ[$k];

        return [
            'pass'    => $pass,
            'sample'  => $sample,
            'pHire'   => $pHire,
            'typ'     => $typ,
            'typSrc'  => $typSrc,
            'remFull' => $remFull,
            'pEntry'  => $pHire[1],     // chance a brand-new applicant ends up hired
            'fullLen' => $remFull[1],   // days for a new applicant to travel the whole pipeline
        ];
    }
}

if (!function_exists('vf_forecast')) {
    /**
     * Forecasts one vacancy.
     *
     * $v needs: openings, hired, pend (list of ['slot' 0-7, 'from' 1-7, 'idle' ?int]), new28,
     * target (?int end-of-day timestamp), closeTs (?int), lastAct (?int), stuck, ivOver.
     */
    function vf_forecast(array $v, array $m, int $nowTs): array
    {
        $openings  = max(1, (int)$v['openings']);
        $hired     = (int)$v['hired'];
        $remaining = max(0, $openings - $hired);

        $cands   = [];
        $byStage = [];
        for ($k = 1; $k <= 7; $k++) $byStage[$k] = ['n' => 0, 'e' => 0.0];
        $pausedN = 0;
        $pausedE = 0.0;

        foreach ($v['pend'] as $c) {
            $slot = (int)$c['slot'];

            if ($slot === 0) {
                $from = max(1, min(7, (int)$c['from']));
                $p    = $m['pHire'][$from] * VF_HOLD_FACTOR;
                $days = VF_HOLD_DELAY + $m['remFull'][$from];
                $pausedN++;
                $pausedE += $p;
            } else {
                $slot = max(1, min(7, $slot));
                $idle = (int)($c['idle'] ?? 0);
                $cur  = $m['typ'][$slot];
                $p    = $m['pHire'][$slot];
                $days = max(ceil($cur * 0.25), $cur - $idle) + $m['remFull'][$slot + 1];
                $byStage[$slot]['n']++;
                $byStage[$slot]['e'] += $p;
            }

            $cands[] = ['p' => $p, 'days' => (float)$days];
        }

        usort($cands, static function (array $a, array $b): int {
            return [$a['days'], -$a['p']] <=> [$b['days'], -$b['p']];
        });

        $probs    = array_column($cands, 'p');
        $expected = array_sum($probs);

        $fillProb = $remaining === 0 ? 1.0 : vf_prob_at_least($probs, $remaining);

        // Day on which the expected hires from the pipeline first cover the remaining openings.
        $pipeDays = null;
        if ($remaining > 0) {
            $cum = 0.0;
            foreach ($cands as $c) {
                $cum += $c['p'];
                if ($cum >= $remaining - 1e-9) {
                    $pipeDays = (int)ceil($c['days']);
                    break;
                }
            }
        }

        // Candidates still needed to close the gap.
        $short = max(0.0, $remaining - $expected);
        $need  = $short > 0.05 ? (int)ceil($short / $m['pEntry']) : 0;

        // Projected fill.
        $projDays = null;
        $basis    = null;
        $note     = '';

        if ($remaining === 0) {
            $basis = 'filled';
        } elseif ($pipeDays !== null) {
            $projDays = $pipeDays;
            $basis    = 'pipeline';
        } else {
            $perDay = ((int)$v['new28'] / VF_INFLOW_DAYS) * $m['pEntry'];
            if ($perDay > 0) {
                $lastPipe = $cands ? (int)ceil(max(array_column($cands, 'days'))) : 0;
                $d        = (int)ceil($short / $perDay + $m['fullLen']);
                $projDays = max($d, $lastPipe);
                $basis    = 'inflow';
                if ($projDays > VF_HORIZON_DAYS) {
                    $projDays = null;
                    $basis    = null;
                    $note     = 'More than 12 months away at the recent application rate';
                }
            } else {
                $note = $cands
                    ? 'No recent applications to cover the shortfall'
                    : 'No active candidates and no recent applications';
            }
        }

        // Target date (from the requisition) and the chance of filling by then.
        $daysLeft = $v['target'] !== null ? (int)floor(($v['target'] - $nowTs) / 86400) : null;
        $byTarget = null;
        if ($remaining > 0 && $daysLeft !== null) {
            if ($daysLeft < 0) {
                $byTarget = 0.0;
            } else {
                $early = [];
                foreach ($cands as $c) {
                    if ($c['days'] <= $daysLeft) $early[] = $c['p'];
                }
                $byTarget = vf_prob_at_least($early, $remaining);
            }
        }
        $outProb = $remaining === 0 ? 1.0 : ($byTarget !== null ? $byTarget : $fillProb);

        // Activity.
        $stalledDays = $v['lastAct'] !== null ? max(0, (int)floor(($nowTs - $v['lastAct']) / 86400)) : null;
        $stalled     = $remaining > 0 && $stalledDays !== null && $stalledDays >= VF_STALL_DAYS;

        // Outlook.
        if ($remaining === 0) {
            $class = 'filled';
        } elseif ($outProb * 100 >= VF_ON_TRACK_PCT) {
            $class = 'on';
        } elseif ($outProb * 100 >= VF_AT_RISK_PCT) {
            $class = 'risk';
        } else {
            $class = 'off';
        }
        if ($class === 'on' && $stalled) $class = 'risk';
        if ($class === 'on' && $daysLeft !== null && $projDays !== null && $projDays > $daysLeft) $class = 'risk';

        // Reasons.
        $reasons = [];
        if ($remaining > 0) {
            if (!$cands) {
                $reasons[] = 'No active candidates in the pipeline';
            } elseif ($need > 0) {
                $reasons[] = 'Pipeline expects ' . number_format($expected, 1) . ' of ' . $remaining . ' '
                           . vf_plural($remaining, 'hire', 'hires') . '; about ' . $need . ' more '
                           . vf_plural($need, 'applicant', 'applicants') . ' needed';
            } elseif ($class === 'off' || $class === 'risk') {
                $reasons[] = 'Only ' . vf_prob_pct($outProb) . '% chance the pipeline delivers '
                           . ($daysLeft !== null ? 'by the target date' : 'all ' . $remaining . ' remaining ' . vf_plural($remaining, 'hire', 'hires'));
            }
            if ($daysLeft !== null && $daysLeft < 0) {
                $reasons[] = 'Target date passed ' . abs($daysLeft) . ' ' . vf_plural(abs($daysLeft), 'day', 'days') . ' ago';
            } elseif ($daysLeft !== null && $projDays !== null && $projDays > $daysLeft) {
                $late = $projDays - $daysLeft;
                $reasons[] = 'Projected fill is ' . $late . ' ' . vf_plural($late, 'day', 'days') . ' after the target date';
            }
            if ($stalled) {
                $reasons[] = 'No pipeline activity for ' . $stalledDays . ' days';
            }
            if ((int)$v['stuck'] > 0) {
                $reasons[] = (int)$v['stuck'] . ' ' . vf_plural((int)$v['stuck'], 'application is', 'applications are') . ' stuck past the stage limit';
            }
            if ((int)$v['ivOver'] > 0) {
                $reasons[] = (int)$v['ivOver'] . ' ' . vf_plural((int)$v['ivOver'], 'interview is', 'interviews are') . ' past the date and not completed';
            }
            if ($v['closeTs'] !== null && $need > 0) {
                $closeIn = (int)floor(($v['closeTs'] - $nowTs) / 86400);
                if ($closeIn >= 0 && $closeIn <= 7) {
                    $reasons[] = 'Closes to applications in ' . $closeIn . ' ' . vf_plural($closeIn, 'day', 'days') . ' with the pipeline short';
                }
            }
        }

        $lateN = 0;
        for ($k = 5; $k <= 7; $k++) $lateN += $byStage[$k]['n'];

        return [
            'openings'    => $openings,
            'hired'       => $hired,
            'remaining'   => $remaining,
            'liveN'       => count($cands),
            'lateN'       => $lateN,
            'pausedN'     => $pausedN,
            'pausedE'     => $pausedE,
            'byStage'     => $byStage,
            'expected'    => $expected,
            'fillProb'    => $fillProb,
            'byTarget'    => $byTarget,
            'outProb'     => $outProb,
            'need'        => $need,
            'projDays'    => $projDays,
            'basis'       => $basis,
            'note'        => $note,
            'daysLeft'    => $daysLeft,
            'stalled'     => $stalled,
            'stalledDays' => $stalledDays,
            'class'       => $class,
            'reasons'     => $reasons,
        ];
    }
}

/* ==================================================================
 | Filters
 * ==================================================================*/

$range = isset($_GET['range']) ? (int)$_GET['range'] : 365;
if (!in_array($range, VF_RANGES, true)) $range = 365;

$vacancyId = (int)($_GET['vacancy'] ?? 0);

$outlookKeys = ['all', 'off', 'risk', 'on', 'filled'];
$outlookSel  = (string)($_GET['outlook'] ?? 'all');
if (!in_array($outlookSel, $outlookKeys, true)) $outlookSel = 'all';

$nowTs     = time();
$now       = date('Y-m-d H:i:s', $nowTs);
$calFrom   = $range > 0 ? date('Y-m-d 00:00:00', strtotime('-' . ($range - 1) . ' days', $nowTs)) : null;
$cut14     = $nowTs - VF_ACTIVITY_DAYS * 86400;
$cut28     = $nowTs - VF_INFLOW_DAYS * 86400;

/* ==================================================================
 | Table availability and optional columns
 * ==================================================================*/

$hasOpp        = rc_has_table($conn, 'opportunities');
$hasApp        = rc_has_table($conn, 'applications');
$hasInterviews = rc_has_table($conn, 'recruiter_interviews');
$hasOffers     = rc_has_table($conn, 'recruiter_offers');
$hasHistTable  = rc_has_table($conn, 'application_status_history');
$ready         = $hasOpp && $hasApp;

$oppCols     = $hasOpp ? vf_columns($conn, 'opportunities') : [];
$openCol     = vf_pick($oppCols, VF_COL_OPENINGS);
$deadlineCol = vf_pick($oppCols, VF_COL_DEADLINE);

$appCols    = $hasApp ? vf_columns($conn, 'applications') : [];
$hasUpdated = isset($appCols['updated_at']);

/* ==================================================================
 | Open vacancies
 * ==================================================================*/

$openList = "'" . implode("','", VF_OPEN_STATUSES) . "'";
$openSet  = array_flip(VF_OPEN_STATUSES);

$vac = [];   // opportunity id => working record

if ($ready) {
    $rows = vf_rows(
        $conn,
        'SELECT o.id, o.title, o.status, '
        . ($openCol     !== null ? 'o.`' . $openCol . '`'     : 'NULL') . ' AS openings, '
        . ($deadlineCol !== null ? 'o.`' . $deadlineCol . '`' : 'NULL') . ' AS deadline
         FROM opportunities o
         WHERE o.status IN (' . $openList . ')
         ORDER BY o.id DESC
         LIMIT ' . (int)VF_VACANCY_LIMIT
    );

    foreach ($rows as $o) {
        $oid         = (int)$o['id'];
        $openings    = (int)($o['openings'] ?? 0);
        $vac[$oid] = [
            'id'         => $oid,
            'title'      => (string)($o['title'] ?? 'Vacancy'),
            'status'     => (string)($o['status'] ?? ''),
            'openings'   => $openings > 0 ? $openings : 1,
            'openSrc'    => $openings > 0 ? 'vacancy' : 'assumed',
            'closeTs'    => vf_end_ts(isset($o['deadline']) ? (string)$o['deadline'] : null),
            'target'     => null,
            'targetSrc'  => '',
            'hired'      => 0,
            'pend'       => [],
            'stuck'      => 0,
            'offersOut'  => 0,
            'ivUp'       => 0,
            'ivOver'     => 0,
            'new14'      => 0,
            'new28'      => 0,
            'moves'      => 0,
            'touched'    => 0,
            'lastAct'    => null,
            'appsTotal'  => 0,
        ];
    }
}

$vacancyKnown = isset($vac[$vacancyId]);
if (!$vacancyKnown) $vacancyId = 0;

/* ==================================================================
 | Requisitions: outstanding hiring requirements (headcount and required-by date)
 * ==================================================================*/

$reqTable     = null;
$reqUsed      = false;
$reqLinked    = 0;

if ($ready && $vac) {
    foreach (VF_REQ_TABLES as $t) {
        if (rc_has_table($conn, $t)) { $reqTable = $t; break; }
    }

    if ($reqTable !== null) {
        $rc       = vf_columns($conn, $reqTable);
        $linkCol  = vf_pick($rc, VF_REQ_LINK);
        $headCol  = vf_pick($rc, VF_REQ_HEADCOUNT);
        $dateCol  = vf_pick($rc, VF_REQ_DATE);
        $stCol    = $rc['status'] ?? null;

        if ($linkCol !== null && ($headCol !== null || $dateCol !== null)) {
            $sql = 'SELECT `' . $linkCol . '` AS oid, '
                 . ($headCol !== null ? 'SUM(GREATEST(0, CAST(`' . $headCol . '` AS SIGNED)))' : 'NULL') . ' AS heads, '
                 . ($dateCol !== null ? 'MIN(`' . $dateCol . '`)' : 'NULL') . ' AS target
                   FROM `' . $reqTable . '`
                   WHERE `' . $linkCol . '` IS NOT NULL AND `' . $linkCol . '` > 0'
                 . ($stCol !== null
                     ? " AND LOWER(`" . $stCol . "`) NOT IN ('draft','rejected','cancelled','canceled','withdrawn')"
                     : '')
                 . ' GROUP BY `' . $linkCol . '`';

            foreach (vf_rows($conn, $sql) as $q) {
                $oid = (int)$q['oid'];
                if (!isset($vac[$oid])) continue;
                $used = false;

                $heads = (int)($q['heads'] ?? 0);
                if ($vac[$oid]['openSrc'] === 'assumed' && $heads > 0) {
                    $vac[$oid]['openings'] = $heads;
                    $vac[$oid]['openSrc']  = 'requisition';
                    $used = true;
                }

                $tts = vf_end_ts(isset($q['target']) ? (string)$q['target'] : null);
                if ($tts !== null) {
                    $vac[$oid]['target']    = $tts;
                    $vac[$oid]['targetSrc'] = 'requisition';
                    $used = true;
                }
                if ($used) $reqLinked++;
            }
            $reqUsed = true;
        }
    }
}

/* ==================================================================
 | Load applications (open vacancies in full, plus the learning window of all vacancies)
 * ==================================================================*/

$appRows   = [];
$truncated = false;

if ($ready) {

    $openedExpr = 'COALESCE(a.submitted_at, a.created_at)';
    $updExpr    = $hasUpdated ? 'a.updated_at' : 'NULL';
    $nowSql     = $now;   // formatted by date(), safe to embed

    if ($hasInterviews) {
        $ivJoin = "LEFT JOIN (
                       SELECT application_id,
                              COUNT(*)          AS iv_n,
                              MIN(scheduled_at) AS first_iv,
                              MAX(scheduled_at) AS last_iv,
                              SUM(CASE WHEN status = 'scheduled' AND scheduled_at >= '$nowSql' THEN 1 ELSE 0 END) AS iv_up,
                              SUM(CASE WHEN status = 'scheduled' AND scheduled_at <  '$nowSql' THEN 1 ELSE 0 END) AS iv_over
                       FROM recruiter_interviews
                       WHERE application_id IS NOT NULL
                         AND status IN ('scheduled', 'completed', 'no_show')
                       GROUP BY application_id
                   ) iv ON iv.application_id = a.id";
        $ivSelect = 'iv.iv_n, iv.first_iv, iv.last_iv, iv.iv_up, iv.iv_over';
    } else {
        $ivJoin   = '';
        $ivSelect = '0 AS iv_n, NULL AS first_iv, NULL AS last_iv, 0 AS iv_up, 0 AS iv_over';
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

    if ($calFrom !== null) {
        $where[]  = "(o.status IN ($openList) OR $openedExpr >= ?)";
        $types   .= 's';
        $params[] = $calFrom;
    }

    $appRows = vf_rows(
        $conn,
        "SELECT a.id, a.status, a.opportunity_id,
                $openedExpr AS opened_at, $updExpr AS updated_at,
                $ivSelect, $ofSelect,
                o.status AS opportunity_status
         FROM applications a
         INNER JOIN opportunities o ON o.id = a.opportunity_id
         $ivJoin
         $ofJoin
         WHERE " . implode(' AND ', $where) . "
         ORDER BY a.id DESC
         LIMIT " . (int)VF_ROW_CAP,
        $types,
        $params
    );

    $truncated = count($appRows) >= VF_ROW_CAP;
}

/* ==================================================================
 | Status history (real stage transitions, when the table is usable)
 * ==================================================================*/

$hist        = [];
$historyOk   = false;
$historyTime = false;

if ($ready && $hasHistTable && $appRows) {

    $hc   = vf_columns($conn, 'application_status_history');
    $time = vf_pick($hc, ['created_at', 'changed_at', 'updated_at', 'timestamp']);

    if (isset($hc['application_id'], $hc['previous_status'], $hc['new_status'])) {
        $historyOk   = true;
        $historyTime = $time !== null;

        $select = 'application_id, previous_status, new_status'
                . ($historyTime ? ', `' . $time . '` AS ev_time' : ', NULL AS ev_time');

        $order = [];
        if ($historyTime)     $order[] = '`' . $time . '` ASC';
        if (isset($hc['id'])) $order[] = 'id ASC';

        $ids = [];
        foreach ($appRows as $r) $ids[] = (int)$r['id'];

        foreach (array_chunk($ids, 1000) as $chunk) {
            $rows = vf_rows(
                $conn,
                "SELECT $select FROM application_status_history
                 WHERE application_id IN (" . implode(',', $chunk) . ')'
                . ($order ? ' ORDER BY ' . implode(', ', $order) : '')
            );
            foreach ($rows as $h) $hist[(int)$h['application_id']][] = $h;
        }
    }
}

/* ==================================================================
 | Pass 1: learn conversion and timing, and collect each open vacancy's live pipeline
 * ==================================================================*/

$stageKeys = array_keys(VF_STAGES);   // 1..8

$reached = array_fill_keys($stageKeys, 0);
$dropped = array_fill_keys($stageKeys, 0);
$dwell   = array_fill_keys($stageKeys, []);

$learnedApps = 0;

foreach ($appRows as $r) {

    $appId   = (int)$r['id'];
    $status  = (string)$r['status'];
    $ivN     = (int)($r['iv_n'] ?? 0);
    $offerN  = (int)($r['offer_n'] ?? 0);
    $oid     = (int)$r['opportunity_id'];
    $opened  = $r['opened_at'] !== null ? (string)$r['opened_at'] : null;
    $openTs  = vf_ts($opened);
    $updTs   = $r['updated_at'] !== null ? vf_ts((string)$r['updated_at']) : null;
    $outcome = vf_outcome_of($status);
    $hRows   = $hist[$appId] ?? [];
    $isOpen  = isset($openSet[(string)($r['opportunity_status'] ?? '')]);
    $inCal   = $calFrom === null || ($openTs !== null && $openTs >= strtotime($calFrom));

    // --- Furthest stage reached -------------------------------------------
    $base    = vf_stage_of($status) ?? 0;
    $histMax = 0;
    foreach ($hRows as $h) {
        foreach ([$h['previous_status'] ?? null, $h['new_status'] ?? null] as $sx) {
            $sg = vf_stage_of($sx === null ? null : (string)$sx);
            if ($sg !== null) $histMax = max($histMax, $sg);
        }
    }
    $evidence = 0;
    if ($ivN > 0)    $evidence = 5;
    if ($offerN > 0) $evidence = 7;

    $stage = max($base, $histMax, $evidence);
    if ($stage === 0) {
        $stage = ($status === 'rejected' && !$hRows) ? 2 : 1;
    }

    // Stage the application sits in right now (active only).
    $current = max($base, $evidence);
    if ($current > 7) $current = 7;

    // --- Learn from the application ----------------------------------------
    if ($inCal) {
        $learnedApps++;
        for ($i = 1; $i <= $stage; $i++) $reached[$i]++;
        if ($outcome === 'exited') $dropped[$stage]++;
    }

    // --- Timing from status history ----------------------------------------
    $enteredTs = null;
    $evMax     = null;
    $evMoves   = 0;

    if ($historyTime && $hRows) {
        $segStart = $openTs;
        foreach ($hRows as $h) {
            $t = vf_ts($h['ev_time'] !== null ? (string)$h['ev_time'] : null);
            if ($t === null) continue;

            $prevStage = vf_stage_of(isset($h['previous_status']) ? (string)$h['previous_status'] : null);
            if ($inCal && $prevStage !== null && $segStart !== null) {
                $dwell[$prevStage][] = max(0, (int)floor(($t - $segStart) / 86400));
            }
            $segStart = $t;

            if (strtolower((string)($h['new_status'] ?? '')) === strtolower($status)) $enteredTs = $t;
            if ($evMax === null || $t > $evMax) $evMax = $t;
            if ($t >= $cut14) $evMoves++;
        }
    }

    // --- Forecast inputs: applications on open vacancies only --------------
    if (!$isOpen || !isset($vac[$oid])) continue;

    $V = &$vac[$oid];
    $V['appsTotal']++;

    if ($openTs !== null && $openTs >= $cut14) $V['new14']++;
    if ($openTs !== null && $openTs >= $cut28) $V['new28']++;

    // Last sign of life on this application.
    $lastIvTs = $r['last_iv'] !== null ? vf_ts((string)$r['last_iv']) : null;
    $acts = [$openTs, $updTs, $evMax];
    if ($lastIvTs !== null && $lastIvTs <= $nowTs) $acts[] = $lastIvTs;
    foreach ($acts as $a) {
        if ($a !== null && ($V['lastAct'] === null || $a > $V['lastAct'])) $V['lastAct'] = $a;
    }
    $V['moves'] += $evMoves;
    if ($updTs !== null && $updTs >= $cut14) $V['touched']++;

    if ($outcome === 'hired') {
        $V['hired']++;
        unset($V);
        continue;
    }

    if ($outcome !== 'active' && $outcome !== 'paused') {
        unset($V);
        continue;
    }

    $slot = $outcome === 'paused' ? 0 : $current;

    // Idle time (same rules as the Pipeline Bottlenecks page).
    $movedTs = $enteredTs;
    if ($movedTs === null) {
        $movedTs = $openTs;
        if ($updTs !== null && ($movedTs === null || $updTs > $movedTs)) $movedTs = $updTs;
    }

    $upcoming = false;
    if ($slot === 5 && $lastIvTs !== null) {
        if ($lastIvTs > $nowTs) {
            $upcoming = true;
        } elseif ($movedTs === null || $lastIvTs > $movedTs) {
            $movedTs = $lastIvTs;
        }
    }

    $idle = $upcoming ? 0 : vf_days_since($movedTs, $nowTs);

    if ($idle !== null && array_key_exists($slot, VF_STUCK_DAYS) && $idle >= VF_STUCK_DAYS[$slot]) {
        $V['stuck']++;
    }

    $V['pend'][] = [
        'slot' => $slot,
        'from' => max(1, min(7, $stage)),
        'idle' => $idle,
    ];

    if (strtolower($status) === 'offer_sent') $V['offersOut']++;
    $V['ivUp']   += (int)($r['iv_up'] ?? 0);
    $V['ivOver'] += (int)($r['iv_over'] ?? 0);

    unset($V);
}

/* ==================================================================
 | Model and per-vacancy forecasts
 * ==================================================================*/

$model = vf_model($reached, $dropped, $dwell);

$forecast = [];
foreach ($vac as $oid => $v) {
    $f = vf_forecast($v, $model, $nowTs);

    $f['activity'] = $historyTime ? max((int)$v['moves'], (int)$v['touched']) : (int)$v['touched'];
    $forecast[$oid] = $f;
}

// Vacancies in scope of the vacancy filter.
$scope = $vacancyId > 0 ? [$vacancyId => $forecast[$vacancyId]] : $forecast;

$rank = ['off' => 0, 'risk' => 1, 'on' => 2, 'filled' => 3];

$orderIds = array_keys($scope);
usort($orderIds, static function (int $a, int $b) use ($scope, $rank): int {
    return [$rank[$scope[$a]['class']], $scope[$a]['outProb'], -$scope[$a]['remaining'], $a]
       <=> [$rank[$scope[$b]['class']], $scope[$b]['outProb'], -$scope[$b]['remaining'], $b];
});

$shownIds = [];
foreach ($orderIds as $oid) {
    if ($outlookSel === 'all' || $scope[$oid]['class'] === $outlookSel) $shownIds[] = $oid;
}
$listIds = array_slice($shownIds, 0, VF_LIST_LIMIT);

/* ==================================================================
 | Summary figures
 * ==================================================================*/

$sum = [
    'vac'       => count($scope),
    'required'  => 0,
    'hired'     => 0,
    'remaining' => 0,
    'expected'  => 0.0,
    'need'      => 0,
    'on'        => 0, 'risk' => 0, 'off' => 0, 'filled' => 0,
    'stalled'   => 0,
    'offers'    => 0,
    'live'      => 0,
    'noForecast' => 0,
    'lastDays'  => null,
    'soonDays'  => null,
];
$stageAgg = [];
for ($k = 1; $k <= 7; $k++) $stageAgg[$k] = ['n' => 0, 'e' => 0.0];
$pausedAggN = 0;
$pausedAggE = 0.0;

$worst   = null;   // most at-risk vacancy
$biggest = null;   // largest applicant shortfall
$soonest = null;   // soonest projected fill

foreach ($scope as $oid => $f) {
    $v = $vac[$oid];

    $sum['required']  += $f['openings'];
    $sum['hired']     += min($f['hired'], $f['openings']);
    $sum['remaining'] += $f['remaining'];
    $sum['expected']  += min($f['expected'], (float)$f['remaining']);
    $sum['need']      += $f['need'];
    $sum[$f['class']]++;
    $sum['live']      += $f['liveN'];
    $sum['offers']    += $v['offersOut'];
    if ($f['stalled']) $sum['stalled']++;

    for ($k = 1; $k <= 7; $k++) {
        $stageAgg[$k]['n'] += $f['byStage'][$k]['n'];
        $stageAgg[$k]['e'] += $f['byStage'][$k]['e'];
    }
    $pausedAggN += $f['pausedN'];
    $pausedAggE += $f['pausedE'];

    if ($f['remaining'] > 0) {
        if ($f['projDays'] === null) {
            $sum['noForecast']++;
        } else {
            if ($sum['lastDays'] === null || $f['projDays'] > $sum['lastDays']) $sum['lastDays'] = $f['projDays'];
            if ($soonest === null || $f['projDays'] < $forecast[$soonest]['projDays']) $soonest = $oid;
            if ($sum['soonDays'] === null || $f['projDays'] < $sum['soonDays']) $sum['soonDays'] = $f['projDays'];
        }

        if ($f['class'] === 'off' || $f['class'] === 'risk') {
            if ($worst === null) {
                $worst = $oid;
            } else {
                $w = $forecast[$worst];
                if ([$rank[$f['class']], $f['outProb'], -$f['remaining']] < [$rank[$w['class']], $w['outProb'], -$w['remaining']]) {
                    $worst = $oid;
                }
            }
        }
        if ($f['need'] > 0 && ($biggest === null || $f['need'] > $forecast[$biggest]['need'])) {
            $biggest = $oid;
        }
    }
}

$planned = $sum['required'];
$filledPct = $planned > 0 ? vf_pct($sum['hired'], $planned) : 0;

/* ==================================================================
 | View helpers
 * ==================================================================*/

$rangeLabel = static function (int $r): string {
    return $r === 0 ? 'All time' : 'Last ' . $r . ' days';
};

$outlookLabel = [
    'all'    => 'All outlooks',
    'off'    => 'Off track',
    'risk'   => 'At risk',
    'on'     => 'On track',
    'filled' => 'Filled',
];

$badgeText = ['off' => 'Off track', 'risk' => 'At risk', 'on' => 'On track', 'filled' => 'Filled'];

$dateText = static function (?int $ts): string {
    return $ts === null ? '—' : date('j M Y', $ts);
};

$projDate = static function (?int $days) use ($nowTs): string {
    return $days === null ? '—' : date('j M Y', $nowTs + $days * 86400);
};

$barColor = static function (float $p): string {
    if ($p * 100 >= VF_ON_TRACK_PCT) return '#16a34a';
    if ($p * 100 >= VF_AT_RISK_PCT)  return '#d97706';
    return '#dc2626';
};

$stageColors = [
    1 => '#2563eb', 2 => '#7c3aed', 3 => '#c026d3', 4 => '#db2777',
    5 => '#d97706', 6 => '#0891b2', 7 => '#0d9488', 8 => '#16a34a',
];

$statusClass = static function (string $s): string {
    return in_array($s, VF_OPEN_STATUSES, true) ? 'rc-status--success' : '';
};

$openingsSrcCount = ['vacancy' => 0, 'requisition' => 0, 'assumed' => 0];
foreach ($scope as $oid => $f) $openingsSrcCount[$vac[$oid]['openSrc']]++;

/* ==================================================================
 | Action plan: sourcing and follow-up steps for each vacancy with openings left
 * ==================================================================*/

$planLabel = [0 => 'Act now', 1 => 'This week', 2 => 'Monitor'];
$planBadge = [0 => 'off', 1 => 'risk', 2 => 'on'];
$plan      = [];
$planTotals = ['now' => 0, 'src' => 0, 'fol' => 0, 'need' => 0];

foreach ($shownIds as $planOid) {
    $pf = $forecast[$planOid];
    $pv = $vac[$planOid];
    if ($pf['remaining'] <= 0) continue;

    $closeIn = $pv['closeTs'] !== null ? (int)floor(($pv['closeTs'] - $nowTs) / 86400) : null;
    $isOff   = $pf['class'] === 'off';
    $vacUrl  = url('recruiter/vacancy_view.php?id=' . (int)$planOid);
    $qTitle  = rawurlencode((string)$pv['title']);
    $src     = [];
    $fol     = [];

    // ---- Sourcing ----
    if ($pf['need'] > 0) {
        $closingSoon = $closeIn !== null && $closeIn >= 0 && $closeIn <= 7;

        $src[] = [
            'p'     => ($isOff || $closingSoon) ? 0 : 1,
            'text'  => 'Source about ' . (int)$pf['need'] . ' more ' . vf_plural((int)$pf['need'], 'applicant', 'applicants')
                     . '; the pipeline is expected to deliver ' . number_format($pf['expected'], 1) . ' of '
                     . (int)$pf['remaining'] . ' remaining ' . vf_plural((int)$pf['remaining'], 'hire', 'hires') . '.',
            'links' => [
                ['Find candidates', url('recruiter/search.php')],
                ['Talent pool', url('recruiter/talent_pool.php')],
                ['Sourcing campaigns', url('recruiter/sourcing_campaigns.php')],
            ],
        ];

        if ($closingSoon) {
            $src[] = [
                'p'     => 0,
                'text'  => 'Closes to applications in ' . $closeIn . ' ' . vf_plural($closeIn, 'day', 'days')
                         . ' with the pipeline short; promote the vacancy or extend the closing date.',
                'links' => [['Open vacancy', $vacUrl]],
            ];
        }

        if ((int)$pv['new14'] === 0) {
            $src[] = [
                'p'     => 1,
                'text'  => 'No new applications in the last ' . (int)VF_ACTIVITY_DAYS . ' days; refresh the advert or launch a sourcing campaign.',
                'links' => [['Sourcing campaigns', url('recruiter/sourcing_campaigns.php')]],
            ];
        }
    }

    if ($closeIn !== null && $closeIn < 0) {
        $src[] = [
            'p'     => 0,
            'text'  => 'Closing date passed ' . abs($closeIn) . ' ' . vf_plural(abs($closeIn), 'day', 'days') . ' ago while '
                     . (int)$pf['remaining'] . ' ' . vf_plural((int)$pf['remaining'], 'opening remains', 'openings remain')
                     . '; extend the deadline or reopen sourcing.',
            'links' => [['Open vacancy', $vacUrl]],
        ];
    }

    // ---- Follow-up ----
    if ((int)$pv['ivOver'] > 0) {
        $fol[] = [
            'p'     => 0,
            'text'  => 'Update ' . (int)$pv['ivOver'] . ' ' . vf_plural((int)$pv['ivOver'], 'interview', 'interviews')
                     . ' past the scheduled date and not marked completed.',
            'links' => [['Interviews', url('recruiter/interviews.php')]],
        ];
    }

    if ((int)$pv['offersOut'] > 0) {
        $fol[] = [
            'p'     => ($pf['daysLeft'] !== null && $pf['daysLeft'] <= 7) ? 0 : 1,
            'text'  => 'Chase ' . (int)$pv['offersOut'] . ' ' . vf_plural((int)$pv['offersOut'], 'offer', 'offers')
                     . ' awaiting a reply; accepted offers are the quickest way to close openings.',
            'links' => [['Offers', url('recruiter/offers.php')]],
        ];
    }

    if ((int)$pv['stuck'] > 0) {
        $fol[] = [
            'p'     => $isOff ? 0 : 1,
            'text'  => 'Review ' . (int)$pv['stuck'] . ' ' . vf_plural((int)$pv['stuck'], 'application', 'applications')
                     . ' stuck past the stage limit and move each forward or close it.',
            'links' => [['Stuck applications', url('recruiter/pipeline_bottlenecks.php?vacancy=' . (int)$planOid)]],
        ];
    }

    if ($pf['stalled']) {
        $fol[] = [
            'p'     => $isOff ? 0 : 1,
            'text'  => 'No pipeline activity for ' . (int)$pf['stalledDays'] . ' days; contact the live candidates and confirm they are still interested.',
            'links' => [['Follow-up pipeline', url('recruiter/follow_up.php?q=' . $qTitle)]],
        ];
    }

    if ($pf['pausedN'] > 0) {
        $fol[] = [
            'p'     => $pf['need'] > 0 ? 1 : 2,
            'text'  => 'Decide on ' . (int)$pf['pausedN'] . ' on-hold or waitlisted '
                     . vf_plural((int)$pf['pausedN'], 'application', 'applications') . '; each keeps only half its normal chance of a hire.',
            'links' => [['On-hold applications', url('recruiter/follow_up.php?stage=on_hold&q=' . $qTitle)]],
        ];
    }

    if ($pf['daysLeft'] !== null && $pf['daysLeft'] < 0) {
        $fol[] = [
            'p'     => 0,
            'text'  => 'Target date passed ' . abs((int)$pf['daysLeft']) . ' ' . vf_plural(abs((int)$pf['daysLeft']), 'day', 'days')
                     . ' ago; agree a revised date with the requisition owner.',
            'links' => [['Requisitions', url('recruiter/requisitions.php')]],
        ];
    } elseif ($pf['daysLeft'] !== null && $pf['projDays'] !== null && $pf['projDays'] > $pf['daysLeft']) {
        $lateBy = (int)$pf['projDays'] - (int)$pf['daysLeft'];
        $fol[] = [
            'p'     => 1,
            'text'  => 'Projected fill is ' . $lateBy . ' ' . vf_plural($lateBy, 'day', 'days')
                     . ' after the target date; speed up late-stage steps or agree a new date.',
            'links' => [['Requisitions', url('recruiter/requisitions.php')]],
        ];
    }

    if (($pf['class'] === 'risk' || $isOff) && $pf['lateN'] > 0) {
        $fol[] = [
            'p'     => 2,
            'text'  => 'Fast-track ' . (int)$pf['lateN'] . ' ' . vf_plural((int)$pf['lateN'], 'candidate', 'candidates')
                     . ' at interview stage or later to bring the fill date forward.',
            'links' => [['Results & decisions', url('recruiter/interview_decisions.php')]],
        ];
    }

    usort($src, static function (array $a, array $b): int { return $a['p'] <=> $b['p']; });
    usort($fol, static function (array $a, array $b): int { return $a['p'] <=> $b['p']; });

    $allItems = array_merge($src, $fol);
    $prio     = $allItems ? min(array_column($allItems, 'p')) : 2;
    if ($isOff) $prio = 0;

    $plan[$planOid] = ['prio' => $prio, 'src' => $src, 'fol' => $fol];

    if ($prio === 0) $planTotals['now']++;
    $planTotals['src']  += count($src);
    $planTotals['fol']  += count($fol);
    $planTotals['need'] += (int)$pf['need'];
}

uasort($plan, static function (array $a, array $b): int { return $a['prio'] <=> $b['prio']; });
$planShown = array_slice($plan, 0, VF_LIST_LIMIT, true);

require __DIR__ . '/_layout_start.php';
?>

<style>
.vf-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px;margin-bottom:22px}
.vf-stat{padding:20px;border-radius:18px;background:rgba(127,127,127,.08);border:1px solid rgba(127,127,127,.18)}
.vf-stat i{display:block;margin-bottom:12px;font-size:20px}
.vf-stat strong{display:block;font-size:26px;line-height:1}
.vf-stat span{display:block;margin-top:8px;font-size:13px;opacity:.7}
.vf-stat small{display:block;margin-top:5px;font-size:11px;opacity:.6}
.vf-filters{display:flex;flex-wrap:wrap;gap:14px;align-items:flex-end;margin-bottom:18px}
.vf-filters label{display:block;font-size:12px;font-weight:700;margin-bottom:5px;opacity:.75}
.vf-filters select{min-width:190px;max-width:320px;padding:9px 12px;border-radius:10px;border:1px solid rgba(127,127,127,.35);background:transparent;color:inherit;font:inherit}
.vf-filters select option{color:#111}
.vf-insights{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.vf-insight{padding:16px;border-radius:14px;border:1px solid rgba(127,127,127,.2);background:rgba(127,127,127,.06)}
.vf-insight.is-hot{border-color:rgba(217,119,6,.55)}
.vf-insight strong{display:block;font-size:16px}
.vf-insight span{display:block;margin-top:6px;font-size:13px;opacity:.75}
.vf-insight small{display:block;margin-bottom:6px;font-size:12px;font-weight:700;opacity:.65}
.vf-cell small{display:block;opacity:.65;margin-top:3px}
.vf-bar{height:10px;border-radius:999px;background:rgba(127,127,127,.2);overflow:hidden;min-width:120px}
.vf-bar>span{display:block;height:100%;border-radius:999px}
.vf-badge{display:inline-block;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:700;white-space:nowrap}
.vf-badge--on{background:rgba(22,163,74,.15);color:#16a34a}
.vf-badge--risk{background:rgba(217,119,6,.15);color:#d97706}
.vf-badge--off{background:rgba(220,38,38,.15);color:#dc2626}
.vf-badge--filled{background:rgba(37,99,235,.15);color:#2563eb}
.vf-reasons{list-style:none;margin:6px 0 0;padding:0;font-size:12px;opacity:.75}
.vf-reasons li{margin-top:3px}
.vf-warn{color:#d97706;font-weight:700}
.vf-danger{color:#dc2626;font-weight:700}
.vf-ok{color:#16a34a;font-weight:700}
.vf-note{margin-top:14px;font-size:12px;opacity:.65}
.vf-plan-list{list-style:none;margin:0;padding:0;font-size:13px}
.vf-plan-list li{margin-top:8px}
.vf-plan-list li:first-child{margin-top:0}
.vf-plan-links{display:block;margin-top:3px;font-size:12px}
.vf-plan-links a{margin-right:10px}
.vf-plan-none{font-size:12px;opacity:.6}
@media(max-width:1000px){.vf-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.vf-insights{grid-template-columns:1fr}}
@media(max-width:560px){.vf-stats{grid-template-columns:1fr}}
</style>

<section class="rc-hero">
    <div>
        <span class="rc-eyebrow"><i class="fas fa-chart-line"></i> Forecasting</span>
        <h2>Vacancy Fulfilment Forecast</h2>
        <p>
            Project whether each open vacancy will be filled, and when, from the candidates already in the
            pipeline, how they have moved through the stages, recent recruitment activity and the openings still outstanding.
        </p>
        <div class="rc-hero__actions">
            <a class="rc-btn rc-btn--glass" href="<?= e(url('recruiter/vacancies.php')) ?>">
                <i class="fas fa-briefcase"></i> Vacancies
            </a>
            <a class="rc-btn rc-btn--glass" href="<?= e(url('recruiter/requisitions.php')) ?>">
                <i class="fas fa-file-circle-check"></i> Requisitions
            </a>
            <a class="rc-btn rc-btn--glass" href="<?= e(url('recruiter/pipeline_bottlenecks.php')) ?>">
                <i class="fas fa-filter"></i> Pipeline Bottlenecks
            </a>
            <a class="rc-btn rc-btn--glass" href="<?= e(url('recruiter/offers.php')) ?>">
                <i class="fas fa-file-signature"></i> Offers
            </a>
        </div>
    </div>
</section>

<?php if (!$ready): ?>

<section class="rc-card rc-space">
    <div class="rc-card__body">
        <div class="rc-empty">
            <i class="fas fa-database"></i>
            <strong>Forecast data not available</strong>
            <span>The <code>applications</code> and <code>opportunities</code> tables are required for this report.</span>
        </div>
    </div>
</section>

<?php else: ?>

<form method="get" class="vf-filters" action="<?= e($self) ?>">
    <div>
        <label for="vfVacancy">Vacancy</label>
        <select id="vfVacancy" name="vacancy">
            <option value="0">All open vacancies</option>
            <?php foreach ($vac as $vo): ?>
                <option value="<?= (int)$vo['id'] ?>" <?= (int)$vo['id'] === $vacancyId ? 'selected' : '' ?>>
                    <?= e($vo['title']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label for="vfOutlook">Outlook</label>
        <select id="vfOutlook" name="outlook">
            <?php foreach ($outlookKeys as $ok): ?>
                <option value="<?= e($ok) ?>" <?= $ok === $outlookSel ? 'selected' : '' ?>><?= e($outlookLabel[$ok]) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label for="vfRange">Learn conversion from</label>
        <select id="vfRange" name="range">
            <?php foreach (VF_RANGES as $rg): ?>
                <option value="<?= (int)$rg ?>" <?= $rg === $range ? 'selected' : '' ?>><?= e($rangeLabel($rg)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <button type="submit" class="rc-btn rc-btn--primary"><i class="fas fa-filter"></i> Apply</button>
    </div>
</form>

<section class="vf-stats" aria-label="Forecast summary">
    <div class="vf-stat">
        <i class="fas fa-briefcase"></i>
        <strong><?= number_format($sum['remaining']) ?></strong>
        <span>Openings still to fill</span>
        <small><?= number_format($sum['hired']) ?> of <?= number_format($planned) ?> filled (<?= (int)$filledPct ?>%) across <?= number_format($sum['vac']) ?> open <?= vf_plural($sum['vac'], 'vacancy', 'vacancies') ?></small>
    </div>
    <div class="vf-stat">
        <i class="fas fa-user-check"></i>
        <strong><?= number_format($sum['expected'], 1) ?></strong>
        <span>Hires expected from the pipeline</span>
        <small>from <?= number_format($sum['live']) ?> live <?= vf_plural($sum['live'], 'application', 'applications') ?></small>
    </div>
    <div class="vf-stat">
        <i class="fas fa-triangle-exclamation"></i>
        <strong class="<?= ($sum['off'] + $sum['risk']) > 0 ? 'vf-warn' : 'vf-ok' ?>"><?= number_format($sum['off'] + $sum['risk']) ?></strong>
        <span>Vacancies off track or at risk</span>
        <small><?= number_format($sum['on']) ?> on track · <?= number_format($sum['risk']) ?> at risk · <?= number_format($sum['off']) ?> off track · <?= number_format($sum['filled']) ?> filled</small>
    </div>
    <div class="vf-stat">
        <i class="fas fa-user-plus"></i>
        <strong class="<?= $sum['need'] > 0 ? 'vf-warn' : '' ?>"><?= number_format($sum['need']) ?></strong>
        <span>More applicants needed</span>
        <small>to cover the openings the pipeline will not</small>
    </div>
</section>

<?php if (!$vac): ?>

<section class="rc-card rc-space">
    <div class="rc-card__body">
        <div class="rc-empty">
            <i class="fas fa-briefcase"></i>
            <strong>No open vacancies</strong>
            <span>There are no vacancies open for applications to forecast.</span>
        </div>
    </div>
</section>

<?php else: ?>

<!-- ===================== Key findings ===================== -->
<section class="rc-card rc-space" id="findings">
    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">Findings</span>
            <h3>What the forecast says</h3>
            <p>Based on the open vacancies in this view.</p>
        </div>
    </div>
    <div class="rc-card__body">
        <div class="vf-insights">

            <div class="vf-insight <?= $worst !== null ? 'is-hot' : '' ?>">
                <small>Most at-risk vacancy</small>
                <?php if ($worst === null): ?>
                    <strong>Nothing at risk</strong>
                    <span>Every vacancy that still has openings is on track.</span>
                <?php else: $wf = $forecast[$worst]; ?>
                    <strong><?= e($vac[$worst]['title']) ?></strong>
                    <span>
                        <?= (int)$wf['remaining'] ?> <?= vf_plural($wf['remaining'], 'opening', 'openings') ?> to fill,
                        <?= vf_prob_pct($wf['outProb']) ?>% likelihood<?= $wf['daysLeft'] !== null ? ' by the target date' : '' ?>.
                        <?= $wf['reasons'] ? e($wf['reasons'][0]) . '.' : '' ?>
                    </span>
                <?php endif; ?>
            </div>

            <div class="vf-insight <?= $sum['need'] > 0 ? 'is-hot' : '' ?>">
                <small>Biggest candidate shortfall</small>
                <?php if ($biggest === null): ?>
                    <strong>No shortfall</strong>
                    <span>The pipeline is expected to cover the remaining openings on every vacancy.</span>
                <?php else: $bf = $forecast[$biggest]; ?>
                    <strong><?= e($vac[$biggest]['title']) ?></strong>
                    <span>
                        Needs about <?= (int)$bf['need'] ?> more <?= vf_plural($bf['need'], 'applicant', 'applicants') ?>:
                        the pipeline expects <?= number_format($bf['expected'], 1) ?> of <?= (int)$bf['remaining'] ?> remaining
                        <?= vf_plural($bf['remaining'], 'hire', 'hires') ?>.
                    </span>
                <?php endif; ?>
            </div>

            <div class="vf-insight">
                <small>Soonest expected fill</small>
                <?php if ($soonest === null): ?>
                    <strong>Not available</strong>
                    <span>No vacancy with outstanding openings has enough information to project a date.</span>
                <?php else: $sf = $forecast[$soonest]; ?>
                    <strong><?= e($projDate($sf['projDays'])) ?></strong>
                    <span>
                        <?= e($vac[$soonest]['title']) ?> — in <?= (int)$sf['projDays'] ?> <?= vf_plural($sf['projDays'], 'day', 'days') ?>.
                        <?php if ($sum['lastDays'] !== null): ?>
                            The last forecastable opening is expected by <?= e($projDate($sum['lastDays'])) ?>.
                        <?php endif; ?>
                    </span>
                <?php endif; ?>
            </div>

            <div class="vf-insight <?= $sum['stalled'] > 0 ? 'is-hot' : '' ?>">
                <small>Stalled vacancies</small>
                <strong><?= number_format($sum['stalled']) ?> <?= vf_plural($sum['stalled'], 'vacancy', 'vacancies') ?></strong>
                <span>
                    <?= $sum['stalled'] > 0
                        ? 'No pipeline activity for ' . (int)VF_STALL_DAYS . '+ days while openings remain.'
                        : 'Every vacancy with openings has seen activity in the last ' . (int)VF_STALL_DAYS . ' days.' ?>
                </span>
            </div>

            <div class="vf-insight">
                <small>Offers awaiting a reply</small>
                <strong><?= number_format($sum['offers']) ?> <?= vf_plural($sum['offers'], 'offer', 'offers') ?></strong>
                <span>
                    Sent and not yet accepted or declined — the quickest route to closing
                    <?= number_format($sum['remaining']) ?> outstanding <?= vf_plural($sum['remaining'], 'opening', 'openings') ?>.
                </span>
            </div>

            <div class="vf-insight">
                <small>End-to-end conversion used</small>
                <strong><?= vf_prob_pct($model['pEntry']) ?>% of applicants are hired</strong>
                <span>
                    A new applicant typically needs about <?= (int)round($model['fullLen']) ?> days to travel the whole pipeline.
                    Learned from <?= number_format($learnedApps) ?> <?= vf_plural($learnedApps, 'application', 'applications') ?> (<?= e(strtolower($rangeLabel($range))) ?>).
                </span>
            </div>

        </div>
    </div>
</section>

<!-- ===================== Vacancy forecast ===================== -->
<section class="rc-card rc-space" id="forecast">
    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">Forecast</span>
            <h3>Fulfilment outlook per vacancy</h3>
            <p>Least likely to be filled first.</p>
        </div>
    </div>
    <div class="rc-card__body">
        <?php if (!$listIds): ?>
            <div class="rc-empty">
                <i class="fas fa-circle-check"></i>
                <strong>No vacancies match this outlook</strong>
                <span>Choose a different outlook or vacancy.</span>
            </div>
        <?php else: ?>
        <div class="rc-table-wrap">
            <table class="rc-table">
                <thead>
                    <tr>
                        <th>Vacancy</th>
                        <th>Openings</th>
                        <th>Live pipeline</th>
                        <th>Expected hires</th>
                        <th>Fill likelihood</th>
                        <th>Projected fill</th>
                        <th>Target date</th>
                        <th>Outlook</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($listIds as $oid):
                    $f = $forecast[$oid];
                    $v = $vac[$oid];
                    $pc = vf_prob_pct($f['outProb']);
                ?>
                    <tr>
                        <td class="vf-cell">
                            <a href="<?= e(url('recruiter/vacancy_view.php?id=' . (int)$oid)) ?>"><strong><?= e($v['title']) ?></strong></a>
                            <small><span class="rc-status <?= e($statusClass($v['status'])) ?>"><?= e(rc_label($v['status'])) ?></span></small>
                        </td>
                        <td class="vf-cell">
                            <strong><?= (int)$f['remaining'] ?></strong> to fill
                            <small><?= (int)$f['hired'] ?> of <?= (int)$f['openings'] ?> filled<?= $v['openSrc'] === 'assumed' ? ' · assumed 1 opening' : '' ?></small>
                        </td>
                        <td class="vf-cell">
                            <strong><?= number_format($f['liveN']) ?></strong>
                            <small>
                                <?= number_format($f['lateN']) ?> at interview or later
                                <?= $f['pausedN'] > 0 ? ' · ' . number_format($f['pausedN']) . ' on hold' : '' ?>
                            </small>
                        </td>
                        <td class="vf-cell">
                            <strong><?= number_format($f['expected'], 1) ?></strong>
                            <small>of <?= (int)$f['remaining'] ?> needed</small>
                        </td>
                        <td class="vf-cell">
                            <?php if ($f['class'] === 'filled'): ?>
                                <strong>—</strong>
                            <?php else: ?>
                                <div class="vf-bar"><span style="width:<?= (int)$pc ?>%;background:<?= e($barColor($f['outProb'])) ?>"></span></div>
                                <small><?= (int)$pc ?>%<?= $f['daysLeft'] !== null ? ' by target date' : ' from current pipeline' ?></small>
                            <?php endif; ?>
                        </td>
                        <td class="vf-cell">
                            <?php if ($f['class'] === 'filled'): ?>
                                <strong>Complete</strong>
                            <?php elseif ($f['projDays'] === null): ?>
                                <strong>Not forecastable</strong>
                                <small><?= e($f['note']) ?></small>
                            <?php else: ?>
                                <strong><?= e($projDate($f['projDays'])) ?></strong>
                                <small>in <?= (int)$f['projDays'] ?> <?= vf_plural($f['projDays'], 'day', 'days') ?> ·
                                    <?= $f['basis'] === 'inflow' ? 'needs new applicants' : 'from current pipeline' ?></small>
                            <?php endif; ?>
                        </td>
                        <td class="vf-cell">
                            <?php if ($v['target'] === null): ?>
                                <strong>—</strong>
                                <small>No required-by date</small>
                            <?php else: ?>
                                <strong><?= e($dateText($v['target'])) ?></strong>
                                <small>
                                    <?php if ($f['remaining'] === 0): ?>
                                        requisition
                                    <?php elseif ($f['daysLeft'] < 0): ?>
                                        <span class="vf-danger"><?= abs((int)$f['daysLeft']) ?> d overdue</span>
                                    <?php else: ?>
                                        <?= (int)$f['daysLeft'] ?> d left · requisition
                                    <?php endif; ?>
                                </small>
                            <?php endif; ?>
                        </td>
                        <td class="vf-cell">
                            <span class="vf-badge vf-badge--<?= e($f['class']) ?>"><?= e($badgeText[$f['class']]) ?></span>
                            <?php if ($f['class'] === 'filled'): ?>
                                <ul class="vf-reasons"><li>All openings are filled</li></ul>
                            <?php elseif ($f['reasons']): ?>
                                <ul class="vf-reasons">
                                    <?php foreach (array_slice($f['reasons'], 0, 3) as $reason): ?>
                                        <li><?= e($reason) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php else: ?>
                                <ul class="vf-reasons"><li>Pipeline covers the remaining openings</li></ul>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (count($shownIds) > count($listIds)): ?>
            <p class="vf-note">Showing <?= (int)VF_LIST_LIMIT ?> of <?= number_format(count($shownIds)) ?> vacancies. Filter by vacancy or outlook to see others.</p>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</section>

<!-- ===================== Action plan ===================== -->
<section class="rc-card rc-space" id="action-plan">
    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">Action plan</span>
            <h3>Recommended sourcing and follow-up activities</h3>
            <p>What to do next on each vacancy that still has openings, most urgent first.</p>
        </div>
    </div>
    <div class="rc-card__body">
        <?php if (!$planShown): ?>
            <div class="rc-empty">
                <i class="fas fa-circle-check"></i>
                <strong>No actions needed</strong>
                <span>No vacancy in this view has openings left to fill.</span>
            </div>
        <?php else: ?>
        <p class="vf-note" style="margin-top:0">
            <strong><?= number_format($planTotals['now']) ?></strong> <?= vf_plural($planTotals['now'], 'vacancy needs', 'vacancies need') ?> action now ·
            <strong><?= number_format($planTotals['src']) ?></strong> sourcing <?= vf_plural($planTotals['src'], 'action', 'actions') ?> ·
            <strong><?= number_format($planTotals['fol']) ?></strong> follow-up <?= vf_plural($planTotals['fol'], 'action', 'actions') ?> ·
            about <strong><?= number_format($planTotals['need']) ?></strong> more <?= vf_plural($planTotals['need'], 'applicant', 'applicants') ?> needed in total.
        </p>
        <div class="rc-table-wrap">
            <table class="rc-table">
                <thead>
                    <tr>
                        <th>Vacancy</th>
                        <th>Priority</th>
                        <th>Sourcing</th>
                        <th>Follow-up</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($planShown as $oid => $P):
                    $f = $forecast[$oid];
                    $v = $vac[$oid];
                ?>
                    <tr>
                        <td class="vf-cell">
                            <a href="<?= e(url('recruiter/vacancy_view.php?id=' . (int)$oid)) ?>"><strong><?= e($v['title']) ?></strong></a>
                            <small>
                                <?= (int)$f['remaining'] ?> to fill ·
                                <?= $f['projDays'] === null ? 'fill date not forecastable' : 'projected ' . e($projDate($f['projDays'])) ?>
                            </small>
                        </td>
                        <td class="vf-cell">
                            <span class="vf-badge vf-badge--<?= e($planBadge[$P['prio']]) ?>"><?= e($planLabel[$P['prio']]) ?></span>
                            <small><?= e($badgeText[$f['class']]) ?></small>
                        </td>
                        <td>
                            <?php if (!$P['src']): ?>
                                <span class="vf-plan-none">No extra sourcing needed</span>
                            <?php else: ?>
                                <ul class="vf-plan-list">
                                <?php foreach ($P['src'] as $it): ?>
                                    <li>
                                        <?= e($it['text']) ?>
                                        <span class="vf-plan-links">
                                            <?php foreach ($it['links'] as $lk): ?><a href="<?= e($lk[1]) ?>"><?= e($lk[0]) ?></a><?php endforeach; ?>
                                        </span>
                                    </li>
                                <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!$P['fol']): ?>
                                <span class="vf-plan-none">No follow-up needed</span>
                            <?php else: ?>
                                <ul class="vf-plan-list">
                                <?php foreach ($P['fol'] as $it): ?>
                                    <li>
                                        <?= e($it['text']) ?>
                                        <span class="vf-plan-links">
                                            <?php foreach ($it['links'] as $lk): ?><a href="<?= e($lk[1]) ?>"><?= e($lk[0]) ?></a><?php endforeach; ?>
                                        </span>
                                    </li>
                                <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (count($plan) > count($planShown)): ?>
            <p class="vf-note">Showing <?= (int)VF_LIST_LIMIT ?> of <?= number_format(count($plan)) ?> vacancies. Filter by vacancy or outlook to see others.</p>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</section>

<!-- ===================== Outstanding requirements and activity ===================== -->
<section class="rc-card rc-space" id="requirements">
    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">Requirements &amp; activity</span>
            <h3>Outstanding hiring requirements and recent recruitment activity</h3>
            <p>What is still needed to close each vacancy, and how much movement there has been lately.</p>
        </div>
    </div>
    <div class="rc-card__body">
        <?php if (!$listIds): ?>
            <div class="rc-empty">
                <i class="fas fa-list-check"></i>
                <strong>Nothing to show</strong>
                <span>No vacancies match this outlook.</span>
            </div>
        <?php else: ?>
        <div class="rc-table-wrap">
            <table class="rc-table">
                <thead>
                    <tr>
                        <th>Vacancy</th>
                        <th>Openings to fill</th>
                        <th>More applicants needed</th>
                        <th>Offers awaiting reply</th>
                        <th>Interviews ahead</th>
                        <th>Interviews overdue</th>
                        <th>Stuck</th>
                        <th>New applications (<?= (int)VF_ACTIVITY_DAYS ?> d)</th>
                        <th>Stage updates (<?= (int)VF_ACTIVITY_DAYS ?> d)</th>
                        <th>Last activity</th>
                        <th>Closes to applications</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($listIds as $oid):
                    $f = $forecast[$oid];
                    $v = $vac[$oid];
                    $closeIn = $v['closeTs'] !== null ? (int)floor(($v['closeTs'] - $nowTs) / 86400) : null;
                ?>
                    <tr>
                        <td class="vf-cell">
                            <a href="<?= e(url('recruiter/vacancy_view.php?id=' . (int)$oid)) ?>"><strong><?= e($v['title']) ?></strong></a>
                        </td>
                        <td><?= (int)$f['remaining'] ?></td>
                        <td class="<?= $f['need'] > 0 ? 'vf-warn' : '' ?>"><?= $f['remaining'] === 0 ? '—' : number_format($f['need']) ?></td>
                        <td><?= number_format($v['offersOut']) ?></td>
                        <td><?= number_format($v['ivUp']) ?></td>
                        <td class="<?= $v['ivOver'] > 0 ? 'vf-warn' : '' ?>"><?= number_format($v['ivOver']) ?></td>
                        <td class="<?= $v['stuck'] > 0 ? 'vf-warn' : '' ?>"><?= number_format($v['stuck']) ?></td>
                        <td><?= number_format($v['new14']) ?></td>
                        <td><?= number_format($f['activity']) ?></td>
                        <td class="vf-cell">
                            <?php if ($f['stalledDays'] === null): ?>
                                <strong>—</strong>
                                <small>No applications yet</small>
                            <?php else: ?>
                                <span class="<?= $f['stalled'] ? 'vf-warn' : '' ?>"><?= (int)$f['stalledDays'] ?> d ago</span>
                            <?php endif; ?>
                        </td>
                        <td class="vf-cell">
                            <?php if ($closeIn === null): ?>
                                —
                            <?php elseif ($closeIn < 0): ?>
                                <?= e($dateText($v['closeTs'])) ?>
                                <small>date has passed</small>
                            <?php else: ?>
                                <?= e($dateText($v['closeTs'])) ?>
                                <small><?= (int)$closeIn ?> d left</small>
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

<!-- ===================== Stage supply ===================== -->
<section class="rc-card rc-space" id="stages">
    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">Assumptions</span>
            <h3>Pipeline supply and conversion by stage</h3>
            <p>Where the live candidates are and how likely each stage is to end in a hire.</p>
        </div>
    </div>
    <div class="rc-card__body">
        <div class="rc-table-wrap">
            <table class="rc-table">
                <thead>
                    <tr>
                        <th>Stage</th>
                        <th>Candidates now</th>
                        <th>Pass rate to next stage</th>
                        <th>Chance of hire from here</th>
                        <th>Typical time in stage</th>
                        <th>Expected hires</th>
                    </tr>
                </thead>
                <tbody>
                <?php for ($k = 1; $k <= 7; $k++): ?>
                    <tr>
                        <td><strong><?= e(VF_STAGES[$k]) ?></strong></td>
                        <td><?= number_format($stageAgg[$k]['n']) ?></td>
                        <td class="vf-cell">
                            <?= vf_prob_pct($model['pass'][$k]) ?>%
                            <small>
                                <?= number_format($model['sample'][$k]) ?> resolved<?= $model['sample'][$k] < VF_MIN_SAMPLE ? ' · limited data, leaning on defaults' : '' ?>
                            </small>
                        </td>
                        <td class="vf-cell">
                            <div class="vf-bar"><span style="width:<?= vf_prob_pct($model['pHire'][$k]) ?>%;background:<?= e($stageColors[$k]) ?>"></span></div>
                            <small><?= vf_prob_pct($model['pHire'][$k]) ?>%</small>
                        </td>
                        <td class="vf-cell">
                            <?= e(vf_days_text($model['typ'][$k])) ?>
                            <small><?= $model['typSrc'][$k] === 'history' ? 'measured' : 'standard estimate' ?></small>
                        </td>
                        <td><?= number_format($stageAgg[$k]['e'], 1) ?></td>
                    </tr>
                <?php endfor; ?>
                    <tr>
                        <td><strong><?= e(VF_HOLD_LABEL) ?></strong></td>
                        <td><?= number_format($pausedAggN) ?></td>
                        <td>—</td>
                        <td class="vf-cell">
                            <?= (int)round(VF_HOLD_FACTOR * 100) ?>% of normal
                            <small>resumes after about <?= (int)VF_HOLD_DELAY ?> days</small>
                        </td>
                        <td>—</td>
                        <td><?= number_format($pausedAggE, 1) ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</section>

<!-- ===================== Method ===================== -->
<section class="rc-card rc-space" id="method">
    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">About these numbers</span>
            <h3>How the forecast is built</h3>
        </div>
    </div>
    <div class="rc-card__body">
        <p class="vf-note" style="margin-top:0">
            Every application still moving on an open vacancy is given a chance of ending in a hire, based on its current
            stage and the share of past applications that moved forward from each stage (blended with a standard starting
            assumption so that thin history cannot swing the result). The chance that a vacancy reaches its remaining
            openings comes from combining those individual chances, treating candidates as independent. Applications on hold
            or waitlisted keep <?= (int)round(VF_HOLD_FACTOR * 100) ?>% of that chance and resume about <?= (int)VF_HOLD_DELAY ?> days later.
        </p>
        <p class="vf-note">
            Timing adds up the typical days each candidate still needs: what is left of their current stage (never less than a
            quarter of it, shortened by time already waited) plus the typical days of every later stage. The projected fill
            date is the day the expected hires from the pipeline first cover the remaining openings. When the pipeline falls
            short, the date assumes new applicants keep arriving at the rate of the last <?= (int)VF_INFLOW_DAYS ?> days and
            travel the whole pipeline; dates more than <?= (int)VF_HORIZON_DAYS ?> days out are not forecast.
        </p>
        <p class="vf-note">
            Outlook: <strong>On track</strong> at <?= (int)VF_ON_TRACK_PCT ?>% fill likelihood or more,
            <strong>At risk</strong> from <?= (int)VF_AT_RISK_PCT ?>% to <?= (int)VF_ON_TRACK_PCT - 1 ?>%,
            <strong>Off track</strong> below <?= (int)VF_AT_RISK_PCT ?>%. When a requisition gives a required-by date,
            likelihood counts only candidates expected to finish before it. An on-track vacancy is downgraded to at risk when it
            has had no activity for <?= (int)VF_STALL_DAYS ?> days or its projected date is after the target date.
            Likelihood reflects candidates already in the pipeline and does not credit applicants who have not yet applied.
        </p>
        <p class="vf-note">
            Conversion rates are learned from applications submitted in the selected window (<?= e(strtolower($rangeLabel($range))) ?>),
            across all vacancies, using the same stage logic as the Pipeline Bottlenecks page.
            <?php if ($historyTime): ?>
                Typical stage durations come from the application status history where at least <?= (int)VF_MIN_SAMPLE ?> completed
                moves exist, otherwise a standard estimate is used. Activity counts stage changes in the last <?= (int)VF_ACTIVITY_DAYS ?> days.
            <?php elseif ($historyOk): ?>
                The status history has no timestamp column, so standard stage durations are used and activity counts
                applications updated in the last <?= (int)VF_ACTIVITY_DAYS ?> days.
            <?php else: ?>
                No usable status history was found, so standard stage durations are used and activity counts
                applications updated in the last <?= (int)VF_ACTIVITY_DAYS ?> days<?= $hasUpdated ? '' : ' (not available: no updated_at column)' ?>.
            <?php endif; ?>
        </p>
        <p class="vf-note">
            Openings per vacancy:
            <?= number_format($openingsSrcCount['vacancy']) ?> from the vacancy<?= $openCol !== null ? ' (' . e($openCol) . ')' : '' ?>,
            <?= number_format($openingsSrcCount['requisition']) ?> from its requisition,
            <?= number_format($openingsSrcCount['assumed']) ?> assumed to be one because no headcount is recorded.
            <?php if ($reqUsed): ?>
                Requisitions are read from <code><?= e((string)$reqTable) ?></code>; <?= number_format($reqLinked) ?> open
                <?= vf_plural($reqLinked, 'vacancy has', 'vacancies have') ?> a linked requisition value in use.
            <?php else: ?>
                No requisition table with a vacancy link was found, so no required-by dates are used and the outlook rests on fill likelihood alone.
            <?php endif; ?>
        </p>
        <p class="vf-note">
            Action plan: sourcing actions appear when the pipeline is expected to fall short of the remaining openings, the
            vacancy has had no new applications for <?= (int)VF_ACTIVITY_DAYS ?> days, or its closing date is near or has passed.
            Follow-up actions come from overdue interviews, unanswered offers, stuck or on-hold applications, stalled activity
            and a target date the projection will miss. <strong>Act now</strong> marks off-track vacancies and urgent items
            (closing within 7 days, overdue interviews, passed target dates); <strong>This week</strong> marks other delays;
            <strong>Monitor</strong> is for low-impact items.
        </p>
        <?php if ($truncated): ?>
            <p class="vf-note">This view is limited to the most recent <?= number_format(VF_ROW_CAP) ?> applications. Choose a shorter learning window for complete figures.</p>
        <?php endif; ?>
    </div>
</section>

<?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/_layout_end.php'; ?>
