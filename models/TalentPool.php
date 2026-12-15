<?php
/**
 * ================================================
 * INVESTHOOD IT - Talent Pool Model
 * ================================================
 * Manages candidate talent pool registrations,
 * preferences, consent, and status transitions.
 * Reuses existing users, candidate_profiles,
 * consents, and audit_logs tables.
 */

class TalentPool
{
    const STATUS_ACTIVE   = 'active';
    const STATUS_INACTIVE = 'inactive';
    const STATUS_WITHDRAWN = 'withdrawn';

    const CONSENT_GRANTED  = 'granted';
    const CONSENT_WITHDRAWN = 'withdrawn';
    const CONSENT_NEVER    = 'never';

    const CONSENT_VERSION = '1.0';

    /* ------------------------------------------------------------
       Registration
       ------------------------------------------------------------ */

    /**
     * Find an existing talent pool registration for a candidate.
     *
     * @param int $candidateId
     * @return array|null
     */
    public static function findByCandidate(int $candidateId): ?array
    {
        return Database::fetchOne(
            "SELECT * FROM talent_pool
             WHERE candidate_id = ?
             ORDER BY joined_at DESC
             LIMIT 1",
            'i',
            [$candidateId]
        );
    }

    /**
     * Check whether a candidate has an active talent pool registration.
     *
     * @param int $candidateId
     * @return bool
     */
    public static function isActive(int $candidateId): bool
    {
        $row = self::findByCandidate($candidateId);
        return $row !== null
            && $row['status'] === self::STATUS_ACTIVE
            && $row['consent_status'] === self::CONSENT_GRANTED;
    }

    /**
     * Register a candidate in the talent pool.
     * Uses a transaction to ensure atomicity of the registration
     * record, preferences, and consent.
     *
     * @param int    $candidateId
     * @param array  $preferences  ['type' => 'value', ...]
     * @param string $consentVersion
     * @return int  New talent_pool.id
     * @throws RuntimeException
     */
    public static function register(int $candidateId, array $preferences = [], string $consentVersion = self::CONSENT_VERSION): int
    {
        // Prevent duplicate active registrations
        $existing = self::findByCandidate($candidateId);
        if ($existing && $existing['status'] === self::STATUS_ACTIVE && $existing['consent_status'] === self::CONSENT_GRANTED) {
            throw new RuntimeException('Candidate is already an active talent pool member.');
        }

        Database::beginTransaction();
        try {
            // Insert or reactivate the talent_pool record
            if ($existing) {
                Database::execute(
                    "UPDATE talent_pool
                     SET status = 'active',
                         consent_status = 'granted',
                         consented_at = NOW(),
                         consent_version = ?,
                         withdrawn_at = NULL,
                         updated_at = NOW()
                     WHERE candidate_id = ?",
                    'si',
                    [$consentVersion, $candidateId]
                );
                $talentPoolId = (int) $existing['id'];
            } else {
                $result = Database::execute(
                    "INSERT INTO talent_pool
                     (candidate_id, status, consent_status, consented_at, consent_version)
                     VALUES (?, 'active', 'granted', NOW(), ?)",
                    'is',
                    [$candidateId, $consentVersion]
                );
                $talentPoolId = Database::lastInsertId();
            }

            // Replace preferences (delete old, insert new)
            Database::execute(
                "DELETE FROM talent_pool_preferences WHERE talent_pool_id = ?",
                'i',
                [$talentPoolId]
            );

            if (!empty($preferences)) {
                $types = '';
                $params = [];
                $valuesSql = [];
                foreach ($preferences as $type => $value) {
                    $valuesSql[] = '(?, ?, ?)';
                    $types .= 'iss';
                    $params[] = $talentPoolId;
                    $params[] = $type;
                    $params[] = is_array($value) ? implode(',', $value) : $value;
                }
                Database::execute(
                    "INSERT INTO talent_pool_preferences
                     (talent_pool_id, preference_type, preference_value)
                     VALUES " . implode(', ', $valuesSql),
                    $types,
                    $params
                );
            }

            // Grant consent for talent_pool purpose (reuses existing consents table)
            Consent::grant($candidateId, CONSENT_TALENT_POOL);

            // Audit log
            AuditLog::log(
                $candidateId,
                'talent_pool_joined',
                'talent_pool',
                $talentPoolId,
                'Candidate joined the InvesthoodIT Talent Pool'
            );

            Database::commit();
            return $talentPoolId;
        } catch (Throwable $e) {
            Database::rollback();
            throw $e;
        }
    }

    /* ------------------------------------------------------------
       Update Preferences
       ------------------------------------------------------------ */

    /**
     * Update a candidate's talent pool preferences.
     * Only the owning candidate may update their own preferences.
     *
     * @param int    $candidateId
     * @param array  $preferences  ['type' => 'value', ...]
     * @return bool
     * @throws RuntimeException
     */
    public static function updatePreferences(int $candidateId, array $preferences): bool
    {
        $record = self::findByCandidate($candidateId);
        if (!$record) {
            throw new RuntimeException('No talent pool registration found for this candidate.');
        }

        $talentPoolId = (int) $record['id'];

        Database::beginTransaction();
        try {
            Database::execute(
                "DELETE FROM talent_pool_preferences WHERE talent_pool_id = ?",
                'i',
                [$talentPoolId]
            );

            if (!empty($preferences)) {
                $types = '';
                $params = [];
                $valuesSql = [];
                foreach ($preferences as $type => $value) {
                    $valuesSql[] = '(?, ?, ?)';
                    $types .= 'iss';
                    $params[] = $talentPoolId;
                    $params[] = $type;
                    $params[] = is_array($value) ? implode(',', $value) : $value;
                }
                Database::execute(
                    "INSERT INTO talent_pool_preferences
                     (talent_pool_id, preference_type, preference_value)
                     VALUES " . implode(', ', $valuesSql),
                    $types,
                    $params
                );
            }

            AuditLog::log(
                $candidateId,
                'talent_pool_preferences_updated',
                'talent_pool',
                $talentPoolId,
                'Candidate updated talent pool preferences'
            );

            Database::commit();
            return true;
        } catch (Throwable $e) {
            Database::rollback();
            throw $e;
        }
    }

    /* ------------------------------------------------------------
       Withdraw
       ------------------------------------------------------------ */

    /**
     * Withdraw a candidate from the talent pool.
     * Records the withdrawal date and updates consent status.
     * Preserves the audit record.
     *
     * @param int $candidateId
     * @return bool
     * @throws RuntimeException
     */
    public static function withdraw(int $candidateId): bool
    {
        $record = self::findByCandidate($candidateId);
        if (!$record) {
            throw new RuntimeException('No talent pool registration found for this candidate.');
        }

        if ($record['status'] === self::STATUS_WITHDRAWN && $record['consent_status'] === self::CONSENT_WITHDRAWN) {
            return true; // Already withdrawn
        }

        $talentPoolId = (int) $record['id'];

        Database::beginTransaction();
        try {
            Database::execute(
                "UPDATE talent_pool
                 SET status = 'withdrawn',
                     consent_status = 'withdrawn',
                     withdrawn_at = NOW(),
                     updated_at = NOW()
                 WHERE candidate_id = ?",
                'i',
                [$candidateId]
            );

            // Withdraw consent for talent_pool purpose (preserves lawful record)
            Consent::withdraw($candidateId, CONSENT_TALENT_POOL);

            AuditLog::log(
                $candidateId,
                'talent_pool_withdrawn',
                'talent_pool',
                $talentPoolId,
                'Candidate withdrew from the InvesthoodIT Talent Pool'
            );

            Database::commit();
            return true;
        } catch (Throwable $e) {
            Database::rollback();
            throw $e;
        }
    }

    /* ------------------------------------------------------------
       Status Management (Admin)
       ------------------------------------------------------------ */

    /**
     * Get talent pool record by ID (admin use).
     *
     * @param int $talentPoolId
     * @return array|null
     */
    public static function findById(int $talentPoolId): ?array
    {
        return Database::fetchOne(
            "SELECT * FROM talent_pool WHERE id = ? LIMIT 1",
            'i',
            [$talentPoolId]
        );
    }

    /**
     * Update the talent pool status of a candidate (admin use).
     * Records the change in the audit log.
     * Will not override a candidate's consent withdrawal.
     *
     * @param int    $talentPoolId
     * @param int    $adminId
     * @param string $newStatus  'active' | 'inactive' | 'withdrawn'
     * @return bool
     * @throws RuntimeException
     */
    public static function setStatus(int $talentPoolId, int $adminId, string $newStatus): bool
    {
        $allowed = [self::STATUS_ACTIVE, self::STATUS_INACTIVE, self::STATUS_WITHDRAWN];
        if (!in_array($newStatus, $allowed, true)) {
            throw new RuntimeException('Invalid talent pool status.');
        }

        $record = self::findById($talentPoolId);
        if (!$record) {
            throw new RuntimeException('Talent pool record not found.');
        }

        // Prevent reactivating a withdrawn candidate without fresh consent
        if ($newStatus === self::STATUS_ACTIVE && $record['consent_status'] === self::CONSENT_WITHDRAWN) {
            throw new RuntimeException('Cannot reactivate a candidate who has withdrawn consent. Fresh consent is required.');
        }

        $updateSets = ["status = ?", "updated_at = NOW()"];
        $types = 's';
        $params = [$newStatus];

        if ($newStatus === self::STATUS_WITHDRAWN && empty($record['withdrawn_at'])) {
            $updateSets[] = "withdrawn_at = NOW()";
        } elseif ($newStatus !== self::STATUS_WITHDRAWN) {
            $updateSets[] = "withdrawn_at = NULL";
        }

        $types .= 'i';
        $params[] = $talentPoolId;

        Database::execute(
            "UPDATE talent_pool SET " . implode(', ', $updateSets) . " WHERE id = ?",
            $types,
            $params
        );

        AuditLog::log(
            $adminId,
            'talent_pool_status_changed',
            'talent_pool',
            $talentPoolId,
            'Status changed to ' . $newStatus . ' by administrator'
        );

        return true;
    }

    /* ------------------------------------------------------------
       Preferences Retrieval
       ------------------------------------------------------------ */

    /**
     * Get all preferences for a talent pool registration, grouped by type.
     *
     * @param int $talentPoolId
     * @return array  ['type' => ['value1', 'value2', ...], ...]
     */
    public static function getPreferences(int $talentPoolId): array
    {
        $rows = Database::fetchAll(
            "SELECT preference_type, preference_value
             FROM talent_pool_preferences
             WHERE talent_pool_id = ?
             ORDER BY preference_type ASC, id ASC",
            'i',
            [$talentPoolId]
        );

        $result = [];
        foreach ($rows as $row) {
            $type = $row['preference_type'];
            $value = $row['preference_value'];
            if (!isset($result[$type])) {
                $result[$type] = [];
            }
            $result[$type][] = $value;
        }
        return $result;
    }

    /**
     * Get a flattened preference map for a candidate.
     *
     * @param int $candidateId
     * @return array
     */
    public static function getPreferencesForCandidate(int $candidateId): array
    {
        $record = self::findByCandidate($candidateId);
        if (!$record) {
            return [];
        }
        return self::getPreferences((int) $record['id']);
    }

    /* ------------------------------------------------------------
       Listing (Admin)
       ------------------------------------------------------------ */

    /**
     * Get all talent pool registrations with candidate details,
     * with optional search, filters, and pagination.
     *
     * @param string $search
     * @param array  $filters      ['status', 'qualification', 'location', ...]
     * @param int    $page
     * @param int    $perPage
     * @return array ['records' => [], 'total' => int, 'pages' => int, 'page' => int]
     */
    public static function adminList(
        string $search = '',
        array $filters = [],
        int $page = 1,
        int $perPage = 15,
        string $sort = 'joined_desc'
    ): array {
        $where = [];
        $types = '';
        $params = [];

        $baseFrom = "FROM talent_pool tp
                     INNER JOIN users u ON u.id = tp.candidate_id
                     INNER JOIN roles r ON r.id = u.role_id";
        $where[] = "r.slug = 'candidate'";

        if ($search !== '') {
            $where[] = "(u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ?
                         OR EXISTS (SELECT 1 FROM qualifications q
                                    WHERE q.user_id = u.id AND (q.name LIKE ? OR q.level LIKE ?))
                         OR EXISTS (SELECT 1 FROM candidate_skills cs
                                    INNER JOIN skills s ON s.id = cs.skill_id
                                    WHERE cs.user_id = u.id AND s.name LIKE ?))";
            $searchTerm = '%' . $search . '%';
            $types .= 'ssssss';
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }

        if (!empty($filters['status'])) {
            $where[] = "tp.status = ?";
            $types .= 's';
            $params[] = $filters['status'];
        }

        if (!empty($filters['qualification'])) {
            $where[] = "EXISTS (SELECT 1 FROM qualifications q WHERE q.user_id = u.id AND (q.level LIKE ? OR q.name LIKE ?))";
            $types .= 'ss';
            $params[] = '%' . $filters['qualification'] . '%';
            $params[] = '%' . $filters['qualification'] . '%';
        }

        if (!empty($filters['field_of_study'])) {
            $where[] = "EXISTS (SELECT 1 FROM qualifications q WHERE q.user_id = u.id AND q.name LIKE ?)";
            $types .= 's';
            $params[] = '%' . $filters['field_of_study'] . '%';
        }

        if (!empty($filters['location'])) {
            $where[] = "EXISTS (SELECT 1 FROM talent_pool_preferences tpp WHERE tpp.talent_pool_id = tp.id AND tpp.preference_type = 'preferred_location' AND tpp.preference_value LIKE ?)";
            $types .= 's';
            $params[] = '%' . $filters['location'] . '%';
        }

        if (!empty($filters['employment_type'])) {
            $where[] = "EXISTS (SELECT 1 FROM talent_pool_preferences tpp WHERE tpp.talent_pool_id = tp.id AND tpp.preference_type = 'employment_type' AND tpp.preference_value LIKE ?)";
            $types .= 's';
            $params[] = '%' . $filters['employment_type'] . '%';
        }

        if (!empty($filters['programme_interest'])) {
            $where[] = "EXISTS (SELECT 1 FROM talent_pool_preferences tpp WHERE tpp.talent_pool_id = tp.id AND tpp.preference_type = 'programme_interest' AND tpp.preference_value LIKE ?)";
            $types .= 's';
            $params[] = '%' . $filters['programme_interest'] . '%';
        }

        if (!empty($filters['skills'])) {
            $where[] = "EXISTS (SELECT 1 FROM candidate_skills cs INNER JOIN skills s ON s.id = cs.skill_id WHERE cs.user_id = u.id AND s.name LIKE ?)";
            $types .= 's';
            $params[] = '%' . $filters['skills'] . '%';
        }

        if (!isset($filters['include_inactive']) || !$filters['include_inactive']) {
            $where[] = "tp.status = 'active' AND tp.consent_status = 'granted'";
        }

        $whereSql = !empty($where) ? ' WHERE ' . implode(' AND ', $where) : '';

        $sortMap = [
            'joined_desc' => 'tp.joined_at DESC',
            'joined_asc'  => 'tp.joined_at ASC',
            'name_asc'    => 'u.first_name ASC, u.last_name ASC',
            'name_desc'   => 'u.first_name DESC, u.last_name DESC',
        ];
        $orderBy = $sortMap[$sort] ?? $sortMap['joined_desc'];

        $countSql = "SELECT COUNT(*) AS cnt {$baseFrom}{$whereSql}";
        $countRow = Database::fetchOne($countSql, $types, $params);
        $total = (int) ($countRow['cnt'] ?? 0);
        $pages = (int) ceil($total / $perPage);
        $page = max(1, min($page, $pages ?: 1));
        $offset = ($page - 1) * $perPage;

        $selectSql = "SELECT tp.id, tp.candidate_id, tp.status, tp.consent_status,
                             tp.consented_at, tp.consent_version, tp.joined_at, tp.withdrawn_at,
                             tp.created_at, tp.updated_at,
                             u.id AS user_id, u.first_name, u.last_name, u.email, u.phone,
                             u.province,
                             cp.professional_title, cp.city, cp.career_interests
                      {$baseFrom}
                      LEFT JOIN candidate_profiles cp ON cp.user_id = u.id AND cp.is_active = 1
                      {$whereSql}
                      ORDER BY {$orderBy}
                      LIMIT ? OFFSET ?";

        $finalTypes = $types . 'ii';
        $finalParams = array_merge($params, [$perPage, $offset]);

        $records = Database::fetchAll($selectSql, $finalTypes, $finalParams);

        // Batch-load the most recent qualification per candidate (avoids N+1 queries).
        $qualificationsByUser = [];
        $candidateIds = array_unique(array_column($records, 'candidate_id'));
        if (!empty($candidateIds)) {
            $placeholders = implode(',', array_fill(0, count($candidateIds), '?'));
            $qualRows = Database::fetchAll(
                "SELECT user_id, name, level, year_completed
                 FROM qualifications
                 WHERE user_id IN ($placeholders)
                 ORDER BY year_completed DESC, id DESC",
                str_repeat('i', count($candidateIds)),
                $candidateIds
            );
            foreach ($qualRows as $qualRow) {
                $uid = (int) ($qualRow['user_id'] ?? 0);
                if (!isset($qualificationsByUser[$uid])) {
                    $qualificationsByUser[$uid] = $qualRow;
                }
            }
        }

        $enriched = [];
        foreach ($records as $rec) {
            $candidateId = (int) $rec['candidate_id'];
            $talentPoolId = (int) $rec['id'];

            $skills = Database::fetchAll(
                "SELECT s.name FROM candidate_skills cs
                 INNER JOIN skills s ON s.id = cs.skill_id
                 WHERE cs.user_id = ?
                 ORDER BY s.name ASC",
                'i',
                [$candidateId]
            );
            $rec['skills'] = array_column($skills, 'name');

            $rec['preferences'] = self::getPreferences($talentPoolId);

            $topQual = $qualificationsByUser[$candidateId] ?? null;
            $rec['highest_qualification'] = $topQual['level'] ?? '';
            $rec['field_of_study'] = $topQual['name'] ?? '';

            $rec['full_name'] = trim($rec['first_name'] . ' ' . $rec['last_name']);

            $enriched[] = $rec;
        }

        return [
            'records' => $enriched,
            'total' => $total,
            'pages' => $pages,
            'page' => $page,
            'perPage' => $perPage,
        ];
    }

    /* ------------------------------------------------------------
       Statistics (Admin Dashboard)
       ------------------------------------------------------------ */

    /**
     * Get talent pool statistics for the admin dashboard.
     *
     * @return array ['total' => int, 'active' => int, 'inactive' => int, 'withdrawn' => int, 'recent' => array]
     */
    public static function stats(): array
    {
        $totalRow = Database::fetchOne("SELECT COUNT(*) AS cnt FROM talent_pool");
        $activeRow = Database::fetchOne("SELECT COUNT(*) AS cnt FROM talent_pool WHERE status = 'active' AND consent_status = 'granted'");
        $inactiveRow = Database::fetchOne("SELECT COUNT(*) AS cnt FROM talent_pool WHERE status = 'inactive'");
        $withdrawnRow = Database::fetchOne("SELECT COUNT(*) AS cnt FROM talent_pool WHERE status = 'withdrawn'");

        $recent = Database::fetchAll(
            "SELECT tp.id, tp.joined_at, u.first_name, u.last_name, u.email
             FROM talent_pool tp
             INNER JOIN users u ON u.id = tp.candidate_id
             WHERE tp.status = 'active' AND tp.consent_status = 'granted'
             ORDER BY tp.joined_at DESC
             LIMIT 5"
        );

        return [
            'total'         => (int) ($totalRow['cnt'] ?? 0),
            'active'        => (int) ($activeRow['cnt'] ?? 0),
            'inactive'      => (int) ($inactiveRow['cnt'] ?? 0),
            'withdrawn'     => (int) ($withdrawnRow['cnt'] ?? 0),
            'recent'        => $recent,
        ];
    }

    /* ------------------------------------------------------------
       Detail (Admin)
       ------------------------------------------------------------ */

    /**
     * Get full talent pool profile details for a candidate (admin view).
     * Combines talent_pool, users, candidate_profiles, qualifications,
     * skills, work experience, and preferences.
     *
     * @param int $candidateId
     * @return array|null
     */
    public static function getDetail(int $candidateId): ?array
    {
        $record = self::findByCandidate($candidateId);
        if (!$record) {
            return null;
        }

        $talentPoolId = (int) $record['id'];

        $user = User::find($candidateId);
        if (!$user) {
            return null;
        }

        $profile = CandidateProfile::findByUser($candidateId);

        $qualifications = Qualification::forUser($candidateId);

        $skills = Skill::forUser($candidateId);

        $experiences = WorkExperience::forUser($candidateId);

        $preferences = self::getPreferences($talentPoolId);

        $consent = Consent::findForUser($candidateId, CONSENT_TALENT_POOL);

        return [
            'talent_pool' => $record,
            'user' => $user,
            'profile' => $profile,
            'qualifications' => $qualifications,
            'skills' => $skills,
            'experiences' => $experiences,
            'preferences' => $preferences,
            'consent' => $consent,
        ];
    }
}