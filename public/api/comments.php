<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';

startSecureSession();
$user = requireLogin();
$pdo = database();

if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
    jsonResponse(405, ['error' => 'Method not allowed']);
}

$input = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input') ?: '{}', true);
    if (!is_array($input)) {
        jsonResponse(400, ['error' => 'Invalid JSON']);
    }
    verifyCsrfToken($input['csrf_token'] ?? null);
}
$challengeId = filter_var(
    $_SERVER['REQUEST_METHOD'] === 'POST' ? ($input['challenge_id'] ?? null) : ($_GET['challenge_id'] ?? null),
    FILTER_VALIDATE_INT
);
if ($challengeId === false || $challengeId < 1) {
    jsonResponse(400, ['error' => 'challenge_id is required']);
}

$gate = $pdo->prepare(
    'SELECT id FROM submissions
     WHERE user_id = :user_id
       AND challenge_id = :challenge_id
       AND submitted_at IS NOT NULL
     LIMIT 1'
);
$gate->execute(['user_id' => (int) $user['id'], 'challenge_id' => (int) $challengeId]);
if ($gate->fetch() === false) {
    jsonResponse(403, ['error' => 'Comments unlock after you complete this challenge']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($input['action'] ?? 'post');
    if ($action === 'delete') {
        $commentId = filter_var($input['comment_id'] ?? null, FILTER_VALIDATE_INT);
        if ($commentId === false || $commentId < 1) {
            jsonResponse(422, ['error' => 'Valid comment_id is required']);
        }
        $delete = $pdo->prepare(
            'UPDATE comments SET deleted_at=COALESCE(deleted_at,UTC_TIMESTAMP(3))
             WHERE id=:comment_id AND challenge_id=:challenge_id
               AND deleted_at IS NULL
               AND (user_id=:user_id OR :user_role="admin")'
        );
        $delete->execute([
            'comment_id' => $commentId,
            'challenge_id' => (int) $challengeId,
            'user_id' => (int) $user['id'],
            'user_role' => $user['role'],
        ]);
        if ($delete->rowCount() !== 1) {
            jsonResponse(404, ['error' => 'Comment not found or cannot be deleted']);
        }
        jsonResponse(200, ['status' => 'deleted']);
    }
    if ($action !== 'post') {
        jsonResponse(400, ['error' => 'Unknown comment action']);
    }
    $rateLimits = new App\Services\RateLimitService($pdo);
    if (!$rateLimits->consume('comment_user', (string) $user['id'], 5, 60) ||
        !$rateLimits->consume(
            'comment_ip',
            App\Services\ClientIpService::resolve(),
            30,
            60
        )) {
        jsonResponse(429, ['error' => 'You are posting comments too quickly']);
    }
    $body = trim((string) ($input['body'] ?? ''));
    if ($body === '' || strlen($body) > 1000) {
        jsonResponse(422, ['error' => 'Comment must be between 1 and 1000 characters']);
    }
    $insert = $pdo->prepare(
        'INSERT INTO comments (challenge_id,user_id,body) VALUES (:challenge_id,:user_id,:body)'
    );
    $insert->execute([
        'challenge_id' => (int) $challengeId,
        'user_id' => (int) $user['id'],
        'body' => $body,
    ]);
}

$statement = $pdo->prepare(
    'SELECT c.id,
            CASE WHEN c.deleted_at IS NULL THEN c.body ELSE "[comment removed]" END body,
            c.created_at,u.username,
            CASE WHEN c.deleted_at IS NULL
                      AND (c.user_id=:viewer_id OR :viewer_role="admin")
                 THEN 1 ELSE 0 END can_delete,
            CASE WHEN c.deleted_at IS NULL AND c.user_id<>:reporter_id
                 THEN 1 ELSE 0 END can_report
     FROM comments c
     JOIN users u ON u.id=c.user_id
     WHERE c.challenge_id=:challenge_id
     ORDER BY c.created_at DESC
     LIMIT 100'
);
$statement->execute([
    'viewer_id' => (int) $user['id'],
    'viewer_role' => $user['role'],
    'reporter_id' => (int) $user['id'],
    'challenge_id' => (int) $challengeId,
]);
jsonResponse(200, ['comments' => $statement->fetchAll()]);
