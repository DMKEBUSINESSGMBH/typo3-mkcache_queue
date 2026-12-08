<?php

declare(strict_types=1);

/*
 * Copyright notice
 *
 * (c) DMK E-BUSINESS GmbH <dev@dmk-ebusiness.de>
 * All rights reserved
 *
 * This file is part of the "mkcache_queue" Extension for TYPO3 CMS.
 *
 * This script is part of the TYPO3 project. The TYPO3 project is
 * free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * GNU Lesser General Public License can be found at
 * www.gnu.org/licenses/lgpl.html
 *
 * This script is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * This copyright notice MUST APPEAR in all copies of the script!
 */

use Rector\CodeQuality\Rector\Class_\InlineConstructorDefaultToPropertyRector;
use Rector\CodingStyle\Rector\String_\UseClassKeywordForClassNameResolutionRector;
use Rector\Config\RectorConfig;
use Rector\Php55\Rector\String_\StringClassNameToClassConstantRector;
use Rector\PostRector\Rector\NameImportingPostRector;
use Rector\Set\ValueObject\LevelSetList;
use Rector\Set\ValueObject\SetList;
use Rector\TypeDeclaration\Rector\ClassMethod\AddParamTypeDeclarationRector;
use Rector\ValueObject\PhpVersion;
use Ssch\TYPO3Rector\CodeQuality\General\ConvertImplicitVariablesToExplicitGlobalsRector;
use Ssch\TYPO3Rector\CodeQuality\General\ExtEmConfRector;
use Ssch\TYPO3Rector\Configuration\Typo3Option;
use Ssch\TYPO3Rector\Set\Typo3LevelSetList;

return static function (RectorConfig $rectorConfig): void {
    $rectorConfig->paths([__DIR__]);

    $rectorConfig->phpVersion(PhpVersion::PHP_82);

    $rectorConfig->sets([
        LevelSetList::UP_TO_PHP_82,
        SetList::CODE_QUALITY,
        SetList::CODING_STYLE,
        SetList::DEAD_CODE,
        SetList::PRIVATIZATION,
        SetList::TYPE_DECLARATION,
        Typo3LevelSetList::UP_TO_TYPO3_14,
    ]);

    $rectorConfig->rule(InlineConstructorDefaultToPropertyRector::class);
    $rectorConfig->ruleWithConfiguration(
        ExtEmConfRector::class,
        [
            ExtEmConfRector::PHP_VERSION_CONSTRAINT => '8.2.0-8.5.99',
            ExtEmConfRector::TYPO3_VERSION_CONSTRAINT => '13.4.0-14.3.99',
            ExtEmConfRector::ADDITIONAL_VALUES_TO_BE_REMOVED => [],
        ]
    );
    $rectorConfig->rule(ConvertImplicitVariablesToExplicitGlobalsRector::class);

    $rectorConfig->phpstanConfig(Typo3Option::PHPSTAN_FOR_RECTOR_PATH);

    $rectorConfig->skip([
        __DIR__.'/.Build',
        __DIR__.'/var',

        // The FrontendInterface of TYPO3 13 has no parameter types. Adding the
        // parameter types of TYPO3 14 would break the compatibility with TYPO3 13.
        AddParamTypeDeclarationRector::class => [
            __DIR__.'/Classes/Cache/Frontend/QueueableFrontend.php',
        ],

        // Controller targets which are not available in all supported TYPO3 versions.
        StringClassNameToClassConstantRector::class => [
            __DIR__.'/Classes/Middleware/DirectCacheClearMiddleware.php',
            __DIR__.'/Tests/Unit/Middleware/DirectCacheClearMiddlewareTest.php',
        ],
        UseClassKeywordForClassNameResolutionRector::class => [
            __DIR__.'/Classes/Middleware/DirectCacheClearMiddleware.php',
            __DIR__.'/Tests/Unit/Middleware/DirectCacheClearMiddlewareTest.php',
        ],

        // no namespace imports for these files:
        NameImportingPostRector::class => [
            'ext_localconf.php',
            'ext_tables.php',
            __DIR__.'/Configuration/*.php',
            __DIR__.'/Configuration/**/*.php',
        ],
    ]);
};
