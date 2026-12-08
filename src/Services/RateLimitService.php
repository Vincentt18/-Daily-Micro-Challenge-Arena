<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class RateLimitService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function consume(string $scope, string $identity, int $limit, int $windowSeconds): bool
    {
        if ($scope === '' || $limit < 1 || $windowSeconds < 1) {
            throw new \InvalidArgumentException('Rate limit parameters must be positive.');
        }

        $windowEpoch = intdiv(time(), $windowSeconds) * $windowSeconds;
        $windowStarted = (new DateTimeImmutable('@' . $windowEpoch))
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s.v');
        $identityHash = hash('sha256', $identity);

        $statement = $this->pdo->prepare(
            'INSERT INTO rate_limits (scope,identity_hash,window_started,request_count)
             VALUES (:scope,:identity_hash,:window_started,1)
             ON DUPLICATE KEY UPDATE request_count=request_count+1'
        );
        $statement->execute([
            'scope' => $scope,
            'identity_hash' => $identityHash,
            'window_started' => $windowStarted,
        ]);

        $count = $this->pdo->prepare(
            'SELECT request_count FROM rate_limits
             WHERE scope=:scope AND identity_hash=:identity_hash AND window_started=:window_started'
        );
        $count->execute([
            'scope' => $scope,
            'identity_hash' => $identityHash,
            'window_started' => $windowStarted,
        ]);
        return (int) $count->fetchColumn() <= $limit;
    }
}
