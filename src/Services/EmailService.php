<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

final class EmailService
{
    public function send(string $recipient, string $subject, string $body): void
    {
        require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

        $host = trim((string) (getenv('SMTP_HOST') ?: ''));
        $port = filter_var(getenv('SMTP_PORT') ?: '587', FILTER_VALIDATE_INT);
        $username = (string) (getenv('SMTP_USERNAME') ?: '');
        $password = (string) (getenv('SMTP_PASSWORD') ?: '');
        $fromEmail = trim((string) (getenv('SMTP_FROM_EMAIL') ?: ''));
        $fromName = trim((string) (getenv('SMTP_FROM_NAME') ?: 'Daily Arena'));
        $encryption = strtolower(trim((string) (getenv('SMTP_ENCRYPTION') ?: 'tls')));

        if ($host === '' || !preg_match('/^[A-Za-z0-9.-]+$/', $host) ||
            $port === false || $port < 1 || $port > 65535 ||
            !filter_var($fromEmail, FILTER_VALIDATE_EMAIL) ||
            !filter_var($recipient, FILTER_VALIDATE_EMAIL) ||
            !in_array($encryption, ['tls', 'ssl', 'none'], true) ||
            (($username === '') !== ($password === ''))) {
            throw new RuntimeException('SMTP configuration is incomplete or invalid.');
        }

        $auth = $username === ''
            ? ''
            : rawurlencode($username) . ':' . rawurlencode($password) . '@';
        $dsn = 'smtp://' . $auth . $host . ':' . $port;
        if ($encryption !== 'none') {
            $dsn .= '?encryption=' . $encryption;
        }

        $email = (new Email())
            ->from(new Address($fromEmail, $fromName))
            ->to($recipient)
            ->subject($subject)
            ->text($body);
        try {
            (new Mailer(Transport::fromDsn($dsn)))->send($email);
        } catch (TransportExceptionInterface|\InvalidArgumentException $exception) {
            throw new RuntimeException('SMTP message delivery failed.', 0, $exception);
        }
    }

    public function appUrl(): string
    {
        if ((getenv('APP_ENV') ?: 'local') === 'local' &&
            isset($_SERVER['HTTP_HOST'], $_SERVER['SCRIPT_NAME']) &&
            preg_match(
                '/^(localhost|127\.0\.0\.1|\[::1\])(?::([0-9]{1,5}))?$/iD',
                (string) $_SERVER['HTTP_HOST'],
                $matches
            ) === 1) {
            $scheme = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off'
                ? 'https'
                : 'http';
            $port = isset($matches[2]) && $matches[2] !== ''
                ? (int) $matches[2]
                : (int) ($_SERVER['SERVER_PORT'] ?? ($scheme === 'https' ? 443 : 80));
            if ($port >= 1 && $port <= 65535) {
                $scriptName = str_replace('\\', '/', (string) $_SERVER['SCRIPT_NAME']);
                $directory = str_replace('\\', '/', dirname($scriptName));
                $basePath = $directory === '.' || $directory === '/'
                    ? ''
                    : rtrim($directory, '/');
                $url = $scheme . '://' . $matches[1];
                if (!(($scheme === 'http' && $port === 80) ||
                    ($scheme === 'https' && $port === 443))) {
                    $url .= ':' . $port;
                }
                return $url . $basePath;
            }
        }

        $url = rtrim((string) (getenv('APP_URL') ?: ''), '/');
        $parts = parse_url($url);
        if ($url === '' || !is_array($parts) ||
            !in_array($parts['scheme'] ?? '', ['http', 'https'], true) ||
            empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException('APP_URL must be an absolute HTTP(S) URL.');
        }
        return $url;
    }
}
