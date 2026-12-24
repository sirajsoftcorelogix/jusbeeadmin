<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class JournalLog extends Model
{
    protected string $table = 'journal_log';

    public const TYPES = ['journal', 'graditude', 'dialy_dream', 'worry_tree'];

    public function listForUser(int $userId, string $type): array
    {
        $statement = $this->db->connection()->prepare(
            "SELECT id, type, app_user_id, title, description, favorite, added_date_time
             FROM {$this->table}
             WHERE app_user_id = :app_user_id AND type = :type
             ORDER BY added_date_time DESC, id DESC"
        );
        $statement->execute(['app_user_id' => $userId, 'type' => $type]);

        return $statement->fetchAll();
    }

    public function createForUser(
        int $userId,
        string $type,
        string $title,
        string $description,
        bool $favorite
    ): int {
        $connection = $this->db->connection();
        $statement = $connection->prepare(
            "INSERT INTO {$this->table} (type, app_user_id, title, description, favorite)
             VALUES (:type, :app_user_id, :title, :description, :favorite)"
        );
        $statement->execute([
            'type' => $type,
            'app_user_id' => $userId,
            'title' => $title,
            'description' => $description,
            'favorite' => $favorite ? 1 : 0,
        ]);

        return (int) $connection->lastInsertId();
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

    /** @return array{streak_days:int,meditation_minutes:int,journal_entries_count:int,habits_completed_count:int} */
    public function statsForUser(int $userId): array
    {
        $connection = $this->db->connection();
        $count = $connection->prepare(
            "SELECT COUNT(*) FROM {$this->table}
             WHERE app_user_id = :app_user_id"
        );
        $count->execute(['app_user_id' => $userId]);

        $dates = $connection->prepare(
            "SELECT DISTINCT DATE(added_date_time) AS entry_date
             FROM {$this->table}
             WHERE app_user_id = :app_user_id
             ORDER BY entry_date DESC"
        );
        $dates->execute(['app_user_id' => $userId]);

        $today = new \DateTimeImmutable('today');
        $expectedDate = $today;
        $streakDays = 0;
        foreach ($dates->fetchAll(\PDO::FETCH_COLUMN) as $entryDate) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $entryDate);
            if ($date === false) {
                throw new \RuntimeException('A journal entry has an invalid date.');
            }

            if ($streakDays === 0 && $date == $today->modify('-1 day')) {
                $expectedDate = $date;
            }
            if ($date != $expectedDate) {
                break;
            }

            $streakDays++;
            $expectedDate = $expectedDate->modify('-1 day');
        }

        return [
            'streak_days' => $streakDays,
            'meditation_minutes' => 0,
            'journal_entries_count' => (int) $count->fetchColumn(),
            'habits_completed_count' => 0,
        ];
    }
}
