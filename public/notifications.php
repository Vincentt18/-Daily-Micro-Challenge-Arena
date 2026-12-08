<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/security.php';
startSecureSession();
if (empty($_SESSION['user'])) {
    header('Location: auth.php');
    exit;
}
$token = csrfToken();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Notifications - Daily Arena</title>
  <link rel="stylesheet" href="assets/css/app.css">
  <script nonce="<?= htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') ?>">window.CSRF_TOKEN=<?= json_encode($token, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?>;</script>
</head>
<body class="min-h-screen bg-slate-950 text-white">
  <main class="mx-auto max-w-3xl px-4 py-8">
    <nav class="flex gap-4 text-sky-300"><a href="index.php">Arena</a><a href="social.php">Friends & leagues</a></nav>
    <div class="mt-6 flex items-center justify-between gap-4">
      <h1 class="text-3xl font-bold">Notifications</h1>
      <button id="markRead" class="rounded border border-slate-700 px-3 py-2">Mark all read</button>
    </div>
    <div id="notificationList" class="mt-6 space-y-3" aria-live="polite"></div>
  </main>
  <script nonce="<?= htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') ?>">
    const list = document.getElementById('notificationList');
    const escapeHtml = value => {
      const element = document.createElement('span');
      element.textContent = String(value ?? '');
      return element.innerHTML;
    };
    function notificationText(notification) {
      let payload = notification.payload;
      if (typeof payload === 'string') {
        try { payload = JSON.parse(payload); } catch { payload = {}; }
      }
      if (notification.type === 'challenge_live') return 'A new daily challenge is live for ' + (payload.date || 'today') + '.';
      if (notification.type === 'friend_request') return (payload.username || 'Someone') + ' sent you a friend request.';
      if (notification.type === 'friend_accepted') return (payload.username || 'Someone') + ' accepted your friend request.';
      return 'You have a new notification.';
    }
    async function loadNotifications() {
      const response = await fetch('api/notifications.php', {headers:{Accept:'application/json'}, credentials:'same-origin'});
      const result = await response.json();
      if (!response.ok) throw new Error(result.error || 'Could not load notifications.');
      list.innerHTML = result.notifications.length
        ? result.notifications.map(item =>
            '<a href="' + (item.type.startsWith('friend_') ? 'social.php' : 'play.php') +
            '" class="block rounded-xl border ' + (Number(item.is_read) ? 'border-slate-800' : 'border-sky-500') +
            ' bg-slate-900 p-4"><p>' + escapeHtml(notificationText(item)) +
            '</p><small class="mt-2 block text-slate-400">' + escapeHtml(item.created_at) +
            (Number(item.is_read) ? '' : ' · New') + '</small></a>'
          ).join('')
        : '<p class="rounded-xl border border-slate-800 p-4 text-slate-400">You have no notifications.</p>';
    }
    document.getElementById('markRead').addEventListener('click', async () => {
      try {
        const response = await fetch('api/notifications.php', {
          method:'POST',
          headers:{'Content-Type':'application/json','Accept':'application/json'},
          credentials:'same-origin',
          body:JSON.stringify({csrf_token:window.CSRF_TOKEN})
        });
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || 'Could not update notifications.');
        await loadNotifications();
      } catch (error) {
        alert(error.message);
      }
    });
    loadNotifications().catch(error => { list.textContent = error.message; });
  </script>
</body>
</html>
