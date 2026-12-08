<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

$root = dirname(__DIR__);
require_once $root . '/config/database.php';
require_once $root . '/src/Services/BadgeEngine.php';
require_once $root . '/src/Services/EloService.php';

$pdo = database();
$utc = new DateTimeImmutable('now', new DateTimeZone('UTC'));
$yesterday = $utc->modify('-1 day')->format('Y-m-d');
$today = $utc->format('Y-m-d');

$pdo->beginTransaction();
try {
    $challengeStatement = $pdo->prepare(
        'SELECT id,difficulty FROM challenges
         WHERE publish_date = :publish_date AND is_active = 1 LIMIT 1'
    );
    $challengeStatement->execute(['publish_date' => $yesterday]);
    $yesterdayChallenge = $challengeStatement->fetch();

    if ($yesterdayChallenge !== false) {
        $challengeId = (int) $yesterdayChallenge['id'];

        $clearDaily = $pdo->prepare(
            'DELETE FROM leaderboard_snapshots
             WHERE period_type="daily" AND period_key=:period_key'
        );
        $clearDaily->execute(['period_key' => $yesterday]);

        $ranked = $pdo->prepare(
            'WITH ranked AS (
               SELECT s.user_id,s.score,s.submitted_at,
                      RANK() OVER (ORDER BY s.score DESC,s.submitted_at ASC) rank_position
               FROM submissions s
               WHERE s.challenge_id = :challenge_id
                 AND s.submitted_at IS NOT NULL
                 AND s.is_flagged = 0
             )
             SELECT rank_position,user_id,score FROM ranked
             ORDER BY rank_position LIMIT 50'
        );
        $ranked->execute(['challenge_id' => $challengeId]);

        $insertSnapshot = $pdo->prepare(
            'INSERT INTO leaderboard_snapshots
               (period_type,period_key,user_id,rank_position,score)
             VALUES ("daily",:period_key,:user_id,:rank_position,:score)
             ON DUPLICATE KEY UPDATE
               rank_position = VALUES(rank_position),
               score = VALUES(score)'
        );
        foreach ($ranked->fetchAll() as $row) {
            $insertSnapshot->execute([
                'period_key' => $yesterday,
                'user_id' => (int) $row['user_id'],
                'rank_position' => (int) $row['rank_position'],
                'score' => (int) $row['score'],
            ]);
        }

        $metrics = $pdo->prepare(
            'INSERT INTO participation_metrics
               (challenge_id,started_count,submitted_count,dropped_count)
             SELECT :cid_a,
                    COUNT(*) AS started_count,
                    SUM(submitted_at IS NOT NULL) AS submitted_count,
                    SUM(submitted_at IS NULL) AS dropped_count
             FROM submissions WHERE challenge_id = :cid_b
             ON DUPLICATE KEY UPDATE
               started_count = VALUES(started_count),
               submitted_count = VALUES(submitted_count),
               dropped_count = VALUES(dropped_count)'
        );
        $metrics->execute(['cid_a' => $challengeId, 'cid_b' => $challengeId]);

        $badgeAwards = [
            'first_win' => 'SELECT s.user_id FROM submissions s
                            WHERE s.challenge_id = :challenge_id
                              AND s.is_flagged = 0 AND s.accuracy > 0
                              AND s.submitted_at IS NOT NULL
                              AND NOT EXISTS (
                                SELECT 1 FROM submissions older
                                WHERE older.user_id = s.user_id
                                  AND older.submitted_at IS NOT NULL
                                  AND older.id < s.id
                              )',
            'top10' => 'WITH r AS (
                          SELECT s.user_id,RANK() OVER (ORDER BY s.score DESC,s.submitted_at ASC) rp
                          FROM submissions s
                          WHERE s.challenge_id = :challenge_id
                            AND s.submitted_at IS NOT NULL AND s.is_flagged = 0
                        ) SELECT user_id FROM r WHERE rp <= 10',
            'perfectionist' => 'SELECT user_id FROM submissions
                                WHERE challenge_id = :challenge_id
                                  AND submitted_at IS NOT NULL
                                  AND is_flagged = 0 AND accuracy = 1.0000',
            'streak7' => 'SELECT s.user_id
                          FROM submissions s
                          JOIN streaks st ON st.user_id = s.user_id
                          WHERE s.challenge_id = :challenge_id
                            AND st.current_streak >= 7',
        ];

        foreach ($badgeAwards as $code => $sql) {
            $badge = $pdo->prepare('SELECT id FROM badges WHERE code = :code');
            $badge->execute(['code' => $code]);
            $badgeRow = $badge->fetch();
            if ($badgeRow === false) {
                continue;
            }

            $eligible = $pdo->prepare($sql);
            $eligible->execute(['challenge_id' => $challengeId]);
            $award = $pdo->prepare(
                'INSERT IGNORE INTO user_badges (user_id,badge_id) VALUES (:user_id,:badge_id)'
            );
            foreach ($eligible->fetchAll() as $eligibleRow) {
                $award->execute([
                    'user_id' => (int) $eligibleRow['user_id'],
                    'badge_id' => (int) $badgeRow['id'],
                ]);
            }
        }

        $previousDay = new DateTimeImmutable($yesterday, new DateTimeZone('UTC'));
        $weekKey = $previousDay->format('o-\\WW');
        $weekStart = $previousDay->modify('monday this week')->format('Y-m-d');
        $monthKey = $previousDay->format('Y-m');
        $monthStart = $previousDay->modify('first day of this month')->format('Y-m-d');

        foreach ([['weekly', $weekKey, $weekStart], ['monthly', $monthKey, $monthStart]] as [$periodType, $periodKey, $startDate]) {
            $clearPeriod = $pdo->prepare(
                'DELETE FROM leaderboard_snapshots
                 WHERE period_type=:period_type AND period_key=:period_key'
            );
            $clearPeriod->execute([
                'period_type' => $periodType,
                'period_key' => $periodKey,
            ]);

            $totals = $pdo->prepare(
                'SELECT s.user_id,SUM(s.score) score
                 FROM submissions s
                 JOIN challenges c ON c.id = s.challenge_id
                 WHERE c.publish_date >= :start_date
                   AND c.publish_date <= :end_date
                   AND s.submitted_at IS NOT NULL
                   AND s.is_flagged = 0
                 GROUP BY s.user_id'
            );
            $totals->execute(['start_date' => $startDate, 'end_date' => $yesterday]);
            $ordered = $totals->fetchAll();
            usort($ordered, static fn(array $a, array $b): int => (int) $b['score'] <=> (int) $a['score']);

            $insert = $pdo->prepare(
                'INSERT INTO leaderboard_snapshots
                   (period_type,period_key,user_id,rank_position,score)
                 VALUES (:period_type,:period_key,:user_id,:rank_position,:score)
                 ON DUPLICATE KEY UPDATE rank_position=VALUES(rank_position),score=VALUES(score)'
            );
            $position = 0;
            $previous = null;
            foreach ($ordered as $row) {
                if ($previous !== (int) $row['score']) {
                    $position++;
                    $previous = (int) $row['score'];
                }
                $insert->execute([
                    'period_type' => $periodType,
                    'period_key' => $periodKey,
                    'user_id' => (int) $row['user_id'],
                    'rank_position' => $position,
                    'score' => (int) $row['score'],
                ]);
            }

        }

        (new App\Services\EloService())->applyChallenge(
            $pdo,
            $challengeId,
            (string) $yesterdayChallenge['difficulty']
        );
    }

    $pdo->commit();
    $pdo->beginTransaction();

    $todayChallenge = $pdo->prepare(
        'SELECT id FROM challenges WHERE publish_date = :today AND is_active = 1 LIMIT 1'
    );
    $todayChallenge->execute(['today' => $today]);
    if ($todayChallenge->fetch() === false) {
        $reserve = $pdo->prepare(
            'SELECT id FROM challenges
             WHERE reserve_pool = 1 AND is_active = 1
               AND publish_date < :today
             ORDER BY id LIMIT 1'
        );
        $reserve->execute(['today' => $today]);
        $reserveRow = $reserve->fetch();
        if ($reserveRow !== false) {
            $promote = $pdo->prepare(
                'UPDATE challenges SET publish_date = :today, reserve_pool = 0
                 WHERE id = :id'
            );
            $promote->execute(['today' => $today, 'id' => (int) $reserveRow['id']]);
        }
    }

    $todayChallenge->execute(['today' => $today]);
    if ($todayChallenge->fetch() !== false) {
        $notify = $pdo->prepare(
            'INSERT IGNORE INTO notifications (user_id,type,payload,dedupe_key)
             SELECT u.id,"challenge_live",JSON_OBJECT("date",:payload_date),
                    CONCAT("challenge_live:",:dedupe_date)
             FROM users u
             WHERE u.is_banned = 0
               AND u.email NOT LIKE "%@local.invalid"
               AND NOT EXISTS (
                 SELECT 1 FROM notifications n
                 WHERE n.user_id=u.id
                   AND n.type="challenge_live"
                   AND JSON_UNQUOTE(JSON_EXTRACT(n.payload,"$.date"))=:existing_date
               )'
        );
        $notify->execute([
            'payload_date' => $today,
            'dedupe_date' => $today,
            'existing_date' => $today,
        ]);
    }

    $pdo->commit();
    $pdo->beginTransaction();

    $pdo->exec('UPDATE seasons SET is_active=0 WHERE is_active=1 AND ends_on < UTC_DATE()');
    $activeSeason = $pdo->query(
        'SELECT id,name,ends_on FROM seasons WHERE is_active=1 ORDER BY id DESC LIMIT 1'
    )->fetch();
    if ($activeSeason === false) {
        $quarter = (int) ceil((int) substr($today, 5, 2) / 3);
        $monthStart = sprintf('%04d-%02d-01',
            (int) substr($today, 0, 4),
            (($quarter - 1) * 3) + 1
        );
        $monthEnd = (new DateTimeImmutable($monthStart))->modify('+3 months -1 day')->format('Y-m-d');
        $seasonName = substr($today, 0, 4) . '-Q' . $quarter;
        $insertSeason = $pdo->prepare(
            'INSERT IGNORE INTO seasons (name,starts_on,ends_on,is_active)
             VALUES (:name,:starts_on,:ends_on,1)
             ON DUPLICATE KEY UPDATE name=VALUES(name),ends_on=VALUES(ends_on),is_active=1'
        );
        $insertSeason->execute([
            'name' => $seasonName,
            'starts_on' => $monthStart,
            'ends_on' => $monthEnd,
        ]);
        $pdo->exec(
            'UPDATE users SET elo_rating=GREATEST(100,1000+(CAST(elo_rating AS SIGNED)-1000)/2)'
        );
    }

    $badgeEngine = new App\Services\BadgeEngine($pdo);
    $badgeEngine->evaluateAll();

    $pdo->exec(
        'UPDATE streaks
         SET freeze_count=freeze_count-1,
             last_played_date=DATE_ADD(last_played_date, INTERVAL 1 DAY)
         WHERE current_streak>0
           AND freeze_count>0
           AND last_played_date=DATE_SUB(UTC_DATE(), INTERVAL 2 DAY)'
    );
    $pdo->exec('DELETE FROM rate_limits WHERE window_started < UTC_TIMESTAMP(3)-INTERVAL 2 DAY');
    $pdo->exec('DELETE FROM notifications WHERE created_at < UTC_TIMESTAMP(3)-INTERVAL 90 DAY');
    $pdo->exec(
        'DELETE FROM users
         WHERE role="user"
           AND email_verified_at IS NULL
           AND password_hash IS NOT NULL
           AND oauth_provider IS NULL
           AND email NOT LIKE "guest-%@local.invalid"
           AND created_at < UTC_TIMESTAMP(3)-INTERVAL 7 DAY'
    );
    $pdo->exec(
        'DELETE FROM users
         WHERE role="user"
           AND email LIKE "guest-%@local.invalid"
           AND COALESCE(last_seen_at,updated_at,created_at)
               < UTC_TIMESTAMP(3)-INTERVAL 180 DAY'
    );
    $pdo->exec(
        'DELETE FROM account_tokens
         WHERE consumed_at IS NOT NULL OR expires_at < UTC_TIMESTAMP(3)-INTERVAL 30 DAY'
    );

    $pdo->commit();
    fwrite(STDOUT, "Daily rollover completed for {$today}\n");
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, $exception->getMessage() . "\n");
    exit(1);
}
