<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';

startSecureSession();
$user = requireLogin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(405, ['error' => 'Method not allowed']);
}
$input = json_decode(file_get_contents('php://input') ?: '{}', true);
if (!is_array($input)) {
    jsonResponse(400, ['error' => 'Invalid JSON']);
}
verifyCsrfToken($input['csrf_token'] ?? null);

$challengeId = filter_var($input['challenge_id'] ?? null, FILTER_VALIDATE_INT);
if ($challengeId === false || $challengeId < 1) {
    jsonResponse(400, ['error' => 'Valid challenge_id is required']);
}
$action = (string) ($input['action'] ?? 'status');
if (!in_array($action, ['status', 'start', 'resume'], true)) {
    jsonResponse(400, ['error' => 'Unknown practice action']);
}

$pdo = database();
$today = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d');
$challengeStatement = $pdo->prepare(
    'SELECT * FROM challenges
     WHERE id=:challenge_id AND publish_date<:today AND is_active=1
     LIMIT 1'
);
$challengeStatement->execute(['challenge_id' => $challengeId, 'today' => $today]);
$challenge = $challengeStatement->fetch();
if ($challenge === false) {
    jsonResponse(404, ['error' => 'Past challenge not found']);
}

$findActive = $pdo->prepare(
    'SELECT id,started_at FROM practice_attempts
     WHERE user_id=:user_id AND challenge_id=:challenge_id AND submitted_at IS NULL
     ORDER BY id DESC LIMIT 1'
);
$findActive->execute(['user_id' => (int) $user['id'], 'challenge_id' => $challengeId]);
$attempt = $findActive->fetch();

if ($action === 'start' && $attempt === false) {
    $rateLimits = new App\Services\RateLimitService($pdo);
    $clientIp = App\Services\ClientIpService::resolve();
    if (!$rateLimits->consume('practice_start_user', (string) $user['id'], 20, 3600) ||
        !$rateLimits->consume('practice_start_ip', $clientIp, 60, 3600)) {
        jsonResponse(429, ['error' => 'Practice start limit reached. Try again later.']);
    }
    $startedAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.v');
    try {
        $insert = $pdo->prepare(
            'INSERT INTO practice_attempts (user_id,challenge_id,started_at)
             VALUES (:user_id,:challenge_id,:started_at)'
        );
        $insert->execute([
            'user_id' => (int) $user['id'],
            'challenge_id' => $challengeId,
            'started_at' => $startedAt,
        ]);
        $attempt = ['id' => (int) $pdo->lastInsertId(), 'started_at' => $startedAt];
    } catch (PDOException $exception) {
        if ($exception->getCode() !== '23000') {
            throw $exception;
        }
        $findActive->execute(['user_id' => (int) $user['id'], 'challenge_id' => $challengeId]);
        $attempt = $findActive->fetch();
        if ($attempt === false) {
            throw $exception;
        }
    }
}
if ($action === 'resume' && $attempt === false) {
    jsonResponse(409, ['error' => 'There is no active practice attempt']);
}

$details = [
    'title' => $challenge['title'],
    'category' => $challenge['category'],
    'difficulty' => $challenge['difficulty'],
    'time_limit_sec' => (int) $challenge['time_limit_sec'],
];
if (($action === 'start' || $action === 'resume') && $attempt !== false) {
    $content = json_decode((string) $challenge['content'], true, 512, JSON_THROW_ON_ERROR);
    $options = $content['options'] ?? [];
    if (is_array($options) && count($options) > 1) {
        mt_srand((int) $attempt['id'] + (int) $user['id']);
        shuffle($options);
        mt_srand();
    }
    $details = array_merge($details, [
        'id' => (int) $challenge['id'],
        'type' => $challenge['type'],
        'prompt' => $content['prompt'] ?? '',
        'options' => $options,
        'language_id' => $content['language_id'] ?? null,
    ]);
}

jsonResponse(200, [
    'challenge' => $details,
    'attempt' => [
        'started' => $attempt !== false,
        'id' => $attempt === false ? null : (int) $attempt['id'],
        'started_at' => $attempt['started_at'] ?? null,
    ],
    'server_time' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.v\Z'),
]);
