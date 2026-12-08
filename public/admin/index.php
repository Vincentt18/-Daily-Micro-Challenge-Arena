<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/config/security.php';
startSecureSession();
require_once dirname(__DIR__, 2) . '/src/Middleware/AdminMiddleware.php';
$admin = App\Middleware\AdminMiddleware::requireAdmin();
$pdo = database();
$message = (string) ($_SESSION['admin_message'] ?? '');
unset($_SESSION['admin_message']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken($_POST['csrf_token'] ?? null);
    $title = trim((string) ($_POST['title'] ?? ''));
    $category = trim((string) ($_POST['category'] ?? 'General'));
    $publishDate = trim((string) ($_POST['publish_date'] ?? ''));
    $prompt = trim((string) ($_POST['prompt'] ?? ''));
    $options = array_values(array_filter(array_map('trim', (array) ($_POST['options'] ?? []))));
    $correct = strtoupper(trim((string) ($_POST['correct'] ?? '')));
    $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $publishDate);
    $dateErrors = DateTimeImmutable::getLastErrors();
    $validDate = $parsedDate !== false && $parsedDate->format('Y-m-d') === $publishDate &&
        ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0));
    $optionIds = array_map(static fn(int $index): string => chr(65 + $index), array_keys($options));
    if ($title === '' || mb_strlen($title, 'UTF-8') > 160 ||
        $category === '' || mb_strlen($category, 'UTF-8') > 60 ||
        !$validDate || $prompt === '' || count($options) < 2 || count($options) > 4 ||
        !in_array($correct, $optionIds, true)) {
        $message = 'Provide valid challenge details, 2-4 options, and a correct option that exists.';
    } else {
        $optionPayload = [];
        foreach ($options as $index => $option) {
            $optionPayload[] = ['id' => chr(65 + $index), 'text' => $option];
        }
        $insert = $pdo->prepare(
            'INSERT INTO challenges
               (title,category,type,difficulty,content,answer_payload,time_limit_sec,base_points,publish_date)
             VALUES (:title,:category,"mcq","easy",:content,:answer_payload,60,1000,:publish_date)'
        );
        try {
            $insert->execute([
                'title' => $title,
                'category' => $category,
                'content' => json_encode(['prompt' => $prompt, 'options' => $optionPayload], JSON_UNESCAPED_SLASHES),
                'answer_payload' => json_encode(['correct_option' => $correct, 'explanation' => 'Scheduled by admin.'], JSON_UNESCAPED_SLASHES),
                'publish_date' => $publishDate,
            ]);
            $message = 'Challenge scheduled.';
        } catch (PDOException $exception) {
            $message = 'Could not schedule challenge. The date may already have a challenge.';
        }
    }
}

$challengeSearch = trim((string) ($_GET['challenge'] ?? ''));
if ($challengeSearch === '') {
    $upcoming = $pdo->query(
        'SELECT id,publish_date,title,category,type,difficulty,time_limit_sec,is_active,content,answer_payload
         FROM challenges ORDER BY publish_date DESC LIMIT 30'
    )->fetchAll();
} else {
    $challengeQuery = $pdo->prepare(
        'SELECT id,publish_date,title,category,type,difficulty,time_limit_sec,is_active,content,answer_payload
         FROM challenges
         WHERE id=:challenge_id OR title LIKE :challenge_title
         ORDER BY publish_date DESC LIMIT 30'
    );
    $challengeQuery->execute([
        'challenge_id' => ctype_digit($challengeSearch) ? (int) $challengeSearch : 0,
        'challenge_title' => '%' . $challengeSearch . '%',
    ]);
    $upcoming = $challengeQuery->fetchAll();
}
$metrics = $pdo->query(
    'SELECT c.publish_date,c.title,
            COALESCE(pm.started_count,0) started_count,
            COALESCE(pm.submitted_count,0) submitted_count,
            COALESCE(pm.dropped_count,0) dropped_count
     FROM challenges c
     LEFT JOIN participation_metrics pm ON pm.challenge_id = c.id
     WHERE c.publish_date < UTC_DATE()
     ORDER BY c.publish_date DESC LIMIT 30'
)->fetchAll();
$flags = $pdo->query(
    'SELECT s.id,s.user_id,s.flag_reason,u.username,c.title,s.started_at,s.submitted_at
     FROM submissions s
     JOIN users u ON u.id=s.user_id
     JOIN challenges c ON c.id=s.challenge_id
     WHERE s.is_flagged=1
     ORDER BY s.created_at DESC LIMIT 30'
)->fetchAll();
$reports = $pdo->query(
    'SELECT r.id,r.reason,r.status,r.created_at,r.comment_id,
            reporter.username AS reporter_username,s.id AS submission_id,
            cm.body AS comment_body,cm.deleted_at AS comment_deleted_at,
            target.id AS target_user_id,target.username AS target_username
     FROM reports r
     LEFT JOIN users reporter ON reporter.id=r.reporter_id
     LEFT JOIN submissions s ON s.id=r.submission_id
     LEFT JOIN comments cm ON cm.id=r.comment_id
     LEFT JOIN users target ON target.id=COALESCE(s.user_id,cm.user_id)
     WHERE r.status IN ("open","reviewed")
     ORDER BY r.created_at ASC LIMIT 50'
)->fetchAll();
$userSearch = trim((string) ($_GET['user'] ?? ''));
$userResults = [];
if ($userSearch !== '') {
    $users = $pdo->prepare(
        'SELECT id,username,email,role,is_banned FROM users
         WHERE username=:username OR email=:email
         ORDER BY id DESC LIMIT 20'
    );
    $users->execute(['username' => $userSearch, 'email' => $userSearch]);
    $userResults = $users->fetchAll();
}
$dropOff = $pdo->query(
    'SELECT c.publish_date,c.title,
            COALESCE(pm.started_count,0) started_count,
            COALESCE(pm.submitted_count,0) submitted_count,
            COALESCE(pm.dropped_count,0) dropped_count,
            CASE WHEN COALESCE(pm.started_count,0)=0 THEN 0
                 ELSE ROUND(pm.dropped_count*100.0/pm.started_count,1) END drop_off_pct
     FROM challenges c
     LEFT JOIN participation_metrics pm ON pm.challenge_id=c.id
     WHERE c.publish_date<UTC_DATE()
     ORDER BY c.publish_date DESC LIMIT 30'
)->fetchAll();
$seasons = $pdo->query(
    'SELECT id,name,starts_on,ends_on,is_active FROM seasons ORDER BY starts_on DESC LIMIT 8'
)->fetchAll();
$token = csrfToken();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Admin - Daily Arena</title>
  <link rel="stylesheet" href="../assets/css/app.css">
</head>
<body class="min-h-screen bg-slate-950 text-white">
  <main class="mx-auto max-w-6xl px-4 py-8">
    <a href="../index.php" class="text-sky-300">Back to arena</a>
    <h1 class="mt-6 text-3xl font-bold">Admin Dashboard</h1>
    <?php if ($message !== ''): ?><p class="mt-4 rounded bg-slate-800 p-3"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p><?php endif ?>
    <section class="mt-8 grid gap-6 lg:grid-cols-2">
      <form method="post" class="space-y-3 rounded-xl border border-slate-800 p-5">
        <h2 class="text-xl font-bold">Schedule Challenge</h2>
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
        <input name="title" maxlength="160" required placeholder="Title" class="w-full rounded bg-slate-900 px-4 py-3">
        <input name="category" maxlength="60" required placeholder="Category" value="General" class="w-full rounded bg-slate-900 px-4 py-3">
        <input name="publish_date" type="date" class="w-full rounded bg-slate-900 px-4 py-3">
        <textarea name="prompt" required placeholder="Prompt" class="w-full rounded bg-slate-900 px-4 py-3"></textarea>
        <?php foreach (range(0,3) as $index): ?>
          <input name="options[]" maxlength="500" placeholder="<?= chr(65 + $index) ?> option" class="w-full rounded bg-slate-900 px-4 py-3">
        <?php endforeach ?>
        <input name="correct" placeholder="Correct option letter (A-D)" maxlength="1" class="w-full rounded bg-slate-900 px-4 py-3">
        <button class="w-full rounded bg-sky-500 py-3 font-bold">Schedule</button>
      </form>
      <div class="rounded-xl border border-slate-800 p-5">
        <h2 class="text-xl font-bold">Challenge management</h2>
        <form method="get" class="mt-4 flex gap-2">
          <input name="challenge" value="<?= htmlspecialchars($challengeSearch, ENT_QUOTES, 'UTF-8') ?>"
                 placeholder="Search title or challenge ID" class="min-w-0 flex-1 rounded bg-slate-800 px-3 py-2">
          <button class="rounded border border-slate-600 px-3 py-2">Search</button>
        </form>
        <div class="mt-4 space-y-2">
          <?php foreach ($upcoming as $challenge): ?>
            <form method="post" action="actions.php" class="space-y-2 rounded bg-slate-900 p-3">
              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
              <input type="hidden" name="action" value="save_challenge">
              <input type="hidden" name="challenge_id" value="<?= (int) $challenge['id'] ?>">
              <p class="text-sm text-slate-400"><?= htmlspecialchars($challenge['publish_date'], ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($challenge['type'], ENT_QUOTES, 'UTF-8') ?></p>
              <input name="title" maxlength="160" required value="<?= htmlspecialchars($challenge['title'], ENT_QUOTES, 'UTF-8') ?>" class="w-full rounded bg-slate-800 px-3 py-2">
              <input name="category" maxlength="60" required value="<?= htmlspecialchars($challenge['category'], ENT_QUOTES, 'UTF-8') ?>" class="w-full rounded bg-slate-800 px-3 py-2">
              <div class="flex gap-2">
                <select name="difficulty" class="flex-1 rounded bg-slate-800 px-3 py-2">
                  <?php foreach (['easy','medium','hard'] as $difficulty): ?>
                    <option value="<?= $difficulty ?>" <?= $challenge['difficulty'] === $difficulty ? 'selected' : '' ?>><?= ucfirst($difficulty) ?></option>
                  <?php endforeach ?>
                </select>
                <input name="time_limit_sec" type="number" min="10" max="3600" required value="<?= (int) $challenge['time_limit_sec'] ?>" class="w-32 rounded bg-slate-800 px-3 py-2">
              </div>
              <label class="block text-sm text-slate-300">Challenge content JSON
                <textarea name="content_json" required rows="5" class="mt-1 w-full rounded bg-slate-800 p-2 font-mono text-xs"><?= htmlspecialchars((string) json_encode(json_decode((string) $challenge['content'], true), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?></textarea>
              </label>
              <label class="block text-sm text-slate-300">Answer payload JSON (hidden from players)
                <textarea name="answer_json" required rows="4" class="mt-1 w-full rounded bg-slate-800 p-2 font-mono text-xs"><?= htmlspecialchars((string) json_encode(json_decode((string) $challenge['answer_payload'], true), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?></textarea>
              </label>
              <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" name="is_active" value="1" <?= (int) $challenge['is_active'] === 1 ? 'checked' : '' ?>>
                Active (uncheck to deactivate)
              </label>
              <button class="rounded bg-sky-500 px-4 py-2 font-bold">Save challenge</button>
            </form>
          <?php endforeach ?>
          <?php if ($upcoming === []): ?><p class="text-slate-400">No challenges found.</p><?php endif ?>
        </div>
      </div>
    </section>
    <section class="mt-8 grid gap-6 lg:grid-cols-2">
      <div class="rounded-xl border border-slate-800 p-5">
        <h2 class="text-xl font-bold">Participation</h2>
        <?php foreach ($metrics as $metric): ?>
          <div class="mt-3 rounded bg-slate-900 p-3">
            <?= htmlspecialchars($metric['title'], ENT_QUOTES, 'UTF-8') ?>
            <span class="float-right text-sm text-slate-400"><?= (int) $metric['submitted_count'] ?>/<?= (int) $metric['started_count'] ?> submitted</span>
          </div>
        <?php endforeach ?>
      </div>
      <div class="rounded-xl border border-slate-800 p-5">
        <h2 class="text-xl font-bold">Flagged Submissions</h2>
        <?php foreach ($flags as $flag): ?>
          <div class="mt-3 rounded bg-red-400/10 p-3">
            <strong><?= htmlspecialchars($flag['username'], ENT_QUOTES, 'UTF-8') ?></strong>
            <span class="text-sm text-red-200"> — <?= htmlspecialchars((string) $flag['flag_reason'], ENT_QUOTES, 'UTF-8') ?></span>
            <div class="mt-2 flex gap-2">
              <form method="post" action="actions.php">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="clear_flag">
                <input type="hidden" name="submission_id" value="<?= (int) $flag['id'] ?>">
                <button class="rounded border border-slate-500 px-3 py-1 text-sm">Clear flag</button>
              </form>
              <form method="post" action="actions.php" data-confirm="Ban this user?">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="ban_user">
                <input type="hidden" name="user_id" value="<?= (int) $flag['user_id'] ?>">
                <input type="hidden" name="ban" value="1">
                <button class="rounded border border-red-400 px-3 py-1 text-sm text-red-200">Ban user</button>
              </form>
            </div>
          </div>
        <?php endforeach ?>
        <?php if ($flags === []): ?><p class="mt-3 text-slate-400">No flags.</p><?php endif ?>
      </div>
    </section>
    <section class="mt-8 grid gap-6 lg:grid-cols-2">
      <div class="rounded-xl border border-slate-800 p-5">
        <h2 class="text-xl font-bold">Drop-off Analytics</h2>
        <?php foreach ($dropOff as $row): ?>
          <div class="mt-3 rounded bg-slate-900 p-3">
            <strong><?= htmlspecialchars($row['title'], ENT_QUOTES, 'UTF-8') ?></strong>
            <span class="float-right text-sm text-amber-300"><?= number_format((float) $row['drop_off_pct'], 1) ?>% dropped</span>
            <small class="block text-slate-400"><?= (int) $row['submitted_count'] ?>/<?= (int) $row['started_count'] ?> completed</small>
          </div>
        <?php endforeach ?>
      </div>
      <div class="rounded-xl border border-slate-800 p-5">
        <h2 class="text-xl font-bold">Seasons</h2>
        <?php foreach ($seasons as $season): ?>
          <div class="mt-3 rounded bg-slate-900 p-3">
            <strong><?= htmlspecialchars($season['name'], ENT_QUOTES, 'UTF-8') ?></strong>
            <span class="float-right text-sm <?= (int) $season['is_active'] === 1 ? 'text-emerald-300' : 'text-slate-400' ?>">
              <?= (int) $season['is_active'] === 1 ? 'Active' : 'Closed' ?>
            </span>
          </div>
        <?php endforeach ?>
      </div>
    </section>
    <section class="mt-8 grid gap-6 lg:grid-cols-2">
      <div class="rounded-xl border border-slate-800 p-5">
        <h2 class="text-xl font-bold">User moderation</h2>
        <form method="get" class="mt-4 flex gap-2">
          <input name="user" value="<?= htmlspecialchars($userSearch, ENT_QUOTES, 'UTF-8') ?>"
                 placeholder="Exact username or email" class="min-w-0 flex-1 rounded bg-slate-900 px-3">
          <button class="rounded bg-sky-500 px-4 py-2 font-bold">Find</button>
        </form>
        <?php foreach ($userResults as $result): ?>
          <div class="mt-3 rounded bg-slate-900 p-3">
            <strong><?= htmlspecialchars($result['username'], ENT_QUOTES, 'UTF-8') ?></strong>
            <small class="block text-slate-400"><?= htmlspecialchars($result['email'], ENT_QUOTES, 'UTF-8') ?> · <?= htmlspecialchars($result['role'], ENT_QUOTES, 'UTF-8') ?></small>
            <?php if ($result['role'] !== 'admin' && (int) $result['id'] !== (int) $admin['id']): ?>
              <form method="post" action="actions.php" class="mt-2">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="ban_user">
                <input type="hidden" name="user_id" value="<?= (int) $result['id'] ?>">
                <input type="hidden" name="ban" value="<?= (int) $result['is_banned'] === 1 ? '0' : '1' ?>">
                <button class="rounded border border-red-400 px-3 py-1 text-sm text-red-200">
                  <?= (int) $result['is_banned'] === 1 ? 'Unban user' : 'Ban user' ?>
                </button>
              </form>
            <?php endif ?>
          </div>
        <?php endforeach ?>
        <?php if ($userSearch !== '' && $userResults === []): ?><p class="mt-3 text-slate-400">No matching users.</p><?php endif ?>
      </div>
      <div class="rounded-xl border border-slate-800 p-5">
        <h2 class="text-xl font-bold">Open user reports</h2>
        <?php foreach ($reports as $report): ?>
          <div class="mt-3 rounded bg-slate-900 p-3">
            <strong><?= htmlspecialchars($report['reporter_username'] ?? 'Deleted user', ENT_QUOTES, 'UTF-8') ?></strong>
            <span class="ml-2 text-xs text-amber-300"><?= htmlspecialchars($report['status'], ENT_QUOTES, 'UTF-8') ?></span>
            <p class="mt-1"><?= htmlspecialchars($report['reason'], ENT_QUOTES, 'UTF-8') ?></p>
            <?php if ($report['comment_id'] !== null): ?>
              <p class="mt-2 rounded bg-slate-800 p-2 text-sm"><?= htmlspecialchars((string) $report['comment_body'], ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif ?>
            <small class="text-slate-400">
              <?= $report['target_username'] !== null
                ? (($report['comment_id'] !== null ? 'Comment by ' : 'Submission by ') . htmlspecialchars($report['target_username'], ENT_QUOTES, 'UTF-8'))
                : 'Reported content no longer available' ?>
            </small>
            <div class="mt-2 flex flex-wrap gap-2">
              <?php foreach (($report['status'] === 'open' ? ['reviewed'=>'Review','resolved'=>'Resolve','dismissed'=>'Dismiss'] : ['resolved'=>'Resolve','dismissed'=>'Dismiss']) as $status => $label): ?>
                <form method="post" action="actions.php">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                  <input type="hidden" name="action" value="review_report">
                  <input type="hidden" name="report_id" value="<?= (int) $report['id'] ?>">
                  <input type="hidden" name="status" value="<?= $status ?>">
                  <button class="rounded border border-slate-600 px-3 py-1 text-sm"><?= $label ?></button>
                </form>
              <?php endforeach ?>
              <?php if ($report['comment_id'] !== null && $report['comment_deleted_at'] === null): ?>
                <form method="post" action="actions.php" data-confirm="Remove this comment?">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                  <input type="hidden" name="action" value="delete_comment">
                  <input type="hidden" name="comment_id" value="<?= (int) $report['comment_id'] ?>">
                  <button class="rounded border border-red-400 px-3 py-1 text-sm text-red-200">Delete comment</button>
                </form>
              <?php endif ?>
              <?php if ($report['target_user_id'] !== null): ?>
                <form method="post" action="actions.php" data-confirm="Ban this reported user?">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                  <input type="hidden" name="action" value="ban_user">
                  <input type="hidden" name="user_id" value="<?= (int) $report['target_user_id'] ?>">
                  <input type="hidden" name="ban" value="1">
                  <button class="rounded border border-red-400 px-3 py-1 text-sm text-red-200">Ban user</button>
                </form>
              <?php endif ?>
            </div>
          </div>
        <?php endforeach ?>
        <?php if ($reports === []): ?><p class="mt-3 text-slate-400">No open reports.</p><?php endif ?>
      </div>
    </section>
  </main>
  <script src="../assets/js/confirm-actions.js"></script>
</body>
</html>
