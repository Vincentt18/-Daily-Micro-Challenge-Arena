<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';

startSecureSession();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(405, ['error' => 'Method not allowed']);
}
$input = json_decode(file_get_contents('php://input') ?: '{}', true);
if (!is_array($input)) {
    jsonResponse(400, ['error' => 'Invalid JSON']);
}
verifyCsrfToken($input['csrf_token'] ?? null);
$token = (string) ($input['token'] ?? '');
if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
    jsonResponse(401, ['error' => 'Guest session could not be restored.']);
}

$pdo = database();
$limits = new App\Services\RateLimitService($pdo);
$clientIp = App\Services\ClientIpService::resolve();
if (!$limits->consume('guest_restore_ip', $clientIp, 10, 3600) ||
    !$limits->consume('guest_restore_token', hash('sha256', $token), 5, 3600)) {
    jsonResponse(429, ['error' => 'Guest restore limit reached. Try again later.']);
}

$pdo->beginTransaction();
try {
    $lookup = $pdo->prepare(
        'SELECT id,username,role FROM users
         WHERE guest_recovery_hash=:token_hash
           AND email LIKE "guest-%@local.invalid"
           AND is_banned=0
         LIMIT 1 FOR UPDATE'
    );
    $lookup->execute(['token_hash' => hash('sha256', $token)]);
    $guest = $lookup->fetch();
    if ($guest === false) {
        $pdo->rollBack();
        jsonResponse(401, ['error' => 'Guest session could not be restored.']);
    }

    $newToken = bin2hex(random_bytes(32));
    $update = $pdo->prepare(
        'UPDATE users
         SET guest_recovery_hash=:token_hash,last_seen_at=UTC_TIMESTAMP(3)
         WHERE id=:user_id'
    );
    $update->execute([
        'token_hash' => hash('sha256', $newToken),
        'user_id' => (int) $guest['id'],
    ]);
    $pdo->commit();

    session_regenerate_id(true);
    $_SESSION['guest_last_seen_refresh'] = time();
    $_SESSION['guest_recovery_token'] = $newToken;
    $_SESSION['user'] = [
        'id' => (int) $guest['id'],
        'username' => $guest['username'],
        'role' => $guest['role'],
        'is_guest' => true,
    ];
    jsonResponse(200, [
        'user' => ['id' => (int) $guest['id'], 'username' => $guest['username']],
        'recovery_token' => $newToken,
    ]);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Guest session restore failed: ' . $exception->getMessage());
    jsonResponse(500, ['error' => 'Guest session could not be restored.']);
}
