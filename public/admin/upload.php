<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/config/security.php';
require_once dirname(__DIR__, 2) . '/src/Middleware/AdminMiddleware.php';
require_once dirname(__DIR__, 2) . '/src/Services/ChallengeImportService.php';

startSecureSession();
App\Middleware\AdminMiddleware::requireAdmin();
$pdo = database();
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken($_POST['csrf_token'] ?? null);
    if (!isset($_FILES['upload']) || ($_FILES['upload']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $message = 'A valid JSON or CSV file is required.';
    } elseif ((int) ($_FILES['upload']['size'] ?? 0) > 2 * 1024 * 1024) {
        $message = 'Upload must be no larger than 2 MB.';
    } else {
        $items = [];
        $skippedRows = 0;
        $importService = new App\Services\ChallengeImportService();
        $extension = strtolower(pathinfo((string) $_FILES['upload']['name'], PATHINFO_EXTENSION));
        if ($extension === 'json') {
            try {
                $items = $importService->decodeJsonUpload(
                    (string) file_get_contents($_FILES['upload']['tmp_name'])
                );
            } catch (JsonException | InvalidArgumentException $exception) {
                $message = $exception->getMessage();
            }
        } elseif ($extension === 'csv') {
            try {
                $parsed = $importService->parseCsv(
                    (string) file_get_contents($_FILES['upload']['tmp_name'])
                );
                $items = $parsed['items'];
                $skippedRows = $parsed['skipped_rows'];
            } catch (InvalidArgumentException $exception) {
                $message = $exception->getMessage();
            }
        } else {
            $message = 'Only JSON and CSV uploads are accepted.';
        }

        if ($message === '') {
            $insert = $pdo->prepare(
                'INSERT INTO challenges
                   (title,category,type,difficulty,content,answer_payload,time_limit_sec,base_points,publish_date,reserve_pool)
                 VALUES
                   (:title,:category,:type,:difficulty,:content,:answer_payload,:time_limit,:base_points,:publish_date,:reserve_pool)'
            );
            $inserted = 0;
            $invalid = 0;
            $duplicates = 0;

            foreach ($items as $item) {
                try {
                    if (!is_array($item)) {
                        throw new InvalidArgumentException('Challenge entry must be an object.');
                    }
                    $challenge = $importService->normalize($item);
                } catch (InvalidArgumentException | JsonException $exception) {
                    $invalid++;
                    continue;
                }

                try {
                    $insert->execute([
                        'title' => $challenge['title'],
                        'category' => $challenge['category'],
                        'type' => $challenge['type'],
                        'difficulty' => $challenge['difficulty'],
                        'content' => json_encode($challenge['content'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
                        'answer_payload' => json_encode($challenge['answer_payload'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
                        'time_limit' => $challenge['time_limit_sec'],
                        'base_points' => $challenge['base_points'],
                        'publish_date' => $challenge['publish_date'],
                        'reserve_pool' => $challenge['reserve_pool'],
                    ]);
                    $inserted++;
                } catch (PDOException $exception) {
                    if ($exception->getCode() === '23000') {
                        $duplicates++;
                        continue;
                    }
                    throw $exception;
                }
            }
            $message = "Imported {$inserted}; invalid {$invalid}; duplicate dates {$duplicates}; ragged CSV rows {$skippedRows}.";
        }
    }
}
$token = csrfToken();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Bulk Upload - Admin</title>
  <link rel="stylesheet" href="../assets/css/app.css">
</head>
<body class="min-h-screen bg-slate-950 text-white">
  <main class="mx-auto max-w-xl px-4 py-8">
    <a href="index.php" class="text-sky-300">Back to dashboard</a>
    <h1 class="mt-6 text-3xl font-bold">Bulk Challenge Upload</h1>
    <?php if ($message !== ''): ?><p class="mt-4 rounded bg-slate-800 p-3"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></p><?php endif ?>
    <form method="post" enctype="multipart/form-data" class="mt-6 space-y-4">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
      <input type="file" name="upload" accept=".json,.csv" required class="w-full rounded border border-slate-700 p-3">
      <button class="w-full rounded bg-sky-500 py-3 font-bold">Import</button>
    </form>
  </main>
</body>
</html>
