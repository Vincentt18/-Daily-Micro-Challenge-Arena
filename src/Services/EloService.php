<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use PDO;

final class EloService
{
    public const K_FACTOR = 32;
    private const DIFFICULTY_MULTIPLIERS = [
        'easy' => 0.75,
        'medium' => 1.0,
        'hard' => 1.25,
    ];

    public function expectedScore(int $rating, int $opponentRating): float
    {
        return 1.0 / (1.0 + pow(10.0, ($opponentRating - $rating) / 400.0));
    }

    public function updateRating(int $rating, int $opponentRating, float $actualScore): int
    {
        if ($actualScore < 0.0 || $actualScore > 1.0) {
            throw new InvalidArgumentException('Actual Elo score must be between 0 and 1.');
        }
        return $this->applyChange($rating, $opponentRating, $actualScore, self::K_FACTOR);
    }

    public function calculateChallengeRatings(array $results, string $difficulty): array
    {
        if (!isset(self::DIFFICULTY_MULTIPLIERS[$difficulty])) {
            throw new InvalidArgumentException('Unknown challenge difficulty.');
        }

        $normalized = [];
        $totalRating = 0;
        foreach ($results as $result) {
            $userId = (int) ($result['user_id'] ?? 0);
            $rating = (int) ($result['rating'] ?? -1);
            $accuracy = (float) ($result['accuracy'] ?? -1.0);
            if ($userId < 1 || $rating < 100 || $accuracy < 0.0 || $accuracy > 1.0 ||
                isset($normalized[$userId])) {
                throw new InvalidArgumentException('Challenge rating results are invalid.');
            }
            $normalized[$userId] = ['rating' => $rating, 'accuracy' => $accuracy];
            $totalRating += $rating;
        }

        if (count($normalized) < 2) {
            return array_map(
                static fn(array $result): int => $result['rating'],
                $normalized
            );
        }

        $ratings = [];
        $kFactor = self::K_FACTOR * self::DIFFICULTY_MULTIPLIERS[$difficulty];
        foreach ($normalized as $userId => $result) {
            $opponentRating = (int) round(
                ($totalRating - $result['rating']) / (count($normalized) - 1)
            );
            $ratings[$userId] = $this->applyChange(
                $result['rating'],
                $opponentRating,
                $result['accuracy'],
                $kFactor
            );
        }
        return $ratings;
    }

    public function applyChallenge(PDO $pdo, int $challengeId, string $difficulty): int
    {
        $lock = $pdo->prepare(
            'SELECT elo_rating_applied_at FROM challenges WHERE id=:challenge_id FOR UPDATE'
        );
        $lock->execute(['challenge_id' => $challengeId]);
        $challenge = $lock->fetch();
        if ($challenge === false) {
            throw new InvalidArgumentException('Challenge not found.');
        }
        if ($challenge['elo_rating_applied_at'] !== null) {
            return 0;
        }

        $statement = $pdo->prepare(
            'SELECT s.user_id,s.accuracy,u.elo_rating
             FROM submissions s
             JOIN users u ON u.id=s.user_id
             WHERE s.challenge_id=:challenge_id
               AND s.submitted_at IS NOT NULL
               AND s.is_flagged=0
               AND u.is_banned=0'
        );
        $statement->execute(['challenge_id' => $challengeId]);
        $results = array_map(
            static fn(array $row): array => [
                'user_id' => (int) $row['user_id'],
                'rating' => (int) $row['elo_rating'],
                'accuracy' => (float) $row['accuracy'],
            ],
            $statement->fetchAll()
        );
        $updatedRatings = $this->calculateChallengeRatings($results, $difficulty);

        $updateUser = $pdo->prepare('UPDATE users SET elo_rating=:rating WHERE id=:user_id');
        $history = $pdo->prepare(
            'INSERT INTO elo_history (season_id,user_id,rating,reason)
             VALUES (
               (SELECT id FROM seasons WHERE is_active=1 ORDER BY id DESC LIMIT 1),
               :user_id,:rating,:reason
             )'
        );
        foreach ($updatedRatings as $userId => $rating) {
            $updateUser->execute(['rating' => $rating, 'user_id' => $userId]);
            $history->execute([
                'user_id' => $userId,
                'rating' => $rating,
                'reason' => 'Daily challenge result (' . $difficulty . ')',
            ]);
        }

        $markApplied = $pdo->prepare(
            'UPDATE challenges SET elo_rating_applied_at=UTC_TIMESTAMP(3)
             WHERE id=:challenge_id AND elo_rating_applied_at IS NULL'
        );
        $markApplied->execute(['challenge_id' => $challengeId]);
        return count($updatedRatings);
    }

    private function applyChange(int $rating, int $opponentRating, float $actualScore, float $kFactor): int
    {
        $updated = (int) round(
            $rating + $kFactor * ($actualScore - $this->expectedScore($rating, $opponentRating))
        );
        return max(100, $updated);
    }
}
