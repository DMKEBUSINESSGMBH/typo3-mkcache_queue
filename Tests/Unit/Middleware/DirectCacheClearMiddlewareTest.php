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

namespace DMK\MkcacheQueue\Tests\Middleware;

use DMK\MkcacheQueue\Middleware\DirectCacheClearMiddleware;
use DMK\MkcacheQueue\Utility\ExtensionConfiguration;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Class DirectCacheClearMiddlewareTest.
 *
 * @author  Hannes Bochmann
 * @license http://www.gnu.org/licenses/lgpl.html
 *          GNU Lesser General Public License, version 3 or later
 */
class DirectCacheClearMiddlewareTest extends UnitTestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function dataProviderDirectCacheClearTargets(): array
    {
        return [
            'tce_db' => ['TYPO3\CMS\Backend\Controller\SimpleDataHandlerController::mainAction'],
            'record_process' => ['TYPO3\CMS\Backend\Controller\SimpleDataHandlerController::processAjaxRequest'],
            'web_list_clearpagecache (TYPO3 13)' => ['TYPO3\CMS\Backend\Controller\ClearPageCacheController::mainAction'],
            'clearcache_group_pages (TYPO3 14)' => ['TYPO3\CMS\Backend\Controller\ClearCacheController::flushCacheGroupPagesAction'],
            'clearcache_group_all (TYPO3 14)' => ['TYPO3\CMS\Backend\Controller\ClearCacheController::flushCacheGroupAllAction'],
            'clearcache_page (TYPO3 14)' => ['TYPO3\CMS\Backend\Controller\ClearCacheController::flushCachePageAction'],
            'leading backslash' => ['\TYPO3\CMS\Backend\Controller\SimpleDataHandlerController::mainAction'],
        ];
    }

    #[DataProvider('dataProviderDirectCacheClearTargets')]
    public function testClearCacheQueueIsDisabledDuringRequestHandling(string $target): void
    {
        $extensionConfiguration = $this->getExtensionConfiguration();
        $clearCacheQueueEnabled = null;
        $response = $this->createStub(ResponseInterface::class);
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::once())
            ->method('handle')
            ->willReturnCallback(
                function () use (&$clearCacheQueueEnabled, $extensionConfiguration, $response): ResponseInterface {
                    $clearCacheQueueEnabled = $extensionConfiguration->isClearCacheQueueEnabled();

                    return $response;
                }
            );

        $result = (new DirectCacheClearMiddleware($extensionConfiguration))
            ->process($this->getRequest($target), $handler);

        self::assertSame($response, $result);
        self::assertFalse($clearCacheQueueEnabled);
        self::assertTrue($extensionConfiguration->isClearCacheQueueEnabled());
    }

    /**
     * @return array<string, array{ServerRequestInterface}>
     */
    public static function dataProviderOtherRequests(): array
    {
        return [
            'other route' => [
                (new ServerRequest())->withAttribute(
                    'route',
                    new Route('/record/edit', ['target' => 'TYPO3\CMS\Backend\Controller\EditDocumentController::mainAction'])
                ),
            ],
            'other action of the same controller' => [
                (new ServerRequest())->withAttribute(
                    'route',
                    new Route('/test', ['target' => 'TYPO3\CMS\Backend\Controller\SimpleDataHandlerController::otherAction'])
                ),
            ],
            'route without string target' => [
                (new ServerRequest())->withAttribute('route', new Route('/test', ['target' => static fn (): null => null])),
            ],
            'no route' => [new ServerRequest()],
        ];
    }

    #[DataProvider('dataProviderOtherRequests')]
    public function testClearCacheQueueIsNotDisabledForOtherRequests(ServerRequestInterface $request): void
    {
        $extensionConfiguration = $this->getExtensionConfiguration();
        $clearCacheQueueEnabled = null;
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::once())
            ->method('handle')
            ->willReturnCallback(
                function () use (&$clearCacheQueueEnabled, $extensionConfiguration): ResponseInterface {
                    $clearCacheQueueEnabled = $extensionConfiguration->isClearCacheQueueEnabled();

                    return $this->createStub(ResponseInterface::class);
                }
            );

        (new DirectCacheClearMiddleware($extensionConfiguration))->process($request, $handler);

        self::assertTrue($clearCacheQueueEnabled);
    }

    public function testClearCacheQueueIsEnabledAgainIfRequestHandlingFails(): void
    {
        $extensionConfiguration = $this->getExtensionConfiguration();
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::once())
            ->method('handle')
            ->willThrowException(new \RuntimeException('test', 1765200001));

        try {
            (new DirectCacheClearMiddleware($extensionConfiguration))->process(
                $this->getRequest('TYPO3\CMS\Backend\Controller\SimpleDataHandlerController::mainAction'),
                $handler
            );
            self::fail('Exception expected');
        } catch (\RuntimeException $runtimeException) {
            self::assertSame(1765200001, $runtimeException->getCode());
        }

        self::assertTrue($extensionConfiguration->isClearCacheQueueEnabled());
    }

    private function getRequest(string $target): ServerRequestInterface
    {
        return (new ServerRequest())->withAttribute('route', new Route('/test', ['target' => $target]));
    }

    private function getExtensionConfiguration(): ExtensionConfiguration
    {
        $extensionConfiguration = $this->getMockBuilder(ExtensionConfiguration::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isDirectCacheClearDisabledCompletely'])
            ->getMock();
        $extensionConfiguration->method('isDirectCacheClearDisabledCompletely')->willReturn(false);

        return $extensionConfiguration;
    }
}
