<?php
/**
 * includes/integrity_helpers.php
 * Assessment Integrity & Irregularity Monitoring
 *
 * Auto-provisions schema on first use — no manual migration required.
 * Safe to include on every request (tables use IF NOT EXISTS).
 */

/* -------------------------------------------------------------------------
 * Taxonomy
 * ---------------------------------------------------------------------- */
if (!function_exists('integrity_categories')) {
    function integrity_categories(): array {
        return [
            'impersonation'      => 'Impersonation / identity fraud',
            'plagiarism'         => 'Plagiarism / unauthorised copying',
            'unauthorised_aid'   => 'Unauthorised aid or materials',
            'time_breach'        => 'Time / duration breach',
            'environment_breach' => 'Environment / invigilation breach',
            'technical_anomaly'  => 'Technical anomaly / suspicious system activity',
            'communication'      => 'Unauthorised communication',
            'falsified_evidence' => 'Falsified or misrepresented evidence',
            'other'              => 'Other irregularity',
        ];
    }
}
if (!function_exists('integrity_severities')) {
    function integrity_severities(): array {
        return ['low'=>'Low','medium'=>'Medium','high'=>'High','critical'=>'Critical'];
    }
}
if (!function_exists('integrity_statuses')) {
    function integrity_statuses(): array {
        return [
            'reported'            => 'Reported',
            'under_investigation' => 'Under investigation',
            'evidence_pending'    => 'Evidence pending',
            'escalated'           => 'Escalated for review',
            'substantiated'       => 'Substantiated',
            'unsubstantiated'     => 'Unsubstantiated',
            'closed'              => 'Closed',
        ];
    }
}
if (!function_exists('integrity_outcomes')) {
    function integrity_outcomes(): array {
        return [
            'no_action'        => 'No action required',
            'warning'          => 'Formal warning',
            'reassessment'     => 'Reassessment required',
            'disqualification' => 'Disqualification',
            'nullification'    => 'Assessment nullified',
            'referral'         => 'Referred to external body',
        ];
    }
}
if (!function_exists('integrity_evidence_types')) {
    function integrity_evidence_types(): array {
        return [
            'screenshot' => 'Screenshot',
            'document'   => 'Document',
            'log'        => 'System / audit log',
            'video'      => 'Video',
            'audio'      => 'Audio',
            'other'      => 'Other',
        ];
    }
}

/* -------------------------------------------------------------------------
 * Label / class helpers
 * ---------------------------------------------------------------------- */
function integrity_status_label(string $s): string {
    return integrity_statuses()[$s] ?? ucfirst(str_replace('_',' ',$s));
}
function integrity_severity_label(string $s): string {
    return integrity_severities()[$s] ?? ucfirst($s);
}
function integrity_category_label(string $c): string {
    return integrity_categories()[$c] ?? ucfirst(str_replace('_',' ',$c));
}
function integrity_status_class(string $s): string {
    return 'ir-status--' . preg_replace('/[^a-z0-9_]/', '', strtolower($s));
}
function integrity_severity_class(string $s): string {
    return 'ir-sev--' . preg_replace('/[^a-z0-9_]/', '', strtolower($s));
}

/* -------------------------------------------------------------------------
 * Schema provisioning (idempotent)
 * ---------------------------------------------------------------------- */
function integrity_ensure_schema(mysqli $conn): void {
    static $done = false;
    if ($done) return;
    $sqls = [
        "CREATE TABLE IF NOT EXISTS assessment_irregularities (
            id INT AUTO_INCREMENT PRIMARY KEY,
            attempt_id INT NOT NULL,
            assessor_id INT NOT NULL,
            reported_by INT NOT NULL,
            category VARCHAR(50) NOT NULL,
            severity VARCHAR(20) NOT NULL DEFAULT 'medium',
            title VARCHAR(255) NOT NULL,
            description TEXT NOT NULL,
            observed_at DATETIME NULL,
            status VARCHAR(40) NOT NULL DEFAULT 'reported',
            outcome VARCHAR(40) NULL,
            escalate_to VARCHAR(255) NULL,
            escalated_at DATETIME NULL,
            closed_at DATETIME NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_attempt (attempt_id),
            INDEX idx_assessor (assessor_id),
            INDEX idx_status (status),
            INDEX idx_severity (severity)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS assessment_irregularity_evidence (
            id INT AUTO_INCREMENT PRIMARY KEY,
            irregularity_id INT NOT NULL,
            uploaded_by INT NOT NULL,
            evidence_type VARCHAR(40) NOT NULL DEFAULT 'document',
            file_path VARCHAR(500) NULL,
            file_name VARCHAR(255) NULL,
            mime_type VARCHAR(120) NULL,
            file_size INT NULL,
            description TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_irr (irregularity_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS assessment_irregularity_actions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            irregularity_id INT NOT NULL,
            actor_id INT NOT NULL,
            action_type VARCHAR(40) NOT NULL,
            note TEXT NULL,
            from_status VARCHAR(40) NULL,
            to_status VARCHAR(40) NULL,
            meta JSON NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_irr (irregularity_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    ];
    foreach ($sqls as $sql) {
        if (!$conn->query($sql)) {
            error_log('Integrity schema error: ' . $conn->error);
        }
    }
    $done = true;
}

/* -------------------------------------------------------------------------
 * CSRF / flash shims — use the project helpers when present
 * ---------------------------------------------------------------------- */
if (!function_exists('integrity_csrf_field')) {
    function integrity_csrf_field(): string {
        if (function_exists('csrf_field')) return csrf_field();
        if (function_exists('csrf_token_field')) return csrf_token_field();
        if (empty($_SESSION['_integrity_csrf'])) {
            $_SESSION['_integrity_csrf'] = bin2hex(random_bytes(32));
        }
        $t = htmlspecialchars($_SESSION['_integrity_csrf'], ENT_QUOTES, 'UTF-8');
        return '<input type="hidden" name="_csrf" value="' . $t . '">';
    }
}
if (!function_exists('integrity_verify_csrf')) {
    function integrity_verify_csrf(): bool {
        if (function_exists('csrf_verify')) return csrf_verify();
        if (function_exists('verify_csrf')) return verify_csrf();
        $posted = (string)($_POST['_csrf'] ?? $_POST['csrf_token'] ?? '');
        $stored = (string)($_SESSION['_integrity_csrf'] ?? $_SESSION['_csrf'] ?? $_SESSION['csrf_token'] ?? '');
        return $posted !== '' && $stored !== '' && hash_equals($stored, $posted);
    }
}
if (!function_exists('integrity_flash')) {
    function integrity_flash(string $type, string $msg): void {
        if (function_exists('flash'))      { flash($type, $msg); return; }
        if (function_exists('set_flash'))  { set_flash($type, $msg); return; }
        if (function_exists('add_flash'))  { add_flash($type, $msg); return; }
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['_flash'][$type][] = $msg;
        }
    }
}

/* -------------------------------------------------------------------------
 * Uploads
 * ---------------------------------------------------------------------- */
function integrity_upload_dir(): string {
    $base = dirname(__DIR__) . '/uploads/integrity';
    if (!is_dir($base)) @mkdir($base, 0775, true);
    return $base;
}
function integrity_store_upload(array $file, int $irregularityId): ?array {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return null;
    if (($file['size'] ?? 0) > 10 * 1024 * 1024) return null; // 10 MB
    $allowed = ['pdf','jpg','jpeg','png','gif','webp','doc','docx','xls','xlsx','txt','csv','mp4','mp3','zip'];
    $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed, true)) return null;
    $dir = integrity_upload_dir() . '/' . $irregularityId;
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $safe = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $safe)) return null;
    return [
        'file_path' => 'uploads/integrity/' . $irregularityId . '/' . $safe,
        'file_name' => (string)$file['name'],
        'mime_type' => (string)($file['type'] ?? ''),
        'file_size' => (int)($file['size'] ?? 0),
    ];
}

/* -------------------------------------------------------------------------
 * Audit log
 * ---------------------------------------------------------------------- */
function integrity_log_action(
    mysqli $conn,
    int $irregularityId,
    int $actorId,
    string $actionType,
    ?string $note = null,
    ?string $fromStatus = null,
    ?string $toStatus = null,
    ?array $meta = null
): void {
    $stmt = $conn->prepare(
        "INSERT INTO assessment_irregularity_actions
            (irregularity_id, actor_id, action_type, note, from_status, to_status, meta)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    );
    if (!$stmt) return;
    $metaJson = $meta !== null ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null;
    $stmt->bind_param('iisssss', $irregularityId, $actorId, $actionType, $note, $fromStatus, $toStatus, $metaJson);
    $stmt->execute();
    $stmt->close();
}

/* -------------------------------------------------------------------------
 * Fetch helpers
 * ---------------------------------------------------------------------- */
function integrity_fetch(mysqli $conn, int $id): ?array {
    $stmt = $conn->prepare(
        "SELECT ir.*,
                u.first_name, u.last_name, u.email,
                ao.code AS outcome_code, ao.title AS outcome_title,
                aa.attempt_number, aa.status AS attempt_status
           FROM assessment_irregularities ir
           JOIN assessment_attempts aa ON aa.id = ir.attempt_id
           JOIN users u ON u.id = aa.participant_id
           JOIN assessment_outcomes ao ON ao.id = aa.outcome_id
          WHERE ir.id = ? LIMIT 1"
    );
    if (!$stmt) return null;
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

/* -------------------------------------------------------------------------
 * Shared styles
 * ---------------------------------------------------------------------- */
function integrity_styles(): string {
    return <<<'CSS'
<style>
.ir-badge{display:inline-flex;align-items:center;gap:5px;padding:3px 10px;border-radius:999px;font-size:11px;font-weight:700;letter-spacing:.02em;background:rgba(127,127,127,.12)}
.ir-status--reported{background:rgba(59,130,246,.14);color:#1d4ed8}
.ir-status--under_investigation{background:rgba(245,158,11,.16);color:#b45309}
.ir-status--evidence_pending{background:rgba(168,85,247,.16);color:#7c3aed}
.ir-status--escalated{background:rgba(239,68,68,.16);color:#b91c1c}
.ir-status--substantiated{background:rgba(220,38,38,.18);color:#991b1b}
.ir-status--unsubstantiated{background:rgba(34,197,94,.16);color:#15803d}
.ir-status--closed{background:rgba(100,116,139,.16);color:#334155}
.ir-sev--low{background:rgba(34,197,94,.14);color:#166534}
.ir-sev--medium{background:rgba(245,158,11,.16);color:#b45309}
.ir-sev--high{background:rgba(249,115,22,.18);color:#c2410c}
.ir-sev--critical{background:rgba(220,38,38,.2);color:#991b1b}
body.dark-mode .ir-status--reported,html[data-theme="dark"] .ir-status--reported{color:#93c5fd}
body.dark-mode .ir-status--under_investigation,html[data-theme="dark"] .ir-status--under_investigation{color:#fcd34d}
body.dark-mode .ir-status--evidence_pending,html[data-theme="dark"] .ir-status--evidence_pending{color:#d8b4fe}
body.dark-mode .ir-status--escalated,html[data-theme="dark"] .ir-status--escalated{color:#fca5a5}
body.dark-mode .ir-status--closed,html[data-theme="dark"] .ir-status--closed{color:#cbd5e1}

.ir-filters{display:flex;flex-wrap:wrap;gap:10px;padding:14px 4px 4px}
.ir-filters input,.ir-filters select{padding:9px 12px;border-radius:10px;border:1px solid rgba(127,127,127,.25);background:transparent;color:inherit;font:inherit;min-width:150px}
.ir-filters button{padding:9px 16px;border:0;border-radius:10px;background:#4f46e5;color:#fff;font-weight:700;cursor:pointer}
.ir-filters a{padding:9px 4px;font-size:13px;text-decoration:underline;opacity:.7}

.ir-table{width:100%;border-collapse:collapse;margin-top:6px}
.ir-table th,.ir-table td{padding:12px 10px;text-align:left;border-bottom:1px solid rgba(127,127,127,.12);font-size:13px;vertical-align:top}
.ir-table th{font-size:11px;text-transform:uppercase;letter-spacing:.06em;opacity:.6}
.ir-table tr:hover td{background:rgba(127,127,127,.04)}
.ir-table a{color:inherit;text-decoration:none;font-weight:600}
.ir-table a:hover{text-decoration:underline}
.ir-table__sub{display:block;margin-top:2px;font-size:11px;opacity:.6}

.ir-detail-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:14px;margin-top:6px}
.ir-detail{display:flex;flex-direction:column;gap:3px;padding:12px 14px;border-radius:14px;background:rgba(127,127,127,.05)}
.ir-detail span{font-size:11px;text-transform:uppercase;letter-spacing:.06em;opacity:.6}
.ir-detail strong{font-size:14px;line-height:1.35}
@media(max-width:720px){.ir-detail-grid{grid-template-columns:1fr}}

.ir-timeline{display:flex;flex-direction:column;gap:0;margin-top:4px}
.ir-timeline__item{position:relative;padding:12px 0 12px 26px;border-left:2px solid rgba(127,127,127,.18)}
.ir-timeline__item:last-child{border-left-color:transparent}
.ir-timeline__dot{position:absolute;left:-7px;top:16px;width:12px;height:12px;border-radius:50%;background:#4f46e5;box-shadow:0 0 0 3px rgba(79,70,229,.15)}
.ir-timeline__head{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.ir-timeline__head strong{font-size:13px}
.ir-timeline__meta{font-size:11px;opacity:.6;margin-top:2px}
.ir-timeline__body{margin-top:5px;font-size:13px;line-height:1.5}
.ir-timeline__body p{margin:0}

.ir-evidence{display:flex;flex-direction:column;gap:10px;margin-top:6px}
.ir-evidence__item{display:flex;align-items:center;gap:12px;padding:12px 14px;border-radius:12px;background:rgba(127,127,127,.05)}
.ir-evidence__icon{width:38px;height:38px;flex:0 0 38px;display:grid;place-items:center;border-radius:10px;background:rgba(79,70,229,.12);color:#4f46e5}
.ir-evidence__body{flex:1;min-width:0}
.ir-evidence__body strong{display:block;font-size:13px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.ir-evidence__body span{display:block;font-size:11px;opacity:.65;margin-top:2px}
.ir-evidence__actions a{font-size:12px;color:#4f46e5;text-decoration:none;font-weight:700}

.ir-form{display:flex;flex-direction:column;gap:12px;margin-top:6px}
.ir-field{display:flex;flex-direction:column;gap:6px}
.ir-field label{font-size:12px;font-weight:700;opacity:.75}
.ir-field input,.ir-field select,.ir-field textarea{padding:10px 12px;border-radius:10px;border:1px solid rgba(127,127,127,.25);background:transparent;color:inherit;font:inherit}
.ir-field textarea{min-height:96px;resize:vertical}
.ir-form__actions{display:flex;gap:10px;flex-wrap:wrap}
.ir-btn{padding:10px 16px;border:0;border-radius:10px;font-weight:700;cursor:pointer;font:inherit}
.ir-btn--primary{background:#4f46e5;color:#fff}
.ir-btn--danger{background:#dc2626;color:#fff}
.ir-btn--ghost{background:rgba(127,127,127,.12);color:inherit}
.ir-btn:disabled{opacity:.6;cursor:not-allowed}

.ir-panel{display:grid;grid-template-columns:1.5fr 1fr;gap:18px;align-items:flex-start;margin-top:18px}
@media(max-width:960px){.ir-panel{grid-template-columns:1fr}}
.ir-help{font-size:12px;opacity:.65;margin:0}

.ir-flash{padding:12px 16px;border-radius:12px;margin:10px 0;font-size:13px}
.ir-flash--error{background:rgba(220,38,38,.1);color:#b91c1c}
.ir-flash--success{background:rgba(34,197,94,.12);color:#166534}
body.dark-mode .ir-flash--error,html[data-theme="dark"] .ir-flash--error{color:#fca5a5}
body.dark-mode .ir-flash--success,html[data-theme="dark"] .ir-flash--success{color:#86efac}
</style>
CSS;
} 