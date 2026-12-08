<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

final class AccountTokenService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function issue(int $userId, string $purpose, int $ttlSeconds): string
    {
        if ($userId < 1 || !in_array($purpose, ['verify_email', 'password_reset'], true) || $ttlSeconds < 1) {
            throw new \InvalidArgumentException('Token parameters are invalid.');
        }
        $token = bin2hex(random_bytes(32));
        $expiresAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->modify('+' . $ttlSeconds . ' seconds')
            ->format('Y-m-d H:i:s.v');

        $this->pdo->beginTransaction();
        try {
            $expire = $this->pdo->prepare(
                'UPDATE account_tokens SET consumed_at=UTC_TIMESTAMP(3)
                 WHERE user_id=:user_id AND purpose=:purpose AND consumed_at IS NULL'
            );
            $expire->execute(['user_id' => $userId, 'purpose' => $purpose]);
            $insert = $this->pdo->prepare(
                'INSERT INTO account_tokens (user_id,purpose,token_hash,expires_at)
                 VALUES (:user_id,:purpose,:token_hash,:expires_at)'
            );
            $insert->execute([
                'user_id' => $userId,
                'purpose' => $purpose,
                'token_hash' => hash('sha256', $token),
                'expires_at' => $expiresAt,
            ]);
            $this->pdo->commit();
            return $token;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function verifyEmail(string $token): ?int
    {
        return $this->consume($token, 'verify_email', function (int $userId): void {
            $update = $this->pdo->prepare(
                'UPDATE users SET email_verified_at=COALESCE(email_verified_at,UTC_TIMESTAMP(3))
                 WHERE id=:user_id'
            );
            $update->execute(['user_id' => $userId]);
        });
    }

    public function resetPassword(string $token, string $passwordHash): ?int
    {
        return $this->consume($token, 'password_reset', function (int $userId) use ($passwordHash): void {
            $update = $this->pdo->prepare(
                'UPDATE users SET password_hash=:password_hash,updated_at=UTC_TIMESTAMP(3)
                 WHERE id=:user_id AND is_banned=0'
            );
            $update->execute(['password_hash' => $passwordHash, 'user_id' => $userId]);
            if ($update->rowCount() !== 1) {
                throw new \RuntimeException('Password reset account is unavailable.');
            }
        });
    }

    private function consume(string $token, string $purpose, callable $updateUser): ?int
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        $this->pdo->beginTransaction();
        try {
            $lookup = $this->pdo->prepare(
                'SELECT id,user_id FROM account_tokens
                 WHERE token_hash=:token_hash AND purpose=:purpose
                   AND consumed_at IS NULL AND expires_at>UTC_TIMESTAMP(3)
                 LIMIT 1 FOR UPDATE'
            );
            $lookup->execute([
                'token_hash' => hash('sha256', $token),
                'purpose' => $purpose,
            ]);
            $row = $lookup->fetch();
            if ($row === false) {
                $this->pdo->rollBack();
                return null;
            }
            $userId = (int) $row['user_id'];
            $updateUser($userId);
            $consume = $this->pdo->prepare(
                'UPDATE account_tokens SET consumed_at=UTC_TIMESTAMP(3)
                 WHERE user_id=:user_id AND purpose=:purpose AND consumed_at IS NULL'
            );
            $consume->execute(['user_id' => $userId, 'purpose' => $purpose]);
            $this->pdo->commit();
            return $userId;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }
}
