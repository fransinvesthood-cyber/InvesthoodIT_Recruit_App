<?php
/* Shared by employer_feedback.php (recruiter) and employer_feedback_form.php (employer link). */

const FB_STAGES = ['cv_review'=>'CV / shortlist review','interview_1'=>'First interview','interview_2'=>'Second interview','final'=>'Final interview','offer'=>'Offer stage'];
const FB_STATUSES = ['awaiting'=>'Awaiting feedback','received'=>'Feedback received','cancelled'=>'Cancelled'];
const FB_RECOMMEND = ['proceed'=>'Move to next stage','offer'=>'Make an offer','hold'=>'Keep on hold','reject'=>'Do not proceed'];
const FB_DECISIONS = ['pending'=>'Pending','proceed'=>'Progress to next stage','offer'=>'Offer to be made','hired'=>'Hired','hold'=>'On hold','rejected'=>'Rejected'];
const FB_SOURCES = ['phone'=>'Phone call','email'=>'Email','meeting'=>'Meeting','other'=>'Other'];
const FB_RATINGS = ['rating_overall'=>'Overall','rating_skills'=>'Role skills','rating_comms'=>'Communication','rating_fit'=>'Team fit'];
const FB_LINK_DAYS = 14;

function fb_ensure_tables(mysqli $conn): void
{
    $conn->query("CREATE TABLE IF NOT EXISTS recruiter_feedback_requests (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        recruiter_id INT UNSIGNED NOT NULL, employer_id INT UNSIGNED NOT NULL,
        contact_id INT UNSIGNED NULL, requirement_id INT UNSIGNED NULL,
        candidate_name VARCHAR(160) NOT NULL, stage VARCHAR(20) NOT NULL, due_date DATE NULL,
        status VARCHAR(12) NOT NULL DEFAULT 'awaiting',
        token_hash CHAR(64) NULL, token_expires_at DATETIME NULL,
        rating_overall TINYINT NULL, rating_skills TINYINT NULL, rating_comms TINYINT NULL, rating_fit TINYINT NULL,
        strengths TEXT NULL, concerns TEXT NULL, recommendation VARCHAR(10) NULL,
        source VARCHAR(10) NULL, received_at DATETIME NULL, unseen TINYINT(1) NOT NULL DEFAULT 0,
        decision VARCHAR(10) NOT NULL DEFAULT 'pending', decision_reason VARCHAR(500) NOT NULL DEFAULT '', decision_at DATETIME NULL,
        reminder_count SMALLINT NOT NULL DEFAULT 0, last_reminded_at DATETIME NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_rfr_recruiter (recruiter_id, status), KEY idx_rfr_token (token_hash)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $conn->query("CREATE TABLE IF NOT EXISTS recruiter_feedback_events (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, request_id INT UNSIGNED NOT NULL,
        author VARCHAR(160) NOT NULL, body TEXT NOT NULL, is_shared TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL, KEY idx_rfe_request (request_id, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/** Prepared statement. SELECT returns rows; other statements return the affected row count. */
function fb_q(mysqli $conn, string $sql, array $p = [])
{
    $st = $conn->prepare($sql);
    if (!$st) throw new RuntimeException($conn->error);
    if ($p) $st->bind_param(str_repeat('s', count($p)), ...$p);
    if (!$st->execute()) throw new RuntimeException($st->error);
    $res = $st->get_result();
    $out = $res ? $res->fetch_all(MYSQLI_ASSOC) : $st->affected_rows;
    $st->close();
    return $out;
}

function fb_event(mysqli $conn, int $id, string $author, string $body, bool $shared = false): void
{
    fb_q($conn, 'INSERT INTO recruiter_feedback_events (request_id, author, body, is_shared, created_at) VALUES (?,?,?,?,?)',
        [$id, $author, $body, (int)$shared, date('Y-m-d H:i:s')]);
}

function fb_text(string $key, int $max): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
}

/** Validates and stores feedback, only while the request is still awaiting it. Returns an error or null. */
function fb_save_feedback(mysqli $conn, int $id, string $source): ?string
{
    $rec = fb_text('recommendation', 10);
    if (!isset(FB_RECOMMEND[$rec])) return 'Please choose a recommendation.';
    $ratings = [];
    foreach (FB_RATINGS as $key => $label) {
        $n = (int)($_POST[$key] ?? 0);
        if ($n < 0 || $n > 5 || ($key === 'rating_overall' && $n === 0)) return 'Please rate from 1 to 5 (the overall rating is required).';
        $ratings[] = $n ?: null;
    }
    $n = fb_q($conn, "UPDATE recruiter_feedback_requests SET rating_overall=?, rating_skills=?, rating_comms=?, rating_fit=?,
        strengths=?, concerns=?, recommendation=?, source=?, received_at=?, status='received', unseen=?
        WHERE id=? AND status='awaiting'",
        array_merge($ratings, [fb_text('strengths', 3000), fb_text('concerns', 3000), $rec, $source, date('Y-m-d H:i:s'), (int)($source === 'link'), $id]));
    return $n === 1 ? null : 'Feedback for this request has already been recorded or the request is closed.';
}

function fb_feedback_fields(): void
{
    echo '<div class="fb-grid">';
    foreach (FB_RATINGS as $key => $label) {
        echo '<label>' . e($label) . ($key === 'rating_overall' ? '' : ' (optional)') . '<select name="' . $key . '"' . ($key === 'rating_overall' ? ' required' : '') . '><option value="">Choose</option>';
        for ($i = 5; $i >= 1; $i--) echo "<option value=\"$i\">$i / 5</option>";
        echo '</select></label>';
    }
    echo '</div><label>Recommendation<select name="recommendation" required><option value="">Choose</option>';
    foreach (FB_RECOMMEND as $k => $v) echo '<option value="' . $k . '">' . e($v) . '</option>';
    echo '</select></label><label>Strengths<textarea name="strengths" maxlength="3000"></textarea></label><label>Concerns<textarea name="concerns" maxlength="3000"></textarea></label>';
}

const FB_CSS = '.fb label{display:flex;flex-direction:column;gap:5px;font-size:13px;font-weight:600;margin-bottom:12px}.fb input,.fb select,.fb textarea{font:inherit;color:inherit;background:transparent;border:1px solid rgba(127,127,127,.4);border-radius:8px;padding:9px;width:100%;box-sizing:border-box}.fb textarea{min-height:80px}.fb option{color:#000}.fb-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px}.fb-card{border:1px solid rgba(127,127,127,.25);border-radius:14px;padding:18px;margin-bottom:16px}.fb-btn{display:inline-block;border:0;border-radius:8px;padding:9px 14px;background:#2454d8;color:#fff;font-weight:600;cursor:pointer;text-decoration:none}.fb-scroll{overflow-x:auto}.fb table{width:100%;border-collapse:collapse}.fb td,.fb th{padding:10px;text-align:left;border-bottom:1px solid rgba(127,127,127,.2);vertical-align:top}.fb-flag{color:#c0362c;font-weight:700}.fb-event{border-left:3px solid #2454d8;padding-left:10px;margin-bottom:10px;white-space:pre-wrap;overflow-wrap:anywhere}';
