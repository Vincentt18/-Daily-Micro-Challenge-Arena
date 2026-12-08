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

$submissionId = filter_var($input['submission_id'] ?? null, FILTER_VALIDATE_INT);
$commentId = filter_var($input['comment_id'] ?? null, FILTER_VALIDATE_INT);
$reason = trim((string) ($input['reason'] ?? ''));
if (($submissionId === false) === ($commentId === false) ||
    ($submissionId !== false && $submissionId < 1) ||
    ($commentId !== false && $commentId < 1) ||
    $reason === '' || mb_strlen($reason, 'UTF-8') > 255) {
    jsonResponse(422, ['error' => 'Choose one item to report and provide a reason up to 255 characters']);
}
$pdo = database();
$rateLimits = new App\Services\RateLimitService($pdo);
if (!$rateLimits->consume('content_report_user', (string) $user['id'], 5, 3600) ||
    !$rateLimits->consume(
        'content_report_ip',
        App\Services\ClientIpService::resolve(),
        20,
        3600
    )) {
    jsonResponse(429, ['error' => 'You have submitted too many reports. Try again later.']);
}
if ($submissionId !== false) {
    $submission = $pdo->prepare(
        'SELECT id FROM submissions
         WHERE id=:submission_id AND submitted_at IS NOT NULL AND user_id<>:reporter_id
         LIMIT 1'
    );
    $submission->execute([
        'submission_id' => $submissionId,
        'reporter_id' => (int) $user['id'],
    ]);
    if ($submission->fetch() === false) {
        jsonResponse(404, ['error' => 'Completed submission not found']);
    }
} else {
    $comment = $pdo->prepare(
        'SELECT id FROM comments
         WHERE id=:comment_id AND deleted_at IS NULL AND user_id<>:reporter_id
         LIMIT 1'
    );
    $comment->execute([
        'comment_id' => $commentId,
        'reporter_id' => (int) $user['id'],
    ]);
    if ($comment->fetch() === false) {
        jsonResponse(404, ['error' => 'Comment not found']);
    }
}
$insert = $pdo->prepare(
    'INSERT INTO reports (reporter_id,submission_id,comment_id,reason)
     VALUES (:reporter_id,:submission_id,:comment_id,:reason)'
);
$insert->execute([
    'reporter_id' => (int) $user['id'],
    'submission_id' => $submissionId !== false ? $submissionId : null,
    'comment_id' => $commentId !== false ? $commentId : null,
    'reason' => $reason,
]);
jsonResponse(201, ['status' => 'reported', 'report_id' => (int) $pdo->lastInsertId()]);
