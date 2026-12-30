<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Php55\Rector\String_\StringClassNameToClassConstantRector;
use Rector\Php80\Rector\Class_\ClassPropertyAssignToConstructorPromotionRector;
use Rector\Set\ValueObject\SetList;
use Rector\ValueObject\PhpVersion;

// Upgrade guard: src/ must stay at PHP 8.2 idioms (composer floor is ^8.2).
return static function (RectorConfig $rectorConfig): void {
    $rectorConfig->paths([
        __DIR__.'/src',
    ]);
    $rectorConfig->autoloadPaths([
        __DIR__.'/vendor/autoload.php',
    ]);
    $rectorConfig->phpVersion(PhpVersion::PHP_82);
    $rectorConfig->sets([
        SetList::PHP_VERSION_BASED_SET,
    ]);
    // Horizon stays optional: the connector class name must remain a plain
    // string (no use-import, no autoload trigger). See HorizonOptionalityTest.
    // Constructor promotion skipped: promoted defaults are NOT applied when
    // the constructor is bypassed (Mockery partials) — declared defaults are.
    $rectorConfig->skip([
        StringClassNameToClassConstantRector::class,
        ClassPropertyAssignToConstructorPromotionRector::class,
    ]);
};
