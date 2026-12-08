<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/security.php';
startSecureSession();
if (empty($_SESSION['user'])) {
    header('Location: auth.php');
    exit;
}
$submissionId = filter_var($_GET['submission_id'] ?? null, FILTER_VALIDATE_INT);
$commentId = filter_var($_GET['comment_id'] ?? null, FILTER_VALIDATE_INT);
if (($submissionId === false) === ($commentId === false) ||
    ($submissionId !== false && $submissionId < 1) ||
    ($commentId !== false && $commentId < 1)) {
    http_response_code(400);
    exit('Choose one item to report.');
}
$pdo = database();
if ($submissionId !== false) {
    $check = $pdo->prepare(
        'SELECT id FROM submissions WHERE id=:item_id AND submitted_at IS NOT NULL AND user_id<>:user_id'
    );
    $check->execute(['item_id' => $submissionId, 'user_id' => (int) $_SESSION['user']['id']]);
    $itemId = (int) $submissionId;
    $itemType = 'submission_id';
    $itemLabel = 'submission';
} else {
    $check = $pdo->prepare(
        'SELECT id FROM comments WHERE id=:item_id AND deleted_at IS NULL AND user_id<>:user_id'
    );
    $check->execute(['item_id' => $commentId, 'user_id' => (int) $_SESSION['user']['id']]);
    $itemId = (int) $commentId;
    $itemType = 'comment_id';
    $itemLabel = 'comment';
}
if ($check->fetch() === false) {
    http_response_code(404);
    exit('Reported item not found.');
}
$token = csrfToken();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
  <meta name="report-item-id" content="<?= $itemId ?>">
  <meta name="report-item-type" content="<?= htmlspecialchars($itemType, ENT_QUOTES, 'UTF-8') ?>">
  <title>Report <?= htmlspecialchars($itemLabel, ENT_QUOTES, 'UTF-8') ?> - Daily Arena</title>
  <link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="min-h-screen bg-slate-950 text-white">
  <main class="mx-auto max-w-xl px-4 py-8">
    <a href="leaderboard.php" class="text-sky-300">Back to leaderboard</a>
    <h1 class="mt-6 text-3xl font-bold">Report a <?= htmlspecialchars($itemLabel, ENT_QUOTES, 'UTF-8') ?></h1>
    <p class="mt-2 text-slate-400">Reports are reviewed by the moderation team.</p>
    <form id="reportForm" class="mt-6 space-y-4">
      <label class="block">
        <span class="mb-2 block">Reason</span>
        <textarea name="reason" maxlength="255" required class="w-full rounded bg-slate-900 p-3"></textarea>
      </label>
      <button class="rounded bg-red-500 px-4 py-2 font-bold">Send report</button>
    </form>
    <p id="result" class="mt-4" aria-live="polite"></p>
  </main>
  <script nonce="<?= htmlspecialchars(cspNonce(), ENT_QUOTES, 'UTF-8') ?>">
    document.getElementById('reportForm').addEventListener('submit', async event => {
      event.preventDefault();
      const form = event.currentTarget;
      const result = document.getElementById('result');
      try {
        const response = await fetch('api/reports.php', {
          method:'POST',
          headers:{'Content-Type':'application/json','Accept':'application/json'},
          credentials:'same-origin',
          body:JSON.stringify({
            csrf_token:document.querySelector('meta[name="csrf-token"]').content,
            [document.querySelector('meta[name="report-item-type"]').content]:
              Number(document.querySelector('meta[name="report-item-id"]').content),
            reason:form.elements.reason.value
          })
        });
        const payload = await response.json();
        if (!response.ok) throw new Error(payload.error || 'Could not submit report.');
        result.textContent = 'Thank you. Your report was submitted for review.';
        form.reset();
      } catch (error) {
        result.textContent = error.message;
      }
    });
  </script>
</body>
</html>
