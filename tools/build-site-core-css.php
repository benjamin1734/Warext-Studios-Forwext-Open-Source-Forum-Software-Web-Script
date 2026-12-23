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

// Only remove identical top-level style rules. Rules inside media queries,
// layers and other at-rules retain their original order.
function removeRepeatedStyleRules(string $css): string
{
    $length = strlen($css);
    $depth = 0;
    $start = 0;
    $quote = null;
    $escaped = false;
    $comment = false;
    $rules = [];
    for ($i = 0; $i < $length; $i++) {
        $char = $css[$i];
        $pair = substr($css, $i, 2);
        if ($comment) {
            if ($pair === '*/') {
                $comment = false;
                $i++;
            }
        } elseif ($quote !== null) {
            if ($escaped) {
                $escaped = false;
            } elseif ($char === '\\') {
                $escaped = true;
            } elseif ($char === $quote) {
                $quote = null;
            }
        } elseif ($pair === '/*') {
            $comment = true;
            $i++;
        } elseif ($char === '"' || $char === "'") {
            $quote = $char;
        } elseif ($char === '{') {
            $depth++;
        } elseif ($char === '}' && --$depth === 0) {
            $raw = substr($css, $start, $i + 1 - $start);
            $rule = ltrim($raw);
            if ($rule !== '' && $rule[0] !== '@' && !str_starts_with($rule, '/*') && substr_count($rule, '{') === 1) {
                $rules[] = [$start, $i + 1 - $start, hash('sha256', $rule)];
            }
            $start = $i + 1;
        }
    }
    if ($depth !== 0 || $quote !== null || $comment) {
        throw new RuntimeException('Unbalanced stylesheet.');
    }
    $seen = [];
    $remove = [];
    foreach (array_reverse($rules) as [$offset, $size, $hash]) {
        if (isset($seen[$hash])) {
            $remove[] = [$offset, $size];
        }
        $seen[$hash] = true;
    }
    foreach ($remove as [$offset, $size]) {
        $css = substr_replace($css, '', $offset, $size);
    }
    return $css;
}

$bundle = removeRepeatedStyleRules($bundle);
require __DIR__ . '/build-site-forum-home-css.php';
$publicBundle = forumHomeStylesheet($bundle);
$publicTarget = $root . '/public/assets/site-forum-home.css';

$target = $root . '/public/assets/site-core.css';
if (in_array('--check', $argv, true)) {
    $current = file_get_contents($target);
    if ($current !== $bundle || !is_file($publicTarget) || file_get_contents($publicTarget) !== $publicBundle) {
        fwrite(STDERR, 'site-core.css is stale; regenerate it with php tools/build-site-core-css.php.' . PHP_EOL);
        exit(1);
    }
    fwrite(STDOUT, 'site-core.css is current.' . PHP_EOL);
    exit(0);
}

if (file_put_contents($publicTarget, $publicBundle) === false || file_put_contents($target, $bundle) === false) {
    fwrite(STDERR, 'Cannot write generated stylesheet bundle.' . PHP_EOL);
    exit(1);
}
fwrite(STDOUT, 'Generated public/assets/site-core.css (' . strlen($bundle) . ' bytes).' . PHP_EOL);
