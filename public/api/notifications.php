<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';

startSecureSession();
$user = requireLogin();
$pdo = database();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $statement = $pdo->prepare(
        'SELECT id,type,payload,is_read,created_at
         FROM notifications
         WHERE user_id=:user_id
         ORDER BY created_at DESC
         LIMIT 100'
    );
    $statement->execute(['user_id' => (int) $user['id']]);
    jsonResponse(200, ['notifications' => $statement->fetchAll()]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input') ?: '{}', true);
    if (!is_array($input)) {
        jsonResponse(400, ['error' => 'Invalid JSON']);
    }
    verifyCsrfToken($input['csrf_token'] ?? null);
    $statement = $pdo->prepare(
        'UPDATE notifications SET is_read=1
         WHERE user_id=:user_id'
    );
    $statement->execute(['user_id' => (int) $user['id']]);
    jsonResponse(200, ['status' => 'read']);
}

jsonResponse(405, ['error' => 'Method not allowed']);
