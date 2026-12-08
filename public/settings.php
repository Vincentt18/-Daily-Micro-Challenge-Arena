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
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken($_POST['csrf_token'] ?? null);
    if (($_POST['action'] ?? '') === 'delete_account') {
        $delete = $pdo->prepare('DELETE FROM users WHERE id=:user_id');
        $delete->execute(['user_id' => $userId]);
        $_SESSION = [];
        session_destroy();
        header('Location: auth.php');
        exit;
    }
    $privacy = in_array($_POST['privacy'] ?? '', ['public', 'friends', 'private'], true)
        ? (string) $_POST['privacy'] : null;
    if ($privacy === null) {
        http_response_code(422);
        $message = 'Choose a valid privacy setting.';
    } else {
        $statement = $pdo->prepare(
            'UPDATE users SET privacy_mode = :privacy
             WHERE id = :user_id'
        );
        $statement->execute([
            'privacy' => $privacy,
            'user_id' => $userId,
        ]);
        $message = 'Settings saved.';
    }
}
$statement = $pdo->prepare(
    'SELECT privacy_mode
     FROM users WHERE id = :user_id'
);
$statement->execute(['user_id' => $userId]);
$settings = $statement->fetch() ?: ['privacy_mode' => 'public'];
$privacySetting = in_array($settings['privacy_mode'], ['public', 'friends', 'private'], true)
    ? $settings['privacy_mode'] : 'private';
$token = csrfToken();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Settings - Daily Arena</title>
  <link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="min-h-screen bg-slate-950 text-white">
  <main class="mx-auto max-w-xl px-4 py-8">
    <a href="index.php" class="text-sky-300">Back</a>
    <h1 class="mt-6 text-3xl font-bold">Settings</h1>
    <?php if ($message !== ''): ?><p class="mt-4 rounded border border-emerald-400/30 bg-emerald-400/10 p-3"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p><?php endif ?>
    <form method="post" class="mt-6 space-y-5">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
      <label class="block">
        <span class="mb-2 block">Privacy</span>
        <select name="privacy" class="w-full rounded bg-slate-900 px-4 py-3">
          <?php foreach (['public','friends','private'] as $privacy): ?>
            <option value="<?= $privacy ?>" <?= $privacySetting === $privacy ? 'selected' : '' ?>><?= ucfirst($privacy) ?></option>
          <?php endforeach ?>
        </select>
      </label>
      <p class="text-sm text-slate-400">Public profiles appear on public boards. Friends-only profiles appear only to accepted friends and you; private profiles appear only to you. Challenge timers use UTC; email notification controls are not available yet.</p>
      <button class="w-full rounded bg-sky-500 py-3 font-bold">Save settings</button>
    </form>
    <form method="post" class="mt-8 rounded border border-red-400/30 p-4" data-confirm="Delete your account permanently?">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="action" value="delete_account">
      <button class="w-full rounded border border-red-400 py-3 font-bold text-red-300">Delete Account</button>
    </form>
  </main>
  <script src="assets/js/confirm-actions.js"></script>
</body>
</html>
