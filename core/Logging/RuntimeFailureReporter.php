<?php

declare(strict_types=1);

namespace Forwext\Core\Logging;

use Throwable;

final readonly class RuntimeFailureReporter
{
    public function __construct(private string $logPath)
    {
    }

    public function report(Throwable $failure, ?string $requestUri = null, ?string $requestId = null): string
    {
        $requestId = is_string($requestId) && preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{7,127}$/D', $requestId) === 1
            ? $requestId
            : null;
        $reference = $requestId ?? strtoupper(bin2hex(random_bytes(6)));
        $requestPath = $this->requestPath($requestUri);
        $chain = [];
        $current = $failure;
        $index = 0;
        do {
            $chain[] = [
                'exception_class' => $current::class,
                'exception_code' => (string) $current->getCode(),
                'exception_message' => $this->sanitize($current->getMessage()),
                'file' => $current->getFile(),
                'line' => $current->getLine(),
            ];
            $current = $current->getPrevious();
            ++$index;
        } while ($current instanceof Throwable && $index < 12);

        $primary = $chain[0];
        $record = [
            'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
            'level' => 'error',
            'message' => 'Unhandled HTTP exception',
            'context' => [
                'request_id' => $reference,
                'request_path' => $requestPath,
                'exception_class' => $primary['exception_class'],
                'exception_code' => $primary['exception_code'],
                'exception_message' => $primary['exception_message'],
                'file' => $primary['file'],
                'line' => $primary['line'],
                'exception_chain' => $chain,
            ],
        ];
        $payload = json_encode(
            $record,
            JSON_UNESCAPED_SLASHES
                | JSON_UNESCAPED_UNICODE
                | JSON_INVALID_UTF8_SUBSTITUTE
                | JSON_PARTIAL_OUTPUT_ON_ERROR,
        );
        $directory = dirname($this->logPath);
        if ($payload !== false && !is_dir($directory)) {
            @mkdir($directory, 0700, true);
        }

        $logged = false;
        if ($payload !== false && is_dir($directory) && !is_link($this->logPath)) {
            $written = @file_put_contents(
                $this->logPath,
                $payload . PHP_EOL,
                FILE_APPEND | LOCK_EX,
            );
            $logged = $written !== false;
            if ($logged && is_file($this->logPath)) {
                @chmod($this->logPath, 0600);
            }
        }
        if (!$logged) {
            @error_log('Forwext runtime failure: ' . $payload);
        }

        return $reference;
    }

    private function requestPath(?string $requestUri): ?string
    {
        if ($requestUri === null || $requestUri === '') {
            return null;
        }

        $path = parse_url($requestUri, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            return null;
        }

        $path = preg_replace('/[\x00-\x1F\x7F]+/', '', $path) ?? '';
        if ($path === '') {
            return null;
        }

        return strlen($path) > 300 ? substr($path, 0, 300) : $path;
    }

    private function sanitize(string $message): string
    {
        $message = preg_replace('/[\r\n\t]+/', ' ', $message) ?? '';
        $message = preg_replace(
            '/((?:password|passwd|pwd|secret|token|authorization)\s*[=:]\s*)[^\s;]+/i',
            '$1[REDACTED]',
            $message,
        ) ?? $message;

        if (strlen($message) > 700) {
            $message = substr($message, 0, 697) . '...';
        }

        return trim($message);
    }
}
