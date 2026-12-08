<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

require_once dirname(__DIR__) . '/config/database.php';

$email = strtolower(trim((string) ($argv[1] ?? '')));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php bin/promote_admin.php <verified-account-email>\n");
    exit(2);
}

$pdo = database();
$lookup = $pdo->prepare(
    'SELECT id,email_verified_at,is_banned FROM users WHERE email=:email LIMIT 1'
);
$lookup->execute(['email' => $email]);
$user = $lookup->fetch();
if ($user === false || $user['email_verified_at'] === null || (int) $user['is_banned'] === 1) {
    fwrite(STDERR, "A verified, active account with that email is required.\n");
    exit(1);
}

$promote = $pdo->prepare('UPDATE users SET role="admin" WHERE id=:user_id');
$promote->execute(['user_id' => (int) $user['id']]);
fwrite(STDOUT, "Administrator role granted.\n");
