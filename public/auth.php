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
$rateLimits = new App\Services\RateLimitService($pdo);
$clientIp = App\Services\ClientIpService::resolve();
$error = '';
$success = '';
$next = (string) ($_POST['next'] ?? $_GET['next'] ?? 'play.php');
if (!preg_match('/^(?:play\.php|practice\.php\?id=\d+)$/', $next)) {
    $next = 'play.php';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    verifyCsrfToken($_POST['csrf_token'] ?? null);

    if ($action === 'logout') {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => 'Lax',
            ]);
        }
        session_destroy();
        header('Location: auth.php');
        exit;
    }

    if ($action === 'guest') {
        $allowedHourly = $rateLimits->consume('guest_ip_hour', $clientIp, 3, 3600);
        $allowedDaily = $rateLimits->consume('guest_ip_day', $clientIp, 10, 86400);
        if (!$allowedHourly || !$allowedDaily) {
            http_response_code(429);
            $error = 'Guest account limit reached. Try again later or sign in.';
        } else {
            $suffix = bin2hex(random_bytes(5));
            $username = 'Guest-' . $suffix;
            $guestRecoveryToken = bin2hex(random_bytes(32));
            $insert = $pdo->prepare(
                'INSERT INTO users (username,email,guest_recovery_hash,last_seen_at)
                 VALUES (:username,:email,:guest_recovery_hash,UTC_TIMESTAMP(3))'
            );
            $insert->execute([
                'username' => $username,
                'email' => 'guest-' . $suffix . '@local.invalid',
                'guest_recovery_hash' => hash('sha256', $guestRecoveryToken),
            ]);
            session_regenerate_id(true);
            $_SESSION['guest_last_seen_refresh'] = time();
            $_SESSION['guest_recovery_token'] = $guestRecoveryToken;
            $_SESSION['user'] = [
                'id' => (int) $pdo->lastInsertId(),
                'username' => $username,
                'role' => 'user',
                'is_guest' => true,
            ];
            header('Location: ' . $next);
            exit;
        }
    }

    if ($action === 'register') {
        $username = trim((string) ($_POST['username'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        if (!preg_match('/^[a-zA-Z0-9_-]{3,40}$/', $username) ||
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            strlen($password) < 10 || strlen($password) > 128) {
            $error = 'Use a 3-40 character username and a password between 10 and 128 bytes.';
        } elseif (!$rateLimits->consume('register_ip', $clientIp, 5, 3600)) {
            $retryAfter = 3600 - (time() % 3600);
            http_response_code(429);
            header('Retry-After: ' . $retryAfter);
            $error = 'Too many registration attempts. Try again after ' .
                gmdate('H:i', time() + $retryAfter) . ' UTC.';
        } else {
            $algorithm = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
            $userId = 0;
            $isGuest = !empty($_SESSION['user']['is_guest']);
            if ($isGuest) {
                $update = $pdo->prepare(
                    'UPDATE users
                     SET username=:username,email=:email,password_hash=:password_hash,
                         email_verified_at=NULL,guest_recovery_hash=NULL
                     WHERE id=:id'
                );
                try {
                    $update->execute([
                        'username' => $username,
                        'email' => $email,
                        'password_hash' => password_hash($password, $algorithm),
                        'id' => (int) $_SESSION['user']['id'],
                    ]);
                    $userId = (int) $_SESSION['user']['id'];
                    unset($_SESSION['guest_recovery_token']);
                } catch (PDOException $exception) {
                    if ($exception->getCode() !== '23000') {
                        throw $exception;
                    }
                    $success = 'If the address can be used, verification instructions will be sent.';
                }
            } else {
                $insert = $pdo->prepare(
                    'INSERT INTO users (username,email,password_hash,email_verified_at)
                     VALUES (:username,:email,:password_hash,NULL)'
                );
                try {
                    $insert->execute([
                        'username' => $username,
                        'email' => $email,
                        'password_hash' => password_hash($password, $algorithm),
                    ]);
                    $userId = (int) $pdo->lastInsertId();
                } catch (PDOException $exception) {
                    if ($exception->getCode() !== '23000') {
                        throw $exception;
                    }
                    $success = 'If the address can be used, verification instructions will be sent.';
                }
            }
            if ($userId > 0) {
                if ($isGuest) {
                    $_SESSION['user']['username'] = $username;
                }
                $verificationToken = (new App\Services\AccountTokenService($pdo))
                    ->issue($userId, 'verify_email', 86400);
                try {
                    $mailer = new App\Services\EmailService();
                    $link = $mailer->appUrl() . '/verify_email.php?token=' . rawurlencode($verificationToken);
                    $mailer->send($email, 'Verify your Daily Arena account', "Verify your email within 24 hours:\n\n{$link}\n");
                    $success = 'If the address can be used, verification instructions will be sent.';
                } catch (RuntimeException $exception) {
                    error_log('Verification email delivery failed: ' . $exception->getMessage());
                    $success = 'If the address can be used, verification instructions will be sent.';
                }
            }
        }
    }

    if ($action === 'resend_verification') {
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $allowed = $rateLimits->consume('verify_email_ip', $clientIp, 5, 3600) &&
            $rateLimits->consume('verify_email_address', $email, 3, 3600);
        if (!$allowed) {
            http_response_code(429);
            $error = 'Too many verification requests. Try again later.';
        } else {
            $lookup = $pdo->prepare(
                'SELECT id FROM users
                 WHERE email=:email AND email_verified_at IS NULL AND is_banned=0
                   AND email NOT LIKE "%@local.invalid"
                 LIMIT 1'
            );
            $lookup->execute(['email' => $email]);
            $userId = $lookup->fetchColumn();
            if ($userId !== false) {
                $verificationToken = (new App\Services\AccountTokenService($pdo))
                    ->issue((int) $userId, 'verify_email', 86400);
                try {
                    $mailer = new App\Services\EmailService();
                    $link = $mailer->appUrl() . '/verify_email.php?token=' . rawurlencode($verificationToken);
                    $mailer->send($email, 'Verify your Daily Arena account', "Verify your email within 24 hours:\n\n{$link}\n");
                } catch (RuntimeException $exception) {
                    error_log('Verification email resend failed: ' . $exception->getMessage());
                }
            }
            $success = 'If that account needs verification, a message will be sent.';
        }
    }

    if ($action === 'login') {
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $allowedByIp = $rateLimits->consume('login_ip', $clientIp, 10, 900);
        $allowedByEmail = $rateLimits->consume('login_email', $email, 8, 900);
        if (!$allowedByIp || !$allowedByEmail) {
            http_response_code(429);
            $error = 'Too many sign-in attempts. Try again later.';
        } else {
        $statement = $pdo->prepare(
            'SELECT id,username,password_hash,role,is_banned,email_verified_at
             FROM users WHERE email = :email LIMIT 1'
        );
        $statement->execute(['email' => $email]);
        $user = $statement->fetch();
        if (!$user || (int) $user['is_banned'] === 1 ||
            strlen($password) > 128 ||
            !is_string($user['password_hash']) ||
            !password_verify($password, $user['password_hash'])) {
            $error = 'Invalid credentials.';
        } elseif ($user['email_verified_at'] === null) {
            $error = 'Verify your email before signing in.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'id' => (int) $user['id'],
                'username' => $user['username'],
                'role' => $user['role'],
                'is_guest' => false,
            ];
            header('Location: ' . $next);
            exit;
        }
        }
    }
}

$token = csrfToken();
$restoreCsrfToken = json_encode(
    $token,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR
);
$restoreNext = json_encode(
    $next,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR
);
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Sign in - Daily Arena</title>
  <link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="min-h-screen bg-slate-950 text-white">
  <main class="mx-auto max-w-md px-4 py-12">
    <a href="index.php" class="text-sm text-sky-300">Back to arena</a>
    <h1 class="mt-6 text-3xl font-bold">Enter the arena</h1>
    <?php if ($error !== ''): ?>
      <p class="mt-4 rounded border border-red-400/30 bg-red-400/10 p-3 text-red-200"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif ?>
    <?php if ($success !== ''): ?>
      <p class="mt-4 rounded border border-emerald-400/30 bg-emerald-400/10 p-3 text-emerald-200"><?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></p>
    <?php endif ?>
    <form class="mt-6 space-y-3" method="post">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="action" value="login">
      <input type="hidden" name="next" value="<?= htmlspecialchars($next, ENT_QUOTES, 'UTF-8') ?>">
      <input name="email" type="email" required placeholder="Email" class="w-full rounded bg-slate-900 px-4 py-3">
      <input name="password" type="password" maxlength="128" required placeholder="Password" class="w-full rounded bg-slate-900 px-4 py-3">
      <button class="w-full rounded bg-sky-500 py-3 font-bold">Sign in</button>
    </form>
    <form class="mt-3 space-y-3" method="post">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="action" value="register">
      <input type="hidden" name="next" value="<?= htmlspecialchars($next, ENT_QUOTES, 'UTF-8') ?>">
      <input name="username" required placeholder="Username" class="w-full rounded bg-slate-900 px-4 py-3">
      <input name="email" type="email" required placeholder="Email" class="w-full rounded bg-slate-900 px-4 py-3">
      <input name="password" type="password" minlength="10" maxlength="128" required placeholder="Password (10+ characters; 128-byte max)" class="w-full rounded bg-slate-900 px-4 py-3">
      <button class="w-full rounded border border-slate-700 py-3 font-bold">Create account</button>
    </form>
    <form class="mt-3" method="post">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="action" value="guest">
      <input type="hidden" name="next" value="<?= htmlspecialchars($next, ENT_QUOTES, 'UTF-8') ?>">
      <button class="w-full rounded bg-emerald-500 py-3 font-bold">Try It as Guest</button>
    </form>
    <a class="mt-4 block text-sm text-sky-300" href="forgot_password.php">Forgot password?</a>
    <form method="post" class="mt-6 space-y-3 border-t border-slate-800 pt-5">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="action" value="resend_verification">
      <label class="block text-sm text-slate-300">Need another verification email?
        <input name="email" type="email" required placeholder="Email address" class="mt-2 w-full rounded bg-slate-900 px-4 py-3">
      </label>
      <button class="w-full rounded border border-slate-700 py-3 font-bold">Resend verification link</button>
    </form>
  </main>
  <?php if (empty($_SESSION['user'])): ?>
    <p id="guestRestoreStatus" class="mx-auto max-w-md px-4 text-sm text-slate-400" role="status"></p>
    <script nonce="<?= htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') ?>">
      (() => {
        let guest;
        try {
          guest = JSON.parse(localStorage.getItem('dailyArenaGuest') || 'null');
        } catch {
          guest = null;
        }
        if (!guest) return;
        const status = document.getElementById('guestRestoreStatus');
        if (!/^[a-f0-9]{64}$/.test(guest.recoveryToken || '')) {
          status.textContent = 'This saved guest session cannot be restored. Start a new guest session.';
          return;
        }
        status.textContent = 'Restoring your guest session…';
        fetch('api/guest_restore.php', {
          method: 'POST',
          headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
          credentials: 'same-origin',
          body: JSON.stringify({
            token: guest.recoveryToken,
            csrf_token: <?= $restoreCsrfToken ?>
          })
        }).then(async response => {
          const result = await response.json();
          if (!response.ok) throw new Error(result.error || 'Guest session could not be restored.');
          guest.id = result.user.id;
          guest.username = result.user.username;
          guest.recoveryToken = result.recovery_token;
          localStorage.setItem('dailyArenaGuest', JSON.stringify(guest));
          location.replace(<?= $restoreNext ?>);
        }).catch(error => {
          status.textContent = error.message;
        });
      })();
    </script>
  <?php endif ?>
</body>
</html>
