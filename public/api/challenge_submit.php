<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';
require_once dirname(__DIR__, 2) . '/src/Services/LeaderboardService.php';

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
if ($challengeId === false) {
    jsonResponse(400, ['error' => 'challenge_id is required']);
}
if (!array_key_exists('answer', $input) && ($input['timeout'] ?? false) !== true) {
    jsonResponse(400, ['error' => 'answer is required']);
}
$timeoutRequested = ($input['timeout'] ?? false) === true;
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
$challengeRepository = new App\Repositories\ChallengeRepository($pdo);
$submissionRepository = new App\Repositories\SubmissionRepository($pdo);
$scoringEngine = new App\Services\ScoringEngine();
$timerService = new App\Services\TimerService($pdo);

$challenge = $challengeRepository->findById((int) $challengeId);
if ($challenge === null) {
    jsonResponse(404, ['error' => 'Challenge not found']);
}
if ((string) $challenge['publish_date'] !== (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d')) {
    jsonResponse(409, ['error' => 'Only today\'s challenge can be submitted']);
}
$attempt = $submissionRepository->findAttempt((int) $user['id'], (int) $challengeId);
if ($attempt === null) {
    jsonResponse(409, ['error' => 'Start the challenge before submitting']);
}
if ($attempt['submitted_at'] !== null) {
    jsonResponse(409, ['error' => 'This attempt has already been submitted']);
}

$submittedAt = $timerService->utcNow();
$submittedAtText = $timerService->formatUtc($submittedAt);

try {
    $elapsed = $timerService->elapsedSeconds((string) $attempt['started_at'], $submittedAt);
} catch (InvalidArgumentException $exception) {
    jsonResponse(422, ['error' => $exception->getMessage()]);
}

if ($timeoutRequested && $elapsed < (int) $challenge['time_limit_sec']) {
    jsonResponse(409, ['error' => 'The challenge timer has not expired']);
}
$isTimeout = $timeoutRequested || $elapsed > (int) $challenge['time_limit_sec'] + App\Services\ScoringEngine::GRACE_SECONDS;
if ($challenge['type'] === 'code' && !$isTimeout) {
    $rateLimits = new App\Services\RateLimitService($pdo);
    $clientIp = App\Services\ClientIpService::resolve();
    if (!$rateLimits->consume('code_run_user', (string) $user['id'], 3, 3600) ||
        !$rateLimits->consume('code_run_ip', $clientIp, 10, 3600)) {
        jsonResponse(429, ['error' => 'Code execution limit reached. Try again later.']);
    }
}
$graded = ['accuracy' => 0.0, 'correct_answer' => null, 'explanation' => null];
if (!$isTimeout) {
    try {
        $graded = (new App\Services\ChallengeGrader())->grade($challenge, $answer);
    } catch (InvalidArgumentException $exception) {
        jsonResponse(422, ['error' => 'Challenge answer configuration is invalid']);
    } catch (RuntimeException $exception) {
        error_log('Challenge evaluation failed: ' . $exception->getMessage());
        jsonResponse(503, ['error' => 'Challenge evaluation is temporarily unavailable']);
    }
}
$accuracy = (float) $graded['accuracy'];

$eloRating = null;
$flagReason = null;
$pdo->beginTransaction();
try {
    $streakService = new App\Services\StreakService($pdo);
    $streakState = $isTimeout
        ? ['current_streak' => 0]
        : $streakService->recordPlay((int) $user['id'], $submittedAt);

    $score = $scoringEngine->calculate(
        (int) $challenge['base_points'],
        $accuracy,
        (int) $challenge['time_limit_sec'],
        $elapsed,
        $streakState['current_streak'],
        $isTimeout
    );

    $submissionRepository->submit(
        (int) $attempt['id'],
        $isTimeout ? ['timeout' => true] : (is_string($answer) ? ['answer' => $answer] : $answer),
        $submittedAtText,
        $accuracy,
        $score
    );
    $flagReason = (new App\Services\AntiCheatService($pdo))->flagReason(
        (int) $user['id'],
        (int) $challengeId,
        (string) $challenge['type'],
        $elapsed,
        $accuracy
    );
    if ($flagReason !== null) {
        $flag = $pdo->prepare(
            'UPDATE submissions SET is_flagged = 1, flag_reason = :reason
             WHERE id = :id'
        );
        $flag->execute([
            'reason' => $flagReason,
            'id' => (int) $attempt['id'],
        ]);
    }

    $pdo->commit();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Challenge submission failed: ' . $exception->getMessage());
    jsonResponse(500, ['error' => 'Could not save your submission. Please try again.']);
}

$eloStatement = $pdo->prepare('SELECT elo_rating FROM users WHERE id=:user_id');
$eloStatement->execute(['user_id' => (int) $user['id']]);
$eloRating = (int) $eloStatement->fetchColumn();

try {
    App\Services\LeaderboardService::invalidateCache();
} catch (RuntimeException $exception) {
    error_log('Leaderboard cache invalidation failed: ' . $exception->getMessage());
}

$rank = $submissionRepository->dailyRank((int) $challengeId, (int) $user['id']);

jsonResponse(200, [
    'accuracy' => $accuracy,
    'score' => $score,
    'time_taken_sec' => $elapsed,
    'rank' => $rank['rank_position'] ?? null,
    'elo_rating' => $eloRating,
    'elo_settles_at_rollover' => true,
    'correct_answer' => $graded['correct_answer'],
    'explanation' => $graded['explanation'],
    'flagged' => $flagReason !== null,
    'timed_out' => $isTimeout,
]);
