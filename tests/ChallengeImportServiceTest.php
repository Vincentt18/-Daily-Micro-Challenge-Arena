<?php

declare(strict_types=1);

use App\Services\ChallengeImportService;
use PHPUnit\Framework\TestCase;

final class ChallengeImportServiceTest extends TestCase
{
    private ChallengeImportService $service;

    protected function setUp(): void
    {
        $this->service = new ChallengeImportService();
    }

    public function testCsvJsonFieldsAreDecodedToArrays(): void
    {
        $valid = $this->validMcq();
        $valid['content'] = json_encode($valid['content']);
        $valid['answer_payload'] = json_encode($valid['answer_payload']);

        $normalized = $this->service->normalize($valid);

        self::assertIsArray($normalized['content']);
        self::assertSame('B', $normalized['answer_payload']['correct_option']);
    }

    public function testMcqWithoutCorrectOptionIsRejected(): void
    {
        $item = $this->validMcq();
        unset($item['answer_payload']['correct_option']);

        $this->expectException(InvalidArgumentException::class);
        $this->service->normalize($item);
    }

    public function testRaggedCsvRowsAreSkippedInsteadOfCausingArrayCombineFailure(): void
    {
        $csv = "title,publish_date,type,content,answer_payload\n"
            . "Challenge,2026-12-10,mcq,\"{\"\"prompt\"\":\"\"Question?\"\",\"\"options\"\":[{\"\"id\"\":\"\"A\"\",\"\"text\"\":\"\"One\"\"},{\"\"id\"\":\"\"B\"\",\"\"text\"\":\"\"Two\"\"}]}\",\"{\"\"correct_option\"\":\"\"B\"\"}\"\n"
            . "Ragged,2026-12-11,mcq\n";
        $parsed = $this->service->parseCsv($csv);

        self::assertCount(1, $parsed['items']);
        self::assertSame(1, $parsed['skipped_rows']);
    }

    private function validMcq(): array
    {
        return [
            'title' => 'Import test',
            'publish_date' => '2026-12-10',
            'type' => 'mcq',
            'difficulty' => 'easy',
            'content' => [
                'prompt' => 'Question?',
                'options' => [
                    ['id' => 'A', 'text' => 'One'],
                    ['id' => 'B', 'text' => 'Two'],
                ],
            ],
            'answer_payload' => ['correct_option' => 'B'],
        ];
    }
}