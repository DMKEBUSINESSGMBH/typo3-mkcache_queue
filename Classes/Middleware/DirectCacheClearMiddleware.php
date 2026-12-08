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

namespace DMK\MkcacheQueue\Middleware;

use DMK\MkcacheQueue\Utility\ExtensionConfiguration;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Backend\Controller\SimpleDataHandlerController;
use TYPO3\CMS\Backend\Routing\Route;

/**
 * Make sure it's still possible to clear the caches directly through manual cache clears in the BE
 * (clear cache toolbar item, page tree context menu, page module, list module).
 *
 * The clear cache queue is disabled for all requests to routes which target one of the controller
 * actions below. Regardless of the route name, so custom routes with those targets are covered as well.
 *
 * @author  Hannes Bochmann
 * @license http://www.gnu.org/licenses/lgpl.html
 *          GNU Lesser General Public License, version 3 or later
 */
readonly class DirectCacheClearMiddleware implements MiddlewareInterface
{
    /**
     * Strings instead of class constants for the targets of controllers which are not available
     * in all supported TYPO3 versions.
     *
     * @var array<string>
     */
    protected const ROUTE_TARGETS = [
        SimpleDataHandlerController::class.'::mainAction',
        SimpleDataHandlerController::class.'::processAjaxRequest',
        // TYPO3 13. @todo remove when support for TYPO3 13 is dropped
        'TYPO3\CMS\Backend\Controller\ClearPageCacheController::mainAction',
        // TYPO3 14
        'TYPO3\CMS\Backend\Controller\ClearCacheController::flushCacheGroupPagesAction',
        'TYPO3\CMS\Backend\Controller\ClearCacheController::flushCacheGroupAllAction',
        'TYPO3\CMS\Backend\Controller\ClearCacheController::flushCachePageAction',
    ];

    public function __construct(protected ExtensionConfiguration $extensionConfiguration)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!$this->isDirectCacheClearRequest($request)) {
            return $handler->handle($request);
        }

        $this->extensionConfiguration->disableClearCacheQueue();

        try {
            return $handler->handle($request);
        } finally {
            $this->extensionConfiguration->enableClearCacheQueue();
        }
    }

    protected function isDirectCacheClearRequest(ServerRequestInterface $request): bool
    {
        $route = $request->getAttribute('route');
        if (!$route instanceof Route) {
            return false;
        }

        $target = $route->getOption('target');

        return is_string($target) && in_array(ltrim($target, '\\'), self::ROUTE_TARGETS, true);
    }
}
