<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/security.php';
startSecureSession();
$token = csrfToken();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Leaderboard - Daily Arena</title>
  <link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="min-h-screen bg-slate-950 text-white">
  <main class="mx-auto max-w-3xl px-4 py-8">
    <a href="index.php" class="text-sky-300">Back</a>
    <h1 class="mt-6 text-3xl font-bold">Leaderboards</h1>
    <nav id="periodTabs" class="mt-5 flex flex-wrap gap-2" aria-label="Leaderboard period">
      <button data-period="daily" class="rounded-lg bg-sky-500 px-4 py-2 font-bold">Daily</button>
      <button data-period="weekly" class="rounded-lg bg-slate-800 px-4 py-2">Weekly</button>
      <button data-period="monthly" class="rounded-lg bg-slate-800 px-4 py-2">Monthly</button>
      <button data-period="all_time" class="rounded-lg bg-slate-800 px-4 py-2">All-Time</button>
    </nav>
    <div id="leaderboard" class="mt-6 space-y-2"></div>
    <section class="mt-10">
      <h2 class="text-xl font-bold">Around your rank</h2>
      <div id="aroundMe" class="mt-3 space-y-2" hidden></div>
    </section>
  </main>
  <script src="assets/js/leaderboard.js"></script>
</body>
</html>
