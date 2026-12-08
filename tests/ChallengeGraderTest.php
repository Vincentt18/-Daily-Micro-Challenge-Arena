<?php

declare(strict_types=1);

use App\Services\ChallengeGrader;
use PHPUnit\Framework\TestCase;

final class ChallengeGraderTest extends TestCase
{
    public function testGradesMultipleChoiceAfterAnAnswerIsSubmitted(): void
    {
        $challenge = [
            'type' => 'mcq',
            'content' => json_encode([
                'prompt' => 'Choose the answer.',
                'options' => [['id' => 'A', 'text' => 'Wrong'], ['id' => 'B', 'text' => 'Right']],
            ], JSON_THROW_ON_ERROR),
            'answer_payload' => json_encode([
                'correct_option' => 'B',
                'explanation' => 'The second option is right.',
            ], JSON_THROW_ON_ERROR),
        ];

        $result = (new ChallengeGrader())->grade($challenge, 'B');

        self::assertSame(1.0, $result['accuracy']);
        self::assertSame('B', $result['correct_answer']);
    }

    public function testNormalizesShortAnswers(): void
    {
        $challenge = [
            'type' => 'short_answer',
            'content' => '{}',
            'answer_payload' => json_encode(['accepted_answers' => ['Daily Arena']], JSON_THROW_ON_ERROR),
        ];

        self::assertSame(1.0, (new ChallengeGrader())->grade($challenge, '  DAILY ARENA ')['accuracy']);
    }

    public function testRejectsMultipleChoiceWithNoValidCorrectOption(): void
    {
        $challenge = [
            'type' => 'mcq',
            'content' => json_encode(['options' => [['id' => 'A']]], JSON_THROW_ON_ERROR),
            'answer_payload' => '{}',
        ];

        $this->expectException(InvalidArgumentException::class);
        (new ChallengeGrader())->grade($challenge, '');
    }
}
