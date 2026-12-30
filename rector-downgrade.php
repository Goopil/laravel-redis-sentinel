<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Set\ValueObject\DowngradeLevelSetList;

// Downgrade guard: proves src/ compiles down to PHP 8.2 (the declared floor).
// CI runs it then fails on any git diff.
return static function (RectorConfig $rectorConfig): void {
    $rectorConfig->paths([
        __DIR__.'/src',
    ]);
    $rectorConfig->autoloadPaths([
        __DIR__.'/vendor/autoload.php',
    ]);
    $rectorConfig->sets([
        DowngradeLevelSetList::DOWN_TO_PHP_82,
    ]);
};
