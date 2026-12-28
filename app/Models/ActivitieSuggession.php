<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class ActivitieSuggession extends Model
{
    protected string $table = 'activitie_suggessions';

    public function all(): array
    {
        $statement = $this->db->connection()->query(
            "SELECT id, category, activity, target_url FROM {$this->table}
             ORDER BY category, activity, id"
        );

        return $statement->fetchAll();
    }

    public function exists(int $id): bool
    {
        $statement = $this->db->connection()->prepare(
            "SELECT COUNT(*) FROM {$this->table} WHERE id = :id"
        );
        $statement->execute(['id' => $id]);

        return (int) $statement->fetchColumn() > 0;
    }
}
