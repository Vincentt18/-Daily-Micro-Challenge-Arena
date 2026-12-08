<?php

declare(strict_types=1);

use App\Services\TimerService;
use PHPUnit\Framework\TestCase;

final class TimerServiceTest extends TestCase
{
    public function testElapsedSecondsCannotBeNegative(): void
    {
        $pdo = $this->createStub(PDO::class);
        $timer = new App\Services\TimerService($pdo);
        $this->expectException(InvalidArgumentException::class);
        $timer->elapsedSeconds(
            '2026-01-01 12:00:02.000',
            new DateTimeImmutable('2026-01-01 12:00:01.000', new DateTimeZone('UTC'))
        );
    }

    public function testElapsedSeconds(): void
    {
        $pdo = $this->createStub(PDO::class);
        $timer = new App\Services\TimerService($pdo);
        self::assertSame(12, $timer->elapsedSeconds(
            '2026-01-01 12:00:00.000',
            new DateTimeImmutable('2026-01-01 12:00:12.000', new DateTimeZone('UTC'))
        ));
    }
}
