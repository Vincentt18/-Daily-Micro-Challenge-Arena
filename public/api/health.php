<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once dirname(__DIR__, 2) . '/config/database.php';

$checks = [
    'php' => PHP_VERSION_ID >= 80200,
    'pdo_mysql' => extension_loaded('pdo_mysql'),
    'curl' => function_exists('curl_init'),
];

$database = 'unavailable';
$status = 200;
try {
    $pdo = database();
    $pdo->query('SELECT 1');
    $database = 'connected';
} catch (Throwable $exception) {
    $database = 'unavailable';
    $status = 503;
}

$checks['database'] = $database === 'connected';
http_response_code($status);
echo json_encode([
    'status' => $status === 200 ? 'healthy' : 'degraded',
    'server_time' => gmdate('Y-m-d\TH:i:s.v\Z'),
    'checks' => $checks,
], JSON_UNESCAPED_SLASHES);
