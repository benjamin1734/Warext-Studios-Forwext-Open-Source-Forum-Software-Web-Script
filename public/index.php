<?php

declare(strict_types=1);

use Forwext\App\Web\Community\CommunityApplicationFactory;
use Forwext\App\Web\Moderation\ModerationApplicationFactory;
use Forwext\App\Web\Report\ReportApplicationFactory;
use Forwext\App\Web\ResponseEmitter;
use Forwext\App\Web\Profile\SiteLanguage;
use Forwext\App\Web\Seo\SeoApplicationFactory;
use Forwext\App\Web\WebApplicationFactory;
use Forwext\Core\Http\Error\ErrorPage;
use Forwext\Core\Http\Middleware\RequestIdMiddleware;
use Forwext\Core\Http\HttpMethod;
use Forwext\Core\Http\Request;
use Forwext\Core\Http\Response;
use Forwext\Core\Config\ConfigLoader;
use Forwext\Core\Install\ApacheHtaccessManager;
use Forwext\Core\Logging\RuntimeFailureReporter;
use Forwext\Core\Migration\FileInstalledVersionStore;
use Forwext\Core\Support\RuntimeRequirements;

$root = dirname(__DIR__);
$autoload = $root . '/vendor/autoload.php';
$updateMaintenance = $root . '/storage/update/maintenance.json';

require_once $root . '/core/Support/RuntimeRequirements.php';

if (is_file($updateMaintenance) && !is_link($updateMaintenance)) {
    $english = (($_GET['lang'] ?? null) === 'en') || (($_COOKIE['forwext_language'] ?? '') === 'en');
    http_response_code(503);
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store, max-age=0');
    header('Retry-After: 60');
    header('X-Robots-Tag: noindex, nofollow');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; frame-ancestors 'none'");
    echo '<!doctype html><html lang="' . ($english ? 'en' : 'tr') . '"><meta charset="utf-8"><title>' . ($english ? 'Forwext is updating' : 'Forwext güncelleniyor') . '</title>';
    echo '<body style="font:16px/1.55 system-ui,sans-serif;max-width:720px;margin:48px auto;padding:0 20px">';
    echo '<h1>' . ($english ? 'Forwext is updating' : 'Forwext güncelleniyor') . '</h1><p>' . ($english ? 'The file and database update is being verified. Please try again shortly.' : 'Dosya ve veritabanı güncellemesi doğrulanıyor. Kısa süre sonra tekrar deneyin.') . '</p>';
    echo '</body></html>';
    exit;
}

if (!RuntimeRequirements::phpSupported()) {
    $english = (($_GET['lang'] ?? null) === 'en') || (($_COOKIE['forwext_language'] ?? '') === 'en');
    http_response_code(500);
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; frame-ancestors 'none'");
    echo '<!doctype html><html lang="' . ($english ? 'en' : 'tr') . '"><meta charset="utf-8"><title>' . ($english ? 'Forwext server requirements' : 'Forwext sunucu gereksinimi') . '</title>';
    echo '<body style="font:16px/1.55 system-ui,sans-serif;max-width:760px;margin:48px auto;padding:0 20px">';
    echo '<h1>' . ($english ? 'A supported PHP version is required' : 'Desteklenen PHP sürümü gerekli') . '</h1>';
    echo '<p>' . ($english ? 'This version of Forwext requires PHP 8.4.26+ (8.4) or PHP 8.5.11+. PHP version running on the server:' : 'Bu Forwext sürümü PHP 8.4.26+ (8.4) veya PHP 8.5.11+ gerektirir. Sunucuda çalışan PHP sürümü:') . ' <strong>'
        . htmlspecialchars(PHP_VERSION, ENT_QUOTES, 'UTF-8') . '</strong>.</p>';
    echo '<p>' . ($english ? 'If you use cPanel, set this domain to a supported PHP 8.4.26+ or PHP 8.5.11+ version in MultiPHP Manager.' : 'cPanel kullanıyorsanız MultiPHP Manager üzerinden bu alan adını desteklenen PHP 8.4.26+ veya PHP 8.5.11+ sürümüne alın.') . '</p>';
    echo '</body></html>';
    exit;
}

$missingExtensions = RuntimeRequirements::missingRequiredExtensions();
if ($missingExtensions !== []) {
    $english = (($_GET['lang'] ?? null) === 'en') || (($_COOKIE['forwext_language'] ?? '') === 'en');
    http_response_code(503);
    header('Content-Type: text/html; charset=UTF-8');
    header('Cache-Control: no-store, max-age=0');
    header('Retry-After: 60');
    header('X-Robots-Tag: noindex, nofollow');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; frame-ancestors 'none'");
    echo '<!doctype html><html lang="' . ($english ? 'en' : 'tr') . '"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="theme-color" content="#10251a"><title>' . ($english ? 'Forwext · Server requirements' : 'Forwext · Sunucu gereksinimi') . '</title>'
        . '<style>*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;'
        . 'background:#f3f7f4;color:#21342a;font:15px/1.55 system-ui,-apple-system,Segoe UI,sans-serif}'
        . '.card{width:min(620px,100%);padding:28px;border:1px solid #dce8df;border-radius:16px;background:#fff;'
        . 'box-shadow:0 22px 65px rgba(20,55,34,.12)}.brand{display:flex;align-items:center;gap:10px;margin-bottom:24px;font-weight:850}'
        . '.mark{width:32px;height:32px;display:grid;place-items:center;border-radius:9px;background:#168b55;color:#fff;font-weight:950}'
        . '.eyebrow{color:#168b55;font-size:11px;font-weight:850;letter-spacing:.08em}h1{margin:4px 0 8px;font-size:25px;line-height:1.2}'
        . 'p{margin:0;color:#66786d}.extensions{display:flex;flex-wrap:wrap;gap:8px;margin:16px 0;padding:0;list-style:none}'
        . '.extensions code{padding:6px 9px;border:1px solid #dce8df;border-radius:7px;background:#f4f8f5;color:#205c3a;font-weight:750}'
        . '.hint{margin-top:14px;padding:12px 14px;border-left:3px solid #168b55;background:#f4f8f5;color:#53665a}'
        . '.actions{margin-top:18px}.actions a{min-height:40px;display:inline-flex;align-items:center;padding:8px 13px;'
        . 'border:1px solid #dce8df;border-radius:9px;color:#284334;text-decoration:none;font-weight:750}'
        . '</style></head><body><main class="card" role="alert"><div class="brand"><span class="mark" aria-hidden="true">F</span>'
        . '<span>Forwext</span></div><span class="eyebrow">' . ($english ? 'SERVER REQUIREMENTS' : 'SUNUCU GEREKSİNİMİ') . '</span>'
        . '<h1>' . ($english ? 'Required PHP extensions are not enabled' : 'PHP eklentileri etkin değil') . '</h1><p>' . ($english ? 'Forwext could not find the required extensions in the PHP runtime on this server.' : 'Forwext bu sunucudaki PHP işlemcisinde gerekli eklentileri bulamadı.')
        . ($english ? ' Enable them, restart PHP, and then refresh the page.' : ' Eklentileri etkinleştirip PHP işlemini yeniden başlattıktan sonra sayfayı yenile.') . '</p><ul class="extensions">';
    foreach ($missingExtensions as $extension) {
        echo '<li><code>' . htmlspecialchars($extension, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</code></li>';
    }
    echo '</ul><p class="hint">' . ($english ? 'Enable the listed extensions in PHP Selector or MultiPHP INI Editor in cPanel.' : 'cPanel’de PHP Selector veya MultiPHP INI Editor içinden listelenen eklentileri etkinleştir.')
        . ($english ? ' PDO MySQL is required for MySQL/MariaDB connections.' : ' PDO MySQL, MySQL/MariaDB bağlantısı için gereklidir.') . '</p><div class="actions"><a href="">' . ($english ? 'Try again' : 'Tekrar dene') . '</a>'
        . '</div></main></body></html>';
    exit;
}

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; worker-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; media-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");

if (!is_file($autoload)) {
    http_response_code(500);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<h1>Forwext package incomplete</h1><p>vendor/autoload.php is missing. Use the generated installation ZIP.</p>';
    exit;
}

require $autoload;

$requestMethod = HttpMethod::Get;
try {
    // Release ZIPs deliberately preserve hosting-managed .htaccess files.
    // Sync both supported document-root layouts once per installed version without replacing cPanel PHP handlers.
    $htaccessSyncFlag = $root . '/storage/install/htaccess-synced.version';
    $releaseVersion = is_file($root . '/VERSION') ? trim((string) @file_get_contents($root . '/VERSION')) : '';
    $syncedVersion = is_file($htaccessSyncFlag) ? trim((string) @file_get_contents($htaccessSyncFlag)) : '';
    if ($releaseVersion === '' || $syncedVersion !== $releaseVersion) {
        try {
            (new ApacheHtaccessManager($root . '/.htaccess'))->ensureRootRouting();
            (new ApacheHtaccessManager($root . '/public/.htaccess'))->ensurePublicRouting();
            if ($releaseVersion !== '' && is_dir(dirname($htaccessSyncFlag))) {
                @file_put_contents($htaccessSyncFlag, $releaseVersion . PHP_EOL, LOCK_EX);
            }
        } catch (Throwable $htaccessFailure) {
            error_log('Forwext .htaccess sync skipped: ' . $htaccessFailure->getMessage());
        }
    }

    $versions = new FileInstalledVersionStore($root . '/storage/install/installed-version.json');
    $version = $versions->current();
    if ($version === null) {
        header('Location: install.php', true, 302);
        exit;
    }

    $request = Request::fromGlobals();
    $requestMethod = $request->method();

    $runtimeConfig = (new ConfigLoader())->load($root . '/config/defaults.php', $root . '/config/generated.php');
    $maintenanceEnabled = $runtimeConfig->get('app.maintenance', false) === true;
    $maintenanceOverride = getenv('FORWEXT_CONFIG__APP__MAINTENANCE');
    if ($maintenanceOverride !== false) {
        $maintenanceEnabled = filter_var($maintenanceOverride, FILTER_VALIDATE_BOOLEAN);
    }
    $requestPath = parse_url($request->uri(), PHP_URL_PATH);
    $requestPath = is_string($requestPath) ? $requestPath : '/';
    $canonicalPath = parse_url($runtimeConfig->requireString('routing.canonical_url'), PHP_URL_PATH);
    $routePath = is_string($canonicalPath) && $canonicalPath !== '' && str_starts_with($requestPath, $canonicalPath)
        ? substr($requestPath, strlen(rtrim($canonicalPath, '/')))
        : $requestPath;
    $isAdminRequest = $routePath === '/admin' || str_starts_with($routePath, '/admin/');
    $isAdminSignIn = in_array($routePath, ['/login', '/logout'], true) || str_starts_with($routePath, '/auth/');
    if ($maintenanceEnabled && !$isAdminRequest && !$isAdminSignIn) {
        $english = SiteLanguage::current($request) === 'en';
        http_response_code(503);
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store, max-age=0');
        header('Retry-After: 300');
        header('X-Robots-Tag: noindex, nofollow');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; base-uri 'none'; frame-ancestors 'none'");
        $title = $english ? 'We’ll be back shortly' : 'Kısa süre içinde yeniden buradayız';
        $description = $english
            ? 'Forwext is temporarily unavailable while we make improvements. Please check back soon.'
            : 'Forwext üzerinde iyileştirmeler yapıyoruz. Lütfen kısa süre sonra yeniden deneyin.';
        $label = $english ? 'SCHEDULED MAINTENANCE' : 'PLANLI BAKIM';
        echo '<!doctype html><html lang="' . ($english ? 'en' : 'tr') . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#10251b"><title>Forwext · ' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</title>';
        echo '<style>*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:#f2f7f3;color:#20352a;font:16px/1.6 system-ui,-apple-system,Segoe UI,sans-serif}.card{width:min(680px,100%);overflow:hidden;border:1px solid #d9e7dd;border-radius:22px;background:#fff;box-shadow:0 28px 90px #173b2820}.hero{position:relative;isolation:isolate;overflow:hidden;padding:42px clamp(24px,7vw,56px);color:#fff;background:linear-gradient(120deg,#0d241a,#1e5137)}.hero:after{position:absolute;z-index:-1;content:"";width:360px;height:360px;right:-100px;top:-230px;border:50px solid #ffffff0c;border-radius:50%}.brand{display:flex;align-items:center;gap:10px;margin-bottom:28px;font-weight:850}.mark{display:grid;place-items:center;width:38px;height:38px;border-radius:11px;background:#0e3022;color:#65dda0;font-size:22px}.eyebrow{color:#91e1b1;font-size:11px;font-weight:850;letter-spacing:.14em}h1{max-width:520px;margin:9px 0 10px;font-size:clamp(28px,5vw,42px);line-height:1.12;letter-spacing:-.04em}.hero p{max-width:520px;margin:0;color:#cfdfd4}.body{padding:24px clamp(24px,7vw,56px) 32px}.status{display:flex;align-items:center;gap:10px;color:#52685a;font-size:14px}.dot{width:9px;height:9px;border-radius:50%;background:#20a76b;box-shadow:0 0 0 5px #e6f5ec}.note{margin-top:20px;padding:13px 15px;border:1px solid #e0eae3;border-radius:11px;background:#f6faf7;color:#63766a;font-size:13px}</style></head><body><main class="card"><header class="hero"><div class="brand"><span class="mark" aria-hidden="true">F</span><span>Forwext</span></div><span class="eyebrow">' . $label . '</span><h1>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h1><p>' . htmlspecialchars($description, ENT_QUOTES, 'UTF-8') . '</p></header><div class="body"><div class="status"><span class="dot" aria-hidden="true"></span>' . ($english ? 'Maintenance mode is active' : 'Bakım modu etkin') . '</div><div class="note">' . ($english ? 'Your account and community data remain safe during this maintenance window.' : 'Bakım süresince hesabın ve topluluk verilerin güvende kalır.') . '</div></div></main></body></html>';
        exit;
    }

    $webFactory = new WebApplicationFactory($root);
    $handledByWeb = false;
    $seoFactory = new SeoApplicationFactory($root);
    $response = $seoFactory->handle($request);

    if ($response === null) {
        $moderationFactory = new ModerationApplicationFactory($root);
        $response = $moderationFactory->handle($request);

        if ($response === null) {
            $reportFactory = new ReportApplicationFactory($root);
            $response = $reportFactory->handle($request);
        }

        if ($response === null) {
            $communityFactory = new CommunityApplicationFactory($root);
            $response = $communityFactory->handle($request);
        }

        if ($response === null) {
            $application = $webFactory->create($version->value());
            $response = $application->handle($request);
            $handledByWeb = true;
        }

        $contentSecurityPolicy = $webFactory->contentSecurityPolicy();
        $requestPath = parse_url($request->uri(), PHP_URL_PATH);
        $isBugReportPanel = is_string($requestPath)
            && ($requestPath === '/bugs/report' || str_ends_with($requestPath, '/bugs/report'))
            && ($request->query()['panel'] ?? null) === '1';
        if ($isBugReportPanel) {
            $contentSecurityPolicy = str_replace(
                "frame-ancestors 'none'",
                "frame-ancestors 'self'",
                $contentSecurityPolicy,
            );
        }
        $response = $seoFactory->decorate($request, $response);
        $response = $webFactory->decorateAuthenticationRequired($request, $response);
        if (!$handledByWeb) {
            $response = $webFactory->decorateLegacyEasterEgg($request, $response);
        }
        $response = $response->withHeader('Content-Security-Policy', $contentSecurityPolicy);
    }

    $response = $webFactory->decorateStaffShortcuts($request, $response, $handledByWeb);

    $response = SiteLanguage::apply($response, $request, SiteLanguage::current($request), '/');

    $response = $response
        ->withHeader('X-Content-Type-Options', 'nosniff')
        ->withHeader('Referrer-Policy', 'no-referrer');
} catch (Throwable $exception) {
    $requestUri = isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI'])
        ? $_SERVER['REQUEST_URI']
        : null;
    $runtimeLogPath = $root . '/storage/logs/forwext.jsonl';
    try {
        $configuredLogPath = (new ConfigLoader())
            ->load($root . '/config/defaults.php', $root . '/config/generated.php')
            ->get('logging.path', 'storage/logs/forwext.jsonl');
        if (is_string($configuredLogPath) && $configuredLogPath !== '' && !str_contains($configuredLogPath, "\0")) {
            $runtimeLogPath = str_starts_with($configuredLogPath, '/')
                || preg_match('/^[A-Za-z]:[\\\\\/]/D', $configuredLogPath) === 1
                ? $configuredLogPath
                : $root . '/' . ltrim(str_replace('\\', '/', $configuredLogPath), '/');
        }
    } catch (Throwable) {
        // Preserve the default structured-log destination if configuration loading also failed.
    }
    $reference = (new RuntimeFailureReporter($runtimeLogPath))->report($exception, $requestUri);

    $response = Response::html(ErrorPage::render($reference), 500)
        ->withHeader('X-Content-Type-Options', 'nosniff')
        ->withHeader('X-Robots-Tag', 'noindex, nofollow')
        ->withHeader('Cache-Control', 'no-store');
}

(new ResponseEmitter())->emit($response, $requestMethod);
