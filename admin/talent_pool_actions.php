<?php
/** 
 * ================================================ 
 * INVESTHOOD IT - Talent Pool Actions 
 * ================================================ 
 * Handles talent pool category creation, editing, 
 * and administration actions. 
 */ 

require_once __DIR__ . '/../includes/bootstrap.php';

// Protect — only authorised administrators.
require_role('admin');

// CSRF protection
require_csrf();

// Get the admin ID from session
$adminId = (int) ($_SESSION['user']['id'] ?? 0);

// Handle different actions
$action = trim($_POST['action'] ?? '');

header('Content-Type: application/json');
$response = ['success' => false, 'message' => '', 'error' => ''];

try {
    switch ($action) {
        case 'create_category':
            handleCreateCategory();
            break;
        case 'update_category':
            handleUpdateCategory();
            break;
        case 'delete_category':
            handleDeleteCategory();
            break;
        case 'activate_category':
            handleActivateCategory();
            break;
        case 'deactivate_category':
            handleDeactivateCategory();
            break;
        default:
            $response['error'] = 'Unknown action';
    }
} catch (Throwable $e) {
    error_log('[TALENT POOL ACTIONS] ' . $e->getMessage());
    $response['error'] = 'A system error occurred. Please try again.';
}

echo json_encode($response);
exit;

function handleCreateCategory(): void
{
    global $adminId;
    
    $categoryName = trim($_POST['category_name'] ?? '');
    $description = trim($_POST['category_description'] ?? '');
    $categoryCategory = trim($_POST['category_category'] ?? '');
    $relatedProgrammeId = (int) ($_POST['related_programme'] ?? 0);
    $status = $_POST['category_status'] ?? 'active';
    $skillIds = $_POST['skills'] ?? [];
    
    // Validate required fields
    if ($categoryName === '') {
        throw new RuntimeException('Category name is required');
    }
    
    if ($categoryCategory === '') {
        throw new RuntimeException('Category type is required');
    }
    
    $status = in_array($status, ['active', 'inactive'], true) ? $status : 'active';
    
    // Create the category
    $data = [
        'name' => $categoryName,
        'description' => $description,
        'category' => $categoryCategory,
        'related_programme_id' => $relatedProgrammeId,
        'status' => $status,
        'created_by' => $adminId,
    ];
    
    $result = TalentPoolCategory::create($data);
    
    if ($result) {
        // Set skills if provided
        if (!empty($skillIds)) {
            $skillIds = array_map('intval', $skillIds);
            TalentPoolCategory::setSkills((int) Database::lastInsertId(), $skillIds);
        }
        
        $response['success'] = true;
        $response['message'] = 'Talent Pool Category created successfully';
        $response['id'] = Database::lastInsertId();
    } else {
        throw new RuntimeException('Failed to create talent pool category');
    }
}

function handleUpdateCategory(): void
{
    global $adminId;
    
    $categoryId = (int) ($_POST['category_id'] ?? 0);
    $categoryName = trim($_POST['category_name'] ?? '');
    $description = trim($_POST['category_description'] ?? '');
    $categoryCategory = trim($_POST['category_category'] ?? '');
    $relatedProgrammeId = (int) ($_POST['related_programme'] ?? 0);
    $status = $_POST['category_status'] ?? 'active';
    $skillIds = $_POST['skills'] ?? [];
    
    if ($categoryId === 0) {
        throw new RuntimeException('Category ID is required');
    }
    
    if ($categoryName === '') {
        throw new RuntimeException('Category name is required');
    }
    
    if ($categoryCategory === '') {
        throw new RuntimeException('Category type is required');
    }
    
    $status = in_array($status, ['active', 'inactive'], true) ? $status : 'active';
    
    // Update the category
    $data = [
        'name' => $categoryName,
        'description' => $description,
        'category' => $categoryCategory,
        'related_programme_id' => $relatedProgrammeId,
        'status' => $status,
    ];
    
    $result = TalentPoolCategory::update($categoryId, $data);
    
    if ($result) {
        // Update skills if provided
        if (!empty($skillIds)) {
            $skillIds = array_map('intval', $skillIds);
            TalentPoolCategory::setSkills($categoryId, $skillIds);
        }
        
        $response['success'] = true;
        $response['message'] = 'Talent Pool Category updated successfully';
    } else {
        throw new RuntimeException('Failed to update talent pool category');
    }
}

function handleDeleteCategory(): void
{
    global $adminId;
    
    $categoryId = (int) ($_POST['category_id'] ?? 0);
    
    if ($categoryId === 0) {
        throw new RuntimeException('Category ID is required');
    }
    
    // Soft-delete by deactivating
    $result = TalentPoolCategory::deactivate($categoryId);
    
    if ($result) {
        $response['success'] = true;
        $response['message'] = 'Talent Pool Category deactivated successfully';
    } else {
        throw new RuntimeException('Failed to deactivate talent pool category');
    }
}

function handleActivateCategory(): void
{
    global $adminId;
    
    $categoryId = (int) ($_POST['category_id'] ?? 0);
    
    if ($categoryId === 0) {
        throw new RuntimeException('Category ID is required');
    }
    
    $result = TalentPoolCategory::activate($categoryId);
    
    if ($result) {
        $response['success'] = true;
        $response['message'] = 'Talent Pool Category activated successfully';
    } else {
        throw new RuntimeException('Failed to activate talent pool category');
    }
}