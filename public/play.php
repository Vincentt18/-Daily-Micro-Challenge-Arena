<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/security.php';
startSecureSession();
if (empty($_SESSION['user'])) {
    header('Location: auth.php');
    exit;
}
$token = csrfToken();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Arena - Daily Challenge</title>
  <link rel="stylesheet" href="assets/css/app.css">
  <script nonce="<?= htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') ?>">window.CSRF_TOKEN=<?= json_encode($token, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?>;</script>
</head>
<body class="min-h-screen bg-slate-950 text-white">
  <?php if (!empty($_SESSION['user']['is_guest'])): ?>
    <script nonce="<?= htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') ?>">
      localStorage.setItem('dailyArenaGuest', JSON.stringify({
        id: <?= (int) $_SESSION['user']['id'] ?>,
        username: <?= json_encode((string) $_SESSION['user']['username'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?>,
        recoveryToken: <?= json_encode((string) ($_SESSION['guest_recovery_token'] ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?>
      }));
    </script>
  <?php else: ?>
    <script nonce="<?= htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') ?>">localStorage.removeItem('dailyArenaGuest');</script>
  <?php endif ?>
  <main class="mx-auto max-w-3xl px-4 py-8">
    <div class="flex items-center justify-between">
      <a href="index.php" class="text-sky-300">Arena</a>
      <p>Time <strong id="challengeTimer">--:--</strong></p>
    </div>
    <section id="arena" class="mt-8 rounded-2xl border border-slate-800 bg-slate-900 p-6">
      <p class="text-slate-400">Loading today's challenge…</p>
    </section>
  </main>
  <script src="assets/js/app.js"></script>
  <script src="assets/js/share_card.js"></script>
  <script src="assets/js/arena.js"></script>
</body>
</html>
