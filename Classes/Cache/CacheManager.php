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

namespace DMK\MkcacheQueue\Cache;

use DMK\MkcacheQueue\Cache\Frontend\QueueableFrontend;
use DMK\MkcacheQueue\Utility\Registry;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3Fluid\Fluid\Core\Cache\FluidCacheInterface;

/**
 * Class CacheManager.
 *
 * Decorates the core CacheManager service (see Configuration/Services.yaml). An XCLASS can't be used
 * as the core CacheManager is already resolved during the failsafe boot of the CLI, before the
 * ext_localconf.php files are loaded. The resolved class name is cached by GeneralUtility so
 * the XCLASS would be ignored in the CLI.
 *
 * @author  Hannes Bochmann
 * @license http://www.gnu.org/licenses/lgpl.html
 *          GNU Lesser General Public License, version 3 or later
 */
class CacheManager extends \TYPO3\CMS\Core\Cache\CacheManager
{
    /**
     * Takes over the configuration and the already registered caches of the core CacheManager.
     * The registered caches are wrapped if they should be cleared through the queue.
     */
    public static function createFromCacheManager(\TYPO3\CMS\Core\Cache\CacheManager $cacheManager): self
    {
        if ($cacheManager instanceof self) {
            return $cacheManager;
        }

        $queueableCacheManager = new self($cacheManager->disableCaching);
        $queueableCacheManager->cacheConfigurations = $cacheManager->cacheConfigurations;
        foreach ($cacheManager->caches as $cache) {
            $queueableCacheManager->registerCache(
                $cache,
                self::getGroupsOfCache($cacheManager->cacheGroups, $cache->getIdentifier())
            );
        }

        return $queueableCacheManager;
    }

    /**
     * @param array<string, array<string>> $cacheGroups
     *
     * @return array<string>
     */
    protected static function getGroupsOfCache(array $cacheGroups, string $cacheIdentifier): array
    {
        return array_keys(
            array_filter(
                $cacheGroups,
                static fn (array $cacheIdentifiers): bool => in_array($cacheIdentifier, $cacheIdentifiers, true)
            )
        );
    }

    /**
     * @see \TYPO3\CMS\Core\Cache\CacheManager::registerCache()
     *
     * @param array<string> $groups
     */
    public function registerCache(FrontendInterface $cache, array $groups = []): void
    {
        $registry = GeneralUtility::makeInstance(Registry::class);
        // The QueueableFrontend does not implement the FluidCacheInterface and therefore can't wrap
        // those caches.
        if (
            $registry->isCacheRegisteredToClearThroughQueue($cache->getIdentifier())
            && !$cache instanceof FluidCacheInterface
        ) {
            $cache = GeneralUtility::makeInstance(QueueableFrontend::class, $cache);
        }

        parent::registerCache($cache, $groups);
    }
}
