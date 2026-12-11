<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$sources = [
    'public/assets/site-base.css',
    'public/assets/site-components.css',
    'public/assets/site-pages.css',
    'public/assets/site-modern.css',
    'public/assets/site-dark.css',
    'public/assets/page-loader.css',
];
$bundle = '';
foreach ($sources as $source) {
    $contents = file_get_contents($root . '/' . $source);
    if ($contents === false) {
        fwrite(STDERR, 'Cannot read stylesheet source: ' . $source . PHP_EOL);
        exit(1);
    }
    $bundle .= '/* Source: ' . basename($source) . " */\n";
    $bundle .= rtrim(str_replace(["\r\n", "\r"], "\n", $contents)) . "\n";
}

$target = $root . '/public/assets/site-core.css';
if (in_array('--check', $argv, true)) {
    $current = file_get_contents($target);
    if ($current !== $bundle) {
        fwrite(STDERR, 'site-core.css is stale; regenerate it with php tools/build-site-core-css.php.' . PHP_EOL);
        exit(1);
    }
    fwrite(STDOUT, 'site-core.css is current.' . PHP_EOL);
    exit(0);
}

if (file_put_contents($target, $bundle) === false) {
    fwrite(STDERR, 'Cannot write generated stylesheet bundle.' . PHP_EOL);
    exit(1);
}
fwrite(STDOUT, 'Generated public/assets/site-core.css (' . strlen($bundle) . ' bytes).' . PHP_EOL);
