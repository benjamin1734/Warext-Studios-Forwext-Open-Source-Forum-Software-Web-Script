<?php

declare(strict_types=1);

/**
 * Production preflight for an installed Forwext instance.
 *
 * Usage:
 *   php bin/forwext-health.php
 *   php bin/forwext-health.php --json
 *   php bin/forwext-health.php --strict
 *   php bin/forwext-health.php --json --expect-version=1.0.53
 */

$root = dirname(__DIR__);
require_once $root . '/core/Support/RuntimeRequirements.php';

use Forwext\Core\Support\RuntimeRequirements;
$json = in_array('--json', $argv, true);
$strict = in_array('--strict', $argv, true);
$expectedVersion = null;
foreach (array_slice($argv, 1) as $argument) {
    if (str_starts_with($argument, '--expect-version=')) {
        $expectedVersion = trim(substr($argument, strlen('--expect-version=')));
    }
}
if ($expectedVersion !== null && preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/D', $expectedVersion) !== 1) {
    fwrite(STDERR, 'Beklenen sürüm geçersiz; semver biçiminde olmalıdır.' . PHP_EOL);
    exit(2);
}

$checks = [];
$add = static function (string $key, string $status, string $message, array $meta = []) use (&$checks): void {
    $checks[] = [
        'key' => $key,
        'status' => $status,
        'message' => $message,
        ...$meta,
    ];
};

$requiredExtensions = ['pdo_mysql', 'mbstring', 'intl', 'json', 'openssl', 'fileinfo', 'zip'];
$missingExtensions = array_values(array_filter(
    $requiredExtensions,
    static fn (string $extension): bool => !extension_loaded($extension),
));
$add(
    'php.extensions',
    $missingExtensions === [] ? 'pass' : 'fail',
    $missingExtensions === []
        ? 'Gerekli PHP uzantıları yüklü.'
        : 'Eksik PHP uzantıları: ' . implode(', ', $missingExtensions) . '.',
    ['required' => $requiredExtensions, 'missing' => $missingExtensions],
);

$add(
    'php.version',
    RuntimeRequirements::phpSupported() ? 'pass' : 'fail',
    RuntimeRequirements::phpSupported()
        ? 'PHP ' . PHP_VERSION . ' desteklenen sürüm aralığında.'
        : 'Forwext PHP 8.4.26+ (8.4) veya PHP 8.5.11+ gerektirir; mevcut sürüm: ' . PHP_VERSION . '.',
    ['version' => PHP_VERSION],
);

$writablePaths = ['storage', 'storage/files', 'storage/logs', 'storage/backups', 'config'];
$writableFailures = [];
foreach ($writablePaths as $relative) {
    $path = $root . DIRECTORY_SEPARATOR . $relative;
    if (!is_dir($path) || !is_writable($path)) {
        $writableFailures[] = $relative;
    }
}
$add(
    'filesystem.writable',
    $writableFailures === [] ? 'pass' : 'fail',
    $writableFailures === []
        ? 'Kurulum ve runtime yazma dizinleri hazır.'
        : 'Yazılabilir olmayan veya eksik dizinler: ' . implode(', ', $writableFailures) . '.',
    ['paths' => $writablePaths, 'failures' => $writableFailures],
);

$installedVersionPath = $root . '/storage/install/installed-version.json';
$installedVersion = null;
if (is_link($installedVersionPath)) {
    $add('install.state', 'fail', 'Kurulum sürümü dosyası sembolik bağ olamaz.');
} elseif (!is_file($installedVersionPath)) {
    $add('install.state', 'warn', 'Kurulum henüz tamamlanmamış; installed-version.json bulunamadı.');
} else {
    $contents = @file_get_contents($installedVersionPath);
    $decoded = is_string($contents) ? json_decode($contents, true) : null;
    if (!is_array($decoded) || !isset($decoded['version']) || !is_string($decoded['version'])) {
        $add('install.state', 'fail', 'Kurulum sürümü dosyası geçersiz JSON biçiminde.');
    } else {
        $installedVersion = $decoded['version'];
        $add('install.state', 'pass', 'Kurulu sürüm: ' . $installedVersion . '.', ['version' => $installedVersion]);
    }
}

$releaseVersionPath = $root . '/VERSION';
$releaseVersion = null;
if (is_link($releaseVersionPath)) {
    $add('release.version', 'fail', 'Dağıtım VERSION dosyası sembolik bağ olamaz.');
} elseif (!is_file($releaseVersionPath)) {
    $add('release.version', 'fail', 'Dağıtım VERSION dosyası bulunamadı.');
} else {
    $contents = @file_get_contents($releaseVersionPath);
    $value = is_string($contents) ? trim($contents) : '';
    if (preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/D', $value) !== 1) {
        $add('release.version', 'fail', 'Dağıtım VERSION dosyası geçersiz semver içeriyor.');
    } else {
        $releaseVersion = $value;
        $add('release.version', 'pass', 'Dağıtım sürümü: ' . $releaseVersion . '.', ['version' => $releaseVersion]);
    }
}

if ($releaseVersion !== null && $installedVersion !== null) {
    $sameVersion = hash_equals($releaseVersion, $installedVersion);
    $add(
        'install.version-consistency',
        $sameVersion ? 'pass' : 'fail',
        $sameVersion
            ? 'Kurulu sürüm ile dağıtım sürümü eşleşiyor.'
            : 'Kurulu sürüm ile dağıtım VERSION dosyası eşleşmiyor.',
        ['installed_version' => $installedVersion, 'release_version' => $releaseVersion],
    );
} else {
    $add(
        'install.version-consistency',
        'warn',
        'Kurulu sürüm ile dağıtım sürümü birlikte doğrulanamadı.',
        ['installed_version' => $installedVersion, 'release_version' => $releaseVersion],
    );
}

if ($expectedVersion !== null) {
    $matchesExpected = $releaseVersion !== null && hash_equals($expectedVersion, $releaseVersion);
    $add(
        'release.expected-version',
        $matchesExpected ? 'pass' : 'fail',
        $matchesExpected
            ? 'Dağıtım sürümü beklenen sürümle eşleşiyor.'
            : 'Dağıtım sürümü beklenen sürümle eşleşmiyor.',
        ['expected_version' => $expectedVersion, 'release_version' => $releaseVersion],
    );
}

$protectedPaths = ['config/secret.key', 'config/generated.php', 'storage/secrets'];
$protectedFailures = [];
foreach ($protectedPaths as $relative) {
    $path = $root . DIRECTORY_SEPARATOR . $relative;
    if (file_exists($path) && is_link($path)) {
        $protectedFailures[] = $relative . ' (sembolik bağ)';
    }
}
$add(
    'security.protected-files',
    $protectedFailures === [] ? 'pass' : 'fail',
    $protectedFailures === []
        ? 'Korunması gereken yapılandırma yollarında sembolik bağ yok.'
        : 'Güvenlik riski: ' . implode(', ', $protectedFailures) . '.',
    ['paths' => $protectedPaths, 'failures' => $protectedFailures],
);

$routingFiles = ['.htaccess', 'public/.htaccess'];
$routingFailures = [];
foreach ($routingFiles as $relative) {
    $path = $root . DIRECTORY_SEPARATOR . $relative;
    if (!is_file($path)) {
        $routingFailures[] = $relative;
        continue;
    }
    $contents = @file_get_contents($path);
    if (!is_string($contents) || !str_contains($contents, '# BEGIN Forwext')) {
        $routingFailures[] = $relative;
    }
}
$add(
    'web.routing',
    $routingFailures === [] ? 'pass' : 'warn',
    $routingFailures === []
        ? 'Apache front-controller yönlendirmesi mevcut.'
        : 'Yönlendirme dosyaları eksik veya Forwext bloğu bulunamadı: ' . implode(', ', $routingFailures) . '.',
    ['files' => $routingFiles, 'failures' => $routingFailures],
);

$storageProtectionPaths = ['storage/.htaccess', 'storage/logs/.htaccess', 'storage/sessions/.htaccess'];
$storageProtectionFailures = [];
foreach ($storageProtectionPaths as $relative) {
    $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
    if (!file_exists($path) && !is_link($path)) {
        continue;
    }
    $parent = dirname($path);
    $parentAccessible = is_dir($parent) && is_readable($parent);
    if (DIRECTORY_SEPARATOR !== '\\') {
        $parentAccessible = $parentAccessible && is_executable($parent);
    }
    if (is_link($path) || !is_file($path) || !is_readable($path) || !$parentAccessible) {
        $storageProtectionFailures[] = $relative;
    }
}
$add(
    'web.storage-protection',
    $storageProtectionFailures === [] ? 'pass' : 'warn',
    $storageProtectionFailures === []
        ? 'Mevcut storage koruma dosyaları web kullanıcısı tarafından okunabiliyor.'
        : 'Okunamayan veya güvenli olmayan storage koruma yolları: ' . implode(', ', $storageProtectionFailures) . '. Dosya sahibi ve izinlerini hosting hesabında düzeltin; .htaccess dosyaları genellikle 644, üst dizinler 755 olmalıdır. 777 kullanmayın.',
    ['paths' => $storageProtectionPaths, 'failures' => $storageProtectionFailures],
);

$hasFailure = false;
$hasWarning = false;
foreach ($checks as $check) {
    $hasFailure = $hasFailure || $check['status'] === 'fail';
    $hasWarning = $hasWarning || $check['status'] === 'warn';
}

$result = [
    'product' => 'Forwext',
    'root' => $root,
    'runtime' => PHP_SAPI,
    'php' => PHP_VERSION,
    'installed_version' => $installedVersion,
    'status' => $hasFailure || ($strict && $hasWarning) ? 'fail' : ($hasWarning ? 'warn' : 'pass'),
    'checks' => $checks,
];

if ($json) {
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} else {
    echo 'Forwext health: ' . strtoupper($result['status']) . PHP_EOL;
    foreach ($checks as $check) {
        echo sprintf("[%s] %s: %s\n", strtoupper($check['status']), $check['key'], $check['message']);
    }
}

exit($result['status'] === 'fail' ? 1 : 0);
