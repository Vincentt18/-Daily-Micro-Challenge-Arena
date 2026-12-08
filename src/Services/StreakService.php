<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class StreakService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function recordPlay(int $userId, DateTimeImmutable $playedAt): array
    {
        $playedDate = $playedAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d');
        $statement = $this->pdo->prepare(
            'SELECT current_streak, best_streak, freeze_count, last_played_date
             FROM streaks WHERE user_id = :user_id FOR UPDATE'
        );
        $statement->execute(['user_id' => $userId]);
        $row = $statement->fetch();

        $current = $row === false ? 0 : (int) $row['current_streak'];
        $best = $row === false ? 0 : (int) $row['best_streak'];
        $freezes = $row === false ? 0 : (int) $row['freeze_count'];
        $last = $row === false ? null : $row['last_played_date'];

        if ($last === $playedDate) {
            $current = max(1, $current);
        } else {
            $yesterday = $playedAt->modify('-1 day')->format('Y-m-d');
            $current = $last === $yesterday ? $current + 1 : 1;
        }

        $best = max($best, $current);
        if ($last !== $playedDate && $current > 0 && $current % 7 === 0) {
            $freezes = min(2, $freezes + 1);
        }
        $upsert = $this->pdo->prepare(
            'INSERT INTO streaks
               (user_id, current_streak, best_streak, freeze_count, last_played_date)
             VALUES (:user_id, :current_streak, :best_streak, :freeze_count, :last_played_date)
             ON DUPLICATE KEY UPDATE
               current_streak = VALUES(current_streak),
               best_streak = VALUES(best_streak),
               freeze_count = VALUES(freeze_count),
               last_played_date = VALUES(last_played_date)'
        );
        $upsert->execute([
            'user_id' => $userId,
            'current_streak' => $current,
            'best_streak' => $best,
            'freeze_count' => $freezes,
            'last_played_date' => $playedDate,
        ]);

        return [
            'current_streak' => $current,
            'best_streak' => $best,
            'freeze_count' => $freezes,
        ];
    }

    public static function effectiveCurrentStreak(array $row, DateTimeImmutable $now): int
    {
        $lastPlayed = $row['last_played_date'] ?? null;
        if (!is_string($lastPlayed) || $lastPlayed === '') {
            return 0;
        }

        $utcNow = $now->setTimezone(new DateTimeZone('UTC'));
        $today = $utcNow->format('Y-m-d');
        $yesterday = $utcNow->modify('-1 day')->format('Y-m-d');
        if ($lastPlayed !== $today && $lastPlayed !== $yesterday) {
            return 0;
        }
        return (int) ($row['current_streak'] ?? 0);
    }
}
