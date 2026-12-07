<?php
/** Candidate-owned application tracker data access. */
class CandidateApplicationTracker
{
    public static function activities(int $candidateId, int $applicationId): array
    {
        return Database::fetchAll(
            "SELECT id, activity_type, title, description, due_at, status, completed_at, created_at
             FROM candidate_application_activities
             WHERE candidate_id = ? AND application_id = ?
             ORDER BY CASE WHEN status = 'open' THEN 0 ELSE 1 END, due_at IS NULL, due_at ASC, created_at DESC",
            'ii', [$candidateId, $applicationId]
        );
    }

    public static function createActivity(int $candidateId, int $applicationId, string $title, string $description, ?string $dueAt): int
    {
        $app = Database::fetchOne('SELECT id FROM applications WHERE id = ? AND candidate_id = ? LIMIT 1', 'ii', [$applicationId, $candidateId]);
        if (!$app) { throw new RuntimeException('Application not found.'); }
        Database::execute(
            "INSERT INTO candidate_application_activities (candidate_id, application_id, activity_type, title, description, due_at, status, created_at)
             VALUES (?, ?, 'reminder', ?, ?, ?, 'open', NOW())",
            'iisss', [$candidateId, $applicationId, $title, $description !== '' ? $description : null, $dueAt]
        );
        return Database::lastInsertId();
    }

    public static function updateActivity(int $candidateId, int $activityId, string $status): bool
    {
        if (!in_array($status, ['open', 'completed', 'cancelled'], true)) { return false; }
        Database::execute(
            "UPDATE candidate_application_activities SET status = ?, completed_at = IF(? = 'completed', NOW(), NULL), updated_at = NOW()
             WHERE id = ? AND candidate_id = ?",
            'ssii', [$status, $status, $activityId, $candidateId]
        );
        return true;
    }

    public static function history(int $applicationId): array
    {
        try {
            return Database::fetchAll(
                "SELECT previous_status, new_status, change_reason, created_at
                 FROM application_status_history WHERE application_id = ? ORDER BY created_at DESC, id DESC",
                'i', [$applicationId]
            );
        } catch (Throwable $e) { return []; }
    }
}
