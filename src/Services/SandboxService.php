<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use RuntimeException;

final class SandboxService
{
    public const SUPPORTED_LANGUAGE_IDS = [50, 54, 62, 63, 71];

    private string $baseUrl;
    private ?string $apiKey;
    private ?string $authToken;
    private ?string $rapidApiHost;

    public function __construct(?string $baseUrl = null, ?string $apiKey = null, ?string $authToken = null)
    {
        $this->baseUrl = rtrim($baseUrl ?: (string) (getenv('JUDGE0_URL') ?: ''), '/');
        $this->apiKey = $apiKey ?: (getenv('JUDGE0_API_KEY') ?: null);
        $this->authToken = $authToken ?: (getenv('JUDGE0_AUTH_TOKEN') ?: null);
        $configuredHost = getenv('JUDGE0_RAPIDAPI_HOST') ?: (string) parse_url($this->baseUrl, PHP_URL_HOST);
        $this->rapidApiHost = str_ends_with(strtolower($configuredHost), '.rapidapi.com')
            ? $configuredHost
            : null;
    }

    public function evaluate(array $testCases, string $sourceCode, int $languageId = 71): array
    {
        if ($this->baseUrl === '') {
            throw new RuntimeException('Code sandbox is not configured.');
        }
        if (!function_exists('curl_init')) {
            throw new RuntimeException('PHP cURL is required for code execution.');
        }
        if (!self::supportsLanguageId($languageId)) {
            throw new InvalidArgumentException('Unsupported code language.');
        }
        if (strlen($sourceCode) > 50000) {
            throw new RuntimeException('Source code exceeds the 50 KB limit.');
        }
        if ($testCases === []) {
            throw new RuntimeException('Challenge has no hidden test cases.');
        }

        $passed = 0;
        $details = [];
        foreach ($testCases as $testCase) {
            $testLanguageId = (int) ($testCase['language_id'] ?? $languageId);
            if (!self::supportsLanguageId($testLanguageId)) {
                throw new InvalidArgumentException('Challenge uses an unsupported code language.');
            }
            $expected = rtrim((string) ($testCase['expected_output'] ?? ''), "\r\n");
            $stdin = (string) ($testCase['stdin'] ?? '');
            $submission = [
                'source_code' => $sourceCode,
                'language_id' => $testLanguageId,
                'stdin' => $stdin,
                'cpu_time_limit' => (float) ($testCase['cpu_time_limit'] ?? 2),
                'memory_limit' => (int) ($testCase['memory_limit'] ?? 128000),
            ];

            $token = $this->createSubmission($submission);
            $result = $this->waitForResult($token);
            $actual = rtrim((string) ($result['stdout'] ?? ''), "\r\n");
            $statusId = (int) ($result['status']['id'] ?? 0);
            $passedCase = $statusId === 3 && hash_equals($expected, $actual);
            if ($passedCase) {
                $passed++;
            }
            $details[] = [
                'passed' => $passedCase,
                'status' => $result['status']['description'] ?? 'Unknown',
            ];
        }

        return [
            'passed' => $passed,
            'total' => count($testCases),
            'accuracy' => count($testCases) > 0 ? $passed / count($testCases) : 0.0,
            'details' => $details,
        ];
    }

    public static function supportsLanguageId(int $languageId): bool
    {
        return in_array($languageId, self::SUPPORTED_LANGUAGE_IDS, true);
    }

    private function createSubmission(array $submission): string
    {
        $body = json_encode($submission, JSON_UNESCAPED_SLASHES);
        $response = $this->request(
            '/submissions?base64_encoded=false&wait=false',
            'POST',
            $body
        );
        $token = $response['token'] ?? null;
        if (!is_string($token) || $token === '') {
            throw new RuntimeException('Judge0 did not return a submission token.');
        }
        return $token;
    }

    private function waitForResult(string $token): array
    {
        for ($attempt = 0; $attempt < 30; $attempt++) {
            $result = $this->request(
                '/submissions/' . rawurlencode($token) . '?base64_encoded=false',
                'GET'
            );
            $statusId = (int) ($result['status']['id'] ?? 0);
            if ($statusId > 1) {
                return $result;
            }
            usleep(100000);
        }
        throw new RuntimeException('Sandbox execution timed out.');
    }

    private function request(string $path, string $method, ?string $body = null): array
    {
        $handle = curl_init($this->baseUrl . $path);
        if ($handle === false) {
            throw new RuntimeException('Could not initialize sandbox connection.');
        }
        $headers = ['Accept: application/json'];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }
        if ($this->authToken !== null) {
            $headers[] = 'X-Auth-Token: ' . $this->authToken;
        }
        if ($this->apiKey !== null && $this->rapidApiHost !== null) {
            $headers[] = 'X-RapidAPI-Key: ' . $this->apiKey;
            $headers[] = 'X-RapidAPI-Host: ' . $this->rapidApiHost;
        }
        curl_setopt_array($handle, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_POSTFIELDS => $body,
        ]);
        $response = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $error = curl_error($handle);
        curl_close($handle);
        if ($response === false || $error !== '') {
            throw new RuntimeException('Sandbox connection failed: ' . $error);
        }
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('Sandbox returned HTTP ' . $status . '.');
        }
        $decoded = json_decode((string) $response, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Sandbox returned invalid JSON.');
        }
        return $decoded;
    }
}
