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
$action = (string) ($input['action'] ?? 'status');
if (!in_array($action, ['status', 'start', 'resume'], true)) {
    jsonResponse(400, ['error' => 'Unknown challenge action']);
}

$pdo = database();
$challengeRepository = new App\Repositories\ChallengeRepository($pdo);
$submissionRepository = new App\Repositories\SubmissionRepository($pdo);
$today = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d');
$challenge = $challengeRepository->findForDate($today);

if ($challenge === null) {
    jsonResponse(404, ['error' => 'No challenge is scheduled for today']);
}

$attempt = $submissionRepository->findAttempt((int) $user['id'], (int) $challenge['id']);
if ($action === 'start' && $attempt === null) {
    $startedAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
        ->format('Y-m-d H:i:s.v');
    $attempt = $submissionRepository->start((int) $user['id'], (int) $challenge['id'], $startedAt);
}
if ($action === 'resume' && ($attempt === null || $attempt['submitted_at'] !== null)) {
    jsonResponse(409, ['error' => 'There is no active challenge attempt to resume']);
}

$content = json_decode((string) $challenge['content'], true, 512, JSON_THROW_ON_ERROR);
$options = $content['options'] ?? [];

$seed = (int) $user['id'] + (int) $challenge['id'];
if (($action === 'start' || $action === 'resume') && is_array($options) && count($options) > 1) {
    $shuffled = $options;
    mt_srand($seed);
    shuffle($shuffled);
    mt_srand();
    $content['options'] = $shuffled;
}

$challengeDetails = [
    'title' => $challenge['title'],
    'category' => $challenge['category'],
    'difficulty' => $challenge['difficulty'],
    'time_limit_sec' => (int) $challenge['time_limit_sec'],
];
if ($action === 'start' || $action === 'resume') {
    $challengeDetails = array_merge(
        [
            'id' => (int) $challenge['id'],
            'type' => $challenge['type'],
        ],
        $challengeDetails,
        [
            'prompt' => $content['prompt'] ?? '',
            'options' => $content['options'] ?? [],
            'language_id' => $content['language_id'] ?? null,
        ]
    );
}

jsonResponse(200, [
    'challenge' => $challengeDetails,
    'attempt' => [
        'started' => $attempt !== null,
        'started_at' => $attempt['started_at'] ?? null,
        'submitted' => $attempt !== null && $attempt['submitted_at'] !== null,
    ],
    'server_time' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))
        ->format('Y-m-d\TH:i:s.v\Z'),
]);
