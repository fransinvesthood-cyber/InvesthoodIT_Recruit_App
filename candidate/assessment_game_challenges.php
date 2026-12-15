<?php
/** Candidate chess invitations and daily Zip leaderboard. */
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('candidate');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
$candidateId = (int) current_user_id();
$payload = json_decode(file_get_contents('php://input'), true) ?: [];
$action = (string)($payload['action'] ?? $_GET['action'] ?? '');
function challenge_json(bool $success, string $message, array $extra = []): never {
    http_response_code($success ? 200 : 400);
    echo json_encode(['success' => $success, 'message' => $message] + $extra);
    exit;
}
function candidate_user_schema(): array {
    static $schema = null;
    if ($schema !== null) return $schema;
    $columns = Database::fetchAll('SHOW COLUMNS FROM users');
    $names = array_column($columns, 'Field');
    $id = in_array('id', $names, true) ? 'id' : null;
    $first = in_array('first_name', $names, true) ? 'first_name' : (in_array('firstname', $names, true) ? 'firstname' : null);
    $last = in_array('last_name', $names, true) ? 'last_name' : (in_array('lastname', $names, true) ? 'lastname' : null);
    $full = in_array('full_name', $names, true) ? 'full_name' : (in_array('display_name', $names, true) ? 'display_name' : (in_array('name', $names, true) ? 'name' : (in_array('username', $names, true) ? 'username' : null)));
    $role = in_array('role', $names, true) ? 'role' : (in_array('user_role', $names, true) ? 'user_role' : (in_array('account_type', $names, true) ? 'account_type' : (in_array('role_id', $names, true) ? 'role_id' : null)));
    $active = in_array('is_active', $names, true) ? 'is_active' : (in_array('status', $names, true) ? 'status' : null);
    if (!$id || (!$full && !$first)) throw new RuntimeException('Could not identify candidate names in the users table.');
    if (!$role) throw new RuntimeException('Could not identify the candidate role field; refusing to expose non-candidate accounts.');
    $parts = [];
    if ($full) $parts[] = "NULLIF(TRIM(u.`$full`), '')";
    if ($first && $last) $parts[] = "NULLIF(TRIM(CONCAT(u.`$first`, ' ', u.`$last`)), '')";
    elseif ($first) $parts[] = "NULLIF(TRIM(u.`$first`), '')";
    $schema = ['id'=>$id,'name'=>'COALESCE('.implode(',', $parts).", CONCAT('Candidate ', u.`$id`))",'role'=>$role,'active'=>$active];
    if ($role === 'role_id') {
        $roleCols = array_column(Database::fetchAll('SHOW COLUMNS FROM roles'), 'Field');
        $schema['role_join'] = in_array('id', $roleCols, true) && in_array('name', $roleCols, true) ? ' JOIN roles r ON r.id = u.role_id ' : '';
    } else $schema['role_join'] = '';
    return $schema;
}
function candidate_filter(array $schema): string {
    $where = [];
    if ($schema['role'] && $schema['role'] !== 'role_id') $where[] = "LOWER(u.`{$schema['role']}`) = 'candidate'";
    elseif ($schema['role'] === 'role_id' && $schema['role_join']) $where[] = "LOWER(r.name) = 'candidate'";
    if ($schema['active'] === 'is_active') $where[] = 'u.`is_active` = 1';
    elseif ($schema['active'] === 'status') $where[] = "LOWER(u.`status`) IN ('active','approved','enabled')";
    return $where ? ' AND '.implode(' AND ', $where) : '';
}
try {
    // Daily MEANDER leaderboard: fastest valid full-grid completion first.
    if ($action === 'crossword_leaderboard' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $schema = candidate_user_schema();
        $rows = Database::fetchAll("SELECT s.duration_seconds, s.completed_at, {$schema['name']} AS candidate_name FROM candidate_meander_scores s JOIN users u ON u.`{$schema['id']}` = s.candidate_id {$schema['role_join']} WHERE DATE(s.completed_at) = CURDATE() ORDER BY s.duration_seconds ASC, s.completed_at ASC LIMIT 20");
        challenge_json(true, 'Today’s fastest MEANDER times loaded.', ['results'=>$rows]);
    }
    if ($action === 'zip_leaderboard' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $schema = candidate_user_schema();
        $rows = Database::fetchAll("SELECT s.duration_seconds, s.completed_at, {$schema['name']} AS candidate_name FROM candidate_zip_scores s JOIN users u ON u.`{$schema['id']}` = s.candidate_id {$schema['role_join']} WHERE DATE(s.completed_at) = CURDATE() ORDER BY s.duration_seconds ASC, s.completed_at ASC LIMIT 20");
        challenge_json(true, 'Today’s fastest Zip times loaded.', ['results'=>$rows]);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') challenge_json(false, 'POST is required.');
    $_POST['csrf_token'] = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!validate_csrf()) challenge_json(false, 'Your session security token has expired. Refresh the page.');
    $schema = candidate_user_schema();
    $filter = candidate_filter($schema);
    if ($action === 'candidates') {
        $rows = Database::fetchAll("SELECT u.`{$schema['id']}` AS id, {$schema['name']} AS name FROM users u {$schema['role_join']} WHERE u.`{$schema['id']}` <> ? $filter ORDER BY name ASC LIMIT 500", 'i', [$candidateId]);
        challenge_json(true, 'Registered candidates loaded.', ['candidates'=>$rows]);
    }
    if ($action === 'send') {
        $opponentId = (int)($payload['opponent_id'] ?? 0);
        if ($opponentId < 1 || $opponentId === $candidateId) challenge_json(false, 'Select another candidate.');
        $opponent = Database::fetchOne("SELECT u.`{$schema['id']}` AS id, {$schema['name']} AS name FROM users u {$schema['role_join']} WHERE u.`{$schema['id']}` = ? $filter LIMIT 1", 'i', [$opponentId]);
        if (!$opponent) challenge_json(false, 'That candidate is not available for a challenge.');
        $existing = Database::fetchOne("SELECT id FROM candidate_game_challenges WHERE challenger_id = ? AND opponent_id = ? AND status = 'pending' LIMIT 1", 'ii', [$candidateId, $opponentId]);
        if ($existing) challenge_json(true, 'A challenge invitation is already pending for '.$opponent['name'].'.');
        Database::execute("INSERT INTO candidate_game_challenges (challenger_id, opponent_id, game_type, status, created_at) VALUES (?, ?, 'chess', 'pending', NOW())", 'ii', [$candidateId, $opponentId]);
        challenge_json(true, 'Chess challenge invitation sent to '.$opponent['name'].'.');
    }
    if ($action === 'inbox') {
        $rows = Database::fetchAll("SELECT c.id, c.created_at, {$schema['name']} AS challenger_name FROM candidate_game_challenges c JOIN users u ON u.`{$schema['id']}` = c.challenger_id {$schema['role_join']} WHERE c.opponent_id = ? AND c.game_type = 'chess' AND c.status = 'pending' ORDER BY c.created_at DESC LIMIT 20", 'i', [$candidateId]);
        challenge_json(true, 'Pending invitations loaded.', ['challenges'=>$rows]);
    }
    if ($action === 'respond') {
        $id = (int)($payload['challenge_id'] ?? 0); $decision = (string)($payload['decision'] ?? '');
        if ($id < 1 || !in_array($decision, ['accepted','declined'], true)) challenge_json(false, 'Invalid challenge response.');
        $row = Database::fetchOne("SELECT id FROM candidate_game_challenges WHERE id = ? AND opponent_id = ? AND status = 'pending'", 'ii', [$id, $candidateId]);
        if (!$row) challenge_json(false, 'That invitation is no longer pending.');
        Database::execute("UPDATE candidate_game_challenges SET status = ?, responded_at = NOW() WHERE id = ? AND opponent_id = ? AND status = 'pending'", 'sii', [$decision, $id, $candidateId]);
        challenge_json(true, $decision === 'accepted' ? 'Challenge accepted. Both candidates can now arrange the match.' : 'Challenge declined.');
    }
    if ($action === 'crossword_score') {
        $seconds = (int)($payload['duration_seconds'] ?? 0);
        $hints = (int)($payload['hints_used'] ?? 0);
        $mistakes = (int)($payload['mistakes'] ?? 0);
        $backtracks = (int)($payload['backtracks'] ?? 0);
        $wordSet = (int)($payload['word_set'] ?? 1);
        if ($seconds < 1 || $seconds > 86400 || $hints < 0 || $hints > 100 || $mistakes < 0 || $mistakes > 10000 || $backtracks < 0 || $backtracks > 10000 || $wordSet < 1 || $wordSet > 1000) {
            challenge_json(false, 'Invalid MEANDER result.');
        }
        Database::execute('INSERT INTO candidate_meander_scores (candidate_id, duration_seconds, hints_used, mistakes, backtracks, word_set, completed_at) VALUES (?, ?, ?, ?, ?, ?, NOW())', 'iiiiii', [$candidateId, $seconds, $hints, $mistakes, $backtracks, $wordSet]);
        challenge_json(true, 'Your MEANDER completion time was recorded.');
    }
    if ($action === 'zip_score') {
        $seconds = (int)($payload['duration_seconds'] ?? 0); $count = (int)($payload['checkpoint_count'] ?? 0);
        if ($seconds < 1 || $seconds > 86400 || $count < 7 || $count > 15) challenge_json(false, 'Invalid Zip result.');
        Database::execute('INSERT INTO candidate_zip_scores (candidate_id, duration_seconds, checkpoint_count, completed_at) VALUES (?, ?, ?, NOW())', 'iii', [$candidateId, $seconds, $count]);
        challenge_json(true, 'Your completion time was recorded.');
    }
    challenge_json(false, 'Unknown game action.');
} catch (Throwable $e) {
    error_log('Candidate game service error: '.$e->getMessage());
    challenge_json(false, 'Game service is unavailable. Confirm that the required database migrations have been installed and the users table has supported candidate name fields.');
}
