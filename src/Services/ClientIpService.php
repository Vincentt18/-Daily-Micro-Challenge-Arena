<?php

declare(strict_types=1);

namespace App\Services;

final class ClientIpService
{
    public static function resolve(): string
    {
        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (filter_var($remote, FILTER_VALIDATE_IP) === false) {
            return 'unknown';
        }

        $trustedProxies = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) (getenv('TRUSTED_PROXIES') ?: ''))
        )));
        if (!self::isTrustedProxy($remote, $trustedProxies)) {
            return $remote;
        }

        $cloudflareIp = trim((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
        if (filter_var($cloudflareIp, FILTER_VALIDATE_IP) !== false) {
            return $cloudflareIp;
        }

        $forwarded = explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
        $chain = array_values(array_filter(
            array_map('trim', $forwarded),
            static fn(string $ip): bool => filter_var($ip, FILTER_VALIDATE_IP) !== false
        ));
        $client = $remote;
        foreach (array_reverse($chain) as $candidate) {
            if (!self::isTrustedProxy($client, $trustedProxies)) {
                break;
            }
            $client = $candidate;
        }
        return $client;
    }

    private static function isTrustedProxy(string $ip, array $trustedProxies): bool
    {
        foreach ($trustedProxies as $range) {
            if (!str_contains($range, '/')) {
                if (hash_equals($range, $ip)) {
                    return true;
                }
                continue;
            }

            [$network, $prefixText] = explode('/', $range, 2);
            $packedIp = inet_pton($ip);
            $packedNetwork = inet_pton($network);
            if ($packedIp === false || $packedNetwork === false ||
                strlen($packedIp) !== strlen($packedNetwork) ||
                !ctype_digit($prefixText)) {
                continue;
            }
            $prefix = (int) $prefixText;
            $maximumPrefix = strlen($packedIp) * 8;
            if ($prefix < 0 || $prefix > $maximumPrefix) {
                continue;
            }

            $fullBytes = intdiv($prefix, 8);
            if (substr($packedIp, 0, $fullBytes) !== substr($packedNetwork, 0, $fullBytes)) {
                continue;
            }
            $remainingBits = $prefix % 8;
            if ($remainingBits === 0) {
                return true;
            }
            $mask = (0xFF << (8 - $remainingBits)) & 0xFF;
            if ((ord($packedIp[$fullBytes]) & $mask) === (ord($packedNetwork[$fullBytes]) & $mask)) {
                return true;
            }
        }
        return false;
    }
}
