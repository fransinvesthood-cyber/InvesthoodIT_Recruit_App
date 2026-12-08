<?php
/**
 * ================================================
 * INVESTHOOD IT - Talent Pool Action Handler
 * ================================================
 * Role: Candidate
 * Handles join, update preferences, and withdraw
 * actions for the talent pool module.
 */

require_once __DIR__ . '/../includes/bootstrap.php';

require_role('candidate');

$userId = (int) current_user_id();
$action = $_POST['action'] ?? '';
$redirectAfterJoin = ($action === 'join' && ($_POST['source'] ?? '') === 'dashboard')
    ? 'candidate/dashboard.php#dashboard-talent-pool'
    : 'candidate/talent_pool.php';

require_csrf();

try {
    switch ($action) {
        case 'join':
            if (($_POST['consent'] ?? null) !== '1') {
                set_flash('error', 'Consent Required', 'You must provide consent to join the talent pool.');
                safe_redirect($redirectAfterJoin);
            }

            $prefs = [];
            $progInterests = $_POST['programme_interests'] ?? [];
            if (!empty($progInterests)) {
                $prefs['programme_interest'] = $progInterests;
            }
            $areasOfInterest = $_POST['areas_of_interest'] ?? [];
            if (!empty($areasOfInterest)) {
                $prefs['areas_of_interest'] = $areasOfInterest;
            }
            $preferredLocation = $_POST['preferred_location'] ?? '';
            if (!empty($preferredLocation)) {
                $prefs['preferred_location'] = $preferredLocation;
            }
            $employmentType = $_POST['employment_type'] ?? '';
            if (!empty($employmentType)) {
                $prefs['employment_type'] = $employmentType;
            }
            $careerInterests = trim($_POST['career_interests'] ?? '');
            if (!empty($careerInterests)) {
                $prefs['career_interests'] = $careerInterests;
            }

            if (($_POST['source'] ?? '') === 'dashboard' && TalentPool::findByCandidate($userId) !== null) {
                $prefs = TalentPool::getPreferencesForCandidate($userId);
            }

            $professionalTitle = trim($_POST['professional_title'] ?? '');
            $professionalSummary = trim($_POST['professional_summary'] ?? '');

            TalentPool::register($userId, $prefs, TalentPool::CONSENT_VERSION);

            if (!empty($professionalTitle) || !empty($professionalSummary)) {
                CandidateProfile::update($userId, array_filter([
                    'professional_title'   => $professionalTitle ?: null,
                    'professional_summary' => $professionalSummary ?: null,
                ]));
            }

            set_flash('success', 'Welcome to the Talent Pool!',
                'Congratulations! You have successfully joined the InvesthoodIT Talent Pool. Your profile may now be considered for relevant future opportunities.');
            safe_redirect($redirectAfterJoin);
            break;

        case 'update_preferences':
            $prefs = [];
            $progInterests = $_POST['programme_interests'] ?? [];
            if (!empty($progInterests)) {
                $prefs['programme_interest'] = $progInterests;
            }
            $areasOfInterest = $_POST['areas_of_interest'] ?? [];
            if (!empty($areasOfInterest)) {
                $prefs['areas_of_interest'] = $areasOfInterest;
            }
            $preferredLocation = $_POST['preferred_location'] ?? '';
            if (!empty($preferredLocation)) {
                $prefs['preferred_location'] = $preferredLocation;
            }
            $employmentType = $_POST['employment_type'] ?? '';
            if (!empty($employmentType)) {
                $prefs['employment_type'] = $employmentType;
            }
            $careerInterests = trim($_POST['career_interests'] ?? '');
            if (!empty($careerInterests)) {
                $prefs['career_interests'] = $careerInterests;
            }

            TalentPool::updatePreferences($userId, $prefs);

            set_flash('success', 'Preferences Updated',
                'Your talent pool preferences have been updated successfully.');
            safe_redirect('candidate/talent_pool.php');
            break;

        case 'withdraw':
            TalentPool::withdraw($userId);
            set_flash('success', 'Withdrawn from Talent Pool',
                'You have withdrawn from the InvesthoodIT Talent Pool. Your consent has been recorded and your profile will no longer appear in active talent pool searches.');
            safe_redirect('candidate/talent_pool.php');
            break;

        default:
            set_flash('error', 'Invalid Action', 'The requested action is not supported.');
            safe_redirect('candidate/talent_pool.php');
    }
} catch (RuntimeException $e) {
    set_flash('error', 'Action Failed', $e->getMessage());
    safe_redirect($redirectAfterJoin);
}