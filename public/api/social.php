<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';

startSecureSession();
$user = requireLogin();
$pdo = database();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(405, ['error' => 'Method not allowed']);
}
$input = json_decode(file_get_contents('php://input') ?: '{}', true);
if (!is_array($input)) {
    jsonResponse(400, ['error' => 'Invalid JSON']);
}
verifyCsrfToken($input['csrf_token'] ?? null);

$action = (string) ($input['action'] ?? '');

function addSocialNotification(PDO $pdo, int $userId, string $type, array $payload): void
{
    $statement = $pdo->prepare(
        'INSERT INTO notifications (user_id,type,payload)
         VALUES (:user_id,:type,:payload)'
    );
    $statement->execute([
        'user_id' => $userId,
        'type' => $type,
        'payload' => json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
    ]);
}

if ($action === 'friend_request') {
    if (!(new App\Services\RateLimitService($pdo))->consume(
        'friend_request_user',
        (string) $user['id'],
        20,
        3600
    )) {
        jsonResponse(429, ['error' => 'You have sent too many friend requests. Try again later.']);
    }
    $addresseeId = filter_var($input['user_id'] ?? null, FILTER_VALIDATE_INT);
    if ($addresseeId === false || (int) $addresseeId === (int) $user['id']) {
        jsonResponse(422, ['error' => 'Valid different user is required']);
    }
    $target = $pdo->prepare('SELECT id FROM users WHERE id=:user_id AND is_banned=0');
    $target->execute(['user_id' => (int) $addresseeId]);
    if ($target->fetch() === false) {
        jsonResponse(404, ['error' => 'User not found']);
    }

    $relation = $pdo->prepare(
        'SELECT requester_id,addressee_id,status
         FROM friendships
        WHERE (requester_id=:requester_a AND addressee_id=:addressee_a)
           OR (requester_id=:requester_b AND addressee_id=:addressee_b)
         ORDER BY CASE status WHEN "blocked" THEN 0 WHEN "accepted" THEN 1 ELSE 2 END
         LIMIT 1'
    );
    $relation->execute([
        'requester_a' => (int) $user['id'],
        'addressee_a' => (int) $addresseeId,
        'requester_b' => (int) $addresseeId,
        'addressee_b' => (int) $user['id'],
    ]);
    $existing = $relation->fetch();
    if ($existing !== false) {
        if ($existing['status'] === 'accepted') {
            jsonResponse(200, ['status' => 'accepted']);
        }
        if ($existing['status'] === 'blocked') {
            jsonResponse(409, ['error' => 'Friend request cannot be sent']);
        }
        if ((int) $existing['requester_id'] === (int) $addresseeId) {
            $pdo->beginTransaction();
            try {
                $accept = $pdo->prepare(
                    'UPDATE friendships SET status="accepted"
                     WHERE requester_id=:requester AND addressee_id=:addressee AND status="pending"'
                );
                $accept->execute([
                    'requester' => (int) $addresseeId,
                    'addressee' => (int) $user['id'],
                ]);
                if ($accept->rowCount() === 1) {
                    addSocialNotification($pdo, (int) $addresseeId, 'friend_accepted', [
                        'username' => $user['username'],
                    ]);
                }
                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }
            jsonResponse(200, ['status' => 'accepted']);
        }
        jsonResponse(200, ['status' => 'pending']);
    }

    $pdo->beginTransaction();
    try {
        $statement = $pdo->prepare(
            'INSERT INTO friendships (requester_id,addressee_id,status)
             VALUES (:requester,:addressee,"pending")'
        );
        $statement->execute([
            'requester' => (int) $user['id'],
            'addressee' => (int) $addresseeId,
        ]);
        addSocialNotification($pdo, (int) $addresseeId, 'friend_request', [
            'username' => $user['username'],
        ]);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($exception instanceof PDOException && $exception->getCode() === '23000') {
            jsonResponse(200, ['status' => 'pending']);
        }
        throw $exception;
    }
    jsonResponse(200, ['status' => 'pending']);
}

if ($action === 'friend_accept') {
    $requesterId = filter_var($input['user_id'] ?? null, FILTER_VALIDATE_INT);
    if ($requesterId === false) {
        jsonResponse(422, ['error' => 'Valid requester is required']);
    }
    $statement = $pdo->prepare(
        'SELECT status FROM friendships
         WHERE requester_id=:requester AND addressee_id=:addressee'
    );
    $statement->execute([
        'requester' => (int) $requesterId,
        'addressee' => (int) $user['id'],
    ]);
    $friendship = $statement->fetch();
    if ($friendship === false) {
        jsonResponse(404, ['error' => 'Friend request not found']);
    }
    if ($friendship['status'] === 'pending') {
        $pdo->beginTransaction();
        try {
            $accept = $pdo->prepare(
                'UPDATE friendships SET status="accepted"
                 WHERE requester_id=:requester AND addressee_id=:addressee AND status="pending"'
            );
            $accept->execute([
                'requester' => (int) $requesterId,
                'addressee' => (int) $user['id'],
            ]);
            if ($accept->rowCount() === 1) {
                addSocialNotification($pdo, (int) $requesterId, 'friend_accepted', [
                    'username' => $user['username'],
                ]);
            }
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    } elseif ($friendship['status'] !== 'accepted') {
        jsonResponse(409, ['error' => 'Friend request cannot be accepted']);
    }
    jsonResponse(200, ['status' => 'accepted']);
}

if (in_array($action, ['friend_remove', 'block_user', 'unblock_user'], true)) {
    $targetId = filter_var($input['user_id'] ?? null, FILTER_VALIDATE_INT);
    if ($targetId === false || $targetId < 1 || (int) $targetId === (int) $user['id']) {
        jsonResponse(422, ['error' => 'Valid different user is required']);
    }

    if ($action === 'block_user') {
        $target = $pdo->prepare('SELECT id FROM users WHERE id=:user_id AND is_banned=0');
        $target->execute(['user_id' => (int) $targetId]);
        if ($target->fetch() === false) {
            jsonResponse(404, ['error' => 'User not found']);
        }
        $lowId = min((int) $user['id'], (int) $targetId);
        $highId = max((int) $user['id'], (int) $targetId);
        $pdo->beginTransaction();
        try {
            $removeExisting = $pdo->prepare(
                'DELETE FROM friendships
                 WHERE (requester_id=:requester_a AND addressee_id=:addressee_a)
                    OR (requester_id=:requester_b AND addressee_id=:addressee_b)'
            );
            $removeExisting->execute([
                'requester_a' => (int) $user['id'],
                'addressee_a' => (int) $targetId,
                'requester_b' => (int) $targetId,
                'addressee_b' => (int) $user['id'],
            ]);
            $block = $pdo->prepare(
                'INSERT INTO friendships (requester_id,addressee_id,status,blocked_by)
                 VALUES (:requester,:addressee,"blocked",:blocked_by)
                 ON DUPLICATE KEY UPDATE status="blocked",blocked_by=VALUES(blocked_by)'
            );
            $block->execute([
                'requester' => $lowId,
                'addressee' => $highId,
                'blocked_by' => (int) $user['id'],
            ]);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
        jsonResponse(200, ['status' => 'blocked']);
    }

    if ($action === 'unblock_user') {
        $unblock = $pdo->prepare(
            'DELETE FROM friendships
             WHERE status="blocked" AND blocked_by=:blocked_by
               AND (
                 (requester_id=:requester_a AND addressee_id=:addressee_a)
                 OR (requester_id=:requester_b AND addressee_id=:addressee_b)
               )'
        );
        $unblock->execute([
            'blocked_by' => (int) $user['id'],
            'requester_a' => (int) $user['id'],
            'addressee_a' => (int) $targetId,
            'requester_b' => (int) $targetId,
            'addressee_b' => (int) $user['id'],
        ]);
        if ($unblock->rowCount() !== 1) {
            jsonResponse(404, ['error' => 'Block not found']);
        }
        jsonResponse(200, ['status' => 'unblocked']);
    }

    $remove = $pdo->prepare(
        'DELETE FROM friendships
         WHERE status IN ("pending","accepted")
           AND (
             (requester_id=:requester_a AND addressee_id=:addressee_a)
             OR (requester_id=:requester_b AND addressee_id=:addressee_b)
           )'
    );
    $remove->execute([
        'requester_a' => (int) $user['id'],
        'addressee_a' => (int) $targetId,
        'requester_b' => (int) $targetId,
        'addressee_b' => (int) $user['id'],
    ]);
    if ($remove->rowCount() < 1) {
        jsonResponse(404, ['error' => 'Friend connection not found']);
    }
    jsonResponse(200, ['status' => 'removed']);
}

if ($action === 'create_league') {
    $name = trim((string) ($input['name'] ?? ''));
    if ($name === '' || strlen($name) > 80) {
        jsonResponse(422, ['error' => 'League name is required']);
    }
    $inviteCode = substr(strtoupper(bin2hex(random_bytes(8))), 0, 16);
    $statement = $pdo->prepare(
        'INSERT INTO leagues (name,invite_code,owner_id) VALUES (:name,:invite_code,:owner_id)'
    );
    $statement->execute([
        'name' => $name,
        'invite_code' => $inviteCode,
        'owner_id' => (int) $user['id'],
    ]);
    $leagueId = (int) $pdo->lastInsertId();
    $member = $pdo->prepare(
        'INSERT IGNORE INTO league_members (league_id,user_id) VALUES (:league_id,:user_id)'
    );
    $member->execute(['league_id' => $leagueId, 'user_id' => (int) $user['id']]);
    jsonResponse(200, ['league_id' => $leagueId, 'invite_code' => $inviteCode]);
}

if ($action === 'join_league') {
    $inviteCode = strtoupper(trim((string) ($input['invite_code'] ?? '')));
    if (!preg_match('/^[A-F0-9]{16}$/', $inviteCode)) {
        jsonResponse(422, ['error' => 'Invalid invite code']);
    }
    $league = $pdo->prepare('SELECT id FROM leagues WHERE invite_code=:invite_code');
    $league->execute(['invite_code' => $inviteCode]);
    $row = $league->fetch();
    if ($row === false) {
        jsonResponse(404, ['error' => 'League not found']);
    }
    $member = $pdo->prepare(
        'INSERT IGNORE INTO league_members (league_id,user_id) VALUES (:league_id,:user_id)'
    );
    $member->execute(['league_id' => (int) $row['id'], 'user_id' => (int) $user['id']]);
    jsonResponse(200, ['league_id' => (int) $row['id']]);
}

if (in_array($action, ['leave_league', 'rotate_invite'], true)) {
    $leagueId = filter_var($input['league_id'] ?? null, FILTER_VALIDATE_INT);
    if ($leagueId === false || $leagueId < 1) {
        jsonResponse(422, ['error' => 'Valid league_id is required']);
    }
    $leagueQuery = $pdo->prepare(
        'SELECT l.id,l.owner_id
         FROM leagues l
         JOIN league_members lm ON lm.league_id=l.id
         WHERE l.id=:league_id AND lm.user_id=:user_id'
    );
    $leagueQuery->execute([
        'league_id' => (int) $leagueId,
        'user_id' => (int) $user['id'],
    ]);
    $league = $leagueQuery->fetch();
    if ($league === false) {
        jsonResponse(404, ['error' => 'League not found']);
    }

    if ($action === 'rotate_invite') {
        if ((int) $league['owner_id'] !== (int) $user['id']) {
            jsonResponse(403, ['error' => 'Only the league owner can rotate its invite code']);
        }
        $inviteCode = strtoupper(bin2hex(random_bytes(8)));
        $update = $pdo->prepare('UPDATE leagues SET invite_code=:invite_code WHERE id=:league_id');
        $update->execute(['invite_code' => $inviteCode, 'league_id' => (int) $leagueId]);
        jsonResponse(200, ['invite_code' => $inviteCode]);
    }

    if ((int) $league['owner_id'] === (int) $user['id']) {
        $delete = $pdo->prepare('DELETE FROM leagues WHERE id=:league_id AND owner_id=:owner_id');
        $delete->execute(['league_id' => (int) $leagueId, 'owner_id' => (int) $user['id']]);
        jsonResponse(200, ['status' => 'dissolved']);
    }
    $leave = $pdo->prepare(
        'DELETE FROM league_members WHERE league_id=:league_id AND user_id=:user_id'
    );
    $leave->execute(['league_id' => (int) $leagueId, 'user_id' => (int) $user['id']]);
    jsonResponse(200, ['status' => 'left']);
}

jsonResponse(400, ['error' => 'Unknown social action']);
