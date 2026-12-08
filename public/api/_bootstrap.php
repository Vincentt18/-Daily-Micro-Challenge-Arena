<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$root = dirname(__DIR__, 2);
require_once $root . '/config/database.php';
require_once $root . '/config/security.php';
require_once $root . '/src/Services/ScoringEngine.php';
require_once $root . '/src/Services/TimerService.php';
require_once $root . '/src/Repositories/ChallengeRepository.php';
require_once $root . '/src/Repositories/SubmissionRepository.php';
require_once $root . '/src/Services/SandboxService.php';
require_once $root . '/src/Services/EloService.php';
require_once $root . '/src/Services/RateLimitService.php';
require_once $root . '/src/Services/ClientIpService.php';
require_once $root . '/src/Services/AntiCheatService.php';
require_once $root . '/src/Services/StreakService.php';
require_once $root . '/src/Services/ChallengeGrader.php';

function jsonResponse(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}
