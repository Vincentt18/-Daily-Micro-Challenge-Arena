<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/security.php';
startSecureSession();
if (empty($_SESSION['user'])) {
    header('Location: auth.php');
    exit;
}
$pdo = database();
$userId = (int) $_SESSION['user']['id'];
$stats = $pdo->prepare(
    'SELECT COALESCE(SUM(score),0) AS total_points,
            COUNT(*) AS games_played,
            COALESCE(AVG(accuracy),0) AS average_accuracy
     FROM submissions WHERE user_id = :user_id AND submitted_at IS NOT NULL'
);
$stats->execute(['user_id' => $userId]);
$statsRow = $stats->fetch();
require_once dirname(__DIR__) . '/src/Services/StreakService.php';
$streak = $pdo->prepare('SELECT current_streak,best_streak,freeze_count,last_played_date FROM streaks WHERE user_id = :user_id');
$streak->execute(['user_id' => $userId]);
$streakRow = $streak->fetch() ?: ['current_streak' => 0, 'best_streak' => 0, 'freeze_count' => 0];
$effectiveStreak = App\Services\StreakService::effectiveCurrentStreak(
    $streakRow,
    new DateTimeImmutable('now', new DateTimeZone('UTC'))
);
$history = $pdo->prepare(
    'SELECT period_key,rank_position,score FROM leaderboard_snapshots
     WHERE user_id = :user_id AND period_type = "daily"
     ORDER BY created_at DESC LIMIT 30'
);
$history->execute(['user_id' => $userId]);
$rankHistory = array_reverse($history->fetchAll());
$badges = $pdo->prepare(
    'SELECT b.name,b.description FROM user_badges ub
     JOIN badges b ON b.id = ub.badge_id WHERE ub.user_id = :user_id
     ORDER BY ub.earned_at DESC'
);
$badges->execute(['user_id' => $userId]);
$earnedBadges = $badges->fetchAll();
$elo = $pdo->prepare('SELECT elo_rating FROM users WHERE id=:user_id');
$elo->execute(['user_id' => $userId]);
$eloRow = $elo->fetch();
$eloRating = (int) ($eloRow['elo_rating'] ?? 1000);
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Profile - Daily Arena</title>
  <link rel="stylesheet" href="assets/css/app.css">
  <script src="assets/vendor/chart.umd.min.js"></script>
</head>
<body class="min-h-screen bg-slate-950 text-white">
  <main class="mx-auto max-w-5xl px-4 py-8">
    <a href="index.php" class="text-sky-300">Back</a>
    <header class="mt-6 flex items-center gap-4">
      <div class="grid h-16 w-16 place-items-center rounded-full bg-sky-500 text-2xl font-bold">
        <?= htmlspecialchars(strtoupper(substr((string) $_SESSION['user']['username'], 0, 1)), ENT_QUOTES, 'UTF-8') ?>
      </div>
      <div>
        <h1 class="text-3xl font-bold"><?= htmlspecialchars((string) $_SESSION['user']['username'], ENT_QUOTES, 'UTF-8') ?></h1>
        <p class="text-slate-400"><?= $effectiveStreak ?> day streak · <?= (int) $streakRow['freeze_count'] ?> freezes</p>
      </div>
    </header>
    <section class="mt-8 grid gap-4 sm:grid-cols-2 md:grid-cols-5">
      <div class="rounded-xl border border-slate-800 p-5"><small>All-time points</small><strong class="block text-2xl"><?= number_format((int) $statsRow['total_points']) ?></strong></div>
      <div class="rounded-xl border border-slate-800 p-5"><small>Games played</small><strong class="block text-2xl"><?= (int) $statsRow['games_played'] ?></strong></div>
      <div class="rounded-xl border border-slate-800 p-5"><small>Average accuracy</small><strong class="block text-2xl"><?= round((float) $statsRow['average_accuracy'] * 100) ?>%</strong></div>
      <div class="rounded-xl border border-slate-800 p-5"><small>Best streak</small><strong class="block text-2xl"><?= (int) $streakRow['best_streak'] ?></strong></div>
      <div class="rounded-xl border border-slate-800 p-5"><small>Elo rating</small><strong class="block text-2xl"><?= $eloRating ?></strong></div>
    </section>
    <section class="mt-8 rounded-xl border border-slate-800 p-5">
      <h2 class="text-xl font-bold">Rank history</h2>
      <canvas id="rankChart" class="mt-4 max-h-72"></canvas>
    </section>
    <section class="mt-8">
      <h2 class="text-xl font-bold">Badges</h2>
      <div class="mt-4 grid gap-3 sm:grid-cols-2 md:grid-cols-4">
        <?php foreach ($earnedBadges as $badge): ?>
          <div class="rounded-xl border border-slate-800 p-4">
            <strong><?= htmlspecialchars($badge['name'], ENT_QUOTES, 'UTF-8') ?></strong>
            <p class="mt-2 text-sm text-slate-400"><?= htmlspecialchars($badge['description'], ENT_QUOTES, 'UTF-8') ?></p>
          </div>
        <?php endforeach ?>
        <?php if ($earnedBadges === []): ?><p class="text-slate-400">No badges earned yet.</p><?php endif ?>
      </div>
    </section>
  </main>
  <script nonce="<?= htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') ?>">
    const history = <?= json_encode($rankHistory, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?>;
    new Chart(document.getElementById('rankChart'), {
      type: 'line',
      data: {
        labels: history.map(row => row.period_key),
        datasets: [{label:'Daily rank',data:history.map(row => row.rank_position),borderColor:'#38bdf8',tension:.25}]
      },
      options:{scales:{y:{reverse:true,beginAtZero:false}},plugins:{legend:{display:false}}}
    });
  </script>
</body>
</html>
