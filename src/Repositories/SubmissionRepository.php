<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class SubmissionRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function start(int $userId, int $challengeId, string $startedAt): array
    {
        $this->pdo->beginTransaction();
        try {
            $challenge = $this->pdo->prepare(
                'SELECT id FROM challenges WHERE id=:challenge_id FOR UPDATE'
            );
            $challenge->execute(['challenge_id' => $challengeId]);
            if ($challenge->fetchColumn() === false) {
                throw new \RuntimeException('Challenge not found.');
            }

            $statement = $this->pdo->prepare(
                'SELECT id, started_at, submitted_at FROM submissions
                 WHERE user_id = :user_id AND challenge_id = :challenge_id
                 FOR UPDATE'
            );
            $statement->execute(['user_id' => $userId, 'challenge_id' => $challengeId]);
            $existing = $statement->fetch();

            if ($existing !== false) {
                $this->pdo->commit();
                return $existing;
            }

            $insert = $this->pdo->prepare(
                'INSERT INTO submissions (user_id, challenge_id, started_at)
                 VALUES (:user_id, :challenge_id, :started_at)'
            );
            $insert->execute([
                'user_id' => $userId,
                'challenge_id' => $challengeId,
                'started_at' => $startedAt,
            ]);
            $id = (int) $this->pdo->lastInsertId();
            $this->pdo->commit();
            return ['id' => $id, 'started_at' => $startedAt, 'submitted_at' => null];
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    public function findAttempt(int $userId, int $challengeId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT * FROM submissions
             WHERE user_id = :user_id AND challenge_id = :challenge_id LIMIT 1'
        );
        $statement->execute(['user_id' => $userId, 'challenge_id' => $challengeId]);
        $attempt = $statement->fetch();
        return $attempt === false ? null : $attempt;
    }

    public function submit(
        int $attemptId,
        array $answer,
        string $submittedAt,
        float $accuracy,
        int $score
    ): void {
        $statement = $this->pdo->prepare(
            'UPDATE submissions
             SET user_answer = :answer, submitted_at = :submitted_at,
                 accuracy = :accuracy, score = :score
             WHERE id = :id AND submitted_at IS NULL'
        );
        $statement->execute([
            'answer' => json_encode($answer, JSON_UNESCAPED_SLASHES),
            'submitted_at' => $submittedAt,
            'accuracy' => $accuracy,
            'score' => $score,
            'id' => $attemptId,
        ]);
        if ($statement->rowCount() !== 1) {
            throw new \RuntimeException('This attempt has already been submitted.');
        }
    }

    public function dailyRank(int $challengeId, int $userId): ?array
    {
        $sql = <<<'SQL'
            WITH ranked AS (
              SELECT s.user_id, s.score, s.submitted_at,
                     RANK() OVER (ORDER BY score DESC, submitted_at ASC) AS rank_position
              FROM submissions s
              JOIN users u ON u.id = s.user_id
              WHERE s.challenge_id = :challenge_id
                AND s.submitted_at IS NOT NULL
                AND s.is_flagged = 0
                AND u.is_banned = 0
                AND (
                  u.privacy_mode = "public"
                  OR u.id = :viewer_id
                  OR (
                    u.privacy_mode = "friends"
                    AND EXISTS (
                      SELECT 1 FROM friendships f
                      WHERE f.status = "accepted"
                        AND (
                          (f.requester_id = u.id AND f.addressee_id = :viewer_friend_requester)
                          OR (f.addressee_id = u.id AND f.requester_id = :viewer_friend_addressee)
                        )
                    )
                  )
                )
            )
            SELECT rank_position, score, submitted_at
            FROM ranked
            WHERE user_id = :user_id
            LIMIT 1
SQL;
        $statement = $this->pdo->prepare($sql);
        $statement->execute([
            'challenge_id' => $challengeId,
            'viewer_id' => $userId,
            'viewer_friend_requester' => $userId,
            'viewer_friend_addressee' => $userId,
            'user_id' => $userId,
        ]);
        $row = $statement->fetch();
        return $row === false ? null : $row;
    }
}
