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
session_write_close();

$challengeId = filter_var($input['challenge_id'] ?? null, FILTER_VALIDATE_INT);
$attemptId = filter_var($input['attempt_id'] ?? null, FILTER_VALIDATE_INT);
$timeoutRequested = ($input['timeout'] ?? false) === true;
if ($challengeId === false || $challengeId < 1 || $attemptId === false || $attemptId < 1) {
    jsonResponse(400, ['error' => 'Valid challenge and attempt IDs are required']);
}
if (!array_key_exists('answer', $input) && !$timeoutRequested) {
    jsonResponse(400, ['error' => 'answer is required']);
}
$answer = $timeoutRequested ? ['timeout' => true] : $input['answer'];
try {
    $encodedAnswer = json_encode($answer, JSON_THROW_ON_ERROR);
} catch (JsonException $exception) {
    jsonResponse(400, ['error' => 'Answer must be valid JSON data']);
}
if (strlen($encodedAnswer) > 50000) {
    jsonResponse(413, ['error' => 'Answer exceeds the 50 KB limit']);
}

$pdo = database();
$challengeStatement = $pdo->prepare(
    'SELECT * FROM challenges WHERE id=:challenge_id AND publish_date<UTC_DATE() LIMIT 1'
);
$challengeStatement->execute(['challenge_id' => $challengeId]);
$challenge = $challengeStatement->fetch();
if ($challenge === false) {
    jsonResponse(404, ['error' => 'Past challenge not found']);
}
$attemptStatement = $pdo->prepare(
    'SELECT id,started_at,submitted_at FROM practice_attempts
     WHERE id=:attempt_id AND user_id=:user_id AND challenge_id=:challenge_id
     LIMIT 1'
);
$attemptStatement->execute([
    'attempt_id' => $attemptId,
    'user_id' => (int) $user['id'],
    'challenge_id' => $challengeId,
]);
$attempt = $attemptStatement->fetch();
if ($attempt === false) {
    jsonResponse(404, ['error' => 'Practice attempt not found']);
}
if ($attempt['submitted_at'] !== null) {
    jsonResponse(409, ['error' => 'This practice attempt is already submitted']);
}

$timer = new App\Services\TimerService($pdo);
$submittedAt = $timer->utcNow();
$elapsed = $timer->elapsedSeconds((string) $attempt['started_at'], $submittedAt);
if ($timeoutRequested && $elapsed < (int) $challenge['time_limit_sec']) {
    jsonResponse(409, ['error' => 'The practice timer has not expired']);
}
$timedOut = $timeoutRequested ||
    $elapsed > (int) $challenge['time_limit_sec'] + App\Services\ScoringEngine::GRACE_SECONDS;
$rateLimits = new App\Services\RateLimitService($pdo);
$clientIp = App\Services\ClientIpService::resolve();
if (!$rateLimits->consume('practice_submit_user', (string) $user['id'], 10, 3600) ||
    !$rateLimits->consume('practice_submit_ip', $clientIp, 30, 3600)) {
    jsonResponse(429, ['error' => 'Practice submission limit reached. Try again later.']);
}
if ($challenge['type'] === 'code' && !$timedOut &&
    (!$rateLimits->consume('practice_code_user', (string) $user['id'], 3, 3600) ||
        !$rateLimits->consume('practice_code_ip', $clientIp, 10, 3600))) {
    jsonResponse(429, ['error' => 'Code practice limit reached. Try again later.']);
}
$graded = ['accuracy' => 0.0, 'correct_answer' => null, 'explanation' => null];
if (!$timedOut) {
    try {
        $graded = (new App\Services\ChallengeGrader())->grade($challenge, $answer);
    } catch (InvalidArgumentException $exception) {
        jsonResponse(422, ['error' => 'Challenge answer configuration is invalid']);
    } catch (RuntimeException $exception) {
        error_log('Practice evaluation failed: ' . $exception->getMessage());
        jsonResponse(503, ['error' => 'Challenge evaluation is temporarily unavailable']);
    }
}

$pdo->beginTransaction();
try {
    $update = $pdo->prepare(
        'UPDATE practice_attempts
         SET user_answer=:answer,submitted_at=:submitted_at,accuracy=:accuracy
         WHERE id=:attempt_id AND user_id=:user_id AND submitted_at IS NULL'
    );
    $update->execute([
        'answer' => json_encode($timedOut ? ['timeout' => true] : $answer, JSON_THROW_ON_ERROR),
        'submitted_at' => $timer->formatUtc($submittedAt),
        'accuracy' => (float) $graded['accuracy'],
        'attempt_id' => $attemptId,
        'user_id' => (int) $user['id'],
    ]);
    if ($update->rowCount() !== 1) {
        throw new RuntimeException('Practice attempt changed before it could be saved.');
    }
    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Practice submission failed: ' . $exception->getMessage());
    jsonResponse(500, ['error' => 'Could not save your practice result. Please try again.']);
}

jsonResponse(200, [
    'accuracy' => (float) $graded['accuracy'],
    'time_taken_sec' => $elapsed,
    'correct_answer' => $graded['correct_answer'],
    'explanation' => $graded['explanation'],
    'timed_out' => $timedOut,
    'ranked' => false,
    'can_practice_again' => true,
]);
