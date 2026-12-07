<?php

declare(strict_types=1);

/**
 * Read-only live HTTP smoke test for a public Forwext installation.
 *
 * Usage:
 *   php bin/forwext-smoke.php https://forum.example.com
 *   php bin/forwext-smoke.php --url=https://forum.example.com --json
 *   FORWEXT_SMOKE_COOKIE='forwext_session=...' php bin/forwext-smoke.php https://forum.example.com --json
 *   php bin/forwext-smoke.php https://forum.example.com --cookie-file=/secure/cookie.txt
 *   php bin/forwext-smoke.php https://forum.example.com --max-ms=1200 --strict
 */

$url = null;
$json = false;
$timeout = 10;
$cookieFile = null;
$strict = false;
$maxMs = 0;
foreach (array_slice($argv, 1) as $argument) {
    if ($argument === '--json') {
        $json = true;
        continue;
    }
    if ($argument === '--strict') {
        $strict = true;
        continue;
    }
    if (str_starts_with($argument, '--url=')) {
        $url = substr($argument, 6);
        continue;
    }
    if (str_starts_with($argument, '--timeout=')) {
        $timeout = max(1, min(60, (int) substr($argument, 10)));
        continue;
    }
    if (str_starts_with($argument, '--cookie-file=')) {
        $cookieFile = substr($argument, 14);
        continue;
    }
    if (str_starts_with($argument, '--max-ms=')) {
        $maxMs = max(0, min(60000, (int) substr($argument, 9)));
        continue;
    }
    if (!str_starts_with($argument, '--') && $url === null) {
        $url = $argument;
    }
}

$fail = static function (string $message): never {
    fwrite(STDERR, $message . PHP_EOL);
    exit(2);
};

if ($url === null || filter_var($url, FILTER_VALIDATE_URL) === false) {
    $fail('Kullanım: php bin/forwext-smoke.php https://forum.example.com [--json] [--strict] [--timeout=10] [--max-ms=1200] [--cookie-file=/secure/cookie.txt]');
}

$cookie = getenv('FORWEXT_SMOKE_COOKIE');
$cookie = is_string($cookie) ? trim($cookie) : '';
if ($cookieFile !== null) {
    $cookieFromFile = @file_get_contents($cookieFile);
    if ($cookieFromFile === false) {
        $fail('Oturum çerez dosyası okunamadı.');
    }
    $cookie = trim($cookieFromFile);
}
if (str_starts_with(strtolower($cookie), 'cookie:')) {
    $cookie = trim(substr($cookie, 7));
}
if ($cookie !== '' && (strlen($cookie) > 4096 || preg_match('/[\r\n\0]/', $cookie) === 1)) {
    $fail('Oturum çerezi geçersiz veya çok uzun.');
}

$parts = parse_url($url);
if (!is_array($parts) || !isset($parts['scheme'], $parts['host']) || !in_array($parts['scheme'], ['http', 'https'], true)) {
    $fail('URL yalnızca http:// veya https:// şeması içermelidir.');
}

$base = rtrim($url, '/');
$paths = [
    '/' => ['type' => 'text/html'],
    '/forums' => ['type' => 'text/html'],
    '/whats-new' => [
        'type' => 'text/html',
        'statuses' => [401],
        'marker' => 'Oturum gerekli',
        'required_headers' => ['x-robots-tag' => 'noindex'],
    ],
    '/members' => ['type' => 'text/html'],
    '/help' => ['type' => 'text/html'],
    '/robots.txt' => ['type' => 'text/plain'],
    '/sitemap.xml' => ['type' => 'xml'],
    '/feed.rss' => ['type' => 'xml'],
    '/feed.atom' => ['type' => 'xml'],
    '/manifest.webmanifest' => ['type' => 'manifest'],
    '/account' => [
        'type' => 'text/html',
        'statuses' => [401],
        'marker' => 'Oturum gerekli',
        'required_headers' => ['x-robots-tag' => 'noindex'],
    ],
    '/account/preferences' => [
        'type' => 'text/html',
        'statuses' => [401],
        'marker' => 'Oturum gerekli',
        'required_headers' => ['x-robots-tag' => 'noindex'],
    ],
    '/account/sessions' => [
        'type' => 'text/html',
        'statuses' => [401],
        'marker' => 'Oturum gerekli',
        'required_headers' => ['x-robots-tag' => 'noindex'],
    ],
    '/account/security' => [
        'type' => 'text/html',
        'statuses' => [401],
        'marker' => 'Oturum gerekli',
        'required_headers' => ['x-robots-tag' => 'noindex'],
    ],
    '/account/profile' => [
        'type' => 'text/html',
        'statuses' => [401],
        'marker' => 'Oturum gerekli',
        'required_headers' => ['x-robots-tag' => 'noindex'],
    ],
    '/account/conversations' => [
        'type' => 'text/html',
        'statuses' => [401],
        'marker' => 'Oturum gerekli',
        'required_headers' => ['x-robots-tag' => 'noindex'],
    ],
    '/account/notifications' => [
        'type' => 'text/html',
        'statuses' => [401],
        'marker' => 'Oturum gerekli',
        'required_headers' => ['x-robots-tag' => 'noindex'],
    ],
    '/account/notification-settings' => [
        'type' => 'text/html',
        'statuses' => [401],
        'marker' => 'Oturum gerekli',
        'required_headers' => ['x-robots-tag' => 'noindex'],
    ],
    '/account/bookmarks' => [
        'type' => 'text/html',
        'statuses' => [401],
        'marker' => 'Oturum gerekli',
        'required_headers' => ['x-robots-tag' => 'noindex'],
    ],
    '/account/reactions' => [
        'type' => 'text/html',
        'statuses' => [401],
        'marker' => 'Oturum gerekli',
        'required_headers' => ['x-robots-tag' => 'noindex'],
    ],
    '/account/relationships' => [
        'type' => 'text/html',
        'statuses' => [401],
        'marker' => 'Oturum gerekli',
        'required_headers' => ['x-robots-tag' => 'noindex'],
    ],
    '/account/invites' => [
        'type' => 'text/html',
        'statuses' => [401],
        'marker' => 'Oturum gerekli',
        'required_headers' => ['x-robots-tag' => 'noindex'],
    ],
];
$modes = [['name' => 'guest', 'cookie' => null]];
if ($cookie !== '') {
    $modes[] = ['name' => 'authenticated', 'cookie' => $cookie];
}

$results = [];
$failures = 0;
$warnings = 0;
foreach ($paths as $path => $definition) {
    foreach ($modes as $mode) {
        $modeName = $mode['name'];
        $modeCookie = $mode['cookie'];
        $modeDefinition = $definition;
        if ($modeName === 'authenticated') {
            $modeDefinition['statuses'] = [200];
            unset($modeDefinition['marker'], $modeDefinition['required_headers']);
        }

        $expectedType = $modeDefinition['type'];
        $target = $base . $path;
        $headers = [
            'User-Agent: ForwextSmoke/1.2 (+read-only)',
            'Accept: text/html,application/xhtml+xml,application/xml,application/json,text/plain;q=0.8,*/*;q=0.1',
            'Cache-Control: no-cache',
        ];
        if (is_string($modeCookie)) {
            $headers[] = 'Cookie: ' . $modeCookie;
        }
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => implode("\r\n", $headers),
                'timeout' => $timeout,
                'ignore_errors' => true,
                'follow_location' => false,
                'max_redirects' => 0,
            ],
        ]);

        $startedAt = microtime(true);
        $body = @file_get_contents($target, false, $context);
        $durationMs = round((microtime(true) - $startedAt) * 1000, 1);
        $responseHeaders = function_exists('http_get_last_response_headers')
            ? http_get_last_response_headers()
            : (isset($http_response_header) && is_array($http_response_header) ? $http_response_header : []);
        $status = 0;
        foreach ($responseHeaders as $header) {
            if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $header, $match) === 1) {
                $status = (int) $match[1];
                break;
            }
        }

        $headerMap = [];
        foreach ($responseHeaders as $header) {
            if (str_contains($header, ':')) {
                [$name, $value] = explode(':', $header, 2);
                $headerMap[strtolower(trim($name))] = trim($value);
            }
        }

        $issues = [];
        $expectedStatuses = $modeDefinition['statuses'] ?? [];
        $statusIsExpected = $expectedStatuses === []
            ? ($status > 0 && $status < 400)
            : in_array($status, $expectedStatuses, true);
        if ($body === false || $status === 0) {
            $issues[] = 'HTTP cevabı alınamadı';
        } elseif ($status >= 500) {
            $issues[] = 'sunucu hatası HTTP ' . $status;
        } elseif ($status >= 400 && !$statusIsExpected) {
            $issues[] = 'istemci hatası HTTP ' . $status;
        }

        if (!$statusIsExpected) {
            $expectedLabel = $expectedStatuses === [] ? '2xx/3xx' : implode(',', $expectedStatuses);
            $issues[] = 'beklenmeyen HTTP durumu: ' . $status . ' (beklenen: ' . $expectedLabel . ')';
        }

        $contentType = strtolower($headerMap['content-type'] ?? '');
        $typeMatches = match ($expectedType) {
            'xml' => str_contains($contentType, 'xml'),
            'json' => str_contains($contentType, 'json'),
            'manifest' => str_contains($contentType, 'application/manifest+json'),
            default => str_contains($contentType, $expectedType),
        };
        if ($status > 0 && $status < 500 && !$typeMatches) {
            $issues[] = 'beklenmeyen Content-Type: ' . ($contentType === '' ? '(yok)' : $contentType);
        }

        if ($expectedType === 'text/html' && $status > 0 && $status < 500) {
            foreach (['x-content-type-options', 'referrer-policy', 'content-security-policy'] as $securityHeader) {
                if (!isset($headerMap[$securityHeader])) {
                    $issues[] = 'eksik güvenlik başlığı: ' . $securityHeader;
                }
            }
        }

        $marker = $modeDefinition['marker'] ?? null;
        if (is_string($marker) && $body !== false && !str_contains($body, $marker)) {
            $issues[] = 'beklenen sayfa işareti bulunamadı: ' . $marker;
        }
        foreach (($modeDefinition['required_headers'] ?? []) as $headerName => $needle) {
            $actual = $headerMap[strtolower($headerName)] ?? '';
            if (!is_string($needle) || !str_contains(strtolower($actual), strtolower($needle))) {
                $issues[] = 'eksik veya hatalı başlık: ' . $headerName;
            }
        }
        if ($maxMs > 0 && $durationMs > $maxMs) {
            $issues[] = 'performans bütçesi aşıldı: ' . $durationMs . ' ms (hedef: ' . $maxMs . ' ms)';
        }

        $resultStatus = $issues === [] ? 'pass' : ($status >= 500 || $status === 0 ? 'fail' : 'warn');
        if ($resultStatus === 'fail') {
            $failures++;
        } elseif ($resultStatus === 'warn') {
            $warnings++;
        }
        $results[] = [
            'path' => $path,
            'mode' => $modeName,
            'status' => $resultStatus,
            'http_status' => $status,
            'content_type' => $contentType,
            'duration_ms' => $durationMs,
            'issues' => $issues,
        ];
    }
}

$summaryStatus = $failures > 0 ? 'fail' : ($warnings > 0 ? 'warn' : 'pass');
$payload = [
    'product' => 'Forwext',
    'base_url' => $base,
    'status' => $summaryStatus,
    'failures' => $failures,
    'warnings' => $warnings,
    'strict' => $strict,
    'performance_budget_ms' => $maxMs,
    'modes' => array_map(static fn (array $mode): string => $mode['name'], $modes),
    'routes' => $results,
];

if ($json) {
    echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} else {
    echo 'Forwext smoke: ' . strtoupper($summaryStatus) . PHP_EOL;
    foreach ($results as $result) {
        $detail = $result['issues'] === [] ? '' : ' — ' . implode('; ', $result['issues']);
        echo sprintf(
            "[%s] %s (%s) HTTP %d %.1f ms%s%s",
            strtoupper($result['status']),
            $result['path'],
            $result['mode'],
            $result['http_status'],
            $result['duration_ms'],
            $detail,
            PHP_EOL,
        );
    }
}

exit($summaryStatus === 'fail' || ($strict && $warnings > 0) ? 1 : 0);
