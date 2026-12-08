<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

final class AntiCheatService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function flagReason(
        int $userId,
        int $challengeId,
        string $challengeType,
        int $elapsedSeconds,
        float $accuracy
    ): ?string {
        if ($accuracy <= 0.0 || $elapsedSeconds < 0) {
            return null;
        }
        if ($elapsedSeconds < 1) {
            return 'Correct answer submitted in under one second';
        }

        $threshold = self::rapidSolveThreshold($challengeType);
        if ($threshold === 0 || $elapsedSeconds >= $threshold) {
            return null;
        }

        $previousSolves = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM submissions s
             JOIN challenges c ON c.id=s.challenge_id
             WHERE s.user_id=:user_id
               AND s.challenge_id<>:challenge_id
               AND s.submitted_at IS NOT NULL
               AND s.accuracy>0
               AND s.is_flagged=0
               AND c.type=:challenge_type
               AND TIMESTAMPDIFF(SECOND,s.started_at,s.submitted_at)<:time_threshold
               AND s.submitted_at>=UTC_TIMESTAMP(3)-INTERVAL 30 DAY'
        );
        $previousSolves->execute([
            'user_id' => $userId,
            'challenge_id' => $challengeId,
            'challenge_type' => $challengeType,
            'time_threshold' => $threshold,
        ]);
        if ((int) $previousSolves->fetchColumn() < 2) {
            return null;
        }

        return 'Repeated correct solves below the review-time threshold';
    }

    public static function rapidSolveThreshold(string $challengeType): int
    {
        return match ($challengeType) {
            'mcq' => 3,
            'short_answer', 'math' => 5,
            'code' => 10,
            default => 0,
        };
    }
}
