<?php

require_once __DIR__ . '/../includes/bootstrap.php';

require_role('recruiter');

$user        = current_user();
$flashes     = render_flashes();
$currentPage = 'sourcing_campaigns';
$pageTitle   = 'Sourcing Campaigns';

require_once __DIR__ . '/_helpers.php';

$conn = Database::getConnection();

$recruiterId = (int)($user['id'] ?? $user['user_id'] ?? 0);

if ($recruiterId <= 0) {
    http_response_code(403);
    exit('Invalid Recruiter account.');
}

/* ==================================================================
 | Constants
 * ==================================================================*/

const SC_CHANNELS = [
    'job_board'   => 'Job boards',
    'linkedin'    => 'LinkedIn / professional networks',
    'social_media'=> 'Social media',
    'referral'    => 'Employee & candidate referrals',
    'university'  => 'University & campus outreach',
    'agency'      => 'Recruitment agencies',
    'events'      => 'Career fairs & events',
    'talent_pool' => 'Internal talent pool',
    'email'       => 'Email / newsletter campaigns',
    'community'   => 'Community & training partners',
    'other'       => 'Other',
];

const SC_STATUS_LABELS = [
    'planned'   => 'Planned',
    'active'    => 'Active',
    'paused'    => 'Paused',
    'completed' => 'Completed',
    'cancelled' => 'Cancelled',
];

// Allowed status moves.
const SC_TRANSITIONS = [
    'planned'   => ['active', 'cancelled'],
    'active'    => ['paused', 'completed', 'cancelled'],
    'paused'    => ['active', 'completed', 'cancelled'],
    'completed' => [],
    'cancelled' => [],
];

const SC_TRANSITION_LABELS = [
    'planned'   => ['active' => 'Launch campaign', 'cancelled' => 'Cancel campaign'],
    'active'    => ['paused' => 'Pause', 'completed' => 'Mark completed', 'cancelled' => 'Cancel campaign'],
    'paused'    => ['active' => 'Resume', 'completed' => 'Mark completed', 'cancelled' => 'Cancel campaign'],
];

// Campaigns in these states can have their plan edited.
const SC_EDITABLE = ['planned', 'active', 'paused'];

// Campaigns in these states accept monitoring results.
const SC_LOGGABLE = ['active', 'paused', 'completed'];

// Active campaigns with no results for this many days are flagged.
const SC_STALE_DAYS = 7;

// Application stages used to judge applicant quality (current status of the application).
// "Suitable" = reached shortlisting or any later stage.
const SC_SUITABLE    = ['shortlisted', 'assessment', 'interview_required', 'interview_scheduled', 'interview_completed',
                        'selected', 'waitlisted', 'offer_sent', 'offer_accepted', 'offer_declined'];
const SC_INTERVIEWED = ['interview_scheduled', 'interview_completed', 'selected', 'offer_sent', 'offer_accepted', 'offer_declined'];
const SC_OFFERED     = ['offer_sent', 'offer_accepted', 'offer_declined'];
// Same definition of a filled position as the Vacancy Management page.
const SC_HIRED       = ['offer_accepted'];

// Most applications that can be attributed in a single submission.
const SC_ATTRIBUTE_LIMIT = 100;

/* ==================================================================
 | Helpers (page-local, all prefixed sc_)
 * ==================================================================*/

if (!function_exists('sc_prepare')) {
    function sc_prepare(mysqli $conn, string $sql): mysqli_stmt
    {
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException($conn->error);
        }
        return $stmt;
    }
}

if (!function_exists('sc_scalar')) {
    /** First column of the first row, or null. */
    function sc_scalar(mysqli $conn, string $sql, string $types = '', array $params = [])
    {
        $stmt = sc_prepare($conn, $sql);
        if ($types !== '') {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $row = $stmt->get_result()->fetch_row();
        $stmt->close();
        return $row[0] ?? null;
    }
}

if (!function_exists('sc_ensure_tables')) {
    function sc_ensure_tables(mysqli $conn, ?string &$error): bool
    {
        try {
            if (!rc_has_table($conn, 'sourcing_campaigns')) {
                $ok = $conn->query(
                    "CREATE TABLE IF NOT EXISTS sourcing_campaigns (
                        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                        recruiter_id INT UNSIGNED NOT NULL,
                        opportunity_id INT UNSIGNED NULL,
                        name VARCHAR(190) NOT NULL,
                        objective TEXT NULL,
                        target_candidates INT UNSIGNED NOT NULL DEFAULT 0,
                        budget DECIMAL(12,2) NULL,
                        start_date DATE NOT NULL,
                        end_date DATE NULL,
                        status ENUM('planned','active','paused','completed','cancelled') NOT NULL DEFAULT 'planned',
                        notes TEXT NULL,
                        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        PRIMARY KEY (id),
                        KEY idx_sc_recruiter (recruiter_id, status),
                        KEY idx_sc_opportunity (opportunity_id)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
                );
                if (!$ok) { $error = $conn->error; return false; }
            }

            if (!rc_has_table($conn, 'sourcing_campaign_channels')) {
                $ok = $conn->query(
                    "CREATE TABLE IF NOT EXISTS sourcing_campaign_channels (
                        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                        campaign_id INT UNSIGNED NOT NULL,
                        channel VARCHAR(40) NOT NULL,
                        target_candidates INT UNSIGNED NULL,
                        budget DECIMAL(12,2) NULL,
                        notes VARCHAR(255) NOT NULL DEFAULT '',
                        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        PRIMARY KEY (id),
                        UNIQUE KEY uq_scc_campaign_channel (campaign_id, channel)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
                );
                if (!$ok) { $error = $conn->error; return false; }
            }

            if (!rc_has_table($conn, 'sourcing_campaign_results')) {
                $ok = $conn->query(
                    "CREATE TABLE IF NOT EXISTS sourcing_campaign_results (
                        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                        campaign_id INT UNSIGNED NOT NULL,
                        channel_id INT UNSIGNED NOT NULL,
                        recorded_on DATE NOT NULL,
                        reach INT UNSIGNED NOT NULL DEFAULT 0,
                        responses INT UNSIGNED NOT NULL DEFAULT 0,
                        candidates_sourced INT UNSIGNED NOT NULL DEFAULT 0,
                        shortlisted INT UNSIGNED NOT NULL DEFAULT 0,
                        interviews INT UNSIGNED NOT NULL DEFAULT 0,
                        hires INT UNSIGNED NOT NULL DEFAULT 0,
                        spend DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                        note VARCHAR(255) NOT NULL DEFAULT '',
                        recorded_by INT UNSIGNED NOT NULL,
                        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        PRIMARY KEY (id),
                        KEY idx_scr_campaign (campaign_id, recorded_on),
                        KEY idx_scr_channel (channel_id)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
                );
                if (!$ok) { $error = $conn->error; return false; }
            }
            if (!rc_has_table($conn, 'sourcing_campaign_applications')) {
                $ok = $conn->query(
                    "CREATE TABLE IF NOT EXISTS sourcing_campaign_applications (
                        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                        campaign_id INT UNSIGNED NOT NULL,
                        channel_id INT UNSIGNED NOT NULL,
                        application_id INT UNSIGNED NOT NULL,
                        candidate_id INT UNSIGNED NOT NULL DEFAULT 0,
                        attributed_by INT UNSIGNED NOT NULL,
                        note VARCHAR(255) NOT NULL DEFAULT '',
                        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        PRIMARY KEY (id),
                        UNIQUE KEY uq_sca_application (application_id),
                        KEY idx_sca_campaign (campaign_id, channel_id),
                        KEY idx_sca_candidate (candidate_id)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
                );
                if (!$ok) { $error = $conn->error; return false; }
            }
        } catch (Throwable $t) {
            $error = $t->getMessage();
            return false;
        }

        return true;
    }
}

if (!function_exists('sc_parse_date')) {
    function sc_parse_date(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') return null;
        $dt = DateTime::createFromFormat('!Y-m-d', $raw);
        if (!$dt || $dt->format('Y-m-d') !== $raw) return null;
        return $raw;
    }
}

if (!function_exists('sc_fmt')) {
    function sc_fmt(?string $dt, string $format = 'd M Y'): string
    {
        if (!$dt) return '—';
        $ts = strtotime($dt);
        return $ts ? date($format, $ts) : '—';
    }
}

if (!function_exists('sc_money')) {
    function sc_money(float $v): string
    {
        return 'R ' . number_format($v, 2, '.', ' ');
    }
}

if (!function_exists('sc_pct')) {
    function sc_pct($num, $den): ?int
    {
        return ((float)$den) > 0 ? (int)round(((float)$num / (float)$den) * 100) : null;
    }
}

if (!function_exists('sc_days_between')) {
    /** Whole days from $from to $to (negative when $to is earlier). */
    function sc_days_between(string $from, string $to): int
    {
        $a = new DateTimeImmutable($from);
        $b = new DateTimeImmutable($to);
        return (int)$a->diff($b)->format('%r%a');
    }
}

if (!function_exists('sc_parse_int')) {
    /** Blank → 0. Returns null when invalid or above $max. */
    function sc_parse_int(string $raw, int $max): ?int
    {
        $raw = trim($raw);
        if ($raw === '') return 0;
        if (!ctype_digit($raw) || strlen($raw) > 9) return null;
        $v = (int)$raw;
        return $v <= $max ? $v : null;
    }
}

if (!function_exists('sc_parse_money')) {
    /** Blank → [true, null]. Returns [ok, value]. Accepts 1234, 1234.5, "1 234.50". */
    function sc_parse_money(string $raw): array
    {
        $raw = str_replace([' ', ','], '', trim($raw));
        if ($raw === '') return [true, null];
        if (!preg_match('/^\d{1,8}(\.\d{1,2})?$/', $raw)) return [false, null];
        return [true, (float)$raw];
    }
}

if (!function_exists('sc_fetch_owned')) {
    function sc_fetch_owned(mysqli $conn, int $id, int $recruiterId): ?array
    {
        if ($id <= 0) return null;
        $stmt = sc_prepare($conn, 'SELECT * FROM sourcing_campaigns WHERE id = ? AND recruiter_id = ? LIMIT 1');
        $stmt->bind_param('ii', $id, $recruiterId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}

if (!function_exists('sc_in_list')) {
    /** SQL list of quoted values. Only ever called with the SC_* constants, never user input. */
    function sc_in_list(array $values): string
    {
        return "'" . implode("','", $values) . "'";
    }
}

if (!function_exists('sc_attr_sums')) {
    /** Aggregate columns over attributed applications (aliases: sa = attribution, ap = application). */
    function sc_attr_sums(): string
    {
        return 'COUNT(*) AS applicants, '
            . 'COUNT(DISTINCT sa.candidate_id) AS candidates, '
            . 'COALESCE(SUM(ap.status IN (' . sc_in_list(SC_SUITABLE) . ')), 0) AS suitable, '
            . 'COALESCE(SUM(ap.status IN (' . sc_in_list(SC_INTERVIEWED) . ')), 0) AS interviewed, '
            . 'COALESCE(SUM(ap.status IN (' . sc_in_list(SC_OFFERED) . ')), 0) AS offered, '
            . 'COALESCE(SUM(ap.status IN (' . sc_in_list(SC_HIRED) . ')), 0) AS hired';
    }
}

if (!function_exists('sc_rate')) {
    /** "NN%" of $num in $den, or an em dash when there is nothing to divide by. */
    function sc_rate($num, $den): string
    {
        $p = sc_pct($num, $den);
        return $p === null ? '—' : $p . '%';
    }
}

if (!function_exists('sc_cost')) {
    /** Money per unit, or null when there is no spend or no units. */
    function sc_cost(float $spend, int $count): ?float
    {
        return ($count > 0 && $spend > 0) ? $spend / $count : null;
    }
}

if (!function_exists('sc_cost_label')) {
    function sc_cost_label(?float $v): string
    {
        return $v === null ? '—' : sc_money($v);
    }
}

if (!function_exists('sc_stage_pill')) {
    /** Pill class for an application status. */
    function sc_stage_pill(string $status): string
    {
        if (in_array($status, SC_HIRED, true)) return 'is-good';
        if (in_array($status, ['rejected', 'withdrawn', 'offer_declined'], true)) return 'is-bad';
        if (in_array($status, SC_SUITABLE, true)) return 'is-info';
        if ($status === 'on_hold') return 'is-warn';
        return '';
    }
}

if (!function_exists('sc_read_campaign_input')) {
    /** Reads and validates the plan fields shared by create and edit. Returns [data, errors]. */
    function sc_read_campaign_input(mysqli $conn, bool $hasOpp, bool $isNew, string $today): array
    {
        $errors = [];

        $name      = trim((string)($_POST['name'] ?? ''));
        $oppRaw    = trim((string)($_POST['opportunity_id'] ?? ''));
        $objective = trim((string)($_POST['objective'] ?? ''));
        $targetRaw = trim((string)($_POST['target_candidates'] ?? ''));
        $budgetRaw = (string)($_POST['budget'] ?? '');
        $startRaw  = trim((string)($_POST['start_date'] ?? ''));
        $endRaw    = trim((string)($_POST['end_date'] ?? ''));
        $notes     = trim((string)($_POST['notes'] ?? ''));

        if ($name === '')                  $errors[] = 'Please enter a campaign name.';
        if (mb_strlen($name) > 190)        $errors[] = 'The campaign name is too long (190 characters max).';
        if (mb_strlen($objective) > 2000)  $errors[] = 'The objective is too long (2000 characters max).';
        if (mb_strlen($notes) > 2000)      $errors[] = 'The notes are too long (2000 characters max).';

        $opp = null;
        if ($oppRaw !== '') {
            if (!ctype_digit($oppRaw) || (int)$oppRaw < 1) {
                $errors[] = 'Please choose a valid vacancy.';
            } elseif ($hasOpp) {
                $exists = sc_scalar($conn, 'SELECT id FROM opportunities WHERE id = ? LIMIT 1', 'i', [(int)$oppRaw]);
                if ($exists === null) {
                    $errors[] = 'The selected vacancy no longer exists.';
                } else {
                    $opp = (int)$oppRaw;
                }
            }
        }

        $target = 0;
        if ($targetRaw === '' || !ctype_digit($targetRaw) || (int)$targetRaw < 1 || (int)$targetRaw > 1000000) {
            $errors[] = 'The candidate target must be a whole number between 1 and 1,000,000.';
        } else {
            $target = (int)$targetRaw;
        }

        [$budgetOk, $budget] = sc_parse_money($budgetRaw);
        if (!$budgetOk) $errors[] = 'The budget must be an amount such as 15000 or 15000.50.';

        $start = sc_parse_date($startRaw);
        $end   = sc_parse_date($endRaw);
        if ($start === null)                       $errors[] = 'Please enter a valid start date.';
        if ($endRaw !== '' && $end === null)       $errors[] = 'The end date is not valid.';
        if ($start !== null && $end !== null && $end < $start) {
            $errors[] = 'The end date cannot be before the start date.';
        }
        if ($isNew && $end !== null && $end < $today) {
            $errors[] = 'The end date cannot be in the past.';
        }

        return [[
            'name'      => $name,
            'opp'       => $opp,
            'objective' => $objective,
            'target'    => $target,
            'budget'    => $budget,
            'start'     => $start,
            'end'       => $end,
            'notes'     => $notes,
        ], $errors];
    }
}

if (!function_exists('sc_flags')) {
    /** Attention flags for a campaign. Returns a list of [level, text]. */
    function sc_flags(array $c, int $sourced, float $spend, ?string $lastLogged, string $today): array
    {
        $flags  = [];
        $status = (string)$c['status'];
        $start  = (string)$c['start_date'];
        $end    = $c['end_date'] !== null ? (string)$c['end_date'] : null;

        if ($status === 'active') {
            if ($end !== null && $end < $today) {
                $flags[] = ['danger', 'Past its end date but still active'];
            }

            if ($start <= $today) {
                if ($lastLogged === null) {
                    if (sc_days_between($start, $today) >= SC_STALE_DAYS) {
                        $flags[] = ['warn', 'No results logged yet'];
                    }
                } elseif (sc_days_between($lastLogged, $today) >= SC_STALE_DAYS) {
                    $flags[] = ['warn', 'No results logged for ' . sc_days_between($lastLogged, $today) . ' days'];
                }

                if ($end !== null) {
                    $total   = sc_days_between($start, $end) + 1;
                    $elapsed = min($total, sc_days_between($start, $today) + 1);
                    $target  = (int)$c['target_candidates'];
                    if ($total > 0 && $elapsed >= SC_STALE_DAYS && $target > 0) {
                        $expected = $target * $elapsed / $total;
                        if ($sourced < $expected * 0.7) {
                            $flags[] = ['warn', 'Behind pace: ' . number_format($sourced) . ' sourced vs about ' . number_format((int)round($expected)) . ' expected by now'];
                        }
                    }
                }
            }
        }

        if ($c['budget'] !== null && $spend > (float)$c['budget']) {
            $flags[] = ['danger', 'Spend exceeds the campaign budget'];
        }

        return $flags;
    }
}

if (!function_exists('sc_render_campaign_fields')) {
    /** Plan form fields, shared by the create and edit modals. */
    function sc_render_campaign_fields(string $p, array $opps): void
    {
        ?>
        <div class="sc-field">
            <label for="<?= $p ?>Name">Campaign name</label>
            <input class="sc-input" id="<?= $p ?>Name" name="name" maxlength="190" data-fill="cname"
                   placeholder="e.g. Q1 Graduate Developer Sourcing" required>
        </div>

        <div class="sc-field">
            <label for="<?= $p ?>Opp">Linked vacancy <small>(optional)</small></label>
            <select class="sc-select" id="<?= $p ?>Opp" name="opportunity_id" data-fill="opp">
                <option value="">Not linked to a vacancy</option>
                <?php foreach ($opps as $o): ?>
                    <option value="<?= (int)$o['id'] ?>"><?= e((string)$o['title']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="sc-field">
            <label for="<?= $p ?>Objective">Objective <small>(optional)</small></label>
            <textarea class="sc-textarea" id="<?= $p ?>Objective" name="objective" maxlength="2000" data-fill="objective"
                      placeholder="Who are you trying to reach and why?"></textarea>
        </div>

        <div class="sc-row2">
            <div class="sc-field">
                <label for="<?= $p ?>Target">Candidate target</label>
                <input class="sc-input" type="number" id="<?= $p ?>Target" name="target_candidates" min="1" max="1000000" step="1" data-fill="target" required>
                <span class="sc-hint">Candidates you aim to source in total.</span>
            </div>
            <div class="sc-field">
                <label for="<?= $p ?>Budget">Budget (R) <small>(optional)</small></label>
                <input class="sc-input" id="<?= $p ?>Budget" name="budget" inputmode="decimal" maxlength="12" data-fill="budget" placeholder="e.g. 15000">
            </div>
        </div>

        <div class="sc-row2">
            <div class="sc-field">
                <label for="<?= $p ?>Start">Start date</label>
                <input class="sc-input" type="date" id="<?= $p ?>Start" name="start_date" data-fill="start" required>
            </div>
            <div class="sc-field">
                <label for="<?= $p ?>End">End date <small>(optional)</small></label>
                <input class="sc-input" type="date" id="<?= $p ?>End" name="end_date" data-fill="end">
            </div>
        </div>

        <div class="sc-field">
            <label for="<?= $p ?>Notes">Notes <small>(optional)</small></label>
            <textarea class="sc-textarea" id="<?= $p ?>Notes" name="notes" maxlength="2000" data-fill="notes"></textarea>
        </div>
        <?php
    }
}

/* ==================================================================
 | Schema
 * ==================================================================*/

$schemaError = null;
$schemaReady = sc_ensure_tables($conn, $schemaError);

$hasOpp = rc_has_table($conn, 'opportunities');
$today  = date('Y-m-d');
$self   = url('recruiter/sourcing_campaigns.php');

/* ==================================================================
 | POST handling (post → redirect → get)
 * ==================================================================*/

if ($schemaReady && $_SERVER['REQUEST_METHOD'] === 'POST') {

    rc_verify_csrf();

    $action     = trim((string)($_POST['action'] ?? ''));
    $postedId   = (int)($_POST['campaign_id'] ?? 0);
    $redirect   = $postedId > 0 ? $self . '?id=' . $postedId : $self;

    try {

        /* -------------------- Plan a new campaign -------------------- */
        if ($action === 'create') {

            [$in, $errors] = sc_read_campaign_input($conn, $hasOpp, true, $today);

            if ($errors) {
                rc_flash('danger', implode(' ', $errors));
            } else {
                $stmt = sc_prepare(
                    $conn,
                    'INSERT INTO sourcing_campaigns
                        (recruiter_id, name, opportunity_id, objective, target_candidates,
                         budget, start_date, end_date, notes)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->bind_param(
                    'isisidsss',
                    $recruiterId, $in['name'], $in['opp'], $in['objective'], $in['target'],
                    $in['budget'], $in['start'], $in['end'], $in['notes']
                );
                $stmt->execute();
                $newId = (int)$conn->insert_id;
                $stmt->close();

                rc_activity(
                    $conn, $recruiterId, 'sourcing_campaign_created',
                    'Planned sourcing campaign "' . $in['name'] . '"',
                    'sourcing_campaign', $newId
                );
                rc_flash('success', 'Campaign planned. Add the channels you will source through, then launch it.');
                $redirect = $self . '?id=' . $newId;
            }
        }

        /* -------------------- Edit the plan -------------------- */
        elseif ($action === 'update') {

            $camp = sc_fetch_owned($conn, $postedId, $recruiterId);
            [$in, $errors] = sc_read_campaign_input($conn, $hasOpp, false, $today);

            if (!$camp) {
                $errors[] = 'Campaign not found.';
            } elseif (!in_array((string)$camp['status'], SC_EDITABLE, true)) {
                $errors[] = 'Completed or cancelled campaigns cannot be edited.';
            } else {
                if ($in['budget'] !== null) {
                    $allocated = (float)sc_scalar(
                        $conn,
                        'SELECT COALESCE(SUM(budget), 0) FROM sourcing_campaign_channels WHERE campaign_id = ?',
                        'i', [$postedId]
                    );
                    if ($allocated > $in['budget']) {
                        $errors[] = 'The budget cannot be lower than the ' . sc_money($allocated) . ' already allocated to channels.';
                    }
                }
                $oldOpp = $camp['opportunity_id'] !== null ? (int)$camp['opportunity_id'] : null;
                if (
                    $in['opp'] !== $oldOpp
                    && (int)sc_scalar($conn, 'SELECT COUNT(*) FROM sourcing_campaign_applications WHERE campaign_id = ?', 'i', [$postedId]) > 0
                ) {
                    $errors[] = 'The linked vacancy cannot be changed once applications have been attributed to this campaign. Remove those source records first.';
                }
                if ((string)$camp['status'] === 'active' && $in['end'] !== null && $in['end'] < $today) {
                    $errors[] = 'An active campaign cannot have an end date in the past. Choose a later date or mark it completed.';
                }
            }

            if ($errors) {
                rc_flash('danger', implode(' ', $errors));
            } else {
                $stmt = sc_prepare(
                    $conn,
                    "UPDATE sourcing_campaigns
                     SET name = ?, opportunity_id = ?, objective = ?, target_candidates = ?,
                         budget = ?, start_date = ?, end_date = ?, notes = ?
                     WHERE id = ? AND recruiter_id = ? AND status IN ('planned','active','paused')"
                );
                $stmt->bind_param(
                    'sisidsssii',
                    $in['name'], $in['opp'], $in['objective'], $in['target'],
                    $in['budget'], $in['start'], $in['end'], $in['notes'],
                    $postedId, $recruiterId
                );
                $stmt->execute();
                $stmt->close();

                rc_activity(
                    $conn, $recruiterId, 'sourcing_campaign_updated',
                    'Updated sourcing campaign #' . $postedId,
                    'sourcing_campaign', $postedId
                );
                rc_flash('success', 'Campaign updated.');
            }
        }

        /* -------------------- Change status -------------------- */
        elseif ($action === 'set_status') {

            $camp = sc_fetch_owned($conn, $postedId, $recruiterId);
            $new  = trim((string)($_POST['status'] ?? ''));

            if (!$camp) {
                rc_flash('danger', 'Campaign not found.');
            } elseif (!in_array($new, SC_TRANSITIONS[(string)$camp['status']] ?? [], true)) {
                rc_flash('danger', 'This campaign cannot be moved from ' . strtolower(SC_STATUS_LABELS[(string)$camp['status']] ?? (string)$camp['status'])
                    . ' to ' . strtolower(SC_STATUS_LABELS[$new] ?? $new) . '.');
            } elseif (
                $new === 'active'
                && (int)sc_scalar($conn, 'SELECT COUNT(*) FROM sourcing_campaign_channels WHERE campaign_id = ?', 'i', [$postedId]) < 1
            ) {
                rc_flash('danger', 'Add at least one sourcing channel before launching the campaign.');
            } elseif ($new === 'active' && $camp['end_date'] !== null && (string)$camp['end_date'] < $today) {
                rc_flash('danger', 'The end date has passed. Edit the campaign and set a later end date first.');
            } else {
                $old  = (string)$camp['status'];
                $stmt = sc_prepare(
                    $conn,
                    'UPDATE sourcing_campaigns SET status = ? WHERE id = ? AND recruiter_id = ? AND status = ?'
                );
                $stmt->bind_param('siis', $new, $postedId, $recruiterId, $old);
                $stmt->execute();
                $changed = $stmt->affected_rows > 0;
                $stmt->close();

                if ($changed) {
                    rc_activity(
                        $conn, $recruiterId, 'sourcing_campaign_status_changed',
                        'Sourcing campaign #' . $postedId . ' status ' . $old . ' -> ' . $new,
                        'sourcing_campaign', $postedId
                    );
                    rc_flash('success', 'Campaign is now ' . strtolower(SC_STATUS_LABELS[$new]) . '.');
                } else {
                    rc_flash('danger', 'The status could not be changed. Please refresh and try again.');
                }
            }
        }

        /* -------------------- Delete a campaign -------------------- */
        elseif ($action === 'delete') {

            $camp = sc_fetch_owned($conn, $postedId, $recruiterId);

            if (!$camp) {
                rc_flash('danger', 'Campaign not found.');
                $redirect = $self;
            } elseif (!in_array((string)$camp['status'], ['planned', 'cancelled'], true)) {
                rc_flash('danger', 'Only planned or cancelled campaigns can be deleted.');
            } else {
                $conn->begin_transaction();
                try {
                    foreach ([
                        'DELETE FROM sourcing_campaign_applications WHERE campaign_id = ?',
                        'DELETE FROM sourcing_campaign_results WHERE campaign_id = ?',
                        'DELETE FROM sourcing_campaign_channels WHERE campaign_id = ?',
                    ] as $sql) {
                        $stmt = sc_prepare($conn, $sql);
                        $stmt->bind_param('i', $postedId);
                        $stmt->execute();
                        $stmt->close();
                    }
                    $stmt = sc_prepare($conn, 'DELETE FROM sourcing_campaigns WHERE id = ? AND recruiter_id = ?');
                    $stmt->bind_param('ii', $postedId, $recruiterId);
                    $stmt->execute();
                    $stmt->close();
                    $conn->commit();
                } catch (Throwable $t) {
                    $conn->rollback();
                    throw $t;
                }

                rc_activity(
                    $conn, $recruiterId, 'sourcing_campaign_deleted',
                    'Deleted sourcing campaign "' . (string)$camp['name'] . '"',
                    'sourcing_campaign', $postedId
                );
                rc_flash('success', 'Campaign deleted.');
                $redirect = $self;
            }
        }

        /* -------------------- Add a channel -------------------- */
        elseif ($action === 'add_channel') {

            $camp       = sc_fetch_owned($conn, $postedId, $recruiterId);
            $channel    = trim((string)($_POST['channel'] ?? ''));
            $targetRaw  = (string)($_POST['target_candidates'] ?? '');
            $notes      = trim((string)($_POST['notes'] ?? ''));
            [$budgetOk, $budget] = sc_parse_money((string)($_POST['budget'] ?? ''));

            $errors = [];
            if (!$camp) {
                $errors[] = 'Campaign not found.';
            } elseif (!in_array((string)$camp['status'], SC_EDITABLE, true)) {
                $errors[] = 'Channels can only be added to planned, active or paused campaigns.';
            }
            if (!isset(SC_CHANNELS[$channel])) {
                $errors[] = 'Please choose a valid channel.';
            }

            $chTarget = null;
            if (trim($targetRaw) !== '') {
                $chTarget = sc_parse_int($targetRaw, 1000000);
                if ($chTarget === null || $chTarget < 1) {
                    $errors[] = 'The channel target must be a whole number between 1 and 1,000,000.';
                    $chTarget = null;
                }
            }
            if (!$budgetOk) $errors[] = 'The channel budget must be an amount such as 2500 or 2500.50.';
            if (mb_strlen($notes) > 255) $errors[] = 'The notes are too long (255 characters max).';

            if ($camp && !$errors) {
                $dup = sc_scalar(
                    $conn,
                    'SELECT id FROM sourcing_campaign_channels WHERE campaign_id = ? AND channel = ? LIMIT 1',
                    'is', [$postedId, $channel]
                );
                if ($dup !== null) {
                    $errors[] = 'That channel is already part of this campaign.';
                }

                if ($budget !== null && $camp['budget'] !== null) {
                    $allocated = (float)sc_scalar(
                        $conn,
                        'SELECT COALESCE(SUM(budget), 0) FROM sourcing_campaign_channels WHERE campaign_id = ?',
                        'i', [$postedId]
                    );
                    if ($allocated + $budget > (float)$camp['budget'] + 0.001) {
                        $left = max(0.0, (float)$camp['budget'] - $allocated);
                        $errors[] = 'That would exceed the campaign budget. ' . sc_money($left) . ' is still unallocated.';
                    }
                }
            }

            if ($errors) {
                rc_flash('danger', implode(' ', $errors));
            } else {
                $stmt = sc_prepare(
                    $conn,
                    'INSERT INTO sourcing_campaign_channels (campaign_id, channel, target_candidates, budget, notes)
                     VALUES (?, ?, ?, ?, ?)'
                );
                $stmt->bind_param('isids', $postedId, $channel, $chTarget, $budget, $notes);
                $stmt->execute();
                $stmt->close();

                rc_activity(
                    $conn, $recruiterId, 'sourcing_channel_added',
                    'Added channel "' . SC_CHANNELS[$channel] . '" to sourcing campaign #' . $postedId,
                    'sourcing_campaign', $postedId
                );
                rc_flash('success', 'Channel added.');
            }
        }

        /* -------------------- Remove a channel -------------------- */
        elseif ($action === 'remove_channel') {

            $camp      = sc_fetch_owned($conn, $postedId, $recruiterId);
            $channelId = (int)($_POST['channel_id'] ?? 0);

            if (!$camp) {
                rc_flash('danger', 'Campaign not found.');
            } elseif (!in_array((string)$camp['status'], SC_EDITABLE, true)) {
                rc_flash('danger', 'Channels can only be removed from planned, active or paused campaigns.');
            } else {
                $found = sc_scalar(
                    $conn,
                    'SELECT id FROM sourcing_campaign_channels WHERE id = ? AND campaign_id = ? LIMIT 1',
                    'ii', [$channelId, $postedId]
                );
                $used = (int)sc_scalar(
                    $conn,
                    'SELECT COUNT(*) FROM sourcing_campaign_results WHERE channel_id = ?',
                    'i', [$channelId]
                ) + (int)sc_scalar(
                    $conn,
                    'SELECT COUNT(*) FROM sourcing_campaign_applications WHERE channel_id = ?',
                    'i', [$channelId]
                );
                $remaining = (int)sc_scalar(
                    $conn,
                    'SELECT COUNT(*) FROM sourcing_campaign_channels WHERE campaign_id = ?',
                    'i', [$postedId]
                );

                if ($found === null) {
                    rc_flash('danger', 'Channel not found.');
                } elseif ($used > 0) {
                    rc_flash('danger', 'This channel has logged results or attributed applications, so it cannot be removed.');
                } elseif ((string)$camp['status'] !== 'planned' && $remaining <= 1) {
                    rc_flash('danger', 'A running campaign must keep at least one channel.');
                } else {
                    $stmt = sc_prepare($conn, 'DELETE FROM sourcing_campaign_channels WHERE id = ? AND campaign_id = ?');
                    $stmt->bind_param('ii', $channelId, $postedId);
                    $stmt->execute();
                    $stmt->close();

                    rc_activity(
                        $conn, $recruiterId, 'sourcing_channel_removed',
                        'Removed a channel from sourcing campaign #' . $postedId,
                        'sourcing_campaign', $postedId
                    );
                    rc_flash('success', 'Channel removed.');
                }
            }
        }

        /* -------------------- Log monitoring results -------------------- */
        elseif ($action === 'log_result') {

            $camp      = sc_fetch_owned($conn, $postedId, $recruiterId);
            $channelId = (int)($_POST['channel_id'] ?? 0);
            $recorded  = sc_parse_date((string)($_POST['recorded_on'] ?? ''));
            $note      = trim((string)($_POST['note'] ?? ''));

            $labels = [
                'reach'              => 'Reach',
                'responses'          => 'Responses',
                'candidates_sourced' => 'Candidates sourced',
                'shortlisted'        => 'Shortlisted',
                'interviews'         => 'Interviews',
                'hires'              => 'Hires',
            ];
            $vals   = [];
            $errors = [];

            if (!$camp) {
                $errors[] = 'Campaign not found.';
            } elseif (!in_array((string)$camp['status'], SC_LOGGABLE, true)) {
                $errors[] = 'Results can only be logged once a campaign has been launched.';
            }

            foreach ($labels as $field => $label) {
                $v = sc_parse_int((string)($_POST[$field] ?? ''), 10000000);
                if ($v === null) {
                    $errors[] = $label . ' must be a whole number between 0 and 10,000,000.';
                    $v = 0;
                }
                $vals[$field] = $v;
            }

            [$spendOk, $spend] = sc_parse_money((string)($_POST['spend'] ?? ''));
            if (!$spendOk) $errors[] = 'Spend must be an amount such as 750 or 750.50.';
            $spend = $spend ?? 0.0;

            if ($recorded === null) {
                $errors[] = 'Please enter a valid date for these results.';
            } elseif ($recorded > $today) {
                $errors[] = 'Results cannot be dated in the future.';
            } elseif ($camp && $recorded < (string)$camp['start_date']) {
                $errors[] = 'Results cannot be dated before the campaign start date (' . sc_fmt((string)$camp['start_date']) . ').';
            }

            if (mb_strlen($note) > 255) $errors[] = 'The note is too long (255 characters max).';

            if (!$errors && array_sum($vals) === 0 && $spend <= 0) {
                $errors[] = 'Enter at least one figure or an amount spent.';
            }

            if ($camp && !$errors) {
                $ch = sc_scalar(
                    $conn,
                    'SELECT id FROM sourcing_campaign_channels WHERE id = ? AND campaign_id = ? LIMIT 1',
                    'ii', [$channelId, $postedId]
                );
                if ($ch === null) {
                    $errors[] = 'Please choose one of this campaign\'s channels.';
                }
            }

            if ($errors) {
                rc_flash('danger', implode(' ', $errors));
            } else {
                $stmt = sc_prepare(
                    $conn,
                    'INSERT INTO sourcing_campaign_results
                        (campaign_id, channel_id, recorded_on, reach, responses, candidates_sourced,
                         shortlisted, interviews, hires, spend, note, recorded_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->bind_param(
                    'iisiiiiiidsi',
                    $postedId, $channelId, $recorded,
                    $vals['reach'], $vals['responses'], $vals['candidates_sourced'],
                    $vals['shortlisted'], $vals['interviews'], $vals['hires'],
                    $spend, $note, $recruiterId
                );
                $stmt->execute();
                $stmt->close();

                rc_activity(
                    $conn, $recruiterId, 'sourcing_results_logged',
                    'Logged results for sourcing campaign #' . $postedId,
                    'sourcing_campaign', $postedId
                );
                rc_flash('success', 'Results logged.');
            }
        }

        /* -------------------- Delete a logged result -------------------- */
        elseif ($action === 'delete_result') {

            $camp     = sc_fetch_owned($conn, $postedId, $recruiterId);
            $resultId = (int)($_POST['result_id'] ?? 0);

            if (!$camp) {
                rc_flash('danger', 'Campaign not found.');
            } elseif (!in_array((string)$camp['status'], SC_LOGGABLE, true)) {
                rc_flash('danger', 'Results can only be changed on a launched campaign.');
            } else {
                $stmt = sc_prepare($conn, 'DELETE FROM sourcing_campaign_results WHERE id = ? AND campaign_id = ?');
                $stmt->bind_param('ii', $resultId, $postedId);
                $stmt->execute();
                $deleted = $stmt->affected_rows > 0;
                $stmt->close();

                if ($deleted) {
                    rc_activity(
                        $conn, $recruiterId, 'sourcing_result_deleted',
                        'Deleted a logged result from sourcing campaign #' . $postedId,
                        'sourcing_campaign', $postedId
                    );
                    rc_flash('success', 'Logged entry removed.');
                } else {
                    rc_flash('danger', 'That entry could not be found.');
                }
            }
        }

        /* -------------------- Attribute applications to a channel -------------------- */
        elseif ($action === 'attribute') {

            $camp      = sc_fetch_owned($conn, $postedId, $recruiterId);
            $channelId = (int)($_POST['channel_id'] ?? 0);
            $note      = trim((string)($_POST['note'] ?? ''));
            $rawIds    = $_POST['application_ids'] ?? [];
            $appIds    = [];

            if (is_array($rawIds)) {
                foreach ($rawIds as $v) {
                    $v = (int)$v;
                    if ($v > 0) $appIds[$v] = $v;
                }
            }
            $appIds = array_values($appIds);

            $errors = [];
            if (!$camp) {
                $errors[] = 'Campaign not found.';
            } elseif (!in_array((string)$camp['status'], SC_LOGGABLE, true)) {
                $errors[] = 'Applications can be attributed once the campaign has been launched.';
            } elseif ($camp['opportunity_id'] === null) {
                $errors[] = 'Link this campaign to a vacancy before attributing applications.';
            }
            if (!$appIds) {
                $errors[] = 'Select at least one application.';
            } elseif (count($appIds) > SC_ATTRIBUTE_LIMIT) {
                $errors[] = 'Select no more than ' . SC_ATTRIBUTE_LIMIT . ' applications at a time.';
            }
            if (mb_strlen($note) > 255) $errors[] = 'The note is too long (255 characters max).';

            if ($camp && !$errors) {
                $ch = sc_scalar(
                    $conn,
                    'SELECT id FROM sourcing_campaign_channels WHERE id = ? AND campaign_id = ? LIMIT 1',
                    'ii', [$channelId, $postedId]
                );
                if ($ch === null) {
                    $errors[] = 'Please choose one of this campaign\'s channels.';
                }
            }

            if ($errors) {
                rc_flash('danger', implode(' ', $errors));
            } else {
                $oppId   = (int)$camp['opportunity_id'];
                $idList  = implode(',', $appIds); // integers only
                $valid   = [];

                $stmt = sc_prepare(
                    $conn,
                    "SELECT a.id, a.candidate_id
                     FROM applications a
                     WHERE a.id IN ($idList)
                       AND a.opportunity_id = ?
                       AND a.status <> 'draft'
                       AND NOT EXISTS (
                            SELECT 1 FROM sourcing_campaign_applications x WHERE x.application_id = a.id
                       )"
                );
                $stmt->bind_param('i', $oppId);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($r = $res->fetch_assoc()) $valid[] = $r;
                $stmt->close();

                if (!$valid) {
                    rc_flash('danger', 'None of the selected applications can be attributed. They may belong to a different vacancy or already have a recorded source.');
                } else {
                    $conn->begin_transaction();
                    try {
                        $stmt = sc_prepare(
                            $conn,
                            'INSERT INTO sourcing_campaign_applications
                                (campaign_id, channel_id, application_id, candidate_id, attributed_by, note)
                             VALUES (?, ?, ?, ?, ?, ?)'
                        );
                        foreach ($valid as $v) {
                            $applicationId = (int)$v['id'];
                            $candidateId   = (int)$v['candidate_id'];
                            $stmt->bind_param('iiiiis', $postedId, $channelId, $applicationId, $candidateId, $recruiterId, $note);
                            $stmt->execute();
                        }
                        $stmt->close();
                        $conn->commit();
                    } catch (Throwable $t) {
                        $conn->rollback();
                        throw $t;
                    }

                    rc_activity(
                        $conn, $recruiterId, 'sourcing_applications_attributed',
                        'Attributed ' . count($valid) . ' application(s) to sourcing campaign #' . $postedId,
                        'sourcing_campaign', $postedId
                    );

                    $skipped = count($appIds) - count($valid);
                    rc_flash('success', count($valid) . ' application' . (count($valid) === 1 ? '' : 's') . ' attributed.'
                        . ($skipped > 0 ? ' ' . $skipped . ' skipped (different vacancy or already attributed).' : ''));
                }
            }
        }

        /* -------------------- Remove an attribution -------------------- */
        elseif ($action === 'unattribute') {

            $camp   = sc_fetch_owned($conn, $postedId, $recruiterId);
            $attrId = (int)($_POST['attribution_id'] ?? 0);

            if (!$camp) {
                rc_flash('danger', 'Campaign not found.');
            } else {
                $stmt = sc_prepare($conn, 'DELETE FROM sourcing_campaign_applications WHERE id = ? AND campaign_id = ?');
                $stmt->bind_param('ii', $attrId, $postedId);
                $stmt->execute();
                $deleted = $stmt->affected_rows > 0;
                $stmt->close();

                if ($deleted) {
                    rc_activity(
                        $conn, $recruiterId, 'sourcing_attribution_removed',
                        'Removed an application source record from sourcing campaign #' . $postedId,
                        'sourcing_campaign', $postedId
                    );
                    rc_flash('success', 'Source record removed.');
                } else {
                    rc_flash('danger', 'That record could not be found.');
                }
            }
        }

        else {
            rc_flash('danger', 'Unknown action.');
        }

    } catch (Throwable $t) {
        error_log('sourcing_campaigns.php: ' . $t->getMessage());
        rc_flash('danger', 'Something went wrong while saving. Please try again.');
    }

    header('Location: ' . $redirect);
    exit;
}

/* ==================================================================
 | Data for display
 * ==================================================================*/

$detailId = (int)($_GET['id'] ?? 0);
$view     = ((string)($_GET['view'] ?? '') === 'insights') ? 'insights' : 'list';
$campaign = null;

if ($schemaReady && $detailId > 0) {
    $campaign = sc_fetch_owned($conn, $detailId, $recruiterId);
    if (!$campaign) {
        rc_flash('danger', 'Campaign not found.');
        header('Location: ' . $self);
        exit;
    }
}

$opps = [];
if ($schemaReady && $hasOpp) {
    try {
        $res = $conn->query('SELECT id, title FROM opportunities ORDER BY id DESC LIMIT 500');
        if ($res) {
            while ($r = $res->fetch_assoc()) $opps[] = $r;
            $res->free();
        }
    } catch (Throwable $t) {
        error_log('sourcing_campaigns.php opportunities: ' . $t->getMessage());
        $opps = [];
    }
}

$oppTitles = [];
foreach ($opps as $o) $oppTitles[(int)$o['id']] = (string)$o['title'];

/* ---------------- List mode ---------------- */

$tab       = (string)($_GET['tab'] ?? 'all');
if (!in_array($tab, ['all', 'planned', 'active', 'paused', 'closed'], true)) $tab = 'all';
$q         = trim((string)($_GET['q'] ?? ''));
$campaigns = [];
$stats     = ['total' => 0, 'active' => 0, 'planned' => 0, 'sourced' => 0, 'spend' => 0.0, 'hires' => 0, 'attention' => 0];

if ($schemaReady && !$campaign && $view === 'list') {

    $stmt = sc_prepare(
        $conn,
        "SELECT c.*,
                COALESCE(r.sourced, 0) AS sourced,
                COALESCE(r.hires, 0) AS hires,
                COALESCE(r.spend, 0) AS spend,
                r.last_logged,
                COALESCE(ch.cnt, 0) AS channel_count
         FROM sourcing_campaigns c
         LEFT JOIN (
             SELECT campaign_id,
                    SUM(candidates_sourced) AS sourced,
                    SUM(hires) AS hires,
                    SUM(spend) AS spend,
                    MAX(recorded_on) AS last_logged
             FROM sourcing_campaign_results
             GROUP BY campaign_id
         ) r ON r.campaign_id = c.id
         LEFT JOIN (
             SELECT campaign_id, COUNT(*) AS cnt
             FROM sourcing_campaign_channels
             GROUP BY campaign_id
         ) ch ON ch.campaign_id = c.id
         WHERE c.recruiter_id = ?
         ORDER BY FIELD(c.status, 'active', 'paused', 'planned', 'completed', 'cancelled'), c.start_date DESC, c.id DESC
         LIMIT 500"
    );
    $stmt->bind_param('i', $recruiterId);
    $stmt->execute();
    $res = $stmt->get_result();
    $all = [];
    while ($r = $res->fetch_assoc()) $all[] = $r;
    $stmt->close();

    foreach ($all as $i => $c) {
        $all[$i]['_flags'] = sc_flags(
            $c, (int)$c['sourced'], (float)$c['spend'],
            $c['last_logged'] !== null ? (string)$c['last_logged'] : null, $today
        );

        $stats['total']++;
        $st = (string)$c['status'];
        if ($st === 'active')  $stats['active']++;
        if ($st === 'planned') $stats['planned']++;
        if ($st !== 'cancelled') {
            $stats['sourced'] += (int)$c['sourced'];
            $stats['spend']   += (float)$c['spend'];
            $stats['hires']   += (int)$c['hires'];
        }
        if ($all[$i]['_flags']) $stats['attention']++;
    }

    foreach ($all as $c) {
        $st = (string)$c['status'];
        if ($tab === 'closed' && !in_array($st, ['completed', 'cancelled'], true)) continue;
        if (in_array($tab, ['planned', 'active', 'paused'], true) && $st !== $tab) continue;

        if ($q !== '') {
            $hay = strtolower(
                (string)$c['name'] . ' ' . (string)($c['objective'] ?? '') . ' '
                . ($c['opportunity_id'] !== null ? ($oppTitles[(int)$c['opportunity_id']] ?? '') : '')
            );
            if (!str_contains($hay, strtolower($q))) continue;
        }
        $campaigns[] = $c;
    }
}

/* ---------------- Insights mode ---------------- */

$ins = [
    'channels'  => [],
    'campaigns' => [],
    'vacancies' => [],
    'totals'    => ['applicants' => 0, 'suitable' => 0, 'interviewed' => 0, 'offered' => 0, 'hired' => 0,
                    'spend' => 0.0, 'sourced' => 0, 'unattributed' => 0],
];

if ($schemaReady && !$campaign && $view === 'insights') {

    $sumKeys = ['applicants', 'suitable', 'interviewed', 'offered', 'hired'];
    $blank   = ['applicants' => 0, 'suitable' => 0, 'interviewed' => 0, 'offered' => 0, 'hired' => 0,
                'spend' => 0.0, 'sourced' => 0];

    /* ---- Campaigns ---- */
    $camps = [];
    $stmt  = sc_prepare(
        $conn,
        'SELECT id, name, status, opportunity_id FROM sourcing_campaigns WHERE recruiter_id = ? ORDER BY id DESC LIMIT 500'
    );
    $stmt->bind_param('i', $recruiterId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $camps[(int)$r['id']] = $r + $blank;
    }
    $stmt->close();

    if ($camps) {

        /* ---- Channel id -> channel key, and which campaigns use each channel ---- */
        $chanKey   = [];
        $chanRows  = [];
        $stmt = sc_prepare(
            $conn,
            'SELECT ch.id, ch.campaign_id, ch.channel
             FROM sourcing_campaign_channels ch
             INNER JOIN sourcing_campaigns c ON c.id = ch.campaign_id
             WHERE c.recruiter_id = ?'
        );
        $stmt->bind_param('i', $recruiterId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $key = (string)$r['channel'];
            $chanKey[(int)$r['id']] = $key;
            if (!isset($chanRows[$key])) $chanRows[$key] = $blank + ['campaign_ids' => []];
            $chanRows[$key]['campaign_ids'][(int)$r['campaign_id']] = true;
        }
        $stmt->close();

        /* ---- Spend and candidates sourced (as logged) ---- */
        $stmt = sc_prepare(
            $conn,
            'SELECT r.campaign_id, r.channel_id,
                    COALESCE(SUM(r.spend), 0) AS spend,
                    COALESCE(SUM(r.candidates_sourced), 0) AS sourced
             FROM sourcing_campaign_results r
             INNER JOIN sourcing_campaigns c ON c.id = r.campaign_id
             WHERE c.recruiter_id = ?
             GROUP BY r.campaign_id, r.channel_id'
        );
        $stmt->bind_param('i', $recruiterId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $cid = (int)$r['campaign_id'];
            $key = $chanKey[(int)$r['channel_id']] ?? null;
            if (isset($camps[$cid])) {
                $camps[$cid]['spend']   += (float)$r['spend'];
                $camps[$cid]['sourced'] += (int)$r['sourced'];
            }
            if ($key !== null) {
                $chanRows[$key]['spend']   += (float)$r['spend'];
                $chanRows[$key]['sourced'] += (int)$r['sourced'];
            }
        }
        $stmt->close();

        /* ---- Attributed applications and how they progressed ---- */
        $stmt = sc_prepare(
            $conn,
            'SELECT sa.campaign_id, sa.channel_id, ' . sc_attr_sums() . '
             FROM sourcing_campaign_applications sa
             INNER JOIN applications ap ON ap.id = sa.application_id
             INNER JOIN sourcing_campaigns c ON c.id = sa.campaign_id
             WHERE c.recruiter_id = ?
             GROUP BY sa.campaign_id, sa.channel_id'
        );
        $stmt->bind_param('i', $recruiterId);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $cid = (int)$r['campaign_id'];
            $key = $chanKey[(int)$r['channel_id']] ?? null;
            foreach ($sumKeys as $k) {
                if (isset($camps[$cid])) $camps[$cid][$k] += (int)$r[$k];
                if ($key !== null)       $chanRows[$key][$k] += (int)$r[$k];
            }
        }
        $stmt->close();

        /* ---- Vacancies behind these campaigns ---- */
        $vacRows = [];
        foreach ($camps as $c) {
            if ($c['opportunity_id'] === null) continue;
            $oid = (int)$c['opportunity_id'];
            if (!isset($vacRows[$oid])) {
                $vacRows[$oid] = [
                    'id' => $oid, 'title' => 'Vacancy #' . $oid, 'status' => '', 'positions' => null,
                    'total' => 0, 'filled' => 0, 'attributed_all' => 0,
                    'campaigns' => 0, 'applicants' => 0, 'hired' => 0, 'spend' => 0.0,
                ];
            }
            $vacRows[$oid]['campaigns']  += 1;
            $vacRows[$oid]['applicants'] += $c['applicants'];
            $vacRows[$oid]['hired']      += $c['hired'];
            $vacRows[$oid]['spend']      += $c['spend'];
        }

        if ($vacRows && $hasOpp) {
            $idList = implode(',', array_map('intval', array_keys($vacRows)));

            $res = $conn->query("SELECT * FROM opportunities WHERE id IN ($idList)");
            if ($res) {
                while ($r = $res->fetch_assoc()) {
                    $oid = (int)$r['id'];
                    if (!isset($vacRows[$oid])) continue;
                    if ((string)($r['title'] ?? '') !== '') $vacRows[$oid]['title'] = (string)$r['title'];
                    $vacRows[$oid]['status']    = (string)($r['status'] ?? '');
                    $vacRows[$oid]['positions'] = (int)($r['available_positions'] ?? 0) > 0 ? (int)$r['available_positions'] : null;
                }
                $res->free();
            }

            $hiredList = sc_in_list(SC_HIRED);
            $res = $conn->query(
                "SELECT opportunity_id, COUNT(*) AS total,
                        COALESCE(SUM(status IN ($hiredList)), 0) AS filled
                 FROM applications
                 WHERE opportunity_id IN ($idList) AND status <> 'draft'
                 GROUP BY opportunity_id"
            );
            if ($res) {
                while ($r = $res->fetch_assoc()) {
                    $oid = (int)$r['opportunity_id'];
                    if (!isset($vacRows[$oid])) continue;
                    $vacRows[$oid]['total']  = (int)$r['total'];
                    $vacRows[$oid]['filled'] = (int)$r['filled'];
                }
                $res->free();
            }

            // Applications with a recorded source (from any campaign), to show how much origin data is missing.
            $res = $conn->query(
                "SELECT ap.opportunity_id, COUNT(*) AS c
                 FROM sourcing_campaign_applications sa
                 INNER JOIN applications ap ON ap.id = sa.application_id
                 WHERE ap.opportunity_id IN ($idList) AND ap.status <> 'draft'
                 GROUP BY ap.opportunity_id"
            );
            if ($res) {
                while ($r = $res->fetch_assoc()) {
                    $oid = (int)$r['opportunity_id'];
                    if (isset($vacRows[$oid])) $vacRows[$oid]['attributed_all'] = (int)$r['c'];
                }
                $res->free();
            }
        }

        /* ---- Totals ---- */
        foreach ($camps as $c) {
            foreach ($sumKeys as $k) $ins['totals'][$k] += $c[$k];
            $ins['totals']['spend']   += $c['spend'];
            $ins['totals']['sourced'] += $c['sourced'];
        }
        foreach ($vacRows as $v) {
            $ins['totals']['unattributed'] += max(0, $v['total'] - $v['attributed_all']);
        }

        /* ---- Sort ---- */
        foreach ($chanRows as $key => $row) {
            $chanRows[$key]['campaigns'] = count($row['campaign_ids']);
        }
        uasort($chanRows, static function ($a, $b) {
            return [$b['suitable'], $b['applicants'], $b['hired']] <=> [$a['suitable'], $a['applicants'], $a['hired']];
        });
        $campList = array_values($camps);
        usort($campList, static function ($a, $b) {
            return [$b['suitable'], $b['hired'], $b['applicants'], (int)$b['id']] <=> [$a['suitable'], $a['hired'], $a['applicants'], (int)$a['id']];
        });
        usort($vacRows, static function ($a, $b) {
            return [$b['hired'], $b['applicants'], (int)$b['id']] <=> [$a['hired'], $a['applicants'], (int)$a['id']];
        });

        $ins['channels']  = $chanRows;
        $ins['campaigns'] = $campList;
        $ins['vacancies'] = $vacRows;
    }
}

/* ---------------- Detail mode ---------------- */

$channels   = [];
$totals     = ['reach' => 0, 'responses' => 0, 'sourced' => 0, 'shortlisted' => 0, 'interviews' => 0, 'hires' => 0, 'spend' => 0.0];
$recent     = [];
$trend      = [];
$lastLogged = null;
$flags      = [];
$allocated  = 0.0;
$bestChannel = null;

$oppId       = 0;
$vacancy     = null;
$vacStats    = ['total' => 0, 'filled' => 0, 'attributed' => 0, 'attributed_hired' => 0, 'spend' => 0.0];
$attrStats   = [];
$attrTotals  = ['applicants' => 0, 'suitable' => 0, 'interviewed' => 0, 'offered' => 0, 'hired' => 0];
$attributed  = [];
$attributable = [];

if ($schemaReady && $campaign) {

    $stmt = sc_prepare(
        $conn,
        "SELECT ch.*,
                COALESCE(SUM(r.reach), 0) AS reach,
                COALESCE(SUM(r.responses), 0) AS responses,
                COALESCE(SUM(r.candidates_sourced), 0) AS sourced,
                COALESCE(SUM(r.shortlisted), 0) AS shortlisted,
                COALESCE(SUM(r.interviews), 0) AS interviews,
                COALESCE(SUM(r.hires), 0) AS hires,
                COALESCE(SUM(r.spend), 0) AS spend,
                COUNT(r.id) AS entries
         FROM sourcing_campaign_channels ch
         LEFT JOIN sourcing_campaign_results r ON r.channel_id = ch.id
         WHERE ch.campaign_id = ?
         GROUP BY ch.id
         ORDER BY ch.id ASC"
    );
    $stmt->bind_param('i', $detailId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) $channels[] = $r;
    $stmt->close();

    $bestCost = null;
    foreach ($channels as $ch) {
        $totals['reach']       += (int)$ch['reach'];
        $totals['responses']   += (int)$ch['responses'];
        $totals['sourced']     += (int)$ch['sourced'];
        $totals['shortlisted'] += (int)$ch['shortlisted'];
        $totals['interviews']  += (int)$ch['interviews'];
        $totals['hires']       += (int)$ch['hires'];
        $totals['spend']       += (float)$ch['spend'];
        $allocated             += (float)($ch['budget'] ?? 0);

        if ((int)$ch['sourced'] > 0 && (float)$ch['spend'] > 0) {
            $cost = (float)$ch['spend'] / (int)$ch['sourced'];
            if ($bestCost === null || $cost < $bestCost) {
                $bestCost    = $cost;
                $bestChannel = (int)$ch['id'];
            }
        }
    }

    $lastVal    = sc_scalar($conn, 'SELECT MAX(recorded_on) FROM sourcing_campaign_results WHERE campaign_id = ?', 'i', [$detailId]);
    $lastLogged = $lastVal !== null ? (string)$lastVal : null;

    $flags = sc_flags($campaign, $totals['sourced'], $totals['spend'], $lastLogged, $today);

    $stmt = sc_prepare(
        $conn,
        "SELECT r.*, ch.channel
         FROM sourcing_campaign_results r
         INNER JOIN sourcing_campaign_channels ch ON ch.id = r.channel_id
         WHERE r.campaign_id = ?
         ORDER BY r.recorded_on DESC, r.id DESC
         LIMIT 50"
    );
    $stmt->bind_param('i', $detailId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) $recent[] = $r;
    $stmt->close();

    $stmt = sc_prepare(
        $conn,
        "SELECT recorded_on, SUM(candidates_sourced) AS sourced
         FROM sourcing_campaign_results
         WHERE campaign_id = ?
         GROUP BY recorded_on
         ORDER BY recorded_on DESC
         LIMIT 14"
    );
    $stmt->bind_param('i', $detailId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) $trend[] = $r;
    $stmt->close();
    $trend = array_reverse($trend);

    /* ---- Candidate origin: applications attributed to this campaign ---- */
    $oppId = $campaign['opportunity_id'] !== null ? (int)$campaign['opportunity_id'] : 0;

    $stmt = sc_prepare(
        $conn,
        'SELECT sa.channel_id, ' . sc_attr_sums() . '
         FROM sourcing_campaign_applications sa
         INNER JOIN applications ap ON ap.id = sa.application_id
         WHERE sa.campaign_id = ?
         GROUP BY sa.channel_id'
    );
    $stmt->bind_param('i', $detailId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $attrStats[(int)$r['channel_id']] = $r;
        foreach (array_keys($attrTotals) as $k) $attrTotals[$k] += (int)$r[$k];
    }
    $stmt->close();

    $stmt = sc_prepare(
        $conn,
        'SELECT sa.id, sa.channel_id, sa.note, sa.candidate_id,
                ap.id AS application_id, ap.application_reference, ap.status,
                COALESCE(ap.submitted_at, ap.created_at) AS applied_at,
                u.first_name, u.last_name, ch.channel
         FROM sourcing_campaign_applications sa
         INNER JOIN applications ap ON ap.id = sa.application_id
         INNER JOIN sourcing_campaign_channels ch ON ch.id = sa.channel_id
         LEFT JOIN users u ON u.id = sa.candidate_id
         WHERE sa.campaign_id = ?
         ORDER BY sa.id DESC
         LIMIT 200'
    );
    $stmt->bind_param('i', $detailId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) $attributed[] = $r;
    $stmt->close();

    /* ---- Vacancy fulfilment ---- */
    if ($oppId > 0 && $hasOpp) {

        $stmt = sc_prepare($conn, 'SELECT * FROM opportunities WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $oppId);
        $stmt->execute();
        $vacancy = $stmt->get_result()->fetch_assoc() ?: null;
        $stmt->close();

        if ($vacancy) {
            $hiredList = sc_in_list(SC_HIRED);

            $stmt = sc_prepare(
                $conn,
                "SELECT COUNT(*) AS total, COALESCE(SUM(status IN ($hiredList)), 0) AS filled
                 FROM applications
                 WHERE opportunity_id = ? AND status <> 'draft'"
            );
            $stmt->bind_param('i', $oppId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                $vacStats['total']  = (int)$row['total'];
                $vacStats['filled'] = (int)$row['filled'];
            }

            // Everything your campaigns have attributed to this vacancy.
            $stmt = sc_prepare(
                $conn,
                "SELECT COUNT(*) AS applicants, COALESCE(SUM(ap.status IN ($hiredList)), 0) AS hired
                 FROM sourcing_campaign_applications sa
                 INNER JOIN applications ap ON ap.id = sa.application_id
                 INNER JOIN sourcing_campaigns c ON c.id = sa.campaign_id
                 WHERE c.recruiter_id = ? AND ap.opportunity_id = ?"
            );
            $stmt->bind_param('ii', $recruiterId, $oppId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($row) {
                $vacStats['attributed']        = (int)$row['applicants'];
                $vacStats['attributed_hired']  = (int)$row['hired'];
            }

            $vacStats['spend'] = (float)sc_scalar(
                $conn,
                'SELECT COALESCE(SUM(r.spend), 0)
                 FROM sourcing_campaign_results r
                 INNER JOIN sourcing_campaigns c ON c.id = r.campaign_id
                 WHERE c.recruiter_id = ? AND c.opportunity_id = ?',
                'ii', [$recruiterId, $oppId]
            );

            // Applications for this vacancy that can still be given a source.
            if (in_array((string)$campaign['status'], SC_LOGGABLE, true)) {
                $stmt = sc_prepare(
                    $conn,
                    "SELECT a.id, a.application_reference, a.status,
                            COALESCE(a.submitted_at, a.created_at) AS applied_at,
                            u.first_name, u.last_name
                     FROM applications a
                     LEFT JOIN users u ON u.id = a.candidate_id
                     WHERE a.opportunity_id = ?
                       AND a.status <> 'draft'
                       AND NOT EXISTS (
                            SELECT 1 FROM sourcing_campaign_applications x WHERE x.application_id = a.id
                       )
                     ORDER BY COALESCE(a.submitted_at, a.created_at) DESC, a.id DESC
                     LIMIT 300"
                );
                $stmt->bind_param('i', $oppId);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($r = $res->fetch_assoc()) $attributable[] = $r;
                $stmt->close();
            }
        }
    }
}

$csrf = rc_csrf();

require __DIR__ . '/_layout_start.php';
?>

<style>
.sc-toolbar{display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;margin-bottom:16px}
.sc-tabs{display:flex;flex-wrap:wrap;gap:6px}
.sc-tab{padding:8px 13px;border-radius:999px;text-decoration:none;font-size:13px;font-weight:600;color:inherit;background:rgba(127,127,127,.10)}
.sc-tab.is-active{background:#2454d8;color:#fff}
.sc-search{display:flex;gap:8px}
.sc-search input{min-width:220px}

.sc-field{display:flex;flex-direction:column;gap:6px;margin-bottom:14px}
.sc-field label{font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;opacity:.75}
.sc-field label small{text-transform:none;letter-spacing:0;font-weight:400;opacity:.8}
.sc-input,.sc-select,.sc-textarea{width:100%;box-sizing:border-box;padding:10px 12px;border-radius:10px;border:1px solid rgba(127,127,127,.35);background:transparent;color:inherit;font:inherit}
.sc-textarea{min-height:80px;resize:vertical}
.sc-input:focus,.sc-select:focus,.sc-textarea:focus{outline:2px solid #2454d8;outline-offset:1px}
.sc-hint{font-size:12px;opacity:.65}
.sc-row2{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.sc-row3{display:grid;grid-template-columns:1fr 1fr 1fr;gap:14px}
@media(max-width:600px){.sc-row2,.sc-row3{grid-template-columns:1fr}}

.sc-cell small{display:block;opacity:.65;margin-top:3px}
.sc-actions{display:flex;flex-wrap:wrap;gap:6px;align-items:center}
.sc-actions .rc-btn{white-space:nowrap}
.sc-inline{display:inline}
.sc-warn{color:#d97706;font-weight:700}
.sc-danger{color:#dc2626;font-weight:700}
.sc-flag{display:block;margin-top:4px;font-size:12px}
.sc-flag.is-warn{color:#d97706;font-weight:700}
.sc-flag.is-danger{color:#dc2626;font-weight:700}

.sc-pill{display:inline-block;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:700;background:rgba(127,127,127,.12)}
.sc-pill.is-good{background:rgba(20,184,123,.16);color:#0b6b48}
.sc-pill.is-bad{background:rgba(210,75,75,.16);color:#a02727}
.sc-pill.is-warn{background:rgba(230,162,24,.18);color:#8a5a00}
.sc-pill.is-info{background:rgba(36,84,216,.14);color:#2454d8}
[data-theme="dark"] .sc-pill.is-good{color:#6ee7b7}
[data-theme="dark"] .sc-pill.is-bad{color:#fca5a5}
[data-theme="dark"] .sc-pill.is-warn{color:#fcd34d}
[data-theme="dark"] .sc-pill.is-info{color:#93b4ff}

.sc-meter{height:8px;border-radius:999px;background:rgba(127,127,127,.18);overflow:hidden;margin-top:6px;min-width:120px}
.sc-meter span{display:block;height:100%;border-radius:999px;background:#2454d8}
.sc-meter.is-good span{background:#12a06c}
.sc-meter.is-over span{background:#d24b4b}

.sc-alert{padding:14px 18px;border-radius:14px;margin-bottom:18px;border:1px solid rgba(230,162,24,.4);background:rgba(230,162,24,.10)}
.sc-alert strong{display:block;margin-bottom:6px}
.sc-alert ul{margin:0;padding-left:18px}
.sc-alert li.is-danger{color:#dc2626;font-weight:600}

.sc-trend{display:flex;align-items:flex-end;gap:8px;height:150px;padding:8px 0 0}
.sc-trend__col{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:flex-end;height:100%;min-width:0}
.sc-trend__bar{width:100%;max-width:34px;border-radius:6px 6px 0 0;background:#2454d8;min-height:3px}
.sc-trend__val{font-size:11px;font-variant-numeric:tabular-nums;margin-bottom:3px}
.sc-trend__day{font-size:10px;opacity:.65;margin-top:5px;white-space:nowrap}

.sc-modal{position:fixed;inset:0;z-index:10000;display:none;align-items:center;justify-content:center;padding:24px}
.sc-modal.is-open{display:flex}
.sc-modal__backdrop{position:absolute;inset:0;background:rgba(15,23,42,.70);backdrop-filter:blur(5px)}
.sc-modal__dialog{position:relative;z-index:1;width:min(620px,100%);max-height:90vh;display:flex;flex-direction:column;overflow:hidden;border-radius:22px;background:#fff;color:#172b4d;box-shadow:0 25px 80px rgba(0,0,0,.28)}
.sc-modal__header{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;padding:22px 24px 16px;border-bottom:1px solid rgba(127,127,127,.16)}
.sc-modal__header h3{margin:4px 0 2px}
.sc-modal__header p{margin:0;opacity:.7}
.sc-modal__close{width:40px;height:40px;flex:0 0 40px;display:grid;place-items:center;border:0;border-radius:50%;cursor:pointer;background:rgba(15,23,42,.07);color:inherit}
.sc-modal__body{padding:18px 24px;overflow-y:auto}
.sc-modal__footer{display:flex;justify-content:flex-end;gap:10px;padding:14px 24px;border-top:1px solid rgba(127,127,127,.16)}
body.sc-modal-open{overflow:hidden}
html[data-theme="dark"] .sc-modal__dialog,body.dark-mode .sc-modal__dialog{background:#111827;color:#f8fafc}
html[data-theme="dark"] .sc-modal__close,body.dark-mode .sc-modal__close{background:rgba(255,255,255,.08);color:#f8fafc}
html[data-theme="dark"] .sc-select option,body.dark-mode .sc-select option{background:#111827;color:#f8fafc}
@media(max-width:768px){.sc-modal{padding:12px}.sc-modal__dialog{border-radius:16px}}

.sc-check{display:flex;gap:10px;align-items:flex-start;padding:9px 10px;border-radius:10px;cursor:pointer}
.sc-check:hover{background:rgba(127,127,127,.10)}
.sc-check input{margin-top:3px}
.sc-check small{display:block;opacity:.65;margin-top:2px}
.sc-checklist{max-height:280px;overflow-y:auto;border:1px solid rgba(127,127,127,.28);border-radius:12px;padding:4px}
.sc-share{display:flex;align-items:center;gap:8px;min-width:130px}
.sc-share .sc-meter{flex:1;margin-top:0;min-width:60px}
.sc-share span.sc-share__n{font-size:12px;font-variant-numeric:tabular-nums;white-space:nowrap}
.sc-note{margin-top:14px;font-size:12px;opacity:.7;line-height:1.5}
</style>

<?php if (!$schemaReady): ?>

<section class="rc-hero">
    <div>
        <span class="rc-eyebrow"><i class="fas fa-bullhorn"></i> Sourcing campaigns</span>
        <h2>Candidate Sourcing Campaigns</h2>
    </div>
</section>

<div class="rc-card"><div class="rc-card__body">
    <div class="rc-empty">
        <i class="fas fa-database"></i>
        <strong>Campaign tables could not be created</strong>
        <span>
            The sourcing campaign tables could not be created automatically. Please check database permissions, then reload this page.
            <?= $schemaError ? '(' . e($schemaError) . ')' : '' ?>
        </span>
    </div>
</div></div>

<?php elseif (!$campaign && $view === 'insights'): ?>

<!-- ================================================================
     INSIGHTS MODE
================================================================ -->

<?php
$insT        = $ins['totals'];
$insCostSuit = sc_cost((float)$insT['spend'], (int)$insT['suitable']);
$insCostHire = sc_cost((float)$insT['spend'], (int)$insT['hired']);
$insKnown    = (int)$insT['applicants'];
$insUnknown  = (int)$insT['unattributed'];

$topChannel = null;
$topSuit    = 0;
foreach ($ins['channels'] as $key => $row) {
    if ($row['suitable'] > $topSuit) { $topSuit = $row['suitable']; $topChannel = (string)$key; }
}
?>

<section class="rc-hero">
    <div>
        <span class="rc-eyebrow"><i class="fas fa-chart-pie"></i> Source insights</span>
        <h2>Where candidates come from</h2>
        <p>
            See which channels and campaigns bring in suitable applicants, and how much sourcing
            contributes to filling your vacancies.
        </p>
        <div class="rc-hero__actions">
            <a class="rc-btn rc-btn--glass" href="<?= e($self) ?>"><i class="fas fa-arrow-left"></i> All campaigns</a>
            <a class="rc-btn rc-btn--glass" href="<?= url('recruiter/follow_up.php') ?>"><i class="fas fa-route"></i> Follow-Up Pipeline</a>
        </div>
    </div>
</section>

<section class="rc-stats">
    <article><i class="fas fa-file-lines"></i><strong><?= number_format($insKnown) ?></strong><span>Applications with a recorded source</span></article>
    <article><i class="fas fa-thumbs-up"></i><strong><?= number_format($insT['suitable']) ?></strong><span>Suitable applicants (<?= e(sc_rate($insT['suitable'], $insT['applicants'])) ?>)</span></article>
    <article><i class="fas fa-calendar-check"></i><strong><?= number_format($insT['interviewed']) ?></strong><span>Reached interview</span></article>
    <article><i class="fas fa-user-check"></i><strong><?= number_format($insT['hired']) ?></strong><span>Hired through sourcing</span></article>
    <article><i class="fas fa-circle-question"></i><strong><?= number_format($insUnknown) ?></strong><span>Applications with no recorded source</span></article>
    <article><i class="fas fa-coins"></i><strong><?= e(sc_money((float)$insT['spend'])) ?></strong><span>Total sourcing spend</span></article>
    <article><i class="fas fa-scale-balanced"></i><strong><?= e(sc_cost_label($insCostSuit)) ?></strong><span>Cost per suitable applicant</span></article>
    <article><i class="fas fa-handshake"></i><strong><?= e(sc_cost_label($insCostHire)) ?></strong><span>Cost per hire</span></article>
</section>

<?php if (!$ins['campaigns']): ?>

    <div class="rc-card"><div class="rc-card__body">
        <div class="rc-empty">
            <i class="fas fa-chart-pie"></i>
            <strong>No campaigns to analyse yet</strong>
            <span>Plan a campaign, link it to a vacancy and attribute applications to its channels to see where candidates originate.</span>
        </div>
    </div></div>

<?php else: ?>

<section class="rc-card rc-space" id="by-channel">
    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">Origin</span>
            <h3>Applicants by source channel</h3>
            <p>Across all your campaigns. Applications only count once they have been attributed to a channel.</p>
        </div>
    </div>
    <div class="rc-card__body">
        <?php if ($insKnown === 0): ?>
            <div class="rc-empty">
                <i class="fas fa-diagram-project"></i>
                <strong>No applications attributed yet</strong>
                <span>Open a launched campaign that is linked to a vacancy and attribute applications to a channel.</span>
            </div>
        <?php else: ?>
            <div class="rc-table-wrap">
                <table class="rc-table">
                    <thead>
                        <tr>
                            <th>Channel</th>
                            <th>Campaigns</th>
                            <th>Sourced (logged)</th>
                            <th>Applications</th>
                            <th>Suitable</th>
                            <th>Interviewed</th>
                            <th>Offered</th>
                            <th>Hired</th>
                            <th>Spend</th>
                            <th>Cost / suitable</th>
                            <th>Cost / hire</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($ins['channels'] as $key => $row):
                        $share = (int)round(($row['applicants'] / max(1, $insKnown)) * 100);
                    ?>
                        <tr>
                            <td class="sc-cell">
                                <strong><?= e(SC_CHANNELS[(string)$key] ?? rc_label((string)$key)) ?></strong>
                                <?php if ($topChannel === (string)$key): ?><small><span class="sc-pill is-good">Most suitable applicants</span></small><?php endif; ?>
                            </td>
                            <td class="sc-cell"><?= number_format($row['campaigns']) ?></td>
                            <td class="sc-cell"><?= number_format($row['sourced']) ?></td>
                            <td class="sc-cell">
                                <div class="sc-share">
                                    <span class="sc-share__n"><?= number_format($row['applicants']) ?></span>
                                    <div class="sc-meter"><span style="width:<?= $share ?>%"></span></div>
                                </div>
                                <small><?= $share ?>% of attributed</small>
                            </td>
                            <td class="sc-cell">
                                <strong><?= number_format($row['suitable']) ?></strong>
                                <small><?= e(sc_rate($row['suitable'], $row['applicants'])) ?> of applications</small>
                            </td>
                            <td class="sc-cell"><?= number_format($row['interviewed']) ?></td>
                            <td class="sc-cell"><?= number_format($row['offered']) ?></td>
                            <td class="sc-cell"><?= number_format($row['hired']) ?></td>
                            <td class="sc-cell"><?= e(sc_money((float)$row['spend'])) ?></td>
                            <td class="sc-cell"><?= e(sc_cost_label(sc_cost((float)$row['spend'], (int)$row['suitable']))) ?></td>
                            <td class="sc-cell"><?= e(sc_cost_label(sc_cost((float)$row['spend'], (int)$row['hired']))) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="rc-card rc-space" id="by-campaign">
    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">Quality</span>
            <h3>Campaign effectiveness</h3>
            <p>Which campaigns generate suitable applicants, ranked by the number of suitable applicants.</p>
        </div>
    </div>
    <div class="rc-card__body">
        <div class="rc-table-wrap">
            <table class="rc-table">
                <thead>
                    <tr>
                        <th>Campaign</th>
                        <th>Applications</th>
                        <th>Suitable</th>
                        <th>Interviewed</th>
                        <th>Offered</th>
                        <th>Hired</th>
                        <th>Spend</th>
                        <th>Cost / suitable</th>
                        <th>Cost / hire</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($ins['campaigns'] as $c):
                    $cSt    = (string)$c['status'];
                    $cPillI = $cSt === 'active' ? 'is-good' : ($cSt === 'cancelled' ? 'is-bad' : ($cSt === 'paused' ? 'is-warn' : ($cSt === 'planned' ? 'is-info' : '')));
                    $vTitle = null;
                    if ($c['opportunity_id'] !== null) {
                        foreach ($ins['vacancies'] as $vv) {
                            if ((int)$vv['id'] === (int)$c['opportunity_id']) { $vTitle = (string)$vv['title']; break; }
                        }
                    }
                ?>
                    <tr>
                        <td class="sc-cell">
                            <strong><?= e((string)$c['name']) ?></strong>
                            <small><span class="sc-pill <?= $cPillI ?>"><?= e(SC_STATUS_LABELS[$cSt] ?? rc_label($cSt)) ?></span></small>
                            <small><?= $vTitle !== null ? 'Vacancy: ' . e($vTitle) : 'Not linked to a vacancy' ?></small>
                        </td>
                        <td class="sc-cell"><?= number_format($c['applicants']) ?></td>
                        <td class="sc-cell">
                            <strong><?= number_format($c['suitable']) ?></strong>
                            <small><?= e(sc_rate($c['suitable'], $c['applicants'])) ?> of applications</small>
                        </td>
                        <td class="sc-cell"><?= number_format($c['interviewed']) ?></td>
                        <td class="sc-cell"><?= number_format($c['offered']) ?></td>
                        <td class="sc-cell"><?= number_format($c['hired']) ?></td>
                        <td class="sc-cell"><?= e(sc_money((float)$c['spend'])) ?></td>
                        <td class="sc-cell"><?= e(sc_cost_label(sc_cost((float)$c['spend'], (int)$c['suitable']))) ?></td>
                        <td class="sc-cell"><?= e(sc_cost_label(sc_cost((float)$c['spend'], (int)$c['hired']))) ?></td>
                        <td>
                            <a class="rc-btn rc-btn--secondary rc-btn--small" href="<?= e($self . '?id=' . (int)$c['id']) ?>">
                                <i class="fas fa-chart-simple"></i> Open
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>

<section class="rc-card rc-space" id="by-vacancy">
    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">Fulfilment</span>
            <h3>Contribution to vacancy fulfilment</h3>
            <p>How far each vacancy is filled and how much of that came through your sourcing campaigns.</p>
        </div>
    </div>
    <div class="rc-card__body">

        <?php if (!$ins['vacancies']): ?>

            <div class="rc-empty">
                <i class="fas fa-briefcase"></i>
                <strong>No campaigns are linked to a vacancy</strong>
                <span>Link a campaign to a vacancy (Edit plan) to measure its contribution to filling positions.</span>
            </div>

        <?php else: ?>

            <div class="rc-table-wrap">
                <table class="rc-table">
                    <thead>
                        <tr>
                            <th>Vacancy</th>
                            <th>Positions filled</th>
                            <th>Applications</th>
                            <th>Source recorded</th>
                            <th>Hired via your campaigns</th>
                            <th>Campaigns</th>
                            <th>Spend</th>
                            <th>Cost / sourced hire</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($ins['vacancies'] as $v):
                        $pos      = $v['positions'];
                        $fillPct  = ($pos !== null && $pos > 0) ? min(100, (int)round(($v['filled'] / $pos) * 100)) : 0;
                        $srcKnown = min((int)$v['attributed_all'], (int)$v['total']);
                    ?>
                        <tr>
                            <td class="sc-cell">
                                <strong><?= e((string)$v['title']) ?></strong>
                                <?php if ((string)$v['status'] !== ''): ?><small><?= e(rc_label((string)$v['status'])) ?></small><?php endif; ?>
                            </td>
                            <td class="sc-cell">
                                <strong><?= number_format($v['filled']) ?></strong>
                                <?php if ($pos !== null): ?>
                                    of <?= number_format($pos) ?>
                                    <div class="sc-meter<?= $v['filled'] >= $pos ? ' is-good' : '' ?>"><span style="width:<?= $fillPct ?>%"></span></div>
                                    <small><?= $v['filled'] >= $pos ? 'All positions filled' : number_format($pos - $v['filled']) . ' still open' ?></small>
                                <?php else: ?>
                                    <small>Number of positions not set</small>
                                <?php endif; ?>
                            </td>
                            <td class="sc-cell"><?= number_format($v['total']) ?></td>
                            <td class="sc-cell">
                                <?= number_format($srcKnown) ?> of <?= number_format($v['total']) ?>
                                <small><?= e(sc_rate($srcKnown, $v['total'])) ?> have a recorded source</small>
                            </td>
                            <td class="sc-cell">
                                <strong><?= number_format($v['hired']) ?></strong>
                                <small><?= $v['filled'] > 0 ? e(sc_rate($v['hired'], $v['filled'])) . ' of filled positions' : 'No positions filled yet' ?></small>
                            </td>
                            <td class="sc-cell"><?= number_format($v['campaigns']) ?></td>
                            <td class="sc-cell"><?= e(sc_money((float)$v['spend'])) ?></td>
                            <td class="sc-cell"><?= e(sc_cost_label(sc_cost((float)$v['spend'], (int)$v['hired']))) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php endif; ?>

        <p class="sc-note">
            <strong>How this is measured.</strong> An application counts as <em>suitable</em> once it has reached shortlisting or any later stage,
            and a position counts as <em>filled</em> when an offer has been accepted (the same rule as Vacancy Management).
            Figures use each application's current status, so an applicant who was shortlisted and later rejected is not counted as suitable.
            Source data is recorded by recruiters, so applications without a recorded source are not included in channel and campaign figures.
        </p>
    </div>
</section>

<?php endif; ?>

<?php elseif (!$campaign): ?>

<!-- ================================================================
     LIST MODE
================================================================ -->

<section class="rc-hero">
    <div>
        <span class="rc-eyebrow"><i class="fas fa-bullhorn"></i> Sourcing campaigns</span>
        <h2>Candidate Sourcing Campaigns</h2>
        <p>
            Plan sourcing campaigns, manage the channels you use to reach candidates
            and monitor what each channel delivers.
        </p>
        <div class="rc-hero__actions">
            <button type="button" class="rc-btn rc-btn--light" data-sc-open="scCreateModal">
                <i class="fas fa-plus"></i> Plan campaign
            </button>
            <a class="rc-btn rc-btn--glass" href="<?= e($self . '?view=insights') ?>">
                <i class="fas fa-chart-pie"></i> Source insights
            </a>
            <a class="rc-btn rc-btn--glass" href="<?= url('recruiter/search.php') ?>">
                <i class="fas fa-magnifying-glass"></i> Find Candidates
            </a>
            <a class="rc-btn rc-btn--glass" href="<?= url('recruiter/follow_up.php') ?>">
                <i class="fas fa-route"></i> Follow-Up Pipeline
            </a>
        </div>
    </div>
</section>

<section class="rc-stats">
    <article><i class="fas fa-bullhorn"></i><strong><?= number_format($stats['total']) ?></strong><span>Campaigns</span></article>
    <article><i class="fas fa-play"></i><strong><?= number_format($stats['active']) ?></strong><span>Active</span></article>
    <article><i class="fas fa-pen-ruler"></i><strong><?= number_format($stats['planned']) ?></strong><span>Planned</span></article>
    <article><i class="fas fa-user-plus"></i><strong><?= number_format($stats['sourced']) ?></strong><span>Candidates sourced</span></article>
    <article><i class="fas fa-user-check"></i><strong><?= number_format($stats['hires']) ?></strong><span>Hires</span></article>
    <article><i class="fas fa-coins"></i><strong><?= e(sc_money($stats['spend'])) ?></strong><span>Total spend</span></article>
    <article><i class="fas fa-triangle-exclamation"></i><strong><?= number_format($stats['attention']) ?></strong><span>Need attention</span></article>
</section>

<section class="rc-card rc-space" id="campaigns">

    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">Campaigns</span>
            <h3>Your campaigns</h3>
            <p>Open a campaign to manage its channels and log or review results.</p>
        </div>
    </div>

    <div class="rc-card__body">

        <div class="sc-toolbar">
            <nav class="sc-tabs" aria-label="Filter campaigns">
                <?php
                $tabDefs = [
                    'all' => 'All', 'active' => 'Active', 'planned' => 'Planned',
                    'paused' => 'Paused', 'closed' => 'Completed / cancelled',
                ];
                foreach ($tabDefs as $key => $label):
                    $href = $self . '?tab=' . $key . ($q !== '' ? '&q=' . urlencode($q) : '');
                ?>
                    <a class="sc-tab <?= $tab === $key ? 'is-active' : '' ?>" href="<?= e($href) ?>"><?= e($label) ?></a>
                <?php endforeach; ?>
            </nav>

            <form class="sc-search" method="get" action="<?= e($self) ?>">
                <input type="hidden" name="tab" value="<?= e($tab) ?>">
                <input class="sc-input" type="search" name="q" value="<?= e($q) ?>"
                       placeholder="Campaign, objective, vacancy" aria-label="Search campaigns">
                <button class="rc-btn rc-btn--secondary rc-btn--small" type="submit">
                    <i class="fas fa-magnifying-glass"></i> Search
                </button>
            </form>
        </div>

        <?php if (!$campaigns): ?>

            <div class="rc-empty">
                <i class="fas fa-bullhorn"></i>
                <strong>No campaigns found</strong>
                <span>
                    <?= ($tab !== 'all' || $q !== '')
                        ? 'Nothing matches the current filter.'
                        : 'Plan your first campaign using the button above.' ?>
                </span>
            </div>

        <?php else: ?>

            <div class="rc-table-wrap">
                <table class="rc-table">
                    <thead>
                        <tr>
                            <th>Campaign</th>
                            <th>Status</th>
                            <th>Dates</th>
                            <th>Progress</th>
                            <th>Budget</th>
                            <th>Channels</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($campaigns as $c):
                        $cid     = (int)$c['id'];
                        $status  = (string)$c['status'];
                        $pill    = $status === 'active' ? 'is-good'
                                 : ($status === 'cancelled' ? 'is-bad'
                                 : ($status === 'paused' ? 'is-warn'
                                 : ($status === 'planned' ? 'is-info' : '')));
                        $target  = (int)$c['target_candidates'];
                        $sourced = (int)$c['sourced'];
                        $prog    = $target > 0 ? min(100, (int)round(($sourced / $target) * 100)) : 0;
                        $budget  = $c['budget'] !== null ? (float)$c['budget'] : null;
                        $spend   = (float)$c['spend'];
                        $bPct    = ($budget !== null && $budget > 0) ? min(100, (int)round(($spend / $budget) * 100)) : 0;
                        $oppName = $c['opportunity_id'] !== null ? ($oppTitles[(int)$c['opportunity_id']] ?? null) : null;
                    ?>
                        <tr>
                            <td class="sc-cell">
                                <strong><?= e((string)$c['name']) ?></strong>
                                <?php if ($oppName !== null): ?><small>Vacancy: <?= e($oppName) ?></small><?php endif; ?>
                                <?php foreach ($c['_flags'] as $f): ?>
                                    <span class="sc-flag is-<?= e($f[0]) ?>"><i class="fas fa-triangle-exclamation"></i> <?= e($f[1]) ?></span>
                                <?php endforeach; ?>
                            </td>

                            <td class="sc-cell">
                                <span class="sc-pill <?= $pill ?>"><?= e(SC_STATUS_LABELS[$status] ?? rc_label($status)) ?></span>
                            </td>

                            <td class="sc-cell">
                                <?= e(sc_fmt((string)$c['start_date'])) ?>
                                <small><?= $c['end_date'] ? 'to ' . e(sc_fmt((string)$c['end_date'])) : 'No end date' ?></small>
                            </td>

                            <td class="sc-cell">
                                <strong><?= number_format($sourced) ?></strong> of <?= number_format($target) ?> sourced
                                <div class="sc-meter<?= $sourced >= $target ? ' is-good' : '' ?>"><span style="width:<?= $prog ?>%"></span></div>
                                <small><?= number_format((int)$c['hires']) ?> hire<?= (int)$c['hires'] === 1 ? '' : 's' ?></small>
                            </td>

                            <td class="sc-cell">
                                <?= e(sc_money($spend)) ?>
                                <?php if ($budget !== null): ?>
                                    <small>of <?= e(sc_money($budget)) ?></small>
                                    <div class="sc-meter<?= $spend > $budget ? ' is-over' : '' ?>"><span style="width:<?= $bPct ?>%"></span></div>
                                <?php else: ?>
                                    <small>No budget set</small>
                                <?php endif; ?>
                            </td>

                            <td class="sc-cell"><?= number_format((int)$c['channel_count']) ?></td>

                            <td>
                                <a class="rc-btn rc-btn--primary rc-btn--small" href="<?= e($self . '?id=' . $cid) ?>">
                                    <i class="fas fa-chart-simple"></i> Open
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php endif; ?>
    </div>
</section>

<!-- ================================================================
     MODAL: PLAN CAMPAIGN
================================================================ -->

<div class="sc-modal" id="scCreateModal" aria-hidden="true">
    <div class="sc-modal__backdrop" data-sc-close></div>
    <form class="sc-modal__dialog" method="post" action="<?= e($self) ?>"
          role="dialog" aria-modal="true" aria-labelledby="scCreateTitle">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="create">

        <div class="sc-modal__header">
            <div>
                <span class="rc-eyebrow">New campaign</span>
                <h3 id="scCreateTitle">Plan campaign</h3>
                <p>Saved as planned. Add channels next, then launch it when you are ready.</p>
            </div>
            <button type="button" class="sc-modal__close" data-sc-close aria-label="Close"><i class="fas fa-xmark"></i></button>
        </div>

        <div class="sc-modal__body">
            <?php sc_render_campaign_fields('scC', $opps); ?>
        </div>

        <div class="sc-modal__footer">
            <button type="button" class="rc-btn rc-btn--secondary" data-sc-close>Close</button>
            <button type="submit" class="rc-btn rc-btn--primary"><i class="fas fa-floppy-disk"></i> Save campaign</button>
        </div>
    </form>
</div>

<?php else: ?>

<!-- ================================================================
     DETAIL MODE
================================================================ -->

<?php
$cStatus   = (string)$campaign['status'];
$editable  = in_array($cStatus, SC_EDITABLE, true);
$loggable  = in_array($cStatus, SC_LOGGABLE, true);
$cTarget   = (int)$campaign['target_candidates'];
$cBudget   = $campaign['budget'] !== null ? (float)$campaign['budget'] : null;
$cOppName  = $campaign['opportunity_id'] !== null ? ($oppTitles[(int)$campaign['opportunity_id']] ?? null) : null;
$cPill     = $cStatus === 'active' ? 'is-good'
           : ($cStatus === 'cancelled' ? 'is-bad'
           : ($cStatus === 'paused' ? 'is-warn'
           : ($cStatus === 'planned' ? 'is-info' : '')));

$progPct   = $cTarget > 0 ? min(100, (int)round(($totals['sourced'] / $cTarget) * 100)) : 0;
$spendPct  = ($cBudget !== null && $cBudget > 0) ? min(100, (int)round(($totals['spend'] / $cBudget) * 100)) : 0;
$respRate  = sc_pct($totals['responses'], $totals['reach']);
$costPer   = $totals['sourced'] > 0 && $totals['spend'] > 0 ? $totals['spend'] / $totals['sourced'] : null;
$trendMax  = 1;
foreach ($trend as $t) $trendMax = max($trendMax, (int)$t['sourced']);

$usedChannels = [];
foreach ($channels as $ch) $usedChannels[(string)$ch['channel']] = true;
$freeChannels = array_diff_key(SC_CHANNELS, $usedChannels);
?>

<section class="rc-hero">
    <div>
        <span class="rc-eyebrow"><i class="fas fa-bullhorn"></i> Sourcing campaign</span>
        <h2><?= e((string)$campaign['name']) ?></h2>
        <p>
            <span class="sc-pill <?= $cPill ?>"><?= e(SC_STATUS_LABELS[$cStatus] ?? rc_label($cStatus)) ?></span>
            &nbsp;<?= e(sc_fmt((string)$campaign['start_date'])) ?>
            <?= $campaign['end_date'] ? ' to ' . e(sc_fmt((string)$campaign['end_date'])) : ' · no end date' ?>
            <?= $cOppName !== null ? ' · Vacancy: ' . e($cOppName) : '' ?>
        </p>
        <?php if ((string)($campaign['objective'] ?? '') !== ''): ?>
            <p><?= e((string)$campaign['objective']) ?></p>
        <?php endif; ?>

        <div class="rc-hero__actions">
            <a class="rc-btn rc-btn--glass" href="<?= e($self) ?>"><i class="fas fa-arrow-left"></i> All campaigns</a>

            <?php if ($loggable): ?>
                <button type="button" class="rc-btn rc-btn--light" data-sc-open="scLogModal">
                    <i class="fas fa-chart-line"></i> Log results
                </button>
            <?php endif; ?>

            <?php if ($editable): ?>
                <button type="button" class="rc-btn rc-btn--glass"
                        data-sc-open="scEditModal"
                        data-id="<?= (int)$campaign['id'] ?>"
                        data-cname="<?= e((string)$campaign['name']) ?>"
                        data-opp="<?= e((string)($campaign['opportunity_id'] ?? '')) ?>"
                        data-objective="<?= e((string)($campaign['objective'] ?? '')) ?>"
                        data-target="<?= $cTarget ?>"
                        data-budget="<?= $cBudget !== null ? e(number_format($cBudget, 2, '.', '')) : '' ?>"
                        data-start="<?= e((string)$campaign['start_date']) ?>"
                        data-end="<?= e((string)($campaign['end_date'] ?? '')) ?>"
                        data-notes="<?= e((string)($campaign['notes'] ?? '')) ?>">
                    <i class="fas fa-pen"></i> Edit plan
                </button>
            <?php endif; ?>

            <?php foreach (SC_TRANSITIONS[$cStatus] ?? [] as $next):
                $label   = SC_TRANSITION_LABELS[$cStatus][$next] ?? rc_label($next);
                $confirm = $next === 'cancelled'
                    ? 'Cancel this campaign? It cannot be restarted.'
                    : ($next === 'completed' ? 'Mark this campaign as completed? It cannot be restarted.' : '');
            ?>
                <form class="sc-inline" method="post" action="<?= e($self) ?>"
                      <?= $confirm !== '' ? 'onsubmit="return confirm(' . e(json_encode($confirm)) . ');"' : '' ?>>
                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                    <input type="hidden" name="action" value="set_status">
                    <input type="hidden" name="campaign_id" value="<?= (int)$campaign['id'] ?>">
                    <input type="hidden" name="status" value="<?= e($next) ?>">
                    <button type="submit" class="rc-btn rc-btn--glass"><?= e($label) ?></button>
                </form>
            <?php endforeach; ?>

            <?php if (in_array($cStatus, ['planned', 'cancelled'], true)): ?>
                <form class="sc-inline" method="post" action="<?= e($self) ?>"
                      onsubmit="return confirm('Delete this campaign and everything logged against it?');">
                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="campaign_id" value="<?= (int)$campaign['id'] ?>">
                    <button type="submit" class="rc-btn rc-btn--glass"><i class="fas fa-trash"></i> Delete</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php if ($flags): ?>
    <div class="sc-alert" role="status">
        <strong><i class="fas fa-triangle-exclamation"></i> Needs attention</strong>
        <ul>
            <?php foreach ($flags as $f): ?>
                <li class="is-<?= e($f[0]) ?>"><?= e($f[1]) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<section class="rc-stats">
    <article>
        <i class="fas fa-user-plus"></i>
        <strong><?= number_format($totals['sourced']) ?> / <?= number_format($cTarget) ?></strong>
        <span>Sourced vs target (<?= $progPct ?>%)</span>
    </article>
    <article><i class="fas fa-eye"></i><strong><?= number_format($totals['reach']) ?></strong><span>Reach</span></article>
    <article><i class="fas fa-reply"></i><strong><?= number_format($totals['responses']) ?></strong><span>Responses<?= $respRate !== null ? ' (' . $respRate . '%)' : '' ?></span></article>
    <article><i class="fas fa-list-check"></i><strong><?= number_format($totals['shortlisted']) ?></strong><span>Shortlisted</span></article>
    <article><i class="fas fa-calendar-check"></i><strong><?= number_format($totals['interviews']) ?></strong><span>Interviews</span></article>
    <article><i class="fas fa-user-check"></i><strong><?= number_format($totals['hires']) ?></strong><span>Hires</span></article>
    <article>
        <i class="fas fa-coins"></i>
        <strong><?= e(sc_money($totals['spend'])) ?></strong>
        <span><?= $cBudget !== null ? 'of ' . e(sc_money($cBudget)) . ' budget' : 'Spend (no budget set)' ?></span>
    </article>
    <article><i class="fas fa-scale-balanced"></i><strong><?= $costPer !== null ? e(sc_money($costPer)) : '—' ?></strong><span>Cost per candidate</span></article>
</section>

<!-- ================================================================
     CHANNELS (manage + compare)
================================================================ -->

<section class="rc-card rc-space" id="channels">

    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">Channels</span>
            <h3>Sourcing channels</h3>
            <p>
                Where this campaign sources candidates, with what each channel has delivered so far.
                <?php if ($cBudget !== null): ?>
                    <?= e(sc_money($allocated)) ?> of <?= e(sc_money($cBudget)) ?> allocated.
                <?php endif; ?>
            </p>
        </div>
        <?php if ($editable && $freeChannels): ?>
            <button type="button" class="rc-btn rc-btn--primary" data-sc-open="scChannelModal">
                <i class="fas fa-plus"></i> Add channel
            </button>
        <?php endif; ?>
    </div>

    <div class="rc-card__body">

        <?php if (!$channels): ?>

            <div class="rc-empty">
                <i class="fas fa-diagram-project"></i>
                <strong>No channels yet</strong>
                <span>Add at least one channel before launching the campaign.</span>
            </div>

        <?php else: ?>

            <div class="rc-table-wrap">
                <table class="rc-table">
                    <thead>
                        <tr>
                            <th>Channel</th>
                            <th>Plan</th>
                            <th>Reach</th>
                            <th>Responses</th>
                            <th>Sourced</th>
                            <th>Shortlisted</th>
                            <th>Interviews</th>
                            <th>Hires</th>
                            <th>Spend</th>
                            <th>Cost / candidate</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($channels as $ch):
                        $chId     = (int)$ch['id'];
                        $chName   = SC_CHANNELS[(string)$ch['channel']] ?? rc_label((string)$ch['channel']);
                        $chSrc    = (int)$ch['sourced'];
                        $chSpend  = (float)$ch['spend'];
                        $chTarget = $ch['target_candidates'] !== null ? (int)$ch['target_candidates'] : null;
                        $chBudget = $ch['budget'] !== null ? (float)$ch['budget'] : null;
                        $chRate   = sc_pct($ch['responses'], $ch['reach']);
                        $chCost   = ($chSrc > 0 && $chSpend > 0) ? $chSpend / $chSrc : null;
                        $chProg   = ($chTarget !== null && $chTarget > 0) ? min(100, (int)round(($chSrc / $chTarget) * 100)) : null;
                    ?>
                        <tr>
                            <td class="sc-cell">
                                <strong><?= e($chName) ?></strong>
                                <?php if ($bestChannel === $chId): ?><small><span class="sc-pill is-good">Lowest cost per candidate</span></small><?php endif; ?>
                                <?php if ((string)$ch['notes'] !== ''): ?><small><?= e((string)$ch['notes']) ?></small><?php endif; ?>
                            </td>
                            <td class="sc-cell">
                                <?= $chTarget !== null ? number_format($chTarget) . ' candidates' : 'No target' ?>
                                <small><?= $chBudget !== null ? e(sc_money($chBudget)) : 'No budget' ?></small>
                            </td>
                            <td class="sc-cell"><?= number_format((int)$ch['reach']) ?></td>
                            <td class="sc-cell">
                                <?= number_format((int)$ch['responses']) ?>
                                <?php if ($chRate !== null): ?><small><?= $chRate ?>% of reach</small><?php endif; ?>
                            </td>
                            <td class="sc-cell">
                                <strong><?= number_format($chSrc) ?></strong>
                                <?php if ($chProg !== null): ?>
                                    <div class="sc-meter<?= $chProg >= 100 ? ' is-good' : '' ?>"><span style="width:<?= $chProg ?>%"></span></div>
                                    <small><?= $chProg ?>% of channel target</small>
                                <?php endif; ?>
                            </td>
                            <td class="sc-cell"><?= number_format((int)$ch['shortlisted']) ?></td>
                            <td class="sc-cell"><?= number_format((int)$ch['interviews']) ?></td>
                            <td class="sc-cell"><?= number_format((int)$ch['hires']) ?></td>
                            <td class="sc-cell">
                                <span class="<?= ($chBudget !== null && $chSpend > $chBudget) ? 'sc-danger' : '' ?>"><?= e(sc_money($chSpend)) ?></span>
                            </td>
                            <td class="sc-cell"><?= $chCost !== null ? e(sc_money($chCost)) : '—' ?></td>
                            <td>
                                <div class="sc-actions">
                                    <?php if ($loggable): ?>
                                        <button type="button" class="rc-btn rc-btn--secondary rc-btn--small"
                                                data-sc-open="scLogModal" data-channel="<?= $chId ?>">
                                            <i class="fas fa-chart-line"></i> Log
                                        </button>
                                    <?php endif; ?>
                                    <?php if ($editable && (int)$ch['entries'] === 0): ?>
                                        <form class="sc-inline" method="post" action="<?= e($self) ?>"
                                              onsubmit="return confirm('Remove this channel from the campaign?');">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                            <input type="hidden" name="action" value="remove_channel">
                                            <input type="hidden" name="campaign_id" value="<?= (int)$campaign['id'] ?>">
                                            <input type="hidden" name="channel_id" value="<?= $chId ?>">
                                            <button type="submit" class="rc-btn rc-btn--secondary rc-btn--small">
                                                <i class="fas fa-trash"></i> Remove
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($cBudget !== null): ?>
                <p class="sc-hint" style="margin-top:12px">
                    Budget used: <?= e(sc_money($totals['spend'])) ?> of <?= e(sc_money($cBudget)) ?> (<?= $spendPct ?>%)
                </p>
                <div class="sc-meter<?= $totals['spend'] > $cBudget ? ' is-over' : '' ?>" style="max-width:420px"><span style="width:<?= $spendPct ?>%"></span></div>
            <?php endif; ?>

        <?php endif; ?>
    </div>
</section>

<!-- ================================================================
     CANDIDATE ORIGIN & QUALITY
================================================================ -->

<?php
$canAttribute = $loggable && $vacancy !== null && $channels;
$aTotal       = $attrTotals['applicants'];
?>

<section class="rc-card rc-space" id="origin">

    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">Origin</span>
            <h3>Candidate origin &amp; applicant quality</h3>
            <p>Which applications came from this campaign, through which channel, and how far they have progressed.</p>
        </div>
        <?php if ($canAttribute): ?>
            <button type="button" class="rc-btn rc-btn--primary" data-sc-open="scAttrModal">
                <i class="fas fa-link"></i> Attribute applications
            </button>
        <?php endif; ?>
    </div>

    <div class="rc-card__body">

        <?php if ($oppId === 0): ?>

            <div class="rc-empty">
                <i class="fas fa-link-slash"></i>
                <strong>Not linked to a vacancy</strong>
                <span>Link this campaign to a vacancy (Edit plan) to attribute applications and measure vacancy fulfilment.</span>
            </div>

        <?php elseif ($vacancy === null): ?>

            <div class="rc-empty">
                <i class="fas fa-triangle-exclamation"></i>
                <strong>The linked vacancy could not be found</strong>
                <span>It may have been removed. Edit the plan to link a different vacancy.</span>
            </div>

        <?php else: ?>

            <div class="rc-stats" style="margin-bottom:18px">
                <article><i class="fas fa-file-lines"></i><strong><?= number_format($aTotal) ?></strong><span>Applications attributed</span></article>
                <article><i class="fas fa-thumbs-up"></i><strong><?= number_format($attrTotals['suitable']) ?></strong><span>Suitable (<?= e(sc_rate($attrTotals['suitable'], $aTotal)) ?>)</span></article>
                <article><i class="fas fa-calendar-check"></i><strong><?= number_format($attrTotals['interviewed']) ?></strong><span>Reached interview</span></article>
                <article><i class="fas fa-file-signature"></i><strong><?= number_format($attrTotals['offered']) ?></strong><span>Offered</span></article>
                <article><i class="fas fa-user-check"></i><strong><?= number_format($attrTotals['hired']) ?></strong><span>Hired</span></article>
                <article><i class="fas fa-scale-balanced"></i><strong><?= e(sc_cost_label(sc_cost($totals['spend'], (int)$attrTotals['suitable']))) ?></strong><span>Cost per suitable applicant</span></article>
            </div>

            <h4 style="margin:0 0 10px">Effectiveness by channel</h4>
            <div class="rc-table-wrap">
                <table class="rc-table">
                    <thead>
                        <tr>
                            <th>Channel</th>
                            <th>Sourced (logged)</th>
                            <th>Applications</th>
                            <th>Suitable</th>
                            <th>Interviewed</th>
                            <th>Offered</th>
                            <th>Hired</th>
                            <th>Spend</th>
                            <th>Cost / suitable</th>
                            <th>Cost / hire</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($channels as $ch):
                        $s   = $attrStats[(int)$ch['id']] ?? null;
                        $n   = $s ? (int)$s['applicants'] : 0;
                        $suit = $s ? (int)$s['suitable'] : 0;
                        $hire = $s ? (int)$s['hired'] : 0;
                        $sp  = (float)$ch['spend'];
                    ?>
                        <tr>
                            <td class="sc-cell"><strong><?= e(SC_CHANNELS[(string)$ch['channel']] ?? rc_label((string)$ch['channel'])) ?></strong></td>
                            <td class="sc-cell"><?= number_format((int)$ch['sourced']) ?></td>
                            <td class="sc-cell">
                                <?= number_format($n) ?>
                                <?php if ((int)$ch['sourced'] > 0): ?><small><?= e(sc_rate($n, (int)$ch['sourced'])) ?> of sourced</small><?php endif; ?>
                            </td>
                            <td class="sc-cell">
                                <strong><?= number_format($suit) ?></strong>
                                <?php if ($n > 0): ?><small><?= e(sc_rate($suit, $n)) ?> of applications</small><?php endif; ?>
                            </td>
                            <td class="sc-cell"><?= number_format($s ? (int)$s['interviewed'] : 0) ?></td>
                            <td class="sc-cell"><?= number_format($s ? (int)$s['offered'] : 0) ?></td>
                            <td class="sc-cell"><?= number_format($hire) ?></td>
                            <td class="sc-cell"><?= e(sc_money($sp)) ?></td>
                            <td class="sc-cell"><?= e(sc_cost_label(sc_cost($sp, $suit))) ?></td>
                            <td class="sc-cell"><?= e(sc_cost_label(sc_cost($sp, $hire))) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <h4 style="margin:24px 0 10px">Attributed applications</h4>

            <?php if (!$attributed): ?>

                <div class="rc-empty">
                    <i class="fas fa-link"></i>
                    <strong>No applications attributed yet</strong>
                    <span>
                        <?= $canAttribute
                            ? 'Use “Attribute applications” to record which channel each applicant came from.'
                            : 'Applications can be attributed once the campaign has been launched and has at least one channel.' ?>
                    </span>
                </div>

            <?php else: ?>

                <div class="rc-table-wrap">
                    <table class="rc-table">
                        <thead>
                            <tr>
                                <th>Candidate</th>
                                <th>Channel</th>
                                <th>Applied</th>
                                <th>Current stage</th>
                                <th>Note</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($attributed as $a):
                            $aName = trim((string)$a['first_name'] . ' ' . (string)$a['last_name']);
                            $aSt   = (string)$a['status'];
                        ?>
                            <tr>
                                <td class="sc-cell">
                                    <strong><?= e($aName !== '' ? $aName : 'Candidate #' . (int)$a['candidate_id']) ?></strong>
                                    <small><?= e((string)($a['application_reference'] ?? ('Application #' . (int)$a['application_id']))) ?></small>
                                </td>
                                <td class="sc-cell"><?= e(SC_CHANNELS[(string)$a['channel']] ?? rc_label((string)$a['channel'])) ?></td>
                                <td class="sc-cell"><?= e(sc_fmt((string)$a['applied_at'])) ?></td>
                                <td class="sc-cell">
                                    <span class="sc-pill <?= sc_stage_pill($aSt) ?>"><?= e(rc_label($aSt)) ?></span>
                                    <?php if (in_array($aSt, SC_SUITABLE, true)): ?><small>Suitable</small><?php endif; ?>
                                </td>
                                <td class="sc-cell"><?= e((string)$a['note']) ?></td>
                                <td>
                                    <form class="sc-inline" method="post" action="<?= e($self) ?>"
                                          onsubmit="return confirm('Remove this source record? The application itself is not changed.');">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                        <input type="hidden" name="action" value="unattribute">
                                        <input type="hidden" name="campaign_id" value="<?= (int)$campaign['id'] ?>">
                                        <input type="hidden" name="attribution_id" value="<?= (int)$a['id'] ?>">
                                        <button type="submit" class="rc-btn rc-btn--secondary rc-btn--small" aria-label="Remove source record">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if (count($attributed) >= 200): ?>
                    <p class="sc-hint" style="margin-top:10px">Showing the 200 most recent records. Figures above include every record.</p>
                <?php endif; ?>

            <?php endif; ?>

            <p class="sc-note">
                <strong>Suitable</strong> means the application has reached shortlisting or any later stage. Stages are each application's current status,
                so an applicant who was shortlisted and later rejected is not counted. Recording a source never changes the application.
            </p>

        <?php endif; ?>
    </div>
</section>

<?php if ($vacancy !== null):
    $vPositions = (int)($vacancy['available_positions'] ?? 0);
    $vFilled    = $vacStats['filled'];
    $vPct       = $vPositions > 0 ? min(100, (int)round(($vFilled / $vPositions) * 100)) : 0;
    $vOpen      = $vPositions > 0 ? max(0, $vPositions - $vFilled) : null;
    $vShareFill = $vFilled > 0 ? sc_rate($vacStats['attributed_hired'], $vFilled) : '—';
    $vCostHire  = sc_cost($vacStats['spend'], $vacStats['attributed_hired']);
?>
<section class="rc-card rc-space" id="fulfilment">

    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">Fulfilment</span>
            <h3>Contribution to vacancy fulfilment</h3>
            <p>
                <?= e((string)($vacancy['title'] ?? 'Linked vacancy')) ?>
                <?= !empty($vacancy['status']) ? ' · ' . e(rc_label((string)$vacancy['status'])) : '' ?>
            </p>
        </div>
        <a class="rc-btn rc-btn--secondary" href="<?= e(url('recruiter/vacancy_view.php?id=' . $oppId)) ?>">
            <i class="fas fa-chart-simple"></i> Vacancy progress
        </a>
    </div>

    <div class="rc-card__body">

        <div class="rc-stats" style="margin-bottom:16px">
            <article>
                <i class="fas fa-bullseye"></i>
                <strong><?= $vPositions > 0 ? number_format($vFilled) . ' / ' . number_format($vPositions) : number_format($vFilled) ?></strong>
                <span>Positions filled<?= $vPositions > 0 ? '' : ' (number of positions not set)' ?></span>
            </article>
            <article><i class="fas fa-file-lines"></i><strong><?= number_format($vacStats['total']) ?></strong><span>Applications received</span></article>
            <article>
                <i class="fas fa-link"></i>
                <strong><?= e(sc_rate(min($vacStats['attributed'], $vacStats['total']), $vacStats['total'])) ?></strong>
                <span>Applications with a recorded source</span>
            </article>
            <article><i class="fas fa-user-check"></i><strong><?= number_format($vacStats['attributed_hired']) ?></strong><span>Hired via your campaigns</span></article>
            <article><i class="fas fa-percent"></i><strong><?= e($vShareFill) ?></strong><span>Of filled positions came from sourcing</span></article>
            <article><i class="fas fa-handshake"></i><strong><?= e(sc_cost_label($vCostHire)) ?></strong><span>Cost per sourced hire</span></article>
        </div>

        <?php if ($vPositions > 0): ?>
            <div class="sc-meter<?= $vFilled >= $vPositions ? ' is-good' : '' ?>" style="max-width:460px"><span style="width:<?= $vPct ?>%"></span></div>
            <p class="sc-hint" style="margin-top:8px">
                <?= $vFilled >= $vPositions ? 'All positions are filled.' : number_format((int)$vOpen) . ' position' . ((int)$vOpen === 1 ? '' : 's') . ' still open.' ?>
                This campaign has <?= number_format($attrTotals['hired']) ?> hire<?= $attrTotals['hired'] === 1 ? '' : 's' ?>;
                all your campaigns on this vacancy have <?= number_format($vacStats['attributed_hired']) ?>
                (<?= e(sc_money($vacStats['spend'])) ?> spent in total).
            </p>
        <?php endif; ?>

        <p class="sc-note">
            A position counts as filled when an offer has been accepted, the same rule used on the Vacancy Management page.
            Contribution is based on applications you have attributed to your campaigns for this vacancy.
        </p>
    </div>
</section>
<?php endif; ?>

<!-- ================================================================
     MONITORING
================================================================ -->

<section class="rc-card rc-space" id="monitoring">

    <div class="rc-card__header">
        <div>
            <span class="rc-eyebrow">Monitoring</span>
            <h3>Results over time</h3>
            <p>Candidates sourced per day (last <?= count($trend) ?> days with results) and the log of everything recorded.</p>
        </div>
        <?php if ($loggable && $channels): ?>
            <button type="button" class="rc-btn rc-btn--primary" data-sc-open="scLogModal">
                <i class="fas fa-plus"></i> Log results
            </button>
        <?php endif; ?>
    </div>

    <div class="rc-card__body">

        <?php if (!$recent): ?>

            <div class="rc-empty">
                <i class="fas fa-chart-line"></i>
                <strong>No results logged yet</strong>
                <span>
                    <?= $loggable
                        ? 'Log results as each channel delivers, so progress, spend and conversion can be tracked.'
                        : 'Results can be logged once the campaign has been launched.' ?>
                </span>
            </div>

        <?php else: ?>

            <div class="sc-trend" aria-label="Candidates sourced per day">
                <?php foreach ($trend as $t):
                    $h = max(2, (int)round(((int)$t['sourced'] / $trendMax) * 100));
                ?>
                    <div class="sc-trend__col" title="<?= e(sc_fmt((string)$t['recorded_on'])) ?>: <?= number_format((int)$t['sourced']) ?> sourced">
                        <span class="sc-trend__val"><?= number_format((int)$t['sourced']) ?></span>
                        <span class="sc-trend__bar" style="height:<?= $h ?>%"></span>
                        <span class="sc-trend__day"><?= e(sc_fmt((string)$t['recorded_on'], 'd M')) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="rc-table-wrap" style="margin-top:22px">
                <table class="rc-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Channel</th>
                            <th>Reach</th>
                            <th>Responses</th>
                            <th>Sourced</th>
                            <th>Shortlisted</th>
                            <th>Interviews</th>
                            <th>Hires</th>
                            <th>Spend</th>
                            <th>Note</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($recent as $r): ?>
                        <tr>
                            <td class="sc-cell"><?= e(sc_fmt((string)$r['recorded_on'])) ?></td>
                            <td class="sc-cell"><?= e(SC_CHANNELS[(string)$r['channel']] ?? rc_label((string)$r['channel'])) ?></td>
                            <td class="sc-cell"><?= number_format((int)$r['reach']) ?></td>
                            <td class="sc-cell"><?= number_format((int)$r['responses']) ?></td>
                            <td class="sc-cell"><?= number_format((int)$r['candidates_sourced']) ?></td>
                            <td class="sc-cell"><?= number_format((int)$r['shortlisted']) ?></td>
                            <td class="sc-cell"><?= number_format((int)$r['interviews']) ?></td>
                            <td class="sc-cell"><?= number_format((int)$r['hires']) ?></td>
                            <td class="sc-cell"><?= e(sc_money((float)$r['spend'])) ?></td>
                            <td class="sc-cell"><?= e((string)$r['note']) ?></td>
                            <td>
                                <?php if ($loggable): ?>
                                    <form class="sc-inline" method="post" action="<?= e($self) ?>"
                                          onsubmit="return confirm('Remove this logged entry?');">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                                        <input type="hidden" name="action" value="delete_result">
                                        <input type="hidden" name="campaign_id" value="<?= (int)$campaign['id'] ?>">
                                        <input type="hidden" name="result_id" value="<?= (int)$r['id'] ?>">
                                        <button type="submit" class="rc-btn rc-btn--secondary rc-btn--small" aria-label="Remove entry">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if (count($recent) >= 50): ?>
                <p class="sc-hint" style="margin-top:10px">Showing the 50 most recent entries. Totals above include every entry.</p>
            <?php endif; ?>

        <?php endif; ?>

        <?php if ((string)($campaign['notes'] ?? '') !== ''): ?>
            <p class="sc-hint" style="margin-top:18px"><strong>Campaign notes:</strong> <?= e((string)$campaign['notes']) ?></p>
        <?php endif; ?>
    </div>
</section>

<!-- ================================================================
     MODAL: EDIT PLAN
================================================================ -->

<?php if ($editable): ?>
<div class="sc-modal" id="scEditModal" aria-hidden="true">
    <div class="sc-modal__backdrop" data-sc-close></div>
    <form class="sc-modal__dialog" method="post" action="<?= e($self) ?>"
          role="dialog" aria-modal="true" aria-labelledby="scEditTitle">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="update">
        <input type="hidden" name="campaign_id" data-fill="id" value="<?= (int)$campaign['id'] ?>">

        <div class="sc-modal__header">
            <div>
                <span class="rc-eyebrow">Campaign plan</span>
                <h3 id="scEditTitle">Edit plan</h3>
                <p>Changes apply immediately.</p>
            </div>
            <button type="button" class="sc-modal__close" data-sc-close aria-label="Close"><i class="fas fa-xmark"></i></button>
        </div>

        <div class="sc-modal__body">
            <?php sc_render_campaign_fields('scE', $opps); ?>
        </div>

        <div class="sc-modal__footer">
            <button type="button" class="rc-btn rc-btn--secondary" data-sc-close>Close</button>
            <button type="submit" class="rc-btn rc-btn--primary">Save changes</button>
        </div>
    </form>
</div>
<?php endif; ?>

<!-- ================================================================
     MODAL: ADD CHANNEL
================================================================ -->

<?php if ($editable && $freeChannels): ?>
<div class="sc-modal" id="scChannelModal" aria-hidden="true">
    <div class="sc-modal__backdrop" data-sc-close></div>
    <form class="sc-modal__dialog" method="post" action="<?= e($self) ?>"
          role="dialog" aria-modal="true" aria-labelledby="scChannelTitle">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="add_channel">
        <input type="hidden" name="campaign_id" value="<?= (int)$campaign['id'] ?>">

        <div class="sc-modal__header">
            <div>
                <span class="rc-eyebrow">Plan</span>
                <h3 id="scChannelTitle">Add sourcing channel</h3>
                <p>Set what you expect this channel to deliver and what you will spend on it.</p>
            </div>
            <button type="button" class="sc-modal__close" data-sc-close aria-label="Close"><i class="fas fa-xmark"></i></button>
        </div>

        <div class="sc-modal__body">
            <div class="sc-field">
                <label for="scChChannel">Channel</label>
                <select class="sc-select" id="scChChannel" name="channel" required>
                    <option value="">Select…</option>
                    <?php foreach ($freeChannels as $key => $label): ?>
                        <option value="<?= e($key) ?>"><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="sc-row2">
                <div class="sc-field">
                    <label for="scChTarget">Candidate target <small>(optional)</small></label>
                    <input class="sc-input" type="number" id="scChTarget" name="target_candidates" min="1" max="1000000" step="1">
                </div>
                <div class="sc-field">
                    <label for="scChBudget">Budget (R) <small>(optional)</small></label>
                    <input class="sc-input" id="scChBudget" name="budget" inputmode="decimal" maxlength="12">
                    <?php if ($cBudget !== null): ?>
                        <span class="sc-hint"><?= e(sc_money(max(0.0, $cBudget - $allocated))) ?> still unallocated.</span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="sc-field">
                <label for="scChNotes">Notes <small>(optional)</small></label>
                <input class="sc-input" id="scChNotes" name="notes" maxlength="255" placeholder="e.g. Sponsored post targeting final-year IT students">
            </div>
        </div>

        <div class="sc-modal__footer">
            <button type="button" class="rc-btn rc-btn--secondary" data-sc-close>Close</button>
            <button type="submit" class="rc-btn rc-btn--primary">Add channel</button>
        </div>
    </form>
</div>
<?php endif; ?>

<!-- ================================================================
     MODAL: LOG RESULTS
================================================================ -->

<?php if ($loggable && $channels): ?>
<div class="sc-modal" id="scLogModal" aria-hidden="true">
    <div class="sc-modal__backdrop" data-sc-close></div>
    <form class="sc-modal__dialog" method="post" action="<?= e($self) ?>"
          role="dialog" aria-modal="true" aria-labelledby="scLogTitle">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="log_result">
        <input type="hidden" name="campaign_id" value="<?= (int)$campaign['id'] ?>">

        <div class="sc-modal__header">
            <div>
                <span class="rc-eyebrow">Monitoring</span>
                <h3 id="scLogTitle">Log results</h3>
                <p>Enter figures for this period only. Totals are added up automatically.</p>
            </div>
            <button type="button" class="sc-modal__close" data-sc-close aria-label="Close"><i class="fas fa-xmark"></i></button>
        </div>

        <div class="sc-modal__body">
            <div class="sc-row2">
                <div class="sc-field">
                    <label for="scLogChannel">Channel</label>
                    <select class="sc-select" id="scLogChannel" name="channel_id" data-fill="channel" required>
                        <option value="">Select…</option>
                        <?php foreach ($channels as $ch): ?>
                            <option value="<?= (int)$ch['id'] ?>"><?= e(SC_CHANNELS[(string)$ch['channel']] ?? rc_label((string)$ch['channel'])) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="sc-field">
                    <label for="scLogDate">Date</label>
                    <input class="sc-input" type="date" id="scLogDate" name="recorded_on"
                           value="<?= e($today) ?>" min="<?= e((string)$campaign['start_date']) ?>" max="<?= e($today) ?>" required>
                </div>
            </div>

            <div class="sc-row3">
                <div class="sc-field">
                    <label for="scLogReach">Reach</label>
                    <input class="sc-input" type="number" id="scLogReach" name="reach" min="0" step="1" placeholder="0">
                </div>
                <div class="sc-field">
                    <label for="scLogResp">Responses</label>
                    <input class="sc-input" type="number" id="scLogResp" name="responses" min="0" step="1" placeholder="0">
                </div>
                <div class="sc-field">
                    <label for="scLogSourced">Sourced</label>
                    <input class="sc-input" type="number" id="scLogSourced" name="candidates_sourced" min="0" step="1" placeholder="0">
                </div>
            </div>

            <div class="sc-row3">
                <div class="sc-field">
                    <label for="scLogShort">Shortlisted</label>
                    <input class="sc-input" type="number" id="scLogShort" name="shortlisted" min="0" step="1" placeholder="0">
                </div>
                <div class="sc-field">
                    <label for="scLogInt">Interviews</label>
                    <input class="sc-input" type="number" id="scLogInt" name="interviews" min="0" step="1" placeholder="0">
                </div>
                <div class="sc-field">
                    <label for="scLogHires">Hires</label>
                    <input class="sc-input" type="number" id="scLogHires" name="hires" min="0" step="1" placeholder="0">
                </div>
            </div>

            <div class="sc-row2">
                <div class="sc-field">
                    <label for="scLogSpend">Spend (R)</label>
                    <input class="sc-input" id="scLogSpend" name="spend" inputmode="decimal" maxlength="12" placeholder="0.00">
                </div>
                <div class="sc-field">
                    <label for="scLogNote">Note <small>(optional)</small></label>
                    <input class="sc-input" id="scLogNote" name="note" maxlength="255">
                </div>
            </div>
        </div>

        <div class="sc-modal__footer">
            <button type="button" class="rc-btn rc-btn--secondary" data-sc-close>Close</button>
            <button type="submit" class="rc-btn rc-btn--primary"><i class="fas fa-floppy-disk"></i> Save results</button>
        </div>
    </form>
</div>
<?php endif; ?>

<!-- ================================================================
     MODAL: ATTRIBUTE APPLICATIONS
================================================================ -->

<?php if ($canAttribute): ?>
<div class="sc-modal" id="scAttrModal" aria-hidden="true">
    <div class="sc-modal__backdrop" data-sc-close></div>
    <form class="sc-modal__dialog" method="post" action="<?= e($self) ?>"
          role="dialog" aria-modal="true" aria-labelledby="scAttrTitle">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="attribute">
        <input type="hidden" name="campaign_id" value="<?= (int)$campaign['id'] ?>">

        <div class="sc-modal__header">
            <div>
                <span class="rc-eyebrow">Candidate origin</span>
                <h3 id="scAttrTitle">Attribute applications</h3>
                <p>Record which channel these applicants came from. The applications themselves are not changed.</p>
            </div>
            <button type="button" class="sc-modal__close" data-sc-close aria-label="Close"><i class="fas fa-xmark"></i></button>
        </div>

        <div class="sc-modal__body">
            <div class="sc-field">
                <label for="scAttrChannel">Source channel</label>
                <select class="sc-select" id="scAttrChannel" name="channel_id" required>
                    <option value="">Select…</option>
                    <?php foreach ($channels as $ch): ?>
                        <option value="<?= (int)$ch['id'] ?>"><?= e(SC_CHANNELS[(string)$ch['channel']] ?? rc_label((string)$ch['channel'])) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="sc-field">
                <label>Applications for this vacancy</label>
                <?php if (!$attributable): ?>
                    <span class="sc-hint">Every application for this vacancy already has a recorded source, or none have been submitted yet.</span>
                <?php else: ?>
                    <label class="sc-check" style="border-bottom:1px solid rgba(127,127,127,.2);border-radius:0">
                        <input type="checkbox" id="scAttrAll">
                        <span><strong>Select all (<?= number_format(min(count($attributable), SC_ATTRIBUTE_LIMIT)) ?> at most)</strong></span>
                    </label>
                    <div class="sc-checklist">
                        <?php foreach ($attributable as $a):
                            $an = trim((string)$a['first_name'] . ' ' . (string)$a['last_name']);
                        ?>
                            <label class="sc-check">
                                <input type="checkbox" name="application_ids[]" value="<?= (int)$a['id'] ?>">
                                <span>
                                    <strong><?= e($an !== '' ? $an : 'Candidate') ?></strong>
                                    <small>
                                        <?= e((string)($a['application_reference'] ?? ('Application #' . (int)$a['id']))) ?>
                                        · <?= e(rc_label((string)$a['status'])) ?>
                                        · applied <?= e(sc_fmt((string)$a['applied_at'])) ?>
                                    </small>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <span class="sc-hint">Up to <?= (int)SC_ATTRIBUTE_LIMIT ?> applications per submission. Only applications without a source are listed.</span>
                <?php endif; ?>
            </div>

            <div class="sc-field">
                <label for="scAttrNote">Note <small>(optional)</small></label>
                <input class="sc-input" id="scAttrNote" name="note" maxlength="255" placeholder="e.g. Applied via the university careers link">
            </div>
        </div>

        <div class="sc-modal__footer">
            <button type="button" class="rc-btn rc-btn--secondary" data-sc-close>Close</button>
            <button type="submit" class="rc-btn rc-btn--primary"><i class="fas fa-link"></i> Save sources</button>
        </div>
    </form>
</div>

<script>
(function () {
    var all = document.getElementById('scAttrAll');
    if (!all) return;
    var limit = <?= (int)SC_ATTRIBUTE_LIMIT ?>;
    all.addEventListener('change', function () {
        var boxes = document.querySelectorAll('#scAttrModal input[name="application_ids[]"]');
        boxes.forEach(function (b, i) { b.checked = all.checked && i < limit; });
    });
})();
</script>
<?php endif; ?>

<?php endif; ?>

<?php if ($schemaReady): ?>
<script>
(function () {
    var openModal = null;

    function closeModal() {
        if (!openModal) return;
        openModal.classList.remove('is-open');
        openModal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('sc-modal-open');
        openModal = null;
    }

    function fill(modal, data) {
        var form = modal.querySelector('form');
        if (form) form.reset();
        modal.querySelectorAll('[data-fill]').forEach(function (el) {
            var key = el.getAttribute('data-fill');
            if (data[key] !== undefined) el.value = data[key];
        });
    }

    function show(modal) {
        modal.classList.add('is-open');
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('sc-modal-open');
        openModal = modal;
        var first = modal.querySelector('input:not([type=hidden]), select, textarea');
        if (first) first.focus();
    }

    document.querySelectorAll('[data-sc-open]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var modal = document.getElementById(btn.getAttribute('data-sc-open'));
            if (!modal) return;
            closeModal();
            fill(modal, btn.dataset);
            show(modal);
        });
    });

    document.querySelectorAll('[data-sc-close]').forEach(function (el) {
        el.addEventListener('click', closeModal);
    });

    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape') closeModal();
    });
})();
</script>
<?php endif; ?>

<?php
require __DIR__ . '/_layout_end.php';
