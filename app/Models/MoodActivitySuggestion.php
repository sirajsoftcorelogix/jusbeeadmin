<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class MoodActivitySuggestion extends Model
{
    protected string $table = 'mood_activity_suggestions';

    /**
     * @return array<string,array<string,array<string,true>>>
     */
    public function selectedByMood(): array
    {
        $statement = $this->db->connection()->query(
            "SELECT mood_id, category, activity FROM {$this->table}"
        );
        $selected = [];
        foreach ($statement->fetchAll() as $row) {
            $selected[$row['mood_id']][$row['category']][$row['activity']] = true;
        }

        return $selected;
    }

    /**
     * @param array<array{category:string,activity:string}> $activities
     */
    public function replaceForMood(string $moodId, array $activities): void
    {
        $connection = $this->db->connection();
        $connection->beginTransaction();

        try {
            $connection->prepare(
                "DELETE FROM {$this->table} WHERE mood_id = :mood_id"
            )->execute(['mood_id' => $moodId]);

            $insert = $connection->prepare(
                "INSERT INTO {$this->table} (mood_id, category, activity)
                 VALUES (:mood_id, :category, :activity)"
            );
            foreach ($activities as $activity) {
                $insert->execute([
                    'mood_id' => $moodId,
                    'category' => $activity['category'],
                    'activity' => $activity['activity'],
                ]);
            }

            $connection->commit();
        } catch (\Throwable $exception) {
            if ($connection->inTransaction()) {
                $connection->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * @return array<string,array<int,string>>
     */
    public function suggestionsForMood(string $moodId): array
    {
        $statement = $this->db->connection()->prepare(
            "SELECT category, activity FROM {$this->table} WHERE mood_id = :mood_id"
        );
        $statement->execute(['mood_id' => $moodId]);
        $selected = [];
        foreach ($statement->fetchAll() as $row) {
            $selected[$row['category']][$row['activity']] = true;
        }

        $suggestions = [];
        foreach (MoodLog::SUGGESTIONS as $category => $activities) {
            foreach ($activities as $activity) {
                if (isset($selected[$category][$activity])) {
                    $suggestions[$category][] = $activity;
                }
            }
        }

        return $suggestions;
    }
}
