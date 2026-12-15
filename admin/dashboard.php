<?php
/**
 * ================================================
 * INVESTHOOD IT - Admin Dashboard (root entry)
 * ================================================
 * Role: Administrator
 * Accessible only by users with role 'admin'.
 */

require_once __DIR__ . '/../includes/bootstrap.php';

// Protect — only Administrator
require_role('admin');

$user = current_user();
$flashes = render_flashes();

// Admin notifications: real unread count + lazy sync of pending alerts.
$adminNotifUnread = 0;
try {
    AdminNotification::ensureSchema();
    AdminNotification::syncPendingEvents();
    $adminNotifUnread = AdminNotification::unreadCount((int) current_user_id());
} catch (Throwable $anEx) { error_log('[Admin Dashboard] notifications: ' . $anEx->getMessage()); }

// Talent Intelligence Hub filter data
$skills = Database::fetchAll("SELECT name FROM skills WHERE is_active = 1 ORDER BY name");
$citiesRow = Database::fetchOne("SELECT GROUP_CONCAT(DISTINCT city ORDER BY city SEPARATOR ',') AS cities FROM candidate_profiles WHERE city IS NOT NULL AND city != ''");
$cityList = array_filter(explode(',', $citiesRow['cities'] ?? ''));

// Fetch initial candidates for Talent Intelligence Hub (show all by default)
$initialCandidates = [];
try {
    $initialCandidates = Database::fetchAll(
        "SELECT DISTINCT u.id, u.first_name, u.last_name, u.email, u.created_at,
                cp.professional_title, cp.completion_percent, cp.city
         FROM users u
         INNER JOIN roles r ON r.id = u.role_id
         LEFT JOIN candidate_profiles cp ON cp.user_id = u.id
         WHERE r.slug = 'candidate' AND u.status = 'active'
         ORDER BY cp.completion_percent DESC, u.created_at DESC
         LIMIT 50"
    );
} catch (Exception $ex) {
    error_log('[TALENT-HUB] Initial candidates: ' . $ex->getMessage());
}

// ------------------------------------------------------------
// Real dynamic programme statistics (from MySQL, not hard-coded)
// ------------------------------------------------------------
$progCountsByStatus = Programme::countsByStatus();
$totalProgrammes     = array_sum($progCountsByStatus);
$activeProgrammes    = (int) ($progCountsByStatus['active'] ?? 0);
$draftProgrammes     = (int) ($progCountsByStatus['draft'] ?? 0);
$completedProgrammes = (int) ($progCountsByStatus['completed'] ?? 0);
$archivedProgrammes  = (int) ($progCountsByStatus['archived'] ?? 0);

// Active cohorts across all programmes
$activeCohortsRow = Database::fetchOne("SELECT COUNT(*) AS cnt FROM cohorts WHERE status = 'active'");
$activeCohorts = (int) ($activeCohortsRow['cnt'] ?? 0);

// Total capacity across all cohorts
$capacityRow = Database::fetchOne("SELECT COALESCE(SUM(max_capacity),0) AS total FROM cohorts");
$totalCapacity = (int) ($capacityRow['total'] ?? 0);

// Total current participants (selected/onboarded/active)
$participantsRow = Database::fetchOne(
    "SELECT COUNT(*) AS cnt FROM cohort_participants WHERE status IN ('selected','onboarded','active')"
);
$totalParticipants = (int) ($participantsRow['cnt'] ?? 0);

// Total applications across cohorts
$appsRow = Database::fetchOne("SELECT COALESCE(SUM(applications_count),0) AS total FROM cohorts");
$totalApplications = (int) ($appsRow['total'] ?? 0);

// Total candidates (active users with the candidate role)
$candidatesRow = Database::fetchOne(
    "SELECT COUNT(*) AS cnt FROM users u
     INNER JOIN roles r ON r.id = u.role_id
     WHERE r.slug = 'candidate' AND u.status = 'active'"
);
$totalCandidates = (int) ($candidatesRow['cnt'] ?? 0);

// -------------------------------------------------------
// Placement statistics (real data from the placements table)
// Wrapped in try/catch so the dashboard still loads when the
// Stage 12 placements tables have not been migrated yet.
// -------------------------------------------------------
$placementTotal = 0;
$placementPending = 0;
$placementActive = 0;
$placementCompleted = 0;
$placementWithdrawn = 0;
$placementPlaced = 0;
$recentPlacements = [];
try {
    $placementStatsRow = Database::fetchOne(
        "SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN status = 'pending_placement' THEN 1 ELSE 0 END) AS pending,
            SUM(CASE WHEN status IN ('placed','active','placement_in_progress') THEN 1 ELSE 0 END) AS active,
            SUM(CASE WHEN status = 'placed' THEN 1 ELSE 0 END) AS placed,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) AS completed,
            SUM(CASE WHEN status IN ('cancelled','withdrawn') THEN 1 ELSE 0 END) AS withdrawn
         FROM placements"
    );
    $placementTotal    = (int) ($placementStatsRow['total'] ?? 0);
    $placementPending  = (int) ($placementStatsRow['pending'] ?? 0);
    $placementActive   = (int) ($placementStatsRow['active'] ?? 0);
    $placementPlaced   = (int) ($placementStatsRow['placed'] ?? 0);
    $placementCompleted = (int) ($placementStatsRow['completed'] ?? 0);
    $placementWithdrawn = (int) ($placementStatsRow['withdrawn'] ?? 0);

    // Recent placements (for the placements section listing)
    $recentPlacements = Database::fetchAll(
        "SELECT p.id, p.placement_reference, p.status, p.start_date, p.end_date, p.department, p.location,
                u.first_name, u.last_name, u.email,
                pr.name AS programme_name,
                c.name AS cohort_name,
                CONCAT(COALESCE(sup.first_name,''),' ',COALESCE(sup.last_name,'')) AS supervisor_name
         FROM placements p
         INNER JOIN users u ON u.id = p.candidate_id
         INNER JOIN programmes pr ON pr.id = p.programme_id
         INNER JOIN cohorts c ON c.id = p.cohort_id
         LEFT JOIN users sup ON sup.id = p.supervisor_id
         ORDER BY p.created_at DESC
         LIMIT 10"
    );
} catch (Throwable $ex) {
    error_log('[PLACEMENTS] Dashboard stats unavailable (run database/placements.sql): ' . $ex->getMessage());
}

// New candidates registered within the last 30 days
$newCandidatesRow = Database::fetchOne(
    "SELECT COUNT(*) AS cnt FROM users u
     INNER JOIN roles r ON r.id = u.role_id
     WHERE r.slug = 'candidate' AND u.status = 'active'
       AND u.created_at >= DATE_SUB(NOW(), INTERVAL 1 MONTH)"
);
$newCandidatesMonth = (int) ($newCandidatesRow['cnt'] ?? 0);

// Profile completeness (average completion % + count of complete profiles >= 80%)
$profileStatsRow = Database::fetchOne(
    "SELECT ROUND(AVG(completion_percent)) AS avg_completion,
            COUNT(*) AS total_profiles,
            COALESCE(SUM(completion_percent >= 80), 0) AS complete_profiles
     FROM candidate_profiles"
);
$avgProfileCompleteness = (int) ($profileStatsRow['avg_completion'] ?? 0);
$totalCandidateProfiles  = (int) ($profileStatsRow['total_profiles'] ?? 0);
$completeProfiles        = (int) ($profileStatsRow['complete_profiles'] ?? 0);

// ------------------------------------------------------------
// Talent Intelligence Hub — Real-time Data from Database
// ------------------------------------------------------------

// --- Key Talent Metrics ---

// Active candidates (with active profile)
try {
$talentActiveCandidatesRow = Database::fetchOne(
    "SELECT COUNT(*) AS cnt FROM candidate_profiles cp
     INNER JOIN users u ON u.id = cp.user_id
     INNER JOIN roles r ON r.id = u.role_id
     WHERE r.slug = 'candidate' AND u.status = 'active' AND cp.is_active = 1"
);
$talentActiveCandidates = (int) ($talentActiveCandidatesRow['cnt'] ?? 0);
} catch (Exception $ex) { error_log('[TALENT-HUB] Active candidates: ' . $ex->getMessage()); $talentActiveCandidates = 0; }

// --- Candidate Distribution by Cohort ---
try {
$talentCohortDistribution = Database::fetchAll(
    "SELECT c.id, c.name AS cohort_name, c.status AS cohort_status,
            p.name AS programme_name,
            c.max_capacity,
            COUNT(cp.user_id) AS participant_count
     FROM cohorts c
     INNER JOIN programmes p ON p.id = c.programme_id
     LEFT JOIN cohort_participants cp ON cp.cohort_id = c.id AND cp.status IN ('selected','onboarded','active')
     GROUP BY c.id
     ORDER BY participant_count DESC, c.name ASC
     LIMIT 10"
);
} catch (Exception $ex) { error_log('[TALENT-HUB] Cohort distribution: ' . $ex->getMessage()); $talentCohortDistribution = []; }

// --- Skills Distribution (top skills by candidate count) ---
try {
$talentSkillsDistribution = Database::fetchAll(
    "SELECT s.id, s.name, s.category,
            COUNT(cs.user_id) AS candidate_count
     FROM skills s
     INNER JOIN candidate_skills cs ON cs.skill_id = s.id
     INNER JOIN users u ON u.id = cs.user_id
     INNER JOIN roles r ON r.id = u.role_id
     WHERE r.slug = 'candidate' AND u.status = 'active'
     GROUP BY s.id
     ORDER BY candidate_count DESC
     LIMIT 15"
);
} catch (Exception $ex) { error_log('[TALENT-HUB] Skills distribution: ' . $ex->getMessage()); $talentSkillsDistribution = []; }

// --- Skills by Category ---
try {
$talentSkillsByCategory = Database::fetchAll(
    "SELECT s.category,
            COUNT(DISTINCT s.id) AS skill_count,
            COUNT(cs.user_id) AS total_mentions
     FROM skills s
     INNER JOIN candidate_skills cs ON cs.skill_id = s.id
     INNER JOIN users u ON u.id = cs.user_id
     INNER JOIN roles r ON r.id = u.role_id
     WHERE r.slug = 'candidate' AND u.status = 'active'
     GROUP BY s.category
     ORDER BY total_mentions DESC"
);
} catch (Exception $ex) { error_log('[TALENT-HUB] Skills by category: ' . $ex->getMessage()); $talentSkillsByCategory = []; }

// --- Qualification Trends ---
try {
$talentQualificationLevels = Database::fetchAll(
    "SELECT COALESCE(NULLIF(q.level, ''), 'Not Specified') AS qualification_level,
            COUNT(q.id) AS qualification_count
     FROM qualifications q
     INNER JOIN users u ON u.id = q.user_id
     INNER JOIN roles r ON r.id = u.role_id
     WHERE r.slug = 'candidate' AND u.status = 'active'
     GROUP BY COALESCE(NULLIF(q.level, ''), 'Not Specified')
     ORDER BY qualification_count DESC"
);
} catch (Exception $ex) { error_log('[TALENT-HUB] Qualification levels: ' . $ex->getMessage()); $talentQualificationLevels = []; }

// --- Top Qualifications ---
try {
$talentTopQualifications = Database::fetchAll(
    "SELECT q.qualification_name,
            COUNT(q.id) AS candidate_count
     FROM qualifications q
     INNER JOIN users u ON u.id = q.user_id
     INNER JOIN roles r ON r.id = u.role_id
     WHERE r.slug = 'candidate' AND u.status = 'active'
     GROUP BY q.qualification_name
     ORDER BY candidate_count DESC
     LIMIT 10"
);
} catch (Exception $ex) { error_log('[TALENT-HUB] Top qualifications: ' . $ex->getMessage()); $talentTopQualifications = []; }

// --- Experience Levels ---
try {
$talentExperienceLevels = Database::fetchAll(
    "SELECT 
        CASE 
            WHEN total_years < 1 THEN 'Entry Level (< 1 year)'
            WHEN total_years < 3 THEN 'Junior (1-3 years)'
            WHEN total_years < 5 THEN 'Mid-Level (3-5 years)'
            WHEN total_years < 10 THEN 'Senior (5-10 years)'
            ELSE 'Expert (10+ years)'
        END AS experience_level,
        COUNT(*) AS candidate_count
     FROM (
        SELECT we.user_id,
               SUM(TIMESTAMPDIFF(YEAR, we.start_date, COALESCE(we.end_date, CURDATE()))) AS total_years
        FROM work_experience we
        INNER JOIN users u ON u.id = we.user_id
        INNER JOIN roles r ON r.id = u.role_id
        WHERE r.slug = 'candidate' AND u.status = 'active'
          AND we.start_date IS NOT NULL
        GROUP BY we.user_id
     ) AS candidate_experience
     GROUP BY CASE 
            WHEN total_years < 1 THEN 'Entry Level (< 1 year)'
            WHEN total_years < 3 THEN 'Junior (1-3 years)'
            WHEN total_years < 5 THEN 'Mid-Level (3-5 years)'
            WHEN total_years < 10 THEN 'Senior (5-10 years)'
            ELSE 'Expert (10+ years)'
        END
     ORDER BY candidate_count DESC"
);
} catch (Exception $ex) { error_log('[TALENT-HUB] Experience levels: ' . $ex->getMessage()); $talentExperienceLevels = []; }

// --- Geographic Distribution (by city) ---
try {
$talentGeoDistribution = Database::fetchAll(
    "SELECT COALESCE(NULLIF(cp.city, ''), 'Not Specified') AS city,
            COUNT(cp.user_id) AS candidate_count
     FROM candidate_profiles cp
     INNER JOIN users u ON u.id = cp.user_id
     INNER JOIN roles r ON r.id = u.role_id
     WHERE r.slug = 'candidate' AND u.status = 'active' AND cp.is_active = 1
     GROUP BY COALESCE(NULLIF(cp.city, ''), 'Not Specified')
     ORDER BY candidate_count DESC
     LIMIT 10"
);
} catch (Exception $ex) { error_log('[TALENT-HUB] Geo distribution: ' . $ex->getMessage()); $talentGeoDistribution = []; }

// --- Geographic Distribution (by province from cohorts) ---
try {
$talentProvinceDistribution = Database::fetchAll(
    "SELECT COALESCE(NULLIF(c.province, ''), 'Not Specified') AS province,
            COUNT(DISTINCT cp.user_id) AS candidate_count
     FROM cohorts c
     INNER JOIN cohort_participants cp ON cp.cohort_id = c.id AND cp.status IN ('selected','onboarded','active')
     INNER JOIN users u ON u.id = cp.user_id
     WHERE u.status = 'active'
     GROUP BY COALESCE(NULLIF(c.province, ''), 'Not Specified')
     ORDER BY candidate_count DESC"
);
} catch (Exception $ex) { error_log('[TALENT-HUB] Province distribution: ' . $ex->getMessage()); $talentProvinceDistribution = []; }

// --- Availability Status ---
try {
$talentAvailability = Database::fetchAll(
    "SELECT avs.label AS availability_label,
            COUNT(cp.user_id) AS candidate_count
     FROM candidate_profiles cp
     INNER JOIN users u ON u.id = cp.user_id
     INNER JOIN roles r ON r.id = u.role_id
     LEFT JOIN availability_statuses avs ON avs.id = cp.availability_status_id
     WHERE r.slug = 'candidate' AND u.status = 'active' AND cp.is_active = 1
     GROUP BY avs.label
     ORDER BY candidate_count DESC"
);
} catch (Exception $ex) { error_log('[TALENT-HUB] Availability: ' . $ex->getMessage()); $talentAvailability = []; }

// --- Employment Status Distribution ---
try {
$talentEmploymentStatus = Database::fetchAll(
    "SELECT COALESCE(NULLIF(cp.employment_status, ''), 'Not Specified') AS employment_status,
            COUNT(cp.user_id) AS candidate_count
     FROM candidate_profiles cp
     INNER JOIN users u ON u.id = cp.user_id
     INNER JOIN roles r ON r.id = u.role_id
     WHERE r.slug = 'candidate' AND u.status = 'active' AND cp.is_active = 1
     GROUP BY COALESCE(NULLIF(cp.employment_status, ''), 'Not Specified')
     ORDER BY candidate_count DESC"
);
} catch (Exception $ex) { error_log('[TALENT-HUB] Employment status: ' . $ex->getMessage()); $talentEmploymentStatus = []; }

// --- Recent Candidate Activity (last 30 days) ---
try {
$talentRecentActivity = Database::fetchAll(
    "SELECT u.id, u.first_name, u.last_name, u.email, u.created_at,
            cp.professional_title, cp.completion_percent, cp.city, cp.employment_status,
            cp.availability_status_id,
            avs.label AS availability_label
     FROM users u
     INNER JOIN roles r ON r.id = u.role_id
     LEFT JOIN candidate_profiles cp ON cp.user_id = u.id
     LEFT JOIN availability_statuses avs ON avs.id = cp.availability_status_id
     WHERE r.slug = 'candidate' AND u.status = 'active'
     ORDER BY u.created_at DESC
     LIMIT 10"
);
} catch (Exception $ex) { error_log('[TALENT-HUB] Recent activity: ' . $ex->getMessage()); $talentRecentActivity = []; }

// --- Fetch skills for all candidates (for filtering) ---
try {
$candidateSkillsRaw = Database::fetchAll(
    "SELECT cs.user_id, s.name AS skill_name
     FROM candidate_skills cs
     INNER JOIN skills s ON s.id = cs.skill_id
     INNER JOIN users u ON u.id = cs.user_id
     INNER JOIN roles r ON r.id = u.role_id
     WHERE r.slug = 'candidate' AND u.status = 'active'"
);
$candidateSkillsMap = [];
foreach ($candidateSkillsRaw as $row) {
    $uid = $row['user_id'];
    if (!isset($candidateSkillsMap[$uid])) $candidateSkillsMap[$uid] = [];
    $candidateSkillsMap[$uid][] = strtolower(str_replace(' ', '-', $row['skill_name']));
}
} catch (Exception $ex) { error_log('[TALENT-HUB] Candidate skills: ' . $ex->getMessage()); $candidateSkillsMap = []; }

// --- Fetch qualifications for all candidates (for filtering) ---
try {
$candidateQualificationsRaw = Database::fetchAll(
    "SELECT q.user_id, q.level AS qualification_level
     FROM qualifications q
     INNER JOIN users u ON u.id = q.user_id
     INNER JOIN roles r ON r.id = u.role_id
     WHERE r.slug = 'candidate' AND u.status = 'active'
       AND q.level IS NOT NULL AND q.level != ''"
);
$candidateQualificationsMap = [];
foreach ($candidateQualificationsRaw as $row) {
    $uid = $row['user_id'];
    if (!isset($candidateQualificationsMap[$uid])) $candidateQualificationsMap[$uid] = [];
    $candidateQualificationsMap[$uid][] = strtolower(str_replace(' ', '-', $row['qualification_level']));
}
} catch (Exception $ex) { error_log('[TALENT-HUB] Candidate qualifications: ' . $ex->getMessage()); $candidateQualificationsMap = []; }

// --- Fetch career interests for all candidates (for filtering) ---
try {
$candidateCareerInterestsRaw = Database::fetchAll(
    "SELECT user_id, career_interests
     FROM candidate_profiles
     WHERE career_interests IS NOT NULL AND career_interests != ''"
);
$candidateCareerMap = [];
foreach ($candidateCareerInterestsRaw as $row) {
    $uid = $row['user_id'];
    $interests = array_map('trim', explode(',', $row['career_interests']));
    foreach ($interests as $interest) {
        if ($interest !== '') {
            if (!isset($candidateCareerMap[$uid])) $candidateCareerMap[$uid] = [];
            $candidateCareerMap[$uid][] = strtolower(str_replace(' ', '-', $interest));
        }
    }
}
} catch (Exception $ex) { error_log('[TALENT-HUB] Candidate career interests: ' . $ex->getMessage()); $candidateCareerMap = []; }

// --- Career Interests for filter dropdown ---
try {
$careerInterestsList = Database::fetchAll(
    "SELECT DISTINCT career_interests
     FROM candidate_profiles
     WHERE career_interests IS NOT NULL AND career_interests != ''"
);
$careerInterestsOptions = [];
foreach ($careerInterestsList as $row) {
    $interests = array_map('trim', explode(',', $row['career_interests']));
    foreach ($interests as $interest) {
        if ($interest !== '' && !in_array($interest, $careerInterestsOptions)) {
            $careerInterestsOptions[] = $interest;
        }
    }
}
sort($careerInterestsOptions);
} catch (Exception $ex) { error_log('[TALENT-HUB] Career interests list: ' . $ex->getMessage()); $careerInterestsOptions = []; }

// --- Fetch qualification names for all candidates (for filtering) ---
try {
$candidateQualNamesRaw = Database::fetchAll(
    "SELECT user_id, name AS qualification_name
     FROM qualifications
     WHERE name IS NOT NULL AND name != ''"
);
$candidateQualNamesMap = [];
foreach ($candidateQualNamesRaw as $row) {
    $uid = $row['user_id'];
    if (!isset($candidateQualNamesMap[$uid])) $candidateQualNamesMap[$uid] = [];
    $candidateQualNamesMap[$uid][] = strtolower(str_replace(' ', '-', $row['qualification_name']));
}
} catch (Exception $ex) { error_log('[TALENT-HUB] Candidate qualification names: ' . $ex->getMessage()); $candidateQualNamesMap = []; }

// --- Qualification Names for filter dropdown ---
try {
$qualNamesList = Database::fetchAll(
    "SELECT DISTINCT name AS qualification_name
     FROM qualifications
     WHERE name IS NOT NULL AND name != ''"
);
$qualificationNamesOptions = array_map(function ($row) { return $row['qualification_name']; }, $qualNamesList);
sort($qualificationNamesOptions);
} catch (Exception $ex) { error_log('[TALENT-HUB] Qualification names list: ' . $ex->getMessage()); $qualificationNamesOptions = []; }

// --- Programme Participation Summary ---
try {
$talentProgrammeParticipation = Database::fetchAll(
    "SELECT p.id, p.name, p.type, p.status,
            COUNT(DISTINCT c.id) AS total_cohorts,
            COALESCE(SUM(c.max_capacity), 0) AS total_capacity,
            COUNT(DISTINCT cp.user_id) AS total_participants,
            COALESCE(SUM(c.applications_count), 0) AS total_applications
     FROM programmes p
     LEFT JOIN cohorts c ON c.programme_id = p.id
     LEFT JOIN cohort_participants cp ON cp.cohort_id = c.id AND cp.status IN ('selected','onboarded','active')
     GROUP BY p.id
     ORDER BY total_participants DESC, p.name ASC"
);
} catch (Exception $ex) { error_log('[TALENT-HUB] Programme participation: ' . $ex->getMessage()); $talentProgrammeParticipation = []; }

// --- Calculate trend percentages for key metrics (compare to previous month) ---
try {
$talentPrevMonthCandidatesRow = Database::fetchOne(
    "SELECT COUNT(*) AS cnt FROM users u
     INNER JOIN roles r ON r.id = u.role_id
     WHERE r.slug = 'candidate' AND u.status = 'active'
       AND u.created_at >= DATE_SUB(NOW(), INTERVAL 2 MONTH)
       AND u.created_at < DATE_SUB(NOW(), INTERVAL 1 MONTH)"
);
$talentPrevMonthCandidates = (int) ($talentPrevMonthCandidatesRow['cnt'] ?? 0);
$talentNewCandidateTrend = $talentPrevMonthCandidates > 0
    ? round((($newCandidatesMonth - $talentPrevMonthCandidates) / $talentPrevMonthCandidates) * 100, 1)
    : ($newCandidatesMonth > 0 ? 100 : 0);
} catch (Exception $ex) { error_log('[TALENT-HUB] Prev month candidates: ' . $ex->getMessage()); $talentPrevMonthCandidates = 0; $talentNewCandidateTrend = 0; }

// Profile completion trend
try {
$talentPrevAvgCompletionRow = Database::fetchOne(
    "SELECT ROUND(AVG(completion_percent)) AS avg_completion
     FROM candidate_profiles
     WHERE updated_at < DATE_SUB(NOW(), INTERVAL 1 MONTH)"
);
$talentPrevAvgCompletion = (int) ($talentPrevAvgCompletionRow['avg_completion'] ?? 0);
$talentCompletionTrend = $talentPrevAvgCompletion > 0
    ? round((($avgProfileCompleteness - $talentPrevAvgCompletion) / $talentPrevAvgCompletion) * 100, 1)
    : ($avgProfileCompleteness > 0 ? 100 : 0);
} catch (Exception $ex) { error_log('[TALENT-HUB] Prev avg completion: ' . $ex->getMessage()); $talentPrevAvgCompletion = 0; $talentCompletionTrend = 0; }

// ------------------------------------------------------------
// Real dynamic opportunity statistics (from MySQL, not hard-coded)
// ------------------------------------------------------------
$oppCountsByStatus = Opportunity::countsByStatus();
$totalOpportunities  = array_sum($oppCountsByStatus);
$publishedOpps       = (int) ($oppCountsByStatus['published'] ?? 0);
$draftOpps           = (int) ($oppCountsByStatus['draft'] ?? 0);
$closingSoonOpps     = (int) ($oppCountsByStatus['closing_soon'] ?? 0);
$closedOpps          = (int) ($oppCountsByStatus['closed'] ?? 0);
$archivedOpps        = (int) ($oppCountsByStatus['archived'] ?? 0);

// Opportunities created within the last 7 days (for the "new this week" metric)
$newOppsWeekRow = Database::fetchOne(
    "SELECT COUNT(*) AS cnt FROM opportunities WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)"
);
$newOppsWeek = (int) ($newOppsWeekRow['cnt'] ?? 0);

// Recent opportunities (most recently created)
$allOpportunities = Opportunity::all();
usort($allOpportunities, fn($a, $b) => strcmp($b['created_at'] ?? '', $a['created_at'] ?? ''));

// Separate published opportunities from others for organized display
$publishedOpportunities = array_filter($allOpportunities, fn($o) => ($o['status'] ?? '') === 'published');
$otherOpportunities = array_filter($allOpportunities, fn($o) => ($o['status'] ?? '') !== 'published');

$recentOpportunities = array_slice($allOpportunities, 0, 5);
$recentPublishedOpportunities = array_slice($publishedOpportunities, 0, 5);
$recentOtherOpportunities = array_slice($otherOpportunities, 0, 5);

// Aggregate opportunity statistics
$oppAggregateStats = Opportunity::aggregateStats();
$totalPositions = (int) ($oppAggregateStats['total_positions'] ?? 0);
$totalOppApplications = (int) ($oppAggregateStats['total_applications'] ?? 0);
$avgApplicationsPerOpp = (float) ($oppAggregateStats['avg_applications'] ?? 0);

// Recent programmes (most recently updated)
$recentProgrammes = Programme::all();
usort($recentProgrammes, fn($a, $b) => strcmp($b['updated_at'] ?? '', $a['updated_at'] ?? ''));
$recentProgrammes = array_slice($recentProgrammes, 0, 5);

// Active cohorts across all programmes (real data for the executive overview)
$activeCohortRows = Cohort::activeAll();
$activeCohortData = [];
foreach ($activeCohortRows as $ac) {
    $max = (int) ($ac['max_capacity'] ?? 0);
    $committed = (int) ($ac['committed'] ?? 0);
    $activeCohortData[] = [
        'id'            => (int) $ac['id'],
        'name'          => $ac['name'],
        'programme_name'=> $ac['programme_name'],
        'delivery_mode' => $ac['delivery_mode'],
        'location'      => $ac['location'],
        'province'      => $ac['province'],
        'start_date'    => $ac['start_date'],
        'end_date'      => $ac['end_date'],
        'max_capacity'  => $max,
        'applications'  => (int) ($ac['applications_count'] ?? 0),
        'committed'     => $committed,
        'available'     => max(0, $max - $committed),
        'pct'           => $max > 0 ? (int) round(($committed / $max) * 100) : 0,
    ];
}

// ------------------------------------------------------------
// Real dynamic application statistics (from MySQL, not hard-coded)
// ------------------------------------------------------------
$appStatusCounts = Application::adminCountByStatus();
$totalAppCount   = (int) ($appStatusCounts['total'] ?? 0);

// Pipeline stage counts (grouped for the dashboard pipeline)
$appSubmitted    = (int) ($appStatusCounts['submitted'] ?? 0);
$appReview       = (int) (($appStatusCounts['eligibility_review'] ?? 0) + ($appStatusCounts['screened'] ?? 0));
$appAssessment   = (int) ($appStatusCounts['assessment'] ?? 0);
$appInterview    = (int) ($appStatusCounts['interview'] ?? 0);
$appWaitlisted   = (int) ($appStatusCounts['waitlisted'] ?? 0);
$appSelected     = (int) ($appStatusCounts['selected'] ?? 0);
$appRejected     = (int) ($appStatusCounts['rejected'] ?? 0);
$appWithdrawn    = (int) ($appStatusCounts['withdrawn'] ?? 0);

// Recent applications for the dashboard table (latest 10)
$recentAppsResult = Application::adminList([], 1, 10);
$recentApplications = $recentAppsResult['records'];

// ------------------------------------------------------------
// Real dynamic interview statistics & dashboard data (from MySQL)
// ------------------------------------------------------------
$interviewRange = strtolower(trim((string) ($_GET['interview_range'] ?? 'week')));
if (!in_array($interviewRange, ['today', 'week', 'month', 'all'], true)) {
    $interviewRange = 'week';
}

$todayDate  = date('Y-m-d');
$weekStart  = date('Y-m-d', strtotime('monday this week', strtotime($todayDate)));
$weekEnd    = date('Y-m-d', strtotime($weekStart . ' +6 days'));
$monthStart = date('Y-m-01');
$monthEnd   = date('Y-m-t');
$prevMonthStart = date('Y-m-01', strtotime($monthStart . ' -1 month'));
$prevMonthEnd   = date('Y-m-t', strtotime($monthStart . ' -1 month'));

$interviewStatusCounts = array_fill_keys(Interview::STATUSES, 0);
$totalInterviews          = 0;
$upcomingInterviewsCount  = 0;
$todayInterviewsTotal     = 0;
$dashboardUpcomingInterviews = [];
$dashboardTodayInterviews    = [];
$dashboardRecentInterviews   = [];
$interviewWeekCounts         = [];
$interviewMonth = ['total' => 0, 'completed' => 0, 'upcoming' => 0, 'cancelled' => 0, 'no_show' => 0];
$interviewPrevMonth = $interviewMonth;

try {
    $interviewStatusCounts     = Interview::countByStatus();
    $totalInterviews           = array_sum($interviewStatusCounts);
    $upcomingInterviewsCount   = Interview::countUpcoming();
    $todayInterviewsTotal      = Interview::countOnDate($todayDate);

    // Upper date bound for the selected range (null = no limit)
    $interviewRangeTo = null;
    if ($interviewRange === 'today') {
        $interviewRangeTo = $todayDate;
    } elseif ($interviewRange === 'week') {
        $interviewRangeTo = $weekEnd;
    } elseif ($interviewRange === 'month') {
        $interviewRangeTo = $monthEnd;
    }

    $dashboardUpcomingInterviews = Interview::dashboardUpcoming($todayDate, $interviewRangeTo, 9);
    $dashboardTodayInterviews    = Interview::dashboardOnDate($todayDate, 8);
    $dashboardRecentInterviews   = Interview::recent(6);
    $interviewWeekCounts         = Interview::countsByDateRange($weekStart, $weekEnd);
    $interviewMonth              = Interview::rangeSummary($monthStart, $monthEnd);
    $interviewPrevMonth          = Interview::rangeSummary($prevMonthStart, $prevMonthEnd);
} catch (Exception $ex) {
    error_log('[INTERVIEWS] Dashboard data: ' . $ex->getMessage());
}

// Dynamic "+/- vs last month" badge for the "Interviews This Month" exec card
$interviewMonthChangeClass = 'up';
if ($interviewPrevMonth['total'] > 0) {
    $interviewMonthDelta = (int) round((($interviewMonth['total'] - $interviewPrevMonth['total']) / $interviewPrevMonth['total']) * 100);
    $interviewMonthChangeClass = $interviewMonthDelta < 0 ? 'down' : 'up';
    $interviewMonthChangeLabel = ($interviewMonthDelta > 0 ? '+' : '') . $interviewMonthDelta . '%';
} elseif ($interviewMonth['total'] > 0) {
    $interviewMonthChangeLabel = 'New';
} else {
    $interviewMonthChangeLabel = '0%';
}

// ------------------------------------------------------------
// STAGE 11 — SELECTION & OFFER SUMMARY (real database values)
// Simple counts only — no analytics or reporting.
// ------------------------------------------------------------
$selectionStats = [
    'awaiting_decision' => 0,
    'selected'          => 0,
    'waitlisted'        => 0,
    'not_selected'      => 0,
    'pending_offers'    => 0,
    'offers_issued'     => 0,
    'offers_accepted'   => 0,
    'offers_declined'   => 0,
];
try {
    $selectionStats = Selection::dashboardStats();
} catch (Exception $ex) {
    error_log('[Admin Dashboard] Selection summary unavailable: ' . $ex->getMessage());
}

$selectedCandidates  = (int) ($selectionStats['selected'] ?? 0);
$waitlistedCandidates = (int) ($selectionStats['waitlisted'] ?? 0);
$offersPending      = (int) ($selectionStats['pending_offers'] ?? 0);
$offersSent         = (int) ($selectionStats['offers_issued'] ?? 0);
$offersAcceptedVal  = (int) ($selectionStats['offers_accepted'] ?? 0);
$offersDeclinedVal  = (int) ($selectionStats['offers_declined'] ?? 0);

// Map to the names used in the template below (kept short for readability)
$pendingOffers       = $offersPending;
$offersIssued        = $offersSent;
$offersAccepted      = $offersAcceptedVal;
$offersDeclined      = $offersDeclinedVal;

// ------------------------------------------------------------
// STAGE 11 — RECENT SELECTION & OFFER ACTIVITY (real data)
// Reuse the existing Selection::adminList() which already joins
// applications → candidate → opportunity → programme → interview
// → selection_decision → offer in one query. No duplicate API.
// ------------------------------------------------------------
$recentSelections = [];
try {
    $recentResult = Selection::adminList([], 1, 8);
    $recentSelections = is_array($recentResult['records'] ?? null) ? $recentResult['records'] : [];
} catch (Exception $ex) {
    error_log('[Admin Dashboard] Recent selections unavailable: ' . $ex->getMessage());
}

// ------------------------------------------------------------
// SECTION 2 - DASHBOARD ANALYTICS (real, database-driven values)
// The initial render uses the same Analytics model as the AJAX
// endpoint (admin/ajax_analytics.php). Filters (period / date /
// programme / cohort / opportunity / status) are applied server-side
// on load and then refreshed in place by js/admin_analytics.js.
// ------------------------------------------------------------
$analyticsFilters = Analytics::normalizeFilters([
    'period'         => $_GET['analytics_period'] ?? '30d',
    'date_from'      => $_GET['analytics_from'] ?? null,
    'date_to'        => $_GET['analytics_to'] ?? null,
    'programme_id'   => $_GET['analytics_programme'] ?? 0,
    'cohort_id'      => $_GET['analytics_cohort'] ?? 0,
    'opportunity_id' => $_GET['analytics_opportunity'] ?? 0,
    'status'         => $_GET['analytics_status'] ?? '',
]);

$analyticsStats = [
    'active_programmes' => 0, 'total_programmes' => 0, 'total_applications' => 0,
    'new_applications' => 0, 'active_placements' => 0, 'pending_placements' => 0,
    'talent_pool' => 0, 'new_candidates' => 0, 'completion_rate' => 0,
    'profile_completeness' => 0, 'total_cohorts' => 0, 'enrolled' => 0,
];
$analyticsOptions = ['programmes' => [], 'cohorts' => [], 'opportunities' => [], 'statuses' => []];
try {
    $analyticsData    = Analytics::build($analyticsFilters);
    $analyticsStats   = $analyticsData['stats'] ?? $analyticsStats;
    $analyticsOptions = Analytics::filterOptions();
} catch (Exception $ex) {
    error_log('[ANALYTICS] Dashboard initial data: ' . $ex->getMessage());
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="Administration Dashboard - Investhood IT Programme & Scarce Skills Platform">
  <title>Admin Dashboard | Investhood IT</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.min.css" crossorigin="anonymous">
<link rel="stylesheet" href="<?= url('css/styles.css') ?>">
  <link rel="stylesheet" href="<?= url('css/admin_programmes.css') ?>">
  <link rel="stylesheet" href="<?= url('css/admin_opportunities.css') ?>">
    <link rel="stylesheet" href="<?= url('css/admin_applications.css') ?>">
  <link rel="stylesheet" href="<?= url('css/admin_selection.css') ?>">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <script>window.APP_URL = <?= json_encode(APP_URL) ?>;</script>

<style id="admin-assistant-styles">
/* =========================================================
   ADMIN ASSISTANT CHATBOT
   ========================================================= */
.admin-chatbot-launcher{
  position:fixed;right:24px;bottom:24px;width:60px;height:60px;border:0;border-radius:18px;
  background:#2563eb;color:#fff;display:grid;place-items:center;box-shadow:0 14px 35px rgba(37,99,235,.35);
  cursor:pointer;z-index:5900;font-size:22px;transition:transform .18s ease,box-shadow .18s ease;
}
.admin-chatbot-launcher:hover{transform:translateY(-2px);box-shadow:0 18px 42px rgba(37,99,235,.42)}
.admin-chatbot-launcher:focus-visible{outline:3px solid rgba(37,99,235,.28);outline-offset:3px}
.admin-chatbot{display:none;position:fixed;inset:0;z-index:7000;align-items:center;justify-content:center;padding:20px}
.admin-chatbot.is-open{display:flex}
.admin-chatbot__backdrop{position:absolute;inset:0;background:rgba(15,23,42,.62);backdrop-filter:blur(5px)}
.admin-chatbot__dialog{
  position:relative;z-index:1;width:min(540px,100%);height:min(720px,calc(100vh - 40px));display:flex;
  flex-direction:column;overflow:hidden;border:1px solid var(--admin-chat-border,#e4e7ec);border-radius:20px;
  background:var(--admin-chat-surface,#fff);color:var(--admin-chat-text,#101828);
  box-shadow:0 30px 90px rgba(15,23,42,.30)
}
.admin-chatbot__header{display:flex;align-items:center;justify-content:space-between;gap:14px;padding:16px 18px;border-bottom:1px solid var(--admin-chat-border,#e4e7ec)}
.admin-chatbot__brand{display:flex;align-items:center;gap:11px;min-width:0}
.admin-chatbot__avatar{width:42px;height:42px;flex:0 0 42px;border-radius:12px;background:rgba(37,99,235,.1);color:#2563eb;display:grid;place-items:center;font-size:18px}
.admin-chatbot__brand-copy{min-width:0}.admin-chatbot__brand-copy strong{display:block;font-size:14px}.admin-chatbot__brand-copy span{display:block;margin-top:2px;color:var(--admin-chat-muted,#667085);font-size:10px}
.admin-chatbot__close{width:44px;height:44px;min-width:44px;border:1px solid var(--admin-chat-border,#e4e7ec);border-radius:11px;background:var(--admin-chat-soft,#f8fafc);color:inherit;display:grid;place-items:center;cursor:pointer;font-size:16px}
.admin-chatbot__body{flex:1;min-height:0;overflow-y:auto;padding:16px;background:var(--admin-chat-body,#f8fafc)}
.admin-chatbot__message{display:flex;margin-bottom:12px}.admin-chatbot__message--user{justify-content:flex-end}
.admin-chatbot__bubble{max-width:88%;padding:11px 13px;border-radius:14px;font-size:13px;line-height:1.55;white-space:pre-wrap;word-break:break-word}
.admin-chatbot__message--assistant .admin-chatbot__bubble{background:#fff;border:1px solid var(--admin-chat-border,#e4e7ec)}
.admin-chatbot__message--user .admin-chatbot__bubble{background:#2563eb;color:#fff}
.admin-chatbot__quick{display:flex;flex-wrap:wrap;gap:8px;padding:0 0 12px}
.admin-chatbot__quick button{border:1px solid var(--admin-chat-border,#d0d5dd);background:#fff;color:inherit;border-radius:999px;padding:8px 11px;font-size:11px;cursor:pointer}
.admin-chatbot__quick button:hover{border-color:#2563eb;color:#2563eb}
.admin-chatbot__composer{display:flex;gap:8px;padding:12px;border-top:1px solid var(--admin-chat-border,#e4e7ec);background:var(--admin-chat-surface,#fff)}
.admin-chatbot__input{flex:1;min-width:0;height:44px;border:1px solid var(--admin-chat-border,#d0d5dd);border-radius:11px;background:var(--admin-chat-soft,#f8fafc);color:inherit;padding:0 12px;font:inherit;font-size:13px;outline:none}
.admin-chatbot__input:focus{border-color:#2563eb;box-shadow:0 0 0 3px rgba(37,99,235,.1)}
.admin-chatbot__send{width:44px;height:44px;min-width:44px;border:0;border-radius:11px;background:#2563eb;color:#fff;cursor:pointer}
.admin-chatbot__send:disabled{opacity:.55;cursor:not-allowed}
.admin-chatbot__typing{opacity:.65;font-style:italic}
.admin-chatbot__actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:9px}
.admin-chatbot__action{display:inline-flex;align-items:center;gap:6px;padding:7px 9px;border:1px solid #2563eb;border-radius:8px;color:#2563eb;background:transparent;text-decoration:none;font-size:11px}
html[data-theme="dark"] .admin-chatbot__dialog,
body.dark-mode .admin-chatbot__dialog{background:#101828;color:#f8fafc;border-color:rgba(255,255,255,.09)}
html[data-theme="dark"] .admin-chatbot__header,html[data-theme="dark"] .admin-chatbot__composer,
body.dark-mode .admin-chatbot__header,body.dark-mode .admin-chatbot__composer{border-color:rgba(255,255,255,.09)}
html[data-theme="dark"] .admin-chatbot__message--assistant .admin-chatbot__bubble,
html[data-theme="dark"] .admin-chatbot__quick button,
html[data-theme="dark"] .admin-chatbot__input,
html[data-theme="dark"] .admin-chatbot__close,
body.dark-mode .admin-chatbot__message--assistant .admin-chatbot__bubble,
body.dark-mode .admin-chatbot__quick button,
body.dark-mode .admin-chatbot__input,
body.dark-mode .admin-chatbot__close{background:rgba(255,255,255,.05);border-color:rgba(255,255,255,.09);color:#f8fafc}
html[data-theme="dark"] .admin-chatbot__body,body.dark-mode .admin-chatbot__body{background:#0b1220}
@media(max-width:620px){
  .admin-chatbot{padding:0}.admin-chatbot__dialog{width:100%;height:100%;max-height:none;border:0;border-radius:0}
  .admin-chatbot__header{min-height:68px;padding:11px 12px 11px 14px}.admin-chatbot__close{width:46px;height:46px}
  .admin-chatbot__body{padding:12px}.admin-chatbot__bubble{max-width:94%}.admin-chatbot-launcher{right:16px;bottom:16px}
}
@media(max-width:360px){.admin-chatbot__close{width:44px;height:44px;min-width:44px}}
</style>

</head>
<body class="dashboard-page admin-dashboard">

  <!-- =============================================
       ADMIN DASHBOARD LAYOUT
       ============================================= -->
  <div class="dashboard">

    <!-- ===== SIDEBAR ===== -->
    <aside class="sidebar admin-sidebar" id="adminSidebar">
      <div class="sidebar__header">
        <a href="<?= url('index.php') ?>" class="logo">
          <span class="logo__icon"><i class="fas fa-code"></i></span>
          <span class="logo__text">Investhood <span class="logo__accent">IT</span></span>
        </a>
        <button class="sidebar__close" id="sidebarClose" aria-label="Close sidebar">
          <i class="fas fa-times"></i>
        </button>
      </div>

      <nav class="sidebar__nav">
        <div class="sidebar__section-label">Command Centre</div>
        <ul class="sidebar__menu">
          <li><a href="#admin-executive" class="sidebar__link active" data-section="executive"><i class="fas fa-th-large"></i> Executive Overview</a></li>
          <li><a href="#admin-analytics" class="sidebar__link" data-section="analytics"><i class="fas fa-chart-pie"></i> Analytics</a></li>
          <li><a href="#admin-alerts" class="sidebar__link" data-section="alerts"><i class="fas fa-exclamation-triangle"></i> Alerts <span class="alert-badge-sidebar">6</span></a></li>
          <li><a href="#admin-notifications" class="sidebar__link" data-section="notifications"><i class="fas fa-bell"></i> Notifications<?php if ((int) ($adminNotifUnread ?? 0) > 0): ?> <span class="alert-badge-sidebar"><?= ((int) ($adminNotifUnread ?? 0)) > 99 ? '99+' : (int) ($adminNotifUnread ?? 0) ?></span><?php endif; ?></a></li>
        </ul>

<div class="sidebar__section-label">Management</div>
        <ul class="sidebar__menu">
<li><a href="#admin-programmes" class="sidebar__link" data-section="programmes"><i class="fas fa-graduation-cap"></i> Programmes</a></li>
          <li><a href="#admin-opportunities" class="sidebar__link" data-section="opportunities"><i class="fas fa-briefcase"></i> Opportunities</a></li>
          <li><a href="#admin-applications" class="sidebar__link" data-section="applications"><i class="fas fa-file-alt"></i> Applications</a></li>
          <li><a href="#admin-placements" class="sidebar__link" data-section="placements"><i class="fas fa-handshake"></i> Placements</a></li>
          <li><a href="<?= url('admin/dashboard.php') ?>#admin-interviews" class="sidebar__link"><i class="fas fa-calendar-check"></i> Interviews</a></li>
          <li><a href="#admin-selection" class="sidebar__link" data-section="selection"><i class="fas fa-user-check"></i> Selection &amp; Offers</a></li>
        </ul>

        <div class="sidebar__section-label">Talent</div>
        <ul class="sidebar__menu">
          <li><a href="#admin-talent-hub" class="sidebar__link" data-section="talent-hub"><i class="fas fa-users"></i> Talent Intelligence Hub</a></li>
          <li><a href="#admin-talent-matching" class="sidebar__link" data-section="talent-matching"><i class="fas fa-handshake"></i> Talent Matching</a></li>
          <li><a href="#admin-talent-pool" class="sidebar__link" data-section="talent-pool"><i class="fas fa-database"></i> Talent Pool</a></li>
        </ul>

        <div class="sidebar__section-label">Operations</div>
        <ul class="sidebar__menu">
          <li><a href="#admin-attendance" class="sidebar__link" data-section="attendance"><i class="fas fa-clock"></i> Attendance & Timesheets</a></li>
          <li><a href="#admin-communication" class="sidebar__link" data-section="communication"><i class="fas fa-bullhorn"></i> Communication Centre</a></li>
          <li><a href="#admin-reporting" class="sidebar__link" data-section="reporting"><i class="fas fa-file-alt"></i> Reporting & Analytics</a></li>
          <li><a href="#admin-compliance" class="sidebar__link" data-section="compliance"><i class="fas fa-shield-alt"></i> Consent & Compliance</a></li>
          <li><a href="#admin-audit" class="sidebar__link" data-section="audit"><i class="fas fa-history"></i> Audit Log</a></li>
          <li><a href="#admin-users" class="sidebar__link" data-section="users"><i class="fas fa-user-shield"></i> User Management</a></li>
        </ul>

        <div class="sidebar__section-label">Quick Access</div>
        <ul class="sidebar__menu">
          <li><a href="#admin-quick-actions" class="sidebar__link" data-section="quick-actions"><i class="fas fa-bolt"></i> Quick Actions</a></li>
        </ul>
      </nav>

      <div class="sidebar__footer">
        <div class="sidebar__user">
          <div class="sidebar__user-avatar">
            <img src="https://ui-avatars.com/api/?name=<?= urlencode($user['fullname'] ?? 'Admin+User') ?>&background=1a56db&color=fff&size=80" alt="Profile">
          </div>
          <div class="sidebar__user-info">
            <span class="sidebar__user-name"><?= e($user['fullname'] ?? 'Admin User') ?></span>
            <span class="sidebar__user-role"><?= e($user['role_name'] ?? 'Platform Administrator') ?></span>
          </div>
        </div>
        <a href="<?= url('auth/logout.php') ?>" class="sidebar__logout" id="sidebarLogoutBtn" onclick="event.preventDefault(); var m=document.getElementById('logoutModal'); if(m){m.classList.add('active'); m.setAttribute('aria-hidden','false');}">
          <i class="fas fa-sign-out-alt"></i> Sign Out
        </a>
      </div>
    </aside>

    <!-- ===== SIDEBAR OVERLAY ===== -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- ===== MAIN CONTENT ===== -->
    <main class="dashboard__main">

      <!-- ===== DASHBOARD HEADER ===== -->
      <header class="dash-header admin-dash-header" id="adminDashHeader">
        <div class="dash-header__left">
          <button class="dash-header__toggle" id="sidebarToggle" aria-label="Toggle sidebar">
            <i class="fas fa-bars"></i>
          </button>
          <div class="dash-header__search" id="adminDashSearch">
            <i class="fas fa-search"></i>
            <input type="text" class="dash-header__search-input" id="adminGlobalSearch" placeholder="Search candidates, programmes, reports..." aria-label="Search admin dashboard">
          </div>
        </div>
        <div class="dash-header__right">
          <link rel="stylesheet" href="<?= url('css/candidate_notifications.css') ?>">
          <link rel="stylesheet" href="<?= url('css/admin_notifications.css') ?>">
          <div class="notif-bell-wrap">
          <button class="dash-header__icon-btn dash-header__notif-btn" id="adminNotifBtn" aria-label="Notifications" aria-expanded="false">
            <i class="fas fa-bell"></i>
            <span class="dash-header__notif-badge<?= ((int) ($adminNotifUnread ?? 0)) === 0 ? ' is-hidden' : '' ?>" id="adminNotifBadge"><?= ((int) ($adminNotifUnread ?? 0)) > 99 ? '99+' : (int) ($adminNotifUnread ?? 0) ?></span>
          </button>
          <div class="notif-dropdown" id="adminNotifDropdown" aria-hidden="true">
            <div class="notif-dropdown__header"><span class="notif-dropdown__title">Notifications</span><span class="notif-dropdown__count" id="adminNotifDropdownCount"><?= (int) ($adminNotifUnread ?? 0) ?> unread</span></div>
            <div class="notif-dropdown__list" id="adminNotifDropdownList"></div>
            <div class="notif-dropdown__footer"><button type="button" class="btn btn--ghost btn--sm" data-notif-mark-all><i class="fas fa-check-double"></i> Mark All Read</button><a href="<?= url('admin/notifications.php') ?>" class="btn btn--primary btn--sm">View All</a></div>
          </div>
          </div>
          <button class="dash-header__icon-btn" id="themeToggle" aria-label="Toggle dark mode"><i class="fas fa-moon"></i></button>
          <button class="dash-header__icon-btn" id="adminAlertsBtn" aria-label="Alerts">
            <i class="fas fa-exclamation-circle"></i>
            <span class="dash-header__notif-badge" style="background:var(--accent);">6</span>
          </button>
          <div class="dash-header__user">
            <img src="https://ui-avatars.com/api/?name=<?= urlencode($user['fullname'] ?? 'Admin+User') ?>&background=1a56db&color=fff&size=80" alt="Profile" class="dash-header__avatar">
          </div>
        </div>
      </header>

      <!-- ===== DASHBOARD CONTENT ===== -->
      <div class="dash-content" id="adminDashContent">

        <!-- =============================================
             SECTION 1: EXECUTIVE OVERVIEW
             ============================================= -->
        <section class="dash-section admin-section" id="admin-executive" data-section="executive">
          <div class="section__header" style="text-align:left;margin-bottom:1.5rem;">
            <span class="section__badge">Command Centre</span>
            <h2 class="section__title" style="font-size:1.5rem;">Executive <span class="text-gradient">Overview</span></h2>
            <p class="section__text" style="font-size:0.9rem;">Real-time platform performance metrics and intelligence.</p>
          </div>

          <?php
          // Full record sets used by the Executive Overview detail modals.
          // Queries intentionally return rows (not COUNT aggregates).
          $adminExecRecords = [];
          $adminExecFetch = static function (string $key, string $sql): array {
              try { return Database::fetchAll($sql); }
              catch (Throwable $e) { error_log('[ADMIN EXEC MODAL] ' . $key . ': ' . $e->getMessage()); return []; }
          };
          $adminExecRecords['Total Candidates'] = $adminExecFetch('candidates',
              "SELECT u.id, CONCAT(u.first_name, ' ', u.last_name) AS name, u.email, u.status, u.created_at,
                      cp.professional_title, cp.city, cp.employment_status, cp.completion_percent
               FROM users u INNER JOIN roles r ON r.id = u.role_id
               LEFT JOIN candidate_profiles cp ON cp.user_id = u.id
               WHERE r.slug = 'candidate' AND u.status = 'active'
               ORDER BY u.created_at DESC");
          $adminExecRecords['Active Programmes'] = $adminExecFetch('programmes',
              "SELECT id, name, type, status, start_date, end_date, created_at
               FROM programmes WHERE status = 'active' ORDER BY name ASC");
          $adminExecRecords['Active Cohorts'] = $adminExecFetch('cohorts',
              "SELECT c.id, c.name, p.name AS programme_name, c.status, c.start_date, c.end_date,
                      c.delivery_mode, c.location, c.max_capacity
               FROM cohorts c LEFT JOIN programmes p ON p.id = c.programme_id
               WHERE c.status = 'active' ORDER BY c.start_date DESC");
          $adminExecRecords['Available Opportunities'] = $adminExecFetch('opportunities',
              "SELECT id, title, type, organisation, province, city, work_arrangement,
                      application_open_date, application_close_date, start_date, end_date,
                      available_positions, applications_count, status, created_at
               FROM opportunities
               WHERE status IN ('published','closing_soon')
               ORDER BY COALESCE(application_close_date, end_date) ASC, created_at DESC");

          $adminExecRecords['Total Applications'] = $adminExecFetch('applications',
              "SELECT a.id, a.application_reference, a.status, a.created_at, a.submitted_at,
                      CONCAT(COALESCE(u.first_name,''), ' ', COALESCE(u.last_name,'')) AS candidate_name,
                      u.email, o.title AS opportunity_title, o.organisation
               FROM applications a
               LEFT JOIN users u ON u.id = a.candidate_id
               LEFT JOIN opportunities o ON o.id = a.opportunity_id
               ORDER BY a.created_at DESC");

          $adminExecRecords['Active Placements'] = $adminExecFetch('placements',
              "SELECT pl.id, pl.placement_reference, pl.status, pl.start_date, pl.end_date,
                      pl.department, pl.location,
                      CONCAT(COALESCE(u.first_name,''), ' ', COALESCE(u.last_name,'')) AS candidate_name,
                      u.email, o.title AS opportunity_title, pr.name AS programme_name,
                      c.name AS cohort_name
               FROM placements pl
               LEFT JOIN users u ON u.id = pl.candidate_id
               LEFT JOIN applications a ON a.id = pl.application_id
               LEFT JOIN opportunities o ON o.id = a.opportunity_id
               LEFT JOIN programmes pr ON pr.id = pl.programme_id
               LEFT JOIN cohorts c ON c.id = pl.cohort_id
               WHERE pl.status IN ('placed','active','placement_in_progress')
               ORDER BY pl.start_date DESC");

          $adminExecRecords['Successful Placements'] = $adminExecFetch('successful placements',
              "SELECT pl.id, pl.placement_reference, pl.status, pl.start_date, pl.end_date,
                      pl.department, pl.location,
                      CONCAT(COALESCE(u.first_name,''), ' ', COALESCE(u.last_name,'')) AS candidate_name,
                      u.email, o.title AS opportunity_title, pr.name AS programme_name,
                      c.name AS cohort_name
               FROM placements pl
               LEFT JOIN users u ON u.id = pl.candidate_id
               LEFT JOIN applications a ON a.id = pl.application_id
               LEFT JOIN opportunities o ON o.id = a.opportunity_id
               LEFT JOIN programmes pr ON pr.id = pl.programme_id
               LEFT JOIN cohorts c ON c.id = pl.cohort_id
               WHERE pl.status IN ('placed','active','placement_in_progress','completed')
               ORDER BY pl.start_date DESC");

          $adminExecRecords['Interviews This Month'] = $adminExecFetch('interviews',
              "SELECT i.id, i.status, i.scheduled_at, i.location,
                      CONCAT(u.first_name, ' ', u.last_name) AS candidate_name,
                      u.email, o.title AS opportunity_title
               FROM interviews i
               LEFT JOIN users u ON u.id = i.candidate_id
               LEFT JOIN opportunities o ON o.id = i.opportunity_id
               WHERE i.scheduled_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
                 AND i.scheduled_at < DATE_ADD(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 1 MONTH)
               ORDER BY i.scheduled_at ASC");
          // Metrics without a dedicated record table open the underlying candidate/profile records.
          $adminExecRecords['Talent Pool Members'] = $adminExecFetch('talent pool members',
              "SELECT u.id, CONCAT(u.first_name, ' ', u.last_name) AS name, u.email,
                      u.phone, u.province, u.employment_status, u.qualification_level,
                      cp.professional_title, cp.city, cp.completion_percent,
                      cp.availability_date, cp.created_at AS profile_created_at
               FROM users u
               INNER JOIN roles r ON r.id = u.role_id
               LEFT JOIN candidate_profiles cp ON cp.user_id = u.id
               WHERE r.slug = 'candidate'
                 AND u.status = 'active'
                 AND (cp.is_active = 1 OR cp.id IS NULL)
               ORDER BY cp.completion_percent DESC, u.created_at DESC");
          $adminExecRecords['Completion Rate'] = $adminExecRecords['Total Candidates'];
          $adminExecRecords['Skills Verification Rate'] = $adminExecRecords['Total Candidates'];
          $adminExecRecords['Profile Completeness'] = $adminExecRecords['Total Candidates'];
          $adminExecRecordsJson = json_encode($adminExecRecords, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
          ?>
          <!-- Executive Stats Grid -->
          <div class="admin-executive-grid" id="adminExecutiveGrid">
            <?php $adminPending = []; try { $adminPending = AdminNotification::pendingTasks(); } catch (Throwable $e) { $adminPending = []; } ?>
            <div class="admin-exec-card" data-exec-modal-card role="button" tabindex="0" aria-haspopup="dialog">
              <div class="admin-exec-card__header">
                <div class="admin-exec-card__icon admin-exec-card__icon--primary"><i class="fas fa-users"></i></div>
                <span class="admin-exec-card__change up">+12.5%</span>
              </div>
<span class="admin-exec-card__number" data-count="<?= (int)$totalCandidates ?>">0</span>
              <span class="admin-exec-card__label">Total Candidates</span>
              <div class="admin-exec-card__footer">
                <span class="admin-exec-card__period"><i class="fas fa-arrow-up"></i> <?= (int)$newCandidatesMonth ?> new this month</span>
                <a href="#" class="admin-exec-card__link">View <i class="fas fa-arrow-right"></i></a>
              </div>
            </div>
            <div class="admin-exec-card" data-exec-modal-card role="button" tabindex="0" aria-haspopup="dialog">
              <div class="admin-exec-card__header">
                <div class="admin-exec-card__icon admin-exec-card__icon--cyan"><i class="fas fa-graduation-cap"></i></div>
                <span class="admin-exec-card__change up">+8.3%</span>
              </div>
<span class="admin-exec-card__number" data-count="<?= (int)$activeProgrammes ?>">0</span>
              <span class="admin-exec-card__label">Active Programmes</span>
              <div class="admin-exec-card__footer">
                <span class="admin-exec-card__period"><i class="fas fa-arrow-up"></i> <?= (int)$totalProgrammes ?> total programmes</span>
                <a href="#" class="admin-exec-card__link">View <i class="fas fa-arrow-right"></i></a>
              </div>
            </div>
            <div class="admin-exec-card" data-exec-modal-card role="button" tabindex="0" aria-haspopup="dialog">
              <div class="admin-exec-card__header">
                <div class="admin-exec-card__icon admin-exec-card__icon--amber"><i class="fas fa-layer-group"></i></div>
                <span class="admin-exec-card__change up">+15.0%</span>
              </div>
<span class="admin-exec-card__number" data-count="<?= (int)$activeCohorts ?>">0</span>
              <span class="admin-exec-card__label">Active Cohorts</span>
              <div class="admin-exec-card__footer">
                <span class="admin-exec-card__period"><i class="fas fa-users"></i> <?= (int)$totalParticipants ?> participants</span>
                <a href="#" class="admin-exec-card__link">View <i class="fas fa-arrow-right"></i></a>
              </div>
            </div>
            <div class="admin-exec-card" data-exec-modal-card role="button" tabindex="0" aria-haspopup="dialog">
              <div class="admin-exec-card__header">
                <div class="admin-exec-card__icon admin-exec-card__icon--green"><i class="fas fa-briefcase"></i></div>
                <span class="admin-exec-card__change up">+22.1%</span>
              </div>
<span class="admin-exec-card__number" data-count="<?= (int)$totalOpportunities ?>">0</span>
              <span class="admin-exec-card__label">Available Opportunities</span>
              <div class="admin-exec-card__footer">
                <span class="admin-exec-card__period"><i class="fas fa-arrow-up"></i> <?= (int)$newOppsWeek ?> new this week</span>
                <a href="<?= url('admin/opportunities.php') ?>" class="admin-exec-card__link">View <i class="fas fa-arrow-right"></i></a>
              </div>
            </div>
            <div class="admin-exec-card" data-exec-modal-card role="button" tabindex="0" aria-haspopup="dialog">
              <div class="admin-exec-card__header">
                <div class="admin-exec-card__icon admin-exec-card__icon--purple"><i class="fas fa-file-alt"></i></div>
                <span class="admin-exec-card__change up">+18.7%</span>
              </div>
<span class="admin-exec-card__number" data-count="<?= (int)$totalAppCount ?>">0</span>
              <span class="admin-exec-card__label">Total Applications</span>
              <div class="admin-exec-card__footer">
                <span class="admin-exec-card__period"><i class="fas fa-file-alt"></i> across all opportunities</span>
                <a href="#admin-applications" class="admin-exec-card__link">View <i class="fas fa-arrow-right"></i></a>
              </div>
            </div>
            <div class="admin-exec-card" data-exec-modal-card role="button" tabindex="0" aria-haspopup="dialog">
              <div class="admin-exec-card__header">
                <div class="admin-exec-card__icon admin-exec-card__icon--indigo"><i class="fas fa-handshake"></i></div>
                <span class="admin-exec-card__change up">+6.8%</span>
              </div>
              <span class="admin-exec-card__number" data-count="248">0</span>
              <span class="admin-exec-card__label">Active Placements</span>
              <div class="admin-exec-card__footer">
                <span class="admin-exec-card__period"><i class="fas fa-arrow-up"></i> <?= (int)$placementTotal ?> total placements</span>
                <a href="#" class="admin-exec-card__link">View <i class="fas fa-arrow-right"></i></a>
              </div>
            </div>
            <div class="admin-exec-card" data-exec-modal-card role="button" tabindex="0" aria-haspopup="dialog">
              <div class="admin-exec-card__header">
                <div class="admin-exec-card__icon admin-exec-card__icon--primary"><i class="fas fa-database"></i></div>
                <span class="admin-exec-card__change up">+11.2%</span>
              </div>
              <span class="admin-exec-card__number" data-count="1280">0</span>
              <span class="admin-exec-card__label">Talent Pool Members</span>
              <div class="admin-exec-card__footer">
                <span class="admin-exec-card__period"><i class="fas fa-arrow-up"></i> 89 new this month</span>
                <a href="#" class="admin-exec-card__link">View <i class="fas fa-arrow-right"></i></a>
              </div>
            </div>
            <div class="admin-exec-card" data-exec-modal-card role="button" tabindex="0" aria-haspopup="dialog">
              <div class="admin-exec-card__header">
                <div class="admin-exec-card__icon admin-exec-card__icon--green"><i class="fas fa-check-circle"></i></div>
                <span class="admin-exec-card__change up">+9.4%</span>
              </div>
              <span class="admin-exec-card__number" data-count="<?= (int)$placementPlaced ?>">0</span>
              <span class="admin-exec-card__label">Successful Placements</span>
              <div class="admin-exec-card__footer">
                <span class="admin-exec-card__period"><i class="fas fa-arrow-up"></i> <?= (int)$placementTotal ?> total placements</span>
                <a href="<?= url('admin/placements.php') ?>" class="admin-exec-card__link">View <i class="fas fa-arrow-right"></i></a>
              </div>
            </div>
            <div class="admin-exec-card" data-exec-modal-card role="button" tabindex="0" aria-haspopup="dialog">
              <div class="admin-exec-card__header">
                <div class="admin-exec-card__icon admin-exec-card__icon--cyan"><i class="fas fa-chart-line"></i></div>
                <span class="admin-exec-card__change up">+4.2%</span>
              </div>
              <span class="admin-exec-card__number">87<span class="admin-exec-card__suffix">%</span></span>
              <span class="admin-exec-card__label">Completion Rate</span>
              <div class="admin-exec-card__footer">
                <span class="admin-exec-card__period"><i class="fas fa-arrow-up"></i> +2.1% vs last month</span>
                <a href="#" class="admin-exec-card__link">View <i class="fas fa-arrow-right"></i></a>
              </div>
            </div>
            <div class="admin-exec-card" data-exec-modal-card role="button" tabindex="0" aria-haspopup="dialog">
              <div class="admin-exec-card__header">
                <div class="admin-exec-card__icon admin-exec-card__icon--amber"><i class="fas fa-calendar-check"></i></div>
                <span class="admin-exec-card__change <?= e($interviewMonthChangeClass) ?>"><?= e($interviewMonthChangeLabel) ?></span>
              </div>
              <span class="admin-exec-card__number" data-count="<?= (int) $interviewMonth['total'] ?>">0</span>
              <span class="admin-exec-card__label">Interviews This Month</span>
              <div class="admin-exec-card__footer">
                <span class="admin-exec-card__period"><i class="fas fa-check"></i> <?= (int) $interviewMonth['completed'] ?> completed &middot; <?= (int) $interviewMonth['upcoming'] ?> upcoming</span>
                <a href="<?= url('admin/interviews.php') ?>" class="admin-exec-card__link">View <i class="fas fa-arrow-right"></i></a>
              </div>
            </div>
            <div class="admin-exec-card" data-exec-modal-card role="button" tabindex="0" aria-haspopup="dialog">
              <div class="admin-exec-card__header">
                <div class="admin-exec-card__icon admin-exec-card__icon--purple"><i class="fas fa-clipboard-check"></i></div>
                <span class="admin-exec-card__change up">+5.8%</span>
              </div>
              <span class="admin-exec-card__number">92<span class="admin-exec-card__suffix">%</span></span>
              <span class="admin-exec-card__label">Skills Verification Rate</span>
              <div class="admin-exec-card__footer">
                <span class="admin-exec-card__period"><i class="fas fa-check"></i> 2,450 skills verified</span>
                <a href="#" class="admin-exec-card__link">View <i class="fas fa-arrow-right"></i></a>
              </div>
            </div>
            <div class="admin-exec-card" data-exec-modal-card role="button" tabindex="0" aria-haspopup="dialog">
              <div class="admin-exec-card__header">
                <div class="admin-exec-card__icon admin-exec-card__icon--indigo"><i class="fas fa-user-check"></i></div>
                <span class="admin-exec-card__change up">+3.4%</span>
              </div>
<span class="admin-exec-card__number"><?= (int)$avgProfileCompleteness ?><span class="admin-exec-card__suffix">%</span></span>
              <span class="admin-exec-card__label">Profile Completeness</span>
              <div class="admin-exec-card__footer">
                <span class="admin-exec-card__period"><i class="fas fa-user"></i> <?= (int)$completeProfiles ?> complete profiles</span>
                <a href="#" class="admin-exec-card__link">View <i class="fas fa-arrow-right"></i></a>
              </div>
            </div>
          </div>

          <!-- Executive Overview Card Details Modal -->
          <div class="admin-exec-modal" id="adminExecModal" aria-hidden="true">
            <div class="admin-exec-modal__backdrop" data-exec-modal-close></div>
            <section class="admin-exec-modal__dialog" role="dialog" aria-modal="true"
                     aria-labelledby="adminExecModalTitle" aria-describedby="adminExecModalDescription">
              <header class="admin-exec-modal__header">
                <div>
                  <span class="admin-exec-modal__eyebrow">Executive Overview</span>
                  <h3 id="adminExecModalTitle">Metric details</h3>
                </div>
                <button type="button" class="admin-exec-modal__close" data-exec-modal-close aria-label="Close details">
                  <i class="fas fa-times"></i>
                </button>
              </header>
              <div class="admin-exec-modal__body">
                <div class="admin-exec-modal__metric">
                  <span class="admin-exec-modal__value" id="adminExecModalValue">—</span>
                  <span class="admin-exec-modal__label" id="adminExecModalLabel"></span>
                </div>
                <p id="adminExecModalDescription">More information about this executive metric.</p>
                <div class="admin-exec-modal__context" id="adminExecModalContext"></div>
                <div class="admin-exec-modal__records-wrap">
                  <div class="admin-exec-modal__search">
                    <i class="fas fa-search" aria-hidden="true"></i>
                    <input type="search" id="adminExecModalSearch" class="admin-exec-modal__search-input"
                           placeholder="Search records..." aria-label="Search records in this modal" autocomplete="off">
                    <button type="button" id="adminExecModalSearchClear" class="admin-exec-modal__search-clear" aria-label="Clear search" hidden>
                      <i class="fas fa-times"></i>
                    </button>
                  </div>
                  <div class="admin-exec-modal__records-heading">
                    <strong>Records</strong>
                    <span id="adminExecModalRecordCount">0 records</span>
                  </div>
                  <div class="admin-exec-modal__records" id="adminExecModalRecords">
                    <p class="admin-exec-modal__empty">Select a metric to view its records.</p>
                  </div>
                </div>
              </div>
              <footer class="admin-exec-modal__footer">
                <button type="button" class="btn btn--ghost" data-exec-modal-close>Close</button>
              </footer>
            </section>
          </div>

          <!-- Active Cohorts Panel (real data) -->
          <div class="admin-exec-cohorts">
            <div class="admin-exec-cohorts__head">
              <div>
                <h3 class="admin-exec-cohorts__title"><i class="fas fa-layer-group"></i> Active Cohorts</h3>
                <p class="admin-exec-cohorts__sub">Live cohorts currently accepting participants across all programmes</p>
              </div>
              <a href="<?= url('admin/programmes.php') ?>" class="btn btn--ghost btn--sm"><i class="fas fa-arrow-right"></i> View All</a>
            </div>

            <?php if (empty($activeCohortData)): ?>
              <div class="pm-empty pm-empty--sm">
                <div class="pm-empty__icon"><i class="fas fa-layer-group"></i></div>
                <h3>No active cohorts right now.</h3>
                <p>Activate a cohort to see its live performance here.</p>
                <a href="<?= url('admin/programmes.php') ?>" class="btn btn--primary btn--sm"><i class="fas fa-plus"></i> Manage Programmes</a>
              </div>
            <?php else: ?>
              <div class="admin-exec-cohorts__grid">
                <?php foreach ($activeCohortData as $ac): ?>
                  <div class="pm-cohort-card admin-exec-cohort-item">
                    <div class="pm-cohort-card__top">
                      <div>
                        <h3 class="pm-cohort-card__name"><?= e($ac['name']) ?></h3>
                        <span class="pm-cohort-card__meta"><?= e($ac['programme_name']) ?></span>
                      </div>
                      <?= status_badge('active', 'Active') ?>
                    </div>
                    <div class="pm-cohort-card__meta" style="margin-top:0.35rem;">
                      <i class="fas fa-map-marker-alt"></i> <?= e($ac['location'] ?: ucwords(str_replace('-', ' ', $ac['province'] ?: 'TBC'))) ?>
                      · <i class="fas fa-broadcast-tower"></i> <?= e(delivery_mode_label($ac['delivery_mode'])) ?>
                    </div>
                    <div class="pm-cohort-card__dates">
                      <span><i class="fas fa-calendar-alt"></i> <?= e(!empty($ac['start_date']) ? format_date($ac['start_date'], 'd M Y') : 'TBC') ?> — <?= e(!empty($ac['end_date']) ? format_date($ac['end_date'], 'd M Y') : 'TBC') ?></span>
                    </div>
                    <div class="pm-cohort-card__capacity">
                      <div class="pm-cohort-card__capacity-head">
                        <span><?= (int) $ac['committed'] ?> / <?= (int) $ac['max_capacity'] ?> participants</span>
                        <span><?= (int) $ac['pct'] ?>%</span>
                      </div>
                      <div class="pm-progress"><div class="pm-progress__bar" style="width:<?= (int) $ac['pct'] ?>%"></div></div>
                    </div>
                    <div class="admin-exec-cohort-item__footer">
                      <span class="admin-exec-cohort-item__stat"><i class="fas fa-file-alt"></i> <?= (int) $ac['applications'] ?> applications</span>
                      <span class="admin-exec-cohort-item__stat"><i class="fas fa-user-plus"></i> <?= (int) $ac['available'] ?> available</span>
                      <a href="<?= url('admin/cohort_detail.php?id=' . (int) $ac['id']) ?>" class="btn btn--ghost btn--sm">Manage <i class="fas fa-arrow-right"></i></a>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </section>

        <!-- =============================================
             SECTION 2: DASHBOARD ANALYTICS
             ============================================= -->
        <section class="dash-section admin-section" id="admin-analytics" data-section="analytics">
          <div class="section__header" style="text-align:left;margin-bottom:1.5rem;">
            <span class="section__badge">Data Intelligence</span>
            <h2 class="section__title" style="font-size:1.5rem;">Dashboard <span class="text-gradient">Analytics</span></h2>
            <p class="section__text" style="font-size:0.9rem;">Comprehensive analytics across all platform dimensions.</p>
          </div>

          <!-- Analytics Filter Bar -->
          <div class="admin-analytics-filters">
            <div class="admin-analytics-filters__left">
              <select class="admin-filter-select" id="analyticsPeriod">
                <option value="7d"<?= $analyticsFilters['period'] === '7d' ? ' selected' : '' ?>>Last 7 Days</option>
                <option value="30d"<?= $analyticsFilters['period'] === '30d' ? ' selected' : '' ?>>Last 30 Days</option>
                <option value="90d"<?= $analyticsFilters['period'] === '90d' ? ' selected' : '' ?>>Last 3 Months</option>
                <option value="6m"<?= $analyticsFilters['period'] === '6m' ? ' selected' : '' ?>>Last 6 Months</option>
                <option value="12m"<?= $analyticsFilters['period'] === '12m' ? ' selected' : '' ?>>Last 12 Months</option>
                <option value="custom"<?= $analyticsFilters['period'] === 'custom' ? ' selected' : '' ?>>Custom Range</option>
              </select>
              <select class="admin-filter-select" id="analyticsCategory">
                <option value="all">All Categories</option>
                <option value="programmes">Programmes</option>
                <option value="applications">Applications</option>
                <option value="placements">Placements</option>
                <option value="talent">Talent Pool</option>
                <option value="skills">Skills</option>
              </select>
              <select class="admin-filter-select" id="analyticsProgrammeFilter">
                <option value="">All Programmes</option>
                <?php foreach ($analyticsOptions['programmes'] as $optP): ?>
                <option value="<?= (int) $optP['id'] ?>"<?= (int) $analyticsFilters['programme_id'] === (int) $optP['id'] ? ' selected' : '' ?>><?= e($optP['name']) ?></option>
                <?php endforeach; ?>
              </select>
              <select class="admin-filter-select" id="analyticsCohortFilter">
                <option value="">All Cohorts</option>
                <?php foreach ($analyticsOptions['cohorts'] as $optC): ?>
                <option value="<?= (int) $optC['id'] ?>"<?= (int) $analyticsFilters['cohort_id'] === (int) $optC['id'] ? ' selected' : '' ?>><?= e($optC['name']) ?></option>
                <?php endforeach; ?>
              </select>
              <select class="admin-filter-select" id="analyticsOpportunityFilter">
                <option value="">All Opportunities</option>
                <?php foreach ($analyticsOptions['opportunities'] as $optO): ?>
                <option value="<?= (int) $optO['id'] ?>"<?= (int) $analyticsFilters['opportunity_id'] === (int) $optO['id'] ? ' selected' : '' ?>><?= e($optO['title']) ?></option>
                <?php endforeach; ?>
              </select>
              <select class="admin-filter-select" id="analyticsStatusFilter">
                <option value="">All Statuses</option>
                <?php foreach ($analyticsOptions['statuses'] as $optS): ?>
                <option value="<?= e($optS['value']) ?>"<?= $analyticsFilters['status'] === $optS['value'] ? ' selected' : '' ?>><?= e($optS['label']) ?> (<?= (int) $optS['count'] ?>)</option>
                <?php endforeach; ?>
              </select>
              <div class="admin-analytics-custom-range" id="analyticsCustomRange" style="display:none;">
                <input type="date" class="admin-filter-select" id="analyticsDateFrom" value="<?= e($analyticsFilters['date_from']) ?>" aria-label="From date">
                <input type="date" class="admin-filter-select" id="analyticsDateTo" value="<?= e($analyticsFilters['date_to']) ?>" aria-label="To date">
              </div>
            </div>
            <div class="admin-analytics-filters__right">
              <button class="btn btn--ghost btn--sm" type="button" id="analyticsExportBtn"><i class="fas fa-download"></i> Export</button>
              <button class="btn btn--ghost btn--sm" type="button" id="analyticsRefreshBtn"><i class="fas fa-sync-alt"></i> Refresh</button>
            </div>
          </div>

          <!-- Analytics load/error state -->
          <div class="adm-analytics-status" id="analyticsStatus" style="display:none;"></div>

          <!-- Analytics Charts Grid -->
          <div class="admin-analytics-grid">
            <div class="admin-analytics-card admin-analytics-card--full">
              <div class="admin-analytics-card__header">
                <h3>Programme Performance</h3>
                <span class="admin-analytics-card__badge">Active</span>
              </div>
              <div class="admin-analytics-chart-container">
                <canvas id="analyticsProgrammeChart"></canvas>
              </div>
            </div>
            <div class="admin-analytics-card">
              <div class="admin-analytics-card__header">
                <h3>Application Statistics</h3>
              </div>
              <div class="admin-analytics-chart-container">
                <canvas id="analyticsApplicationChart"></canvas>
              </div>
            </div>
            <div class="admin-analytics-card">
              <div class="admin-analytics-card__header">
                <h3>Placement Statistics</h3>
              </div>
              <div class="admin-analytics-chart-container">
                <canvas id="analyticsPlacementChart"></canvas>
              </div>
            </div>
            <div class="admin-analytics-card">
              <div class="admin-analytics-card__header">
                <h3>Talent Pool Analytics</h3>
              </div>
              <div class="admin-analytics-chart-container">
                <canvas id="analyticsTalentChart"></canvas>
              </div>
            </div>
            <div class="admin-analytics-card">
              <div class="admin-analytics-card__header">
                <h3>Skills Supply & Demand</h3>
              </div>
              <div class="admin-analytics-chart-container">
                <canvas id="analyticsSkillsChart"></canvas>
              </div>
            </div>
            <div class="admin-analytics-card">
              <div class="admin-analytics-card__header">
                <h3>Application Trend</h3>
                <span class="admin-analytics-card__badge">Time-based</span>
              </div>
              <div class="admin-analytics-chart-container">
                <canvas id="analyticsTrendChart"></canvas>
              </div>
            </div>
            <div class="admin-analytics-card">
              <div class="admin-analytics-card__header">
                <h3>Opportunity Activity</h3>
                <span class="admin-analytics-card__badge">Live</span>
              </div>
              <div class="admin-analytics-chart-container">
                <canvas id="analyticsOpportunityChart"></canvas>
              </div>
              <div class="adm-analytics-list" id="analyticsOpportunityList"></div>
            </div>
            <div class="admin-analytics-card">
              <div class="admin-analytics-card__header">
                <h3>Interview Analytics</h3>
                <span class="admin-analytics-card__badge">Live</span>
              </div>
              <div class="admin-analytics-chart-container">
                <canvas id="analyticsInterviewChart"></canvas>
              </div>
              <div class="adm-analytics-list" id="analyticsInterviewSummary"></div>
            </div>
            <div class="admin-analytics-card">
              <div class="admin-analytics-card__header">
                <h3>Selection &amp; Offers</h3>
                <span class="admin-analytics-card__badge">Live</span>
              </div>
              <div class="admin-analytics-chart-container">
                <canvas id="analyticsSelectionChart"></canvas>
              </div>
            </div>
            <div class="admin-analytics-card">
              <div class="admin-analytics-card__header">
                <h3>Placements by Programme</h3>
              </div>
              <div class="admin-analytics-chart-container">
                <canvas id="analyticsPlacementProgrammeChart"></canvas>
              </div>
            </div>
            <div class="admin-analytics-card">
              <div class="admin-analytics-card__header">
                <h3>Placements by Cohort</h3>
              </div>
              <div class="admin-analytics-chart-container">
                <canvas id="analyticsPlacementCohortChart"></canvas>
              </div>
            </div>
            <div class="admin-analytics-card">
              <div class="admin-analytics-card__header">
                <h3>Candidate Growth</h3>
              </div>
              <div class="admin-analytics-chart-container">
                <canvas id="analyticsGrowthChart"></canvas>
              </div>
            </div>
            <div class="admin-analytics-card">
              <div class="admin-analytics-card__header">
                <h3><a href="<?= url('admin/learning.php') ?>">Learning &amp; Skills</a></h3>
              </div>
              <div class="admin-analytics-chart-container">
                <canvas id="analyticsLearningChart"></canvas>
              </div>
            </div>
            <div class="admin-analytics-card">
              <div class="admin-analytics-card__header">
                <h3>Employment Outcomes</h3>
              </div>
              <div class="admin-analytics-chart-container">
                <canvas id="analyticsOutcomeChart"></canvas>
              </div>
            </div>
            <div class="admin-analytics-card admin-analytics-card--full">
              <div class="admin-analytics-card__header">
                <h3>Recruitment Funnel</h3>
                <span class="admin-analytics-card__badge">Real-time</span>
              </div>
              <div class="admin-analytics-chart-container" style="height:100px;">
                <canvas id="analyticsFunnelChart"></canvas>
              </div>
            </div>
          </div>

          <!-- Analytics Stats Summary (all values from the database) -->
          <div class="admin-analytics-stats">
            <div class="admin-analytics-stat">
              <span class="admin-analytics-stat__number" id="analyticsStatTotalCandidates">0</span>
              <span class="admin-analytics-stat__label">Total Candidates</span>
              <span class="admin-analytics-stat__trend up" id="analyticsStatTotalCandidatesTrend"><i class="fas fa-users"></i> loading...</span>
            </div>
            <div class="admin-analytics-stat">
              <span class="admin-analytics-stat__number" id="analyticsStatUnderReview">0</span>
              <span class="admin-analytics-stat__label">Under Review</span>
              <span class="admin-analytics-stat__trend up" id="analyticsStatUnderReviewTrend"><i class="fas fa-search"></i> loading...</span>
            </div>
            <div class="admin-analytics-stat">
              <span class="admin-analytics-stat__number" id="analyticsStatShortlisted">0</span>
              <span class="admin-analytics-stat__label">Shortlisted</span>
              <span class="admin-analytics-stat__trend up" id="analyticsStatShortlistedTrend"><i class="fas fa-star"></i> loading...</span>
            </div>
            <div class="admin-analytics-stat">
              <span class="admin-analytics-stat__number" id="analyticsStatActiveProgrammes"><?= (int) $analyticsStats['active_programmes'] ?></span>
              <span class="admin-analytics-stat__label">Active Programmes</span>
              <span class="admin-analytics-stat__trend up" id="analyticsStatActiveProgrammesTrend"><i class="fas fa-check"></i> <?= (int) $analyticsStats['total_programmes'] ?> total</span>
            </div>
            <div class="admin-analytics-stat">
              <span class="admin-analytics-stat__number" id="analyticsStatSelected">0</span>
              <span class="admin-analytics-stat__label">Selected</span>
              <span class="admin-analytics-stat__trend up" id="analyticsStatSelectedTrend"><i class="fas fa-check-circle"></i> loading...</span>
            </div>
            <div class="admin-analytics-stat">
              <span class="admin-analytics-stat__number" id="analyticsStatWaitlisted">0</span>
              <span class="admin-analytics-stat__label">Waitlisted</span>
              <span class="admin-analytics-stat__trend up" id="analyticsStatWaitlistedTrend"><i class="fas fa-pause-circle"></i> loading...</span>
            </div>
            <div class="admin-analytics-stat">
              <span class="admin-analytics-stat__number" id="analyticsStatRejected">0</span>
              <span class="admin-analytics-stat__label">Rejected</span>
              <span class="admin-analytics-stat__trend up" id="analyticsStatRejectedTrend"><i class="fas fa-times-circle"></i> loading...</span>
            </div>
            <div class="admin-analytics-stat">
              <span class="admin-analytics-stat__number" id="analyticsStatTotalApplications"><?= (int) $analyticsStats['total_applications'] ?></span>
              <span class="admin-analytics-stat__label">Total Applications</span>
              <span class="admin-analytics-stat__trend up" id="analyticsStatTotalApplicationsTrend"><i class="fas fa-file-alt"></i> <?= (int) $analyticsStats['new_applications'] ?> this period</span>
            </div>
            <div class="admin-analytics-stat">
              <span class="admin-analytics-stat__number" id="analyticsStatHiredPlaced">0</span>
              <span class="admin-analytics-stat__label">Hired / Placed</span>
              <span class="admin-analytics-stat__trend up" id="analyticsStatHiredPlacedTrend"><i class="fas fa-handshake"></i> loading...</span>
            </div>
            <div class="admin-analytics-stat">
              <span class="admin-analytics-stat__number" id="analyticsStatActivePlacements"><?= (int) $analyticsStats['active_placements'] ?></span>
              <span class="admin-analytics-stat__label">Active Placements</span>
              <span class="admin-analytics-stat__trend up" id="analyticsStatActivePlacementsTrend"><i class="fas fa-hourglass-half"></i> <?= (int) $analyticsStats['pending_placements'] ?> pending</span>
            </div>
            <div class="admin-analytics-stat">
              <span class="admin-analytics-stat__number" id="analyticsStatTalentPool"><?= (int) $analyticsStats['talent_pool'] ?></span>
              <span class="admin-analytics-stat__label">Talent Pool</span>
              <span class="admin-analytics-stat__trend up" id="analyticsStatTalentPoolTrend"><i class="fas fa-user-plus"></i> <?= (int) $analyticsStats['new_candidates'] ?> new</span>
            </div>
            <div class="admin-analytics-stat">
              <span class="admin-analytics-stat__number" id="analyticsStatCompletionRate"><?= (int) $analyticsStats['completion_rate'] ?><span class="admin-analytics-stat__suffix">%</span></span>
              <span class="admin-analytics-stat__label">Completion Rate</span>
              <span class="admin-analytics-stat__trend up" id="analyticsStatCompletionRateTrend"><i class="fas fa-flag-checkered"></i> placements completed</span>
            </div>
            <div class="admin-analytics-stat">
              <span class="admin-analytics-stat__number" id="analyticsStatProfileCompleteness"><?= (int) $analyticsStats['profile_completeness'] ?><span class="admin-analytics-stat__suffix">%</span></span>
              <span class="admin-analytics-stat__label">Profile Completeness</span>
              <span class="admin-analytics-stat__trend up" id="analyticsStatProfileCompletenessTrend"><i class="fas fa-id-card"></i> average completeness</span>
            </div>
          </div>
        </section>

        <!-- =============================================
             SECTION 3: ADMINISTRATIVE ALERTS
             ============================================= -->
        <section class="dash-section admin-section" id="admin-alerts" data-section="alerts">
          <div class="section__header" style="text-align:left;margin-bottom:1.5rem;">
            <span class="section__badge">Intelligent Monitoring</span>
            <h2 class="section__title" style="font-size:1.5rem;">Administrative <span class="text-gradient">Alerts</span></h2>
            <p class="section__text" style="font-size:0.9rem;">Smart alerts and notifications requiring your attention.</p>
          </div>

          <div class="admin-alerts-grid">
            <div class="admin-alert-card admin-alert-card--urgent">
              <div class="admin-alert-card__icon"><i class="fas fa-file-excel"></i></div>
              <div class="admin-alert-card__content">
                <span class="admin-alert-card__title">Expiring Documents</span>
                <span class="admin-alert-card__message">12 candidates have expiring compliance documents within 7 days.</span>
              </div>
              <span class="admin-alert-card__time">2h ago</span>
              <button class="admin-alert-card__action" aria-label="Dismiss"><i class="fas fa-times"></i></button>
            </div>
            <div class="admin-alert-card admin-alert-card--warning">
              <div class="admin-alert-card__icon"><i class="fas fa-calendar-times"></i></div>
              <div class="admin-alert-card__content">
                <span class="admin-alert-card__title">Closing Opportunities</span>
                <span class="admin-alert-card__message">5 opportunities are closing within the next 48 hours.</span>
              </div>
              <span class="admin-alert-card__time">5h ago</span>
              <button class="admin-alert-card__action" aria-label="Dismiss"><i class="fas fa-times"></i></button>
            </div>
            <div class="admin-alert-card admin-alert-card--danger">
              <div class="admin-alert-card__icon"><i class="fas fa-clock"></i></div>
              <div class="admin-alert-card__content">
                <span class="admin-alert-card__title">Missing Attendance Records</span>
                <span class="admin-alert-card__message">24 candidates missing attendance logs for the current period.</span>
              </div>
              <span class="admin-alert-card__time">1d ago</span>
              <button class="admin-alert-card__action" aria-label="Dismiss"><i class="fas fa-times"></i></button>
            </div>
            <div class="admin-alert-card">
              <div class="admin-alert-card__icon"><i class="fas fa-user-edit"></i></div>
              <div class="admin-alert-card__content">
                <span class="admin-alert-card__title">Incomplete Profiles</span>
                <span class="admin-alert-card__message">340 candidates have profiles below 50% completeness.</span>
              </div>
              <span class="admin-alert-card__time">1d ago</span>
              <button class="admin-alert-card__action" aria-label="Dismiss"><i class="fas fa-times"></i></button>
            </div>
            <div class="admin-alert-card admin-alert-card--warning">
              <div class="admin-alert-card__icon"><i class="fas fa-shield-alt"></i></div>
              <div class="admin-alert-card__content">
                <span class="admin-alert-card__title">Consent Issues</span>
                <span class="admin-alert-card__message">18 candidates require consent renewal for data processing.</span>
              </div>
              <span class="admin-alert-card__time">2d ago</span>
              <button class="admin-alert-card__action" aria-label="Dismiss"><i class="fas fa-times"></i></button>
            </div>
            <div class="admin-alert-card admin-alert-card--danger">
              <div class="admin-alert-card__icon"><i class="fas fa-exclamation-triangle"></i></div>
              <div class="admin-alert-card__content">
                <span class="admin-alert-card__title">Placement Conflicts</span>
                <span class="admin-alert-card__message">3 candidates have overlapping placement schedules.</span>
              </div>
              <span class="admin-alert-card__time">3d ago</span>
              <button class="admin-alert-card__action" aria-label="Dismiss"><i class="fas fa-times"></i></button>
            </div>
          </div>
        </section>

<!-- =============================================
             SECTION 4: PROGRAMME MANAGEMENT (dynamic)
             ============================================= -->
        <section class="dash-section admin-section" id="admin-programmes" data-section="programmes">
          <div class="section__header" style="text-align:left;margin-bottom:1.5rem;">
            <span class="section__badge">Programme Management</span>
            <h2 class="section__title" style="font-size:1.5rem;">Programme <span class="text-gradient">Management</span></h2>
            <p class="section__text" style="font-size:0.9rem;">Create, manage, and monitor programme performance across cohorts.</p>
          </div>

          <!-- Programme Toolbar -->
          <div class="admin-toolbar">
            <div class="admin-toolbar__left">
              <a href="<?= url('admin/programme_create.php') ?>" class="btn btn--primary btn--sm"><i class="fas fa-plus"></i> Create Programme</a>
              <a href="<?= url('admin/programmes.php') ?>" class="btn btn--outline btn--sm"><i class="fas fa-th-list"></i> Manage Programmes</a>
            </div>
            <div class="admin-toolbar__right">
              <div class="admin-search-bar">
                <i class="fas fa-search"></i>
                <input type="text" class="admin-search-input" id="progSearchInput" placeholder="Search programmes..." oninput="filterDashProgrammes(this.value)">
              </div>
            </div>
          </div>

          <!-- Programme Stats (dynamic) -->
          <div class="admin-stats-row">
            <div class="admin-stat-chip"><span class="admin-stat-chip__value"><?= (int)$totalProgrammes ?></span> Total</div>
            <div class="admin-stat-chip"><span class="admin-stat-chip__value"><?= (int)$activeProgrammes ?></span> Active</div>
            <div class="admin-stat-chip"><span class="admin-stat-chip__value"><?= (int)$draftProgrammes ?></span> Draft</div>
            <div class="admin-stat-chip"><span class="admin-stat-chip__value"><?= (int)$completedProgrammes ?></span> Completed</div>
            <div class="admin-stat-chip"><span class="admin-stat-chip__value"><?= (int)$archivedProgrammes ?></span> Archived</div>
            <div class="admin-stat-chip"><span class="admin-stat-chip__value"><?= (int)$activeCohorts ?></span> Active Cohorts</div>
            <div class="admin-stat-chip"><span class="admin-stat-chip__value"><?= (int)$totalCapacity ?></span> Capacity</div>
            <div class="admin-stat-chip"><span class="admin-stat-chip__value"><?= (int)$totalParticipants ?></span> Participants</div>
          </div>

          <!-- Recent Programmes -->
          <div class="admin-programme-grid" id="adminProgGrid">
            <?php if (empty($recentProgrammes)): ?>
              <div class="admin-empty-state">
                <div class="admin-empty-state__icon"><i class="fas fa-graduation-cap"></i></div>
                <h3>No programmes have been created yet.</h3>
                <p>Create your first programme to begin configuring cohorts and opportunities.</p>
                <a href="<?= url('admin/programme_create.php') ?>" class="btn btn--primary btn--sm"><i class="fas fa-plus"></i> Create Programme</a>
              </div>
            <?php else: ?>
              <?php foreach ($recentProgrammes as $prog): ?>
                <div class="admin-programme-card" data-search="<?= e(strtolower($prog['name'] . ' ' . $prog['type'] . ' ' . ($prog['description'] ?? ''))) ?>">
                  <div class="admin-programme-card__head">
                    <div class="admin-programme-card__icon"><i class="fas fa-graduation-cap"></i></div>
                    <span class="tag tag--<?= e($prog['status']) ?>"><?= e(ucfirst($prog['status'])) ?></span>
                  </div>
                  <h3 class="admin-programme-card__title"><?= e($prog['name']) ?></h3>
                  <p class="admin-programme-card__sub"><?= e(programme_type_label($prog['type'])) ?></p>
                  <p class="admin-programme-card__desc"><?= e(mb_strimwidth($prog['description'] ?? 'No description', 0, 90, '…')) ?></p>
                  <div class="admin-programme-card__meta">
                    <span><i class="fas fa-layer-group"></i> <?= (int)$prog['cohort_count'] ?> cohorts</span>
                    <span><i class="fas fa-users"></i> <?= (int)Programme::participantCount((int)$prog['id']) ?> participants</span>
                  </div>
                  <div class="admin-programme-card__actions">
                    <a href="<?= url('admin/programme_detail.php?id=' . (int)$prog['id']) ?>" class="btn btn--outline btn--sm">View</a>
                    <a href="<?= url('admin/programme_edit.php?id=' . (int)$prog['id']) ?>" class="btn btn--ghost btn--sm">Edit</a>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>
        </section>

        <!-- =============================================
             SECTION 5: OPPORTUNITY MANAGEMENT
             ============================================= -->
        <section class="dash-section admin-section" id="admin-opportunities" data-section="opportunities">
          <div class="section__header" style="text-align:left;margin-bottom:1.5rem;">
            <span class="section__badge">Opportunity Management</span>
            <h2 class="section__title" style="font-size:1.5rem;">Opportunity <span class="text-gradient">Management</span></h2>
            <p class="section__text" style="font-size:0.9rem;">Create, publish, and manage opportunities across programmes.</p>
          </div>

<div class="admin-toolbar">
            <div class="admin-toolbar__left">
              <a href="<?= url('admin/opportunity_create.php') ?>" class="btn btn--primary btn--sm"><i class="fas fa-plus"></i> Create Opportunity</a>
              <a href="<?= url('admin/opportunities.php') ?>" class="btn btn--outline btn--sm"><i class="fas fa-th-list"></i> Manage Opportunities</a>
            </div>
            <div class="admin-toolbar__right">
              <div class="admin-search-bar">
                <i class="fas fa-search"></i>
                <input type="text" class="admin-search-input" id="adminOppSearch" placeholder="Search opportunities..." oninput="filterDashOpportunities(this.value)">
              </div>
            </div>
          </div>

          <!-- Opportunity Stats (matching programme management style) -->
          <div class="admin-stats-row">
            <div class="admin-stat-chip"><span class="admin-stat-chip__value"><?= number_format($totalOpportunities) ?></span> Total Opportunities</div>
            <div class="admin-stat-chip"><span class="admin-stat-chip__value"><?= number_format($totalPositions) ?></span> Available Positions</div>
            <div class="admin-stat-chip"><span class="admin-stat-chip__value"><?= number_format($totalOppApplications) ?></span> Total Applications</div>
            <div class="admin-stat-chip"><span class="admin-stat-chip__value"><?= number_format($avgApplicationsPerOpp, 1) ?></span> Avg. Applications / Opportunity</div>
            <div class="admin-stat-chip"><span class="admin-stat-chip__value"><?= (int)$publishedOpps ?></span> Published</div>
            <div class="admin-stat-chip"><span class="admin-stat-chip__value"><?= (int)$draftOpps ?></span> Draft</div>
            <div class="admin-stat-chip admin-stat-chip--danger"><span class="admin-stat-chip__value"><?= (int)$closingSoonOpps ?></span> Closing Soon</div>
            <div class="admin-stat-chip"><span class="admin-stat-chip__value"><?= (int)$closedOpps ?></span> Closed</div>
            <div class="admin-stat-chip"><span class="admin-stat-chip__value"><?= (int)$archivedOpps ?></span> Archived</div>
            <div class="admin-stat-chip"><span class="admin-stat-chip__value"><?= (int)$newOppsWeek ?></span> New This Week</div>
          </div>

          <?php if (empty($allOpportunities)): ?>
            <!-- Empty State -->
            <div class="opp-section-container">
              <div class="admin-empty-state">
                <div class="admin-empty-state__icon"><i class="fas fa-briefcase"></i></div>
                <h3>No opportunities have been created yet.</h3>
                <p>Create your first opportunity and connect it to an existing programme and cohort.</p>
                <a href="<?= url('admin/opportunity_create.php') ?>" class="btn btn--primary btn--sm"><i class="fas fa-plus"></i> Create Opportunity</a>
              </div>
            </div>
          <?php else: ?>

            <!-- Published Opportunities Container -->
            <?php if (!empty($recentPublishedOpportunities)): ?>
            <div class="opp-section-container opp-section-container--published">
              <div class="opp-section-header">
                <div class="opp-section-header__left">
                  <div class="opp-section-header__icon"><i class="fas fa-globe"></i></div>
                  <div>
                    <h3 class="opp-section-header__title">Published Opportunities</h3>
                    <p class="opp-section-header__sub">Live opportunities accepting applications</p>
                  </div>
                </div>
                <span class="opp-section-header__badge"><?= count($publishedOpportunities) ?> published</span>
              </div>
              <div class="admin-opp-grid" id="adminOppGrid">
                <?php foreach ($recentPublishedOpportunities as $op): ?>
                  <div class="admin-opp-card" data-search="<?= e(strtolower($op['title'] . ' ' . ($op['programme_name'] ?? '') . ' ' . ($op['cohort_name'] ?? ''))) ?>">
                    <div class="admin-opp-card__head">
                      <div class="admin-opp-card__icon"><i class="fas fa-briefcase"></i></div>
                      <span class="tag tag--published">Published</span>
                    </div>
                    <h3 class="admin-opp-card__title"><?= e($op['title']) ?></h3>
                    <p class="admin-opp-card__sub"><?= e(OPPORTUNITY_TYPE_LABELS[$op['type']] ?? ucfirst($op['type'])) ?></p>
                    <p class="admin-opp-card__desc"><?= e(mb_strimwidth($op['short_description'] ?? 'No description', 0, 90, '…')) ?></p>
                    <div class="admin-opp-card__meta">
                      <span><i class="fas fa-graduation-cap"></i> <?= e($op['programme_name'] ?? '—') ?></span>
                      <span><i class="fas fa-layer-group"></i> <?= e($op['cohort_name'] ?? 'No cohort') ?></span>
                    </div>
                    <div class="admin-opp-card__stats">
                      <span><i class="fas fa-users"></i> <?= (int)$op['available_positions'] ?> positions</span>
                      <span><i class="fas fa-file-alt"></i> <?= (int)($op['applications_count'] ?? 0) ?> applications</span>
                    </div>
                    <div class="admin-opp-card__actions">
                      <a href="<?= url('admin/opportunity_detail.php?id=' . (int)$op['id']) ?>" class="btn btn--outline btn--sm"><i class="fas fa-eye"></i> View</a>
                      <a href="<?= url('admin/opportunity_edit.php?id=' . (int)$op['id']) ?>" class="btn btn--ghost btn--sm"><i class="fas fa-edit"></i> Edit</a>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            </div>
            <?php endif; ?>

            <!-- Other Opportunities Container (Draft, Closing Soon, Closed) -->
            <?php if (!empty($recentOtherOpportunities)): ?>
            <div class="opp-section-container opp-section-container--others">
              <div class="opp-section-header">
                <div class="opp-section-header__left">
                  <div class="opp-section-header__icon"><i class="fas fa-clipboard-list"></i></div>
                  <div>
                    <h3 class="opp-section-header__title">Other Opportunities</h3>
                    <p class="opp-section-header__sub">Drafts, closing soon, and closed opportunities</p>
                  </div>
                </div>
                <span class="opp-section-header__badge"><?= count($otherOpportunities) ?> items</span>
              </div>
              <div class="admin-opp-grid" id="adminOppGridOther">
                <?php foreach ($recentOtherOpportunities as $op): ?>
                  <?php
                    $statusLabel = OPPORTUNITY_STATUS_LABELS[$op['status']] ?? ucfirst($op['status']);
                  ?>
                  <div class="admin-opp-card" data-search="<?= e(strtolower($op['title'] . ' ' . ($op['programme_name'] ?? '') . ' ' . ($op['cohort_name'] ?? ''))) ?>">
                    <div class="admin-opp-card__head">
                      <div class="admin-opp-card__icon"><i class="fas fa-briefcase"></i></div>
                      <span class="tag tag--<?= e($op['status']) ?>"><?= e($statusLabel) ?></span>
                    </div>
                    <h3 class="admin-opp-card__title"><?= e($op['title']) ?></h3>
                    <p class="admin-opp-card__sub"><?= e(OPPORTUNITY_TYPE_LABELS[$op['type']] ?? ucfirst($op['type'])) ?></p>
                    <p class="admin-opp-card__desc"><?= e(mb_strimwidth($op['short_description'] ?? 'No description', 0, 90, '…')) ?></p>
                    <div class="admin-opp-card__meta">
                      <span><i class="fas fa-graduation-cap"></i> <?= e($op['programme_name'] ?? '—') ?></span>
                      <span><i class="fas fa-layer-group"></i> <?= e($op['cohort_name'] ?? 'No cohort') ?></span>
                    </div>
                    <div class="admin-opp-card__stats">
                      <span><i class="fas fa-users"></i> <?= (int)$op['available_positions'] ?> positions</span>
                      <span><i class="fas fa-file-alt"></i> <?= (int)($op['applications_count'] ?? 0) ?> applications</span>
                    </div>
                    <div class="admin-opp-card__actions">
                      <a href="<?= url('admin/opportunity_detail.php?id=' . (int)$op['id']) ?>" class="btn btn--outline btn--sm"><i class="fas fa-eye"></i> View</a>
                      <a href="<?= url('admin/opportunity_edit.php?id=' . (int)$op['id']) ?>" class="btn btn--ghost btn--sm"><i class="fas fa-edit"></i> Edit</a>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            </div>
            <?php endif; ?>

          <?php endif; ?>
        </section>

        <!-- =============================================
             SECTION 6: APPLICATION MANAGEMENT
             ============================================= -->
        <section class="dash-section admin-section" id="admin-applications" data-section="applications">
          <div class="section__header" style="text-align:left;margin-bottom:1.5rem;">
            <span class="section__badge">Application Management</span>
            <h2 class="section__title" style="font-size:1.5rem;">Application <span class="text-gradient">Management</span></h2>
            <p class="section__text" style="font-size:0.9rem;">Review, shortlist, and manage candidate applications.</p>
          </div>

          <!-- Application Status Pipeline (dynamic) -->
          <div class="admin-pipeline" id="adminPipeline">
            <div class="admin-pipeline__stage">
              <div class="admin-pipeline__header">
                <span class="admin-pipeline__count"><?= $appSubmitted ?></span>
                <span class="admin-pipeline__label">Submitted</span>
              </div>
              <div class="admin-pipeline__cards" data-stage="submitted">
                <!-- Populated by JS -->
              </div>
            </div>
            <div class="admin-pipeline__stage">
              <div class="admin-pipeline__header">
                <span class="admin-pipeline__count"><?= $appReview ?></span>
                <span class="admin-pipeline__label">Under Review</span>
              </div>
              <div class="admin-pipeline__cards" data-stage="review"></div>
            </div>
            <div class="admin-pipeline__stage">
              <div class="admin-pipeline__header">
                <span class="admin-pipeline__count"><?= $appAssessment ?></span>
                <span class="admin-pipeline__label">Assessment</span>
              </div>
              <div class="admin-pipeline__cards" data-stage="assessment"></div>
            </div>
            <div class="admin-pipeline__stage">
              <div class="admin-pipeline__header">
                <span class="admin-pipeline__count"><?= $appInterview ?></span>
                <span class="admin-pipeline__label">Interview</span>
              </div>
              <div class="admin-pipeline__cards" data-stage="interview"></div>
            </div>
            <div class="admin-pipeline__stage">
              <div class="admin-pipeline__header">
                <span class="admin-pipeline__count"><?= $appWaitlisted ?></span>
                <span class="admin-pipeline__label">Waitlisted</span>
              </div>
              <div class="admin-pipeline__cards" data-stage="waitlisted"></div>
            </div>
            <div class="admin-pipeline__stage">
              <div class="admin-pipeline__header">
                <span class="admin-pipeline__count admin-pipeline__count--success"><?= $appSelected ?></span>
                <span class="admin-pipeline__label">Selected</span>
              </div>
              <div class="admin-pipeline__cards" data-stage="selected"></div>
            </div>
            <div class="admin-pipeline__stage">
              <div class="admin-pipeline__header">
                <span class="admin-pipeline__count admin-pipeline__count--danger"><?= $appRejected ?></span>
                <span class="admin-pipeline__label">Rejected</span>
              </div>
              <div class="admin-pipeline__cards" data-stage="rejected"></div>
            </div>
            <div class="admin-pipeline__stage">
              <div class="admin-pipeline__header">
                <span class="admin-pipeline__count admin-pipeline__count--muted"><?= $appWithdrawn ?></span>
                <span class="admin-pipeline__label">Withdrawn</span>
              </div>
              <div class="admin-pipeline__cards" data-stage="withdrawn"></div>
            </div>
          </div>

          <!-- Application Filters -->
          <div class="admin-toolbar" style="margin-top:1.5rem;">
            <div class="admin-toolbar__left">
              <button class="btn btn--outline btn--sm"><i class="fas fa-filter"></i> Advanced Filters</button>
              <button class="btn btn--outline btn--sm"><i class="fas fa-check-double"></i> Bulk Actions</button>
              <button class="btn btn--outline btn--sm"><i class="fas fa-file-export"></i> Export</button>
            </div>
            <div class="admin-toolbar__right">
              <a href="<?= url('admin/applications.php') ?>" class="btn btn--primary btn--sm"><i class="fas fa-external-link-alt"></i> View All Applications</a>
              <div class="admin-search-bar">
                <i class="fas fa-search"></i>
                <input type="text" class="admin-search-input" id="appSearchInput" placeholder="Search applications...">
              </div>
            </div>
          </div>

          <!-- Application Stats Summary -->
          <div class="app-stats">
            <div class="app-stat app-stat--total">
              <div class="app-stat__icon"><i class="fas fa-file-alt"></i></div>
              <div>
                <span class="app-stat__value"><?= number_format($totalAppCount) ?></span>
                <span class="app-stat__label">Total Applications</span>
              </div>
            </div>
            <div class="app-stat app-stat--submitted">
              <div class="app-stat__icon"><i class="fas fa-paper-plane"></i></div>
              <div>
                <span class="app-stat__value"><?= number_format($appSubmitted) ?></span>
                <span class="app-stat__label">Submitted</span>
              </div>
            </div>
            <div class="app-stat app-stat--review">
              <div class="app-stat__icon"><i class="fas fa-search"></i></div>
              <div>
                <span class="app-stat__value"><?= number_format($appReview) ?></span>
                <span class="app-stat__label">Under Review</span>
              </div>
            </div>
            <div class="app-stat app-stat--interview">
              <div class="app-stat__icon"><i class="fas fa-user-tie"></i></div>
              <div>
                <span class="app-stat__value"><?= number_format($appInterview) ?></span>
                <span class="app-stat__label">Interview</span>
              </div>
            </div>
            <div class="app-stat app-stat--selected">
              <div class="app-stat__icon"><i class="fas fa-check-circle"></i></div>
              <div>
                <span class="app-stat__value"><?= number_format($appSelected) ?></span>
                <span class="app-stat__label">Selected</span>
              </div>
            </div>
            <div class="app-stat app-stat--rejected">
              <div class="app-stat__icon"><i class="fas fa-times-circle"></i></div>
              <div>
                <span class="app-stat__value"><?= number_format($appRejected) ?></span>
                <span class="app-stat__label">Rejected</span>
              </div>
            </div>
          </div>

          <!-- Application Table (dynamic) -->
          <div class="app-table-container" id="adminAppTable">
            <?php if (empty($recentApplications)): ?>
              <div style="padding:2rem;text-align:center;color:var(--text-light);">No applications found.</div>
            <?php else: ?>
            <table class="app-table">
              <thead>
                <tr>
                  <th>Reference</th>
                  <th>Candidate</th>
                  <th>Opportunity</th>
                  <th>Status</th>
                  <th>Submitted</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($recentApplications as $app): ?>
                  <?php
                    $status = $app['status'] ?? 'draft';
                    $badgeTone = Application::badgeTone($status);
                    $statusLabel = Application::label($status);
                    $candidateName = $app['candidate_name'] ?? $app['candidate_email'] ?? '—';
                  ?>
                  <tr>
                    <td><a href="<?= url('admin/application.php?id=' . (int) $app['id']) ?>" class="app-ref-link"><?= e($app['application_reference'] ?? '—') ?></a></td>
                    <td>
                      <div class="app-candidate">
                        <div class="app-candidate__name"><?= e($candidateName) ?></div>
                        <div class="app-candidate__email"><?= e($app['candidate_email'] ?? '') ?></div>
                      </div>
                    </td>
                    <td>
                      <div class="app-opportunity">
                        <div class="app-opportunity__title"><?= e($app['opportunity_title'] ?? '—') ?></div>
                        <div class="app-opportunity__programme"><?= e($app['programme_name'] ?? '') ?></div>
                      </div>
                    </td>
                    <td><span class="app-status-badge app-status-badge--<?= e($badgeTone) ?>"><?= e($statusLabel) ?></span></td>
                    <td class="app-date"><?= !empty($app['submitted_at']) ? e(format_date($app['submitted_at'], 'd M Y')) : '<span class="app-status-badge app-status-badge--muted">Draft</span>' ?></td>
                    <td class="app-actions">
                      <a href="<?= url('admin/application.php?id=' . (int) $app['id']) ?>" class="btn btn--ghost btn--sm" title="View Details"><i class="fas fa-eye"></i></a>
                      <a href="<?= url('admin/application.php?id=' . (int) $app['id']) ?>&action=manage" class="btn btn--primary btn--sm" title="Manage"><i class="fas fa-cog"></i></a>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
            <?php endif; ?>
          </div>
        </section>

        <!-- =============================================
             SECTION 7: PLACEMENT MANAGEMENT
             ============================================= -->
        <section class="dash-section admin-section" id="admin-placements" data-section="placements">
          <div class="section__header" style="text-align:left;margin-bottom:1.5rem;">
            <span class="section__badge">Placement Management</span>
            <h2 class="section__title" style="font-size:1.5rem;">Placement <span class="text-gradient">Management</span></h2>
            <p class="section__text" style="font-size:0.9rem;">Manage candidate placements, host organisations, and workplace activities.</p>
          </div>

          <div class="admin-toolbar">
            <div class="admin-toolbar__left">
              <a href="create-placement.php" class="btn btn--primary btn--sm"><i class="fas fa-plus"></i> New Placement</a>
              <a href="placements.php" class="btn btn--outline btn--sm"><i class="fas fa-th-list"></i> Manage Placements</a>
              <select class="admin-filter-select" id="placementFilterStatus">
                <option value="all">All Statuses</option>
                <option value="active">Active</option>
                <option value="completed">Completed</option>
                <option value="upcoming">Upcoming</option>
                <option value="risk">At Risk</option>
              </select>
            </div>
            <div class="admin-toolbar__right">
              <div class="admin-search-bar">
                <i class="fas fa-search"></i>
                <input type="text" class="admin-search-input" id="placementSearch" placeholder="Search placements...">
              </div>
            </div>
          </div>

          <!-- Placement Stats (real database data) -->
          <div class="admin-stats-row">
            <div class="admin-stat-chip"><span class="admin-stat-chip__value"><?= (int)$placementTotal ?></span> Total Placements</div>
            <div class="admin-stat-chip"><span class="admin-stat-chip__value"><?= (int)$placementPending ?></span> Pending</div>
            <div class="admin-stat-chip"><span class="admin-stat-chip__value"><?= (int)$placementActive ?></span> Active</div>
            <div class="admin-stat-chip"><span class="admin-stat-chip__value"><?= (int)$placementCompleted ?></span> Completed</div>
            <div class="admin-stat-chip admin-stat-chip--danger"><span class="admin-stat-chip__value"><?= (int)$placementWithdrawn ?></span> Withdrawn/Cancelled</div>
          </div>

          <?php if (empty($recentPlacements)): ?>
            <div class="admin-empty-state">
              <div class="admin-empty-state__icon"><i class="fas fa-handshake"></i></div>
              <h3>No placements yet</h3>
              <p style="color:var(--text-light);margin-bottom:1rem;">Placements appear here once candidates with accepted offers are placed. Run <code>database/placements.sql</code> if the placements tables are missing.</p>
              <a href="create-placement.php" class="btn btn--primary btn--sm"><i class="fas fa-plus"></i> New Placement</a>
            </div>
          <?php else: ?>
          <div class="app-table-container">
            <table class="app-table">
              <thead>
                <tr>
                  <th>Candidate</th>
                  <th>Programme / Cohort</th>
                  <th>Dept / Location</th>
                  <th>Supervisor</th>
                  <th>Dates</th>
                  <th>Status</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody id="adminPlacementTableBody">
                <?php foreach ($recentPlacements as $pl): ?>
                  <?php
                    $plName = trim(($pl['first_name'] ?? '') . ' ' . ($pl['last_name'] ?? ''));
                    $plStatus = $pl['status'] ?? 'pending_placement';
                    $plTone = match ($plStatus) {
                        'active', 'placed' => 'success',
                        'completed' => 'primary',
                        'cancelled', 'withdrawn' => 'danger',
                        'placement_in_progress' => 'warning',
                        default => 'muted',
                    };
                  ?>
                  <tr data-search="<?= e(strtolower($plName . ' ' . ($pl['email'] ?? '') . ' ' . ($pl['placement_reference'] ?? '') . ' ' . ($pl['programme_name'] ?? '') . ' ' . ($pl['cohort_name'] ?? ''))) ?>" data-status="<?= e($plStatus) ?>">
                    <td>
                      <div class="app-candidate">
                        <div class="app-candidate__name"><?= e($plName !== '' ? $plName : '—') ?></div>
                        <div class="app-candidate__email"><?= e($pl['email'] ?? '') ?> · <?= e($pl['placement_reference'] ?? '') ?></div>
                      </div>
                    </td>
                    <td>
                      <div class="app-opportunity">
                        <div class="app-opportunity__title"><?= e($pl['programme_name'] ?? '—') ?></div>
                        <div class="app-opportunity__programme"><?= e($pl['cohort_name'] ?? '') ?></div>
                      </div>
                    </td>
                    <td><?= e($pl['department'] ?? '—') ?><br><small style="color:var(--text-light);"><?= e($pl['location'] ?? '') ?></small></td>
                    <td><?= e(trim($pl['supervisor_name'] ?? '') !== '' ? $pl['supervisor_name'] : 'Unassigned') ?></td>
                    <td class="app-date"><?= e(!empty($pl['start_date']) ? format_date($pl['start_date'], 'd M Y') : '—') ?> &ndash; <?= e(!empty($pl['end_date']) ? format_date($pl['end_date'], 'd M Y') : '—') ?></td>
                    <td><span class="tag tag--<?= e($plTone) ?>"><?= e(ucwords(str_replace('_', ' ', $plStatus))) ?></span></td>
                    <td class="app-actions">
                      <a href="placements.php?view=<?= (int)$pl['id'] ?>" class="btn btn--ghost btn--sm" title="View placement"><i class="fas fa-eye"></i></a>
                      <a href="placements.php?manage=<?= (int)$pl['id'] ?>" class="btn btn--primary btn--sm" title="Manage"><i class="fas fa-cog"></i></a>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php endif; ?>
        </section>

        <!-- =============================================
             SECTION 8: INTERVIEW MANAGEMENT
             ============================================= -->
        <section class="dash-section admin-section" id="admin-interviews" data-section="interviews">
          <div class="section__header" style="text-align:left;margin-bottom:1.5rem;">
            <span class="section__badge">Interview Management</span>
            <h2 class="section__title" style="font-size:1.5rem;">Interview <span class="text-gradient">Management</span></h2>
            <p class="section__text" style="font-size:0.9rem;">Schedule, manage, and track interviews and assessments.</p>
          </div>

          <div class="admin-toolbar">
            <div class="admin-toolbar__left">
              <a href="<?= url('admin/interview_schedule.php') ?>" class="btn btn--primary btn--sm"><i class="fas fa-plus"></i> Schedule Interview</a>
              <a href="<?= url('admin/interviews.php') ?>" class="btn btn--primary btn--sm"><i class="fas fa-calendar-check"></i> Manage Interviews</a>
              <a href="<?= url('admin/interviews.php?date_from=' . $weekStart . '&date_to=' . $weekEnd) ?>" class="btn btn--outline btn--sm" title="Open the interview module for this week"><i class="fas fa-calendar-alt"></i> Calendar View</a>
              <select class="admin-filter-select" id="interviewFilterDate" aria-label="Filter upcoming interviews by date range">
                <option value="today" <?= $interviewRange === 'today' ? 'selected' : '' ?>>Today</option>
                <option value="week" <?= $interviewRange === 'week' ? 'selected' : '' ?>>This Week</option>
                <option value="month" <?= $interviewRange === 'month' ? 'selected' : '' ?>>This Month</option>
                <option value="all" <?= $interviewRange === 'all' ? 'selected' : '' ?>>All Upcoming</option>
              </select>
            </div>
            <div class="admin-toolbar__right" style="display:flex;align-items:center;gap:0.75rem;">
              <div class="admin-search-bar">
                <i class="fas fa-search"></i>
                <input type="text" class="admin-search-input" id="interviewSearch" placeholder="Search upcoming interviews...">
              </div>
            </div>
          </div>

          <!-- Interview statistics — live counts from the interviews table (click to filter) -->
          <div class="admin-stats-row">
            <a class="admin-stat-chip admin-stat-chip--lg" href="<?= url('admin/interviews.php') ?>" title="All interviews"><span class="admin-stat-chip__value"><?= (int) $totalInterviews ?></span> Total Interviews</a>
            <a class="admin-stat-chip admin-stat-chip--lg" href="<?= url('admin/interviews.php?status=upcoming') ?>" title="Interviews still to take place"><span class="admin-stat-chip__value"><?= (int) $upcomingInterviewsCount ?></span> Upcoming</a>
            <a class="admin-stat-chip admin-stat-chip--lg" href="<?= url('admin/interviews.php?status=scheduled') ?>"><span class="admin-stat-chip__value"><?= (int) ($interviewStatusCounts['scheduled'] ?? 0) ?></span> Scheduled</a>
            <a class="admin-stat-chip admin-stat-chip--lg" href="<?= url('admin/interviews.php?status=confirmed') ?>"><span class="admin-stat-chip__value"><?= (int) ($interviewStatusCounts['confirmed'] ?? 0) ?></span> Confirmed</a>
            <a class="admin-stat-chip admin-stat-chip--lg" href="<?= url('admin/interviews.php?status=rescheduled') ?>"><span class="admin-stat-chip__value"><?= (int) ($interviewStatusCounts['rescheduled'] ?? 0) ?></span> Rescheduled</a>
            <a class="admin-stat-chip admin-stat-chip--lg" href="<?= url('admin/interviews.php?status=completed') ?>"><span class="admin-stat-chip__value"><?= (int) ($interviewStatusCounts['completed'] ?? 0) ?></span> Completed</a>
            <a class="admin-stat-chip admin-stat-chip--lg admin-stat-chip--danger" href="<?= url('admin/interviews.php?status=cancelled') ?>"><span class="admin-stat-chip__value"><?= (int) ($interviewStatusCounts['cancelled'] ?? 0) ?></span> Cancelled</a>
            <a class="admin-stat-chip admin-stat-chip--lg admin-stat-chip--danger" href="<?= url('admin/interviews.php?status=no_show') ?>"><span class="admin-stat-chip__value"><?= (int) ($interviewStatusCounts['no_show'] ?? 0) ?></span> No Show</a>
          </div>

          <!-- Interview calendar summary — real bookings for the current week -->
          <div class="admin-stats-row">
            <?php for ($dayOffset = 0; $dayOffset < 7; $dayOffset++): ?>
              <?php
                $dayDate  = date('Y-m-d', strtotime($weekStart . ' +' . $dayOffset . ' days'));
                $dayCount = (int) ($interviewWeekCounts[$dayDate] ?? 0);
              ?>
              <a class="admin-stat-chip" href="<?= url('admin/interviews.php?date_from=' . $dayDate . '&date_to=' . $dayDate) ?>" title="<?= e(number_format($dayCount) . ' interview(s) booked for ' . format_date($dayDate, 'd M Y')) ?>">
                <span class="admin-stat-chip__value"><?= $dayCount ?></span>
                <?= $dayDate === $todayDate ? 'Today' : e(format_date($dayDate, 'D d M')) ?>
              </a>
            <?php endfor; ?>
          </div>

          <!-- Upcoming interviews (nearest first, from the interviews table) -->
          <h3 class="section__title" style="font-size:1.05rem;text-align:left;margin:0 0 1rem;"><i class="fas fa-hourglass-half" style="color:var(--accent);"></i> Upcoming Interviews <span style="font-size:0.8rem;font-weight:400;color:var(--text-light);">(<?= (int) count($dashboardUpcomingInterviews) ?> shown)</span></h3>

          <?php if (empty($dashboardUpcomingInterviews)): ?>
            <div class="admin-empty-state">
              <div class="admin-empty-state__icon"><i class="fas fa-calendar-times"></i></div>
              <h3>No Upcoming Interviews</h3>
              <p style="color:var(--text-light);margin-bottom:1rem;">There are currently no upcoming interviews.</p>
              <a href="<?= url('admin/interview_schedule.php') ?>" class="btn btn--primary btn--sm"><i class="fas fa-plus"></i> Schedule Interview</a>
            </div>
          <?php else: ?>
            <div class="admin-interview-grid" id="adminInterviewGridLive">
              <?php foreach ($dashboardUpcomingInterviews as $iv): ?>
                <?php
                  $ivCandidate   = trim(($iv['candidate_first_name'] ?? '') . ' ' . ($iv['candidate_last_name'] ?? ''));
                  $ivInterviewer = trim(($iv['interviewer_first_name'] ?? '') . ' ' . ($iv['interviewer_last_name'] ?? ''));
                  $ivDays        = (int) round((strtotime((string) $iv['interview_date'] . ' 00:00:00') - strtotime($todayDate . ' 00:00:00')) / 86400);
                  if ($ivDays <= 0) {
                      $ivCountdown = 'Today';
                  } elseif ($ivDays === 1) {
                      $ivCountdown = 'Tomorrow';
                  } else {
                      $ivCountdown = 'in ' . $ivDays . ' days';
                  }
                  $ivSearch = strtolower(implode(' ', array_filter([
                      $ivCandidate,
                      $iv['candidate_email'] ?? '',
                      $iv['application_reference'] ?? '',
                      $iv['programme_name'] ?? '',
                      $iv['cohort_name'] ?? '',
                      $iv['opportunity_title'] ?? '',
                      $ivInterviewer,
                      $iv['interviewer_email'] ?? '',
                      Interview::typeLabel($iv['interview_type']),
                      Interview::label($iv['status']),
                  ])));
                ?>
                <div class="interview-card" data-search="<?= e($ivSearch) ?>" data-date="<?= e($iv['interview_date']) ?>" data-id="<?= (int) $iv['id'] ?>">
                  <div class="interview-card__header">
                    <h3 class="interview-card__title"><?= e($ivCandidate !== '' ? $ivCandidate : 'Candidate') ?></h3>
                    <span class="interview-card__type"><?= e(Interview::typeLabel($iv['interview_type'])) ?></span>
                  </div>
                  <div class="interview-card__countdown">
                    <i class="fas fa-clock"></i>
                    <span class="interview-card__countdown-time"><?= e($ivCountdown) ?></span>
                    <span class="tag tag--<?= e(Interview::badgeTone($iv['status'])) ?>" style="margin-left:auto;"><?= e(Interview::label($iv['status'])) ?></span>
                  </div>
                  <div class="interview-card__details">
                    <div class="interview-card__detail"><i class="fas fa-id-badge"></i> <?= e($iv['application_reference'] ?? '—') ?></div>
                    <div class="interview-card__detail"><i class="fas fa-calendar"></i> <?= e(format_date($iv['interview_date'], 'd M Y')) ?> &middot; <?= e(substr((string) $iv['start_time'], 0, 5)) ?>&ndash;<?= e(substr((string) $iv['end_time'], 0, 5)) ?></div>
                    <div class="interview-card__detail"><i class="fas fa-graduation-cap"></i> <?= e($iv['programme_name'] ?? '—') ?></div>
                    <div class="interview-card__detail"><i class="fas fa-layer-group"></i> <?= e($iv['cohort_name'] ?? '—') ?></div>
                    <div class="interview-card__detail"><i class="fas fa-briefcase"></i> <?= e($iv['opportunity_title'] ?? '—') ?></div>
                    <div class="interview-card__detail"><i class="fas fa-user-tie"></i> <?= $ivInterviewer !== '' ? e($ivInterviewer) : 'Not assigned' ?></div>
                  </div>
                  <div class="interview-card__actions">
                    <?php if (in_array($iv['status'], ['scheduled', 'rescheduled'], true)): ?>
                      <a href="<?= url('admin/interview.php?id=' . (int) $iv['id']) ?>" class="btn btn--primary btn--sm"><i class="fas fa-check"></i> Confirm</a>
                    <?php else: ?>
                      <span class="btn btn--primary btn--sm" style="pointer-events:none;opacity:0.5;"><i class="fas fa-check"></i> Confirmed</span>
                    <?php endif; ?>
                    <a href="<?= url('admin/interview_schedule.php?id=' . (int) $iv['id']) ?>" class="btn btn--outline btn--sm"><i class="fas fa-clock"></i> Reschedule</a>
                    <a href="<?= url('admin/interview.php?id=' . (int) $iv['id']) ?>" class="btn btn--ghost btn--sm">Details</a>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
            <div class="admin-empty-state" id="adminInterviewSearchEmptyLive" style="display:none;">
              <div class="admin-empty-state__icon"><i class="fas fa-search"></i></div>
              <h3>No interviews found</h3>
              <p style="color:var(--text-light);">No upcoming interviews match your search.</p>
            </div>
          <?php endif; ?>

          <!-- Today's interviews (current date only) -->
          <h3 class="section__title" style="font-size:1.05rem;text-align:left;margin:2rem 0 1rem;"><i class="fas fa-sun" style="color:var(--accent);"></i> Today's Interviews <span style="font-size:0.8rem;font-weight:400;color:var(--text-light);">(<?= e(format_date($todayDate, 'd M Y')) ?> &middot; <?= (int) $todayInterviewsTotal ?>)</span></h3>

          <div class="app-table-container">
            <?php if (empty($dashboardTodayInterviews)): ?>
              <div class="admin-empty-state" style="border:none;background:transparent;">
                <div class="admin-empty-state__icon"><i class="fas fa-mug-hot"></i></div>
                <h3>No interviews scheduled for today.</h3>
                <p style="color:var(--text-light);">Upcoming interviews for the rest of the week are listed above.</p>
              </div>
            <?php else: ?>
              <table class="app-table">
                <thead>
                  <tr>
                    <th>Candidate</th>
                    <th>Time</th>
                    <th>Programme</th>
                    <th>Opportunity</th>
                    <th>Interviewer</th>
                    <th>Status</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($dashboardTodayInterviews as $iv): ?>
                    <?php
                      $ivCandidate   = trim(($iv['candidate_first_name'] ?? '') . ' ' . ($iv['candidate_last_name'] ?? ''));
                      $ivInterviewer = trim(($iv['interviewer_first_name'] ?? '') . ' ' . ($iv['interviewer_last_name'] ?? ''));
                    ?>
                    <tr>
                      <td>
                        <div class="app-candidate">
                          <div class="app-candidate__name"><?= e($ivCandidate !== '' ? $ivCandidate : '—') ?></div>
                          <div class="app-candidate__email"><?= e($iv['application_reference'] ?? '') ?></div>
                        </div>
                      </td>
                      <td class="app-date"><?= e(substr((string) $iv['start_time'], 0, 5)) ?>&ndash;<?= e(substr((string) $iv['end_time'], 0, 5)) ?></td>
                      <td><?= e($iv['programme_name'] ?? '—') ?><?= !empty($iv['cohort_name']) ? ' <span style="color:var(--text-lighter);font-size:0.75rem;">(' . e($iv['cohort_name']) . ')</span>' : '' ?></td>
                      <td>
                        <div class="app-opportunity">
                          <div class="app-opportunity__title"><?= e($iv['opportunity_title'] ?? '—') ?></div>
                          <div class="app-opportunity__programme"><?= e(Interview::typeLabel($iv['interview_type'])) ?></div>
                        </div>
                      </td>
                      <td>
                        <div class="app-candidate">
                          <div class="app-candidate__name"><?= $ivInterviewer !== '' ? e($ivInterviewer) : 'Not assigned' ?></div>
                          <div class="app-candidate__email"><?= e($iv['interviewer_email'] ?? '') ?></div>
                        </div>
                      </td>
                      <td><span class="tag tag--<?= e(Interview::badgeTone($iv['status'])) ?>"><?= e(Interview::label($iv['status'])) ?></span></td>
                      <td class="app-actions">
                        <a href="<?= url('admin/interview.php?id=' . (int) $iv['id']) ?>" class="btn btn--ghost btn--sm" title="View interview"><i class="fas fa-eye"></i></a>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            <?php endif; ?>
          </div>
          <!-- Recent interview activity (most recently updated records) -->
          <h3 class="section__title" style="font-size:1.05rem;text-align:left;margin:2rem 0 1rem;"><i class="fas fa-history" style="color:var(--primary);"></i> Recent Interviews <span style="font-size:0.8rem;font-weight:400;color:var(--text-light);">(<?= (int) count($dashboardRecentInterviews) ?> latest)</span></h3>

          <div class="app-table-container">
            <?php if (empty($dashboardRecentInterviews)): ?>
              <div class="admin-empty-state" style="border:none;background:transparent;">
                <div class="admin-empty-state__icon"><i class="fas fa-clipboard-list"></i></div>
                <h3>No Recent Interviews</h3>
                <p style="color:var(--text-light);">No interview activity has been recorded yet.</p>
              </div>
            <?php else: ?>
              <table class="app-table">
                <thead>
                  <tr>
                    <th>Candidate</th>
                    <th>Programme</th>
                    <th>Opportunity</th>
                    <th>Date</th>
                    <th>Time</th>
                    <th>Status</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($dashboardRecentInterviews as $iv): ?>
                    <?php
                      $ivCandidate   = trim(($iv['candidate_first_name'] ?? '') . ' ' . ($iv['candidate_last_name'] ?? ''));
                      $ivInterviewer = trim(($iv['interviewer_first_name'] ?? '') . ' ' . ($iv['interviewer_last_name'] ?? ''));
                    ?>
                    <tr>
                      <td>
                        <div class="app-candidate">
                          <div class="app-candidate__name"><?= e($ivCandidate !== '' ? $ivCandidate : '—') ?></div>
                          <div class="app-candidate__email"><?= e($iv['application_reference'] ?? '') ?></div>
                        </div>
                      </td>
                      <td><?= e($iv['programme_name'] ?? '—') ?><?= !empty($iv['cohort_name']) ? ' <span style="color:var(--text-lighter);font-size:0.75rem;">(' . e($iv['cohort_name']) . ')</span>' : '' ?></td>
                      <td>
                        <div class="app-opportunity">
                          <div class="app-opportunity__title"><?= e($iv['opportunity_title'] ?? '—') ?></div>
                          <div class="app-opportunity__programme"><?= $ivInterviewer !== '' ? e($ivInterviewer) : 'Interviewer not assigned' ?></div>
                        </div>
                      </td>
                      <td class="app-date"><?= e(format_date($iv['interview_date'], 'd M Y')) ?></td>
                      <td class="app-date"><?= e(substr((string) $iv['start_time'], 0, 5)) ?>&ndash;<?= e(substr((string) $iv['end_time'], 0, 5)) ?></td>
                      <td><span class="tag tag--<?= e(Interview::badgeTone($iv['status'])) ?>"><?= e(Interview::label($iv['status'])) ?></span></td>
                      <td class="app-actions">
                        <a href="<?= url('admin/interview.php?id=' . (int) $iv['id']) ?>" class="btn btn--ghost btn--sm" title="View interview"><i class="fas fa-eye"></i></a>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            <?php endif; ?>
          </div>

          <div style="margin-top:1.25rem;text-align:right;">
            <a href="<?= url('admin/interviews.php') ?>" class="btn btn--primary btn--sm"><i class="fas fa-calendar-check"></i> Manage Interviews</a>
          </div>
                </section>

        <!-- =============================================
             SECTION 8B: SELECTION & OFFERS OVERVIEW
             Real-time data from selection_decisions, offers
             and the applications pipeline (Stage 11)
             ============================================= -->
        <section class="dash-section admin-section sel-module" id="admin-selection" data-section="selection">
          <div class="section__header" style="text-align:left;margin-bottom:1.5rem;">
            <span class="section__badge">Selection &amp; Offers</span>
            <h2 class="section__title" style="font-size:1.5rem;">Selection <span class="text-gradient">and Offers</span></h2>
            <p class="section__text" style="font-size:0.9rem;">Candidates progressing through the selection process after interviews, with offer workflow tracking.</p>
          </div>

          <!-- ===== Selection & Offer Stats Grid ===== -->
          <div class="sel-stats-grid">
            <div class="sel-stat-card sel-stat-card--selected">
              <div class="sel-stat-card__icon"><i class="fas fa-user-check"></i></div>
              <div class="sel-stat-card__content">
                <span class="sel-stat-card__value" data-count="<?= (int)$selectedCandidates ?>"><?= (int)$selectedCandidates ?></span>
                <span class="sel-stat-card__label">Selected</span>
              </div>
            </div>

            <div class="sel-stat-card sel-stat-card--pending">
              <div class="sel-stat-card__icon"><i class="fas fa-hourglass-half"></i></div>
              <div class="sel-stat-card__content">
                <span class="sel-stat-card__value" data-count="<?= (int)$pendingOffers ?>"><?= (int)$pendingOffers ?></span>
                <span class="sel-stat-card__label">Offers Pending</span>
              </div>
            </div>

            <div class="sel-stat-card sel-stat-card--sent">
              <div class="sel-stat-card__icon"><i class="fas fa-paper-plane"></i></div>
              <div class="sel-stat-card__content">
                <span class="sel-stat-card__value" data-count="<?= (int)$offersIssued ?>"><?= (int)$offersIssued ?></span>
                <span class="sel-stat-card__label">Offers Sent</span>
              </div>
            </div>

            <div class="sel-stat-card sel-stat-card--accepted">
              <div class="sel-stat-card__icon"><i class="fas fa-handshake"></i></div>
              <div class="sel-stat-card__content">
                <span class="sel-stat-card__value" data-count="<?= (int)$offersAccepted ?>"><?= (int)$offersAccepted ?></span>
                <span class="sel-stat-card__label">Offers Accepted</span>
              </div>
            </div>

            <div class="sel-stat-card sel-stat-card--declined">
              <div class="sel-stat-card__icon"><i class="fas fa-user-times"></i></div>
              <div class="sel-stat-card__content">
                <span class="sel-stat-card__value" data-count="<?= (int)$offersDeclined ?>"><?= (int)$offersDeclined ?></span>
                <span class="sel-stat-card__label">Offers Declined</span>
              </div>
            </div>

            <div class="sel-stat-card sel-stat-card--waitlisted">
              <div class="sel-stat-card__icon"><i class="fas fa-user-clock"></i></div>
              <div class="sel-stat-card__content">
                <span class="sel-stat-card__value" data-count="<?= (int)$waitlistedCandidates ?>"><?= (int)$waitlistedCandidates ?></span>
                <span class="sel-stat-card__label">Waitlisted</span>
              </div>
            </div>
          </div>

                    <!-- ===== Section Actions ===== -->
          <div style="margin: 1.5rem 0; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem;">
            <a href="<?= url('admin/selection.php') ?>" class="btn btn--primary btn--md"><i class="fas fa-user-check"></i> Manage Selection &amp; Offers</a>
            <div class="admin-search-bar" style="max-width:280px;">
              <i class="fas fa-search"></i>
              <input type="text" class="admin-search-input" id="selectionActivitySearch" placeholder="Search candidates…">
            </div>
          </div>

          <!-- ===== Recent Selection & Offer Activity ===== -->
          <h3 class="section__title" style="font-size:1.05rem;text-align:left;margin:1.5rem 0 1rem;">
            <i class="fas fa-history" style="color:var(--primary);"></i>
            Recent Selection &amp; Offer Activity
            <span style="font-size:0.8rem;font-weight:400;color:var(--text-light);">(<?= (int) count($recentSelections) ?> latest)</span>
          </h3>

                    <?php if (empty($recentSelections)): ?>
            <div class="admin-empty-state">
              <div class="admin-empty-state__icon"><i class="fas fa-user-check"></i></div>
              <h3>No Selection Activity Yet</h3>
              <p style="color:var(--text-light);">No candidates have entered the selection pipeline. Once interviews are completed and selection decisions are recorded, they will appear here.</p>
              <a href="<?= url('admin/interviews.php') ?>" class="btn btn--primary btn--sm"><i class="fas fa-calendar-check"></i> Go to Interviews</a>
            </div>
          <?php else: ?>
            <div class="app-table-container">
              <table class="app-table">
                <thead>
                  <tr>
                    <th>Candidate</th>
                    <th>Programme / Opportunity</th>
                    <th>Selection Status</th>
                    <th>Interview</th>
                    <th>Date</th>
                    <th class="app-actions">Action</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($recentSelections as $rec): ?>
                    <?php
                      $recStatus        = $rec['status'] ?? 'draft';
                      $recBadgeTone     = Application::badgeTone($recStatus);
                      $recStatusLabel   = Application::label($recStatus);
                      $recDecision      = $rec['decision'] ?? null;
                      $recInterviewStatus = $rec['interview_status'] ?? null;
                      $recInterviewLabel  = $recInterviewStatus ? Interview::label($recInterviewStatus) : 'Not interviewed';
                      $recInterviewTone   = $recInterviewStatus ? Interview::badgeTone($recInterviewStatus) : 'muted';
                      $activityDate = $rec['decision_at'] ?? $rec['offer_issued_at'] ?? $rec['updated_at'] ?? $rec['created_at'] ?? null;
                      $actionHref = $rec['offer_id']
                        ? url('admin/offer.php?id=' . (int) $rec['offer_id'])
                        : url('admin/selection_decision.php?id=' . (int) $rec['id']);
                    ?>
                    <tr>
                      <td>
                        <div class="app-candidate">
                          <div class="app-candidate__name"><?= e($rec['candidate_name'] ?? '—') ?></div>
                          <div class="app-candidate__email"><?= e($rec['candidate_email'] ?? '') ?></div>
                        </div>
                      </td>
                      <td>
                        <div class="app-opportunity">
                          <div class="app-opportunity__title"><?= e($rec['opportunity_title'] ?? '—') ?></div>
                          <div class="app-opportunity__programme"><?= e($rec['programme_name'] ?? '') ?></div>
                        </div>
                      </td>
                      <td>
                        <div style="display:flex;align-items:center;gap:0.4rem;flex-wrap:wrap;">
                          <?php if ($recDecision): ?>
                            <span class="sel-decision-badge sel-decision-badge--<?= $recDecision === 'selected' ? 'success' : ($recDecision === 'waitlisted' ? 'amber' : 'danger') ?>">
                              <?= e(Selection::decisionLabel($recDecision)) ?>
                            </span>
                          <?php endif; ?>
                          <span class="app-status-badge app-status-badge--<?= e($recBadgeTone) ?>"><?= e($recStatusLabel) ?></span>
                        </div>
                      </td>
                      <td>
                        <span class="tag tag--<?= e($recInterviewTone) ?>"><?= e($recInterviewLabel) ?></span>
                      </td>
                      <td class="app-date">
                        <?= $activityDate ? e(format_date($activityDate, 'd M Y')) : '<span class="app-status-badge app-status-badge--muted">—</span>' ?>
                      </td>
                      <td class="app-actions">
                        <a href="<?= $actionHref ?>" class="btn btn--primary btn--sm" title="View / Manage">
                          <i class="fas fa-eye"></i> View
                        </a>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>

        </section>

        <!-- =============================================
             SECTION 9: TALENT INTELLIGENCE HUB
             ============================================= -->
        <section class="dash-section admin-section" id="admin-talent-hub" data-section="talent-hub">
          <div class="section__header" style="text-align:left;margin-bottom:1.5rem;">
            <span class="section__badge">Talent Intelligence</span>
            <h2 class="section__title" style="font-size:1.5rem;">Talent Intelligence <span class="text-gradient">Hub</span></h2>
            <p class="section__text" style="font-size:0.9rem;">Discover, analyse, and engage with platform talent.</p>
          </div>

<?php
// Talent Hub Stats (dynamic from database)
$talentTotalPool = $totalCandidates;
$talentActiveProfiles = $talentActiveCandidates;
$talentAvailableNow = 0;
if (!empty($talentAvailability)) {
    foreach ($talentAvailability as $av) {
        if (stripos($av['availability_label'] ?? '', 'immediate') !== false || stripos($av['availability_label'] ?? '', 'available') !== false) {
            $talentAvailableNow += (int) $av['candidate_count'];
        }
    }
}
try {
$talentSkillsCategoriesRow = Database::fetchOne(
    "SELECT COUNT(DISTINCT category) AS cnt FROM skills"
);
$talentSkillsCategories = (int) ($talentSkillsCategoriesRow['cnt'] ?? 0);
} catch (Exception $ex) { error_log('[TALENT-HUB] Skills categories: ' . $ex->getMessage()); $talentSkillsCategories = 0; }
?>
          <!-- Talent Hub Stats -->
          <div class="admin-stats-row">
            <div class="admin-stat-chip admin-stat-chip--lg"><span class="admin-stat-chip__value"><?= number_format($talentTotalPool) ?></span> Total Talent Pool</div>
            <div class="admin-stat-chip admin-stat-chip--lg"><span class="admin-stat-chip__value"><?= number_format($talentActiveProfiles) ?></span> Active Profiles</div>
            <div class="admin-stat-chip admin-stat-chip--lg"><span class="admin-stat-chip__value"><?= number_format($talentAvailableNow) ?></span> Available Now</div>
            <div class="admin-stat-chip admin-stat-chip--lg"><span class="admin-stat-chip__value"><?= number_format($talentSkillsCategories) ?></span> Skills Categories</div>
            <div class="admin-stat-chip admin-stat-chip--lg"><span class="admin-stat-chip__value"><?= $avgProfileCompleteness ?>%</span> Avg Profile Score</div>
          </div>

          <!-- Advanced Filters -->
          <div class="admin-talent-filters">
            <div class="admin-talent-filters__row">
              <div class="admin-filter-group">
                <label class="admin-filter-label">Qualifications</label>
                <select class="admin-filter-select" id="talentQualificationFilter" multiple size="4">
                  <option value="">All Qualifications</option>
                  <?php if (!empty($talentQualificationLevels)): ?>
                    <?php foreach ($talentQualificationLevels as $ql): ?>
                      <option value="<?= e(strtolower(str_replace(' ', '-', $ql['qualification_level']))) ?>"><?= e($ql['qualification_level']) ?> (<?= (int)$ql['qualification_count'] ?>)</option>
                    <?php endforeach; ?>
                  <?php else: ?>
                    <option value="" disabled>No qualifications found</option>
                  <?php endif; ?>
                </select>
              </div>
              <div class="admin-filter-group">
                <label class="admin-filter-label">Qualification Name</label>
                <select class="admin-filter-select" id="talentQualNameFilter">
                  <option value="">All Qualification Names</option>
                  <?php if (!empty($qualificationNamesOptions)): ?>
                    <?php foreach ($qualificationNamesOptions as $qname): ?>
                      <option value="<?= e(strtolower(str_replace(' ', '-', $qname))) ?>"><?= e($qname) ?></option>
                    <?php endforeach; ?>
                  <?php else: ?>
                    <option value="" disabled>No qualification names found</option>
                  <?php endif; ?>
                </select>
              </div>
              <div class="admin-filter-group">
                <label class="admin-filter-label">Skills (multi-select)</label>
                <select class="admin-filter-select" id="talentSkillsFilter" multiple size="4">
                  <option value="">All Skills</option>
                  <?php if (!empty($talentSkillsDistribution)): ?>
                    <?php foreach ($talentSkillsDistribution as $sk): ?>
                      <option value="<?= e(strtolower(str_replace(' ', '-', $sk['name']))) ?>"><?= e($sk['name']) ?> (<?= (int)$sk['candidate_count'] ?>)</option>
                    <?php endforeach; ?>
                  <?php else: ?>
                    <option value="" disabled>No skills found</option>
                  <?php endif; ?>
                </select>
                <small style="font-size:0.65rem;color:var(--text-lighter);">Hold Ctrl/Cmd to select multiple</small>
              </div>
              <div class="admin-filter-group">
                <label class="admin-filter-label">Career Interests</label>
                <select class="admin-filter-select" id="talentCareerFilter">
                  <option value="">All Interests</option>
                  <?php if (!empty($careerInterestsOptions)): ?>
                    <?php foreach ($careerInterestsOptions as $interest): ?>
                      <option value="<?= e(strtolower(str_replace(' ', '-', $interest))) ?>"><?= e($interest) ?></option>
                    <?php endforeach; ?>
                  <?php else: ?>
                    <option value="" disabled>No career interests found</option>
                  <?php endif; ?>
                </select>
              </div>
              <div class="admin-filter-group">
                <label class="admin-filter-label">Location</label>
                <select class="admin-filter-select" id="talentLocationFilter">
                  <option value="">All Locations</option>
                  <?php if (!empty($talentGeoDistribution)): ?>
                    <?php foreach ($talentGeoDistribution as $geo): ?>
                      <option value="<?= e(strtolower(str_replace(' ', '-', $geo['city']))) ?>"><?= e($geo['city']) ?> (<?= (int)$geo['candidate_count'] ?>)</option>
                    <?php endforeach; ?>
                  <?php else: ?>
                    <option value="" disabled>No locations found</option>
                  <?php endif; ?>
                </select>
              </div>
              <div class="admin-filter-group">
                <label class="admin-filter-label">Availability</label>
                <select class="admin-filter-select" id="talentAvailabilityFilter">
                  <option value="">All</option>
                  <?php if (!empty($talentAvailability)): ?>
                    <?php foreach ($talentAvailability as $av): ?>
                      <option value="<?= e(strtolower(str_replace(' ', '-', $av['availability_label'] ?? 'unknown'))) ?>"><?= e($av['availability_label'] ?? 'Unknown') ?> (<?= (int)$av['candidate_count'] ?>)</option>
                    <?php endforeach; ?>
                  <?php else: ?>
                    <option value="" disabled>No availability data</option>
                  <?php endif; ?>
                </select>
              </div>
              <div class="admin-filter-group">
                <label class="admin-filter-label">Experience</label>
                <select class="admin-filter-select" id="talentExperienceFilter">
                  <option value="">All Levels</option>
                  <?php if (!empty($talentExperienceLevels)): ?>
                    <?php foreach ($talentExperienceLevels as $el): ?>
                      <?php
                      $_elLabel = $el['experience_level'];
                      $_elParen = stripos($_elLabel, ' (');
                      if ($_elParen !== false) $_elLabel = substr($_elLabel, 0, $_elParen);
                      $_elSlug = e(strtolower(str_replace(' ', '-', $_elLabel)));
                      ?>
                      <option value="<?= $_elSlug ?>"><?= e($el['experience_level']) ?> (<?= (int)$el['candidate_count'] ?>)</option>
                    <?php endforeach; ?>
                  <?php else: ?>
                    <option value="" disabled>No experience data</option>
                  <?php endif; ?>
                </select>
              </div>
            </div>
            <div class="admin-talent-filters__actions">
              <button type="button" class="btn btn--primary btn--sm" id="talentSearchBtn"><i class="fas fa-search"></i> Search Talent</button>
              <button type="button" class="btn btn--outline btn--sm" id="talentSaveSearchBtn"><i class="fas fa-save"></i> Save Search</button>
              <button type="button" class="btn btn--ghost btn--sm" id="talentExportBtn"><i class="fas fa-file-export"></i> Export Results</button>
              <span class="admin-talent-filters__count" id="talentResultCount">Showing <strong><?= number_format($talentTotalPool) ?></strong> candidates</span>
            </div>
          </div>

          <!-- Talent Search Results -->
          <div class="admin-talent-results" id="talentResultsContainer">
            <?php if (empty($talentRecentActivity)): ?>
              <div class="admin-empty-state" style="grid-column:1/-1;">
                <div class="admin-empty-state__icon"><i class="fas fa-users"></i></div>
                <h3>No candidates found</h3>
                <p>Candidates will appear here once they register and create profiles.</p>
              </div>
            <?php else: ?>
              <?php foreach ($talentRecentActivity as $candidate): ?>
                <?php
                $cId = (int) ($candidate['id'] ?? 0);
                $cName = e(($candidate['first_name'] ?? '') . ' ' . ($candidate['last_name'] ?? ''));
                $cEmail = e($candidate['email'] ?? '');
                $cTitle = e($candidate['professional_title'] ?? 'Candidate');
                $cCompletion = (int) ($candidate['completion_percent'] ?? 0);
                $cRegistered = date('M j, Y', strtotime($candidate['created_at']));
                $cInitials = strtoupper(substr($candidate['first_name'] ?? '', 0, 1) . substr($candidate['last_name'] ?? '', 0, 1));
                $cCity = e(strtolower(str_replace(' ', '-', $candidate['city'] ?? '')));
                $cAvailability = e(strtolower(str_replace(' ', '-', $candidate['availability_label'] ?? '')));
                $cSkills = isset($candidateSkillsMap[$cId]) ? implode(',', $candidateSkillsMap[$cId]) : '';
                $cQualifications = isset($candidateQualificationsMap[$cId]) ? implode(',', $candidateQualificationsMap[$cId]) : '';
                $cQualNames = isset($candidateQualNamesMap[$cId]) ? implode(',', $candidateQualNamesMap[$cId]) : '';
                $cCareerInterests = isset($candidateCareerMap[$cId]) ? implode(',', $candidateCareerMap[$cId]) : '';
                ?>
                <div class="admin-programme-card" style="flex-direction:row;align-items:center;gap:1rem;" data-skills="<?= $cSkills ?>" data-city="<?= $cCity ?>" data-availability="<?= $cAvailability ?>" data-qualifications="<?= $cQualifications ?>" data-qual-names="<?= $cQualNames ?>" data-career="<?= $cCareerInterests ?>" data-title="<?= e(strtolower($cTitle)) ?>" data-name="<?= e(strtolower($cName)) ?>">
                  <div style="width:48px;height:48px;border-radius:50%;background:var(--primary-bg);color:var(--primary);display:flex;align-items:center;justify-content:center;font-weight:700;font-size:1rem;"><?= $cInitials ?></div>
                  <div style="flex:1;min-width:0;">
                    <div style="font-weight:700;color:var(--dark);"><?= $cName ?: 'Unnamed Candidate' ?></div>
                    <div style="font-size:0.8rem;color:var(--text-light);"><?= $cTitle ?></div>
                    <div style="font-size:0.75rem;color:var(--text-lighter);"><?= $cEmail ?></div>
                  </div>
                  <div style="text-align:right;">
                    <div style="font-size:0.8rem;font-weight:600;color:var(--success);"><?= $cCompletion ?>% complete</div>
                    <div style="font-size:0.7rem;color:var(--text-lighter);"><?= $cRegistered ?></div>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>
          </div>

          <!-- Talent Analytics Dashboard -->
          <div style="margin-top:2rem;">
            <div class="section__header" style="text-align:left;margin-bottom:1.25rem;">
              <h3 style="font-size:1.1rem;font-weight:700;">Talent Analytics</h3>
              <p style="font-size:0.8rem;color:var(--text-light);">Visual insights into candidate skills, qualifications, experience, and distribution.</p>
            </div>

            <div class="admin-analytics-grid">
              <!-- Skills Distribution -->
              <div class="admin-analytics-card">
                <div class="admin-analytics-card__header">
                  <h3>Skills Distribution</h3>
                  <span class="admin-analytics-card__badge">Top Skills</span>
                </div>
                <?php if (empty($talentSkillsDistribution)): ?>
                  <div style="text-align:center;padding:1rem;color:var(--text-light);font-size:0.8rem;">No skills data available</div>
                <?php else: ?>
                  <div style="display:flex;flex-direction:column;gap:0.5rem;">
                    <?php
                    $maxSkillCount = max(array_column($talentSkillsDistribution, 'candidate_count'));
                    $topSkills = array_slice($talentSkillsDistribution, 0, 8);
                    foreach ($topSkills as $skill):
                      $skillName = e($skill['name']);
                      $skillCount = (int) $skill['candidate_count'];
                      $skillPct = $maxSkillCount > 0 ? round(($skillCount / $maxSkillCount) * 100) : 0;
                      $skillCategory = e($skill['category'] ?? 'technical');
                    ?>
                      <div>
                        <div style="display:flex;justify-content:space-between;font-size:0.75rem;margin-bottom:0.2rem;">
                          <span style="font-weight:500;"><?= $skillName ?></span>
                          <span style="color:var(--text-lighter);"><?= $skillCount ?> <span style="font-size:0.65rem;">(<?= $skillCategory ?>)</span></span>
                        </div>
                        <div style="height:6px;background:var(--border-light);border-radius:3px;overflow:hidden;">
                          <div style="height:100%;width:<?= $skillPct ?>%;background:linear-gradient(90deg,var(--primary),var(--cyan));border-radius:3px;"></div>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </div>

              <!-- Qualification Trends -->
              <div class="admin-analytics-card">
                <div class="admin-analytics-card__header">
                  <h3>Qualification Trends</h3>
                  <span class="admin-analytics-card__badge">Levels</span>
                </div>
                <?php if (empty($talentQualificationLevels)): ?>
                  <div style="text-align:center;padding:1rem;color:var(--text-light);font-size:0.8rem;">No qualification data available</div>
                <?php else: ?>
                  <div style="display:flex;flex-direction:column;gap:0.5rem;">
                    <?php
                    $maxQualCount = max(array_column($talentQualificationLevels, 'qualification_count'));
                    foreach ($talentQualificationLevels as $qual):
                      $qualName = e($qual['qualification_level']);
                      $qualCount = (int) $qual['qualification_count'];
                      $qualPct = $maxQualCount > 0 ? round(($qualCount / $maxQualCount) * 100) : 0;
                    ?>
                      <div>
                        <div style="display:flex;justify-content:space-between;font-size:0.75rem;margin-bottom:0.2rem;">
                          <span style="font-weight:500;"><?= $qualName ?></span>
                          <span style="color:var(--text-lighter);"><?= $qualCount ?></span>
                        </div>
                        <div style="height:6px;background:var(--border-light);border-radius:3px;overflow:hidden;">
                          <div style="height:100%;width:<?= $qualPct ?>%;background:linear-gradient(90deg,var(--success),#34d399);border-radius:3px;"></div>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </div>
            </div>

            <div class="admin-analytics-grid" style="margin-top:1rem;">
              <!-- Experience Levels -->
              <div class="admin-analytics-card">
                <div class="admin-analytics-card__header">
                  <h3>Experience Levels</h3>
                  <span class="admin-analytics-card__badge">Distribution</span>
                </div>
                <?php if (empty($talentExperienceLevels)): ?>
                  <div style="text-align:center;padding:1rem;color:var(--text-light);font-size:0.8rem;">No experience data available</div>
                <?php else: ?>
                  <div style="display:flex;flex-direction:column;gap:0.5rem;">
                    <?php
                    $maxExpCount = max(array_column($talentExperienceLevels, 'candidate_count'));
                    foreach ($talentExperienceLevels as $exp):
                      $expName = e($exp['experience_level']);
                      $expCount = (int) $exp['candidate_count'];
                      $expPct = $maxExpCount > 0 ? round(($expCount / $maxExpCount) * 100) : 0;
                    ?>
                      <div>
                        <div style="display:flex;justify-content:space-between;font-size:0.75rem;margin-bottom:0.2rem;">
                          <span style="font-weight:500;"><?= $expName ?></span>
                          <span style="color:var(--text-lighter);"><?= $expCount ?></span>
                        </div>
                        <div style="height:6px;background:var(--border-light);border-radius:3px;overflow:hidden;">
                          <div style="height:100%;width:<?= $expPct ?>%;background:linear-gradient(90deg,var(--accent),#fbbf24);border-radius:3px;"></div>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </div>

              <!-- Geographic Distribution -->
              <div class="admin-analytics-card">
                <div class="admin-analytics-card__header">
                  <h3>Geographic Distribution</h3>
                  <span class="admin-analytics-card__badge">By City</span>
                </div>
                <?php if (empty($talentGeoDistribution)): ?>
                  <div style="text-align:center;padding:1rem;color:var(--text-light);font-size:0.8rem;">No location data available</div>
                <?php else: ?>
                  <div style="display:flex;flex-direction:column;gap:0.5rem;">
                    <?php
                    $maxGeoCount = max(array_column($talentGeoDistribution, 'candidate_count'));
                    foreach ($talentGeoDistribution as $geo):
                      $geoName = e($geo['city']);
                      $geoCount = (int) $geo['candidate_count'];
                      $geoPct = $maxGeoCount > 0 ? round(($geoCount / $maxGeoCount) * 100) : 0;
                    ?>
                      <div>
                        <div style="display:flex;justify-content:space-between;font-size:0.75rem;margin-bottom:0.2rem;">
                          <span style="font-weight:500;"><?= $geoName ?></span>
                          <span style="color:var(--text-lighter);"><?= $geoCount ?></span>
                        </div>
                        <div style="height:6px;background:var(--border-light);border-radius:3px;overflow:hidden;">
                          <div style="height:100%;width:<?= $geoPct ?>%;background:linear-gradient(90deg,var(--purple),#a78bfa);border-radius:3px;"></div>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </div>
            </div>

            <!-- Programme Participation -->
            <div class="admin-analytics-grid" style="margin-top:1rem;">
              <div class="admin-analytics-card admin-analytics-card--full">
                <div class="admin-analytics-card__header">
                  <h3>Programme Participation</h3>
                  <span class="admin-analytics-card__badge">Cohort Enrollment</span>
                </div>
                <?php if (empty($talentProgrammeParticipation)): ?>
                  <div style="text-align:center;padding:1rem;color:var(--text-light);font-size:0.8rem;">No programme data available</div>
                <?php else: ?>
                  <div style="overflow-x:auto;">
                    <table style="width:100%;border-collapse:collapse;font-size:0.8rem;">
                      <thead>
                        <tr style="border-bottom:1px solid var(--border);">
                          <th style="text-align:left;padding:0.5rem;color:var(--text-lighter);font-weight:600;">Programme</th>
                          <th style="text-align:left;padding:0.5rem;color:var(--text-lighter);font-weight:600;">Type</th>
                          <th style="text-align:center;padding:0.5rem;color:var(--text-lighter);font-weight:600;">Status</th>
                          <th style="text-align:center;padding:0.5rem;color:var(--text-lighter);font-weight:600;">Cohorts</th>
                          <th style="text-align:center;padding:0.5rem;color:var(--text-lighter);font-weight:600;">Capacity</th>
                          <th style="text-align:center;padding:0.5rem;color:var(--text-lighter);font-weight:600;">Participants</th>
                          <th style="text-align:center;padding:0.5rem;color:var(--text-lighter);font-weight:600;">Applications</th>
                        </tr>
                      </thead>
                      <tbody>
                        <?php foreach ($talentProgrammeParticipation as $prog): ?>
                          <?php
                          $progName = e($prog['name']);
                          $progType = e(ucwords(str_replace('_', ' ', $prog['type'])));
                          $progStatus = e($prog['status']);
                          $progCohorts = (int) $prog['total_cohorts'];
                          $progCapacity = (int) $prog['total_capacity'];
                          $progParticipants = (int) $prog['total_participants'];
                          $progApplications = (int) $prog['total_applications'];
                          $statusColor = 'var(--text-lighter)';
                          if ($progStatus === 'active') $statusColor = 'var(--success)';
                          elseif ($progStatus === 'draft') $statusColor = 'var(--text-lighter)';
                          elseif ($progStatus === 'completed') $statusColor = 'var(--primary)';
                          elseif ($progStatus === 'archived') $statusColor = '#ef4444';
                          ?>
                          <tr style="border-bottom:1px solid var(--border-light);">
                            <td style="padding:0.5rem;font-weight:600;"><?= $progName ?></td>
                            <td style="padding:0.5rem;color:var(--text-light);"><?= $progType ?></td>
                            <td style="padding:0.5rem;text-align:center;"><span style="color:<?= $statusColor ?>;font-weight:600;text-transform:capitalize;"><?= $progStatus ?></span></td>
                            <td style="padding:0.5rem;text-align:center;"><?= $progCohorts ?></td>
                            <td style="padding:0.5rem;text-align:center;"><?= number_format($progCapacity) ?></td>
                            <td style="padding:0.5rem;text-align:center;font-weight:600;color:var(--primary);"><?= number_format($progParticipants) ?></td>
                            <td style="padding:0.5rem;text-align:center;"><?= number_format($progApplications) ?></td>
                          </tr>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                  </div>
                <?php endif; ?>
              </div>
            </div>

            <!-- Talent Insights Row -->
            <div class="admin-analytics-grid" style="margin-top:1rem;">
              <!-- Employment Status -->
              <div class="admin-analytics-card">
                <div class="admin-analytics-card__header">
                  <h3>Employment Status</h3>
                  <span class="admin-analytics-card__badge">Candidates</span>
                </div>
                <?php if (empty($talentEmploymentStatus)): ?>
                  <div style="text-align:center;padding:1rem;color:var(--text-light);font-size:0.8rem;">No employment data available</div>
                <?php else: ?>
                  <div style="display:flex;flex-direction:column;gap:0.5rem;">
                    <?php
                    $maxEmpCount = max(array_column($talentEmploymentStatus, 'candidate_count'));
                    foreach ($talentEmploymentStatus as $emp):
                      $empName = e($emp['employment_status']);
                      $empCount = (int) $emp['candidate_count'];
                      $empPct = $maxEmpCount > 0 ? round(($empCount / $maxEmpCount) * 100) : 0;
                    ?>
                      <div>
                        <div style="display:flex;justify-content:space-between;font-size:0.75rem;margin-bottom:0.2rem;">
                          <span style="font-weight:500;"><?= $empName ?></span>
                          <span style="color:var(--text-lighter);"><?= $empCount ?></span>
                        </div>
                        <div style="height:6px;background:var(--border-light);border-radius:3px;overflow:hidden;">
                          <div style="height:100%;width:<?= $empPct ?>%;background:linear-gradient(90deg,var(--indigo),#818cf8);border-radius:3px;"></div>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </div>

              <!-- Key Metrics Summary -->
              <div class="admin-analytics-card">
                <div class="admin-analytics-card__header">
                  <h3>Key Metrics</h3>
                  <span class="admin-analytics-card__badge">Trends</span>
                </div>
                <div style="display:flex;flex-direction:column;gap:0.75rem;">
                  <div style="display:flex;justify-content:space-between;align-items:center;padding:0.5rem;background:var(--bg);border-radius:var(--radius-sm);">
                    <span style="font-size:0.8rem;font-weight:500;">New Candidates (30d)</span>
                    <div style="display:flex;align-items:center;gap:0.5rem;">
                      <span style="font-weight:700;color:var(--dark);"><?= number_format($newCandidatesMonth) ?></span>
                      <span style="font-size:0.7rem;color:<?= $talentNewCandidateTrend >= 0 ? 'var(--success)' : '#ef4444' ?>;">
                        <i class="fas fa-arrow-<?= $talentNewCandidateTrend >= 0 ? 'up' : 'down' ?>"></i>
                        <?= abs($talentNewCandidateTrend) ?>%
                      </span>
                    </div>
                  </div>
                  <div style="display:flex;justify-content:space-between;align-items:center;padding:0.5rem;background:var(--bg);border-radius:var(--radius-sm);">
                    <span style="font-size:0.8rem;font-weight:500;">Avg Profile Completion</span>
                    <div style="display:flex;align-items:center;gap:0.5rem;">
                      <span style="font-weight:700;color:var(--dark);"><?= $avgProfileCompleteness ?>%</span>
                      <span style="font-size:0.7rem;color:<?= $talentCompletionTrend >= 0 ? 'var(--success)' : '#ef4444' ?>;">
                        <i class="fas fa-arrow-<?= $talentCompletionTrend >= 0 ? 'up' : 'down' ?>"></i>
                        <?= abs($talentCompletionTrend) ?>%
                      </span>
                    </div>
                  </div>
                  <div style="display:flex;justify-content:space-between;align-items:center;padding:0.5rem;background:var(--bg);border-radius:var(--radius-sm);">
                    <span style="font-size:0.8rem;font-weight:500;">Complete Profiles (80%+)</span>
                    <span style="font-weight:700;color:var(--success);"><?= number_format($completeProfiles) ?></span>
                  </div>
                  <div style="display:flex;justify-content:space-between;align-items:center;padding:0.5rem;background:var(--bg);border-radius:var(--radius-sm);">
                    <span style="font-size:0.8rem;font-weight:500;">Total Profiles</span>
                    <span style="font-weight:700;color:var(--primary);"><?= number_format($totalCandidateProfiles) ?></span>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </section>

        <!-- =============================================
             SECTION 10: TALENT MATCHING SYSTEM
             ============================================= -->
        <section class="dash-section admin-section" id="admin-talent-matching" data-section="talent-matching">
          <div class="section__header" style="text-align:left;margin-bottom:1.5rem;">
            <span class="section__badge">Intelligent Matching</span>
            <h2 class="section__title" style="font-size:1.5rem;">Talent <span class="text-gradient">Matching System</span></h2>
            <p class="section__text" style="font-size:0.9rem;">AI-powered matching to find the best candidates for opportunities.</p>
          </div>

          <div class="admin-matching-dashboard">
            <!-- Match Overview -->
            <div class="admin-matching-overview">
              <div class="admin-matching-stat">
                <span class="admin-matching-stat__value">92%</span>
                <span class="admin-matching-stat__label">Average Match Accuracy</span>
              </div>
              <div class="admin-matching-stat">
                <span class="admin-matching-stat__value">156</span>
                <span class="admin-matching-stat__label">Pending Matches</span>
              </div>
              <div class="admin-matching-stat">
                <span class="admin-matching-stat__value">48</span>
                <span class="admin-matching-stat__label">Recommended Placements</span>
              </div>
              <div class="admin-matching-stat">
                <span class="admin-matching-stat__value">89%</span>
                <span class="admin-matching-stat__label">Candidate Readiness</span>
              </div>
            </div>

            <!-- Matching Cards -->
            <div class="admin-matching-grid" id="adminMatchingGrid">
              <!-- Populated by JS -->
            </div>
          </div>
        </section>

        <!-- =============================================
             SECTION 11: TALENT POOLS
             ============================================= -->
        <section class="dash-section admin-section" id="admin-talent-pool" data-section="talent-pool">
          <div class="section__header" style="text-align:left;margin-bottom:1.5rem;">
            <span class="section__badge">Talent Pools</span>
            <h2 class="section__title" style="font-size:1.5rem;">Talent <span class="text-gradient">Pools</span></h2>
            <p class="section__text" style="font-size:0.9rem;">Manage and monitor talent pools across skill categories.</p>
          </div>

          <div class="admin-toolbar">
            <div class="admin-toolbar__left">
              <button class="btn btn--primary btn--sm"><i class="fas fa-plus"></i> Create Talent Pool</button>
              <a href="<?= url('admin/talent_pool.php') ?>" class="btn btn--outline btn--sm"><i class="fas fa-external-link-alt"></i> Open Talent Pool</a>
            </div>
            <div class="admin-toolbar__right">
              <div class="admin-search-bar">
                <i class="fas fa-search"></i>
                <input type="text" class="admin-search-input" id="poolSearch" placeholder="Search pools...">
              </div>
            </div>
          </div>

          <div class="admin-pool-grid" id="adminPoolGrid">
            <!-- Populated by JS -->
          </div>
        </section>

        <!-- =============================================
             SECTION 12: ATTENDANCE & TIMESHEETS
             ============================================= -->
        <section class="dash-section admin-section" id="admin-attendance" data-section="attendance">
          <div class="section__header" style="text-align:left;margin-bottom:1.5rem;">
            <span class="section__badge">Attendance Management</span>
            <h2 class="section__title" style="font-size:1.5rem;">Attendance & <span class="text-gradient">Timesheets</span></h2>
            <p class="section__text" style="font-size:0.9rem;">Monitor attendance, approve timesheets, and track compliance.</p>
          </div>

          <!-- Attendance Stats -->
          <div class="admin-stats-row">
            <div class="admin-stat-chip"><span class="admin-stat-chip__value">94%</span> Attendance Rate</div>
            <div class="admin-stat-chip"><span class="admin-stat-chip__value">24</span> Missing Timesheets</div>
            <div class="admin-stat-chip"><span class="admin-stat-chip__value">88%</span> Approval Rate</div>
            <div class="admin-stat-chip"><span class="admin-stat-chip__value">96%</span> Programme Compliance</div>
            <div class="admin-stat-chip admin-stat-chip--danger"><span class="admin-stat-chip__value">6</span> Attendance Risks</div>
          </div>

          <div class="admin-attendance-grid" id="adminAttendanceGrid">
            <!-- Populated by JS -->
          </div>
        </section>

        <!-- =============================================
             SECTION 13: COMMUNICATION CENTRE
             ============================================= -->
        <section class="dash-section admin-section" id="admin-communication" data-section="communication">
          <div class="section__header" style="text-align:left;margin-bottom:1.5rem;">
            <span class="section__badge">Communication Centre</span>
            <h2 class="section__title" style="font-size:1.5rem;">Communication <span class="text-gradient">Centre</span></h2>
            <p class="section__text" style="font-size:0.9rem;">Send notifications, manage templates, and monitor delivery.</p>
          </div>

          <div class="admin-comm-toolbar">
            <button class="btn btn--primary btn--sm"><i class="fas fa-paper-plane"></i> Send Notification</button>
            <button class="btn btn--outline btn--sm"><i class="fas fa-users"></i> Bulk Notify</button>
            <button class="btn btn--outline btn--sm"><i class="fas fa-envelope"></i> Email Templates</button>
            <button class="btn btn--outline btn--sm"><i class="fas fa-clock"></i> Schedule Reminder</button>
            <button class="btn btn--ghost btn--sm"><i class="fas fa-history"></i> Notification History</button>
          </div>

          <!-- Delivery Stats -->
          <div class="admin-stats-row" style="margin-top:1rem;">
            <div class="admin-stat-chip admin-stat-chip--lg"><span class="admin-stat-chip__value">12,450</span> Total Sent</div>
            <div class="admin-stat-chip admin-stat-chip--lg"><span class="admin-stat-chip__value">94%</span> Delivery Rate</div>
            <div class="admin-stat-chip admin-stat-chip--lg"><span class="admin-stat-chip__value">68%</span> Open Rate</div>
            <div class="admin-stat-chip admin-stat-chip--lg"><span class="admin-stat-chip__value">42%</span> Click Rate</div>
          </div>

          <!-- Communication Channels -->
          <div class="admin-comm-channels">
            <div class="admin-comm-channel">
              <div class="admin-comm-channel__icon admin-comm-channel__icon--email"><i class="fas fa-envelope"></i></div>
              <div class="admin-comm-channel__info">
                <span class="admin-comm-channel__name">Email</span>
                <span class="admin-comm-channel__status">Connected</span>
              </div>
              <span class="admin-comm-channel__count">8,450 sent</span>
            </div>
            <div class="admin-comm-channel">
              <div class="admin-comm-channel__icon admin-comm-channel__icon--sms"><i class="fas fa-sms"></i></div>
              <div class="admin-comm-channel__info">
                <span class="admin-comm-channel__name">SMS</span>
                <span class="admin-comm-channel__status">Connected</span>
              </div>
              <span class="admin-comm-channel__count">3,200 sent</span>
            </div>
            <div class="admin-comm-channel">
              <div class="admin-comm-channel__icon admin-comm-channel__icon--inapp"><i class="fas fa-bell"></i></div>
              <div class="admin-comm-channel__info">
                <span class="admin-comm-channel__name">In-App Notifications</span>
                <span class="admin-comm-channel__status">Active</span>
              </div>
              <span class="admin-comm-channel__count">12,450 pushed</span>
            </div>
            <div class="admin-comm-channel admin-comm-channel--disabled">
              <div class="admin-comm-channel__icon"><i class="fab fa-whatsapp"></i></div>
              <div class="admin-comm-channel__info">
                <span class="admin-comm-channel__name">WhatsApp</span>
                <span class="admin-comm-channel__status admin-comm-channel__status--disabled">Coming Soon</span>
              </div>
            </div>
          </div>
        </section>

        <!-- =============================================
             SECTION 14: REPORTING & ANALYTICS
             ============================================= -->
        <section class="dash-section admin-section" id="admin-reporting" data-section="reporting">
          <div class="section__header" style="text-align:left;margin-bottom:1.5rem;">
            <span class="section__badge">Reporting</span>
            <h2 class="section__title" style="font-size:1.5rem;">Reporting & <span class="text-gradient">Analytics</span></h2>
            <p class="section__text" style="font-size:0.9rem;">Generate, export, and schedule comprehensive reports.</p>
          </div>

          <div class="admin-report-categories">
            <button class="admin-report-cat active" data-report="programmes"><i class="fas fa-graduation-cap"></i> Programmes</button>
            <button class="admin-report-cat" data-report="candidates"><i class="fas fa-users"></i> Candidates</button>
            <button class="admin-report-cat" data-report="placements"><i class="fas fa-handshake"></i> Placements</button>
            <button class="admin-report-cat" data-report="recruitment"><i class="fas fa-search"></i> Recruitment</button>
            <button class="admin-report-cat" data-report="skills"><i class="fas fa-code"></i> Skills</button>
            <button class="admin-report-cat" data-report="attendance"><i class="fas fa-clock"></i> Attendance</button>
            <button class="admin-report-cat" data-report="completion"><i class="fas fa-check-circle"></i> Completion</button>
            <button class="admin-report-cat" data-report="employment"><i class="fas fa-briefcase"></i> Employment</button>
            <button class="admin-report-cat" data-report="governance"><i class="fas fa-shield-alt"></i> Governance</button>
            <button class="admin-report-cat" data-report="talent"><i class="fas fa-database"></i> Talent Pool</button>
          </div>

          <div class="admin-reports-list" id="adminReportsList">
            <!-- Populated by JS -->
          </div>
        </section>

        <!-- =============================================
             SECTION 15: CONSENT & COMPLIANCE
             ============================================= -->
        <section class="dash-section admin-section" id="admin-compliance" data-section="compliance">
          <div class="section__header" style="text-align:left;margin-bottom:1.5rem;">
            <span class="section__badge">Compliance</span>
            <h2 class="section__title" style="font-size:1.5rem;">Consent & <span class="text-gradient">Compliance</span></h2>
            <p class="section__text" style="font-size:0.9rem;">Manage consent records, data quality, and governance.</p>
          </div>

          <div class="admin-compliance-grid">
            <div class="admin-compliance-card">
              <div class="admin-compliance-card__header">
                <div class="admin-compliance-card__icon admin-compliance-card__icon--green"><i class="fas fa-check-circle"></i></div>
                <span class="admin-compliance-card__value">92%</span>
              </div>
              <span class="admin-compliance-card__label">Consent Provided</span>
              <span class="admin-compliance-card__sub">3,146 candidates</span>
            </div>
            <div class="admin-compliance-card">
              <div class="admin-compliance-card__header">
                <div class="admin-compliance-card__icon admin-compliance-card__icon--primary"><i class="fas fa-id-card"></i></div>
                <span class="admin-compliance-card__value">78%</span>
              </div>
              <span class="admin-compliance-card__label">Profile Verification</span>
              <span class="admin-compliance-card__sub">2,668 verified</span>
            </div>
            <div class="admin-compliance-card">
              <div class="admin-compliance-card__header">
                <div class="admin-compliance-card__icon admin-compliance-card__icon--amber"><i class="fas fa-database"></i></div>
                <span class="admin-compliance-card__value">95%</span>
              </div>
              <span class="admin-compliance-card__label">Data Quality Score</span>
              <span class="admin-compliance-card__sub">A rating</span>
            </div>
            <div class="admin-compliance-card">
              <div class="admin-compliance-card__header">
                <div class="admin-compliance-card__icon admin-compliance-card__icon--purple"><i class="fas fa-file-export"></i></div>
                <span class="admin-compliance-card__value">142</span>
              </div>
              <span class="admin-compliance-card__label">Export Activities</span>
              <span class="admin-compliance-card__sub">This month</span>
            </div>
            <div class="admin-compliance-card">
              <div class="admin-compliance-card__header">
                <div class="admin-compliance-card__icon admin-compliance-card__icon--cyan"><i class="fas fa-history"></i></div>
                <span class="admin-compliance-card__value">2,450</span>
              </div>
              <span class="admin-compliance-card__label">Audit Events</span>
              <span class="admin-compliance-card__sub">This quarter</span>
            </div>
            <div class="admin-compliance-card">
              <div class="admin-compliance-card__header">
                <div class="admin-compliance-card__icon admin-compliance-card__icon--indigo"><i class="fas fa-calendar-alt"></i></div>
                <span class="admin-compliance-card__value">24</span>
              </div>
              <span class="admin-compliance-card__label">Retention Schedules</span>
              <span class="admin-compliance-card__sub">Active policies</span>
            </div>
          </div>
        </section>

        <!-- =============================================
             SECTION 16: AUDIT LOG
             ============================================= -->
        <section class="dash-section admin-section" id="admin-audit" data-section="audit">
          <div class="section__header" style="text-align:left;margin-bottom:1.5rem;">
            <span class="section__badge">Audit Trail</span>
            <h2 class="section__title" style="font-size:1.5rem;">Audit <span class="text-gradient">Log</span></h2>
            <p class="section__text" style="font-size:0.9rem;">Comprehensive audit trail of all platform activities.</p>
          </div>

          <div class="admin-toolbar">
            <div class="admin-toolbar__left">
              <select class="admin-filter-select" id="auditFilterAction">
                <option value="all">All Actions</option>
                <option value="auth">Authentication</option>
                <option value="programme">Programme Changes</option>
                <option value="candidate">Candidate Updates</option>
                <option value="permissions">Permission Changes</option>
                <option value="exports">Data Exports</option>
                <option value="reports">Report Generation</option>
                <option value="admin">Admin Actions</option>
                <option value="notifications">Notifications</option>
              </select>
              <select class="admin-filter-select" id="auditFilterDate">
                <option value="24h">Last 24 Hours</option>
                <option value="7d">Last 7 Days</option>
                <option value="30d" selected>Last 30 Days</option>
                <option value="90d">Last Quarter</option>
              </select>
            </div>
            <div class="admin-toolbar__right">
              <div class="admin-search-bar">
                <i class="fas fa-search"></i>
                <input type="text" class="admin-search-input" id="auditSearch" placeholder="Search audit log...">
              </div>
            </div>
          </div>

          <div class="admin-table-container admin-audit-table" id="adminAuditTable">
            <!-- Populated by JS -->
          </div>
        </section>

        <!-- =============================================
             SECTION 17: USER MANAGEMENT (dynamic)
             ============================================= -->
        <?php
        // ------------------------------------------------------------
        // Fetch dynamic user statistics from the database
        // ------------------------------------------------------------

        // Get filter parameters from request
        $userSearch = isset($_GET['user_search']) ? trim($_GET['user_search']) : '';
        $userRoleFilter = isset($_GET['user_role']) ? trim($_GET['user_role']) : '';
        $userStatusFilter = isset($_GET['user_status']) ? trim($_GET['user_status']) : '';

        // Build the base query with conditions
        $queryConditions = [];
        $queryParams = [];
        $queryTypes = '';

        if ($userSearch !== '') {
            $queryConditions[] = "(u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR u.username LIKE ?)";
            $searchTerm = '%' . $userSearch . '%';
            $queryParams[] = $searchTerm;
            $queryParams[] = $searchTerm;
            $queryParams[] = $searchTerm;
            $queryParams[] = $searchTerm;
            $queryTypes .= 'ssss';
        }

        if ($userRoleFilter !== '') {
            $queryConditions[] = "r.slug = ?";
            $queryParams[] = $userRoleFilter;
            $queryTypes .= 's';
        }

        if ($userStatusFilter !== '') {
            $queryConditions[] = "u.status = ?";
            $queryParams[] = $userStatusFilter;
            $queryTypes .= 's';
        }

        $whereClause = !empty($queryConditions) ? 'WHERE ' . implode(' AND ', $queryConditions) : '';

        // Total users count
        $totalUsersRow = Database::fetchOne("SELECT COUNT(*) AS cnt FROM users u");
        $totalUsers = (int) ($totalUsersRow['cnt'] ?? 0);

        // Active users count
        $activeUsersRow = Database::fetchOne("SELECT COUNT(*) AS cnt FROM users u WHERE u.status = 'active'");
        $activeUsers = (int) ($activeUsersRow['cnt'] ?? 0);

        // Inactive users count (suspended + disabled + pending)
        $inactiveUsersRow = Database::fetchOne("SELECT COUNT(*) AS cnt FROM users u WHERE u.status IN ('suspended', 'disabled', 'pending')");
        $inactiveUsers = (int) ($inactiveUsersRow['cnt'] ?? 0);

        // Candidate count
        $candidatesCountRow = Database::fetchOne(
            "SELECT COUNT(*) AS cnt FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE r.slug = 'candidate'"
        );
        $candidatesCount = (int) ($candidatesCountRow['cnt'] ?? 0);

        // Administrator count
        $adminsCountRow = Database::fetchOne(
            "SELECT COUNT(*) AS cnt FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE r.slug = 'admin'"
        );
        $adminsCount = (int) ($adminsCountRow['cnt'] ?? 0);

        // Fetch all roles for the filter dropdown
        $roles = Database::fetchAll("SELECT id, name, slug FROM roles ORDER BY name ASC");

        // Fetch users with role information (dashboard shows a preview of 7 users;
        // the full, paginated list lives on admin/users.php)
        $usersSql = "SELECT u.id, u.first_name, u.last_name, u.username, u.email, u.status,
                            u.last_login, u.created_at, r.name AS role_name, r.slug AS role_slug
                     FROM users u
                     INNER JOIN roles r ON r.id = u.role_id
                     $whereClause
                     ORDER BY u.created_at DESC
                     LIMIT 7";
        $users = Database::fetchAll($usersSql, $queryTypes, $queryParams);

        // Total users matching the current filters (for the summary line below the table)
        $filteredCountSql = "SELECT COUNT(*) AS cnt FROM users u INNER JOIN roles r ON r.id = u.role_id $whereClause";
        $filteredCountRow = Database::fetchOne($filteredCountSql, $queryTypes, $queryParams);
        $filteredUsersCount = (int) ($filteredCountRow['cnt'] ?? 0);

        // "View all users" link — preserves the active search & filters
        $viewAllParams = [];
        if ($userSearch !== '') $viewAllParams['q'] = $userSearch;
        if ($userRoleFilter !== '') $viewAllParams['role'] = $userRoleFilter;
        if ($userStatusFilter !== '') $viewAllParams['status'] = $userStatusFilter;
        $viewAllUrl = url('admin/users.php');
        if (!empty($viewAllParams)) {
            $viewAllUrl .= '?' . http_build_query($viewAllParams);
        }
        ?>

        <section class="dash-section admin-section" id="admin-users" data-section="users">
          <div class="section__header" style="text-align:left;margin-bottom:1.5rem;">
            <span class="section__badge">User Management</span>
            <h2 class="section__title" style="font-size:1.5rem;">User <span class="text-gradient">Management</span></h2>
            <p class="section__text" style="font-size:0.9rem;">Manage platform users, roles, permissions, and security settings.</p>
          </div>

          <div class="admin-toolbar">
            <div class="admin-toolbar__left">
              <a href="<?= url('admin/user_create.php') ?>" class="btn btn--primary btn--sm"><i class="fas fa-user-plus"></i> Create User</a>
              <a href="<?= url('admin/users.php') ?>" class="btn btn--outline btn--sm"><i class="fas fa-users"></i> Manage Users</a>
              <button class="btn btn--outline btn--sm"><i class="fas fa-users"></i> Bulk Invite</button>
              <button class="btn btn--outline btn--sm"><i class="fas fa-user-tag"></i> Roles</button>
              <button class="btn btn--outline btn--sm"><i class="fas fa-shield-alt"></i> Permissions</button>
            </div>
            <div class="admin-toolbar__right">
              <div class="admin-search-bar">
                <i class="fas fa-search"></i>
                <input type="text" class="admin-search-input" id="userSearchInput" placeholder="Search users..." value="<?= e($userSearch) ?>">
              </div>
            </div>
          </div>

          <!-- User Filters -->
          <div class="admin-stats-row" style="margin-bottom:1rem;">
            <form method="GET" action="#admin-users" id="userFilterForm" style="display:flex;gap:0.75rem;flex-wrap:wrap;align-items:center;">
              <select name="user_role" class="admin-filter-select" id="userRoleFilter" onchange="this.form.submit()">
                <option value="">All Roles</option>
                <?php foreach ($roles as $role): ?>
                  <option value="<?= e($role['slug']) ?>" <?= $userRoleFilter === $role['slug'] ? 'selected' : '' ?>><?= e($role['name']) ?></option>
                <?php endforeach; ?>
              </select>
              <select name="user_status" class="admin-filter-select" id="userStatusFilter" onchange="this.form.submit()">
                <option value="">All Statuses</option>
                <option value="active" <?= $userStatusFilter === 'active' ? 'selected' : '' ?>>Active</option>
                <option value="pending" <?= $userStatusFilter === 'pending' ? 'selected' : '' ?>>Pending</option>
                <option value="suspended" <?= $userStatusFilter === 'suspended' ? 'selected' : '' ?>>Suspended</option>
                <option value="disabled" <?= $userStatusFilter === 'disabled' ? 'selected' : '' ?>>Disabled</option>
              </select>
              <?php if ($userSearch !== ''): ?>
                <input type="hidden" name="user_search" value="<?= e($userSearch) ?>">
              <?php endif; ?>
              <button type="button" class="btn btn--ghost btn--sm" id="clearUserFilters"><i class="fas fa-times"></i> Clear</button>
            </form>
          </div>

          <!-- User Stats (dynamic) -->
          <div class="admin-stats-row">
            <div class="admin-stat-chip"><span class="admin-stat-chip__value"><?= number_format($totalUsers) ?></span> Total Users</div>
            <div class="admin-stat-chip"><span class="admin-stat-chip__value"><?= number_format($activeUsers) ?></span> Active</div>
            <div class="admin-stat-chip"><span class="admin-stat-chip__value"><?= number_format($inactiveUsers) ?></span> Inactive</div>
            <div class="admin-stat-chip"><span class="admin-stat-chip__value"><?= number_format($candidatesCount) ?></span> Candidates</div>
            <div class="admin-stat-chip"><span class="admin-stat-chip__value"><?= number_format($adminsCount) ?></span> Administrators</div>
          </div>

          <!-- User Table -->
          <div class="admin-table-container" id="adminUserTable">
            <?php if (empty($users)): ?>
              <div class="admin-empty-state">
                <div class="admin-empty-state__icon"><i class="fas fa-users"></i></div>
                <h3>No users found</h3>
                <p><?php if ($userSearch !== '' || $userRoleFilter !== '' || $userStatusFilter !== ''): ?>
                  No users match your search criteria. Try adjusting your filters.
                <?php else: ?>
                  No users have been registered yet.
                <?php endif; ?></p>
              </div>
            <?php else: ?>
              <table class="admin-table" style="width:100%;border-collapse:collapse;min-width:700px;">
                <thead>
                  <tr style="border-bottom:1px solid var(--border);background:var(--bg);">
                    <th style="padding:0.75rem 1rem;font-size:0.7rem;font-weight:700;color:var(--text-lighter);text-transform:uppercase;">Name</th>
                    <th style="padding:0.75rem 1rem;font-size:0.7rem;font-weight:700;color:var(--text-lighter);text-transform:uppercase;">Email</th>
                    <th style="padding:0.75rem 1rem;font-size:0.7rem;font-weight:700;color:var(--text-lighter);text-transform:uppercase;">Role</th>
                    <th style="padding:0.75rem 1rem;font-size:0.7rem;font-weight:700;color:var(--text-lighter);text-transform:uppercase;">Status</th>
                    <th style="padding:0.75rem 1rem;font-size:0.7rem;font-weight:700;color:var(--text-lighter);text-transform:uppercase;">Registered</th>
                    <th style="padding:0.75rem 1rem;font-size:0.7rem;font-weight:700;color:var(--text-lighter);text-transform:uppercase;">Last Login</th>
                    <th style="padding:0.75rem 1rem;font-size:0.7rem;font-weight:700;color:var(--text-lighter);text-transform:uppercase;">Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($users as $user): ?>
                    <?php
                    $fullName = e($user['first_name'] . ' ' . $user['last_name']);
                    $email = e($user['email']);
                    $roleName = e($user['role_name']);
                    $status = e($user['status']);
                    $registeredDate = date('M j, Y', strtotime($user['created_at']));
                    $lastLogin = $user['last_login'] ? date('M j, Y g:ia', strtotime($user['last_login'])) : 'Never';

                    // Role tag color
                    $roleTagClass = 'tag--green';
                    if ($user['role_slug'] === 'admin') {
                        $roleTagClass = 'tag--primary';
                    } elseif ($user['role_slug'] === 'programme_manager') {
                        $roleTagClass = 'tag--cyan';
                    } elseif ($user['role_slug'] === 'recruiter') {
                        $roleTagClass = 'tag--amber';
                    } elseif ($user['role_slug'] === 'candidate') {
                        $roleTagClass = 'tag--green';
                    }

                    // Status color
                    $statusColor = '#ef4444';
                    if ($user['status'] === 'active') {
                        $statusColor = 'var(--success)';
                    } elseif ($user['status'] === 'pending') {
                        $statusColor = '#f59e0b';
                    }
                    ?>
                    <tr style="border-bottom:1px solid var(--border-light);" data-user-id="<?= (int)$user['id'] ?>" data-search="<?= e(strtolower($fullName . ' ' . $email . ' ' . $roleName)) ?>">
                      <td style="padding:0.75rem 1rem;">
                        <div class="pm-table__user">
                          <div class="pm-table__user-avatar" style="width:32px;height:32px;border-radius:50%;background:var(--primary);color:#fff;display:flex;align-items:center;justify-content:center;font-size:0.7rem;font-weight:700;margin-right:0.75rem;">
                            <?= e(strtoupper(substr($user['first_name'], 0, 1) . substr($user['last_name'], 0, 1))) ?>
                          </div>
                          <div class="pm-table__user-info">
                            <span class="pm-table__user-name" style="font-size:0.85rem;font-weight:600;color:var(--text);"><?= $fullName ?></span>
                            <span class="pm-table__user-username" style="font-size:0.7rem;color:var(--text-lighter);">@<?= e($user['username']) ?></span>
                          </div>
                        </div>
                      </td>
                      <td style="padding:0.75rem 1rem;font-size:0.8rem;color:var(--text-light);"><?= $email ?></td>
                      <td style="padding:0.75rem 1rem;"><span class="tag <?= $roleTagClass ?>" style="font-size:0.6rem;"><?= $roleName ?></span></td>
                      <td style="padding:0.75rem 1rem;font-size:0.8rem;color:<?= $statusColor ?>;font-weight:600;"><?= ucfirst($status) ?></td>
                      <td style="padding:0.75rem 1rem;font-size:0.8rem;color:var(--text-light);"><?= $registeredDate ?></td>
                      <td style="padding:0.75rem 1rem;font-size:0.8rem;color:var(--text-light);"><?= $lastLogin ?></td>
                      <td style="padding:0.75rem 1rem;">
                        <a href="#" class="btn btn--ghost btn--sm" style="font-size:0.65rem;"><i class="fas fa-eye"></i></a>
                        <a href="#" class="btn btn--ghost btn--sm" style="font-size:0.65rem;"><i class="fas fa-edit"></i></a>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            <?php endif; ?>
          </div>

          <!-- Table summary + View all users -->
          <?php if (!empty($users)): ?>
            <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;margin-top:0.9rem;padding:0.85rem 1rem;border:1px solid var(--border);border-radius:12px;background:var(--card-bg,#fff);">
              <span style="font-size:0.8rem;color:var(--text-lighter);">
                <?php if ($filteredUsersCount > count($users)): ?>
                  Showing <strong style="color:var(--text);"><?= count($users) ?></strong> of <?= number_format($filteredUsersCount) ?> users — refine with the search &amp; filters above
                <?php else: ?>
                  Showing <?= count($users) ?> user<?= count($users) === 1 ? '' : 's' ?>
                <?php endif; ?>
              </span>
              <a href="<?= e($viewAllUrl) ?>" class="btn btn--outline btn--sm"><i class="fas fa-users"></i> View all users</a>
            </div>
          <?php endif; ?>
        </section>

        <!-- =============================================
             SECTION 18: QUICK ACTIONS PANEL
             ============================================= -->
        <section class="dash-section admin-section" id="admin-quick-actions" data-section="quick-actions">
          <div class="section__header" style="text-align:left;margin-bottom:1.5rem;">
            <span class="section__badge">Productivity</span>
            <h2 class="section__title" style="font-size:1.5rem;">Quick <span class="text-gradient">Actions</span></h2>
            <p class="section__text" style="font-size:0.9rem;">Frequently used administrative actions at your fingertips.</p>
          </div>

<div class="admin-quick-actions-grid">
            <a href="<?= url('admin/programme_create.php') ?>" class="admin-quick-action">
              <div class="admin-quick-action__icon admin-quick-action__icon--primary"><i class="fas fa-graduation-cap"></i></div>
              <span>Create Programme</span>
            </a>
            <a href="<?= url('admin/learning.php') ?>" class="admin-quick-action">
              <div class="admin-quick-action__icon admin-quick-action__icon--indigo"><i class="fas fa-book-open"></i></div>
              <span>Learning &amp; Skills</span>
            </a>
            <a href="<?= url('admin/cohort_create.php') ?>" class="admin-quick-action">
              <div class="admin-quick-action__icon admin-quick-action__icon--cyan"><i class="fas fa-layer-group"></i></div>
              <span>Create Cohort</span>
            </a>
            <a href="<?= url('admin/programmes.php') ?>" class="admin-quick-action">
              <div class="admin-quick-action__icon admin-quick-action__icon--green"><i class="fas fa-th-list"></i></div>
              <span>Manage Programmes</span>
            </a>
            <a href="#admin-talent-hub" class="admin-quick-action">
              <div class="admin-quick-action__icon admin-quick-action__icon--amber"><i class="fas fa-database"></i></div>
              <span>Talent Intelligence</span>
            </a>
            <a href="#admin-applications" class="admin-quick-action">
              <div class="admin-quick-action__icon admin-quick-action__icon--purple"><i class="fas fa-file-alt"></i></div>
              <span>Review Applications</span>
            </a>
            <a href="#admin-reporting" class="admin-quick-action">
              <div class="admin-quick-action__icon admin-quick-action__icon--indigo"><i class="fas fa-chart-line"></i></div>
              <span>Generate Reports</span>
            </a>
            <a href="#admin-communication" class="admin-quick-action">
              <div class="admin-quick-action__icon admin-quick-action__icon--red"><i class="fas fa-bullhorn"></i></div>
              <span>Send Notifications</span>
            </a>
            <a href="#admin-audit" class="admin-quick-action">
              <div class="admin-quick-action__icon admin-quick-action__icon--primary"><i class="fas fa-history"></i></div>
              <span>View Audit Logs</span>
            </a>
            <a href="#admin-placements" class="admin-quick-action">
              <div class="admin-quick-action__icon admin-quick-action__icon--cyan"><i class="fas fa-handshake"></i></div>
              <span>Manage Placements</span>
            </a>
            <a href="#admin-compliance" class="admin-quick-action">
              <div class="admin-quick-action__icon admin-quick-action__icon--amber"><i class="fas fa-shield-alt"></i></div>
              <span>Review Compliance</span>
            </a>
            <a href="<?= url('admin/settings.php') ?>" class="admin-quick-action">
              <div class="admin-quick-action__icon admin-quick-action__icon--green"><i class="fas fa-cog"></i></div>
              <span>System Settings</span>
            </a>
            <a href="<?= url('auth/logout.php') ?>" class="admin-quick-action">
              <div class="admin-quick-action__icon admin-quick-action__icon--purple"><i class="fas fa-sign-out-alt"></i></div>
              <span>Sign Out</span>
            </a>
          </div>
        </section>

        <!-- =============================================
             SECTION: NOTIFICATIONS
             ============================================= -->
        <section class="dash-section admin-section" id="admin-notifications" data-section="notifications">
          <div class="section__header" style="text-align:left;margin-bottom:1rem;">
            <span class="section__badge">Notifications Centre</span>
            <h2 class="section__title" style="font-size:1.5rem;">Notifications</h2>
            <p class="section__text" style="font-size:0.9rem;">System activity and alerts requiring your attention.</p>
          </div>

          <?php
          $notifRecords = [];
          $notifUnread = 0;
          try {
              $notifResult = AdminNotification::forAdmin((int) current_user_id(), ['status' => 'all', 'category' => '', 'q' => ''], 1, 10);
              $notifRecords = $notifResult['records'] ?? [];
              $notifUnread = (int) ($notifResult['unread'] ?? 0);
          } catch (Throwable $e) {
              error_log('[Admin Dashboard] notifications section: ' . $e->getMessage());
          }
          ?>

          <div class="notif-centre__tools" style="display:flex;align-items:center;justify-content:space-between;gap:0.75rem;margin-bottom:1rem;flex-wrap:wrap;">
            <span class="notif-centre__count"><?= $notifUnread ?> unread of <?= count($notifRecords) ?> shown</span>
            <?php if ($notifUnread > 0): ?>
              <button type="button" class="btn btn--ghost btn--sm" data-notif-mark-all><i class="fas fa-check-double"></i> Mark All Read</button>
            <?php endif; ?>
          </div>

          <a href="<?= url('admin/notifications.php') ?>" class="btn btn--primary btn--sm" style="width:100%;margin-top:0.5rem;"><i class="fas fa-bell"></i> Manage All Notifications</a>

          <?php if (empty($notifRecords)): ?>
            <div class="empty-state" style="text-align:center;padding:3rem 1rem;">
              <div class="empty-state__icon"><i class="fas fa-bell-slash"></i></div>
              <h3 class="empty-state__title">No notifications</h3>
              <p class="empty-state__text">You're all caught up. New alerts will appear here.</p>
            </div>
          <?php else: ?>
            <div class="notif-list" id="adminNotifList">
            <?php foreach ($notifRecords as $n):
                $nc = AdminNotification::normaliseCategory((string) $n['category']);
                $nu = (int) $n['is_read'] === 0;
                $np = AdminNotification::normalisePriority((string) ($n['priority'] ?? 'info'));
                $nu2 = url(AdminNotification::destinationUrl($n['module'] ?? null, isset($n['record_id']) ? (int) $n['record_id'] : null));
            ?>
              <div class="notif-item<?= $nu ? ' notif-item--unread' : '' ?>" data-notif-id="<?= (int) $n['id'] ?>" data-notif-url="<?= e($nu2) ?>">
                <div class="notif-item__icon notif-item__icon--<?= e($nc) ?>"><i class="fas <?= e(AdminNotification::categoryIcon($nc)) ?>"></i></div>
                <div class="notif-item__content">
                  <div class="notif-item__head"><a class="notif-item__title" href="<?= e($nu2) ?>" data-notif-open><?= e($n['title']) ?></a><span class="notif-item__tag notif-item__tag--<?= e($nc) ?>"><?= e(AdminNotification::categoryLabel($nc)) ?></span><span class="notif-priority notif-priority--<?= e($np) ?>"><?= e($np) ?></span><?php if ($nu): ?><span class="notif-item__unread-dot"></span><?php endif; ?></div>
                  <div class="notif-item__message"><?= e($n['message']) ?></div>
                  <div class="notif-item__time"><?= e(time_ago((string) $n['created_at'])) ?></div>
                </div>
                <div class="notif-item__actions"><?php if ($nu): ?><button type="button" class="notif-item__mark-read" data-notif-mark-read title="Mark as read"><i class="fas fa-check"></i></button><?php endif; ?><button type="button" class="notif-item__delete" data-notif-delete title="Delete"><i class="fas fa-trash-alt"></i></button></div>
              </div>
            <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </section>

      </div><!-- // dash-content -->

      <!-- ===== DASHBOARD FOOTER ===== -->
      <footer class="dash-footer admin-footer">
        <div class="container">
          <div class="dash-footer__inner">
            <p>&copy; 2025 Investhood IT. All rights reserved.</p>
            <div class="dash-footer__links">
              <a href="#">Privacy Policy</a>
              <a href="#">Terms & Conditions</a>
              <a href="<?= url('index.php') ?>">Back to Home</a>
              <a href="<?= url('candidate/dashboard.php') ?>">Candidate Dashboard</a>
            </div>
          </div>
        </div>
      </footer>

    </main>
  </div>




<style>
.admin-exec-card[data-exec-modal-card] { cursor:pointer; position:relative; pointer-events:auto; }
.admin-exec-card[data-exec-modal-card]:focus-visible { outline:3px solid var(--accent, #2563eb); outline-offset:4px; }
.admin-exec-card[data-exec-modal-card]:hover { transform:translateY(-3px); }
.admin-exec-modal { display:none; position:fixed; inset:0; z-index:10050; align-items:center; justify-content:center; padding:1rem; }
.admin-exec-modal.is-open { display:flex; }
.admin-exec-modal__backdrop { position:absolute; inset:0; background:rgba(15,23,42,.68); backdrop-filter:blur(3px); }
.admin-exec-modal__dialog { position:relative; width:min(100%,560px); max-height:min(85vh,760px); overflow:auto; border-radius:18px; background:var(--surface, #fff); color:var(--text, #172033); box-shadow:0 24px 80px rgba(0,0,0,.28); }
.admin-exec-modal__header,.admin-exec-modal__footer { display:flex; align-items:center; justify-content:space-between; gap:1rem; padding:1.1rem 1.35rem; }
.admin-exec-modal__header { border-bottom:1px solid var(--border, #e5e7eb); }
.admin-exec-modal__header h3 { margin:.25rem 0 0; font-size:1.2rem; color:inherit; }
.admin-exec-modal__eyebrow { font-size:.72rem; font-weight:700; letter-spacing:.08em; text-transform:uppercase; color:var(--muted, #64748b); }
.admin-exec-modal__close { width:38px; height:38px; border:0; border-radius:10px; background:var(--surface-2, #f1f5f9); color:inherit; cursor:pointer; }
.admin-exec-modal__body { padding:1.35rem; }
.admin-exec-modal__metric { display:flex; align-items:baseline; flex-wrap:wrap; gap:.65rem; margin-bottom:.8rem; }
.admin-exec-modal__value { font-size:2.25rem; line-height:1.1; font-weight:800; color:var(--primary, #2563eb); }
.admin-exec-modal__label { font-weight:700; font-size:1rem; }
.admin-exec-modal__body p { color:var(--muted, #64748b); line-height:1.6; margin:.4rem 0 1rem; }
.admin-exec-modal__context { padding:1rem; border-radius:12px; background:var(--surface-2, #f8fafc); color:inherit; line-height:1.6; }
.admin-exec-modal__footer { border-top:1px solid var(--border, #e5e7eb); justify-content:flex-end; flex-wrap:wrap; }
body.dark .admin-exec-modal__dialog, body.dark-mode .admin-exec-modal__dialog,
html[data-theme="dark"] .admin-exec-modal__dialog, body[data-theme="dark"] .admin-exec-modal__dialog,
[data-bs-theme="dark"] .admin-exec-modal__dialog { background:var(--surface, #1e293b); color:var(--text, #f1f5f9); }
body.dark .admin-exec-modal__context, body.dark-mode .admin-exec-modal__context,
html[data-theme="dark"] .admin-exec-modal__context, body[data-theme="dark"] .admin-exec-modal__context,
[data-bs-theme="dark"] .admin-exec-modal__context { background:var(--surface-2, #0f172a); }
.admin-exec-modal__records-wrap { margin-top:1.25rem; }
.admin-exec-modal__search { display:flex; align-items:center; gap:.65rem; margin:0 0 .9rem; padding:.65rem .8rem; border:1px solid var(--border,#e5e7eb); border-radius:11px; background:var(--surface,#fff); color:var(--muted,#64748b); }
.admin-exec-modal__search-input { flex:1; min-width:0; border:0!important; outline:0!important; box-shadow:none!important; background:transparent!important; color:var(--text,#172033)!important; padding:.2rem!important; }
.admin-exec-modal__search-input::placeholder { color:var(--muted,#94a3b8); }
.admin-exec-modal__search-clear { border:0; background:transparent; color:inherit; cursor:pointer; padding:.25rem .4rem; border-radius:6px; }
.admin-exec-modal__search-clear[hidden] { display:none!important; }
body.dark .admin-exec-modal__search,body.dark-mode .admin-exec-modal__search,
html[data-theme="dark"] .admin-exec-modal__search,body[data-theme="dark"] .admin-exec-modal__search,
[data-bs-theme="dark"] .admin-exec-modal__search { background:#0f172a; border-color:rgba(255,255,255,.18); }
body.dark .admin-exec-modal__search-input,body.dark-mode .admin-exec-modal__search-input,
html[data-theme="dark"] .admin-exec-modal__search-input,body[data-theme="dark"] .admin-exec-modal__search-input,
[data-bs-theme="dark"] .admin-exec-modal__search-input { color:#f8fafc!important; }
.admin-exec-modal__records-heading { display:flex; align-items:center; justify-content:space-between; gap:1rem; margin-bottom:.65rem; }
.admin-exec-modal__records-heading span { color:var(--muted,#64748b); font-size:.82rem; }
.admin-exec-modal__records { min-width:0; }
.admin-exec-modal__table-scroll { max-height:360px; overflow:auto; border:1px solid var(--border,#e5e7eb); border-radius:10px; }
.admin-exec-modal__table { width:100%; border-collapse:collapse; font-size:.82rem; }
.admin-exec-modal__table th,.admin-exec-modal__table td { padding:.7rem .75rem; text-align:left; vertical-align:top; border-bottom:1px solid var(--border,#e5e7eb); white-space:nowrap; }
.admin-exec-modal__table th { position:sticky; top:0; z-index:1; background:var(--surface-2,#f8fafc); text-transform:capitalize; font-weight:700; }
.admin-exec-modal__table tr:last-child td { border-bottom:0; }
.admin-exec-modal__empty { padding:1rem; border-radius:10px; background:var(--surface-2,#f8fafc); color:var(--muted,#64748b); }
body.dark .admin-exec-modal__table th,body.dark-mode .admin-exec-modal__table th,
html[data-theme="dark"] .admin-exec-modal__table th,body[data-theme="dark"] .admin-exec-modal__table th,
[data-bs-theme="dark"] .admin-exec-modal__table th { background:#0f172a; }
body.dark .admin-exec-modal__table-scroll,body.dark-mode .admin-exec-modal__table-scroll,
html[data-theme="dark"] .admin-exec-modal__table-scroll,body[data-theme="dark"] .admin-exec-modal__table-scroll,
[data-bs-theme="dark"] .admin-exec-modal__table-scroll { border-color:rgba(255,255,255,.14); }
@media(max-width:600px) { .admin-exec-modal__table-scroll { max-height:45vh; } }
body.admin-exec-modal-open { overflow:hidden; }
@media (max-width:600px) {
  .admin-exec-modal { padding:.65rem; }
  .admin-exec-modal__dialog { max-height:92vh; border-radius:14px; }
  .admin-exec-modal__header,.admin-exec-modal__footer { padding:1rem; }
  .admin-exec-modal__body { padding:1rem; }
  .admin-exec-modal__value { font-size:1.9rem; }
  .admin-exec-modal__footer > * { flex:1 1 auto; text-align:center; }
}

/* Executive Overview cards: responsive grid and content sizing */
.admin-exec-grid,
.admin-executive-grid,
.admin-stats-grid,
.admin-dashboard .admin-exec-grid {
  display:grid !important;
  grid-template-columns:repeat(auto-fit,minmax(min(100%,240px),1fr));
  gap:1rem;
  width:100%;
  min-width:0;
}
.admin-exec-card[data-exec-modal-card] {
  width:100%;
  min-width:0;
  max-width:100%;
  box-sizing:border-box;
  overflow-wrap:anywhere;
}
.admin-exec-card[data-exec-modal-card] *,
.admin-exec-card[data-exec-modal-card] *::before,
.admin-exec-card[data-exec-modal-card] *::after { box-sizing:border-box; }
.admin-exec-card__header,
.admin-exec-card__footer {
  display:flex;
  align-items:center;
  justify-content:space-between;
  flex-wrap:wrap;
  gap:.65rem;
  min-width:0;
}
.admin-exec-card__number {
  max-width:100%;
  overflow-wrap:anywhere;
  word-break:break-word;
  line-height:1.15;
}
.admin-exec-card__label,
.admin-exec-card__period,
.admin-exec-card__change,
.admin-exec-card__link {
  min-width:0;
  max-width:100%;
  overflow-wrap:anywhere;
}
@media (max-width: 1100px) {
  .admin-exec-grid,
  .admin-executive-grid,
  .admin-stats-grid,
  .admin-dashboard .admin-exec-grid {
    grid-template-columns:repeat(auto-fit,minmax(min(100%,220px),1fr));
  }
}
@media (max-width: 768px) {
  .admin-exec-grid,
  .admin-executive-grid,
  .admin-stats-grid,
  .admin-dashboard .admin-exec-grid {
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:.75rem;
  }
  .admin-exec-card[data-exec-modal-card] { padding:1rem; }
  .admin-exec-card__header { align-items:flex-start; }
  .admin-exec-card__footer { align-items:flex-start; }
}
@media (max-width: 480px) {
  .admin-exec-grid,
  .admin-executive-grid,
  .admin-stats-grid,
  .admin-dashboard .admin-exec-grid {
    grid-template-columns:minmax(0,1fr);
    gap:.7rem;
  }
  .admin-exec-card[data-exec-modal-card] { padding:.9rem; }
  .admin-exec-card__number { font-size:clamp(1.35rem,7vw,2rem); }
}

</style>
<script>
(function () {
  'use strict';
  var modal = document.getElementById('adminExecModal');
  if (!modal) return;
  var title = document.getElementById('adminExecModalTitle');
  var value = document.getElementById('adminExecModalValue');
  var label = document.getElementById('adminExecModalLabel');
  var description = document.getElementById('adminExecModalDescription');
  var context = document.getElementById('adminExecModalContext');
  var recordsHost = document.getElementById('adminExecModalRecords');
  var recordCount = document.getElementById('adminExecModalRecordCount');
  var searchInput = document.getElementById('adminExecModalSearch');
  var searchClear = document.getElementById('adminExecModalSearchClear');
  var currentRows = [];
  var currentKeys = [];
  var lastFocus = null;
  var allRecords = <?= $adminExecRecordsJson ?: '{}' ?>;

  function escapeHtml(value) {
    return String(value === null || value === undefined || value === '' ? '—' : value)
      .replace(/[&<>"']/g, function (ch) {
        return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[ch]);
      });
  }
  function renderFilteredRecords() {
    var query = (searchInput ? searchInput.value : '').trim().toLowerCase();
    var rows = currentRows.filter(function (row) {
      if (!query) return true;
      return currentKeys.some(function (key) {
        return String(row[key] === null || row[key] === undefined ? '' : row[key]).toLowerCase().indexOf(query) !== -1;
      });
    });
    recordCount.textContent = rows.length + ' of ' + currentRows.length + (currentRows.length === 1 ? ' record' : ' records');
    if (!rows.length) {
      recordsHost.innerHTML = '<p class="admin-exec-modal__empty">' +
        (currentRows.length ? 'No records match your search.' : 'No matching records were found.') +
        '</p>';
      return;
    }
    recordsHost.innerHTML = '<div class="admin-exec-modal__table-scroll"><table class="admin-exec-modal__table"><thead><tr>' +
      currentKeys.map(function (key) { return '<th>' + escapeHtml(key.replace(/_/g, ' ')) + '</th>'; }).join('') +
      '</tr></thead><tbody>' + rows.map(function (row) {
        return '<tr>' + currentKeys.map(function (key) { return '<td>' + escapeHtml(row[key]) + '</td>'; }).join('') + '</tr>';
      }).join('') + '</tbody></table></div>';
  }

  function renderRecords(metricName) {
    currentRows = Array.isArray(allRecords[metricName]) ? allRecords[metricName] : [];
    currentKeys = currentRows.length ? Object.keys(currentRows[0]) : [];
    if (searchInput) searchInput.value = '';
    if (searchClear) searchClear.hidden = true;
    renderFilteredRecords();
  }

  function openModal(card) {
    if (!card) return;
    lastFocus = document.activeElement;
    var metricLabel = card.querySelector('.admin-exec-card__label');
    var metricValue = card.querySelector('.admin-exec-card__number');
    var period = card.querySelector('.admin-exec-card__period');
    var change = card.querySelector('.admin-exec-card__change');
    var metricName = metricLabel ? metricLabel.textContent.trim() : 'Metric details';
    title.textContent = metricName;
    label.textContent = metricName;
    value.textContent = metricValue ? metricValue.textContent.trim() : '—';
    description.textContent = 'Current executive overview figure for ' + metricName.toLowerCase() + '.';
    renderRecords(metricName);
    context.textContent = [
      period ? period.textContent.trim() : '',
      change ? 'Performance indicator: ' + change.textContent.trim() : ''
    ].filter(Boolean).join(' • ') || 'No additional summary is available for this metric.';
    modal.classList.add('is-open');
    modal.setAttribute('aria-hidden', 'false');
    document.body.classList.add('admin-exec-modal-open');
    var close = modal.querySelector('[data-exec-modal-close]');
    if (close) close.focus();
  }

  function closeModal() {
    modal.classList.remove('is-open');
    modal.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('admin-exec-modal-open');
    if (lastFocus && typeof lastFocus.focus === 'function') lastFocus.focus();
  }

  document.addEventListener('click', function (event) {
    var target = event.target && event.target.nodeType === 1
      ? event.target
      : (event.target && event.target.parentElement ? event.target.parentElement : null);
    if (!target) return;

    var closeControl = target.closest('[data-exec-modal-close]');
    if (closeControl) {
      event.preventDefault();
      closeModal();
      return;
    }

    var card = target.closest('[data-exec-modal-card]');
    if (card && !modal.contains(card)) {
      event.preventDefault();
      openModal(card);
    }
  });
  if (searchInput) {
    searchInput.addEventListener('input', function () {
      if (searchClear) searchClear.hidden = !searchInput.value;
      renderFilteredRecords();
    });
  }
  if (searchClear) {
    searchClear.addEventListener('click', function () {
      if (searchInput) { searchInput.value = ''; searchInput.focus(); }
      searchClear.hidden = true;
      renderFilteredRecords();
    });
  }

  document.addEventListener('keydown', function (event) {
    var card = event.target.closest && event.target.closest('[data-exec-modal-card]');
    if (card && (event.key === 'Enter' || event.key === ' ')) {
      event.preventDefault();
      openModal(card);
      return;
    }
    if (event.key === 'Escape' && modal.classList.contains('is-open')) closeModal();
  });
})();
</script>

<!-- =========================================================
     ADMIN ASSISTANT
     ========================================================= -->
<button type="button" class="admin-chatbot-launcher" id="adminChatbotLauncher"
        aria-label="Open Admin Assistant" title="Admin Assistant">
  <i class="fas fa-robot"></i>
</button>

<div class="admin-chatbot" id="adminChatbot" aria-hidden="true">
  <div class="admin-chatbot__backdrop" data-admin-chat-close></div>
  <section class="admin-chatbot__dialog" role="dialog" aria-modal="true"
           aria-labelledby="adminChatbotTitle">
    <header class="admin-chatbot__header">
      <div class="admin-chatbot__brand">
        <div class="admin-chatbot__avatar"><i class="fas fa-robot"></i></div>
        <div class="admin-chatbot__brand-copy">
          <strong id="adminChatbotTitle">Admin Assistant</strong>
          <span>Platform administration &amp; operational intelligence</span>
        </div>
      </div>
      <button type="button" class="admin-chatbot__close" id="adminChatbotClose"
              aria-label="Close Admin Assistant">
        <i class="fas fa-times"></i>
      </button>
    </header>

    <div class="admin-chatbot__body" id="adminChatbotBody">
      <div class="admin-chatbot__message admin-chatbot__message--assistant">
        <div class="admin-chatbot__bubble">
          Hello. I’m your Admin Assistant. I can help you understand programmes, cohorts,
          candidates, applications, opportunities, interviews, placements, selections,
          offers, talent intelligence and platform activity using the live dashboard data.
        </div>
      </div>
      <div class="admin-chatbot__quick" id="adminChatbotQuick">
        <button type="button" data-admin-prompt="Give me an executive overview.">Executive Overview</button>
        <button type="button" data-admin-prompt="How many candidates are there?">Candidates</button>
        <button type="button" data-admin-prompt="Summarise programmes and cohorts.">Programmes &amp; Cohorts</button>
        <button type="button" data-admin-prompt="Summarise applications and pipeline stages.">Applications</button>
        <button type="button" data-admin-prompt="What opportunities are available?">Opportunities</button>
        <button type="button" data-admin-prompt="Summarise interviews and upcoming interviews.">Interviews</button>
        <button type="button" data-admin-prompt="Summarise placements.">Placements</button>
        <button type="button" data-admin-prompt="Summarise selection and offers.">Selection &amp; Offers</button>
        <button type="button" data-admin-prompt="Summarise talent intelligence.">Talent Intelligence</button>
      </div>
    </div>

    <form class="admin-chatbot__composer" id="adminChatbotForm" autocomplete="off">
      <input type="text" class="admin-chatbot__input" id="adminChatbotInput"
             placeholder="Ask about the platform..." maxlength="500"
             aria-label="Ask Admin Assistant">
      <button type="submit" class="admin-chatbot__send" id="adminChatbotSend"
              aria-label="Send message">
        <i class="fas fa-paper-plane"></i>
      </button>
    </form>
  </section>
</div>

<script>
(function () {
  'use strict';

  var launcher = document.getElementById('adminChatbotLauncher');
  var modal = document.getElementById('adminChatbot');
  var closeBtn = document.getElementById('adminChatbotClose');
  var body = document.getElementById('adminChatbotBody');
  var form = document.getElementById('adminChatbotForm');
  var input = document.getElementById('adminChatbotInput');
  var sendBtn = document.getElementById('adminChatbotSend');
  var endpoint = <?= json_encode(url('admin/chatbot_api.php'), JSON_UNESCAPED_SLASHES) ?>;
  var lastFocus = null;

  function escapeHtml(value) {
    var el = document.createElement('div');
    el.textContent = String(value == null ? '' : value);
    return el.innerHTML;
  }

  function addMessage(text, role, actions) {
    var wrap = document.createElement('div');
    wrap.className = 'admin-chatbot__message admin-chatbot__message--' + role;

    var bubble = document.createElement('div');
    bubble.className = 'admin-chatbot__bubble';
    bubble.innerHTML = escapeHtml(text).replace(/\n/g, '<br>');

    if (Array.isArray(actions) && actions.length) {
      var actionBox = document.createElement('div');
      actionBox.className = 'admin-chatbot__actions';
      actions.forEach(function (action) {
        if (!action || !action.url || !action.label) return;
        var a = document.createElement('a');
        a.className = 'admin-chatbot__action';
        a.href = action.url;
        a.innerHTML = '<i class="fas fa-arrow-right"></i> ' + escapeHtml(action.label);
        actionBox.appendChild(a);
      });
      bubble.appendChild(actionBox);
    }

    wrap.appendChild(bubble);
    body.appendChild(wrap);
    body.scrollTop = body.scrollHeight;
  }

  function setOpen(open) {
    if (!modal) return;
    if (open) {
      lastFocus = document.activeElement;
      modal.classList.add('is-open');
      modal.setAttribute('aria-hidden', 'false');
      document.body.classList.add('admin-chatbot-open');
      setTimeout(function () { if (input) input.focus(); }, 30);
    } else {
      modal.classList.remove('is-open');
      modal.setAttribute('aria-hidden', 'true');
      document.body.classList.remove('admin-chatbot-open');
      if (lastFocus && typeof lastFocus.focus === 'function') lastFocus.focus();
    }
  }

  async function sendMessage(message) {
    message = String(message || '').trim();
    if (!message || !input || !sendBtn) return;

    addMessage(message, 'user');
    input.value = '';
    sendBtn.disabled = true;

    var typing = document.createElement('div');
    typing.className = 'admin-chatbot__message admin-chatbot__message--assistant';
    typing.innerHTML = '<div class="admin-chatbot__bubble admin-chatbot__typing">Assistant is checking the live platform data...</div>';
    body.appendChild(typing);
    body.scrollTop = body.scrollHeight;

    try {
      var response = await fetch(endpoint, {
        method: 'POST',
        headers: {'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
        credentials: 'same-origin',
        body: JSON.stringify({message: message})
      });

      var data = await response.json();
      typing.remove();

      if (!response.ok || !data.success) {
        throw new Error(data.message || 'The assistant could not process the request.');
      }

      addMessage(data.message || 'I could not find an answer.', 'assistant', data.actions || []);
    } catch (error) {
      typing.remove();
      addMessage(error.message || 'Unable to contact the Admin Assistant.', 'assistant');
    } finally {
      sendBtn.disabled = false;
      if (input) input.focus();
    }
  }

  if (launcher) launcher.addEventListener('click', function () { setOpen(true); });
  if (closeBtn) closeBtn.addEventListener('click', function () { setOpen(false); });

  document.querySelectorAll('[data-admin-chat-close]').forEach(function (el) {
    el.addEventListener('click', function () { setOpen(false); });
  });

  document.querySelectorAll('[data-admin-prompt]').forEach(function (button) {
    button.addEventListener('click', function () {
      sendMessage(button.getAttribute('data-admin-prompt') || '');
    });
  });

  if (form) {
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      sendMessage(input ? input.value : '');
    });
  }

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && modal && modal.classList.contains('is-open')) {
      setOpen(false);
    }
  });
})();
</script>


  <!-- ===== SKELETON LOADER TEMPLATES ===== -->
  <template id="skeletonExecCard">
    <div class="admin-exec-card skeleton">
      <div class="admin-exec-card__header">
        <div class="skeleton skeleton--icon"></div>
        <div class="skeleton skeleton--badge"></div>
      </div>
      <div class="skeleton skeleton--h2" style="width:60%;"></div>
      <div class="skeleton skeleton--text" style="width:40%;"></div>
      <div class="skeleton skeleton--text" style="width:70%;"></div>
    </div>
  </template>

  <!-- =============================================
       SIGN OUT CONFIRMATION MODAL
       ============================================= -->
  <div class="modal-overlay" id="logoutModal" role="dialog" aria-modal="true" aria-labelledby="logoutModalTitle" aria-hidden="true">
    <div class="modal">
      <div class="modal__icon modal__icon--info">
        <i class="fas fa-sign-out-alt"></i>
      </div>
      <h3 id="logoutModalTitle">Sign Out?</h3>
      <p>Are you sure you want to sign out of your account? You will need to sign in again to access your dashboard.</p>
      <div style="display:flex;gap:0.75rem;justify-content:center;flex-wrap:wrap;">
        <button type="button" class="btn btn--ghost" id="logoutCancel"><i class="fas fa-times"></i> Cancel</button>
        <a href="<?= url('auth/logout.php') ?>" class="btn btn--primary" id="logoutConfirm"><i class="fas fa-sign-out-alt"></i> Sign Out</a>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js" crossorigin="anonymous"></script>
<script src="<?= url('js/script.js') ?>"></script>
  <script>
  /* Live interview search — filters the server-rendered interview cards.
     Defined here so it runs against the live DB-driven grid regardless of
     any cached admin_dashboard.js behaviour. */
  (function () {
    function liveFilterInterviews(q) {
      q = (q || '').toLowerCase().trim();
      var grid = document.getElementById('adminInterviewGridLive');
      if (!grid) return;
      var cards = grid.querySelectorAll('.interview-card');
      var visible = 0;
      Array.prototype.forEach.call(cards, function (card) {
        var hay = (card.getAttribute('data-search') || '').toLowerCase();
        var show = !q || hay.indexOf(q) !== -1;
        card.style.display = show ? '' : 'none';
        if (show) visible++;
      });
      var emptyBox = document.getElementById('adminInterviewSearchEmptyLive');
      if (emptyBox) emptyBox.style.display = visible === 0 ? '' : 'none';
    }
    document.addEventListener('DOMContentLoaded', function () {
      var search = document.getElementById('interviewSearch');
      if (search) search.addEventListener('input', function () { liveFilterInterviews(this.value); });
      var range = document.getElementById('interviewFilterDate');
      if (range) range.addEventListener('change', function () {
        var baseUrl = window.APP_URL || '';
        window.location.href = baseUrl + '/admin/dashboard.php?interview_range='
          + encodeURIComponent(this.value) + '#admin-interviews';
      });
    });
    window.liveFilterInterviews = liveFilterInterviews;
  })();
  </script>
  <script src="<?= url('js/admin_dashboard.js?v=20261014a') ?>"></script>
  <script>
  /* Analytics filter options used by js/admin_analytics.js to keep the
     Programme -> Cohort -> Opportunity dropdowns in sync (no extra
     request needed when a parent filter changes). */
  window.InvesthoodAnalyticsConfig = {
    endpoint: '<?= url('admin/ajax_analytics.php') ?>',
    options: <?= json_encode([
        'cohorts' => array_map(static function ($c) {
            return ['id' => (int) $c['id'], 'programme_id' => (int) $c['programme_id'], 'name' => (string) $c['name']];
        }, $analyticsOptions['cohorts']),
        'opportunities' => array_map(static function ($o) {
            return [
                'id' => (int) $o['id'],
                'programme_id' => (int) $o['programme_id'],
                'cohort_id' => $o['cohort_id'] !== null ? (int) $o['cohort_id'] : null,
                'title' => (string) $o['title'],
            ];
        }, $analyticsOptions['opportunities']),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>
  };
  </script>
  <script src="<?= url('js/admin_analytics.js?v=20261001') ?>"></script>
  <script src="<?= url('js/admin_programmes.js') ?>"></script>
  <script src="<?= url('js/admin_notifications.js?v=20261014a') ?>"></script>
  <?= $flashes ?>
</body>
</html>