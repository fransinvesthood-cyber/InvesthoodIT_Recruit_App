<?php

require_once __DIR__ . '/../includes/bootstrap.php';

require_role('recruiter');

$user        = current_user();
$flashes     = render_flashes();
$currentPage = 'document_compliance';
$pageTitle   = 'Document Compliance & Verification';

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

// Pipeline order (matches the application workflow used by the Follow-Up page).
const DC_STAGE_ORDER = [
    'submitted', 'under_review', 'shortlisted', 'assessment', 'interview_scheduled',
    'interview_completed', 'selected', 'offer_sent', 'offer_accepted',
];
const DC_STAGE_LABELS = [
    'submitted'           => 'Application submitted',
    'under_review'        => 'Screening / review',
    'shortlisted'         => 'Shortlisted',
    'assessment'          => 'Assessment',
    'interview_scheduled' => 'Interview scheduled',
    'interview_completed' => 'Interview completed',
    'selected'            => 'Selected',
    'offer_sent'          => 'Offer sent',
    'offer_accepted'      => 'Offer accepted',
];
// Applications in these statuses are not monitored.
const DC_CLOSED_STATUSES = ['draft', 'rejected', 'withdrawn', 'offer_declined'];

const DC_EXPIRY_WARN_DAYS = 30;
const DC_MAX_BYTES        = 8 * 1024 * 1024;
const DC_VIEWS            = ['apps', 'app', 'queue', 'issues', 'requests', 'setup', 'audit'];

const DC_STATE_LABELS = [
    'verified' => 'Verified',
    'expiring' => 'Expiring soon',
    'pending'  => 'Awaiting verification',
    'rejected' => 'Rejected',
    'expired'  => 'Expired',
    'missing'  => 'Missing',
];
// Which state is shown when a candidate holds several documents of one type.
const DC_STATE_PRIORITY = ['verified' => 6, 'pending' => 5, 'expiring' => 4, 'rejected' => 3, 'expired' => 2];

const DC_MIME_BY_EXT = [
    'pdf'  => ['application/pdf'],
    'jpg'  => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'png'  => ['image/png'],
    'doc'  => ['application/msword', 'application/vnd.ms-office', 'application/x-ole-storage'],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
];

/* ==================================================================
 | Helpers (page-local, all prefixed dc_)
 * ==================================================================*/

if (!function_exists('dc_rows')) {
    /** Prepared SELECT returning all rows (empty array on any failure). */
    function dc_rows(mysqli $c, string $sql, string $types = '', array $params = []): array
    {
        try {
            $st = $c->prepare($sql);
            if (!$st) {
                error_log('document_compliance.php prepare: ' . $c->error);
                return [];
            }
            if ($types !== '') $st->bind_param($types, ...$params);
            $st->execute();
            $res  = $st->get_result();
            $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
            $st->close();
            return $rows;
        } catch (Throwable $t) {
            error_log('document_compliance.php query: ' . $t->getMessage());
            return [];
        }
    }
}

if (!function_exists('dc_run')) {
    /** Prepared write. Returns ['ok' => bool, 'id' => insert id, 'rows' => affected rows]. */
    function dc_run(mysqli $c, string $sql, string $types = '', array $params = []): array
    {
        $out = ['ok' => false, 'id' => 0, 'rows' => 0];
        try {
            $st = $c->prepare($sql);
            if (!$st) {
                error_log('document_compliance.php prepare: ' . $c->error);
                return $out;
            }
            if ($types !== '') $st->bind_param($types, ...$params);
            $out['ok']   = $st->execute();
            $out['id']   = (int)$st->insert_id;
            $out['rows'] = (int)$st->affected_rows;
            $st->close();
        } catch (Throwable $t) {
            error_log('document_compliance.php exec: ' . $t->getMessage());
        }
        return $out;
    }
}

if (!function_exists('dc_ensure_schema')) {
    function dc_ensure_schema(mysqli $c, ?string &$error): bool
    {
        $ddl = [
            'dc_document_types' => "CREATE TABLE IF NOT EXISTS dc_document_types (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                code VARCHAR(40) NOT NULL,
                name VARCHAR(120) NOT NULL,
                category VARCHAR(40) NOT NULL DEFAULT 'identity',
                description VARCHAR(255) NULL,
                tracks_expiry TINYINT(1) NOT NULL DEFAULT 0,
                validity_months SMALLINT UNSIGNED NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                sort_order SMALLINT NOT NULL DEFAULT 100,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_dc_type_code (code)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            // opportunity_id = 0 means "applies to every vacancy".
            'dc_requirements' => "CREATE TABLE IF NOT EXISTS dc_requirements (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                opportunity_id INT UNSIGNED NOT NULL DEFAULT 0,
                document_type_id INT UNSIGNED NOT NULL,
                is_mandatory TINYINT(1) NOT NULL DEFAULT 1,
                needed_by_stage VARCHAR(40) NOT NULL DEFAULT 'shortlisted',
                created_by INT UNSIGNED NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_dc_req (opportunity_id, document_type_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            // Documents belong to the candidate, so a verified ID is reusable across applications.
            'dc_documents' => "CREATE TABLE IF NOT EXISTS dc_documents (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                candidate_id INT UNSIGNED NOT NULL,
                application_id INT UNSIGNED NULL,
                document_type_id INT UNSIGNED NOT NULL,
                original_name VARCHAR(255) NULL,
                stored_name VARCHAR(120) NULL,
                mime_type VARCHAR(120) NULL,
                file_size INT UNSIGNED NOT NULL DEFAULT 0,
                reference_number VARCHAR(100) NULL,
                issued_date DATE NULL,
                expiry_date DATE NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'pending',
                source VARCHAR(20) NOT NULL DEFAULT 'recruiter',
                submitted_at DATETIME NOT NULL,
                verified_by INT UNSIGNED NULL,
                verified_at DATETIME NULL,
                review_notes TEXT NULL,
                is_archived TINYINT(1) NOT NULL DEFAULT 0,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_dc_doc_cand_type (candidate_id, document_type_id),
                KEY idx_dc_doc_status (status, is_archived),
                KEY idx_dc_doc_expiry (expiry_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            'dc_requests' => "CREATE TABLE IF NOT EXISTS dc_requests (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                application_id INT UNSIGNED NOT NULL,
                candidate_id INT UNSIGNED NOT NULL,
                document_type_id INT UNSIGNED NOT NULL,
                requested_by INT UNSIGNED NOT NULL,
                due_date DATE NULL,
                note VARCHAR(500) NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'open',
                reminder_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                last_reminded_at DATETIME NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                resolved_at DATETIME NULL,
                PRIMARY KEY (id),
                KEY idx_dc_req_app (application_id, status),
                KEY idx_dc_req_cand (candidate_id, document_type_id, status),
                KEY idx_dc_req_due (status, due_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            'dc_audit' => "CREATE TABLE IF NOT EXISTS dc_audit (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                recruiter_id INT UNSIGNED NOT NULL,
                candidate_id INT UNSIGNED NULL,
                application_id INT UNSIGNED NULL,
                document_id INT UNSIGNED NULL,
                action VARCHAR(40) NOT NULL,
                detail VARCHAR(500) NOT NULL DEFAULT '',
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_dc_audit_cand (candidate_id, created_at),
                KEY idx_dc_audit_created (created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        ];

        try {
            foreach ($ddl as $table => $sql) {
                if (rc_has_table($c, $table)) continue;
                if (!$c->query($sql)) {
                    $error = 'Could not create ' . $table . ': ' . $c->error;
                    error_log('document_compliance.php schema: ' . $error);
                    return false;
                }
            }
            return true;
        } catch (Throwable $t) {
            $error = $t->getMessage();
            error_log('document_compliance.php schema: ' . $error);
            return false;
        }
    }
}

if (!function_exists('dc_seed_defaults')) {
    /** First run only: common document types and a sensible default requirement set. */
    function dc_seed_defaults(mysqli $c, int $recruiterId): void
    {
        $n = dc_rows($c, 'SELECT COUNT(*) AS n FROM dc_document_types');
        if (!$n || (int)$n[0]['n'] > 0) return;

        // code, name, category, tracks_expiry, validity_months, sort
        $types = [
            ['cv',                 'CV / Résumé',                         'profile',       0, null, 10],
            ['id_document',        'ID / Passport',                       'identity',      1, null, 20],
            ['work_authorisation', 'Work permit / right to work',         'identity',      1, null, 30],
            ['proof_of_address',   'Proof of address',                    'identity',      1, 3,    40],
            ['qualification',      'Highest qualification certificate',   'qualification', 0, null, 50],
            ['certification',      'Professional certification',          'qualification', 1, null, 60],
            ['background_check',   'Background / criminal record check',  'screening',     1, 12,   70],
            ['reference_letter',   'Reference letter',                    'screening',     0, null, 80],
            ['bank_confirmation',  'Bank confirmation letter',            'onboarding',    0, null, 90],
        ];
        $ids = [];
        foreach ($types as $t) {
            $r = dc_run(
                $c,
                'INSERT INTO dc_document_types (code, name, category, tracks_expiry, validity_months, sort_order)
                 VALUES (?, ?, ?, ?, ?, ?)',
                'sssiii',
                [$t[0], $t[1], $t[2], $t[3], $t[4], $t[5]]
            );
            if ($r['ok']) $ids[$t[0]] = $r['id'];
        }

        // code, stage, mandatory
        $reqs = [
            ['cv', 'submitted', 1], ['id_document', 'shortlisted', 1], ['qualification', 'shortlisted', 1],
            ['work_authorisation', 'selected', 1], ['background_check', 'selected', 1],
            ['proof_of_address', 'offer_sent', 1], ['reference_letter', 'offer_sent', 0],
        ];
        foreach ($reqs as $q) {
            if (empty($ids[$q[0]])) continue;
            dc_run(
                $c,
                'INSERT IGNORE INTO dc_requirements (opportunity_id, document_type_id, is_mandatory, needed_by_stage, created_by)
                 VALUES (0, ?, ?, ?, ?)',
                'iisi',
                [$ids[$q[0]], $q[2], $q[1], $recruiterId]
            );
        }
    }
}

if (!function_exists('dc_date')) {
    /** Strict Y-m-d parser. Returns the date string or null. */
    function dc_date(?string $v): ?string
    {
        $v = trim((string)$v);
        if ($v === '') return null;
        $d = DateTime::createFromFormat('Y-m-d', $v);
        return ($d && $d->format('Y-m-d') === $v) ? $v : null;
    }
}

if (!function_exists('dc_fmt_date')) {
    function dc_fmt_date(?string $d): string
    {
        $ts = $d ? strtotime($d) : false;
        return $ts ? date('d M Y', $ts) : '—';
    }
}

if (!function_exists('dc_days_until')) {
    function dc_days_until(string $date, string $today): int
    {
        return (int)round((strtotime($date) - strtotime($today)) / 86400);
    }
}

if (!function_exists('dc_name')) {
    function dc_name(array $r): string
    {
        $n = trim((string)($r['first_name'] ?? '') . ' ' . (string)($r['last_name'] ?? ''));
        return $n !== '' ? $n : 'Candidate';
    }
}

if (!function_exists('dc_audit')) {
    function dc_audit(mysqli $c, int $rid, ?int $cand, ?int $app, ?int $doc, string $action, string $detail): void
    {
        dc_run(
            $c,
            'INSERT INTO dc_audit (recruiter_id, candidate_id, application_id, document_id, action, detail)
             VALUES (?, ?, ?, ?, ?, ?)',
            'iiiiss',
            [$rid, $cand, $app, $doc, $action, mb_substr($detail, 0, 500)]
        );
    }
}

if (!function_exists('dc_notify')) {
    /** In-app candidate notification (best effort; never blocks the action). */
    function dc_notify(mysqli $c, int $candidateId, string $title, string $message, int $recordId, string $event): void
    {
        try {
            if ($candidateId <= 0 || !rc_has_table($c, 'candidate_notifications')) return;
            $category = 'document';
            $module   = 'documents';
            $dedupe   = 'document_' . $recordId . '_' . $event . '_' . time();
            $st = $c->prepare(
                'INSERT INTO candidate_notifications (user_id, category, title, message, module, record_id, dedupe_key)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            if (!$st) return;
            $st->bind_param('issssis', $candidateId, $category, $title, $message, $module, $recordId, $dedupe);
            $st->execute();
            $st->close();
        } catch (Throwable $t) {
            error_log('document_compliance.php notify: ' . $t->getMessage());
        }
    }
}

if (!function_exists('dc_storage_dir')) {
    function dc_storage_dir(): string
    {
        return defined('DC_STORAGE_DIR') ? rtrim((string)DC_STORAGE_DIR, '/\\') : dirname(__DIR__) . '/storage/candidate_documents';
    }
}

if (!function_exists('dc_store_upload')) {
    /**
     * Validates and stores an uploaded file outside any public route.
     * Returns null with $err = '' when no file was sent, or null with a message on failure.
     */
    function dc_store_upload(array $f, string &$err): ?array
    {
        $err = '';
        $code = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($code === UPLOAD_ERR_NO_FILE) return null;
        if ($code !== UPLOAD_ERR_OK) {
            $err = 'The file could not be uploaded (error ' . $code . ').';
            return null;
        }
        if ((int)$f['size'] <= 0 || (int)$f['size'] > DC_MAX_BYTES) {
            $err = 'The file must be between 1 byte and ' . (DC_MAX_BYTES / 1048576) . ' MB.';
            return null;
        }
        $orig = basename((string)$f['name']);
        $ext  = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
        if (!isset(DC_MIME_BY_EXT[$ext])) {
            $err = 'Allowed file types: ' . implode(', ', array_keys(DC_MIME_BY_EXT)) . '.';
            return null;
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file((string)$f['tmp_name']);
        if (!in_array($mime, DC_MIME_BY_EXT[$ext], true)) {
            $err = 'The file content does not match its extension.';
            return null;
        }
        $dir = dc_storage_dir();
        if (!is_dir($dir) && !@mkdir($dir, 0750, true)) {
            $err = 'The document storage folder could not be created.';
            return null;
        }
        if (!is_file($dir . '/.htaccess')) {
            @file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n");
        }
        $stored = bin2hex(random_bytes(16)) . '.' . $ext;
        if (!move_uploaded_file((string)$f['tmp_name'], $dir . '/' . $stored)) {
            $err = 'The file could not be saved.';
            return null;
        }
        return [
            'original' => mb_substr($orig, 0, 255),
            'stored'   => $stored,
            'mime'     => $mime,
            'size'     => (int)$f['size'],
        ];
    }
}

/* ---------------- Compliance engine ---------------- */

if (!function_exists('dc_doc_state')) {
    function dc_doc_state(array $d, string $today, string $warnDate): string
    {
        if ((string)$d['status'] === 'rejected') return 'rejected';
        $exp = $d['expiry_date'] ?? null;
        if ($exp && $exp < $today) return 'expired';
        if ((string)$d['status'] === 'verified') {
            return ($exp && $exp <= $warnDate) ? 'expiring' : 'verified';
        }
        return 'pending';
    }
}

if (!function_exists('dc_load_types')) {
    function dc_load_types(mysqli $c): array
    {
        $out = [];
        foreach (dc_rows($c, 'SELECT * FROM dc_document_types ORDER BY sort_order, name') as $r) {
            $out[(int)$r['id']] = $r;
        }
        return $out;
    }
}

if (!function_exists('dc_load_apps')) {
    /** Active (non-closed) applications, or one specific application regardless of status. */
    function dc_load_apps(mysqli $c, bool $hasOpps, int $onlyId = 0): array
    {
        $oppSel  = $hasOpps ? 'o.title AS opportunity_title' : "'' AS opportunity_title";
        $oppJoin = $hasOpps ? 'LEFT JOIN opportunities o ON o.id = a.opportunity_id' : '';
        $sql = "SELECT a.id, a.application_reference, a.candidate_id, a.opportunity_id, a.status,
                       a.created_at, a.updated_at, a.submitted_at,
                       u.first_name, u.last_name, u.email, $oppSel
                FROM applications a
                LEFT JOIN users u ON u.id = a.candidate_id
                $oppJoin ";
        if ($onlyId > 0) {
            return dc_rows($c, $sql . 'WHERE a.id = ?', 'i', [$onlyId]);
        }
        $marks = implode(',', array_fill(0, count(DC_CLOSED_STATUSES), '?'));
        return dc_rows(
            $c,
            $sql . "WHERE a.status NOT IN ($marks)",
            str_repeat('s', count(DC_CLOSED_STATUSES)),
            DC_CLOSED_STATUSES
        );
    }
}

if (!function_exists('dc_evaluate')) {
    /**
     * Builds, for each application, the effective requirement checklist and its compliance status.
     * Vacancy-specific requirements override global ones for the same document type.
     */
    function dc_evaluate(mysqli $c, array $apps, array $types, string $today, string $warnDate): array
    {
        if (!$apps) return [];

        $reqRows = dc_rows($c, 'SELECT * FROM dc_requirements');

        $candIds = [];
        $appIds  = [];
        foreach ($apps as $a) {
            $candIds[(int)$a['candidate_id']] = (int)$a['candidate_id'];
            $appIds[(int)$a['id']]            = (int)$a['id'];
        }
        $candIn = implode(',', $candIds);
        $appIn  = implode(',', $appIds);

        $docs = [];   // candidate => type => [docs newest first]
        foreach (dc_rows($c, "SELECT * FROM dc_documents WHERE is_archived = 0 AND candidate_id IN ($candIn) ORDER BY id DESC") as $d) {
            $docs[(int)$d['candidate_id']][(int)$d['document_type_id']][] = $d;
        }
        $open = [];   // application => type => request
        foreach (dc_rows($c, "SELECT * FROM dc_requests WHERE status = 'open' AND application_id IN ($appIn)") as $r) {
            $open[(int)$r['application_id']][(int)$r['document_type_id']] = $r;
        }

        $out = [];
        foreach ($apps as $app) {
            $aid  = (int)$app['id'];
            $cid  = (int)$app['candidate_id'];
            $oid  = (int)$app['opportunity_id'];
            $aIdx = array_search((string)$app['status'], DC_STAGE_ORDER, true);
            $aIdx = ($aIdx === false) ? -1 : (int)$aIdx;

            $eff = [];
            foreach ($reqRows as $rq) {
                $ro = (int)$rq['opportunity_id'];
                if ($ro !== 0 && $ro !== $oid) continue;
                $tid = (int)$rq['document_type_id'];
                if (empty($types[$tid]) || !(int)$types[$tid]['is_active']) continue;
                if (!isset($eff[$tid]) || $ro !== 0) $eff[$tid] = $rq;
            }

            $items = [];
            $mTotal = $mOk = $blocking = $upcoming = 0;
            foreach ($eff as $tid => $rq) {
                $list = $docs[$cid][$tid] ?? [];
                $best = null; $bestState = 'missing'; $bestPri = -1; $ok = false; $expiringDoc = false;
                foreach ($list as $d) {
                    $s = dc_doc_state($d, $today, $warnDate);
                    if ($s === 'verified' || $s === 'expiring') $ok = true;
                    if ($s === 'expiring') $expiringDoc = true;
                    $p = DC_STATE_PRIORITY[$s];
                    if ($p > $bestPri) { $bestPri = $p; $best = $d; $bestState = $s; }
                }
                $nIdx = array_search((string)$rq['needed_by_stage'], DC_STAGE_ORDER, true);
                $nIdx = ($nIdx === false) ? 0 : (int)$nIdx;
                $due  = $aIdx >= 0 && $aIdx >= $nIdx;
                $mand = (int)$rq['is_mandatory'] === 1;
                $outstanding = $mand && !$ok;
                $request = $open[$aid][$tid] ?? null;

                if ($mand) {
                    $mTotal++;
                    if ($ok) $mOk++;
                    if ($outstanding && $due) $blocking++;
                    elseif ($outstanding) $upcoming++;
                }
                $items[] = [
                    'type'        => $types[$tid],
                    'req'         => $rq,
                    'mandatory'   => $mand,
                    'doc'         => $best,
                    'docs'        => $list,
                    'state'       => $bestState,
                    'ok'          => $ok,
                    'renewal'     => $ok && $bestState === 'pending',
                    'expiring'    => $expiringDoc,
                    'due'         => $due,
                    'outstanding' => $outstanding,
                    'request'     => $request,
                    'req_overdue' => $request && !empty($request['due_date']) && $request['due_date'] < $today,
                ];
            }
            usort($items, static function ($a, $b) {
                return ((int)$b['outstanding'] <=> (int)$a['outstanding'])
                    ?: ((int)$b['due'] <=> (int)$a['due'])
                    ?: ((int)$a['type']['sort_order'] <=> (int)$b['type']['sort_order']);
            });

            if ($mTotal === 0)      $state = 'none';
            elseif ($blocking > 0)  $state = 'blocked';
            elseif ($upcoming > 0)  $state = 'on_track';
            else                    $state = 'compliant';

            $out[$aid] = [
                'app' => $app, 'items' => $items, 'm_total' => $mTotal, 'm_ok' => $mOk,
                'blocking' => $blocking, 'upcoming' => $upcoming, 'state' => $state,
                'stage_label' => DC_STAGE_LABELS[(string)$app['status']] ?? rc_label((string)$app['status']),
            ];
        }
        return $out;
    }
}

if (!function_exists('dc_chip')) {
    function dc_chip(string $state): string
    {
        return '<span class="dc-chip dc-chip--' . e($state) . '">' . e(DC_STATE_LABELS[$state] ?? $state) . '</span>';
    }
}

if (!function_exists('dc_expiry_text')) {
    function dc_expiry_text(?string $exp, string $today): string
    {
        if (!$exp) return '';
        $d = dc_days_until($exp, $today);
        if ($d < 0)  return 'Expired ' . dc_fmt_date($exp) . ' (' . abs($d) . ' day' . (abs($d) === 1 ? '' : 's') . ' ago)';
        if ($d === 0) return 'Expires today';
        return 'Expires ' . dc_fmt_date($exp) . ' (in ' . $d . ' day' . ($d === 1 ? '' : 's') . ')';
    }
}

if (!function_exists('dc_back')) {
    function dc_back(string $view = 'apps', int $id = 0, string $extra = ''): string
    {
        if (!in_array($view, DC_VIEWS, true)) $view = 'apps';
        $q = $view === 'apps' ? '' : '?view=' . $view . ($id > 0 ? '&id=' . $id : '');
        return url('recruiter/document_compliance.php' . $q) . $extra;
    }
}

/* ==================================================================
 | Schema + shared state
 * ==================================================================*/

$schemaError = null;
$schemaReady = dc_ensure_schema($conn, $schemaError);
$hasApps     = rc_has_table($conn, 'applications');
$hasOpps     = rc_has_table($conn, 'opportunities');
$ready       = $schemaReady && $hasApps;

$today    = date('Y-m-d');
$now      = date('Y-m-d H:i:s');
$warnDate = date('Y-m-d', strtotime('+' . DC_EXPIRY_WARN_DAYS . ' days'));

if ($ready) {
    try {
        dc_seed_defaults($conn, $recruiterId);
    } catch (Throwable $t) {
        error_log('document_compliance.php seed: ' . $t->getMessage());
    }
}

/* ==================================================================
 | Secure document download (recruiter role only, audited)
 * ==================================================================*/

if ($ready && isset($_GET['download'])) {
    $docId = (int)$_GET['download'];
    $rows  = dc_rows($conn, 'SELECT * FROM dc_documents WHERE id = ?', 'i', [$docId]);
    $d     = $rows[0] ?? null;
    $path  = $d && !empty($d['stored_name']) ? dc_storage_dir() . '/' . basename((string)$d['stored_name']) : '';
    if (!$d || $path === '' || !is_file($path)) {
        http_response_code(404);
        exit('Document file not found.');
    }
    dc_audit($conn, $recruiterId, (int)$d['candidate_id'], null, $docId, 'download', 'Downloaded ' . (string)$d['original_name']);
    $safe = preg_replace('/[^A-Za-z0-9._ -]/', '_', (string)($d['original_name'] ?: 'document'));
    header('Content-Type: ' . ((string)$d['mime_type'] ?: 'application/octet-stream'));
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: attachment; filename="' . $safe . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($path);
    exit;
}

/* ==================================================================
 | POST handling (post → redirect → get)
 * ==================================================================*/

if ($ready && $_SERVER['REQUEST_METHOD'] === 'POST') {

    rc_verify_csrf();

    $action = trim((string)($_POST['action'] ?? ''));
    $rv     = (string)($_POST['rv'] ?? 'apps');
    $rid    = (int)($_POST['rid'] ?? 0);
    $types  = dc_load_types($conn);

    try {

        /* -------------------- Record a received document -------------------- */
        if ($action === 'record_doc') {

            $errors = [];
            $appId  = (int)($_POST['application_id'] ?? 0);
            $typeId = (int)($_POST['document_type_id'] ?? 0);
            $app    = dc_load_apps($conn, $hasOpps, $appId)[0] ?? null;
            $ref    = trim((string)($_POST['reference_number'] ?? ''));
            $issued = dc_date($_POST['issued_date'] ?? '');
            $expiry = dc_date($_POST['expiry_date'] ?? '');
            $notes  = trim((string)($_POST['review_notes'] ?? ''));
            $verify = !empty($_POST['verify_now']);

            if (!$app) $errors[] = 'Application not found.';
            if (empty($types[$typeId]) || !(int)$types[$typeId]['is_active']) $errors[] = 'Please choose a document type.';
            if (trim((string)($_POST['issued_date'] ?? '')) !== '' && !$issued) $errors[] = 'The issue date is not valid.';
            if (trim((string)($_POST['expiry_date'] ?? '')) !== '' && !$expiry) $errors[] = 'The expiry date is not valid.';
            if ($issued && $expiry && $expiry < $issued) $errors[] = 'The expiry date cannot be before the issue date.';
            if (mb_strlen($ref) > 100) $errors[] = 'The reference number is too long (100 characters max).';
            if (mb_strlen($notes) > 2000) $errors[] = 'Notes are too long (2000 characters max).';
            if ($verify && $typeId && !empty($types[$typeId]) && (int)$types[$typeId]['tracks_expiry'] && !$expiry) {
                $errors[] = 'This document type expires, so an expiry date is required to verify it.';
            }
            if ($verify && $expiry && $expiry < $today) $errors[] = 'An expired document cannot be verified.';

            $upErr = '';
            $file  = $errors ? null : dc_store_upload($_FILES['document_file'] ?? [], $upErr);
            if ($upErr !== '') $errors[] = $upErr;

            if ($errors) {
                if (!empty($file['stored'])) @unlink(dc_storage_dir() . '/' . $file['stored']);
                rc_flash('danger', implode(' ', $errors));
            } else {
                $status = $verify ? 'verified' : 'pending';
                $r = dc_run(
                    $conn,
                    'INSERT INTO dc_documents
                        (candidate_id, application_id, document_type_id, original_name, stored_name, mime_type, file_size,
                         reference_number, issued_date, expiry_date, status, source, submitted_at, verified_by, verified_at, review_notes)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'recruiter\', ?, ?, ?, ?)',
                    'iiisssisssssiss',
                    [
                        (int)$app['candidate_id'], $appId, $typeId,
                        $file['original'] ?? null, $file['stored'] ?? null, $file['mime'] ?? null, (int)($file['size'] ?? 0),
                        $ref !== '' ? $ref : null, $issued, $expiry, $status, $now,
                        $verify ? $recruiterId : null, $verify ? $now : null, $notes !== '' ? $notes : null,
                    ]
                );
                if (!$r['ok']) {
                    rc_flash('danger', 'The document could not be saved.');
                } else {
                    // Receipt satisfies any open request for this candidate and document type.
                    dc_run(
                        $conn,
                        "UPDATE dc_requests SET status = 'fulfilled', resolved_at = ?
                         WHERE candidate_id = ? AND document_type_id = ? AND status = 'open'",
                        'sii',
                        [$now, (int)$app['candidate_id'], $typeId]
                    );
                    dc_audit(
                        $conn, $recruiterId, (int)$app['candidate_id'], $appId, $r['id'],
                        $verify ? 'record_verified' : 'record',
                        'Recorded ' . $types[$typeId]['name'] . ($verify ? ' (verified on receipt)' : ' (awaiting verification)')
                    );
                    rc_activity(
                        $conn, $recruiterId, 'document_recorded',
                        'Recorded ' . $types[$typeId]['name'] . ' for ' . dc_name($app),
                        'document_compliance', $r['id']
                    );
                    rc_flash('success', $types[$typeId]['name'] . ' recorded' . ($verify ? ' and verified.' : '; it is now in the verification queue.'));
                }
            }
            header('Location: ' . dc_back($rv, $rid));
            exit;
        }

        /* -------------------- Verify / reject a document -------------------- */
        elseif ($action === 'review_doc') {

            $docId    = (int)($_POST['document_id'] ?? 0);
            $decision = (string)($_POST['decision'] ?? '');
            $notes    = trim((string)($_POST['review_notes'] ?? ''));
            $ref      = trim((string)($_POST['reference_number'] ?? ''));
            $expiry   = dc_date($_POST['expiry_date'] ?? '');
            $doc      = dc_rows($conn, 'SELECT * FROM dc_documents WHERE id = ? AND is_archived = 0', 'i', [$docId])[0] ?? null;
            $errors   = [];

            if (!$doc) $errors[] = 'Document not found.';
            if (!in_array($decision, ['verify', 'reject'], true)) $errors[] = 'Please choose verify or reject.';
            if (trim((string)($_POST['expiry_date'] ?? '')) !== '' && !$expiry) $errors[] = 'The expiry date is not valid.';
            if (mb_strlen($ref) > 100) $errors[] = 'The reference number is too long (100 characters max).';
            if (mb_strlen($notes) > 2000) $errors[] = 'Notes are too long (2000 characters max).';

            if ($doc && !$errors) {
                $type = $types[(int)$doc['document_type_id']] ?? ['name' => 'Document', 'tracks_expiry' => 0];
                if ($decision === 'verify') {
                    if ((int)$type['tracks_expiry'] && !$expiry) $errors[] = 'This document type expires, so an expiry date is required to verify it.';
                    if ($expiry && $expiry < $today) $errors[] = 'An expired document cannot be verified. Reject it and request a current one.';
                    if ($expiry && !empty($doc['issued_date']) && $expiry < $doc['issued_date']) $errors[] = 'The expiry date cannot be before the issue date.';
                } elseif (mb_strlen($notes) < 10) {
                    $errors[] = 'Please give a reason for rejecting the document (at least 10 characters).';
                }
            }

            if ($errors) {
                rc_flash('danger', implode(' ', $errors));
            } else {
                $newStatus = $decision === 'verify' ? 'verified' : 'rejected';
                $r = dc_run(
                    $conn,
                    'UPDATE dc_documents
                     SET status = ?, verified_by = ?, verified_at = ?, review_notes = ?,
                         reference_number = ?, expiry_date = ?
                     WHERE id = ?',
                    'sissssi',
                    [
                        $newStatus, $recruiterId, $now, $notes !== '' ? $notes : null,
                        $ref !== '' ? $ref : ($doc['reference_number'] ?? null),
                        $expiry ?? ($decision === 'verify' ? null : ($doc['expiry_date'] ?? null)),
                        $docId,
                    ]
                );
                if ($r['ok']) {
                    $cid = (int)$doc['candidate_id'];
                    dc_audit(
                        $conn, $recruiterId, $cid, $doc['application_id'] ? (int)$doc['application_id'] : null, $docId,
                        $decision === 'verify' ? 'verify' : 'reject',
                        ($decision === 'verify' ? 'Verified ' : 'Rejected ') . $type['name'] . ' (was ' . $doc['status'] . ')'
                        . ($decision === 'reject' ? ': ' . $notes : '')
                    );
                    rc_activity(
                        $conn, $recruiterId, 'document_' . $newStatus,
                        ucfirst($newStatus) . ' ' . $type['name'] . ' (candidate #' . $cid . ')',
                        'document_compliance', $docId
                    );
                    if ($decision === 'reject') {
                        dc_notify(
                            $conn, $cid, 'Document needs to be resubmitted',
                            'Your ' . $type['name'] . ' could not be accepted: ' . $notes, $docId, 'rejected'
                        );
                    }
                    rc_flash('success', $type['name'] . ($decision === 'verify' ? ' verified.' : ' rejected and the candidate notified.'));
                } else {
                    rc_flash('danger', 'The review could not be saved.');
                }
            }
            header('Location: ' . dc_back($rv, $rid));
            exit;
        }

        /* -------------------- Request outstanding documents -------------------- */
        elseif ($action === 'request_docs') {

            $appId  = (int)($_POST['application_id'] ?? 0);
            $app    = dc_load_apps($conn, $hasOpps, $appId)[0] ?? null;
            $typeIds = array_unique(array_map('intval', (array)($_POST['type_ids'] ?? [])));
            $due    = dc_date($_POST['due_date'] ?? '');
            $note   = trim((string)($_POST['note'] ?? ''));
            $errors = [];

            if (!$app) $errors[] = 'Application not found.';
            if (!$typeIds) $errors[] = 'Please select at least one document.';
            if (trim((string)($_POST['due_date'] ?? '')) !== '' && (!$due || $due < $today)) $errors[] = 'The due date must be today or later.';
            if (mb_strlen($note) > 500) $errors[] = 'The note is too long (500 characters max).';

            if ($errors) {
                rc_flash('danger', implode(' ', $errors));
            } else {
                $cid = (int)$app['candidate_id'];
                $created = 0; $skipped = 0; $names = [];
                foreach ($typeIds as $tid) {
                    if (empty($types[$tid]) || !(int)$types[$tid]['is_active']) continue;
                    $exists = dc_rows(
                        $conn, "SELECT id FROM dc_requests WHERE application_id = ? AND document_type_id = ? AND status = 'open'",
                        'ii', [$appId, $tid]
                    );
                    if ($exists) { $skipped++; continue; }
                    $r = dc_run(
                        $conn,
                        'INSERT INTO dc_requests (application_id, candidate_id, document_type_id, requested_by, due_date, note)
                         VALUES (?, ?, ?, ?, ?, ?)',
                        'iiiiss',
                        [$appId, $cid, $tid, $recruiterId, $due, $note !== '' ? $note : null]
                    );
                    if ($r['ok']) {
                        $created++;
                        $names[] = $types[$tid]['name'];
                        dc_audit($conn, $recruiterId, $cid, $appId, null, 'request', 'Requested ' . $types[$tid]['name'] . ($due ? ' by ' . $due : ''));
                    }
                }
                if ($created > 0) {
                    dc_notify(
                        $conn, $cid, 'Documents requested',
                        'Please provide: ' . implode(', ', $names) . ($due ? '. Due by ' . dc_fmt_date($due) . '.' : '.') . ($note !== '' ? ' ' . $note : ''),
                        $appId, 'request'
                    );
                    rc_activity(
                        $conn, $recruiterId, 'document_requested',
                        'Requested ' . $created . ' document(s) from ' . dc_name($app),
                        'document_compliance', $appId
                    );
                    rc_flash('success', $created . ' document request' . ($created === 1 ? '' : 's') . ' sent'
                        . ($skipped ? ' (' . $skipped . ' already open).' : '.'));
                } else {
                    rc_flash('danger', 'Those documents are already requested and still outstanding.');
                }
            }
            header('Location: ' . dc_back($rv, $rid));
            exit;
        }

        /* -------------------- Remind / cancel a request -------------------- */
        elseif ($action === 'remind_request' || $action === 'cancel_request') {

            $reqId = (int)($_POST['request_id'] ?? 0);
            $rq    = dc_rows($conn, "SELECT * FROM dc_requests WHERE id = ? AND status = 'open'", 'i', [$reqId])[0] ?? null;
            if (!$rq) {
                rc_flash('danger', 'Request not found or already closed.');
            } elseif ($action === 'cancel_request') {
                dc_run($conn, "UPDATE dc_requests SET status = 'cancelled', resolved_at = ? WHERE id = ?", 'si', [$now, $reqId]);
                dc_audit($conn, $recruiterId, (int)$rq['candidate_id'], (int)$rq['application_id'], null, 'request_cancel',
                    'Cancelled request for ' . ($types[(int)$rq['document_type_id']]['name'] ?? 'document'));
                rc_flash('success', 'Request cancelled.');
            } else {
                dc_run($conn, 'UPDATE dc_requests SET reminder_count = reminder_count + 1, last_reminded_at = ? WHERE id = ?', 'si', [$now, $reqId]);
                $tn = $types[(int)$rq['document_type_id']]['name'] ?? 'document';
                dc_notify(
                    $conn, (int)$rq['candidate_id'], 'Reminder: document outstanding',
                    'We are still waiting for your ' . $tn . '.' . (!empty($rq['due_date']) ? ' Due ' . dc_fmt_date($rq['due_date']) . '.' : ''),
                    (int)$rq['application_id'], 'reminder' . (int)$rq['reminder_count']
                );
                dc_audit($conn, $recruiterId, (int)$rq['candidate_id'], (int)$rq['application_id'], null, 'request_remind', 'Reminder sent for ' . $tn);
                rc_flash('success', 'Reminder sent to the candidate.');
            }
            header('Location: ' . dc_back($rv, $rid));
            exit;
        }

        /* -------------------- Archive a wrongly recorded document -------------------- */
        elseif ($action === 'archive_doc') {

            $docId = (int)($_POST['document_id'] ?? 0);
            $doc   = dc_rows($conn, 'SELECT * FROM dc_documents WHERE id = ? AND is_archived = 0', 'i', [$docId])[0] ?? null;
            if (!$doc) {
                rc_flash('danger', 'Document not found.');
            } else {
                dc_run($conn, 'UPDATE dc_documents SET is_archived = 1 WHERE id = ?', 'i', [$docId]);
                dc_audit($conn, $recruiterId, (int)$doc['candidate_id'], null, $docId, 'archive',
                    'Archived ' . ($types[(int)$doc['document_type_id']]['name'] ?? 'document') . ' (history kept)');
                rc_flash('success', 'Document archived. It no longer counts toward compliance.');
            }
            header('Location: ' . dc_back($rv, $rid));
            exit;
        }

        /* -------------------- Document type: save / toggle -------------------- */
        elseif ($action === 'save_type') {

            $tid      = (int)($_POST['type_id'] ?? 0);
            $name     = trim((string)($_POST['name'] ?? ''));
            $category = trim((string)($_POST['category'] ?? 'identity'));
            $tracks   = !empty($_POST['tracks_expiry']) ? 1 : 0;
            $validity = (int)($_POST['validity_months'] ?? 0);
            $errors   = [];

            if ($name === '' || mb_strlen($name) > 120) $errors[] = 'Please enter a document name (120 characters max).';
            if (!in_array($category, ['profile', 'identity', 'qualification', 'screening', 'onboarding'], true)) $errors[] = 'Please choose a category.';
            if ($validity < 0 || $validity > 240) $errors[] = 'Validity must be between 0 and 240 months.';

            if ($errors) {
                rc_flash('danger', implode(' ', $errors));
            } elseif ($tid > 0) {
                if (isset($types[$tid])) {
                    dc_run($conn, 'UPDATE dc_document_types SET name = ?, category = ?, tracks_expiry = ?, validity_months = ? WHERE id = ?',
                        'ssiii', [$name, $category, $tracks, $validity > 0 ? $validity : null, $tid]);
                    dc_audit($conn, $recruiterId, null, null, null, 'type_update', 'Updated document type ' . $name);
                    rc_flash('success', 'Document type updated.');
                } else {
                    rc_flash('danger', 'Document type not found.');
                }
            } else {
                $code = substr(preg_replace('/[^a-z0-9]+/', '_', strtolower($name)), 0, 30) . '_' . substr(bin2hex(random_bytes(3)), 0, 6);
                $r = dc_run($conn, 'INSERT INTO dc_document_types (code, name, category, tracks_expiry, validity_months, sort_order)
                                    VALUES (?, ?, ?, ?, ?, 200)', 'sssii', [$code, $name, $category, $tracks, $validity > 0 ? $validity : null]);
                if ($r['ok']) {
                    dc_audit($conn, $recruiterId, null, null, null, 'type_create', 'Created document type ' . $name);
                    rc_flash('success', 'Document type added. Add it as a requirement below to start monitoring it.');
                } else {
                    rc_flash('danger', 'The document type could not be saved.');
                }
            }
            header('Location: ' . dc_back('setup') . '#types');
            exit;
        }

        elseif ($action === 'toggle_type') {

            $tid = (int)($_POST['type_id'] ?? 0);
            if (isset($types[$tid])) {
                $new = (int)$types[$tid]['is_active'] ? 0 : 1;
                dc_run($conn, 'UPDATE dc_document_types SET is_active = ? WHERE id = ?', 'ii', [$new, $tid]);
                dc_audit($conn, $recruiterId, null, null, null, 'type_toggle', ($new ? 'Activated ' : 'Deactivated ') . $types[$tid]['name']);
                rc_flash('success', $types[$tid]['name'] . ($new ? ' activated.' : ' deactivated; it is no longer monitored. Existing documents are kept.'));
            }
            header('Location: ' . dc_back('setup') . '#types');
            exit;
        }

        /* -------------------- Requirements: add / remove -------------------- */
        elseif ($action === 'save_requirement') {

            $oppId  = (int)($_POST['opportunity_id'] ?? 0);
            $tid    = (int)($_POST['document_type_id'] ?? 0);
            $stage  = (string)($_POST['needed_by_stage'] ?? '');
            $mand   = !empty($_POST['is_mandatory']) ? 1 : 0;
            $errors = [];

            if (empty($types[$tid])) $errors[] = 'Please choose a document type.';
            if (!in_array($stage, DC_STAGE_ORDER, true)) $errors[] = 'Please choose the stage by which it is needed.';
            if ($oppId > 0 && (!$hasOpps || !dc_rows($conn, 'SELECT id FROM opportunities WHERE id = ?', 'i', [$oppId]))) $errors[] = 'Vacancy not found.';

            if ($errors) {
                rc_flash('danger', implode(' ', $errors));
            } else {
                dc_run(
                    $conn,
                    'INSERT INTO dc_requirements (opportunity_id, document_type_id, is_mandatory, needed_by_stage, created_by)
                     VALUES (?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE is_mandatory = VALUES(is_mandatory), needed_by_stage = VALUES(needed_by_stage)',
                    'iiisi', [$oppId, $tid, $mand, $stage, $recruiterId]
                );
                dc_audit($conn, $recruiterId, null, null, null, 'requirement_save',
                    $types[$tid]['name'] . ' needed by ' . (DC_STAGE_LABELS[$stage] ?? $stage) . ($oppId ? ' (vacancy #' . $oppId . ')' : ' (all vacancies)'));
                rc_flash('success', 'Requirement saved.');
            }
            header('Location: ' . dc_back('setup') . '#requirements');
            exit;
        }

        elseif ($action === 'remove_requirement') {

            $reqRowId = (int)($_POST['requirement_id'] ?? 0);
            $r = dc_run($conn, 'DELETE FROM dc_requirements WHERE id = ?', 'i', [$reqRowId]);
            if ($r['rows'] > 0) {
                dc_audit($conn, $recruiterId, null, null, null, 'requirement_remove', 'Removed requirement #' . $reqRowId);
                rc_flash('success', 'Requirement removed.');
            }
            header('Location: ' . dc_back('setup') . '#requirements');
            exit;
        }

        else {
            rc_flash('danger', 'Unknown action.');
            header('Location: ' . dc_back($rv, $rid));
            exit;
        }

    } catch (Throwable $t) {
        error_log('document_compliance.php POST: ' . $t->getMessage());
        rc_flash('danger', 'Something went wrong while saving. Please try again.');
        header('Location: ' . dc_back($rv, $rid));
        exit;
    }
}

/* ==================================================================
 | Page data
 * ==================================================================*/

$view = (string)($_GET['view'] ?? 'apps');
if (!in_array($view, DC_VIEWS, true)) $view = 'apps';
$viewId = (int)($_GET['id'] ?? 0);
if ($view === 'app' && $viewId <= 0) $view = 'apps';

$types      = [];
$evaluated  = [];
$metrics    = ['apps' => 0, 'compliant' => 0, 'blocked' => 0, 'on_track' => 0, 'none' => 0,
               'missing' => 0, 'expired' => 0, 'expiring' => 0, 'rejected' => 0,
               'pending_docs' => 0, 'open_requests' => 0, 'overdue_requests' => 0];
$detail     = null;
$evaluatedList = [];
$activeEval = [];
$queue      = [];
$requests   = [];
$issues     = [];
$auditRows  = [];
$reqRowsAll = [];
$oppOptions = [];

$filters = [
    'q'      => trim((string)($_GET['q'] ?? '')),
    'state'  => (string)($_GET['state'] ?? 'all'),
    'opp'    => (int)($_GET['opp'] ?? 0),
    'issue'  => (string)($_GET['issue'] ?? 'all'),
    'type'   => (int)($_GET['type'] ?? 0),
];
if (!in_array($filters['state'], ['all', 'blocked', 'on_track', 'compliant', 'none'], true)) $filters['state'] = 'all';
if (!in_array($filters['issue'], ['all', 'missing', 'expired', 'expiring', 'rejected', 'pending'], true)) $filters['issue'] = 'all';

if ($ready) {
    $types = dc_load_types($conn);

    if ($view === 'app') {
        $apps = dc_load_apps($conn, $hasOpps, $viewId);
        $evaluated = dc_evaluate($conn, $apps, $types, $today, $warnDate);
        $detail = $evaluated[$viewId] ?? null;
        // Metrics always describe the whole active pipeline.
        $activeApps = dc_load_apps($conn, $hasOpps);
        $activeEval = dc_evaluate($conn, $activeApps, $types, $today, $warnDate);
    } else {
        $activeApps = dc_load_apps($conn, $hasOpps);
        $activeEval = dc_evaluate($conn, $activeApps, $types, $today, $warnDate);
    }

    foreach ($activeEval as $ev) {
        $metrics['apps']++;
        $metrics[$ev['state']]++;
        foreach ($ev['items'] as $it) {
            $issueKey = null;
            if ($it['state'] === 'missing' && $it['mandatory'] && $it['due']) $issueKey = 'missing';
            elseif ($it['state'] === 'expired' && $it['mandatory'])           $issueKey = 'expired';
            elseif ($it['state'] === 'rejected' && $it['mandatory'])          $issueKey = 'rejected';
            elseif ($it['state'] === 'expiring' || $it['expiring'])           $issueKey = 'expiring';
            elseif ($it['state'] === 'pending')                               $issueKey = 'pending';
            if ($issueKey === null) continue;
            if ($issueKey !== 'pending') $metrics[$issueKey]++;
            $issues[] = ['key' => $issueKey, 'ev' => $ev, 'item' => $it];
        }
    }

    $pc = dc_rows($conn, "SELECT COUNT(*) AS n FROM dc_documents WHERE status = 'pending' AND is_archived = 0");
    $metrics['pending_docs'] = (int)($pc[0]['n'] ?? 0);
    $rc = dc_rows($conn, "SELECT COUNT(*) AS n, COALESCE(SUM(due_date IS NOT NULL AND due_date < ?), 0) AS late FROM dc_requests WHERE status = 'open'", 's', [$today]);
    $metrics['open_requests']    = (int)($rc[0]['n'] ?? 0);
    $metrics['overdue_requests'] = (int)($rc[0]['late'] ?? 0);

    // Applications view: filter + sort.
    if ($view === 'apps') {
        $list = [];
        foreach ($activeEval as $ev) {
            $a = $ev['app'];
            if ($filters['state'] !== 'all' && $ev['state'] !== $filters['state']) continue;
            if ($filters['opp'] > 0 && (int)$a['opportunity_id'] !== $filters['opp']) continue;
            if ($filters['q'] !== '') {
                $hay = strtolower(implode(' ', [dc_name($a), (string)$a['email'], (string)$a['application_reference'], (string)$a['opportunity_title']]));
                if (!str_contains($hay, strtolower($filters['q']))) continue;
            }
            $list[] = $ev;
        }
        $rank = ['blocked' => 0, 'on_track' => 1, 'none' => 2, 'compliant' => 3];
        usort($list, static function ($x, $y) use ($rank) {
            return ($rank[$x['state']] <=> $rank[$y['state']]) ?: ($y['blocking'] <=> $x['blocking']);
        });
        $evaluatedList = $list;
    }

    // Issues view: filter.
    if ($view === 'issues') {
        $issues = array_values(array_filter($issues, static function ($row) use ($filters) {
            if ($filters['issue'] !== 'all' && $row['key'] !== $filters['issue']) return false;
            if ($filters['type'] > 0 && (int)$row['item']['type']['id'] !== $filters['type']) return false;
            return true;
        }));
        $sev = ['missing' => 0, 'expired' => 1, 'rejected' => 2, 'expiring' => 3, 'pending' => 4];
        usort($issues, static function ($x, $y) use ($sev) {
            return ($sev[$x['key']] <=> $sev[$y['key']]);
        });
    }

    // Verification queue.
    if ($view === 'queue') {
        $closedMarks = implode(',', array_fill(0, count(DC_CLOSED_STATUSES), '?'));
        $queue = dc_rows(
            $conn,
            "SELECT d.*, t.name AS type_name, t.tracks_expiry, u.first_name, u.last_name, u.email,
                    (SELECT a.id FROM applications a WHERE a.candidate_id = d.candidate_id
                        AND a.status NOT IN ($closedMarks) ORDER BY a.id DESC LIMIT 1) AS app_id
             FROM dc_documents d
             JOIN dc_document_types t ON t.id = d.document_type_id
             LEFT JOIN users u ON u.id = d.candidate_id
             WHERE d.is_archived = 0 AND d.status = 'pending'
             ORDER BY d.submitted_at ASC
             LIMIT 300",
            str_repeat('s', count(DC_CLOSED_STATUSES)), DC_CLOSED_STATUSES
        );
    }

    // Outstanding requests.
    if ($view === 'requests') {
        $requests = dc_rows(
            $conn,
            "SELECT r.*, t.name AS type_name, u.first_name, u.last_name, u.email, a.application_reference
             FROM dc_requests r
             JOIN dc_document_types t ON t.id = r.document_type_id
             LEFT JOIN users u ON u.id = r.candidate_id
             LEFT JOIN applications a ON a.id = r.application_id
             WHERE r.status = 'open'
             ORDER BY (r.due_date IS NULL), r.due_date ASC, r.created_at ASC
             LIMIT 300"
        );
    }

    if ($view === 'setup') {
        $reqRowsAll = dc_rows(
            $conn,
            'SELECT r.*, t.name AS type_name, t.is_active, ' . ($hasOpps ? 'o.title AS opp_title' : "'' AS opp_title") . '
             FROM dc_requirements r
             JOIN dc_document_types t ON t.id = r.document_type_id
             ' . ($hasOpps ? 'LEFT JOIN opportunities o ON o.id = r.opportunity_id' : '') . '
             ORDER BY r.opportunity_id, t.sort_order'
        );
    }

    if ($view === 'audit') {
        $auditRows = dc_rows(
            $conn,
            "SELECT l.*, u.first_name AS rf, u.last_name AS rl, c.first_name AS cf, c.last_name AS cl
             FROM dc_audit l
             LEFT JOIN users u ON u.id = l.recruiter_id
             LEFT JOIN users c ON c.id = l.candidate_id
             ORDER BY l.id DESC LIMIT 200"
        );
    }

    if ($hasOpps && in_array($view, ['apps', 'setup'], true)) {
        $oppOptions = dc_rows($conn, 'SELECT id, title FROM opportunities ORDER BY title LIMIT 500');
    }
}

$csrf = rc_csrf();
$self = url('recruiter/document_compliance.php');

require __DIR__ . '/_layout_start.php';
?>
<style>
.dc-hero-actions{display:flex;gap:10px;flex-wrap:wrap}
.dc-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-bottom:18px}
.dc-stat{padding:16px 18px;border-radius:16px;background:rgba(127,127,127,.08);border:1px solid rgba(127,127,127,.18);color:inherit;text-decoration:none;display:block}
.dc-stat strong{display:block;font-size:26px;line-height:1}
.dc-stat span{display:block;margin-top:7px;font-size:13px;font-weight:600}
.dc-stat small{display:block;margin-top:4px;font-size:11px;opacity:.6}
.dc-stat--bad strong{color:#dc2626}.dc-stat--warn strong{color:#d97706}.dc-stat--good strong{color:#059669}
.dc-tabs{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:18px;border-bottom:1px solid rgba(127,127,127,.2)}
.dc-tab{padding:10px 14px;border-radius:10px 10px 0 0;font-size:14px;font-weight:600;color:inherit;text-decoration:none;opacity:.7;border-bottom:3px solid transparent}
.dc-tab:hover{opacity:1}.dc-tab.is-active{opacity:1;border-bottom-color:#2454d8}
.dc-tab em{font-style:normal;font-size:11px;font-weight:700;margin-left:6px;padding:1px 7px;border-radius:999px;background:rgba(127,127,127,.18)}
.dc-tab em.is-alert{background:#dc2626;color:#fff}
.dc-toolbar{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;margin-bottom:16px}
.dc-toolbar label,.dc-field label{display:flex;flex-direction:column;gap:6px;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;opacity:.85}
.dc-input,.dc-select,.dc-textarea{box-sizing:border-box;padding:9px 11px;border-radius:10px;border:1px solid rgba(127,127,127,.35);background:transparent;color:inherit;font:inherit;min-width:180px;font-size:14px;font-weight:400;text-transform:none;letter-spacing:0}
.dc-textarea{width:100%;min-height:80px;resize:vertical}
.dc-select option{color:#172b4d}
.dc-cell small{display:block;opacity:.65;margin-top:3px;font-size:12px}
.dc-chip{display:inline-block;padding:3px 10px;border-radius:999px;font-size:11px;font-weight:700;white-space:nowrap}
.dc-chip--verified,.dc-chip--compliant{background:rgba(5,150,105,.15);color:#047857}
.dc-chip--pending,.dc-chip--on_track{background:rgba(37,99,235,.14);color:#1d4ed8}
.dc-chip--expiring{background:rgba(217,119,6,.18);color:#b45309}
.dc-chip--rejected,.dc-chip--expired,.dc-chip--blocked{background:rgba(220,38,38,.14);color:#b91c1c}
.dc-chip--missing{background:rgba(127,127,127,.2)}
.dc-chip--none{background:rgba(127,127,127,.14)}
:is([data-theme="dark"],[data-bs-theme="dark"],.dark-mode,.dark,.theme-dark) .dc-chip--verified,:is([data-theme="dark"],[data-bs-theme="dark"],.dark-mode,.dark,.theme-dark) .dc-chip--compliant{color:#6ee7b7}
:is([data-theme="dark"],[data-bs-theme="dark"],.dark-mode,.dark,.theme-dark) .dc-chip--pending,:is([data-theme="dark"],[data-bs-theme="dark"],.dark-mode,.dark,.theme-dark) .dc-chip--on_track{color:#93b4ff}
:is([data-theme="dark"],[data-bs-theme="dark"],.dark-mode,.dark,.theme-dark) .dc-chip--expiring{color:#fcd34d}
:is([data-theme="dark"],[data-bs-theme="dark"],.dark-mode,.dark,.theme-dark) .dc-chip--rejected,:is([data-theme="dark"],[data-bs-theme="dark"],.dark-mode,.dark,.theme-dark) .dc-chip--expired,:is([data-theme="dark"],[data-bs-theme="dark"],.dark-mode,.dark,.theme-dark) .dc-chip--blocked{color:#fca5a5}
.dc-bar{height:8px;border-radius:999px;background:rgba(127,127,127,.2);overflow:hidden;min-width:110px}
.dc-bar i{display:block;height:100%;background:#059669;border-radius:999px}
.dc-bar--bad i{background:#dc2626}.dc-bar--mid i{background:#d97706}
.dc-chips{display:flex;flex-wrap:wrap;gap:5px;max-width:360px}
.dc-actions{display:flex;flex-wrap:wrap;gap:6px}
.dc-late{color:#dc2626;font-weight:700}
.dc-muted{opacity:.65;font-size:12px}
.dc-note{margin-top:14px;font-size:12px;opacity:.65}
.dc-hist{margin-top:8px;font-size:12px}
.dc-hist summary{cursor:pointer;opacity:.75}
.dc-hist ul{margin:6px 0 0;padding:0;list-style:none}
.dc-hist li{display:flex;gap:8px;flex-wrap:wrap;align-items:center;padding:5px 0;border-top:1px solid rgba(127,127,127,.15)}
.dc-summary{display:flex;flex-wrap:wrap;gap:24px;align-items:center;margin-bottom:18px}
.dc-summary div{min-width:120px}.dc-summary strong{display:block;font-size:18px}.dc-summary span{font-size:12px;opacity:.65}
.dc-form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.dc-field{display:flex;flex-direction:column;gap:6px}
.dc-field .dc-input,.dc-field .dc-select{width:100%;min-width:0}
.dc-field--full{grid-column:1/-1}
.dc-check{display:flex;gap:8px;align-items:flex-start;font-size:14px;font-weight:400;text-transform:none;letter-spacing:0}
.dc-checklist{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6px 14px;max-height:220px;overflow:auto;padding:4px}
.dialog-dc{border:1px solid rgba(127,127,127,.3);border-radius:18px;padding:0;width:min(560px,calc(100vw - 28px));background:#fff;color:#172b4d;box-shadow:0 24px 80px rgba(15,23,42,.35)}
.dialog-dc::backdrop{background:rgba(15,23,42,.55)}
:is([data-theme="dark"],[data-bs-theme="dark"],.dark-mode,.dark,.theme-dark) .dialog-dc{background:#111827;color:#f8fafc;color-scheme:dark}
.dialog-dc form{padding:22px}
.dialog-dc h3{margin:0 0 4px;font-size:18px}
.dialog-dc .dc-sub{margin:0 0 16px;font-size:13px;opacity:.7}
.dialog-dc .dc-foot{display:flex;justify-content:flex-end;gap:8px;margin-top:18px}
.dc-radio{display:flex;gap:18px;margin-bottom:14px}
.dc-radio label{display:flex;gap:6px;align-items:center;font-size:14px;font-weight:600;text-transform:none;letter-spacing:0;opacity:1}
.dc-compact{display:inline}
@media(max-width:1000px){.dc-stats{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:560px){.dc-stats,.dc-form-grid,.dc-checklist{grid-template-columns:1fr}}
</style>

<section class="rc-hero">
    <div>
        <span class="rc-eyebrow"><i class="fas fa-file-shield"></i> Compliance</span>
        <h2>Candidate Document Compliance &amp; Verification</h2>
        <p>Monitor document submissions, verify required documentation, catch missing or expired documents and track what is still outstanding at every stage of the recruitment process.</p>
    </div>
    <div class="rc-hero__actions dc-hero-actions">
        <?php if ($ready): ?>
            <button type="button" class="rc-btn rc-btn--glass" data-dc-open="dcRecordModal"><i class="fas fa-plus"></i> Record document</button>
        <?php endif; ?>
        <a class="rc-btn rc-btn--glass" href="<?= e(url('recruiter/dashboard.php')) ?>"><i class="fas fa-arrow-left"></i> Dashboard</a>
    </div>
</section>

<?php if (!$ready): ?>
    <div class="rc-card rc-space"><div class="rc-card__body"><div class="rc-empty">
        <?php if (!$hasApps): ?>
            <strong>Applications table not found.</strong>
            <span>This module needs the existing <code>applications</code> table. Apply the project's application migration first.</span>
        <?php else: ?>
            <strong>The compliance tables could not be created.</strong>
            <span>Check that the database user may create tables, then reload this page.<?= $schemaError ? ' (' . e($schemaError) . ')' : '' ?></span>
        <?php endif; ?>
    </div></div></div>
<?php else: ?>

<section class="dc-stats" aria-label="Compliance summary">
    <a class="dc-stat dc-stat--bad" href="<?= e($self) ?>?state=blocked"><strong><?= number_format($metrics['blocked']) ?></strong><span>Action needed</span><small>Required documents outstanding for the current stage</small></a>
    <a class="dc-stat" href="<?= e($self) ?>?view=queue"><strong><?= number_format($metrics['pending_docs']) ?></strong><span>Awaiting verification</span><small>Submitted, not yet reviewed</small></a>
    <a class="dc-stat dc-stat--bad" href="<?= e($self) ?>?view=issues&amp;issue=missing"><strong><?= number_format($metrics['missing']) ?></strong><span>Missing documents</span><small>Required now, none on file</small></a>
    <a class="dc-stat dc-stat--bad" href="<?= e($self) ?>?view=issues&amp;issue=expired"><strong><?= number_format($metrics['expired']) ?></strong><span>Expired documents</span><small>Past their expiry date</small></a>
    <a class="dc-stat dc-stat--warn" href="<?= e($self) ?>?view=issues&amp;issue=expiring"><strong><?= number_format($metrics['expiring']) ?></strong><span>Expiring in <?= DC_EXPIRY_WARN_DAYS ?> days</span><small>Renewal needed soon</small></a>
    <a class="dc-stat dc-stat--warn" href="<?= e($self) ?>?view=requests"><strong><?= number_format($metrics['open_requests']) ?></strong><span>Open requests</span><small><?= number_format($metrics['overdue_requests']) ?> overdue</small></a>
    <a class="dc-stat dc-stat--good" href="<?= e($self) ?>?state=compliant"><strong><?= number_format($metrics['compliant']) ?></strong><span>Fully compliant</span><small>All required documents verified</small></a>
    <a class="dc-stat" href="<?= e($self) ?>"><strong><?= number_format($metrics['apps']) ?></strong><span>Applications monitored</span><small>Active pipeline records</small></a>
</section>

<nav class="dc-tabs" aria-label="Compliance sections">
    <?php
    $tabs = [
        'apps'     => ['Applications', 0, false],
        'queue'    => ['Verification queue', $metrics['pending_docs'], false],
        'issues'   => ['Missing / expired', $metrics['missing'] + $metrics['expired'] + $metrics['rejected'], true],
        'requests' => ['Outstanding requests', $metrics['open_requests'], $metrics['overdue_requests'] > 0],
        'setup'    => ['Requirements', 0, false],
        'audit'    => ['Audit trail', 0, false],
    ];
    foreach ($tabs as $key => [$label, $count, $alert]):
        $active = $view === $key || ($key === 'apps' && $view === 'app');
    ?>
        <a class="dc-tab <?= $active ? 'is-active' : '' ?>" href="<?= e(dc_back($key)) ?>"><?= e($label) ?><?php if ($count > 0): ?><em class="<?= $alert ? 'is-alert' : '' ?>"><?= number_format($count) ?></em><?php endif; ?></a>
    <?php endforeach; ?>
</nav>

<?php /* ============================ APPLICATIONS ============================ */ ?>
<?php if ($view === 'apps'): ?>
<section class="rc-card">
    <div class="rc-card__body">
        <form class="dc-toolbar" method="get" action="<?= e($self) ?>">
            <label>Search<input class="dc-input" type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Name, email, reference, vacancy"></label>
            <label>Compliance
                <select class="dc-select" name="state">
                    <?php foreach (['all' => 'All', 'blocked' => 'Action needed', 'on_track' => 'On track (more needed later)', 'compliant' => 'Fully compliant', 'none' => 'No requirements'] as $k => $l): ?>
                        <option value="<?= e($k) ?>" <?= $filters['state'] === $k ? 'selected' : '' ?>><?= e($l) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <?php if ($oppOptions): ?>
            <label>Vacancy
                <select class="dc-select" name="opp">
                    <option value="0">All vacancies</option>
                    <?php foreach ($oppOptions as $o): ?>
                        <option value="<?= (int)$o['id'] ?>" <?= $filters['opp'] === (int)$o['id'] ? 'selected' : '' ?>><?= e((string)$o['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <?php endif; ?>
            <button class="rc-btn rc-btn--secondary" type="submit"><i class="fas fa-filter"></i> Apply</button>
            <a class="rc-btn rc-btn--secondary" href="<?= e($self) ?>">Reset</a>
        </form>

        <?php if (!$evaluatedList): ?>
            <div class="rc-empty"><i class="fas fa-folder-open"></i><strong>No applications match this view</strong><span>Try another filter, or check that requirements are configured.</span></div>
        <?php else: ?>
        <div class="rc-table-wrap">
            <table class="rc-table">
                <thead><tr><th>Candidate</th><th>Vacancy / stage</th><th>Verified</th><th>Status</th><th>Outstanding</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach (array_slice($evaluatedList, 0, 300) as $ev):
                    $a = $ev['app'];
                    $pct = $ev['m_total'] > 0 ? (int)round($ev['m_ok'] / $ev['m_total'] * 100) : 0;
                    $barCls = $ev['state'] === 'blocked' ? 'dc-bar--bad' : ($pct < 100 ? 'dc-bar--mid' : '');
                    $shown = 0;
                ?>
                    <tr>
                        <td class="dc-cell"><strong><?= e(dc_name($a)) ?></strong><small><?= e((string)($a['application_reference'] ?: 'Application #' . $a['id'])) ?></small><small><?= e((string)$a['email']) ?></small></td>
                        <td class="dc-cell"><?= e((string)($a['opportunity_title'] ?: 'Vacancy unavailable')) ?><small><?= e($ev['stage_label']) ?></small></td>
                        <td class="dc-cell">
                            <?php if ($ev['m_total'] > 0): ?>
                                <div class="dc-bar <?= e($barCls) ?>"><i style="width:<?= $pct ?>%"></i></div>
                                <small><?= (int)$ev['m_ok'] ?> of <?= (int)$ev['m_total'] ?> required</small>
                            <?php else: ?><span class="dc-muted">—</span><?php endif; ?>
                        </td>
                        <td><?php
                            $lbl = ['blocked' => 'Action needed', 'on_track' => 'On track', 'compliant' => 'Compliant', 'none' => 'No requirements'][$ev['state']];
                            echo '<span class="dc-chip dc-chip--' . e($ev['state']) . '">' . e($lbl) . '</span>';
                        ?></td>
                        <td>
                            <div class="dc-chips">
                            <?php foreach ($ev['items'] as $it):
                                if (!$it['outstanding'] || !$it['due']) continue;
                                if (++$shown > 4) break; ?>
                                <span class="dc-chip dc-chip--<?= e($it['state']) ?>" title="<?= e($it['type']['name']) ?>"><?= e($it['type']['name']) ?> · <?= e(DC_STATE_LABELS[$it['state']]) ?></span>
                            <?php endforeach; ?>
                            <?php if ($ev['blocking'] > 4): ?><span class="dc-muted">+<?= (int)($ev['blocking'] - 4) ?> more</span><?php endif; ?>
                            <?php if ($ev['blocking'] === 0): ?><span class="dc-muted"><?= $ev['upcoming'] > 0 ? (int)$ev['upcoming'] . ' needed at a later stage' : 'Nothing outstanding' ?></span><?php endif; ?>
                            </div>
                        </td>
                        <td><div class="dc-actions"><a class="rc-btn rc-btn--primary rc-btn--small" href="<?= e(dc_back('app', (int)$a['id'])) ?>">Review</a></div></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (count($evaluatedList) > 300): ?><p class="dc-note">Showing the first 300 of <?= number_format(count($evaluatedList)) ?> applications. Narrow the filters to see the rest.</p><?php endif; ?>
        <?php endif; ?>
        <p class="dc-note">"Action needed" means a mandatory document is missing, rejected, expired or unverified and the application has reached the stage by which it is required. Documents belong to the candidate, so one verified document counts for all of their applications.</p>
    </div>
</section>
<?php endif; ?>

<?php /* ============================ APPLICATION DETAIL ============================ */ ?>
<?php if ($view === 'app'): ?>
<?php if (!$detail): ?>
    <div class="rc-card"><div class="rc-card__body"><div class="rc-empty"><strong>Application not found</strong><a class="rc-btn rc-btn--secondary" href="<?= e($self) ?>">Back to applications</a></div></div></div>
<?php else:
    $a = $detail['app'];
    $outstandingIds = [];
    foreach ($detail['items'] as $it) if ($it['outstanding'] && !$it['request']) $outstandingIds[] = (int)$it['type']['id'];
?>
<section class="rc-card">
    <div class="rc-card__body">
        <div class="dc-summary">
            <div><strong><?= e(dc_name($a)) ?></strong><span><?= e((string)$a['email']) ?></span></div>
            <div><strong><?= e((string)($a['opportunity_title'] ?: 'Vacancy unavailable')) ?></strong><span><?= e((string)($a['application_reference'] ?: 'Application #' . $a['id'])) ?></span></div>
            <div><strong><?= e($detail['stage_label']) ?></strong><span>Current stage</span></div>
            <div><strong><?= (int)$detail['m_ok'] ?> / <?= (int)$detail['m_total'] ?></strong><span>Required documents verified</span></div>
            <div><?php $lbl = ['blocked' => 'Action needed', 'on_track' => 'On track', 'compliant' => 'Compliant', 'none' => 'No requirements'][$detail['state']]; ?><span class="dc-chip dc-chip--<?= e($detail['state']) ?>"><?= e($lbl) ?></span></div>
            <div class="dc-actions">
                <?php if ($outstandingIds): ?>
                    <button type="button" class="rc-btn rc-btn--primary rc-btn--small" data-dc-open="dcRequestModal"
                            data-fill-application_id="<?= (int)$a['id'] ?>" data-fill-who="<?= e(dc_name($a)) ?>" data-types="<?= e(implode(',', $outstandingIds)) ?>">
                        <i class="fas fa-paper-plane"></i> Request outstanding (<?= count($outstandingIds) ?>)
                    </button>
                <?php endif; ?>
                <?php if ((int)$a['candidate_id'] > 0): ?><a class="rc-btn rc-btn--secondary rc-btn--small" href="<?= e(url('recruiter/candidate_view.php?id=' . (int)$a['candidate_id'])) ?>">View candidate</a><?php endif; ?>
                <a class="rc-btn rc-btn--secondary rc-btn--small" href="<?= e($self) ?>">Back</a>
            </div>
        </div>

        <?php if (in_array((string)$a['status'], DC_CLOSED_STATUSES, true)): ?>
            <p class="dc-note" style="margin:0 0 14px"><strong>This application is closed</strong> (<?= e(rc_label((string)$a['status'])) ?>), so it is not counted in the pipeline totals.</p>
        <?php endif; ?>

        <?php if (!$detail['items']): ?>
            <div class="rc-empty"><i class="fas fa-list-check"></i><strong>No document requirements apply to this vacancy</strong><span>Add requirements under the Requirements tab.</span></div>
        <?php else: ?>
        <div class="rc-table-wrap">
            <table class="rc-table">
                <thead><tr><th>Required document</th><th>Needed by</th><th>Status</th><th>Document details</th><th>Request</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach ($detail['items'] as $it):
                    $t = $it['type']; $d = $it['doc']; $tid = (int)$t['id'];
                    $fill = static function (array $d, array $t, string $name, int $appId) use ($self) {
                        return 'data-fill-document_id="' . (int)$d['id'] . '"'
                            . ' data-fill-who="' . e($name) . '"'
                            . ' data-fill-type_name="' . e($t['name']) . '"'
                            . ' data-fill-reference_number="' . e((string)$d['reference_number']) . '"'
                            . ' data-fill-expiry_date="' . e((string)$d['expiry_date']) . '"'
                            . ' data-fill-review_notes=""'
                            . ' data-fill-file="' . (!empty($d['stored_name']) ? e($self . '?download=' . (int)$d['id']) : '') . '"'
                            . ' data-tracks="' . (int)$t['tracks_expiry'] . '"';
                    };
                ?>
                    <tr>
                        <td class="dc-cell"><strong><?= e($t['name']) ?></strong><small><?= $it['mandatory'] ? 'Mandatory' : 'Optional' ?> · <?= e(rc_label((string)$t['category'])) ?></small></td>
                        <td class="dc-cell"><?= e(DC_STAGE_LABELS[(string)$it['req']['needed_by_stage']] ?? '') ?><small><?= $it['due'] ? '<span class="dc-late">Due now</span>' : 'Later stage' ?></small></td>
                        <td><?= dc_chip($it['state']) ?><?php if ($it['renewal']): ?><small class="dc-muted" style="display:block;margin-top:4px">Renewal awaiting verification</small><?php endif; ?></td>
                        <td class="dc-cell">
                            <?php if ($d): ?>
                                <?= e((string)($d['original_name'] ?: 'Recorded without a file')) ?>
                                <?php if (!empty($d['reference_number'])): ?><small>Ref: <?= e((string)$d['reference_number']) ?></small><?php endif; ?>
                                <?php if (!empty($d['expiry_date'])): ?><small class="<?= $it['state'] === 'expired' ? 'dc-late' : '' ?>"><?= e(dc_expiry_text((string)$d['expiry_date'], $today)) ?></small><?php endif; ?>
                                <small>Submitted <?= e(dc_fmt_date((string)$d['submitted_at'])) ?><?= !empty($d['verified_at']) && $d['status'] !== 'pending' ? ' · reviewed ' . e(dc_fmt_date((string)$d['verified_at'])) : '' ?></small>
                                <?php if ($d['status'] === 'rejected' && !empty($d['review_notes'])): ?><small class="dc-late">Reason: <?= e((string)$d['review_notes']) ?></small><?php endif; ?>
                            <?php else: ?><span class="dc-muted">Nothing on file</span><?php endif; ?>
                            <?php if (count($it['docs']) > 1): ?>
                                <details class="dc-hist"><summary>History (<?= count($it['docs']) ?>)</summary><ul>
                                <?php foreach ($it['docs'] as $h): $hs = dc_doc_state($h, $today, $warnDate); ?>
                                    <li><?= dc_chip($hs) ?><span><?= e(dc_fmt_date((string)$h['submitted_at'])) ?></span><span class="dc-muted"><?= e((string)($h['original_name'] ?: 'no file')) ?></span>
                                    <button type="button" class="rc-btn rc-btn--secondary rc-btn--small" data-dc-open="dcReviewModal" <?= $fill($h, $t, dc_name($a), (int)$a['id']) ?>>Review</button></li>
                                <?php endforeach; ?>
                                </ul></details>
                            <?php endif; ?>
                        </td>
                        <td class="dc-cell">
                            <?php if ($it['request']): ?>
                                <span class="<?= $it['req_overdue'] ? 'dc-late' : '' ?>">Requested <?= e(dc_fmt_date((string)$it['request']['created_at'])) ?></span>
                                <small><?= !empty($it['request']['due_date']) ? 'Due ' . e(dc_fmt_date((string)$it['request']['due_date'])) . ($it['req_overdue'] ? ' — overdue' : '') : 'No due date' ?></small>
                            <?php else: ?><span class="dc-muted">—</span><?php endif; ?>
                        </td>
                        <td>
                            <div class="dc-actions">
                                <?php if ($d): ?>
                                    <?php if (!empty($d['stored_name'])): ?><a class="rc-btn rc-btn--secondary rc-btn--small" href="<?= e($self . '?download=' . (int)$d['id']) ?>"><i class="fas fa-download"></i></a><?php endif; ?>
                                    <button type="button" class="rc-btn rc-btn--primary rc-btn--small" data-dc-open="dcReviewModal" <?= $fill($d, $t, dc_name($a), (int)$a['id']) ?>><?= $d['status'] === 'pending' ? 'Verify' : 'Re-review' ?></button>
                                <?php endif; ?>
                                <button type="button" class="rc-btn rc-btn--secondary rc-btn--small" data-dc-open="dcRecordModal"
                                        data-fill-application_id="<?= (int)$a['id'] ?>" data-fill-document_type_id="<?= $tid ?>"><?= $d ? 'Add new' : 'Record' ?></button>
                                <?php if (!$it['ok'] && !$it['request']): ?>
                                    <button type="button" class="rc-btn rc-btn--secondary rc-btn--small" data-dc-open="dcRequestModal"
                                            data-fill-application_id="<?= (int)$a['id'] ?>" data-fill-who="<?= e(dc_name($a)) ?>" data-types="<?= $tid ?>">Request</button>
                                <?php endif; ?>
                                <?php if ($it['request']): ?>
                                    <form method="post" class="dc-compact"><input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="remind_request"><input type="hidden" name="request_id" value="<?= (int)$it['request']['id'] ?>"><input type="hidden" name="rv" value="app"><input type="hidden" name="rid" value="<?= (int)$a['id'] ?>"><button class="rc-btn rc-btn--secondary rc-btn--small" type="submit">Remind</button></form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>
<?php endif; ?>

<?php /* ============================ VERIFICATION QUEUE ============================ */ ?>
<?php if ($view === 'queue'): ?>
<section class="rc-card"><div class="rc-card__body">
    <?php if (!$queue): ?>
        <div class="rc-empty"><i class="fas fa-circle-check"></i><strong>Nothing waiting for verification</strong><span>Newly submitted documents appear here, oldest first.</span></div>
    <?php else: ?>
    <div class="rc-table-wrap"><table class="rc-table">
        <thead><tr><th>Candidate</th><th>Document</th><th>Details</th><th>Waiting</th><th>Actions</th></tr></thead><tbody>
        <?php foreach ($queue as $q):
            $wait = max(0, (int)floor((time() - strtotime((string)$q['submitted_at'])) / 86400));
            $expired = !empty($q['expiry_date']) && $q['expiry_date'] < $today;
        ?>
            <tr>
                <td class="dc-cell"><strong><?= e(dc_name($q)) ?></strong><small><?= e((string)$q['email']) ?></small></td>
                <td class="dc-cell"><strong><?= e((string)$q['type_name']) ?></strong><small><?= e((string)($q['original_name'] ?: 'Recorded without a file')) ?></small></td>
                <td class="dc-cell">
                    <?php if (!empty($q['reference_number'])): ?>Ref: <?= e((string)$q['reference_number']) ?><?php endif; ?>
                    <?php if (!empty($q['expiry_date'])): ?><small class="<?= $expired ? 'dc-late' : '' ?>"><?= e(dc_expiry_text((string)$q['expiry_date'], $today)) ?></small><?php endif; ?>
                    <small>Source: <?= e(rc_label((string)$q['source'])) ?></small>
                </td>
                <td class="dc-cell"><span class="<?= $wait >= 3 ? 'dc-late' : '' ?>"><?= $wait ?> day<?= $wait === 1 ? '' : 's' ?></span><small><?= e(dc_fmt_date((string)$q['submitted_at'])) ?></small></td>
                <td><div class="dc-actions">
                    <?php if (!empty($q['stored_name'])): ?><a class="rc-btn rc-btn--secondary rc-btn--small" href="<?= e($self . '?download=' . (int)$q['id']) ?>"><i class="fas fa-download"></i> File</a><?php endif; ?>
                    <button type="button" class="rc-btn rc-btn--primary rc-btn--small" data-dc-open="dcReviewModal"
                        data-fill-document_id="<?= (int)$q['id'] ?>" data-fill-who="<?= e(dc_name($q)) ?>" data-fill-type_name="<?= e((string)$q['type_name']) ?>"
                        data-fill-reference_number="<?= e((string)$q['reference_number']) ?>" data-fill-expiry_date="<?= e((string)$q['expiry_date']) ?>"
                        data-fill-review_notes="" data-fill-file="<?= !empty($q['stored_name']) ? e($self . '?download=' . (int)$q['id']) : '' ?>"
                        data-tracks="<?= (int)$q['tracks_expiry'] ?>">Review</button>
                    <?php if (!empty($q['app_id'])): ?><a class="rc-btn rc-btn--secondary rc-btn--small" href="<?= e(dc_back('app', (int)$q['app_id'])) ?>">Application</a><?php endif; ?>
                </div></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
</div></section>
<?php endif; ?>

<?php /* ============================ MISSING / EXPIRED ============================ */ ?>
<?php if ($view === 'issues'): ?>
<section class="rc-card"><div class="rc-card__body">
    <form class="dc-toolbar" method="get" action="<?= e($self) ?>">
        <input type="hidden" name="view" value="issues">
        <label>Issue
            <select class="dc-select" name="issue">
                <?php foreach (['all' => 'All issues', 'missing' => 'Missing (required now)', 'expired' => 'Expired', 'rejected' => 'Rejected', 'expiring' => 'Expiring soon', 'pending' => 'Awaiting verification'] as $k => $l): ?>
                    <option value="<?= e($k) ?>" <?= $filters['issue'] === $k ? 'selected' : '' ?>><?= e($l) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Document type
            <select class="dc-select" name="type">
                <option value="0">All types</option>
                <?php foreach ($types as $t): ?><option value="<?= (int)$t['id'] ?>" <?= $filters['type'] === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option><?php endforeach; ?>
            </select>
        </label>
        <button class="rc-btn rc-btn--secondary" type="submit"><i class="fas fa-filter"></i> Apply</button>
        <a class="rc-btn rc-btn--secondary" href="<?= e(dc_back('issues')) ?>">Reset</a>
    </form>
    <?php if (!$issues): ?>
        <div class="rc-empty"><i class="fas fa-circle-check"></i><strong>No document issues in this view</strong><span>Missing, expired, rejected and expiring documents appear here.</span></div>
    <?php else: ?>
    <div class="rc-table-wrap"><table class="rc-table">
        <thead><tr><th>Candidate</th><th>Vacancy / stage</th><th>Document</th><th>Issue</th><th>Detail</th><th>Actions</th></tr></thead><tbody>
        <?php foreach (array_slice($issues, 0, 400) as $row):
            $a = $row['ev']['app']; $it = $row['item']; $d = $it['doc']; $tid = (int)$it['type']['id'];
        ?>
            <tr>
                <td class="dc-cell"><strong><?= e(dc_name($a)) ?></strong><small><?= e((string)$a['email']) ?></small></td>
                <td class="dc-cell"><?= e((string)($a['opportunity_title'] ?: '—')) ?><small><?= e($row['ev']['stage_label']) ?></small></td>
                <td class="dc-cell"><strong><?= e($it['type']['name']) ?></strong><small><?= $it['mandatory'] ? 'Mandatory' : 'Optional' ?></small></td>
                <td><?= $row['key'] === 'expiring' && $it['state'] !== 'expiring' ? dc_chip('expiring') : dc_chip($row['key'] === 'pending' ? 'pending' : $row['key']) ?></td>
                <td class="dc-cell">
                    <?php if ($row['key'] === 'missing'): ?>Required from "<?= e(DC_STAGE_LABELS[(string)$it['req']['needed_by_stage']] ?? '') ?>"
                    <?php elseif ($d && !empty($d['expiry_date'])): ?><?= e(dc_expiry_text((string)$d['expiry_date'], $today)) ?>
                    <?php elseif ($row['key'] === 'rejected' && $d): ?><?= e((string)$d['review_notes']) ?>
                    <?php endif; ?>
                    <?php if ($it['request']): ?><small class="<?= $it['req_overdue'] ? 'dc-late' : '' ?>">Requested<?= !empty($it['request']['due_date']) ? ', due ' . e(dc_fmt_date((string)$it['request']['due_date'])) : '' ?></small><?php endif; ?>
                </td>
                <td><div class="dc-actions">
                    <a class="rc-btn rc-btn--primary rc-btn--small" href="<?= e(dc_back('app', (int)$a['id'])) ?>">Open</a>
                    <?php if (!$it['request'] && in_array($row['key'], ['missing', 'expired', 'rejected', 'expiring'], true)): ?>
                        <button type="button" class="rc-btn rc-btn--secondary rc-btn--small" data-dc-open="dcRequestModal"
                                data-fill-application_id="<?= (int)$a['id'] ?>" data-fill-who="<?= e(dc_name($a)) ?>" data-types="<?= $tid ?>" data-rv="issues">Request</button>
                    <?php endif; ?>
                </div></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
    <p class="dc-note">Documents that are required later in the process are not flagged as missing until the application reaches that stage. Expired and rejected documents are always flagged.</p>
</div></section>
<?php endif; ?>

<?php /* ============================ OUTSTANDING REQUESTS ============================ */ ?>
<?php if ($view === 'requests'): ?>
<section class="rc-card"><div class="rc-card__body">
    <?php if (!$requests): ?>
        <div class="rc-empty"><i class="fas fa-inbox"></i><strong>No outstanding document requests</strong><span>Requests you send from an application stay here until the document is received.</span></div>
    <?php else: ?>
    <div class="rc-table-wrap"><table class="rc-table">
        <thead><tr><th>Candidate</th><th>Document</th><th>Requested</th><th>Due</th><th>Reminders</th><th>Actions</th></tr></thead><tbody>
        <?php foreach ($requests as $r):
            $late = !empty($r['due_date']) && $r['due_date'] < $today;
        ?>
            <tr>
                <td class="dc-cell"><strong><?= e(dc_name($r)) ?></strong><small><?= e((string)($r['application_reference'] ?: 'Application #' . $r['application_id'])) ?></small></td>
                <td class="dc-cell"><strong><?= e((string)$r['type_name']) ?></strong><?php if (!empty($r['note'])): ?><small><?= e((string)$r['note']) ?></small><?php endif; ?></td>
                <td class="dc-cell"><?= e(dc_fmt_date((string)$r['created_at'])) ?></td>
                <td class="dc-cell"><?php if (!empty($r['due_date'])): ?><span class="<?= $late ? 'dc-late' : '' ?>"><?= e(dc_fmt_date((string)$r['due_date'])) ?></span><small><?= $late ? abs(dc_days_until((string)$r['due_date'], $today)) . ' days overdue' : 'in ' . dc_days_until((string)$r['due_date'], $today) . ' days' ?></small><?php else: ?><span class="dc-muted">No due date</span><?php endif; ?></td>
                <td class="dc-cell"><?= (int)$r['reminder_count'] ?><?php if (!empty($r['last_reminded_at'])): ?><small>Last <?= e(dc_fmt_date((string)$r['last_reminded_at'])) ?></small><?php endif; ?></td>
                <td><div class="dc-actions">
                    <a class="rc-btn rc-btn--secondary rc-btn--small" href="<?= e(dc_back('app', (int)$r['application_id'])) ?>">Open</a>
                    <?php foreach (['remind_request' => 'Remind', 'cancel_request' => 'Cancel'] as $act => $lab): ?>
                        <form method="post" class="dc-compact" <?= $act === 'cancel_request' ? 'onsubmit="return confirm(\'Cancel this request?\')"' : '' ?>>
                            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="<?= e($act) ?>">
                            <input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="rv" value="requests">
                            <button class="rc-btn rc-btn--secondary rc-btn--small" type="submit"><?= e($lab) ?></button>
                        </form>
                    <?php endforeach; ?>
                </div></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
</div></section>
<?php endif; ?>

<?php /* ============================ REQUIREMENTS SETUP ============================ */ ?>
<?php if ($view === 'setup'): ?>
<section class="rc-card rc-space" id="requirements"><div class="rc-card__header"><div><span class="rc-eyebrow">Rules</span><h3>Required documents</h3></div></div><div class="rc-card__body">
    <p class="dc-muted" style="margin-top:0">Choose which documents are needed and the pipeline stage by which each must be on file and verified. A vacancy-specific rule overrides the "All vacancies" rule for the same document.</p>
    <form method="post" class="dc-toolbar">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="save_requirement"><input type="hidden" name="rv" value="setup">
        <label>Applies to
            <select class="dc-select" name="opportunity_id"><option value="0">All vacancies</option>
                <?php foreach ($oppOptions as $o): ?><option value="<?= (int)$o['id'] ?>"><?= e((string)$o['title']) ?></option><?php endforeach; ?>
            </select></label>
        <label>Document
            <select class="dc-select" name="document_type_id" required><option value="">Choose…</option>
                <?php foreach ($types as $t): if (!(int)$t['is_active']) continue; ?><option value="<?= (int)$t['id'] ?>"><?= e($t['name']) ?></option><?php endforeach; ?>
            </select></label>
        <label>Needed by
            <select class="dc-select" name="needed_by_stage"><?php foreach (DC_STAGE_ORDER as $s): ?><option value="<?= e($s) ?>" <?= $s === 'shortlisted' ? 'selected' : '' ?>><?= e(DC_STAGE_LABELS[$s]) ?></option><?php endforeach; ?></select></label>
        <label class="dc-check"><input type="checkbox" name="is_mandatory" value="1" checked> Mandatory</label>
        <button class="rc-btn rc-btn--primary" type="submit"><i class="fas fa-plus"></i> Save rule</button>
    </form>
    <?php if (!$reqRowsAll): ?>
        <div class="rc-empty"><strong>No requirements configured</strong><span>Without requirements no application can be assessed for compliance.</span></div>
    <?php else: ?>
    <div class="rc-table-wrap"><table class="rc-table">
        <thead><tr><th>Applies to</th><th>Document</th><th>Needed by</th><th>Mandatory</th><th></th></tr></thead><tbody>
        <?php foreach ($reqRowsAll as $r): ?>
            <tr>
                <td><?= (int)$r['opportunity_id'] === 0 ? '<strong>All vacancies</strong>' : e((string)($r['opp_title'] ?: 'Vacancy #' . $r['opportunity_id'])) ?></td>
                <td><?= e((string)$r['type_name']) ?><?= !(int)$r['is_active'] ? ' <span class="dc-muted">(inactive)</span>' : '' ?></td>
                <td><?= e(DC_STAGE_LABELS[(string)$r['needed_by_stage']] ?? (string)$r['needed_by_stage']) ?></td>
                <td><?= (int)$r['is_mandatory'] ? 'Yes' : 'Optional' ?></td>
                <td><form method="post" onsubmit="return confirm('Remove this requirement?')"><input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="remove_requirement"><input type="hidden" name="requirement_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="rv" value="setup"><button class="rc-btn rc-btn--secondary rc-btn--small" type="submit">Remove</button></form></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
</div></section>

<section class="rc-card rc-space" id="types"><div class="rc-card__header"><div><span class="rc-eyebrow">Catalogue</span><h3>Document types</h3></div></div><div class="rc-card__body">
    <div class="rc-table-wrap"><table class="rc-table">
        <thead><tr><th>Name</th><th>Category</th><th>Tracks expiry</th><th>Validity (months)</th><th>Status</th><th></th></tr></thead><tbody>
        <?php foreach ($types as $t): $f = 'dcType' . (int)$t['id']; ?>
            <tr>
                <td><input class="dc-input" form="<?= $f ?>" name="name" value="<?= e($t['name']) ?>" maxlength="120" required></td>
                <td><select class="dc-select" form="<?= $f ?>" name="category"><?php foreach (['profile', 'identity', 'qualification', 'screening', 'onboarding'] as $c): ?><option value="<?= $c ?>" <?= $t['category'] === $c ? 'selected' : '' ?>><?= e(rc_label($c)) ?></option><?php endforeach; ?></select></td>
                <td><input type="checkbox" form="<?= $f ?>" name="tracks_expiry" value="1" <?= (int)$t['tracks_expiry'] ? 'checked' : '' ?>></td>
                <td><input class="dc-input" style="min-width:90px;width:90px" type="number" min="0" max="240" form="<?= $f ?>" name="validity_months" value="<?= e((string)($t['validity_months'] ?? '')) ?>"></td>
                <td><?= (int)$t['is_active'] ? dc_chip('verified') : '<span class="dc-chip dc-chip--none">Inactive</span>' ?></td>
                <td><div class="dc-actions">
                    <form id="<?= $f ?>" method="post" class="dc-compact"><input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="save_type"><input type="hidden" name="type_id" value="<?= (int)$t['id'] ?>"><input type="hidden" name="rv" value="setup"><button class="rc-btn rc-btn--primary rc-btn--small" type="submit">Save</button></form>
                    <form method="post" class="dc-compact"><input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="toggle_type"><input type="hidden" name="type_id" value="<?= (int)$t['id'] ?>"><input type="hidden" name="rv" value="setup"><button class="rc-btn rc-btn--secondary rc-btn--small" type="submit"><?= (int)$t['is_active'] ? 'Deactivate' : 'Activate' ?></button></form>
                </div></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
    <h4 style="margin:22px 0 10px">Add a document type</h4>
    <form method="post" class="dc-toolbar">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="save_type"><input type="hidden" name="type_id" value="0"><input type="hidden" name="rv" value="setup">
        <label>Name<input class="dc-input" name="name" maxlength="120" required placeholder="e.g. Driver's licence"></label>
        <label>Category<select class="dc-select" name="category"><?php foreach (['profile', 'identity', 'qualification', 'screening', 'onboarding'] as $c): ?><option value="<?= $c ?>"><?= e(rc_label($c)) ?></option><?php endforeach; ?></select></label>
        <label>Validity (months)<input class="dc-input" style="min-width:110px;width:110px" type="number" min="0" max="240" name="validity_months" placeholder="optional"></label>
        <label class="dc-check"><input type="checkbox" name="tracks_expiry" value="1"> Has an expiry date</label>
        <button class="rc-btn rc-btn--primary" type="submit"><i class="fas fa-plus"></i> Add type</button>
    </form>
    <p class="dc-note">Deactivating a type stops it being monitored but keeps every document already recorded. "Tracks expiry" makes an expiry date compulsory before a document can be verified.</p>
</div></section>
<?php endif; ?>

<?php /* ============================ AUDIT ============================ */ ?>
<?php if ($view === 'audit'): ?>
<section class="rc-card"><div class="rc-card__body">
    <?php if (!$auditRows): ?>
        <div class="rc-empty"><strong>No activity recorded yet</strong><span>Every verification, rejection, request and download is logged here.</span></div>
    <?php else: ?>
    <div class="rc-table-wrap"><table class="rc-table">
        <thead><tr><th>When</th><th>Recruiter</th><th>Candidate</th><th>Action</th><th>Detail</th></tr></thead><tbody>
        <?php foreach ($auditRows as $l): ?>
            <tr>
                <td class="dc-cell"><?= e(rc_datetime((string)$l['created_at'])) ?></td>
                <td><?= e(trim((string)$l['rf'] . ' ' . (string)$l['rl']) ?: 'Recruiter') ?></td>
                <td><?= !empty($l['candidate_id']) ? e(trim((string)$l['cf'] . ' ' . (string)$l['cl']) ?: 'Candidate #' . (int)$l['candidate_id']) : '—' ?></td>
                <td><span class="dc-chip dc-chip--none"><?= e(rc_label((string)$l['action'])) ?></span></td>
                <td><?= e((string)$l['detail']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody></table></div>
    <?php endif; ?>
</div></section>
<?php endif; ?>

<?php /* ============================ DIALOGS ============================ */ ?>

<dialog class="dialog-dc" id="dcReviewModal">
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="review_doc">
        <input type="hidden" name="rv" value="<?= e($view) ?>"><input type="hidden" name="rid" value="<?= $view === 'app' ? (int)$viewId : 0 ?>">
        <input type="hidden" name="document_id" id="dcReviewModal_document_id">
        <h3>Verify document</h3>
        <p class="dc-sub"><strong id="dcReviewModal_type_name"></strong> · <span id="dcReviewModal_who"></span> · <a id="dcReviewModal_file" href="#" target="_blank" rel="noopener">Open file</a></p>
        <div class="dc-radio">
            <label><input type="radio" name="decision" value="verify" checked> Verify</label>
            <label><input type="radio" name="decision" value="reject"> Reject</label>
        </div>
        <div class="dc-form-grid">
            <div class="dc-field"><label for="dcReviewModal_reference_number">Reference number</label><input class="dc-input" id="dcReviewModal_reference_number" name="reference_number" maxlength="100"></div>
            <div class="dc-field"><label for="dcReviewModal_expiry_date">Expiry date <span id="dcExpiryReq"></span></label><input class="dc-input" type="date" id="dcReviewModal_expiry_date" name="expiry_date"></div>
            <div class="dc-field dc-field--full"><label for="dcReviewModal_review_notes" id="dcNotesLabel">Notes (internal)</label><textarea class="dc-textarea" id="dcReviewModal_review_notes" name="review_notes" maxlength="2000"></textarea></div>
        </div>
        <p class="dc-muted" id="dcRejectHint" hidden>A rejection reason is required. It is also sent to the candidate so they can resubmit.</p>
        <div class="dc-foot"><button type="button" class="rc-btn rc-btn--secondary" data-dc-close>Cancel</button><button class="rc-btn rc-btn--primary" type="submit">Save decision</button></div>
    </form>
</dialog>

<dialog class="dialog-dc" id="dcRecordModal">
    <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="record_doc">
        <input type="hidden" name="rv" value="<?= e($view) ?>"><input type="hidden" name="rid" value="<?= $view === 'app' ? (int)$viewId : 0 ?>">
        <h3>Record a received document</h3>
        <p class="dc-sub">Log a document received from a candidate. Unless you verify it now, it goes to the verification queue.</p>
        <div class="dc-form-grid">
            <div class="dc-field dc-field--full"><label for="dcRecordModal_application_id">Application</label>
                <select class="dc-select" id="dcRecordModal_application_id" name="application_id" required>
                    <option value="">Choose…</option>
                    <?php foreach (($activeEval ?? []) as $ev): ?><option value="<?= (int)$ev['app']['id'] ?>" <?= ($view === 'app' && $viewId === (int)$ev['app']['id']) ? 'selected' : '' ?>><?= e(dc_name($ev['app']) . ' — ' . ((string)$ev['app']['opportunity_title'] ?: 'Application #' . $ev['app']['id'])) ?></option><?php endforeach; ?>
                    <?php if ($view === 'app' && $detail && !isset($activeEval[$viewId])): ?><option value="<?= (int)$viewId ?>" selected><?= e(dc_name($detail['app'])) ?> (closed application)</option><?php endif; ?>
                </select></div>
            <div class="dc-field"><label for="dcRecordModal_document_type_id">Document type</label>
                <select class="dc-select" id="dcRecordModal_document_type_id" name="document_type_id" required>
                    <option value="">Choose…</option>
                    <?php foreach ($types as $t): if (!(int)$t['is_active']) continue; ?><option value="<?= (int)$t['id'] ?>" data-tracks="<?= (int)$t['tracks_expiry'] ?>"><?= e($t['name']) ?></option><?php endforeach; ?>
                </select></div>
            <div class="dc-field"><label for="dcRecordModal_reference_number">Reference number</label><input class="dc-input" id="dcRecordModal_reference_number" name="reference_number" maxlength="100"></div>
            <div class="dc-field"><label for="dcRecordModal_issued_date">Issue date</label><input class="dc-input" type="date" id="dcRecordModal_issued_date" name="issued_date" max="<?= e($today) ?>"></div>
            <div class="dc-field"><label for="dcRecordModal_expiry_date">Expiry date</label><input class="dc-input" type="date" id="dcRecordModal_expiry_date" name="expiry_date"></div>
            <div class="dc-field dc-field--full"><label for="dcRecordModal_file">File (PDF, JPG, PNG, DOC, DOCX · max <?= (int)(DC_MAX_BYTES / 1048576) ?> MB)</label><input class="dc-input" type="file" id="dcRecordModal_file" name="document_file" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"></div>
            <div class="dc-field dc-field--full"><label for="dcRecordModal_review_notes">Notes (internal)</label><textarea class="dc-textarea" id="dcRecordModal_review_notes" name="review_notes" maxlength="2000"></textarea></div>
            <label class="dc-check dc-field--full"><input type="checkbox" name="verify_now" value="1"> I have checked this document — verify it now</label>
        </div>
        <div class="dc-foot"><button type="button" class="rc-btn rc-btn--secondary" data-dc-close>Cancel</button><button class="rc-btn rc-btn--primary" type="submit">Save document</button></div>
    </form>
</dialog>

<dialog class="dialog-dc" id="dcRequestModal">
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="request_docs">
        <input type="hidden" name="rv" id="dcRequestModal_rv" value="<?= e($view) ?>"><input type="hidden" name="rid" value="<?= $view === 'app' ? (int)$viewId : 0 ?>">
        <input type="hidden" name="application_id" id="dcRequestModal_application_id">
        <h3>Request documents</h3>
        <p class="dc-sub">The candidate is notified in-app and the request stays open until the document is received. Requesting for <strong id="dcRequestModal_who"></strong>.</p>
        <div class="dc-field dc-field--full"><label>Documents</label>
            <div class="dc-checklist">
                <?php foreach ($types as $t): if (!(int)$t['is_active']) continue; ?>
                    <label class="dc-check"><input type="checkbox" name="type_ids[]" value="<?= (int)$t['id'] ?>"> <?= e($t['name']) ?></label>
                <?php endforeach; ?>
            </div></div>
        <div class="dc-form-grid" style="margin-top:14px">
            <div class="dc-field"><label for="dcRequestModal_due_date">Due date (optional)</label><input class="dc-input" type="date" id="dcRequestModal_due_date" name="due_date" min="<?= e($today) ?>"></div>
            <div class="dc-field dc-field--full"><label for="dcRequestModal_note">Message to candidate (optional)</label><textarea class="dc-textarea" id="dcRequestModal_note" name="note" maxlength="500"></textarea></div>
        </div>
        <div class="dc-foot"><button type="button" class="rc-btn rc-btn--secondary" data-dc-close>Cancel</button><button class="rc-btn rc-btn--primary" type="submit">Send request</button></div>
    </form>
</dialog>

<script>
(function () {
    function setField(dialogId, key, val) {
        var el = document.getElementById(dialogId + '_' + key);
        if (!el) return;
        if (el.tagName === 'A') {
            el.href = val || '#';
            el.hidden = !val;
        } else if ('value' in el && el.tagName !== 'SPAN' && el.tagName !== 'STRONG') {
            el.value = val;
        } else {
            el.textContent = val;
        }
    }
    function syncReview(dlg) {
        var reject = dlg.querySelector('input[name="decision"][value="reject"]').checked;
        var notes = dlg.querySelector('#dcReviewModal_review_notes');
        dlg.querySelector('#dcRejectHint').hidden = !reject;
        dlg.querySelector('#dcNotesLabel').textContent = reject ? 'Reason for rejection (sent to candidate)' : 'Notes (internal)';
        notes.required = reject;
        dlg.querySelector('#dcReviewModal_expiry_date').required = !reject && dlg.dataset.tracks === '1';
        dlg.querySelector('#dcExpiryReq').textContent = (!reject && dlg.dataset.tracks === '1') ? '(required)' : '';
    }
    document.querySelectorAll('[data-dc-open]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var dlg = document.getElementById(btn.getAttribute('data-dc-open'));
            if (!dlg) return;
            dlg.querySelector('form').reset();
            Array.prototype.forEach.call(btn.attributes, function (a) {
                if (a.name.indexOf('data-fill-') === 0) setField(dlg.id, a.name.slice(10).replace(/-/g, '_'), a.value);
            });
            if (dlg.id === 'dcReviewModal') {
                dlg.dataset.tracks = btn.getAttribute('data-tracks') || '0';
                syncReview(dlg);
            }
            if (dlg.id === 'dcRequestModal') {
                var ids = (btn.getAttribute('data-types') || '').split(',');
                dlg.querySelectorAll('input[name="type_ids[]"]').forEach(function (cb) { cb.checked = ids.indexOf(cb.value) !== -1; });
                if (btn.getAttribute('data-rv')) document.getElementById('dcRequestModal_rv').value = btn.getAttribute('data-rv');
            }
            if (typeof dlg.showModal === 'function') dlg.showModal(); else dlg.setAttribute('open', '');
        });
    });
    document.querySelectorAll('[data-dc-close]').forEach(function (b) {
        b.addEventListener('click', function () { b.closest('dialog').close(); });
    });
    document.querySelectorAll('dialog.dialog-dc').forEach(function (d) {
        d.addEventListener('click', function (ev) { if (ev.target === d) d.close(); });
    });
    var review = document.getElementById('dcReviewModal');
    if (review) review.querySelectorAll('input[name="decision"]').forEach(function (r) {
        r.addEventListener('change', function () { syncReview(review); });
    });
})();
</script>

<?php endif; ?>
<?php require __DIR__ . '/_layout_end.php'; ?>
