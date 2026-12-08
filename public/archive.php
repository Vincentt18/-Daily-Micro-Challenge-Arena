<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/database.php';
$pdo = database();
$today = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d');
$statement = $pdo->prepare(
    'SELECT id,title,category,type,difficulty,publish_date FROM challenges
     WHERE publish_date < :today AND is_active = 1 ORDER BY publish_date DESC LIMIT 50'
);
$statement->execute(['today' => $today]);
$challenges = $statement->fetchAll();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Challenge Archive - Daily Arena</title>
  <link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="min-h-screen bg-slate-950 text-white">
  <main class="mx-auto max-w-4xl px-4 py-8">
    <a href="index.php" class="text-sky-300">Back</a>
    <h1 class="mt-6 text-3xl font-bold">Practice Archive</h1>
    <p class="mt-2 text-slate-400">Past challenges are unranked practice.</p>
    <div class="mt-6 space-y-3">
      <?php foreach ($challenges as $challenge): ?>
        <article class="flex items-center justify-between rounded-xl border border-slate-800 p-5">
          <div>
            <h2 class="font-bold"><?= htmlspecialchars($challenge['title'], ENT_QUOTES, 'UTF-8') ?></h2>
            <p class="text-sm text-slate-400"><?= htmlspecialchars($challenge['publish_date'], ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($challenge['category'], ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($challenge['difficulty'], ENT_QUOTES, 'UTF-8') ?></p>
          </div>
          <a href="practice.php?id=<?= (int) $challenge['id'] ?>"
             class="rounded bg-sky-500 px-3 py-2 text-sm font-bold">Practice</a>
        </article>
      <?php endforeach ?>
      <?php if ($challenges === []): ?><p class="text-slate-400">No completed challenges are available yet.</p><?php endif ?>
    </div>
  </main>
</body>
</html>
