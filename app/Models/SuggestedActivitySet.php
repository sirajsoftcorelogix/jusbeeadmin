<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class SuggestedActivitySet extends Model
{
    protected string $table = 'suggested_activity_sets';

    public function listForAdmin(?string $moodId = null, ?string $stage = null): array
    {
        $where = [];
        $parameters = [];
        if ($moodId !== null) {
            $where[] = 'sets.mood_id = :mood_id';
            $parameters['mood_id'] = $moodId;
        }
        if ($stage !== null) {
            $where[] = 'sets.stage = :stage';
            $parameters['stage'] = $stage;
        }

        $sql = "SELECT sets.*, activity1.category AS activity1_category,
                       activity1.activity AS activity1_activity,
                       activity1.target_url AS activity1_target_url,
                       activity2.category AS activity2_category,
                       activity2.activity AS activity2_activity,
                       activity2.target_url AS activity2_target_url,
                       activity3.category AS activity3_category,
                       activity3.activity AS activity3_activity,
                       activity3.target_url AS activity3_target_url
                FROM {$this->table} sets
                INNER JOIN activitie_suggessions activity1 ON activity1.id = sets.activity1_id
                INNER JOIN activitie_suggessions activity2 ON activity2.id = sets.activity2_id
                INNER JOIN activitie_suggessions activity3 ON activity3.id = sets.activity3_id";
        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY sets.mood_id, sets.stage, sets.sequence, sets.id';

        $statement = $this->db->connection()->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchAll();
    }

    public function activeForMoodStage(string $moodId, string $stage): array
    {
        $statement = $this->db->connection()->prepare(
            "SELECT sets.*, activity1.category AS activity1_category,
                    activity1.activity AS activity1_activity,
                    activity1.target_url AS activity1_target_url,
                    activity2.category AS activity2_category,
                    activity2.activity AS activity2_activity,
                    activity2.target_url AS activity2_target_url,
                    activity3.category AS activity3_category,
                    activity3.activity AS activity3_activity,
                    activity3.target_url AS activity3_target_url
             FROM {$this->table} sets
             INNER JOIN activitie_suggessions activity1 ON activity1.id = sets.activity1_id
             INNER JOIN activitie_suggessions activity2 ON activity2.id = sets.activity2_id
             INNER JOIN activitie_suggessions activity3 ON activity3.id = sets.activity3_id
             WHERE sets.mood_id = :mood_id
               AND sets.stage = :stage
               AND sets.is_active = 1
             ORDER BY sets.sequence, sets.id"
        );
        $statement->execute(['mood_id' => $moodId, 'stage' => $stage]);

        return $statement->fetchAll();
    }

    public function create(array $fields): int
    {
        $connection = $this->db->connection();
        $statement = $connection->prepare(
            "INSERT INTO {$this->table}
                (set_id, mood_id, stage, sequence, activity1_id, activity2_id,
                 activity3_id, is_active)
             VALUES
                (:set_id, :mood_id, :stage, :sequence, :activity1_id, :activity2_id,
                 :activity3_id, :is_active)"
        );
        $statement->execute($fields);

        return (int) $connection->lastInsertId();
    }

    public function update(int $id, array $fields): void
    {
        $statement = $this->db->connection()->prepare(
            "UPDATE {$this->table}
             SET set_id = :set_id, mood_id = :mood_id, stage = :stage,
                 sequence = :sequence, activity1_id = :activity1_id,
                 activity2_id = :activity2_id, activity3_id = :activity3_id,
                 is_active = :is_active
             WHERE id = :id"
        );
        $statement->execute($fields + ['id' => $id]);
    }

    public function duplicate(int $id): int
    {
        $connection = $this->db->connection();
        $connection->beginTransaction();
        try {
            $statement = $connection->prepare(
                "SELECT * FROM {$this->table} WHERE id = :id LIMIT 1 FOR UPDATE"
            );
            $statement->execute(['id' => $id]);
            $source = $statement->fetch();
            if ($source === false) {
                throw new \RuntimeException('Suggested activity set not found.');
            }

            $sequence = (int) $source['sequence'];
            $setId = (string) $source['set_id'] . '-copy';
            $suffix = 2;
            while ($this->setIdExistsInConnection($connection, $source['mood_id'], $source['stage'], $setId)) {
                $setId = (string) $source['set_id'] . '-copy-' . $suffix;
                $suffix++;
            }

            $insert = $connection->prepare(
                "INSERT INTO {$this->table}
                    (set_id, mood_id, stage, sequence, activity1_id, activity2_id,
                     activity3_id, is_active)
                 VALUES
                    (:set_id, :mood_id, :stage, :sequence, :activity1_id, :activity2_id,
                     :activity3_id, :is_active)"
            );
            $insert->execute([
                'set_id' => $setId,
                'mood_id' => $source['mood_id'],
                'stage' => $source['stage'],
                'sequence' => $sequence + 1,
                'activity1_id' => $source['activity1_id'],
                'activity2_id' => $source['activity2_id'],
                'activity3_id' => $source['activity3_id'],
                'is_active' => $source['is_active'],
            ]);
            $newId = (int) $connection->lastInsertId();
            $connection->commit();

            return $newId;
        } catch (\Throwable $exception) {
            if ($connection->inTransaction()) {
                $connection->rollBack();
            }
            throw $exception;
        }
    }

    public function reorder(array $orderedIds): void
    {
        $connection = $this->db->connection();
        $connection->beginTransaction();
        try {
            $update = $connection->prepare(
                "UPDATE {$this->table} SET sequence = :sequence WHERE id = :id"
            );
            foreach (array_values($orderedIds) as $index => $id) {
                $update->execute(['sequence' => $index, 'id' => $id]);
            }
            $connection->commit();
        } catch (\Throwable $exception) {
            if ($connection->inTransaction()) {
                $connection->rollBack();
            }
            throw $exception;
        }
    }

    public function delete(int $id): void
    {
        $this->db->connection()->prepare(
            "DELETE FROM {$this->table} WHERE id = :id"
        )->execute(['id' => $id]);
    }

    public function setIdExists(
        string $moodId,
        string $stage,
        string $setId,
        ?int $excludeId = null
    ): bool {
        $sql = "SELECT COUNT(*) FROM {$this->table}
                WHERE mood_id = :mood_id AND stage = :stage AND set_id = :set_id";
        $parameters = ['mood_id' => $moodId, 'stage' => $stage, 'set_id' => $setId];
        if ($excludeId !== null) {
            $sql .= ' AND id != :exclude_id';
            $parameters['exclude_id'] = $excludeId;
        }
        $statement = $this->db->connection()->prepare($sql);
        $statement->execute($parameters);

        return (int) $statement->fetchColumn() > 0;
    }

    private function setIdExistsInConnection(\PDO $connection, string $moodId, string $stage, string $setId): bool
    {
        $statement = $connection->prepare(
            "SELECT COUNT(*) FROM {$this->table}
             WHERE mood_id = :mood_id AND stage = :stage AND set_id = :set_id"
        );
        $statement->execute(['mood_id' => $moodId, 'stage' => $stage, 'set_id' => $setId]);

        return (int) $statement->fetchColumn() > 0;
    }
}
