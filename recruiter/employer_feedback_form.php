<?php
/* Public page: the employer opens a private link. No login; access is by the secret token only. */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/_feedback_common.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');

$conn = Database::getConnection();
fb_ensure_tables($conn);
$token = is_string($_GET['t'] ?? null) ? $_GET['t'] : '';
$row = null;
if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    $row = fb_q($conn, "SELECT f.*, e.name AS employer_name, c.full_name AS contact_name, r.title AS role_title
        FROM recruiter_feedback_requests f
        JOIN recruiter_employers e ON e.id = f.employer_id
        LEFT JOIN recruiter_employer_contacts c ON c.id = f.contact_id
        LEFT JOIN recruiter_employer_requirements r ON r.id = f.requirement_id
        WHERE f.token_hash = ? AND f.token_expires_at > ? AND f.status <> 'cancelled'",
        [hash('sha256', $token), date('Y-m-d H:i:s')])[0] ?? null;
}
if (empty($_SESSION['fb_csrf'])) $_SESSION['fb_csrf'] = bin2hex(random_bytes(32));
$error = null;
if ($row && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)$row['id'];
    $who = $row['contact_name'] ?: $row['employer_name'];
    if (!hash_equals($_SESSION['fb_csrf'], fb_text('fb_csrf', 64))) {
        $error = 'Your session expired. Please submit again.';
    } elseif (fb_text('action', 20) === 'feedback') {
        $error = fb_save_feedback($conn, $id, 'link');
        if (!$error) fb_event($conn, $id, $who, 'Submitted feedback: ' . FB_RECOMMEND[fb_text('recommendation', 10)], true);
    } elseif (($msg = fb_text('message', 2000)) !== '') {
        fb_event($conn, $id, $who, $msg, true);
        fb_q($conn, 'UPDATE recruiter_feedback_requests SET unseen=1 WHERE id=?', [$id]);
    }
    if (!$error) { header('Location: ' . $_SERVER['REQUEST_URI']); exit; }
}
if (!$row) http_response_code(404);
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Candidate feedback</title>
<style>body{font-family:system-ui,sans-serif;max-width:640px;margin:0 auto;padding:20px;color:#172b4d}<?= FB_CSS ?></style></head><body class="fb">
<?php if (!$row): ?>
<h1>This link is not available</h1><p>It may have expired or been replaced. Please ask your recruiter for a new one.</p>
<?php else: ?>
<h1><?= e($row['candidate_name']) ?></h1>
<p><?= e($row['employer_name']) ?><?= $row['role_title'] ? ', ' . e($row['role_title']) : '' ?>. <?= e(FB_STAGES[$row['stage']] ?? '') ?>.</p>
<?php if ($error): ?><p class="fb-flag" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($row['status'] === 'awaiting'): ?>
<form method="post" class="fb-card">
<input type="hidden" name="fb_csrf" value="<?= e($_SESSION['fb_csrf']) ?>"><input type="hidden" name="action" value="feedback">
<?php fb_feedback_fields(); ?><button class="fb-btn">Send feedback</button></form>
<?php else: ?><p class="fb-card">Thank you. Your feedback has been received.</p><?php endif; ?>
<div class="fb-card"><h2>Messages</h2>
<?php foreach (fb_q($conn, 'SELECT * FROM recruiter_feedback_events WHERE request_id=? AND is_shared=1 ORDER BY id', [$row['id']]) as $ev): ?>
<div class="fb-event"><strong><?= e($ev['author']) ?></strong> <small><?= e($ev['created_at']) ?></small><br><?= e($ev['body']) ?></div>
<?php endforeach; ?>
<form method="post"><input type="hidden" name="fb_csrf" value="<?= e($_SESSION['fb_csrf']) ?>"><input type="hidden" name="action" value="message">
<label>Message to your recruiter<textarea name="message" maxlength="2000" required></textarea></label><button class="fb-btn">Send message</button></form></div>
<?php endif; ?>
</body></html>
