<?php

declare(strict_types=1);

use App\Services\ClientIpService;
use PHPUnit\Framework\TestCase;

final class ClientIpServiceTest extends TestCase
{
    private array $originalServer;
    private string|false $originalTrustedProxies;

    protected function setUp(): void
    {
        $this->originalServer = $_SERVER;
        $this->originalTrustedProxies = getenv('TRUSTED_PROXIES');
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->originalServer;
        if ($this->originalTrustedProxies === false) {
            putenv('TRUSTED_PROXIES');
        } else {
            putenv('TRUSTED_PROXIES=' . $this->originalTrustedProxies);
        }
    }

    public function testUntrustedForwardingHeadersAreIgnored(): void
    {
        putenv('TRUSTED_PROXIES=10.0.0.0/8');
        $_SERVER['REMOTE_ADDR'] = '198.51.100.10';
        $_SERVER['HTTP_CF_CONNECTING_IP'] = '203.0.113.20';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.30';

        self::assertSame('198.51.100.10', ClientIpService::resolve());
    }

    public function testCloudflareHeaderIsAcceptedFromTrustedProxyOnly(): void
    {
        putenv('TRUSTED_PROXIES=10.0.0.0/8');
        $_SERVER['REMOTE_ADDR'] = '10.0.0.5';
        $_SERVER['HTTP_CF_CONNECTING_IP'] = '203.0.113.20';

        self::assertSame('203.0.113.20', ClientIpService::resolve());
    }

    public function testForwardedChainReturnsNearestUntrustedAddress(): void
    {
        putenv('TRUSTED_PROXIES=10.0.0.0/8');
        $_SERVER['REMOTE_ADDR'] = '10.0.0.2';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.8, 10.0.0.1';

        self::assertSame('198.51.100.8', ClientIpService::resolve());
    }
}
