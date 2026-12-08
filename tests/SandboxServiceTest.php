<?php

declare(strict_types=1);

use App\Services\SandboxService;
use PHPUnit\Framework\TestCase;

final class SandboxServiceTest extends TestCase
{
    public function testMissingSandboxConfigurationIsReported(): void
    {
        putenv('JUDGE0_URL');
        $sandbox = new SandboxService('');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Code sandbox is not configured.');
        $sandbox->evaluate(
            [['stdin' => '', 'expected_output' => '42']],
            'print("42")',
            71
        );
    }

    public function testSourceCodeSizeLimitIsEnforced(): void
    {
        putenv('JUDGE0_URL=https://sandbox.invalid');
        $sandbox = new SandboxService('https://sandbox.invalid');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Source code exceeds');
        $sandbox->evaluate(
            [['stdin' => '', 'expected_output' => 'ok']],
            str_repeat('x', 50001),
            71
        );
    }
}
