<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/security.php';
startSecureSession();
if (empty($_SESSION['user'])) {
    header('Location: auth.php');
    exit;
}

$pdo = database();
$userId = (int) $_SESSION['user']['id'];
$token = csrfToken();
$searchName = trim((string) ($_GET['username'] ?? ''));
$searchResult = null;
if ($searchName !== '') {
    $search = $pdo->prepare(
        'SELECT id,username FROM users
         WHERE username=:username AND id<>:current_user AND is_banned=0
         LIMIT 1'
    );
    $search->execute(['username' => $searchName, 'current_user' => $userId]);
    $searchResult = $search->fetch() ?: null;
}

$friends = $pdo->prepare(
    'SELECT u.id,u.username,f.status,f.requester_id,f.addressee_id,f.blocked_by
     FROM friendships f
     JOIN users u ON u.id =
       CASE WHEN f.requester_id=:friend_user_id THEN f.addressee_id ELSE f.requester_id END
     WHERE f.requester_id=:requester_user_id OR f.addressee_id=:addressee_user_id
     ORDER BY f.created_at DESC'
);
$friends->execute([
    'friend_user_id' => $userId,
    'requester_user_id' => $userId,
    'addressee_user_id' => $userId,
]);
$friendRows = $friends->fetchAll();

$leagues = $pdo->prepare(
    'SELECT l.id,l.name,l.invite_code,l.owner_id
     FROM leagues l
     JOIN league_members lm ON lm.league_id=l.id
     WHERE lm.user_id=:user_id
     ORDER BY l.created_at DESC'
);
$leagues->execute(['user_id' => $userId]);
$leagueRows = $leagues->fetchAll();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Social - Daily Arena</title>
  <link rel="stylesheet" href="assets/css/app.css">
  <script nonce="<?= htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') ?>">window.CSRF_TOKEN=<?= json_encode($token, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?>;</script>
</head>
<body class="min-h-screen bg-slate-950 text-white">
  <main class="mx-auto max-w-4xl px-4 py-8">
    <nav class="flex flex-wrap gap-4 text-sky-300">
      <a href="index.php">Arena</a><a href="notifications.php">Notifications</a>
      <a href="archive.php">Practice archive</a>
    </nav>
    <h1 class="mt-6 text-3xl font-bold">Friends & Leagues</h1>
    <div class="mt-8 grid gap-6 md:grid-cols-2">
      <section class="rounded-xl border border-slate-800 p-5">
        <h2 class="text-xl font-bold">Find a friend</h2>
        <form method="get" class="mt-4 flex gap-2">
          <input name="username" required maxlength="40" value="<?= htmlspecialchars($searchName, ENT_QUOTES, 'UTF-8') ?>"
                 placeholder="Exact username" class="min-w-0 flex-1 rounded bg-slate-900 px-3">
          <button class="rounded bg-sky-500 px-4 py-2 font-bold">Find</button>
        </form>
        <?php if ($searchName !== ''): ?>
          <div class="mt-3 rounded bg-slate-900 p-3">
            <?php if ($searchResult !== null): ?>
              <span><?= htmlspecialchars($searchResult['username'], ENT_QUOTES, 'UTF-8') ?></span>
              <button class="friendRequest float-right rounded border border-sky-400 px-3 py-1 text-sky-300"
                      data-user-id="<?= (int) $searchResult['id'] ?>">Send request</button>
            <?php else: ?>
              <span class="text-slate-400">No user found with that username.</span>
            <?php endif ?>
          </div>
        <?php endif ?>

        <h2 class="mt-6 text-xl font-bold">Friend requests & friends</h2>
        <div class="mt-3 space-y-2">
          <?php foreach ($friendRows as $friend): ?>
            <?php $incoming = $friend['status'] === 'pending' && (int) $friend['addressee_id'] === $userId; ?>
            <div class="rounded bg-slate-900 p-3">
              <strong><?= htmlspecialchars($friend['username'], ENT_QUOTES, 'UTF-8') ?></strong>
            <span class="float-right text-sm text-slate-400">
              <?= $incoming ? 'Incoming request' : (
                  $friend['status'] === 'blocked'
                      ? ((int) $friend['blocked_by'] === $userId ? 'Blocked by you' : 'Blocked you')
                      : htmlspecialchars($friend['status'], ENT_QUOTES, 'UTF-8')
              ) ?>
            </span>
              <?php if ($incoming): ?>
              <button class="socialAction mt-2 rounded bg-emerald-500 px-3 py-1 font-bold"
                      data-action="friend_accept" data-user-id="<?= (int) $friend['requester_id'] ?>">Accept</button>
              <button class="socialAction mt-2 rounded border border-slate-600 px-3 py-1"
                      data-action="friend_remove" data-user-id="<?= (int) $friend['requester_id'] ?>">Decline</button>
            <?php elseif ($friend['status'] === 'blocked' && (int) $friend['blocked_by'] === $userId): ?>
              <button class="socialAction mt-2 rounded border border-slate-600 px-3 py-1"
                      data-action="unblock_user" data-user-id="<?= (int) $friend['id'] ?>">Unblock</button>
            <?php elseif ($friend['status'] === 'accepted'): ?>
              <div class="mt-2 flex gap-2">
                <button class="socialAction rounded border border-slate-600 px-3 py-1"
                        data-action="friend_remove" data-user-id="<?= (int) $friend['id'] ?>">Remove</button>
                <button class="socialAction rounded border border-red-400 px-3 py-1 text-red-300"
                        data-action="block_user" data-user-id="<?= (int) $friend['id'] ?>">Block</button>
              </div>
            <?php elseif ($friend['status'] === 'pending'): ?>
              <button class="socialAction mt-2 rounded border border-slate-600 px-3 py-1"
                      data-action="friend_remove" data-user-id="<?= (int) $friend['id'] ?>">Cancel request</button>
              <?php endif ?>
            </div>
          <?php endforeach ?>
          <?php if ($friendRows === []): ?><p class="text-slate-400">No friend connections yet.</p><?php endif ?>
        </div>
      </section>
      <section class="rounded-xl border border-slate-800 p-5">
        <h2 class="text-xl font-bold">Leagues</h2>
        <form id="leagueCreate" class="mt-4 flex gap-2">
          <input name="name" required maxlength="80" placeholder="League name" class="min-w-0 flex-1 rounded bg-slate-900 px-3">
          <button class="rounded bg-sky-500 px-4 py-2 font-bold">Create</button>
        </form>
        <form id="leagueJoin" class="mt-3 flex gap-2">
          <input name="invite_code" required maxlength="16" placeholder="Invite code" class="min-w-0 flex-1 rounded bg-slate-900 px-3 uppercase">
          <button class="rounded border border-slate-700 px-4 py-2">Join</button>
        </form>
        <div class="mt-4 space-y-2">
          <?php foreach ($leagueRows as $league): ?>
            <div class="rounded bg-slate-900 p-3">
              <a class="font-bold text-sky-300" href="league.php?id=<?= (int) $league['id'] ?>"><?= htmlspecialchars($league['name'], ENT_QUOTES, 'UTF-8') ?></a>
              <code class="float-right text-sm text-sky-300"><?= htmlspecialchars($league['invite_code'], ENT_QUOTES, 'UTF-8') ?></code>
              <div class="mt-2 flex gap-2">
                <a class="text-sm text-sky-300 underline" href="league.php?id=<?= (int) $league['id'] ?>">Standings</a>
                <?php if ((int) $league['owner_id'] === $userId): ?>
                  <button class="leagueAction text-sm text-amber-300 underline"
                          data-action="rotate_invite" data-league-id="<?= (int) $league['id'] ?>">Rotate invite</button>
                <?php endif ?>
                <button class="leagueAction text-sm text-red-300 underline"
                        data-action="leave_league" data-league-id="<?= (int) $league['id'] ?>"
                        data-owner="<?= (int) $league['owner_id'] === $userId ? '1' : '0' ?>">Leave</button>
              </div>
            </div>
          <?php endforeach ?>
          <?php if ($leagueRows === []): ?><p class="text-slate-400">You have not joined a league yet.</p><?php endif ?>
        </div>
      </section>
    </div>
  </main>
  <script nonce="<?= htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') ?>">
    async function socialAction(action, fields) {
      const response = await fetch('api/social.php', {
        method: 'POST',
        headers: {'Content-Type':'application/json','Accept':'application/json'},
        credentials: 'same-origin',
        body: JSON.stringify({csrf_token: window.CSRF_TOKEN, action, ...fields})
      });
      const data = await response.json();
      if (!response.ok) throw new Error(data.error || 'Social action failed');
      location.reload();
    }
    document.getElementById('leagueCreate').addEventListener('submit', event => {
      event.preventDefault();
      socialAction('create_league', {name: event.currentTarget.elements.name.value}).catch(error => alert(error.message));
    });
    document.getElementById('leagueJoin').addEventListener('submit', event => {
      event.preventDefault();
      socialAction('join_league', {invite_code: event.currentTarget.elements.invite_code.value}).catch(error => alert(error.message));
    });
    document.querySelectorAll('.friendRequest').forEach(button => button.addEventListener('click', () => {
      socialAction('friend_request', {user_id: Number(button.dataset.userId)}).catch(error => alert(error.message));
    }));
    document.querySelectorAll('.socialAction').forEach(button => button.addEventListener('click', () => {
      const action = button.dataset.action;
      const warning = action === 'block_user' ? 'Block this user?' :
        action === 'friend_remove' ? 'Remove or decline this connection?' :
        action === 'unblock_user' ? 'Unblock this user?' : '';
      if (warning && !confirm(warning)) return;
      socialAction(action, {user_id: Number(button.dataset.userId)}).catch(error => alert(error.message));
    }));
    document.querySelectorAll('.leagueAction').forEach(button => button.addEventListener('click', () => {
      const action = button.dataset.action;
      const warning = action === 'rotate_invite' ? 'Invalidate the current invite code?' :
        button.dataset.owner === '1' ? 'Leaving will delete this league for all members. Continue?' :
        'Leave this league?';
      if (!confirm(warning)) return;
      socialAction(action, {league_id: Number(button.dataset.leagueId)}).catch(error => alert(error.message));
    }));
  </script>
</body>
</html>
