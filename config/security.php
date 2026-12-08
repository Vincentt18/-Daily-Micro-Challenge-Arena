<?php

declare(strict_types=1);

function cspNonce(): string
{
    if (!isset($GLOBALS['daily_arena_csp_nonce'])) {
        $GLOBALS['daily_arena_csp_nonce'] = base64_encode(random_bytes(18));
    }
    return $GLOBALS['daily_arena_csp_nonce'];
}

function startSecureSession(): void
{
    if (empty($GLOBALS['daily_arena_security_headers_sent'])) {
        $nonce = cspNonce();
        if (!headers_sent()) {
            header(
                "Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-{$nonce}'; " .
                "style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self' data:; " .
                "connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'"
            );
            header('X-Content-Type-Options: nosniff');
            header('Referrer-Policy: strict-origin-when-cross-origin');
            header('X-Frame-Options: DENY');
        }
        $GLOBALS['daily_arena_security_headers_sent'] = true;
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $sessionLifetime = 60 * 60 * 24 * 30;
    ini_set('session.gc_maxlifetime', (string) $sessionLifetime);
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => $sessionLifetime,
        'path' => '/',
        'domain' => '',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name(getenv('SESSION_NAME') ?: 'daily_arena_session');
    session_start();

    if (!isset($_SESSION['created_at'])) {
        $_SESSION['created_at'] = time();
    } elseif (time() - (int) $_SESSION['created_at'] > 1800) {
        session_regenerate_id(true);
        $_SESSION['created_at'] = time();
    }

    if (!empty($_SESSION['user']['is_guest']) &&
        time() - (int) ($_SESSION['guest_last_seen_refresh'] ?? 0) >= 900) {
        if (!function_exists('database')) {
            require_once __DIR__ . '/database.php';
        }
        $touch = database()->prepare(
            'UPDATE users SET last_seen_at=UTC_TIMESTAMP(3) WHERE id=:user_id AND email LIKE "guest-%@local.invalid"'
        );
        $touch->execute(['user_id' => (int) $_SESSION['user']['id']]);
        $_SESSION['guest_last_seen_refresh'] = time();
    }
}

function csrfToken(): string
{
    startSecureSession();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(?string $token): void
{
    startSecureSession();
    if (!is_string($token) || empty($_SESSION['csrf_token']) ||
        !hash_equals((string) $_SESSION['csrf_token'], $token)) {
        http_response_code(419);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Invalid CSRF token']);
        exit;
    }
}

function requireLogin(): array
{
    startSecureSession();
    $sessionUser = $_SESSION['user'] ?? null;
    if (!is_array($sessionUser) || !isset($sessionUser['id'])) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Authentication required']);
        exit;
    }
    if (!function_exists('database')) {
        require_once __DIR__ . '/database.php';
    }
    $statement = database()->prepare(
        'SELECT id,username,role,is_banned,email_verified_at
         FROM users WHERE id=:user_id LIMIT 1'
    );
    $statement->execute(['user_id' => (int) $sessionUser['id']]);
    $user = $statement->fetch();
    $isGuest = !empty($sessionUser['is_guest']);
    if ($user === false || (int) $user['is_banned'] === 1 ||
        (!$isGuest && $user['email_verified_at'] === null)) {
        unset($_SESSION['user']);
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Authentication required']);
        exit;
    }
    $_SESSION['user'] = [
        'id' => (int) $user['id'],
        'username' => $user['username'],
        'role' => $user['role'],
        'is_guest' => $isGuest,
    ];
    return $_SESSION['user'];
}
