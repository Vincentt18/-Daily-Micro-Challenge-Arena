<?php

declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use InvalidArgumentException;

final class ChallengeImportService
{
    public function decodeJsonUpload(string $contents): array
    {
        $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($decoded) || !array_is_list($decoded)) {
            throw new InvalidArgumentException('JSON upload must be an array of challenge objects.');
        }
        return $decoded;
    }

    public function parseCsv(string $contents): array
    {
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new \RuntimeException('Could not parse uploaded CSV.');
        }
        fwrite($stream, $contents);
        rewind($stream);
        $headers = fgetcsv($stream, null, ',', '"', '');
        if (!is_array($headers) || $headers === []) {
            fclose($stream);
            throw new InvalidArgumentException('CSV file is empty.');
        }

        $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]);
        $headers = array_map(static fn($header): string => trim((string) $header), $headers);
        if (in_array('', $headers, true) || count(array_unique($headers)) !== count($headers)) {
            fclose($stream);
            throw new InvalidArgumentException('CSV headers must be non-empty and unique.');
        }

        $items = [];
        $skippedRows = 0;
        while (($row = fgetcsv($stream, null, ',', '"', '')) !== false) {
            if (count($row) !== count($headers)) {
                $skippedRows++;
                continue;
            }
            $items[] = array_combine($headers, $row);
        }
        fclose($stream);
        return ['items' => $items, 'skipped_rows' => $skippedRows];
    }

    public function normalize(array $item): array
    {
        $title = trim((string) ($item['title'] ?? ''));
        $date = trim((string) ($item['publish_date'] ?? ''));
        $dateValue = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $dateErrors = DateTimeImmutable::getLastErrors();
        if ($title === '' || strlen($title) > 160 || !$dateValue ||
            ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0)) ||
            $dateValue->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException('A valid title and publish_date are required.');
        }

        $type = (string) ($item['type'] ?? 'mcq');
        $difficulty = (string) ($item['difficulty'] ?? 'easy');
        if (!in_array($type, ['mcq', 'short_answer', 'math', 'code'], true) ||
            !in_array($difficulty, ['easy', 'medium', 'hard'], true)) {
            throw new InvalidArgumentException('Challenge type or difficulty is invalid.');
        }

        $content = $this->decodeJsonField($item['content'] ?? null, 'content');
        $answerPayload = $this->decodeJsonField($item['answer_payload'] ?? null, 'answer_payload');
        if (!isset($content['prompt']) || !is_string($content['prompt']) || trim($content['prompt']) === '') {
            throw new InvalidArgumentException('Challenge content must include a prompt.');
        }

        if ($type === 'mcq') {
            $this->validateMcq($content, $answerPayload);
        } elseif ($type === 'short_answer' || $type === 'math') {
            $accepted = $answerPayload['accepted_answers'] ?? null;
            if (!is_array($accepted) || $accepted === []) {
                throw new InvalidArgumentException('Short-answer challenges need accepted_answers.');
            }
            foreach ($accepted as $value) {
                if (!is_string($value) || trim($value) === '') {
                    throw new InvalidArgumentException('Accepted answers must be non-empty strings.');
                }
            }
        } else {
            $testCases = $answerPayload['test_cases'] ?? null;
            if (!is_array($testCases) || $testCases === []) {
                throw new InvalidArgumentException('Code challenges need hidden test_cases.');
            }
            foreach ($testCases as $testCase) {
                if (!is_array($testCase) || !isset($testCase['expected_output']) ||
                    !is_string($testCase['expected_output'])) {
                    throw new InvalidArgumentException('Every test case needs an expected_output string.');
                }
            }
        }

        return [
            'title' => $title,
            'publish_date' => $date,
            'category' => trim((string) ($item['category'] ?? 'General')),
            'type' => $type,
            'difficulty' => $difficulty,
            'content' => $content,
            'answer_payload' => $answerPayload,
            'time_limit_sec' => max(1, min(3600, (int) ($item['time_limit_sec'] ?? 60))),
            'base_points' => max(1, min(100000, (int) ($item['base_points'] ?? 1000))),
            'reserve_pool' => (int) ((int) ($item['reserve_pool'] ?? 0) === 1),
        ];
    }

    private function validateMcq(array $content, array $answerPayload): void
    {
        $options = $content['options'] ?? null;
        if (!is_array($options) || count($options) < 2) {
            throw new InvalidArgumentException('MCQ challenges need at least two options.');
        }
        $optionIds = [];
        foreach ($options as $option) {
            if (!is_array($option) || !isset($option['id'], $option['text']) ||
                !is_string($option['id']) || trim($option['id']) === '' ||
                !is_string($option['text']) || trim($option['text']) === '') {
                throw new InvalidArgumentException('Every MCQ option needs a non-empty id and text.');
            }
            if (in_array($option['id'], $optionIds, true)) {
                throw new InvalidArgumentException('MCQ option ids must be unique.');
            }
            $optionIds[] = $option['id'];
        }
        $correctOption = $answerPayload['correct_option'] ?? null;
        if (!is_string($correctOption) || !in_array($correctOption, $optionIds, true)) {
            throw new InvalidArgumentException('MCQ answer_payload must select one of the option ids.');
        }
    }

    private function decodeJsonField(mixed $value, string $field): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (!is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException("{$field} must contain a JSON object.");
        }
        $decoded = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) {
            throw new InvalidArgumentException("{$field} must decode to an object.");
        }
        return $decoded;
    }
}