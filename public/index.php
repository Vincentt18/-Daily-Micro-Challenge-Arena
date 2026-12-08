<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/security.php';
startSecureSession();
$pdo = database();
$today = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d');
$statement = $pdo->prepare(
    'SELECT c.id, c.title, c.category, c.difficulty
     FROM challenges c
     WHERE c.publish_date = :today AND c.is_active = 1 LIMIT 1'
);
$statement->execute(['today' => $today]);
$challenge = $statement->fetch();
$token = csrfToken();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Daily Micro-Challenge Arena</title>
  <link rel="stylesheet" href="assets/css/app.css">
  <script nonce="<?= htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') ?>">window.CSRF_TOKEN=<?= json_encode($token, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?>;</script>
</head>
<body class="min-h-screen bg-slate-950 text-white">
  <main class="mx-auto max-w-5xl px-4 py-10">
    <nav class="flex justify-between">
      <strong>Daily Arena</strong>
      <div class="space-x-4">
        <a href="leaderboard.php">Leaderboard</a>
        <a href="archive.php">Archive</a>
        <a href="social.php">Social</a>
        <?php if (!empty($_SESSION['user'])): ?>
          <a href="notifications.php">Notifications</a>
          <a href="profile.php">Profile</a>
          <a href="settings.php">Settings</a>
          <?php if (($_SESSION['user']['role'] ?? '') === 'admin'): ?><a href="admin/index.php">Admin</a><?php endif ?>
          <form method="post" action="auth.php" class="inline">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="logout">
            <button class="text-sky-300">Sign out</button>
          </form>
        <?php else: ?>
          <a href="auth.php" class="text-sky-300">Sign in</a>
        <?php endif ?>
      </div>
    </nav>
    <section class="mt-12 grid gap-6 md:grid-cols-2">
      <div class="rounded-2xl border border-slate-800 bg-slate-900 p-6">
        <p class="text-sm uppercase tracking-widest text-sky-300">Today's challenge</p>
        <h1 class="mt-3 text-4xl font-bold"><?= htmlspecialchars($challenge['title'] ?? 'No challenge scheduled', ENT_QUOTES, 'UTF-8') ?></h1>
        <p class="mt-3 text-slate-400"><?= htmlspecialchars($challenge['category'] ?? 'Arena', ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($challenge['difficulty'] ?? 'daily', ENT_QUOTES, 'UTF-8') ?></p>
        <p class="mt-6">Closes in <strong id="countdown">--:--:--</strong> UTC</p>
        <a href="play.php" class="mt-6 inline-block rounded-lg bg-sky-500 px-5 py-3 font-bold">Enter Arena</a>
      </div>
      <div class="rounded-2xl border border-slate-800 bg-slate-900 p-6">
        <h2 class="text-xl font-bold">Daily Top 10</h2>
        <div id="top10" class="mt-4 space-y-2 text-slate-300">Loading…</div>
      </div>
    </section>
  </main>
  <script src="assets/js/countdown.js"></script>
  <script src="assets/js/leaderboard.js"></script>
</body>
</html>
