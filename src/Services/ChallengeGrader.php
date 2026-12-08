<?php

declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;
use JsonException;
use RuntimeException;

final class ChallengeGrader
{
    public function grade(array $challenge, mixed $answer): array
    {
        try {
            $payload = json_decode((string) $challenge['answer_payload'], true, 512, JSON_THROW_ON_ERROR);
            $content = json_decode((string) $challenge['content'], true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('Challenge answer configuration is invalid.', 0, $exception);
        }

        $accuracy = 0.0;
        switch ((string) $challenge['type']) {
            case 'mcq':
                $correctOption = $payload['correct_option'] ?? null;
                $optionIds = array_column((array) ($content['options'] ?? []), 'id');
                if (!is_string($correctOption) || $correctOption === '' ||
                    !in_array($correctOption, $optionIds, true)) {
                    throw new InvalidArgumentException('Challenge answer configuration is invalid.');
                }
                $submittedOption = is_string($answer) ? $answer : '';
                $accuracy = hash_equals($correctOption, $submittedOption) ? 1.0 : 0.0;
                break;

            case 'short_answer':
            case 'math':
                $accepted = $payload['accepted_answers'] ?? [];
                if (!is_array($accepted) || $accepted === []) {
                    throw new InvalidArgumentException('Challenge answer configuration is invalid.');
                }
                $normalized = is_string($answer) ? mb_strtolower(trim($answer), 'UTF-8') : '';
                foreach ($accepted as $candidate) {
                    if (is_string($candidate) &&
                        hash_equals(mb_strtolower(trim($candidate), 'UTF-8'), $normalized)) {
                        $accuracy = 1.0;
                        break;
                    }
                }
                break;

            case 'code':
                $sourceCode = is_array($answer) ? ($answer['source'] ?? '') : $answer;
                $languageId = filter_var(
                    $content['language_id'] ?? 71,
                    FILTER_VALIDATE_INT
                );
                if ($languageId === false || !SandboxService::supportsLanguageId((int) $languageId)) {
                    throw new InvalidArgumentException('Challenge uses an unsupported code language.');
                }
                if (!is_string($sourceCode) || trim($sourceCode) === '' || strlen($sourceCode) > 50000) {
                    throw new InvalidArgumentException('Source code must be between 1 and 50000 bytes.');
                }
                $testCases = $payload['test_cases'] ?? [];
                if (!is_array($testCases) || $testCases === []) {
                    throw new InvalidArgumentException('Challenge answer configuration is invalid.');
                }
                $evaluation = (new SandboxService())->evaluate($testCases, $sourceCode, (int) $languageId);
                $accuracy = (float) $evaluation['accuracy'];
                break;

            default:
                throw new InvalidArgumentException('Challenge type is not enabled.');
        }

        return [
            'accuracy' => $accuracy,
            'correct_answer' => $payload['correct_option'] ?? ($payload['accepted_answers'][0] ?? null),
            'explanation' => $payload['explanation'] ?? null,
        ];
    }
}
