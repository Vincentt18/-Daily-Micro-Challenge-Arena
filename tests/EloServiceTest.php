<?php

declare(strict_types=1);

use App\Services\EloService;
use PHPUnit\Framework\TestCase;

final class EloServiceTest extends TestCase
{
    public function testHigherRatedPlayerLosesLessOnWin(): void
    {
        $service = new EloService();
        $higher = $service->updateRating(1600, 1400, 1.0);
        $lower = $service->updateRating(1400, 1600, 1.0);
        self::assertGreaterThan(1600, $higher);
        self::assertGreaterThan(1400, $lower);
    }

    public function testActualScoreMustBeValid(): void
    {
        $service = new EloService();
        $this->expectException(InvalidArgumentException::class);
        $service->updateRating(1000, 1000, 1.5);
    }

    public function testRatingMinimumIsOneHundred(): void
    {
        $service = new EloService();
        self::assertSame(100, $service->updateRating(100, 3000, 0.0));
    }

    public function testChallengeRatingsAreIndependentOfSubmissionOrder(): void
    {
        $service = new EloService();
        $results = [
            ['user_id' => 1, 'rating' => 1500, 'accuracy' => 1.0],
            ['user_id' => 2, 'rating' => 1200, 'accuracy' => 0.5],
            ['user_id' => 3, 'rating' => 1350, 'accuracy' => 0.0],
        ];
        $forward = $service->calculateChallengeRatings($results, 'medium');
        $reverse = $service->calculateChallengeRatings(array_reverse($results), 'medium');
        ksort($forward);
        ksort($reverse);
        self::assertSame($forward, $reverse);
    }

    public function testHardChallengeHasLargerRatingAdjustmentThanEasyChallenge(): void
    {
        $service = new EloService();
        $results = [
            ['user_id' => 1, 'rating' => 1000, 'accuracy' => 1.0],
            ['user_id' => 2, 'rating' => 1000, 'accuracy' => 0.0],
        ];
        $easy = $service->calculateChallengeRatings($results, 'easy');
        $hard = $service->calculateChallengeRatings($results, 'hard');
        self::assertGreaterThan($easy[1], $hard[1]);
        self::assertLessThan($easy[2], $hard[2]);
    }
}
