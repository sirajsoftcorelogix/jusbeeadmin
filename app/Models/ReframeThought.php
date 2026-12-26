<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class ReframeThought extends Model
{
    protected string $table = 'reframe_thoughts';

    public function listForUser(int $userId): array
    {
        $statement = $this->db->connection()->prepare(
            "SELECT id, app_user_id, negative_thought, support_evidence,
                    against_evidence, realistic_thought, added_date_time, updated_date_time
             FROM {$this->table}
             WHERE app_user_id = :app_user_id
             ORDER BY added_date_time DESC, id DESC"
        );
        $statement->execute(['app_user_id' => $userId]);

        return $statement->fetchAll();
    }

    public function findForUser(int $id, int $userId): ?array
    {
        $statement = $this->db->connection()->prepare(
            "SELECT id, app_user_id, negative_thought, support_evidence,
                    against_evidence, realistic_thought, added_date_time, updated_date_time
             FROM {$this->table}
             WHERE id = :id AND app_user_id = :app_user_id
             LIMIT 1"
        );
        $statement->execute(['id' => $id, 'app_user_id' => $userId]);
        $entry = $statement->fetch();

        return $entry !== false ? $entry : null;
    }

    public function createForUser(int $userId, array $fields): int
    {
        $connection = $this->db->connection();
        $statement = $connection->prepare(
            "INSERT INTO {$this->table}
                (app_user_id, negative_thought, support_evidence, against_evidence, realistic_thought)
             VALUES
                (:app_user_id, :negative_thought, :support_evidence, :against_evidence, :realistic_thought)"
        );
        $statement->execute([
            'app_user_id' => $userId,
            'negative_thought' => $fields['negative_thought'],
            'support_evidence' => $fields['support_evidence'],
            'against_evidence' => $fields['against_evidence'],
            'realistic_thought' => $fields['realistic_thought'],
        ]);

        return (int) $connection->lastInsertId();
    }

    public function updateForUser(int $id, int $userId, array $fields): bool
    {
        $allowed = ['negative_thought', 'support_evidence', 'against_evidence', 'realistic_thought'];
        $sets = [];
        $parameters = ['id' => $id, 'app_user_id' => $userId];
        foreach ($allowed as $column) {
            if (array_key_exists($column, $fields)) {
                $sets[] = "{$column} = :{$column}";
                $parameters[$column] = $fields[$column];
            }
        }
        if ($sets === []) {
            return false;
        }

        $statement = $this->db->connection()->prepare(
            "UPDATE {$this->table}
             SET " . implode(', ', $sets) . "
             WHERE id = :id AND app_user_id = :app_user_id"
        );
        $statement->execute($parameters);

        return $statement->rowCount() >= 0;
    }

    public function deleteForUser(int $id, int $userId): bool
    {
        $statement = $this->db->connection()->prepare(
            "DELETE FROM {$this->table}
             WHERE id = :id AND app_user_id = :app_user_id"
        );
        $statement->execute(['id' => $id, 'app_user_id' => $userId]);

        return $statement->rowCount() === 1;
    }
}
