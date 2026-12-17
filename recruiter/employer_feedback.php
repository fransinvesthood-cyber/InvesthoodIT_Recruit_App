<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('recruiter');

$user        = current_user();
$flashes     = render_flashes();
$currentPage = 'employer_feedback';
$pageTitle   = 'Employer Feedback & Hiring Decisions';

require_once __DIR__ . '/_helpers.php';
require_once __DIR__ . '/_feedback_common.php';

$conn = Database::getConnection();
$me   = (int)($user['id'] ?? $user['user_id'] ?? 0);
if ($me <= 0) { http_response_code(403); exit('Invalid Recruiter account.'); }
fb_ensure_tables($conn);

/* The employer tables are created by the Employer Engagement page. */
$ready = rc_has_table($conn, 'recruiter_employers') && rc_has_table($conn, 'recruiter_employer_contacts') && rc_has_table($conn, 'recruiter_employer_requirements');
$self  = url('recruiter/employer_feedback.php');
$name  = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?: 'Recruiter';

/** Creates a new private link (replacing any older one) and keeps it for one page view. */
function fb_issue_link(mysqli $conn, int $id): void
{
    $token = bin2hex(random_bytes(32));
    fb_q($conn, 'UPDATE recruiter_feedback_requests SET token_hash=?, token_expires_at=? WHERE id=?',
        [hash('sha256', $token), date('Y-m-d H:i:s', strtotime('+' . FB_LINK_DAYS . ' days')), $id]);
    $link = url('recruiter/employer_feedback_form.php') . '?t=' . $token;
    if (!preg_match('#^https?://#i', $link)) {
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        $link = ($https ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'] . '/' . ltrim($link, '/');
    }
    $_SESSION['fb_link'] = ['id' => $id, 'url' => $link];
}

if ($ready && $_SERVER['REQUEST_METHOD'] === 'POST') {
    rc_verify_csrf();
    $action = fb_text('action', 20);
    $id = (int)($_POST['id'] ?? 0);
    $error = null; $done = 'Saved.';
    try {
        $row = $id ? (fb_q($conn, 'SELECT * FROM recruiter_feedback_requests WHERE id=? AND recruiter_id=?', [$id, $me])[0] ?? null) : null;
        if ($action === 'create' || ($action === 'edit' && $row)) {
            $candidate = fb_text('candidate_name', 160);
            $stage = fb_text('stage', 20);
            $due = fb_text('due_date', 10);
            if (mb_strlen($candidate) < 2) $error = 'Enter the candidate name.';
            elseif (!isset(FB_STAGES[$stage])) $error = 'Choose a stage.';
            elseif ($due !== '' && (!preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $due, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1]))) $error = 'Enter a valid due date.';
            elseif ($action === 'edit') {
                fb_q($conn, 'UPDATE recruiter_feedback_requests SET candidate_name=?, stage=?, due_date=? WHERE id=?', [$candidate, $stage, $due ?: null, $id]);
                fb_event($conn, $id, $name, 'Updated request details');
            } else {
                /* The role decides the employer; a contact must belong to that employer. */
                $req = fb_q($conn, 'SELECT id, employer_id FROM recruiter_employer_requirements WHERE id=? AND created_by=?', [(int)($_POST['requirement_id'] ?? 0), $me])[0] ?? null;
                $contact = (int)($_POST['contact_id'] ?? 0);
                if (!$req) $error = 'Choose a role.';
                elseif ($contact && !fb_q($conn, 'SELECT id FROM recruiter_employer_contacts WHERE id=? AND employer_id=? AND is_active=1', [$contact, $req['employer_id']])) $error = 'That contact does not work for the employer of this role.';
                else {
                    fb_q($conn, 'INSERT INTO recruiter_feedback_requests (recruiter_id, employer_id, contact_id, requirement_id, candidate_name, stage, due_date) VALUES (?,?,?,?,?,?,?)',
                        [$me, $req['employer_id'], $contact ?: null, $req['id'], $candidate, $stage, $due ?: null]);
                    $id = (int)$conn->insert_id;
                    fb_event($conn, $id, $name, 'Feedback requested');
                    fb_issue_link($conn, $id);
                    rc_activity($conn, $me, 'employer_feedback_requested', 'Requested employer feedback on ' . $candidate, 'employer_feedback', $id);
                    $done = 'Request created. Copy the link below and send it to the employer.';
                }
            }
        } elseif (!$row) {
            $error = 'Request not found.';
        } elseif ($action === 'record') {
            $source = fb_text('source', 10);
            $error = isset(FB_SOURCES[$source]) ? fb_save_feedback($conn, $id, $source) : 'Choose how you received it.';
            if (!$error) fb_event($conn, $id, $name, 'Recorded feedback received by ' . FB_SOURCES[$source]);
        } elseif ($action === 'decide') {
            $decision = fb_text('decision', 10);
            $reason = fb_text('decision_reason', 500);
            if (!isset(FB_DECISIONS[$decision]) || $row['status'] === 'cancelled') $error = 'That decision cannot be saved.';
            elseif (in_array($decision, ['offer', 'hired'], true) && $row['status'] !== 'received') $error = 'Record the employer feedback before an offer or hire.';
            elseif (in_array($decision, ['hold', 'rejected'], true) && $reason === '') $error = 'Add a reason for holding or rejecting.';
            else {
                fb_q($conn, 'UPDATE recruiter_feedback_requests SET decision=?, decision_reason=?, decision_at=? WHERE id=?', [$decision, $reason, date('Y-m-d H:i:s'), $id]);
                $share = $decision !== 'pending' && !empty($_POST['share_decision']);
                fb_event($conn, $id, $name, 'Hiring decision: ' . FB_DECISIONS[$decision] . ($reason !== '' ? '. ' . $reason : ''), $share);
                if ($share) $done = 'Decision saved and shared on the employer link.';
                rc_activity($conn, $me, 'employer_hiring_decision', $row['candidate_name'] . ': ' . FB_DECISIONS[$decision], 'employer_feedback', $id);
            }
        } elseif ($action === 'note') {
            $body = fb_text('body', 2000);
            if ($body === '') $error = 'Write a message first.';
            else fb_event($conn, $id, $name, $body, !empty($_POST['is_shared']));
        } elseif ($action === 'link' && $row['status'] !== 'cancelled') {
            fb_issue_link($conn, $id);
            $done = 'New link created. Older links no longer work.';
        } elseif ($action === 'remind' && $row['status'] === 'awaiting') {
            fb_q($conn, 'UPDATE recruiter_feedback_requests SET reminder_count=reminder_count+1, last_reminded_at=? WHERE id=?', [date('Y-m-d H:i:s'), $id]);
            fb_event($conn, $id, $name, 'Logged a reminder to the employer');
        } elseif ($action === 'cancel' && $row['status'] !== 'cancelled') {
            fb_q($conn, "UPDATE recruiter_feedback_requests SET status='cancelled', token_hash=NULL, unseen=0 WHERE id=?", [$id]);
            fb_event($conn, $id, $name, 'Cancelled the request');
        } elseif ($action === 'reopen' && $row['status'] !== 'awaiting') {
            fb_q($conn, "UPDATE recruiter_feedback_requests SET status='awaiting', decision='pending', decision_reason='', decision_at=NULL, token_hash=NULL, unseen=0 WHERE id=?", [$id]);
            fb_event($conn, $id, $name, 'Reopened for new feedback' . ($row['recommendation'] ? '. Previous: ' . FB_RECOMMEND[$row['recommendation']] . ', ' . $row['rating_overall'] . '/5' : ''));
            $done = 'Reopened. Create a new link if the employer will submit it.';
        } else {
            $error = 'That action is not available for this request.';
        }
    } catch (Throwable $t) {
        error_log('employer_feedback: ' . $t->getMessage());
        $error = 'Could not save. Please try again.';
    }
    rc_flash($error ? 'danger' : 'success', $error ?: $done);
    header('Location: ' . $self . ($id ? '?id=' . $id : ''));
    exit;
}

$view = null; $rows = []; $events = []; $roles = []; $contacts = []; $stats = [];
$status = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$page = max(1, (int)($_GET['page'] ?? 1));
$today = date('Y-m-d');
if ($ready) {
    $from = 'FROM recruiter_feedback_requests f
        LEFT JOIN recruiter_employers e ON e.id = f.employer_id
        LEFT JOIN recruiter_employer_contacts c ON c.id = f.contact_id
        LEFT JOIN recruiter_employer_requirements r ON r.id = f.requirement_id';
    $cols = 'SELECT f.*, e.name AS employer_name, c.full_name AS contact_name, c.email AS contact_email, r.title AS role_title ';
    if (!empty($_GET['id'])) {
        $view = fb_q($conn, "$cols $from WHERE f.id=? AND f.recruiter_id=?", [(int)$_GET['id'], $me])[0] ?? null;
    }
    if ($view) {
        fb_q($conn, 'UPDATE recruiter_feedback_requests SET unseen=0 WHERE id=?', [$view['id']]);
        $events = fb_q($conn, 'SELECT * FROM recruiter_feedback_events WHERE request_id=? ORDER BY id DESC', [$view['id']]);
    } else {
        $stats = fb_q($conn, "SELECT COALESCE(SUM(status='awaiting'),0) a, COALESCE(SUM(status='awaiting' AND due_date < ?),0) o,
            COALESCE(SUM(status='received' AND decision='pending'),0) d, COALESCE(SUM(unseen=1),0) n
            FROM recruiter_feedback_requests WHERE recruiter_id=?", [$today, $me])[0];
        $where = 'WHERE f.recruiter_id=?'; $p = [$me];
        if (isset(FB_STATUSES[$status])) { $where .= ' AND f.status=?'; $p[] = $status; }
        elseif ($status === 'overdue') { $where .= " AND f.status='awaiting' AND f.due_date < ?"; $p[] = $today; }
        elseif ($status === 'decide') $where .= " AND f.status='received' AND f.decision='pending'";
        elseif ($status === 'new') $where .= ' AND f.unseen=1';
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $where .= ' AND (f.candidate_name LIKE ? OR e.name LIKE ? OR r.title LIKE ?)';
            array_push($p, $like, $like, $like);
        }
        $rows = fb_q($conn, "$cols $from $where ORDER BY f.unseen DESC, f.id DESC LIMIT 26 OFFSET " . (($page - 1) * 25), $p);
        $roles = fb_q($conn, "SELECT r.id, r.title, r.employer_id, e.name FROM recruiter_employer_requirements r JOIN recruiter_employers e ON e.id=r.employer_id WHERE r.status NOT IN ('filled','cancelled') AND r.created_by=? ORDER BY e.name, r.title", [$me]);
        $contacts = fb_q($conn, 'SELECT id, employer_id, full_name FROM recruiter_employer_contacts WHERE is_active=1 AND employer_id IN (SELECT employer_id FROM recruiter_employer_requirements WHERE created_by=?) ORDER BY full_name', [$me]);
    }
}
$link = null;
if ($view && ($_SESSION['fb_link']['id'] ?? 0) === (int)$view['id']) { $link = $_SESSION['fb_link']['url']; unset($_SESSION['fb_link']); }
$csrf = rc_csrf();

/** Opens a POST form with the hidden fields every action needs. */
$form = static function (string $action, int $id = 0, string $attr = '') use ($self, $csrf): void {
    echo '<form method="post" action="' . e($self) . '" ' . $attr . '><input type="hidden" name="csrf_token" value="' . e($csrf) . '"><input type="hidden" name="action" value="' . $action . '"><input type="hidden" name="id" value="' . $id . '">';
};
$options = static function (array $list, string $selected = ''): void {
    foreach ($list as $k => $v) echo '<option value="' . e((string)$k) . '"' . ((string)$k === $selected ? ' selected' : '') . '>' . e($v) . '</option>';
};

require __DIR__ . '/_layout_start.php';
?>
<style><?= FB_CSS ?></style>
<div class="fb">
<?php if (!$ready): ?>
<p class="fb-card">Open <a href="<?= url('recruiter/employer_engagement.php') ?>">Employer Engagement</a> once to set up employers, then return here.</p>

<?php elseif ($view): $vid = (int)$view['id']; ?>
<p><a href="<?= e($self) ?>">Back to all requests</a></p>
<div class="fb-card">
<h2><?= e($view['candidate_name']) ?></h2>
<p><?= e((string)$view['employer_name']) ?>, <?= e((string)$view['role_title']) ?>. <?= e(FB_STAGES[$view['stage']] ?? '') ?>.
Contact: <?= e($view['contact_name'] ?: 'none') ?>. Status: <strong><?= e(FB_STATUSES[$view['status']] ?? '') ?></strong>. Due: <?= e($view['due_date'] ?: 'not set') ?>. Reminders: <?= (int)$view['reminder_count'] ?>.</p>
<?php if ($link): ?>
<label>Employer link (shown once, valid <?= FB_LINK_DAYS ?> days)<input readonly value="<?= e($link) ?>" onfocus="this.select()"></label>
<p><a class="fb-btn" href="mailto:<?= e(rawurlencode((string)$view['contact_email'])) ?>?subject=<?= rawurlencode('Feedback on ' . $view['candidate_name']) ?>&amp;body=<?= rawurlencode("Please share your feedback here:\n" . $link) ?>">Email this link</a></p>
<?php endif; ?>
<div class="fb-grid">
<?php
$buttons = [];
if ($view['status'] !== 'cancelled') { $buttons['link'] = 'Create new link'; $buttons['cancel'] = 'Cancel request'; }
if ($view['status'] === 'awaiting') $buttons['remind'] = 'Log a reminder'; else $buttons['reopen'] = 'Reopen for feedback';
foreach ($buttons as $a => $label) { $form($a, $vid, $a === 'cancel' || $a === 'reopen' ? 'onsubmit="return confirm(\'Are you sure?\')"' : ''); echo '<button class="fb-btn">' . $label . '</button></form>'; }
?>
</div></div>

<?php if ($view['recommendation']): ?>
<div class="fb-card"><h3><?= $view['status'] === 'received' ? 'Employer feedback' : 'Previous feedback' ?></h3>
<p><strong><?= e(FB_RECOMMEND[$view['recommendation']] ?? '') ?></strong>.
<?php foreach (FB_RATINGS as $k => $label) if ($view[$k]) echo ' ' . e($label) . ': ' . (int)$view[$k] . '/5.'; ?></p>
<p><strong>Strengths:</strong> <?= nl2br(e($view['strengths'] ?: 'None given')) ?></p>
<p><strong>Concerns:</strong> <?= nl2br(e($view['concerns'] ?: 'None given')) ?></p>
<small>Received <?= e((string)$view['received_at']) ?> via <?= e(FB_SOURCES[$view['source']] ?? 'employer link') ?></small></div>
<?php endif; ?>

<?php if ($view['status'] === 'awaiting'): ?>
<details class="fb-card"><summary><strong>Record feedback received by phone, email or meeting</strong></summary>
<?php $form('record', $vid); ?><label>Received by<select name="source"><?php $options(FB_SOURCES); ?></select></label><?php fb_feedback_fields(); ?><button class="fb-btn">Save feedback</button></form></details>
<?php endif; ?>

<?php if ($view['status'] !== 'cancelled'): ?>
<div class="fb-card"><h3>Hiring decision</h3>
<?php $form('decide', $vid); ?><label>Decision<select name="decision"><?php $options(FB_DECISIONS, $view['decision']); ?></select></label>
<label>Reason or next steps<textarea name="decision_reason" maxlength="500"><?= e($view['decision_reason']) ?></textarea></label>
<label><span><input type="checkbox" name="share_decision" value="1" style="width:auto"> Share this decision and the reason with the employer</span></label><button class="fb-btn">Save decision</button></form>
<?php if ($view['decision'] !== 'pending'):
    $message = 'Hiring decision: ' . FB_DECISIONS[$view['decision']] . ($view['decision_reason'] !== '' ? '. ' . $view['decision_reason'] : '');
    $sent = null; /* newest decision the employer can see */
    foreach ($events as $ev) if ($ev['is_shared'] && strpos($ev['body'], 'Hiring decision: ') === 0) { $sent = $ev; break; }
    if ($sent && $sent['body'] === $message): ?>
<p>Shared with the employer on <?= e($sent['created_at']) ?>.</p>
<p><a class="fb-btn" href="mailto:<?= e(rawurlencode((string)$view['contact_email'])) ?>?subject=<?= rawurlencode('Hiring decision: ' . $view['candidate_name']) ?>&amp;body=<?= rawurlencode('Candidate: ' . $view['candidate_name'] . "\n" . $message) ?>">Email this decision</a></p>
<?php else: ?><p class="fb-flag">This decision has not been shared with the employer.</p><?php endif; endif; ?>
</div>
<details class="fb-card"><summary><strong>Edit request details</strong></summary>
<?php $form('edit', $vid); ?><label>Candidate<input name="candidate_name" maxlength="160" required value="<?= e($view['candidate_name']) ?>"></label>
<label>Stage<select name="stage"><?php $options(FB_STAGES, $view['stage']); ?></select></label>
<label>Due date<input type="date" name="due_date" value="<?= e((string)$view['due_date']) ?>"></label><button class="fb-btn">Save details</button></form></details>
<?php endif; ?>

<div class="fb-card"><h3>Discussion and history</h3>
<?php $form('note', $vid); ?><label>Message or note<textarea name="body" maxlength="2000" required></textarea></label>
<label><span><input type="checkbox" name="is_shared" value="1" style="width:auto"> Show to the employer on their link</span></label><button class="fb-btn">Add</button></form>
<?php foreach ($events as $ev): ?>
<div class="fb-event"><strong><?= e($ev['author']) ?></strong> <small><?= e($ev['created_at']) ?>, <?= $ev['is_shared'] ? 'shared' : 'internal' ?></small><br><?= e($ev['body']) ?></div>
<?php endforeach; ?></div>

<?php else: ?>
<div class="fb-grid">
<?php foreach (['awaiting' => ['a', 'Awaiting feedback'], 'overdue' => ['o', 'Overdue'], 'decide' => ['d', 'Need a decision'], 'new' => ['n', 'New from employers']] as $k => [$col, $label]): ?>
<a class="fb-card" href="<?= e($self) ?>?status=<?= $k ?>" style="color:inherit;text-decoration:none"><h2><?= (int)$stats[$col] ?></h2><?= $label ?></a>
<?php endforeach; ?></div>

<details class="fb-card"><summary><strong>Request feedback</strong></summary>
<?php if (!$roles): ?><p>Capture an open requirement in <a href="<?= url('recruiter/employer_engagement.php') ?>?tab=requirements">Employer Engagement</a> first.</p>
<?php else: $form('create'); ?>
<label>Role<select name="requirement_id" id="fbRole" required><option value="">Choose</option>
<?php foreach ($roles as $r): ?><option value="<?= (int)$r['id'] ?>" data-emp="<?= (int)$r['employer_id'] ?>"><?= e($r['name'] . ': ' . $r['title']) ?></option><?php endforeach; ?></select></label>
<label>Employer contact (optional)<select name="contact_id" id="fbContact"><option value="">None</option>
<?php foreach ($contacts as $c): ?><option value="<?= (int)$c['id'] ?>" data-emp="<?= (int)$c['employer_id'] ?>"><?= e($c['full_name']) ?></option><?php endforeach; ?></select></label>
<label>Candidate name<input name="candidate_name" maxlength="160" required></label>
<label>Stage<select name="stage"><?php $options(FB_STAGES); ?></select></label>
<label>Feedback due<input type="date" name="due_date" min="<?= $today ?>"></label><button class="fb-btn">Create request</button></form>
<?php endif; ?></details>

<form method="get" action="<?= e($self) ?>" class="fb-card fb-grid">
<label>Search<input name="q" value="<?= e($q) ?>" placeholder="Candidate, employer or role"></label>
<label>Show<select name="status"><option value="">All requests</option><?php $options(FB_STATUSES + ['overdue' => 'Overdue', 'decide' => 'Need a decision', 'new' => 'New from employers'], $status); ?></select></label>
<div><button class="fb-btn">Filter</button></div></form>

<div class="fb-card fb-scroll">
<?php if (!$rows): ?><p>No feedback requests match. Use “Request feedback” to start one.</p><?php else: ?>
<table><thead><tr><th>Candidate</th><th>Employer and role</th><th>Status</th><th>Due</th><th>Recommendation</th><th>Decision</th></tr></thead><tbody>
<?php foreach (array_slice($rows, 0, 25) as $r): $late = $r['status'] === 'awaiting' && $r['due_date'] && $r['due_date'] < $today; ?>
<tr><td><a href="<?= e($self) ?>?id=<?= (int)$r['id'] ?>"><?= e($r['candidate_name']) ?></a><?= $r['unseen'] ? ' <span class="fb-flag">New</span>' : '' ?></td>
<td><?= e((string)$r['employer_name']) ?><br><small><?= e((string)$r['role_title']) ?></small></td>
<td><?= e(FB_STATUSES[$r['status']] ?? '') ?></td>
<td<?= $late ? ' class="fb-flag"' : '' ?>><?= e($r['due_date'] ?: '—') ?><?= $late ? ' (overdue)' : '' ?></td>
<td><?= e(FB_RECOMMEND[$r['recommendation']] ?? '—') ?></td><td><?= e(FB_DECISIONS[$r['decision']] ?? '') ?></td></tr>
<?php endforeach; ?></tbody></table>
<?php endif; ?>
<p><?php $base = $self . '?' . http_build_query(['q' => $q, 'status' => $status]);
if ($page > 1) echo '<a href="' . e($base . '&page=' . ($page - 1)) . '">Previous</a> ';
if (count($rows) > 25) echo '<a href="' . e($base . '&page=' . ($page + 1)) . '">Next</a>'; ?></p></div>
<script>
(function(){var r=document.getElementById('fbRole'),c=document.getElementById('fbContact');if(!r||!c)return;
var all=[].slice.call(c.options,1);function s(){var o=r.options[r.selectedIndex],e=o&&o.getAttribute('data-emp');while(c.options.length>1)c.remove(1);
all.forEach(function(x){if(x.getAttribute('data-emp')===e)c.add(x);});c.selectedIndex=0;}r.addEventListener('change',s);s();})();
</script>
<?php endif; ?>
</div>
<?php require __DIR__ . '/_layout_end.php'; ?>
