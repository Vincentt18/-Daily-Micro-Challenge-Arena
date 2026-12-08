<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/security.php';
startSecureSession();
if (empty($_SESSION['user'])) {
    header('Location: auth.php');
    exit;
}

$leagueId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($leagueId === false || $leagueId < 1) {
    http_response_code(400);
    exit('Invalid league.');
}
$pdo = database();
$membership = $pdo->prepare(
    'SELECT l.id,l.name,l.owner_id,l.invite_code
     FROM leagues l
     JOIN league_members lm ON lm.league_id=l.id
     WHERE l.id=:league_id AND lm.user_id=:user_id
     LIMIT 1'
);
$membership->execute([
    'league_id' => $leagueId,
    'user_id' => (int) $_SESSION['user']['id'],
]);
$league = $membership->fetch();
if ($league === false) {
    http_response_code(404);
    exit('League not found.');
}

$standings = $pdo->prepare(
    'SELECT lm.user_id,u.username,COALESCE(SUM(s.score),0) AS score
     FROM league_members lm
     JOIN users u ON u.id=lm.user_id
     LEFT JOIN submissions s ON s.user_id=lm.user_id
                            AND s.submitted_at IS NOT NULL AND s.is_flagged=0
     WHERE lm.league_id=:league_id AND u.is_banned=0
       AND (
         u.privacy_mode="public"
         OR u.id=:viewer_id_self
         OR (
           u.privacy_mode="friends"
           AND EXISTS (
             SELECT 1 FROM friendships f
             WHERE f.status="accepted"
               AND (
                 (f.requester_id=u.id AND f.addressee_id=:viewer_id_requester)
                 OR (f.addressee_id=u.id AND f.requester_id=:viewer_id_addressee)
               )
           )
         )
       )
     GROUP BY lm.user_id,u.username
     ORDER BY score DESC,u.username ASC'
);
$standings->execute([
    'league_id' => $leagueId,
    'viewer_id_self' => (int) $_SESSION['user']['id'],
    'viewer_id_requester' => (int) $_SESSION['user']['id'],
    'viewer_id_addressee' => (int) $_SESSION['user']['id'],
]);
$rows = $standings->fetchAll();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars($league['name'], ENT_QUOTES, 'UTF-8') ?> - League</title>
  <link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="min-h-screen bg-slate-950 text-white">
  <main class="mx-auto max-w-3xl px-4 py-8">
    <nav class="flex gap-4 text-sky-300"><a href="social.php">Friends & leagues</a><a href="notifications.php">Notifications</a></nav>
    <h1 class="mt-6 text-3xl font-bold"><?= htmlspecialchars($league['name'], ENT_QUOTES, 'UTF-8') ?></h1>
    <p class="mt-2 text-slate-400">All-time ranked challenge points for league members.</p>
    <?php if ((int) $league['owner_id'] === (int) $_SESSION['user']['id']): ?>
      <p class="mt-3 text-sm text-slate-400">Current invite code: <code><?= htmlspecialchars($league['invite_code'], ENT_QUOTES, 'UTF-8') ?></code></p>
    <?php endif ?>
    <ol class="mt-6 space-y-2">
      <?php foreach ($rows as $index => $row): ?>
        <li class="flex justify-between rounded-lg bg-slate-900 px-4 py-3">
          <span>#<?= $index + 1 ?> <?= htmlspecialchars($row['username'], ENT_QUOTES, 'UTF-8') ?></span>
          <strong><?= (int) $row['score'] ?></strong>
        </li>
      <?php endforeach ?>
    </ol>
    <?php if ($rows === []): ?><p class="mt-4 text-slate-400">No standings yet.</p><?php endif ?>
  </main>
</body>
</html>
