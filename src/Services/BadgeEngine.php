<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

final class BadgeEngine
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function evaluateAll(): int
    {
        $awarded = 0;
        $awarded += $this->award(
            'first_win',
            'SELECT u.id AS user_id FROM users u
             WHERE EXISTS (
               SELECT 1 FROM submissions s
               WHERE s.user_id=u.id AND s.submitted_at IS NOT NULL
                 AND s.is_flagged=0 AND s.accuracy>0
             )'
        );
        $awarded += $this->award(
            'perfectionist',
            'SELECT DISTINCT user_id FROM submissions
             WHERE submitted_at IS NOT NULL AND is_flagged=0 AND accuracy=1.0000'
        );
        $awarded += $this->award(
            'streak7',
            'SELECT user_id FROM streaks WHERE current_streak>=7 OR best_streak>=7'
        );

        $top10 = $this->pdo->query(
            'WITH ranked AS (
               SELECT user_id,RANK() OVER (
                 PARTITION BY challenge_id ORDER BY score DESC,submitted_at ASC
               ) AS rank_position
               FROM submissions
               WHERE submitted_at IS NOT NULL AND is_flagged=0
             )
             SELECT DISTINCT user_id FROM ranked WHERE rank_position<=10'
        );
        $awarded += $this->awardRows('top10', $top10->fetchAll());
        return $awarded;
    }

    private function award(string $code, string $sql): int
    {
        $rows = $this->pdo->query($sql)->fetchAll();
        return $this->awardRows($code, $rows);
    }

    private function awardRows(string $code, array $rows): int
    {
        $badge = $this->pdo->prepare('SELECT id FROM badges WHERE code=:code');
        $badge->execute(['code' => $code]);
        $badgeRow = $badge->fetch();
        if ($badgeRow === false) {
            return 0;
        }

        $insert = $this->pdo->prepare(
            'INSERT IGNORE INTO user_badges (user_id,badge_id) VALUES (:user_id,:badge_id)'
        );
        $count = 0;
        foreach ($rows as $row) {
            $insert->execute([
                'user_id' => (int) $row['user_id'],
                'badge_id' => (int) $badgeRow['id'],
            ]);
            $count += $insert->rowCount();
        }
        return $count;
    }
}
