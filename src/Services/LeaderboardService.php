<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use RuntimeException;
use JsonException;

final class LeaderboardService
{
    private const CACHE_TTL_SECONDS = 15;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public static function invalidateCache(): void
    {
        $path = self::cachePath();
        if (!is_file($path)) {
            return;
        }
        $handle = fopen($path, 'c+');
        if ($handle === false) {
            throw new RuntimeException('Could not open the leaderboard cache for invalidation.');
        }
        if (!flock($handle, LOCK_EX)) {
            fclose($handle);
            throw new RuntimeException('Could not lock the leaderboard cache for invalidation.');
        }
        try {
            rewind($handle);
            if (!ftruncate($handle, 0) || fwrite($handle, '{}') !== 2 || !fflush($handle)) {
                throw new RuntimeException('Could not invalidate the leaderboard cache.');
            }
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public function feed(string $period, int $limit = 50, int $offset = 0, ?int $userId = null): array
    {
        $period = strtolower($period);
        if (!in_array($period, ['daily', 'weekly', 'monthly', 'all_time'], true)) {
            throw new \InvalidArgumentException('Unknown leaderboard period.');
        }

        $limit = max(1, min(50, $limit));
        $offset = max(0, min(10000, $offset));
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $periodKey = match ($period) {
            'daily' => $now->format('Y-m-d'),
            'weekly' => $now->format('o-\\WW'),
            'monthly' => $now->format('Y-m'),
            'all_time' => 'all',
        };
        $cacheKey = hash('sha256', implode(':', [
            $period,
            $periodKey,
            (string) $limit,
            (string) $offset,
        ]));

        $page = $this->cached($cacheKey, function () use ($period, $now, $limit, $offset): array {
            $definition = $this->queryDefinition($period, $now, 0);
            return $this->fetchRows(
                $definition,
                'SELECT submission_id,user_id,username,score,rank_position
                 FROM ranked ORDER BY row_position LIMIT :row_limit OFFSET :row_offset',
                ['row_limit' => $limit, 'row_offset' => $offset]
            );
        });

        $aroundMe = null;
        if ($userId !== null) {
            $definition = $this->queryDefinition($period, $now, $userId);
            $aroundMe = $this->fetchRows(
                $definition,
                'SELECT r.submission_id,r.user_id,r.username,r.score,r.rank_position
                 FROM ranked r
                 JOIN (
                   SELECT row_position FROM ranked WHERE user_id = :target_user_id
                 ) target
                 WHERE r.row_position BETWEEN GREATEST(1,target.row_position-2)
                   AND target.row_position+2
                 ORDER BY r.row_position LIMIT 5',
                ['target_user_id' => $userId]
            );
        }

        return [
            'period' => $period,
            'leaderboard' => $this->formatRows($page, $userId),
            'around_me' => $aroundMe === null ? null : $this->formatRows($aroundMe, $userId),
            'server_time' => gmdate('Y-m-d\TH:i:s.v\Z'),
        ];
    }

    private function queryDefinition(string $period, DateTimeImmutable $now, int $viewerId): array
    {
        $privacy = 'u.is_banned = 0 AND (
                      u.privacy_mode = "public"
                      OR u.id = :viewer_id_self
                      OR (
                        u.privacy_mode = "friends" AND :viewer_id_friend > 0
                        AND EXISTS (
                          SELECT 1 FROM friendships f
                          WHERE f.status = "accepted"
                            AND (
                              (f.requester_id = u.id AND f.addressee_id = :viewer_id_requester)
                              OR (f.addressee_id = u.id AND f.requester_id = :viewer_id_addressee)
                            )
                        )
                      )
                    )';
        $params = [
            'viewer_id_self' => $viewerId,
            'viewer_id_friend' => $viewerId,
            'viewer_id_requester' => $viewerId,
            'viewer_id_addressee' => $viewerId,
        ];

        if ($period === 'daily') {
            $params['today'] = $now->format('Y-m-d');
            $base = 'SELECT s.id AS submission_id,s.user_id,u.username,s.score,s.submitted_at
                     FROM submissions s
                     JOIN challenges c ON c.id=s.challenge_id
                     JOIN users u ON u.id=s.user_id
                     WHERE c.publish_date=:today
                       AND s.submitted_at IS NOT NULL
                       AND s.is_flagged=0 AND ' . $privacy;
            $rankOrder = 'score DESC,submitted_at ASC';
            $rowOrder = 'score DESC,submitted_at ASC,user_id ASC';
        } else {
            if ($period === 'weekly') {
                $start = $now->modify('monday this week')->format('Y-m-d');
            } elseif ($period === 'monthly') {
                $start = $now->modify('first day of this month')->format('Y-m-d');
            } else {
                $start = null;
            }
            if ($start !== null) {
                $params['start_date'] = $start;
                $params['end_date'] = $now->format('Y-m-d');
                $challengeFilter = 'JOIN challenges c ON c.id=s.challenge_id
                                    AND c.publish_date BETWEEN :start_date AND :end_date';
            } else {
                $challengeFilter = '';
            }
            $base = 'SELECT NULL AS submission_id,s.user_id,u.username,SUM(s.score) AS score,
                            NULL AS submitted_at
                     FROM submissions s
                     ' . $challengeFilter . '
                     JOIN users u ON u.id=s.user_id
                     WHERE s.submitted_at IS NOT NULL
                       AND s.is_flagged=0 AND ' . $privacy . '
                     GROUP BY s.user_id,u.username';
            $rankOrder = 'score DESC';
            $rowOrder = 'score DESC,user_id ASC';
        }

        return [
            'sql' => 'WITH base AS (' . $base . '),
                     ranked AS (
                       SELECT base.*,
                              RANK() OVER (ORDER BY ' . $rankOrder . ') AS rank_position,
                              ROW_NUMBER() OVER (ORDER BY ' . $rowOrder . ') AS row_position
                       FROM base
                     )',
            'params' => $params,
        ];
    }

    private function fetchRows(array $definition, string $query, array $extraParams = []): array
    {
        $statement = $this->pdo->prepare($definition['sql'] . ' ' . $query);
        foreach (array_merge($definition['params'], $extraParams) as $name => $value) {
            $type = is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR;
            $statement->bindValue(':' . $name, $value, $type);
        }
        $statement->execute();
        return $statement->fetchAll();
    }

    private function formatRows(array $rows, ?int $viewerId): array
    {
        $formatted = [];
        foreach ($rows as $row) {
            $rankedRow = [
                'rank_position' => (int) $row['rank_position'],
                'score' => (int) $row['score'],
                'username' => $row['username'],
                'user_id' => (int) $row['user_id'],
            ];
            if ($row['submission_id'] !== null && $viewerId !== null &&
                (int) $row['user_id'] !== $viewerId) {
                $rankedRow['submission_id'] = (int) $row['submission_id'];
            }
            $formatted[] = $rankedRow;
        }
        return $formatted;
    }

    private function cached(string $key, callable $load): array
    {
        $directory = dirname(self::cachePath());
        if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) {
            throw new RuntimeException('Could not create the leaderboard cache directory.');
        }

        $path = self::cachePath();
        $handle = fopen($path, 'c+');
        if ($handle === false) {
            throw new RuntimeException('Could not open the leaderboard cache.');
        }
        if (!flock($handle, LOCK_SH)) {
            fclose($handle);
            throw new RuntimeException('Could not read-lock the leaderboard cache.');
        }

        try {
            $cache = $this->readCache($handle);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }

        $now = time();
        $cache = $this->pruneCache($cache, $now);
        if (isset($cache[$key])) {
            return $cache[$key]['data'];
        }

        $data = $load();
        $handle = fopen($path, 'c+');
        if ($handle === false) {
            throw new RuntimeException('Could not open the leaderboard cache for writing.');
        }
        if (!flock($handle, LOCK_EX)) {
            fclose($handle);
            throw new RuntimeException('Could not write-lock the leaderboard cache.');
        }

        try {
            $cache = $this->pruneCache($this->readCache($handle), time());
            if (isset($cache[$key])) {
                return $cache[$key]['data'];
            }
            $cache[$key] = [
                'expires_at' => time() + self::CACHE_TTL_SECONDS,
                'data' => $data,
            ];
            while (count($cache) > 256) {
                array_shift($cache);
            }
            $encoded = json_encode($cache, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            rewind($handle);
            if (!ftruncate($handle, 0) || fwrite($handle, $encoded) !== strlen($encoded) || !fflush($handle)) {
                throw new RuntimeException('Could not write the leaderboard cache.');
            }
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
        return $data;
    }

    private function readCache($handle): array
    {
        rewind($handle);
        $contents = stream_get_contents($handle);
        if (!is_string($contents) || $contents === '') {
            return [];
        }
        try {
            $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
            return is_array($decoded) ? $decoded : [];
        } catch (JsonException $exception) {
            error_log('Leaderboard cache was invalid JSON and will be rebuilt.');
            return [];
        }
    }

    private function pruneCache(array $cache, int $now): array
    {
        foreach ($cache as $cacheKey => $entry) {
            if (!is_array($entry) || (int) ($entry['expires_at'] ?? 0) <= $now ||
                !isset($entry['data']) || !is_array($entry['data'])) {
                unset($cache[$cacheKey]);
            }
        }
        return $cache;
    }

    private static function cachePath(): string
    {
        return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR .
            'cache' . DIRECTORY_SEPARATOR . 'leaderboard-cache.json';
    }
}
