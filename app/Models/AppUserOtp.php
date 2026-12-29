<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use Throwable;

class AppUserOtp extends Model
{
    protected string $table = 'ju_app_user_otps';

    public const TTL_MINUTES = 10;
    public const TEST_OTP = '1234';
    private const MAX_ATTEMPTS = 5;

    /** Stores only a hash and returns the generated four-digit code. */
    public function issue(string $identifierType, string $identifier): string
    {
        $testing = in_array((string) config('app.env'), ['local', 'development', 'testing'], true);
        $otp = $testing ? self::TEST_OTP : (string) random_int(1000, 9999);
        $expiresAt = date('Y-m-d H:i:s', time() + self::TTL_MINUTES * 60);
        $this->db->connection()->prepare(
            "INSERT INTO {$this->table} (identifier_type, identifier_value, code_hash, expires_at, attempts)
             VALUES (:identifier_type, :identifier_value, :code_hash, :expires_at, 0)
             ON DUPLICATE KEY UPDATE
                code_hash = VALUES(code_hash),
                expires_at = VALUES(expires_at),
                attempts = 0,
                created_at = CURRENT_TIMESTAMP"
        )->execute([
            'identifier_type' => $identifierType,
            'identifier_value' => $identifier,
            'code_hash' => hash('sha256', $otp),
            'expires_at' => $expiresAt,
        ]);

        return $otp;
    }

    public function discard(string $identifierType, string $identifier): void
    {
        $this->db->connection()->prepare(
            "DELETE FROM {$this->table}
             WHERE identifier_type = :identifier_type AND identifier_value = :identifier_value"
        )->execute([
            'identifier_type' => $identifierType,
            'identifier_value' => $identifier,
        ]);
    }

    /** Checks an OTP without consuming it, for an unregistered identifier's registration handoff. */
    public function matches(string $identifierType, string $identifier, string $otp): bool
    {
        return $this->check($identifierType, $identifier, $otp, false);
    }

    /** Atomically consumes a valid OTP; invalid attempts are counted and capped. */
    public function consume(string $identifierType, string $identifier, string $otp): bool
    {
        return $this->check($identifierType, $identifier, $otp, true);
    }

    private function check(string $identifierType, string $identifier, string $otp, bool $consume): bool
    {
        $connection = $this->db->connection();
        $connection->beginTransaction();
        try {
            $statement = $connection->prepare(
                "SELECT code_hash, expires_at, attempts
                 FROM {$this->table}
                 WHERE identifier_type = :identifier_type AND identifier_value = :identifier_value
                 LIMIT 1 FOR UPDATE"
            );
            $statement->execute([
                'identifier_type' => $identifierType,
                'identifier_value' => $identifier,
            ]);
            $challenge = $statement->fetch();

            if ($challenge === false) {
                $connection->commit();
                return false;
            }

            $attempts = (int) $challenge['attempts'];
            $valid = $attempts < self::MAX_ATTEMPTS
                && strtotime((string) $challenge['expires_at']) > time()
                && hash_equals((string) $challenge['code_hash'], hash('sha256', $otp));
            if ($valid && $consume) {
                $delete = $connection->prepare(
                    "DELETE FROM {$this->table}
                     WHERE identifier_type = :identifier_type AND identifier_value = :identifier_value"
                );
                $delete->execute([
                    'identifier_type' => $identifierType,
                    'identifier_value' => $identifier,
                ]);
            } elseif (!$valid && ($attempts + 1 >= self::MAX_ATTEMPTS || strtotime((string) $challenge['expires_at']) <= time())) {
                $delete = $connection->prepare(
                    "DELETE FROM {$this->table}
                     WHERE identifier_type = :identifier_type AND identifier_value = :identifier_value"
                );
                $delete->execute([
                    'identifier_type' => $identifierType,
                    'identifier_value' => $identifier,
                ]);
            } elseif (!$valid) {
                $update = $connection->prepare(
                    "UPDATE {$this->table} SET attempts = attempts + 1
                     WHERE identifier_type = :identifier_type AND identifier_value = :identifier_value"
                );
                $update->execute([
                    'identifier_type' => $identifierType,
                    'identifier_value' => $identifier,
                ]);
            }

            $connection->commit();
            return $valid;
        } catch (Throwable $exception) {
            if ($connection->inTransaction()) {
                $connection->rollBack();
            }
            throw $exception;
        }
    }
}
