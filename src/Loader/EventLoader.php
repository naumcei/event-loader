<?php

declare(strict_types=1);

namespace EventLoader\Loader;

use EventLoader\Contract\EventSourceInterface;
use EventLoader\Contract\EventStorageInterface;
use EventLoader\Contract\SourceLockInterface;
use EventLoader\Contract\StateManagerInterface;
use EventLoader\Exception\EventSourceException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final readonly class EventLoader
{
    /**
     * @param EventSourceInterface[] $sources At least one event source is required
     * @throws \InvalidArgumentException When no sources are provided
     */
    public function __construct(
        private array                      $sources,
        private EventStorageInterface      $storage,
        private StateManagerInterface      $stateManager,
        private SourceLockInterface        $lock,
        private LoggerInterface|NullLogger $logger = new NullLogger(),
    ) {
        if (empty($this->sources)) {
            throw new \InvalidArgumentException('At least one event source must be provided');
        }
    }

    /**
     * Continuously polls all event sources and stores new events
     *
     * @param int|null $maxIterations Maximum number of iterations to run (null = infinite loop)
     */
    public function run(?int $maxIterations = null): void
    {
        $this->logger->info('Event loader started', [
            'sources' => array_map(fn ($s) => $s->getName(), $this->sources),
            'source_count' => count($this->sources),
        ]);

        $iteration = 0;

        while ($maxIterations === null || $iteration < $maxIterations) {
            foreach ($this->sources as $source) {
                $this->processSource($source);
            }

            $iteration++;
        }

        $this->logger->info('Event loader stopped', ['iterations' => $iteration]);
    }

    /**
     * @param EventSourceInterface $source
     * @return void
     */
    private function processSource(EventSourceInterface $source): void
    {
        $sourceName = $source->getName();

        if (!$this->lock->acquire($sourceName)) {
            $this->logger->debug('Source locked by another instance, skipping', [
                'source' => $sourceName,
            ]);

            return;
        }

        try {
            $this->fetchAndStoreEvents($source);
        } finally {
            $this->lock->release($sourceName);
        }
    }

    /**
     * @param EventSourceInterface $source
     * @return void
     */
    private function fetchAndStoreEvents(EventSourceInterface $source): void
    {
        $sourceName = $source->getName();

        $this->enforceRateLimit($source);

        $lastEventId = $this->stateManager->getLastEventId($sourceName);

        $this->stateManager->setLastRequestTime($sourceName);

        try {
            $events = $source->fetchEvents($lastEventId);
        } catch (EventSourceException $e) {
            $this->logger->warning('Event source unavailable', [
                'source' => $sourceName,
                'error' => $e->getMessage(),
                'last_event_id' => $lastEventId,
            ]);

            return;
        }

        if (empty($events)) {
            $this->logger->debug('No new events from source', [
                'source' => $sourceName,
                'last_event_id' => $lastEventId,
            ]);

            return;
        }

        $this->storage->storeEvents($sourceName, $events);

        $lastEvent = end($events);
        $newLastEventId = $lastEvent->getId();
        $this->stateManager->setLastEventId($sourceName, $newLastEventId);

        $this->logger->info('Events loaded successfully', [
            'source' => $sourceName,
            'count' => count($events),
            'first_id' => $events[0]->getId(),
            'last_id' => $newLastEventId,
        ]);
    }

    /**
     * Set Rate limit
     * @param EventSourceInterface $source
     * @return void
     */
    private function enforceRateLimit(EventSourceInterface $source): void
    {
        $sourceName = $source->getName();
        $minimumIntervalMs = $source->getMinimumIntervalMs();
        $lastRequestTime = $this->stateManager->getLastRequestTime($sourceName);

        if ($lastRequestTime === null) {
            return;
        }

        $currentTime = microtime(true);
        $elapsedMs = ($currentTime - $lastRequestTime) * 1000;
        $remainingMs = $minimumIntervalMs - $elapsedMs;

        if ($remainingMs > 0) {
            $this->logger->debug('Rate limiting: waiting before next request', [
                'source' => $sourceName,
                'wait_ms' => $remainingMs,
                'provider_limit_ms' => $minimumIntervalMs,
            ]);

            usleep((int)($remainingMs * 1000));
        }
    }
}
