<?php
declare(strict_types=1);
require dirname(__DIR__) . '/core/Support/RuntimeRequirements.php';
use Forwext\Core\Support\RuntimeRequirements;
$cases = [80425 => false, 80426 => true, 80499 => true, 80500 => false, 80510 => false, 80511 => true, 80600 => true];
foreach ($cases as $versionId => $expected) {
    if (RuntimeRequirements::phpSupported($versionId) !== $expected) throw new RuntimeException('Unexpected PHP runtime result for version id ' . $versionId);
}
echo "PHP runtime compatibility profile verified.\n";
