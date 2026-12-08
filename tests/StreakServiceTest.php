<?php

declare(strict_types=1);

use App\Services\StreakService;
use PHPUnit\Framework\TestCase;

final class StreakServiceTest extends TestCase
{
    public function testStreakRemainsEffectiveOnTheDayAfterLastPlay(): void
    {
        $now = new DateTimeImmutable('2026-12-08 12:00:00', new DateTimeZone('UTC'));
        self::assertSame(12, StreakService::effectiveCurrentStreak([
            'current_streak' => 12,
            'last_played_date' => '2026-12-07',
        ], $now));
    }

    public function testStaleStreakIsNotDisplayed(): void
    {
        $now = new DateTimeImmutable('2026-12-08 12:00:00', new DateTimeZone('UTC'));
        self::assertSame(0, StreakService::effectiveCurrentStreak([
            'current_streak' => 12,
            'last_played_date' => '2026-11-20',
        ], $now));
    }
}
