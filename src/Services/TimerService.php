<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;

final class TimerService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function utcNow(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    public function elapsedSeconds(string $startedAt, DateTimeImmutable $submittedAt): int
    {
        $started = new DateTimeImmutable($startedAt, new DateTimeZone('UTC'));
        $elapsed = $submittedAt->getTimestamp() - $started->getTimestamp();
        if ($elapsed < 0) {
            throw new InvalidArgumentException('Submission cannot precede the start time.');
        }
        return $elapsed;
    }

    public function formatUtc(DateTimeImmutable $value): string
    {
        return $value->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
    }

    public function secondsUntilNextUtcDay(): int
    {
        $now = $this->utcNow();
        $tomorrow = $now->setTime(0, 0, 0, 0)->modify('+1 day');
        return max(0, $tomorrow->getTimestamp() - $now->getTimestamp());
    }
}
