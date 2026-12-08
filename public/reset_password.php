<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/security.php';
require_once dirname(__DIR__) . '/src/Services/AccountTokenService.php';
startSecureSession();
$pdo = database();
$token = csrfToken();
$resetToken = (string) ($_POST['token'] ?? $_GET['token'] ?? '');
$error = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken($_POST['csrf_token'] ?? null);
    $password = (string) ($_POST['password'] ?? '');
    $confirmation = (string) ($_POST['password_confirmation'] ?? '');
    if (strlen($password) < 10 || strlen($password) > 128) {
        $error = 'Choose a password between 10 and 128 bytes.';
    } elseif (!hash_equals($password, $confirmation)) {
        $error = 'The password confirmation does not match.';
    } else {
        $algorithm = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        $userId = (new App\Services\AccountTokenService($pdo))
            ->resetPassword($resetToken, password_hash($password, $algorithm));
        if ($userId === null) {
            $error = 'This reset link is invalid, expired, or already used.';
        } else {
            $success = true;
        }
    }
}
$validTokenFormat = preg_match('/^[a-f0-9]{64}$/', $resetToken) === 1;
?>
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Choose a new password</title><link rel="stylesheet" href="assets/css/app.css"></head>
<body class="min-h-screen bg-slate-950 text-white">
  <main class="mx-auto max-w-md px-4 py-12">
    <h1 class="text-3xl font-bold">Choose a new password</h1>
    <?php if ($success): ?>
      <p class="mt-4 rounded bg-emerald-900 p-3">Password updated. Sign in with your new password.</p>
      <a href="auth.php" class="mt-4 inline-block text-sky-300">Sign in</a>
    <?php elseif (!$validTokenFormat): ?>
      <p class="mt-4 rounded bg-red-900 p-3">This reset link is invalid or expired.</p>
    <?php else: ?>
      <?php if ($error !== ''): ?><p class="mt-4 rounded bg-red-900 p-3"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p><?php endif ?>
      <form method="post" class="mt-6 space-y-3">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="token" value="<?= htmlspecialchars($resetToken, ENT_QUOTES, 'UTF-8') ?>">
        <input name="password" type="password" minlength="10" maxlength="128" required autocomplete="new-password" placeholder="New password" class="w-full rounded bg-slate-900 px-4 py-3">
        <input name="password_confirmation" type="password" minlength="10" maxlength="128" required autocomplete="new-password" placeholder="Confirm password" class="w-full rounded bg-slate-900 px-4 py-3">
        <button class="w-full rounded bg-sky-500 py-3 font-bold">Update password</button>
      </form>
    <?php endif ?>
  </main>
</body>
</html>
