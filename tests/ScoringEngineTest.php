<?php

declare(strict_types=1);

use App\Services\ScoringEngine;
use PHPUnit\Framework\TestCase;

final class ScoringEngineTest extends TestCase
{
    private ScoringEngine $engine;

    protected function setUp(): void
    {
        $this->engine = new ScoringEngine();
    }

    public function testPerfectFastAttempt(): void
    {
        self::assertSame(1500, $this->engine->calculate(1000, 1.0, 60, 5, 10));
    }

    public function testWrongAnswerGetsPlayStreakBonusButNoSpeedBonus(): void
    {
        self::assertSame(225, $this->engine->calculate(1000, 0.0, 60, 10, 10));
    }

    public function testTimeoutDoesNotEarnStreakBonus(): void
    {
        self::assertSame(0, $this->engine->calculate(1000, 0.0, 60, 60, 10, true));
    }

    public function testStreakBonusIsCapped(): void
    {
        self::assertSame(1250, $this->engine->calculate(1000, 1.0, 60, 60, 100));
    }

    public function testExpiredAttemptIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->engine->validateAttemptTiming(
            '2026-01-01 12:00:00.000',
            '2026-01-01 12:01:04.000',
            60,
            new DateTimeZone('UTC')
        );
    }

    public function testSubmissionBeforeStartIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->engine->validateAttemptTiming(
            '2026-01-01 12:00:01.000',
            '2026-01-01 12:00:00.000',
            60,
            new DateTimeZone('UTC')
        );
    }

    public function testAccuracyIsBounded(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->engine->calculate(1000, 1.1, 60, 10, 1);
    }
}
