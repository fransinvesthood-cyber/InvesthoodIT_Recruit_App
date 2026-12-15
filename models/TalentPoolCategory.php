<?php
/** 
 * ================================================ 
 * INVESTHOOD IT - Talent Pool Category Model 
 * ================================================ 
 * Manages talent pool categories/configurations. 
 * Separate from the candidate talent_pool membership. 
 */ 

class TalentPoolCategory
{ 
    /* ----------------------------------------------------------- 
       Get all categories 
       ----------------------------------------------------------- */ 

    /** 
     * Get all talent pool categories. 
     * 
     * @param string $status Filter by 'active' or 'inactive' 
     * @return array 
     */ 
    public static function all(string $status = ''): array
    { 
        $where = ''; 
        $types = ''; 
        $params = []; 

        if ($status !== '') { 
            $where = 'WHERE status = ?'; 
            $types = 's'; 
            $params[] = $status; 
        } 

        $sql = "SELECT tc.*, p.name AS programme_name " 
             . " FROM talent_pool_categories tc " 
             . " LEFT JOIN programmes p ON p.id = tc.related_programme_id " 
             . $where; 
        $sql .= ' ORDER BY tc.name ASC'; 

        $rows = Database::fetchAll($sql, $types, $params); 

        return $rows ?? []; 
    } 
/* ----------------------------------------------------------- 
       Listing (Admin) 
       ----------------------------------------------------------- */ 

    /** 
     * Get categories with optional filtering for admin listing. 
     * 
     * @param string $search 
     * @param string $status 
     * @param string $programme Filter by programme name 
     * @return array 
     */ 
    public static function adminList(string $search = '', string $status = '', string $programme = ''): array
    { 
        $where = []; 
        $types = ''; 
        $params = []; 

        // Base join for programme name 
        $baseFrom = "FROM talent_pool_categories tc " 
             . " LEFT JOIN programmes p ON p.id = tc.related_programme_id " 
             . " LEFT JOIN users u ON u.id = tc.created_by"; 

        if ($search !== '') { 
            $where[] = "(tc.name LIKE ? OR tc.category LIKE ? OR tc.description LIKE ?)"; 
            $searchTerm = '%' . $search . '%'; 
            $types .= 'sss'; 
            $params[] = $searchTerm; 
            $params[] = $searchTerm; 
            $params[] = $searchTerm; 
        } 

        if ($status !== '') { 
            $where[] = "tc.status = ?"; 
            $types .= 's'; 
            $params[] = $status; 
        } 

        if ($programme !== '') { 
            $where[] = "p.name LIKE ?"; 
            $types .= 's'; 
            $params[] = '%' . $programme . '%'; 
        } 

        $whereSql = !empty($where) ? ' AND ' . implode(' AND ', $where) : ''; 

        $sql = "SELECT tc.*, p.name AS programme_name, u.fullname AS created_by_name " 
             . " {$baseFrom} " 
             . "WHERE {$whereSql} " 
             . "ORDER BY tc.created_at DESC"; 

        $rows = Database::fetchAll($sql, $types, $params); 

        return $rows ?? []; 
    } 

    /** 
     * Get statistics. 
     * 
     * @return array ['total' => int, 'active' => int, 'inactive' => int] 
     */ 
    public static function stats(): array
    { 
        $totalRow = Database::fetchOne("SELECT COUNT(*) AS cnt FROM talent_pool_categories"); 
        $activeRow = Database::fetchOne("SELECT COUNT(*) AS cnt FROM talent_pool_categories WHERE status = 'active'"); 
        $inactiveRow = Database::fetchOne("SELECT COUNT(*) AS cnt FROM talent_pool_categories WHERE status = 'inactive'"); 

        return [ 
            'total' => (int) ($totalRow['cnt'] ?? 0), 
            'active' => (int) ($activeRow['cnt'] ?? 0), 
            'inactive' => (int) ($inactiveRow['cnt'] ?? 0), 
        ]; 
    } 
/* ----------------------------------------------------------- 
       Deactivate 
       ----------------------------------------------------------- */ 

    /** 
     * Soft-delete by deactivating a category. 
     * Does not delete associated candidate membership records. 
     * 
     * @param int $id 
     * @return bool 
     */ 
    public static function deactivate(int $id): bool
    { 
        try { 
            $result = Database::execute( 
                "UPDATE talent_pool_categories " 
                . "SET status = 'inactive', updated_at = NOW() " 
                . "WHERE id = ? AND status = 'active'", 
                'i', 
                [$id] 
            ); 

            return $result !== false; 
        } catch (Throwable $e) { 
            error_log('[TALENT POOL CATEGORY] deactivate: ' . $e->getMessage()); 
            return false; 
        } 
    } 

    /** 
     * Activate a category. 
     * 
     * @param int $id 
     * @return bool 
     */ 
    public static function activate(int $id): bool
    { 
        try { 
            $result = Database::execute( 
                "UPDATE talent_pool_categories " 
                . "SET status = 'active' WHERE id = ?", 
                'i', 
                [$id] 
            ); 

            return $result !== false; 
        } catch (Throwable $e) { 
            error_log('[TALENT POOL CATEGORY] activate: ' . $e->getMessage()); 
            return false; 
        } 
    } 

    /* ----------------------------------------------------------- 
       Get with skills 
       ----------------------------------------------------------- */ 

    /** 
     * Get skills for a category. 
     * 
     * @param int $categoryId 
     * @return array 
     */ 
    public static function getSkills(int $categoryId): array
    { 
        $rows = Database::fetchAll( 
            "SELECT s.* FROM skills s " 
            . " INNER JOIN talent_pool_category_skills tpcs ON tpcs.skill_id = s.id " 
            . " WHERE tpcs.category_id = ?", 
            'i', 
            [$categoryId] 
        ); 

        return $rows ?? []; 
    } 

    /* ----------------------------------------------------------- 
       Set skills 
       ----------------------------------------------------------- */ 

    /** 
     * Set skills for a category (replace existing). 
     * 
     * @param int $categoryId 
     * @param array $skillIds Array of skill IDs 
     * @return bool 
     */ 
    public static function setSkills(int $categoryId, array $skillIds): bool
    { 
        try { 
            Database::beginTransaction(); 

            // Remove existing skill associations 
            Database::execute( 
                "DELETE FROM talent_pool_category_skills WHERE category_id = ?", 
                'i', 
                [$categoryId] 
            ); 

            // Insert new associations 
            if (!empty($skillIds)) { 
                $types = ''; 
                $params = []; 
                $valuesSql = []; 
                foreach ($skillIds as $skillId) { 
                    $skillId = (int) $skillId; 
                    $valuesSql[] = '(?, ?)'; 
                    $types .= 'ii'; 
                    $params[] = $categoryId; 
                    $params[] = $skillId; 
                } 
                Database::execute( 
                    "INSERT INTO talent_pool_category_skills " 
                    . "(category_id, skill_id) " 
                    . "VALUES " . implode(', ', $valuesSql), 
                    $types, 
                    $params 
                ); 
            } 

            Database::commit(); 
            return true; 
        } catch (Throwable $e) { 
            Database::rollback(); 
            error_log('[TALENT POOL CATEGORY] setSkills: ' . $e->getMessage()); 
            return false; 
        } 
    } 
/* ----------------------------------------------------------- 
       Find by ID 
       ----------------------------------------------------------- */ 

    /** 
     * Find a category by ID. 
     * 
     * @param int $id 
     * @return array|null 
     */ 
    public static function find(int $id): ?array
    { 
        $row = Database::fetchOne( 
            "SELECT tc.*, p.name AS programme_name " 
            . " FROM talent_pool_categories tc " 
            . " LEFT JOIN programmes p ON p.id = tc.related_programme_id " 
            . 'WHERE tc.id = ?', 
            'i', 
            [$id] 
        ); 

        return $row; 
    } 

    /* ----------------------------------------------------------- 
       Create 
       ----------------------------------------------------------- */ 

    /** 
     * Create a new talent pool category. 
     * 
     * @param array $data [name, description, category, related_programme_id, status, created_by] 
     * @return int|false New ID on success, false on failure 
     */ 
    public static function create(array $data): bool
    { 
        $name = trim($data['name'] ?? ''); 
        $description = trim($data['description'] ?? ''); 
        $category = trim($data['category'] ?? ''); 
        $relatedProgrammeId = (int) ($data['related_programme_id'] ?? 0); 
        $status = $data['status'] ?? 'active'; 
        $createdBy = (int) ($data['created_by'] ?? 0); 

        // Validate required fields 
        if ($name === '') { 
            return false; 
        } 

        $status = in_array($status, ['active', 'inactive'], true) ? $status : 'active'; 

        try { 
            Database::beginTransaction(); 

            $result = Database::execute( 
                "INSERT INTO talent_pool_categories " 
                . "(name, description, category, related_programme_id, status, created_by) " 
                . "VALUES (?, ?, ?, ?, ?, ?)", 
                'siissi', 
                [$name, $description, $category, $relatedProgrammeId, $status, $createdBy] 
            ); 

            if ($result) { 
                Database::commit(); 
                return true; 
            } 

            Database::rollback(); 
            return false; 
        } catch (Throwable $e) { 
            Database::rollback(); 
            error_log('[TALENT POOL CATEGORY] create: ' . $e->getMessage()); 
            return false; 
        } 
    } 

    /* ----------------------------------------------------------- 
       Update 
       ----------------------------------------------------------- */ 

    /** 
     * Update a talent pool category. 
     * 
     * @param int $id 
     * @param array $data [name, description, category, related_programme_id, status] 
     * @return bool 
     */ 
    public static function update(int $id, array $data): bool
    { 
        $name = trim($data['name'] ?? ''); 
        $description = trim($data['description'] ?? ''); 
        $category = trim($data['category'] ?? ''); 
        $relatedProgrammeId = (int) ($data['related_programme_id'] ?? 0); 
        $status = $data['status'] ?? 'active'; 

        // Validate required fields 
        if ($name === '') { 
            return false; 
        } 

        $status = in_array($status, ['active', 'inactive'], true) ? $status : 'active'; 

        try { 
            Database::beginTransaction(); 

            $result = Database::execute( 
                "UPDATE talent_pool_categories " 
                . "SET name = ?, description = ?, category = ?, " 
                . "related_programme_id = ?, status = ?, updated_at = NOW() " 
                . "WHERE id = ?", 
                'siiisi', 
                [$name, $description, $category, $relatedProgrammeId, $status, $id] 
            ); 

            if ($result) { 
                Database::commit(); 
                return true; 
            } 

            Database::rollback(); 
            return false; 
        } catch (Throwable $e) { 
            Database::rollback(); 
            error_log('[TALENT POOL CATEGORY] update: ' . $e->getMessage()); 
            return false; 
        } 
    } 