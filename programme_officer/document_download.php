<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('programme_officer');
require_once __DIR__ . '/_helpers.php';

$user = current_user();
$officerId = (int) ($user['user_id'] ?? 0);
$documentIdValue = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
$documentId = $documentIdValue === false ? 0 : (int) $documentIdValue;
if ($officerId <= 0 || $documentId <= 0) {
    http_response_code(400);
    exit('Invalid document request.');
}

$conn = Database::getConnection();
$scope = po_scope($conn, 'p', 'c');
if (po_scope_mode($scope) === 'none') {
    http_response_code(403);
    exit('Access scope unavailable.');
}
$scopeCondition = po_scope_condition($scope);
$stmt = $conn->prepare("
    SELECT d.file_path, d.original_name, d.mime_type, d.file_size
    FROM programme_documents d
    INNER JOIN programme_doc_requirements r ON r.id = d.requirement_id
    INNER JOIN programmes p ON p.id = r.programme_id
    LEFT JOIN cohorts c
        ON c.programme_id = p.id
       AND (r.cohort_id IS NULL OR c.id = r.cohort_id)
    WHERE d.id = ? AND {$scopeCondition}
    LIMIT 1
");
if (!$stmt) {
    throw new RuntimeException('Unable to prepare document download: ' . $conn->error);
}
$stmt->bind_param('ii', $documentId, $officerId);
$stmt->execute();
$document = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$document) {
    http_response_code(404);
    exit('Document not found.');
}

$path = FileUploader::path('documents', (string) $document['file_path']);
if (!$path) {
    http_response_code(404);
    exit('Document file not found.');
}

$mime = in_array($document['mime_type'], ALLOWED_DOCUMENT_MIMES, true)
    ? $document['mime_type']
    : 'application/octet-stream';
header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="' . rawurlencode((string) $document['original_name']) . '"');
header('Content-Length: ' . (int) $document['file_size']);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($path);
exit;
