<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('assessor');

$user = current_user();
$assessorId = (int)($user['id'] ?? $user['user_id'] ?? 0);
require_once __DIR__ . '/../includes/integrity_helpers.php';

$conn = Database::getConnection();
integrity_ensure_schema($conn);

$eid = (int)($_GET['eid'] ?? 0);
if ($eid <= 0) { http_response_code(400); exit('Missing evidence id.'); }

$stmt = $conn->prepare(
    "SELECT e.*, ir.assessor_id, ir.reported_by
       FROM assessment_irregularity_evidence e
       JOIN assessment_irregularities ir ON ir.id = e.irregularity_id
      WHERE e.id = ? LIMIT 1"
);
if (!$stmt) { http_response_code(500); exit('Lookup failed.'); }
$stmt->bind_param('i', $eid);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row) { http_response_code(404); exit('Evidence not found.'); }
if ((int)$row['assessor_id'] !== $assessorId && (int)$row['reported_by'] !== $assessorId) {
    http_response_code(403); exit('You do not have access to this evidence.');
}

$abs = dirname(__DIR__) . '/' . ltrim((string)$row['file_path'], '/');
if (!is_file($abs)) { http_response_code(404); exit('File missing on disk.'); }

$downloadName = (string)($row['file_name'] ?? basename($abs));
$mime = (string)($row['mime_type'] ?? 'application/octet-stream');
if ($mime === '') $mime = 'application/octet-stream';

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($abs));
header('Content-Disposition: attachment; filename="' . rawurlencode($downloadName) . '"');
header('X-Content-Type-Options: nosniff');
readfile($abs);
exit;