<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('programme_officer');
require_once __DIR__ . '/_helpers.php';

$user = current_user();
$officerId = (int) ($user['user_id'] ?? 0);
if ($officerId <= 0) {
    http_response_code(403);
    exit('Invalid Programme Officer account.');
}

$conn = Database::getConnection();
$scope = po_scope($conn, 'p', 'c');
$scopeMode = po_scope_mode($scope);
$scopeCondition = po_scope_condition($scope);
$currentPage = 'documentation';
$pageTitle = 'Documentation & Compliance';
$flashes = render_flashes();
$errors = [];
$docTypes = [
    'plan' => 'Plan',
    'report' => 'Report',
    'register' => 'Register',
    'consent' => 'Consent',
    'certificate' => 'Certificate',
    'policy' => 'Policy',
    'financial' => 'Financial',
    'other' => 'Other',
];
$docStatuses = [
    'submitted' => 'Submitted',
    'approved' => 'Approved',
    'rejected' => 'Rejected',
    'superseded' => 'Superseded',
];
$tableNames = [
    'programme_doc_requirements',
    'programme_documents',
    'programme_doc_history',
];
$moduleReady = true;
foreach ($tableNames as $tableName) {
    $tableResult = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($tableName) . "'");
    if (!$tableResult) {
        throw new RuntimeException('Unable to check documentation schema: ' . $conn->error);
    }
    if ($tableResult->num_rows === 0) {
        $moduleReady = false;
        break;
    }
}

$form = [
    'id' => 0,
    'programme_id' => 0,
    'cohort_id' => 0,
    'title' => '',
    'description' => '',
    'doc_type' => 'other',
    'is_mandatory' => 1,
    'due_date' => '',
    'validity_months' => '',
    'owner_id' => 0,
];
$programmes = [];
$cohorts = [];
$owners = [];

$requirementInScope = static function (int $requirementId) use ($conn, $scopeCondition, $officerId): ?array {
    $stmt = $conn->prepare("
        SELECT r.id, r.programme_id, r.cohort_id, r.status, r.title
        FROM programme_doc_requirements r
        INNER JOIN programmes p ON p.id = r.programme_id
        LEFT JOIN cohorts c
            ON c.programme_id = p.id
           AND (r.cohort_id IS NULL OR c.id = r.cohort_id)
        WHERE r.id = ? AND {$scopeCondition}
        LIMIT 1
    ");
    if (!$stmt) {
        throw new RuntimeException('Unable to validate requirement scope: ' . $conn->error);
    }
    $stmt->bind_param('ii', $requirementId, $officerId);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();
    return $result;
};

$writeHistory = static function (
    int $requirementId,
    ?int $documentId,
    string $action,
    ?string $fromValue = null,
    ?string $toValue = null,
    ?string $comment = null
) use ($conn, $officerId): void {
    $stmt = $conn->prepare("
        INSERT INTO programme_doc_history
            (requirement_id, document_id, user_id, action, from_value, to_value, comment)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    if (!$stmt) {
        throw new RuntimeException('Unable to prepare documentation history: ' . $conn->error);
    }
    $stmt->bind_param(
        'iiissss',
        $requirementId,
        $documentId,
        $officerId,
        $action,
        $fromValue,
        $toValue,
        $comment
    );
    $stmt->execute();
    $stmt->close();
};

$validDate = static function (string $value): bool {
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
};

if ($moduleReady && $scopeMode !== 'none') {
    $stmt = $conn->prepare("
        SELECT DISTINCT p.id, p.name
        FROM programmes p
        LEFT JOIN cohorts c ON c.programme_id = p.id
        WHERE {$scopeCondition}
        ORDER BY p.name
    ");
    if (!$stmt) {
        throw new RuntimeException('Unable to load programmes: ' . $conn->error);
    }
    $stmt->bind_param('i', $officerId);
    $stmt->execute();
    $programmes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $stmt = $conn->prepare("
        SELECT DISTINCT u.id, CONCAT_WS(' ', u.first_name, u.last_name) AS owner_name
        FROM users u
        INNER JOIN roles r ON r.id = u.role_id
        WHERE r.slug IN ('programme_officer', 'programme_manager')
        ORDER BY owner_name
    ");
    if (!$stmt) {
        throw new RuntimeException('Unable to load document owners: ' . $conn->error);
    }
    $stmt->execute();
    $owners = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $stmt = $conn->prepare("
        SELECT DISTINCT c.id, c.name, c.programme_id
        FROM cohorts c
        INNER JOIN programmes p ON p.id = c.programme_id
        WHERE {$scopeCondition}
        ORDER BY c.name
    ");
    if (!$stmt) {
        throw new RuntimeException('Unable to load cohorts: ' . $conn->error);
    }
    $stmt->bind_param('i', $officerId);
    $stmt->execute();
    $cohorts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $editIdValue = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT);
    $editId = $editIdValue === false ? 0 : (int) $editIdValue;
    if ($editId > 0) {
        $editing = $requirementInScope($editId);
        if ($editing) {
            $stmt = $conn->prepare("
                SELECT id, programme_id, cohort_id, title, description, doc_type,
                       is_mandatory, due_date, validity_months, owner_id
                FROM programme_doc_requirements
                WHERE id = ?
                LIMIT 1
            ");
            if (!$stmt) {
                throw new RuntimeException('Unable to load requirement: ' . $conn->error);
            }
            $stmt->bind_param('i', $editId);
            $stmt->execute();
            $loadedForm = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($loadedForm) {
                $form = array_merge($form, $loadedForm);
                $form['id'] = (int) $form['id'];
                $form['programme_id'] = (int) $form['programme_id'];
                $form['cohort_id'] = (int) ($form['cohort_id'] ?? 0);
                $form['is_mandatory'] = (int) $form['is_mandatory'];
                $form['owner_id'] = (int) ($form['owner_id'] ?? 0);
                $form['validity_months'] = (string) ($form['validity_months'] ?? '');
                $form['due_date'] = (string) ($form['due_date'] ?? '');
            }
        } else {
            $errors[] = 'The selected requirement is not available in your programme scope.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf()) {
        $errors[] = 'Your session validation failed. Refresh the page and try again.';
    } elseif (!$moduleReady) {
        $errors[] = 'Import database/programme_documentation_compliance.sql before using this module.';
    } elseif ($scopeMode === 'none') {
        $errors[] = 'Programme Officer assignment scope is not configured.';
    } else {
        $actionValue = $_POST['action'] ?? '';
        $action = is_string($actionValue) ? $actionValue : '';

        if ($action === 'save_requirement') {
            $rawValues = [];
            foreach (['title', 'description', 'doc_type', 'due_date'] as $field) {
                $rawValues[$field] = $_POST[$field] ?? '';
                if (!is_string($rawValues[$field])) {
                    $errors[] = 'Requirement fields must be plain text.';
                    $rawValues[$field] = '';
                }
            }
            $idValue = filter_var($_POST['requirement_id'] ?? 0, FILTER_VALIDATE_INT);
            $programmeValue = filter_var($_POST['programme_id'] ?? null, FILTER_VALIDATE_INT);
            $cohortValue = filter_var($_POST['cohort_id'] ?? 0, FILTER_VALIDATE_INT);
            $validityValue = filter_var($_POST['validity_months'] ?? '', FILTER_VALIDATE_INT);
            $ownerValue = filter_var($_POST['owner_id'] ?? 0, FILTER_VALIDATE_INT);
            $form['id'] = $idValue === false ? 0 : (int) $idValue;
            $form['programme_id'] = $programmeValue === false ? 0 : (int) $programmeValue;
            $form['cohort_id'] = $cohortValue === false ? 0 : (int) $cohortValue;
            $form['title'] = trim($rawValues['title']);
            $form['description'] = trim($rawValues['description']);
            $form['doc_type'] = $rawValues['doc_type'];
            $mandatoryValue = $_POST['is_mandatory'] ?? null;
            $form['is_mandatory'] = $mandatoryValue === '1' ? 1 : 0;
            if ($mandatoryValue !== null && $mandatoryValue !== '1') {
                $errors[] = 'Choose a valid mandatory status.';
            }
            $form['due_date'] = trim($rawValues['due_date']);
            $form['validity_months'] = is_string($_POST['validity_months'] ?? '') ? trim((string) ($_POST['validity_months'] ?? '')) : '';
            $form['owner_id'] = $ownerValue === false ? 0 : (int) $ownerValue;

            if ($idValue === false || $programmeValue === false || $cohortValue === false || $ownerValue === false) {
                $errors[] = 'Choose valid programme, cohort, owner and requirement values.';
            }
            if (!is_string($_POST['validity_months'] ?? '')) {
                $errors[] = 'Validity must be entered as a whole number of months.';
            }
            if ($form['title'] === '' || mb_strlen($form['title']) > 190) {
                $errors[] = 'Enter a requirement title (maximum 190 characters).';
            }
            if (mb_strlen($form['description']) > 5000) {
                $errors[] = 'The description must be 5,000 characters or fewer.';
            }
            if (!isset($docTypes[$form['doc_type']])) {
                $errors[] = 'Choose a valid document type.';
            }
            if ($form['programme_id'] <= 0) {
                $errors[] = 'Select a programme.';
            }
            if ($form['due_date'] !== '' && !$validDate($form['due_date'])) {
                $errors[] = 'Choose a valid due date.';
            }
            if ($form['validity_months'] !== '' && ($validityValue === false || $validityValue < 1 || $validityValue > 255)) {
                $errors[] = 'Validity must be between 1 and 255 months.';
            }
            if ($scopeMode === 'cohort' && $form['cohort_id'] <= 0) {
                $errors[] = 'Select an assigned cohort for this requirement.';
            }

            $validProgramme = false;
            if ($form['programme_id'] > 0) {
                $stmt = $conn->prepare("
                    SELECT p.id
                    FROM programmes p
                    LEFT JOIN cohorts c ON c.programme_id = p.id
                    WHERE p.id = ? AND {$scopeCondition}
                    LIMIT 1
                ");
                if (!$stmt) {
                    throw new RuntimeException('Unable to validate programme scope: ' . $conn->error);
                }
                $stmt->bind_param('ii', $form['programme_id'], $officerId);
                $stmt->execute();
                $validProgramme = (bool) $stmt->get_result()->fetch_assoc();
                $stmt->close();
            }
            if (!$validProgramme) {
                $errors[] = 'Select a programme in your permitted scope.';
            }

            if ($form['cohort_id'] > 0 && $form['programme_id'] > 0) {
                $stmt = $conn->prepare("
                    SELECT c.id
                    FROM cohorts c
                    INNER JOIN programmes p ON p.id = c.programme_id
                    WHERE c.id = ? AND c.programme_id = ? AND {$scopeCondition}
                    LIMIT 1
                ");
                if (!$stmt) {
                    throw new RuntimeException('Unable to validate cohort scope: ' . $conn->error);
                }
                $stmt->bind_param('iii', $form['cohort_id'], $form['programme_id'], $officerId);
                $stmt->execute();
                $validCohort = (bool) $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if (!$validCohort) {
                    $errors[] = 'Select a cohort in the programme and your permitted scope.';
                }
            }

            if ($form['cohort_id'] > 0 && $form['programme_id'] <= 0) {
                $errors[] = 'Select a programme that contains the selected cohort.';
            }
            if ($form['owner_id'] > 0) {
                $validOwner = false;
                foreach ($owners as $owner) {
                    if ((int) $owner['id'] === $form['owner_id']) {
                        $validOwner = true;
                        break;
                    }
                }
                if (!$validOwner) {
                    $errors[] = 'Choose a valid Programme Officer or Programme Manager as the owner.';
                }
            }

            $existingRequirement = null;
            if ($form['id'] > 0) {
                $existingRequirement = $requirementInScope($form['id']);
                if (!$existingRequirement) {
                    $errors[] = 'The requirement to edit is not available in your programme scope.';
                }
            }

            if (!$errors) {
                $cohortId = $form['cohort_id'] > 0 ? $form['cohort_id'] : null;
                $description = $form['description'] !== '' ? $form['description'] : null;
                $dueDate = $form['due_date'] !== '' ? $form['due_date'] : null;
                $validityMonths = $form['validity_months'] !== '' ? (int) $form['validity_months'] : null;
                $ownerId = $form['owner_id'] > 0 ? $form['owner_id'] : null;

                if ($existingRequirement) {
                    $stmt = $conn->prepare("
                        UPDATE programme_doc_requirements
                        SET programme_id = ?, cohort_id = ?, title = ?, description = ?,
                            doc_type = ?, is_mandatory = ?, due_date = ?,
                            validity_months = ?, owner_id = ?
                        WHERE id = ?
                    ");
                    if (!$stmt) {
                        throw new RuntimeException('Unable to prepare requirement update: ' . $conn->error);
                    }
                    $stmt->bind_param(
                        'iisssisiii',
                        $form['programme_id'],
                        $cohortId,
                        $form['title'],
                        $description,
                        $form['doc_type'],
                        $form['is_mandatory'],
                        $dueDate,
                        $validityMonths,
                        $ownerId,
                        $form['id']
                    );
                    $stmt->execute();
                    $stmt->close();
                    $writeHistory(
                        $form['id'],
                        null,
                        'requirement_updated',
                        (string) $existingRequirement['title'],
                        $form['title'],
                        'Requirement details updated.'
                    );
                    set_flash('success', 'Requirement updated', 'The compliance requirement has been updated.');
                } else {
                    $stmt = $conn->prepare("
                        INSERT INTO programme_doc_requirements
                            (programme_id, cohort_id, title, description, doc_type, is_mandatory,
                             due_date, validity_months, owner_id, created_by)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    if (!$stmt) {
                        throw new RuntimeException('Unable to prepare requirement: ' . $conn->error);
                    }
                    $stmt->bind_param(
                        'iisssisiii',
                        $form['programme_id'],
                        $cohortId,
                        $form['title'],
                        $description,
                        $form['doc_type'],
                        $form['is_mandatory'],
                        $dueDate,
                        $validityMonths,
                        $ownerId,
                        $officerId
                    );
                    $stmt->execute();
                    $requirementId = (int) $conn->insert_id;
                    $stmt->close();
                    $writeHistory($requirementId, null, 'requirement_created', null, $form['title']);
                    set_flash('success', 'Requirement created', 'The compliance requirement has been added.');
                }
                safe_redirect('programme_officer/documentation.php');
            }
        } elseif ($action === 'archive_requirement') {
            $requirementIdValue = filter_var($_POST['requirement_id'] ?? null, FILTER_VALIDATE_INT);
            $requirementId = $requirementIdValue === false ? 0 : (int) $requirementIdValue;
            $targetStatusValue = $_POST['target_status'] ?? '';
            $targetStatus = is_string($targetStatusValue) ? $targetStatusValue : '';
            if (!in_array($targetStatus, ['active', 'archived'], true)) {
                $errors[] = 'Choose a valid requirement status.';
            } elseif ($requirementId <= 0 || !$requirementInScope($requirementId)) {
                $errors[] = 'The selected requirement is not available in your programme scope.';
            } else {
                $stmt = $conn->prepare('SELECT status FROM programme_doc_requirements WHERE id = ? LIMIT 1');
                if (!$stmt) {
                    throw new RuntimeException('Unable to load requirement status: ' . $conn->error);
                }
                $stmt->bind_param('i', $requirementId);
                $stmt->execute();
                $oldStatus = (string) ($stmt->get_result()->fetch_assoc()['status'] ?? '');
                $stmt->close();
                if ($oldStatus !== $targetStatus) {
                    $stmt = $conn->prepare('UPDATE programme_doc_requirements SET status = ? WHERE id = ?');
                    if (!$stmt) {
                        throw new RuntimeException('Unable to update requirement status: ' . $conn->error);
                    }
                    $stmt->bind_param('si', $targetStatus, $requirementId);
                    $stmt->execute();
                    $stmt->close();
                    $writeHistory($requirementId, null, 'requirement_status_changed', $oldStatus, $targetStatus);
                }
                set_flash('success', $targetStatus === 'archived' ? 'Requirement archived' : 'Requirement restored', 'The requirement status has been updated.');
                safe_redirect('programme_officer/documentation.php');
            }
        } elseif ($action === 'upload_document') {
            $requirementIdValue = filter_var($_POST['requirement_id'] ?? null, FILTER_VALIDATE_INT);
            $requirementId = $requirementIdValue === false ? 0 : (int) $requirementIdValue;
            $notesValue = $_POST['notes'] ?? '';
            $notes = is_string($notesValue) ? trim($notesValue) : '';
            if ($requirementId <= 0 || !$requirementInScope($requirementId)) {
                $errors[] = 'The selected requirement is not available in your programme scope.';
            } elseif (!is_string($notesValue)) {
                $errors[] = 'Document notes must be plain text.';
            } elseif (mb_strlen($notes) > 1000) {
                $errors[] = 'Document notes must be 1,000 characters or fewer.';
            } elseif (!isset($_FILES['document_file']) || !is_array($_FILES['document_file'])) {
                $errors[] = 'Select a document to upload.';
            } else {
                $stmt = $conn->prepare('SELECT status FROM programme_doc_requirements WHERE id = ? LIMIT 1');
                if (!$stmt) {
                    throw new RuntimeException('Unable to check requirement status: ' . $conn->error);
                }
                $stmt->bind_param('i', $requirementId);
                $stmt->execute();
                $requirementStatus = (string) ($stmt->get_result()->fetch_assoc()['status'] ?? '');
                $stmt->close();
                if ($requirementStatus !== 'active') {
                    $errors[] = 'Restore this archived requirement before uploading a document.';
                } else {
                    $upload = FileUploader::uploadDocument($_FILES['document_file']);
                    if (empty($upload['success'])) {
                        $errors[] = (string) ($upload['message'] ?? 'The document could not be uploaded.');
                    } else {
                        $storedFilename = (string) $upload['stored_filename'];
                        $transactionStarted = false;
                        try {
                            $conn->begin_transaction();
                            $transactionStarted = true;
                            $stmt = $conn->prepare('SELECT status FROM programme_doc_requirements WHERE id = ? FOR UPDATE');
                            if (!$stmt) {
                                throw new RuntimeException('Unable to lock requirement: ' . $conn->error);
                            }
                            $stmt->bind_param('i', $requirementId);
                            $stmt->execute();
                            $lockedStatus = (string) ($stmt->get_result()->fetch_assoc()['status'] ?? '');
                            $stmt->close();
                            if ($lockedStatus !== 'active') {
                                throw new RuntimeException('This requirement has been archived. Restore it before uploading.');
                            }

                            $stmt = $conn->prepare("
                                SELECT id, status
                                FROM programme_documents
                                WHERE requirement_id = ? AND status <> 'superseded'
                                ORDER BY version DESC
                                FOR UPDATE
                            ");
                            if (!$stmt) {
                                throw new RuntimeException('Unable to load earlier document versions: ' . $conn->error);
                            }
                            $stmt->bind_param('i', $requirementId);
                            $stmt->execute();
                            $previousDocuments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                            $stmt->close();

                            $stmt = $conn->prepare('SELECT COALESCE(MAX(version), 0) + 1 AS next_version FROM programme_documents WHERE requirement_id = ?');
                            if (!$stmt) {
                                throw new RuntimeException('Unable to determine document version: ' . $conn->error);
                            }
                            $stmt->bind_param('i', $requirementId);
                            $stmt->execute();
                            $version = (int) ($stmt->get_result()->fetch_assoc()['next_version'] ?? 1);
                            $stmt->close();

                            $stmt = $conn->prepare("
                                INSERT INTO programme_documents
                                    (requirement_id, version, file_path, original_name, mime_type,
                                     file_size, file_hash, notes, submitted_by)
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                            ");
                            if (!$stmt) {
                                throw new RuntimeException('Unable to prepare document version: ' . $conn->error);
                            }
                            $originalName = (string) $upload['original_filename'];
                            $mimeType = (string) $upload['mime'];
                            $fileSize = (int) $upload['size'];
                            $fileHash = (string) $upload['checksum'];
                            $documentNotes = $notes !== '' ? $notes : null;
                            $stmt->bind_param(
                                'iisssissi',
                                $requirementId,
                                $version,
                                $storedFilename,
                                $originalName,
                                $mimeType,
                                $fileSize,
                                $fileHash,
                                $documentNotes,
                                $officerId
                            );
                            $stmt->execute();
                            $documentId = (int) $conn->insert_id;
                            $stmt->close();

                            if ($previousDocuments) {
                                $stmt = $conn->prepare("
                                    UPDATE programme_documents
                                    SET status = 'superseded'
                                    WHERE requirement_id = ? AND id <> ? AND status <> 'superseded'
                                ");
                                if (!$stmt) {
                                    throw new RuntimeException('Unable to supersede older document versions: ' . $conn->error);
                                }
                                $stmt->bind_param('ii', $requirementId, $documentId);
                                $stmt->execute();
                                $stmt->close();
                                foreach ($previousDocuments as $previousDocument) {
                                    $writeHistory(
                                        $requirementId,
                                        (int) $previousDocument['id'],
                                        'document_superseded',
                                        (string) $previousDocument['status'],
                                        'superseded'
                                    );
                                }
                            }
                            $writeHistory($requirementId, $documentId, 'document_submitted', null, (string) $version, $documentNotes);
                            $conn->commit();
                            set_flash('success', 'Document submitted', 'Version ' . $version . ' is ready for review.');
                            safe_redirect('programme_officer/documentation.php');
                        } catch (Throwable $exception) {
                            if ($transactionStarted) {
                                $conn->rollback();
                            }
                            FileUploader::delete('documents', $storedFilename);
                            throw $exception;
                        }
                    }
                }
            }
        } elseif ($action === 'review_document') {
            $documentIdValue = filter_var($_POST['document_id'] ?? null, FILTER_VALIDATE_INT);
            $documentId = $documentIdValue === false ? 0 : (int) $documentIdValue;
            $decisionValue = $_POST['decision'] ?? '';
            $decision = is_string($decisionValue) ? $decisionValue : '';
            $commentValue = $_POST['review_comment'] ?? '';
            $reviewComment = is_string($commentValue) ? trim($commentValue) : '';
            if ($documentId <= 0 || !in_array($decision, ['approved', 'rejected'], true)) {
                $errors[] = 'Choose a valid document review action.';
            } elseif (!is_string($commentValue)) {
                $errors[] = 'Review comments must be plain text.';
            } elseif (mb_strlen($reviewComment) > 5000) {
                $errors[] = 'Review comments must be 5,000 characters or fewer.';
            } else {
                $stmt = $conn->prepare("
                    SELECT d.id, d.requirement_id, d.status, r.validity_months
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
                    throw new RuntimeException('Unable to verify review scope: ' . $conn->error);
                }
                $stmt->bind_param('ii', $documentId, $officerId);
                $stmt->execute();
                $reviewTarget = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if (!$reviewTarget) {
                    $errors[] = 'The selected document is not available in your programme scope.';
                } elseif ($reviewTarget['status'] !== 'submitted') {
                    $errors[] = 'Only submitted document versions can be reviewed.';
                } else {
                    $conn->begin_transaction();
                    try {
                        $stmt = $conn->prepare("
                            SELECT d.status, d.requirement_id, r.validity_months
                            FROM programme_documents d
                            INNER JOIN programme_doc_requirements r ON r.id = d.requirement_id
                            WHERE d.id = ?
                            FOR UPDATE
                        ");
                        if (!$stmt) {
                            throw new RuntimeException('Unable to lock document version: ' . $conn->error);
                        }
                        $stmt->bind_param('i', $documentId);
                        $stmt->execute();
                        $lockedDocument = $stmt->get_result()->fetch_assoc();
                        $stmt->close();
                        if (!$lockedDocument || $lockedDocument['status'] !== 'submitted') {
                            throw new RuntimeException('This document version is no longer awaiting review.');
                        }

                        $validUntil = null;
                        if ($decision === 'approved' && !empty($lockedDocument['validity_months'])) {
                            $validUntil = (new DateTimeImmutable('today'))
                                ->modify('+' . (int) $lockedDocument['validity_months'] . ' months')
                                ->format('Y-m-d');
                        }
                        $reviewedAt = date('Y-m-d H:i:s');
                        $comment = $reviewComment !== '' ? $reviewComment : null;
                        $stmt = $conn->prepare("
                            UPDATE programme_documents
                            SET status = ?, reviewed_by = ?, reviewed_at = ?,
                                review_comment = ?, valid_until = ?
                            WHERE id = ?
                        ");
                        if (!$stmt) {
                            throw new RuntimeException('Unable to prepare document review: ' . $conn->error);
                        }
                        $stmt->bind_param(
                            'sisssi',
                            $decision,
                            $officerId,
                            $reviewedAt,
                            $comment,
                            $validUntil,
                            $documentId
                        );
                        $stmt->execute();
                        $stmt->close();
                        $writeHistory(
                            (int) $reviewTarget['requirement_id'],
                            $documentId,
                            'document_' . $decision,
                            'submitted',
                            $decision,
                            $comment
                        );
                        $conn->commit();
                        set_flash(
                            'success',
                            $decision === 'approved' ? 'Document approved' : 'Document rejected',
                            $validUntil ? 'The document is valid until ' . date('d M Y', strtotime($validUntil)) . '.' : 'The document review has been recorded.'
                        );
                        safe_redirect('programme_officer/documentation.php');
                    } catch (Throwable $exception) {
                        $conn->rollback();
                        throw $exception;
                    }
                }
            }
        } else {
            $errors[] = 'Choose a valid documentation action.';
        }
    }
}

if ($moduleReady && $scopeMode !== 'none') {
    $programmeFilterValue = filter_var($_GET['programme_id'] ?? 0, FILTER_VALIDATE_INT);
    $programmeFilter = $programmeFilterValue === false ? 0 : (int) $programmeFilterValue;
    $searchValue = $_GET['search'] ?? '';
    $search = is_string($searchValue) ? trim($searchValue) : '';
    $statusValue = $_GET['status'] ?? 'active';
    $statusFilter = is_string($statusValue) ? $statusValue : 'active';
    if (!in_array($statusFilter, ['active', 'archived', 'all'], true)) {
        $statusFilter = 'active';
    }

    $where = [$scopeCondition];
    $params = [$officerId];
    $types = 'i';
    if ($statusFilter !== 'all') {
        $where[] = 'r.status = ?';
        $params[] = $statusFilter;
        $types .= 's';
    }
    if ($programmeFilter > 0) {
        $where[] = 'p.id = ?';
        $params[] = $programmeFilter;
        $types .= 'i';
    }
    if ($search !== '') {
        $where[] = '(r.title LIKE ? OR r.description LIKE ? OR p.name LIKE ? OR c.name LIKE ?)';
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like, $like);
        $types .= 'ssss';
    }

    $requirementsSql = "
        SELECT DISTINCT r.id, r.programme_id, r.cohort_id, r.title, r.description,
               r.doc_type, r.is_mandatory, r.due_date, r.validity_months, r.owner_id,
               r.status, r.created_at, p.name AS programme_name,
               CASE WHEN r.cohort_id IS NULL THEN NULL ELSE c.name END AS cohort_name,
               CONCAT_WS(' ', owner.first_name, owner.last_name) AS owner_name,
               (SELECT d.id FROM programme_documents d
                 WHERE d.requirement_id = r.id ORDER BY d.version DESC LIMIT 1) AS latest_document_id,
               (SELECT d.version FROM programme_documents d
                 WHERE d.requirement_id = r.id ORDER BY d.version DESC LIMIT 1) AS latest_version,
               (SELECT d.status FROM programme_documents d
                 WHERE d.requirement_id = r.id ORDER BY d.version DESC LIMIT 1) AS latest_document_status,
               (SELECT d.valid_until FROM programme_documents d
                 WHERE d.requirement_id = r.id ORDER BY d.version DESC LIMIT 1) AS latest_valid_until,
               (SELECT COUNT(*) FROM programme_documents d WHERE d.requirement_id = r.id) AS version_count
        FROM programme_doc_requirements r
        INNER JOIN programmes p ON p.id = r.programme_id
        LEFT JOIN cohorts c
            ON c.programme_id = p.id
           AND (r.cohort_id IS NULL OR c.id = r.cohort_id)
        LEFT JOIN users owner ON owner.id = r.owner_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY r.due_date, r.id DESC
    ";
    $stmt = $conn->prepare($requirementsSql);
    if (!$stmt) {
        throw new RuntimeException('Unable to load documentation requirements: ' . $conn->error);
    }
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $requirements = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $requirementIds = array_values(array_unique(array_map(
        static function (array $requirement): int {
            return (int) $requirement['id'];
        },
        $requirements
    )));
    $documentsByRequirement = [];
    $historyByRequirement = [];
    if ($requirementIds) {
        $placeholders = implode(',', array_fill(0, count($requirementIds), '?'));
        $documentTypes = str_repeat('i', count($requirementIds));
        $stmt = $conn->prepare("
            SELECT id, requirement_id, version, file_path, original_name, mime_type,
                   file_size, notes, status, submitted_by, submitted_at,
                   reviewed_by, reviewed_at, review_comment, valid_until
            FROM programme_documents
            WHERE requirement_id IN ({$placeholders})
            ORDER BY requirement_id, version DESC
        ");
        if (!$stmt) {
            throw new RuntimeException('Unable to load document versions: ' . $conn->error);
        }
        $stmt->bind_param($documentTypes, ...$requirementIds);
        $stmt->execute();
        $documents = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        foreach ($documents as $document) {
            $documentsByRequirement[(int) $document['requirement_id']][] = $document;
        }

        $stmt = $conn->prepare("
            SELECT h.id, h.requirement_id, h.document_id, h.action, h.from_value,
                   h.to_value, h.comment, h.created_at,
                   CONCAT_WS(' ', actor.first_name, actor.last_name) AS actor_name
            FROM programme_doc_history h
            LEFT JOIN users actor ON actor.id = h.user_id
            WHERE h.requirement_id IN ({$placeholders})
            ORDER BY h.requirement_id, h.created_at DESC, h.id DESC
        ");
        if (!$stmt) {
            throw new RuntimeException('Unable to load documentation audit history: ' . $conn->error);
        }
        $stmt->bind_param($documentTypes, ...$requirementIds);
        $stmt->execute();
        $history = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        foreach ($history as $historyItem) {
            $historyByRequirement[(int) $historyItem['requirement_id']][] = $historyItem;
        }
    }
} else {
    $requirements = [];
    $documentsByRequirement = [];
    $historyByRequirement = [];
    $programmeFilter = 0;
    $search = '';
    $statusFilter = 'active';
}

$stats = ['requirements' => 0, 'compliant' => 0, 'action' => 0, 'awaiting' => 0];
$today = date('Y-m-d');
foreach ($requirements as &$requirement) {
    $stats['requirements']++;
    $latestStatus = (string) ($requirement['latest_document_status'] ?? '');
    $validUntil = (string) ($requirement['latest_valid_until'] ?? '');
    $currentApproved = $latestStatus === 'approved' && ($validUntil === '' || $validUntil >= $today);
    $requirement['is_compliant'] = $requirement['status'] === 'active'
        && (int) $requirement['is_mandatory'] === 1
        && $currentApproved;
    $requirement['is_expired'] = $latestStatus === 'approved'
        && $validUntil !== ''
        && $validUntil < $today;
    $requirement['is_overdue'] = $requirement['status'] === 'active'
        && (int) $requirement['is_mandatory'] === 1
        && ! $currentApproved
        && ! empty($requirement['due_date'])
        && $requirement['due_date'] < $today;
    if ($requirement['is_compliant']) {
        $stats['compliant']++;
    }
    if ($requirement['status'] === 'active' && (int) $requirement['is_mandatory'] === 1 && ! $currentApproved) {
        $stats['action']++;
    }
    if ($latestStatus === 'submitted') {
        $stats['awaiting']++;
    }
}
unset($requirement);

require __DIR__ . '/_layout_start.php';
?>
<div class="po-page-header">
    <div>
        <span class="po-page-header__eyebrow">Governance &amp; Assurance</span>
        <h2>Documentation &amp; Compliance</h2>
        <p>Define programme record requirements, upload controlled versions, review submissions and monitor expiry.</p>
    </div>
</div>

<?php foreach ($errors as $error): ?>
    <div class="po-alert"><i class="fas fa-circle-exclamation"></i><div><?= e($error) ?></div></div>
<?php endforeach; ?>

<?php if (!$moduleReady): ?>
    <div class="po-alert">
        <i class="fas fa-circle-info"></i>
        <div><strong>Documentation module not installed.</strong><span>Import database/programme_documentation_compliance.sql once, then reload this page.</span></div>
    </div>
<?php elseif ($scopeMode === 'none'): ?>
    <div class="po-alert"><i class="fas fa-user-lock"></i><div><strong>Programme Officer assignment scope is not configured.</strong><span>Configure an assignment relationship before managing requirements.</span></div></div>
<?php else: ?>
    <section class="po-stats po-stats--4">
        <article class="po-stat"><span class="po-stat__icon po-stat__icon--blue"><i class="fas fa-file-circle-check"></i></span><strong><?= number_format($stats['requirements']) ?></strong><span>Requirements in view</span></article>
        <article class="po-stat"><span class="po-stat__icon po-stat__icon--green"><i class="fas fa-shield-check"></i></span><strong><?= number_format($stats['compliant']) ?></strong><span>Mandatory and current</span></article>
        <article class="po-stat"><span class="po-stat__icon po-stat__icon--orange"><i class="fas fa-triangle-exclamation"></i></span><strong><?= number_format($stats['action']) ?></strong><span>Mandatory items needing action</span></article>
        <article class="po-stat"><span class="po-stat__icon po-stat__icon--purple"><i class="fas fa-inbox"></i></span><strong><?= number_format($stats['awaiting']) ?></strong><span>Awaiting review</span></article>
    </section>

    <section class="po-card" style="margin-bottom:18px">
        <div class="po-card__header">
            <div>
                <h3><?= $form['id'] > 0 ? 'Edit requirement' : 'Create a requirement' ?></h3>
                <p>Set the programme or cohort scope, accountability, due date and document validity.</p>
            </div>
            <?php if ($form['id'] > 0): ?>
                <a class="po-btn po-btn--secondary" href="<?= url('programme_officer/documentation.php') ?>">Cancel edit</a>
            <?php endif; ?>
        </div>
        <form method="post" class="po-activity-form" style="padding:18px">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_requirement">
            <input type="hidden" name="requirement_id" value="<?= (int) $form['id'] ?>">
            <div class="po-activity-form__field po-activity-form__field--wide">
                <label for="docRequirementTitle">Requirement title</label>
                <input id="docRequirementTitle" name="title" maxlength="190" required value="<?= e((string) $form['title']) ?>" placeholder="e.g. Programme delivery plan">
            </div>
            <div class="po-activity-form__field">
                <label for="docRequirementProgramme">Programme</label>
                <select id="docRequirementProgramme" name="programme_id" required>
                    <option value="">Select a programme</option>
                    <?php foreach ($programmes as $programme): ?>
                        <option value="<?= (int) $programme['id'] ?>" <?= (int) $form['programme_id'] === (int) $programme['id'] ? 'selected' : '' ?>><?= e($programme['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="po-activity-form__field">
                <label for="docRequirementCohort">Cohort <?= $scopeMode === 'cohort' ? '' : '<span>(optional)</span>' ?></label>
                <select id="docRequirementCohort" name="cohort_id" <?= $scopeMode === 'cohort' ? 'required' : '' ?>>
                    <?php if ($scopeMode !== 'cohort'): ?><option value="0">Programme-wide</option><?php else: ?><option value="">Select a cohort</option><?php endif; ?>
                    <?php foreach ($cohorts as $cohort): ?>
                        <option value="<?= (int) $cohort['id'] ?>" data-programme="<?= (int) $cohort['programme_id'] ?>" <?= (int) $form['cohort_id'] === (int) $cohort['id'] ? 'selected' : '' ?>><?= e($cohort['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="po-activity-form__field">
                <label for="docRequirementType">Document type</label>
                <select id="docRequirementType" name="doc_type">
                    <?php foreach ($docTypes as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= $form['doc_type'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="po-activity-form__field">
                <label for="docRequirementOwner">Owner <span>(optional)</span></label>
                <select id="docRequirementOwner" name="owner_id">
                    <option value="0">Unassigned</option>
                    <?php foreach ($owners as $owner): ?>
                        <option value="<?= (int) $owner['id'] ?>" <?= (int) $form['owner_id'] === (int) $owner['id'] ? 'selected' : '' ?>><?= e($owner['owner_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="po-activity-form__field">
                <label for="docRequirementDue">Due date <span>(optional)</span></label>
                <input id="docRequirementDue" type="date" name="due_date" value="<?= e((string) $form['due_date']) ?>">
            </div>
            <div class="po-activity-form__field">
                <label for="docRequirementValidity">Validity after approval <span>(months, optional)</span></label>
                <input id="docRequirementValidity" type="number" name="validity_months" min="1" max="255" value="<?= e((string) $form['validity_months']) ?>">
            </div>
            <div class="po-activity-form__field">
                <label class="po-checkbox"><input type="checkbox" name="is_mandatory" value="1" <?= (int) $form['is_mandatory'] === 1 ? 'checked' : '' ?>> Mandatory requirement</label>
            </div>
            <div class="po-activity-form__field po-activity-form__field--wide">
                <label for="docRequirementDescription">Description <span>(optional)</span></label>
                <textarea id="docRequirementDescription" name="description" rows="3" maxlength="5000"><?= e((string) $form['description']) ?></textarea>
            </div>
            <div class="po-activity-form__actions po-activity-form__field--wide">
                <button class="po-btn po-btn--primary" type="submit"><i class="fas fa-floppy-disk"></i> <?= $form['id'] > 0 ? 'Update requirement' : 'Create requirement' ?></button>
            </div>
        </form>
    </section>

    <form class="po-filter" method="get">
        <div class="po-field po-field--grow"><label for="docSearch">Search</label><div class="po-input-icon"><i class="fas fa-magnifying-glass"></i><input id="docSearch" name="search" value="<?= e($search) ?>" placeholder="Requirement, programme or cohort"></div></div>
        <div class="po-field"><label for="docProgrammeFilter">Programme</label><select id="docProgrammeFilter" name="programme_id"><option value="0">All programmes</option><?php foreach ($programmes as $programme): ?><option value="<?= (int) $programme['id'] ?>" <?= $programmeFilter === (int) $programme['id'] ? 'selected' : '' ?>><?= e($programme['name']) ?></option><?php endforeach; ?></select></div>
        <div class="po-field"><label for="docStatusFilter">Requirements</label><select id="docStatusFilter" name="status"><?php foreach (['active' => 'Active', 'archived' => 'Archived', 'all' => 'All'] as $key => $label): ?><option value="<?= e($key) ?>" <?= $statusFilter === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
        <div class="po-filter__actions"><button class="po-btn po-btn--primary" type="submit"><i class="fas fa-filter"></i> Apply</button><a class="po-btn po-btn--secondary" href="<?= url('programme_officer/documentation.php') ?>">Reset</a></div>
    </form>

    <div class="po-card">
        <div class="po-card__header"><div><h3>Programme documentation register</h3><p><?= number_format(count($requirements)) ?> requirement(s) found. Previous document versions remain available in each record.</p></div></div>
        <?php if (!$requirements): ?>
            <div class="po-empty"><div class="po-empty__icon"><i class="fas fa-folder-open"></i></div><strong>No requirements found</strong><span>Create a requirement or adjust the filters to view programme records.</span></div>
        <?php else: ?>
            <div class="po-table-wrap"><table class="po-table">
                <thead><tr><th>Requirement</th><th>Scope &amp; owner</th><th>Current version</th><th>Due / validity</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach ($requirements as $requirement):
                    $requirementId = (int) $requirement['id'];
                    $versions = $documentsByRequirement[$requirementId] ?? [];
                    $historyItems = $historyByRequirement[$requirementId] ?? [];
                    $latestStatus = (string) ($requirement['latest_document_status'] ?? '');
                    $statusLabel = $latestStatus !== '' ? ($docStatuses[$latestStatus] ?? po_status_label($latestStatus)) : 'Not submitted';
                    $statusClass = $requirement['is_compliant'] ? 'po-status--active' : (($latestStatus === 'rejected' || $requirement['is_expired'] || $requirement['is_overdue']) ? 'po-status--danger' : 'po-status--warning');
                ?>
                    <tr>
                        <td><div class="po-table-title"><span class="po-table-title__icon"><i class="fas fa-file-lines"></i></span><div><strong><?= e($requirement['title']) ?></strong><span><?= e($docTypes[$requirement['doc_type']] ?? 'Other') ?> · <?= (int) $requirement['is_mandatory'] === 1 ? 'Mandatory' : 'Optional' ?> · <?= e(po_status_label($requirement['status'])) ?></span></div></div></td>
                        <td><strong><?= e($requirement['programme_name']) ?></strong><span class="po-table-sub"><?= e($requirement['cohort_name'] ?? 'Programme-wide') ?><?= !empty($requirement['owner_name']) ? ' · Owner: ' . e($requirement['owner_name']) : '' ?></span></td>
                        <td><span class="po-status <?= e($statusClass) ?>"><?= e($statusLabel) ?></span><span class="po-table-sub"><?php if ($requirement['latest_version']): ?>Version <?= (int) $requirement['latest_version'] ?> · <?= (int) $requirement['version_count'] ?> version(s)<?php else: ?>No files submitted<?php endif; ?><?php if (!empty($requirement['is_expired'])): ?> · Expired<?php elseif (!empty($requirement['is_overdue'])): ?> · Overdue<?php endif; ?></span></td>
                        <td><strong><?= e(po_date($requirement['due_date'])) ?></strong><span class="po-table-sub"><?= !empty($requirement['latest_valid_until']) ? 'Valid until ' . e(po_date($requirement['latest_valid_until'])) : (!empty($requirement['validity_months']) ? (int) $requirement['validity_months'] . ' month(s) after approval' : 'No expiry set') ?></span></td>
                        <td class="po-table__action">
                            <a class="po-btn po-btn--secondary" href="<?= url('programme_officer/documentation.php?edit=' . $requirementId) ?>"><i class="fas fa-pen"></i> Edit</a>
                            <form method="post" style="display:inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="archive_requirement">
                                <input type="hidden" name="requirement_id" value="<?= $requirementId ?>">
                                <input type="hidden" name="target_status" value="<?= $requirement['status'] === 'active' ? 'archived' : 'active' ?>">
                                <button class="po-btn po-btn--secondary" type="submit"><?= $requirement['status'] === 'active' ? 'Archive' : 'Restore' ?></button>
                            </form>
                        </td>
                    </tr>
                    <tr>
                        <td colspan="5">
                            <details>
                                <summary>Versions &amp; audit trail (<?= count($versions) ?> versions, <?= count($historyItems) ?> events)</summary>
                                <div style="padding:12px 0">
                                    <?php if ($historyItems): ?>
                                        <details style="margin-bottom:12px">
                                            <summary>Requirement and review activity</summary>
                                            <ul>
                                                <?php foreach ($historyItems as $historyItem): ?>
                                                    <li>
                                                        <strong><?= e(po_status_label($historyItem['action'])) ?></strong>
                                                        <?php if ($historyItem['from_value'] !== null || $historyItem['to_value'] !== null): ?>
                                                            <span><?= e((string) ($historyItem['from_value'] ?? '—')) ?> → <?= e((string) ($historyItem['to_value'] ?? '—')) ?></span>
                                                        <?php endif; ?>
                                                        <?php if (!empty($historyItem['comment'])): ?><span><?= e($historyItem['comment']) ?></span><?php endif; ?>
                                                        <span class="po-table-sub"><?= e($historyItem['actor_name'] ?: 'System') ?> · <?= e(po_datetime($historyItem['created_at'])) ?></span>
                                                    </li>
                                                <?php endforeach; ?>
                                            </ul>
                                        </details>
                                    <?php endif; ?>
                                    <form method="post" enctype="multipart/form-data" class="po-activity-form" style="padding:12px 0">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="upload_document">
                                        <input type="hidden" name="requirement_id" value="<?= $requirementId ?>">
                                        <div class="po-activity-form__field"><label>Upload a new version</label><input type="file" name="document_file" accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png,.webp,.txt" required></div>
                                        <div class="po-activity-form__field"><label>Notes <span>(optional)</span></label><input name="notes" maxlength="1000" placeholder="Context for the reviewer"></div>
                                        <div class="po-activity-form__actions"><button class="po-btn po-btn--primary" type="submit" <?= $requirement['status'] !== 'active' ? 'disabled' : '' ?>><i class="fas fa-upload"></i> Submit document</button></div>
                                    </form>
                                    <?php if (!$versions): ?>
                                        <p class="po-table-sub">No file versions have been submitted.</p>
                                    <?php else: ?>
                                        <div class="po-table-wrap"><table class="po-table">
                                            <thead><tr><th>Version / file</th><th>Submitted</th><th>Review</th><th>Validity</th><th>Actions</th></tr></thead>
                                            <tbody>
                                            <?php foreach ($versions as $document): ?>
                                                <tr>
                                                    <td><strong>v<?= (int) $document['version'] ?> · <?= e($document['original_name']) ?></strong><span class="po-table-sub"><?= number_format((int) $document['file_size'] / 1024, 1) ?> KB<?= !empty($document['notes']) ? ' · ' . e($document['notes']) : '' ?></span></td>
                                                    <td><?= e(po_datetime($document['submitted_at'])) ?></td>
                                                    <td><span class="po-status <?= $document['status'] === 'approved' ? 'po-status--active' : ($document['status'] === 'rejected' ? 'po-status--danger' : 'po-status--warning') ?>"><?= e($docStatuses[$document['status']] ?? po_status_label($document['status'])) ?></span><?php if (!empty($document['review_comment'])): ?><span class="po-table-sub"><?= e($document['review_comment']) ?></span><?php endif; ?></td>
                                                    <td><?= !empty($document['valid_until']) ? e(po_date($document['valid_until'])) : '—' ?></td>
                                                    <td>
                                                        <a class="po-btn po-btn--secondary" href="<?= url('programme_officer/document_download.php?id=' . (int) $document['id']) ?>"><i class="fas fa-download"></i> Download</a>
                                                        <?php if ($document['status'] === 'submitted'): ?>
                                                            <form method="post" class="po-activity-form" style="padding-top:8px">
                                                                <?= csrf_field() ?>
                                                                <input type="hidden" name="action" value="review_document">
                                                                <input type="hidden" name="document_id" value="<?= (int) $document['id'] ?>">
                                                                <input name="review_comment" maxlength="5000" placeholder="Review comment (optional)">
                                                                <button class="po-btn po-btn--primary" type="submit" name="decision" value="approved">Approve</button>
                                                                <button class="po-btn po-btn--secondary" type="submit" name="decision" value="rejected">Reject</button>
                                                            </form>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                            </tbody>
                                        </table></div>
                                    <?php endif; ?>
                                </div>
                            </details>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<script>
(function () {
    var programme = document.getElementById('docRequirementProgramme');
    var cohort = document.getElementById('docRequirementCohort');
    if (!programme || !cohort) return;
    function filterCohorts() {
        Array.prototype.forEach.call(cohort.options, function (option) {
            if (!option.value || option.value === '0') return;
            var matches = programme.value !== '' && option.getAttribute('data-programme') === programme.value;
            option.hidden = !matches;
            if (!matches && option.selected) cohort.value = <?= $scopeMode === 'cohort' ? "''" : "'0'" ?>;
        });
    }
    programme.addEventListener('change', filterCohorts);
    filterCohorts();
})();
</script>
<?php require __DIR__ . '/_layout_end.php'; ?>
