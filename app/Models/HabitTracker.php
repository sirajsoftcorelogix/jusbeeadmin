<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class HabitTracker extends Model
{
    protected string $table = 'habit_trackers';

    public function listForUser(int $userId): array
    {
        $statement = $this->db->connection()->prepare(
            "SELECT habit.id, habit.app_user_id, habit.title, habit.description,
                    habit.category_id, category.category_name,
                    habit.added_date_time, habit.updated_date_time
             FROM {$this->table} habit
             INNER JOIN media_categories category
                ON category.category_id = habit.category_id
             WHERE habit.app_user_id = :app_user_id
             ORDER BY habit.added_date_time DESC, habit.id DESC"
        );
        $statement->execute(['app_user_id' => $userId]);

        return $statement->fetchAll();
    }

    public function findForUser(int $id, int $userId): ?array
    {
        $statement = $this->db->connection()->prepare(
            "SELECT habit.id, habit.app_user_id, habit.title, habit.description,
                    habit.category_id, category.category_name,
                    habit.added_date_time, habit.updated_date_time
             FROM {$this->table} habit
             INNER JOIN media_categories category
                ON category.category_id = habit.category_id
             WHERE habit.id = :id AND habit.app_user_id = :app_user_id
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
                (app_user_id, title, description, category_id)
             VALUES
                (:app_user_id, :title, :description, :category_id)"
        );
        $statement->execute([
            'app_user_id' => $userId,
            'title' => $fields['title'],
            'description' => $fields['description'],
            'category_id' => $fields['category_id'],
        ]);

        return (int) $connection->lastInsertId();
    }

    public function updateForUser(int $id, int $userId, array $fields): bool
    {
        $allowed = ['title', 'description', 'category_id'];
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
