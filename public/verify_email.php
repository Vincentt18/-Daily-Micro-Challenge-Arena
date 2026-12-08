<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/security.php';
require_once dirname(__DIR__) . '/src/Services/AccountTokenService.php';
startSecureSession();

$token = (string) ($_POST['token'] ?? $_GET['token'] ?? '');
$csrf = csrfToken();
$message = '';
$userId = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken($_POST['csrf_token'] ?? null);
    $userId = (new App\Services\AccountTokenService(database()))->verifyEmail($token);
    $message = $userId === null
        ? 'This verification link is invalid, expired, or already used.'
        : 'Your email is verified. You can now sign in.';
} elseif (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
    $message = 'This verification link is invalid or expired.';
}
if ($userId !== null && isset($_SESSION['user']['id']) &&
    (int) $_SESSION['user']['id'] === $userId) {
    $user = database()->prepare('SELECT username,role FROM users WHERE id=:user_id');
    $user->execute(['user_id' => $userId]);
    $account = $user->fetch();
    if ($account !== false) {
        $_SESSION['user'] = [
            'id' => $userId,
            'username' => $account['username'],
            'role' => $account['role'],
            'is_guest' => false,
        ];
    }
}
?>
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Email verification</title><link rel="stylesheet" href="assets/css/app.css"></head>
<body class="min-h-screen bg-slate-950 text-white">
  <main class="mx-auto max-w-lg px-4 py-16">
    <h1 class="text-3xl font-bold">Email verification</h1>
    <?php if ($message !== ''): ?>
      <p class="mt-4 rounded bg-slate-900 p-4"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p>
      <a href="auth.php" class="mt-5 inline-block text-sky-300">Continue to sign in</a>
    <?php else: ?>
      <p class="mt-4 text-slate-300">Confirm your email address to activate the account.</p>
      <form method="post" class="mt-5">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
        <button class="rounded bg-sky-500 px-4 py-2 font-bold">Verify email</button>
      </form>
    <?php endif ?>
  </main>
</body>
</html>
