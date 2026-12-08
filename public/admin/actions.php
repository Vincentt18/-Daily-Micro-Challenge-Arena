<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/config/security.php';
require_once dirname(__DIR__, 2) . '/src/Middleware/AdminMiddleware.php';

startSecureSession();
$admin = App\Middleware\AdminMiddleware::requireAdmin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}
verifyCsrfToken($_POST['csrf_token'] ?? null);
$pdo = database();

function adminRedirect(string $message): never
{
    $_SESSION['admin_message'] = $message;
    header('Location: index.php');
    exit;
}

$action = (string) ($_POST['action'] ?? '');
if ($action === 'save_challenge') {
    $challengeId = filter_var($_POST['challenge_id'] ?? null, FILTER_VALIDATE_INT);
    $title = trim((string) ($_POST['title'] ?? ''));
    $category = trim((string) ($_POST['category'] ?? ''));
    $difficulty = (string) ($_POST['difficulty'] ?? '');
    $timeLimit = filter_var($_POST['time_limit_sec'] ?? null, FILTER_VALIDATE_INT);
    $isActive = ($_POST['is_active'] ?? '') === '1' ? 1 : 0;
    if ($challengeId === false || $challengeId < 1 || $title === '' || mb_strlen($title, 'UTF-8') > 160 ||
        $category === '' || mb_strlen($category, 'UTF-8') > 60 ||
        !in_array($difficulty, ['easy', 'medium', 'hard'], true) ||
        $timeLimit === false || $timeLimit < 10 || $timeLimit > 3600) {
        adminRedirect('Challenge fields are invalid.');
    }

    $challengeQuery = $pdo->prepare(
        'SELECT type,publish_date FROM challenges WHERE id=:challenge_id LIMIT 1'
    );
    $challengeQuery->execute(['challenge_id' => $challengeId]);
    $challenge = $challengeQuery->fetch();
    if ($challenge === false) {
        adminRedirect('Challenge not found.');
    }
    if ($isActive === 0 && $challenge['publish_date'] === gmdate('Y-m-d')) {
        adminRedirect('Today’s challenge cannot be deactivated.');
    }
    try {
        $content = json_decode((string) ($_POST['content_json'] ?? ''), true, 512, JSON_THROW_ON_ERROR);
        $answerPayload = json_decode((string) ($_POST['answer_json'] ?? ''), true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        adminRedirect('Challenge content and answer must be valid JSON objects.');
    }
    if (!is_array($content) || !is_array($answerPayload)) {
        adminRedirect('Challenge content and answer must be JSON objects.');
    }

    $type = (string) $challenge['type'];
    if (!is_string($content['prompt'] ?? null) || trim($content['prompt']) === '') {
        adminRedirect('Challenge content must include a prompt.');
    }
    if ($type === 'mcq') {
        $optionIds = array_column((array) ($content['options'] ?? []), 'id');
        $correct = $answerPayload['correct_option'] ?? null;
        if (count($optionIds) < 2 || !is_string($correct) || !in_array($correct, $optionIds, true)) {
            adminRedirect('MCQ content needs a prompt, at least two options, and a matching correct option.');
        }
    } elseif (in_array($type, ['short_answer', 'math'], true)) {
        $accepted = $answerPayload['accepted_answers'] ?? null;
        if (!is_array($accepted) || $accepted === [] ||
            array_filter($accepted, static fn(mixed $value): bool => !is_string($value) || trim($value) === '') !== []) {
            adminRedirect('Short-answer challenges need at least one accepted answer.');
        }
    } elseif ($type === 'code' && (!is_array($answerPayload['test_cases'] ?? null) ||
        $answerPayload['test_cases'] === [])) {
        adminRedirect('Code challenges need at least one hidden test case.');
    }

    $contentJson = json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    $answerJson = json_encode($answerPayload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    $pdo->beginTransaction();
    try {
        $lockedQuery = $pdo->prepare(
            'SELECT id,type,publish_date,title,category,difficulty,time_limit_sec,
                    content,answer_payload,is_active,elo_rating_applied_at
             FROM challenges WHERE id=:challenge_id FOR UPDATE'
        );
        $lockedQuery->execute(['challenge_id' => $challengeId]);
        $locked = $lockedQuery->fetch();
        if ($locked === false) {
            $pdo->rollBack();
            adminRedirect('Challenge not found.');
        }
        if ((string) $locked['type'] !== $type) {
            $pdo->rollBack();
            adminRedirect('Challenge changed while you were editing it. Reload and retry.');
        }
        if ($isActive === 0 && $locked['publish_date'] === gmdate('Y-m-d')) {
            $pdo->rollBack();
            adminRedirect('Today’s challenge cannot be deactivated.');
        }
        $attemptCount = $pdo->prepare(
            'SELECT COUNT(*) FROM submissions WHERE challenge_id=:challenge_id'
        );
        $attemptCount->execute(['challenge_id' => $challengeId]);
        if ((int) $attemptCount->fetchColumn() > 0 || $locked['elo_rating_applied_at'] !== null) {
            $pdo->rollBack();
            adminRedirect('A challenge cannot be edited after an attempt has started.');
        }

        $update = $pdo->prepare(
            'UPDATE challenges
             SET title=:title,category=:category,difficulty=:difficulty,
                 time_limit_sec=:time_limit,content=:content,answer_payload=:answer_payload,
                 is_active=:is_active
             WHERE id=:challenge_id'
        );
        $update->execute([
            'title' => $title,
            'category' => $category,
            'difficulty' => $difficulty,
            'time_limit' => $timeLimit,
            'content' => $contentJson,
            'answer_payload' => $answerJson,
            'is_active' => $isActive,
            'challenge_id' => $challengeId,
        ]);
        $audit = $pdo->prepare(
            'INSERT INTO admin_audit_log
               (admin_id,action,entity_type,entity_id,before_json,after_json)
             VALUES (:admin_id,"challenge_updated","challenge",:entity_id,:before_json,:after_json)'
        );
        $audit->execute([
            'admin_id' => (int) $admin['id'],
            'entity_id' => $challengeId,
            'before_json' => json_encode($locked, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'after_json' => json_encode([
                'id' => $challengeId,
                'type' => $type,
                'publish_date' => $locked['publish_date'],
                'title' => $title,
                'category' => $category,
                'difficulty' => $difficulty,
                'time_limit_sec' => $timeLimit,
                'content' => $content,
                'answer_payload' => $answerPayload,
                'is_active' => $isActive,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Admin challenge update failed: ' . $exception->getMessage());
        adminRedirect('Could not update challenge. Please try again.');
    }
    adminRedirect('Challenge updated.');
}

if ($action === 'ban_user') {
    $userId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
    $banValue = (string) ($_POST['ban'] ?? '');
    if ($userId === false || $userId < 1 || $userId === (int) $admin['id'] ||
        !in_array($banValue, ['0', '1'], true)) {
        adminRedirect('Select a different account to moderate.');
    }
    $ban = $banValue === '1';
    $targetQuery = $pdo->prepare('SELECT role FROM users WHERE id=:user_id LIMIT 1');
    $targetQuery->execute(['user_id' => $userId]);
    $target = $targetQuery->fetch();
    if ($target === false || $target['role'] === 'admin') {
        adminRedirect('That account cannot be moderated from this screen.');
    }
    $update = $pdo->prepare('UPDATE users SET is_banned=:is_banned WHERE id=:user_id');
    $update->execute(['is_banned' => $ban ? 1 : 0, 'user_id' => $userId]);
    adminRedirect($ban ? 'User banned.' : 'User unbanned.');
}

if ($action === 'clear_flag') {
    $submissionId = filter_var($_POST['submission_id'] ?? null, FILTER_VALIDATE_INT);
    if ($submissionId === false || $submissionId < 1) {
        adminRedirect('Invalid flagged submission.');
    }
    $update = $pdo->prepare(
        'UPDATE submissions SET is_flagged=0,flag_reason=NULL
         WHERE id=:submission_id AND is_flagged=1'
    );
    $update->execute(['submission_id' => $submissionId]);
    adminRedirect($update->rowCount() === 1 ? 'Submission flag cleared.' : 'Flag was already cleared.');
}

if ($action === 'delete_comment') {
    $commentId = filter_var($_POST['comment_id'] ?? null, FILTER_VALIDATE_INT);
    if ($commentId === false || $commentId < 1) {
        adminRedirect('Invalid comment.');
    }

    $pdo->beginTransaction();
    try {
        $lookup = $pdo->prepare(
            'SELECT id,user_id,challenge_id,body,deleted_at
             FROM comments WHERE id=:comment_id FOR UPDATE'
        );
        $lookup->execute(['comment_id' => $commentId]);
        $comment = $lookup->fetch();
        if ($comment === false) {
            $pdo->rollBack();
            adminRedirect('Comment not found.');
        }
        if ($comment['deleted_at'] !== null) {
            $pdo->rollBack();
            adminRedirect('Comment was already removed.');
        }
        $delete = $pdo->prepare(
            'UPDATE comments SET deleted_at=UTC_TIMESTAMP(3) WHERE id=:comment_id'
        );
        $delete->execute(['comment_id' => $commentId]);
        $deletedAtQuery = $pdo->prepare('SELECT deleted_at FROM comments WHERE id=:comment_id');
        $deletedAtQuery->execute(['comment_id' => $commentId]);
        $deletedAt = $deletedAtQuery->fetchColumn();
        $audit = $pdo->prepare(
            'INSERT INTO admin_audit_log
               (admin_id,action,entity_type,entity_id,before_json,after_json)
             VALUES (:admin_id,"comment_deleted","comment",:entity_id,:before_json,:after_json)'
        );
        $audit->execute([
            'admin_id' => (int) $admin['id'],
            'entity_id' => $commentId,
            'before_json' => json_encode($comment, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'after_json' => json_encode([
                'id' => $commentId,
                'deleted_at' => $deletedAt,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Admin comment deletion failed: ' . $exception->getMessage());
        adminRedirect('Could not delete the comment. Please try again.');
    }
    adminRedirect('Comment removed.');
}

if ($action === 'review_report') {
    $reportId = filter_var($_POST['report_id'] ?? null, FILTER_VALIDATE_INT);
    $status = (string) ($_POST['status'] ?? '');
    $note = trim((string) ($_POST['resolution_note'] ?? ''));
    if ($reportId === false || $reportId < 1 ||
        !in_array($status, ['reviewed', 'dismissed', 'resolved'], true) || mb_strlen($note, 'UTF-8') > 500) {
        adminRedirect('Report action is invalid.');
    }
    $update = $pdo->prepare(
        'UPDATE reports
         SET status=:status,reviewed_by=:reviewer_id,
             reviewed_at=UTC_TIMESTAMP(3),resolution_note=:resolution_note
         WHERE id=:report_id AND status IN ("open","reviewed")'
    );
    $update->execute([
        'status' => $status,
        'reviewer_id' => (int) $admin['id'],
        'resolution_note' => $note !== '' ? $note : null,
        'report_id' => $reportId,
    ]);
    adminRedirect($update->rowCount() === 1 ? 'Report updated.' : 'Report was already reviewed.');
}

adminRedirect('Unknown admin action.');
