<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class MoodSuggestionOccurrence extends Model
{
    protected string $table = 'mood_suggestion_occurrences';

    public function incrementAndGet(int $userId, string $moodId, string $stage): int
    {
        $connection = $this->db->connection();
        $connection->beginTransaction();
        try {
            $connection->prepare(
                "INSERT INTO {$this->table} (app_user_id, mood_id, stage, occurrence_count)
                 VALUES (:app_user_id, :mood_id, :stage, 1)
                 ON DUPLICATE KEY UPDATE occurrence_count = occurrence_count + 1"
            )->execute([
                'app_user_id' => $userId,
                'mood_id' => $moodId,
                'stage' => $stage,
            ]);

            $statement = $connection->prepare(
                "SELECT occurrence_count FROM {$this->table}
                 WHERE app_user_id = :app_user_id AND mood_id = :mood_id AND stage = :stage
                 FOR UPDATE"
            );
            $statement->execute([
                'app_user_id' => $userId,
                'mood_id' => $moodId,
                'stage' => $stage,
            ]);
            $count = (int) $statement->fetchColumn();
            $connection->commit();

            return $count;
        } catch (\Throwable $exception) {
            if ($connection->inTransaction()) {
                $connection->rollBack();
            }
            throw $exception;
        }
    }
}
