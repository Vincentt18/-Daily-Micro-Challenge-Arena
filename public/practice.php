<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/security.php';
startSecureSession();
if (empty($_SESSION['user'])) {
    header('Location: auth.php?next=' . rawurlencode('practice.php?id=' . (string) ($_GET['id'] ?? '')));
    exit;
}

$challengeId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($challengeId === false || $challengeId < 1) {
    http_response_code(400);
    exit('Invalid practice challenge.');
}
$statement = database()->prepare(
    'SELECT title FROM challenges
     WHERE id=:challenge_id AND publish_date<UTC_DATE() AND is_active=1
     LIMIT 1'
);
$statement->execute(['challenge_id' => $challengeId]);
$challenge = $statement->fetch();
if ($challenge === false) {
    http_response_code(404);
    exit('Past challenge not found.');
}
$token = csrfToken();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Practice - <?= htmlspecialchars($challenge['title'], ENT_QUOTES, 'UTF-8') ?></title>
  <link rel="stylesheet" href="assets/css/app.css">
  <script nonce="<?= htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') ?>">
    window.CSRF_TOKEN=<?= json_encode($token, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?>;
    window.PRACTICE_CHALLENGE_ID=<?= (int) $challengeId ?>;
  </script>
</head>
<body class="min-h-screen bg-slate-950 text-white">
  <main class="mx-auto max-w-3xl px-4 py-8">
    <div class="flex items-center justify-between">
      <a href="archive.php" class="text-sky-300">Back to archive</a>
      <p>Time <strong id="challengeTimer">--:--</strong></p>
    </div>
    <p class="mt-4 text-sm text-amber-300">Practice only — no leaderboard points, streak, or rating changes.</p>
    <section id="arena" class="mt-5 rounded-2xl border border-slate-800 bg-slate-900 p-6">
      <p class="text-slate-400">Loading practice challenge…</p>
    </section>
  </main>
  <script src="assets/js/app.js"></script>
  <script src="assets/js/practice.js"></script>
</body>
</html>
