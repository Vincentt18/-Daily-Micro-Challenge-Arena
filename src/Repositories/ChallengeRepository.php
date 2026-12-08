<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;
use RuntimeException;

final class ChallengeRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function findForDate(string $date): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT * FROM challenges WHERE publish_date = :date AND is_active = 1 LIMIT 1'
        );
        $statement->execute(['date' => $date]);
        $challenge = $statement->fetch();
        if ($challenge !== false ||
            $date !== (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d')) {
            return $challenge === false ? null : $challenge;
        }

        $lockName = 'daily_challenge_promotion_' . $date;
        $lock = $this->pdo->prepare('SELECT GET_LOCK(:lock_name,5)');
        $lock->execute(['lock_name' => $lockName]);
        if ((int) $lock->fetchColumn() !== 1) {
            throw new RuntimeException('Could not lock daily challenge promotion.');
        }

        try {
            $statement->execute(['date' => $date]);
            $challenge = $statement->fetch();
            if ($challenge !== false) {
                return $challenge;
            }

            $this->pdo->beginTransaction();
            $reserve = $this->pdo->prepare(
                'SELECT id FROM challenges
                 WHERE reserve_pool=1 AND is_active=1 AND publish_date<:date
                 ORDER BY id LIMIT 1 FOR UPDATE'
            );
            $reserve->execute(['date' => $date]);
            $reserveRow = $reserve->fetch();
            if ($reserveRow === false) {
                $this->pdo->commit();
                return null;
            }

            $promote = $this->pdo->prepare(
                'UPDATE challenges SET publish_date=:date,reserve_pool=0
                 WHERE id=:id AND reserve_pool=1 AND publish_date<:date'
            );
            $promote->execute(['date' => $date, 'id' => (int) $reserveRow['id']]);
            if ($promote->rowCount() !== 1) {
                throw new RuntimeException('Reserve challenge could not be promoted.');
            }
            $this->pdo->commit();
            $statement->execute(['date' => $date]);
            $challenge = $statement->fetch();
        } catch (\PDOException $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            if ($exception->getCode() === '23000') {
                $statement->execute(['date' => $date]);
                $challenge = $statement->fetch();
                if ($challenge !== false) {
                    return $challenge;
                }
            }
            throw $exception;
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        } finally {
            $release = $this->pdo->prepare('SELECT RELEASE_LOCK(:lock_name)');
            $release->execute(['lock_name' => $lockName]);
        }

        return $challenge === false ? null : $challenge;
    }

    public function findById(int $id): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM challenges WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $id]);
        $challenge = $statement->fetch();
        return $challenge === false ? null : $challenge;
    }
}
