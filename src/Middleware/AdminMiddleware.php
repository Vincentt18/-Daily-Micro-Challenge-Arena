<?php

declare(strict_types=1);

namespace App\Middleware;

final class AdminMiddleware
{
    public static function requireAdmin(): array
    {
        startSecureSession();
        $sessionUser = $_SESSION['user'] ?? null;
        if (!is_array($sessionUser) || !isset($sessionUser['id'])) {
            http_response_code(403);
            header('Location: ../auth.php');
            exit;
        }
        $statement = database()->prepare(
            'SELECT id,username,role,is_banned,email_verified_at
             FROM users WHERE id=:user_id LIMIT 1'
        );
        $statement->execute(['user_id' => (int) $sessionUser['id']]);
        $user = $statement->fetch();
        if ($user === false || $user['role'] !== 'admin' ||
            (int) $user['is_banned'] === 1 || $user['email_verified_at'] === null) {
            http_response_code(403);
            header('Location: ../auth.php');
            exit;
        }
        $_SESSION['user'] = array_merge($sessionUser, [
            'username' => $user['username'],
            'role' => $user['role'],
            'is_guest' => false,
        ]);
        return $user;
    }
}
