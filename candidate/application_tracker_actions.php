<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('candidate');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') { http_response_code(405); exit('Method not allowed.'); }
require_csrf();
$candidateId = (int) current_user_id();
$action = (string) ($_POST['action'] ?? '');
try {
    if ($action === 'create_activity') {
        $applicationId = (int) ($_POST['application_id'] ?? 0);
        $title = trim((string) ($_POST['title'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $dueInput = trim((string) ($_POST['due_at'] ?? ''));
        if ($title === '' || mb_strlen($title) > 160) { throw new RuntimeException('Enter an activity title of up to 160 characters.'); }
        $dueAt = null;
        if ($dueInput !== '') {
            $dt = DateTime::createFromFormat('Y-m-d\TH:i', $dueInput);
            if (!$dt || $dt->format('Y-m-d\TH:i') !== $dueInput) { throw new RuntimeException('Enter a valid due date and time.'); }
            $dueAt = $dt->format('Y-m-d H:i:s');
        }
        CandidateApplicationTracker::createActivity($candidateId, $applicationId, $title, $description, $dueAt);
        set_flash('success', 'Activity added', 'Your recruitment activity reminder has been saved.');
    } elseif ($action === 'update_activity') {
        CandidateApplicationTracker::updateActivity($candidateId, (int) ($_POST['activity_id'] ?? 0), (string) ($_POST['status'] ?? ''));
        set_flash('success', 'Activity updated', 'Your recruitment activity has been updated.');
    } else { throw new RuntimeException('Invalid action.'); }
} catch (Throwable $e) {
    error_log('[CandidateApplicationTracker] ' . $e->getMessage());
    set_flash('error', 'Unable to save activity', $e instanceof RuntimeException ? $e->getMessage() : 'Please try again.');
}
$redirectId = (int) ($_POST['application_id'] ?? 0);
redirect('candidate/application_tracker.php' . ($redirectId > 0 ? '#application-' . $redirectId : ''));
