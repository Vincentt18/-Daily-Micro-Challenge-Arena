<?php

declare(strict_types=1);

use App\Services\AntiCheatService;
use PHPUnit\Framework\TestCase;

final class AntiCheatServiceTest extends TestCase
{
    public function testRapidSolveThresholdsReflectChallengeType(): void
    {
        self::assertSame(3, AntiCheatService::rapidSolveThreshold('mcq'));
        self::assertSame(5, AntiCheatService::rapidSolveThreshold('math'));
        self::assertSame(5, AntiCheatService::rapidSolveThreshold('short_answer'));
        self::assertSame(10, AntiCheatService::rapidSolveThreshold('code'));
        self::assertSame(0, AntiCheatService::rapidSolveThreshold('unknown'));
    }
}
