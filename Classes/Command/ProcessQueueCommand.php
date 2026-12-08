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

namespace DMK\MkcacheQueue\Command;

use DMK\MkcacheQueue\Cache\Frontend\QueueableFrontend;
use DMK\MkcacheQueue\Utility\Queue;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;

/**
 * Class ProcessQueueCommand.
 *
 * @author  Hannes Bochmann
 * @license http://www.gnu.org/licenses/lgpl.html
 *          GNU Lesser General Public License, version 3 or later
 */
#[AsCommand(name: 'cache:process-queue', description: 'Process the clear cache queue')]
class ProcessQueueCommand extends Command
{
    /**
     * @var array<string, array<string>>
     */
    protected array $flushByTagsCommands = [];

    /**
     * @var array<string, string>
     */
    protected array $flushCommands = [];

    /**
     * @var array<string, array<string>>
     */
    protected array $removeCommands = [];

    public function __construct(
        protected readonly Queue $queueUtility,
        protected readonly CacheManager $cacheManager,
    ) {
        parent::__construct();
    }

    /**
     * The queue entries are deleted before the caches are cleared. So identical entries,
     * which are added while the caches are cleared, will be processed in the next run.
     *
     * @SuppressWarnings("PHPMD.UnusedFormalParameter")
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->flushCommands = [];
        $this->flushByTagsCommands = [];
        $this->removeCommands = [];

        $hashes = [];
        foreach ($this->queueUtility->findAllQueueEntries()->fetchAllAssociative() as $queueEntry) {
            $this->collectClearCacheCommand($queueEntry);
            $hashes[] = $queueEntry['hash'];
        }

        $this->queueUtility->deleteQueueEntriesByHashes($hashes);

        $this->processFlushCommands();
        $this->processFlushByTagsCommands();
        $this->processRemoveCommands();

        return Command::SUCCESS;
    }

    /**
     * @param array<string, string> $queueEntry
     */
    protected function collectClearCacheCommand(array $queueEntry): void
    {
        switch ($queueEntry['clear_cache_method']) {
            case 'flush':
                $this->flushCommands[$queueEntry['cache_identifier']] = $queueEntry['cache_identifier'];
                break;
            case 'remove':
                $this->removeCommands[$queueEntry['cache_identifier']][] = $queueEntry['entry_identifier'];
                break;
            case 'flushByTags':
                $decodedTags = $this->queueUtility->decodeTags($queueEntry['tags']);
                if (is_array($decodedTags)) {
                    $this->flushByTagsCommands[$queueEntry['cache_identifier']] = array_merge(
                        $this->flushByTagsCommands[$queueEntry['cache_identifier']] ?? [],
                        $decodedTags
                    );
                }

                break;
            case 'flushByTag':
                $decodedTags = $this->queueUtility->decodeTags($queueEntry['tags']);
                if (is_string($decodedTags)) {
                    $this->flushByTagsCommands[$queueEntry['cache_identifier']][] = $decodedTags;
                }

                break;
        }
    }

    protected function processFlushCommands(): void
    {
        foreach ($this->flushCommands as $cacheIdentifier) {
            $this->getActualCache($cacheIdentifier)->flush();
        }
    }

    protected function processFlushByTagsCommands(): void
    {
        foreach ($this->flushByTagsCommands as $cacheIdentifier => $tags) {
            if (!$this->isCacheAlreadyCleared($cacheIdentifier)) {
                $this->getActualCache($cacheIdentifier)->flushByTags(array_unique($tags));
            }
        }
    }

    protected function processRemoveCommands(): void
    {
        foreach ($this->removeCommands as $cacheIdentifier => $entryIdentifiers) {
            if (!$this->isCacheAlreadyCleared($cacheIdentifier)) {
                $cache = $this->getActualCache($cacheIdentifier);
                foreach ($entryIdentifiers as $entryIdentifier) {
                    $cache->remove($entryIdentifier);
                }
            }
        }
    }

    /**
     * The queue is processed by clearing the actual caches. Regardless of the extension configuration
     * and without disabling the clear cache queue for the rest of the process (e.g. other scheduler tasks).
     */
    protected function getActualCache(string $cacheIdentifier): FrontendInterface
    {
        $cache = $this->cacheManager->getCache($cacheIdentifier);

        return $cache instanceof QueueableFrontend ? $cache->getActualCache() : $cache;
    }

    protected function isCacheAlreadyCleared(string $cacheIdentifier): bool
    {
        return isset($this->flushCommands[$cacheIdentifier]);
    }
}
