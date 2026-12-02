<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

class AppUserIdentity extends Model
{
    protected string $table = 'ju_app_user_identities';

    public function findUser(string $provider, string $subject): ?array
    {
        $statement = $this->db->connection()->prepare(
            "SELECT users.*
             FROM {$this->table} AS identities
             INNER JOIN ju_app_users AS users ON users.id = identities.user_id
             WHERE identities.provider = :provider AND identities.provider_subject = :subject
             LIMIT 1"
        );
        $statement->execute(['provider' => $provider, 'subject' => $subject]);
        $user = $statement->fetch();

        return $user !== false ? $user : null;
    }

    public function link(int $userId, string $provider, string $subject): void
    {
        $this->db->connection()->prepare(
            "INSERT INTO {$this->table} (user_id, provider, provider_subject)
             VALUES (:user_id, :provider, :subject)"
        )->execute([
            'user_id' => $userId,
            'provider' => $provider,
            'subject' => $subject,
        ]);
    }
}
