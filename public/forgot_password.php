<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/security.php';
require_once dirname(__DIR__) . '/src/Services/RateLimitService.php';
require_once dirname(__DIR__) . '/src/Services/ClientIpService.php';
require_once dirname(__DIR__) . '/src/Services/AccountTokenService.php';
require_once dirname(__DIR__) . '/src/Services/EmailService.php';
startSecureSession();
$pdo = database();
$token = csrfToken();
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken($_POST['csrf_token'] ?? null);
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $ip = App\Services\ClientIpService::resolve();
    $limits = new App\Services\RateLimitService($pdo);
    if (!$limits->consume('password_reset_ip', $ip, 5, 3600) ||
        !$limits->consume('password_reset_email', $email, 3, 3600)) {
        http_response_code(429);
        $message = 'Too many requests. Try again later.';
    } else {
        $lookup = $pdo->prepare(
            'SELECT id FROM users
             WHERE email=:email AND email_verified_at IS NOT NULL
               AND password_hash IS NOT NULL AND is_banned=0
             LIMIT 1'
        );
        $lookup->execute(['email' => $email]);
        $userId = $lookup->fetchColumn();
        if ($userId !== false) {
            $resetToken = (new App\Services\AccountTokenService($pdo))
                ->issue((int) $userId, 'password_reset', 3600);
            try {
                $mailer = new App\Services\EmailService();
                $link = $mailer->appUrl() . '/reset_password.php?token=' . rawurlencode($resetToken);
                $mailer->send($email, 'Reset your Daily Arena password', "Reset your password within one hour:\n\n{$link}\n");
            } catch (RuntimeException $exception) {
                error_log('Password reset email delivery failed: ' . $exception->getMessage());
            }
        }
        $message = 'If an eligible account exists, password reset instructions will be sent.';
    }
}
?>
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Forgot password</title><link rel="stylesheet" href="assets/css/app.css"></head>
<body class="min-h-screen bg-slate-950 text-white">
  <main class="mx-auto max-w-md px-4 py-12">
    <a href="auth.php" class="text-sky-300">Back to sign in</a>
    <h1 class="mt-6 text-3xl font-bold">Reset your password</h1>
    <?php if ($message !== ''): ?><p class="mt-4 rounded bg-slate-900 p-3"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p><?php endif ?>
    <form method="post" class="mt-6 space-y-3">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
      <input name="email" type="email" required placeholder="Account email" class="w-full rounded bg-slate-900 px-4 py-3">
      <button class="w-full rounded bg-sky-500 py-3 font-bold">Send reset link</button>
    </form>
  </main>
</body>
</html>
