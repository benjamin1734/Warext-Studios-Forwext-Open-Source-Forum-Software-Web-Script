<?php

declare(strict_types=1);

$autoload = dirname(__DIR__) . '/vendor/autoload.php';

if (!is_file($autoload)) {
    throw new RuntimeException(
        'Development dependencies are not installed. Run Composer in a development/build environment before executing tests.'
    );
}

$loader = require $autoload;
// Production vendor trees may omit Composer's autoload-dev mappings.
$loader->addPsr4('Forwext\\Tools\\', dirname(__DIR__) . '/tools');
