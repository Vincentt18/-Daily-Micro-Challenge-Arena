<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

final class ScoringEngine
{
    public const MAX_SPEED_BONUS = 300;
    public const STREAK_BONUS_PER_DAY = 25;
    public const MAX_STREAK_BONUS = 250;
    public const GRACE_SECONDS = 3;

    public function calculate(
        int $basePoints,
        float $accuracy,
        int $timeLimitSeconds,
        int $timeTakenSeconds,
        int $currentStreak,
        bool $timedOut = false
    ): int {
        if ($basePoints < 0) {
            throw new InvalidArgumentException('Base points cannot be negative.');
        }
        if ($accuracy < 0.0 || $accuracy > 1.0) {
            throw new InvalidArgumentException('Accuracy must be between 0 and 1.');
        }
        if ($timeLimitSeconds <= 0) {
            throw new InvalidArgumentException('Time limit must be positive.');
        }
        if ($timeTakenSeconds < 0) {
            throw new InvalidArgumentException('Time taken cannot be negative.');
        }
        if ($currentStreak < 0) {
            throw new InvalidArgumentException('Streak cannot be negative.');
        }

        $accuracyPoints = (int) round($basePoints * $accuracy);
        $speedBonus = 0;

        if ($accuracy > 0.0) {
            $effectiveTaken = min($timeTakenSeconds, $timeLimitSeconds);
            $remainingRatio = ($timeLimitSeconds - $effectiveTaken) / $timeLimitSeconds;
            $speedBonus = (int) round(self::MAX_SPEED_BONUS * max(0.0, $remainingRatio));
        }

        $streakBonus = $timedOut ? 0 : (int) min(
            self::MAX_STREAK_BONUS,
            max(0, $currentStreak - 1) * self::STREAK_BONUS_PER_DAY
        );

        return $accuracyPoints + $speedBonus + $streakBonus;
    }

    public function validateAttemptTiming(
        string $startedAt,
        string $submittedAt,
        int $timeLimitSeconds,
        \DateTimeZone $timezone
    ): int {
        try {
            $started = new \DateTimeImmutable($startedAt, $timezone);
            $submitted = new \DateTimeImmutable($submittedAt, $timezone);
        } catch (\Exception $exception) {
            throw new InvalidArgumentException('Invalid attempt timestamp.');
        }

        $elapsed = $submitted->getTimestamp() - $started->getTimestamp();
        if ($elapsed < 0) {
            throw new InvalidArgumentException('Submission cannot precede the start time.');
        }
        if ($elapsed > $timeLimitSeconds + self::GRACE_SECONDS) {
            throw new InvalidArgumentException('Submission exceeded the challenge time limit.');
        }

        return $elapsed;
    }
}
