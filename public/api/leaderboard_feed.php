<?php

declare(strict_types=1);

require __DIR__ . '/_bootstrap.php';
require_once dirname(__DIR__, 2) . '/src/Services/LeaderboardService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonResponse(405, ['error' => 'Method not allowed']);
}

$pdo = database();
$period = (string) ($_GET['period'] ?? 'daily');
$limit = filter_var($_GET['limit'] ?? 50, FILTER_VALIDATE_INT);
$offset = filter_var($_GET['offset'] ?? 0, FILTER_VALIDATE_INT);
startSecureSession();
$userId = isset($_SESSION['user']['id']) ? (int) $_SESSION['user']['id'] : null;

try {
    $service = new App\Services\LeaderboardService($pdo);
    jsonResponse(200, $service->feed(
        $period,
        is_int($limit) ? $limit : 50,
        is_int($offset) ? $offset : 0,
        $userId
    ));
} catch (InvalidArgumentException $exception) {
    jsonResponse(400, ['error' => $exception->getMessage()]);
}
