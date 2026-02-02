<?php

declare(strict_types=1);

namespace EventLoader\Tests;

use EventLoader\Contract\EventSourceInterface;
use EventLoader\Contract\EventStorageInterface;
use EventLoader\Contract\SourceLockInterface;
use EventLoader\Contract\StateManagerInterface;
use EventLoader\DTO\Event;
use EventLoader\Exception\EventSourceException;
use EventLoader\Loader\EventLoader;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class EventLoaderTest extends TestCase
{
    private const SOURCE_PRIMARY = 'api-provider-primary';
    private const SOURCE_SECONDARY = 'api-provider-secondary';
    private const SOURCE_TERTIARY = 'api-provider-tertiary';

    private const MAX_EVENTS_PER_REQUEST = 1000;
    private const RATE_LIMIT_MS = 200;
    private const NO_PREVIOUS_SYNC = 0;

    private EventSourceInterface $source;
    private EventStorageInterface $storage;
    private StateManagerInterface $stateManager;
    private SourceLockInterface $lock;
    private LoggerInterface $logger;

    protected function setUp(): void
    {
        $this->source = $this->createMock(EventSourceInterface::class);
        $this->storage = $this->createMock(EventStorageInterface::class);
        $this->stateManager = $this->createMock(StateManagerInterface::class);
        $this->lock = $this->createMock(SourceLockInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);
    }

    public function testHandlesMaximumBatchSizeOf1000Events(): void
    {
        $events = $this->createEventBatch(self::MAX_EVENTS_PER_REQUEST);

        $this->source->method('getName')->willReturn(self::SOURCE_PRIMARY);
        $this->source->method('getMinimumIntervalMs')->willReturn(self::RATE_LIMIT_MS);
        $this->source->expects($this->once())
            ->method('fetchEvents')
            ->with(self::NO_PREVIOUS_SYNC)
            ->willReturn($events);

        $this->lock->method('acquire')->willReturn(true);
        $this->lock->expects($this->once())->method('release');

        $this->stateManager->method('getLastEventId')->willReturn(self::NO_PREVIOUS_SYNC);
        $this->stateManager->method('getLastRequestTime')->willReturn(null);

        $this->storage->expects($this->once())
            ->method('storeEvents')
            ->with(self::SOURCE_PRIMARY, $events);

        $this->stateManager->expects($this->once())
            ->method('setLastEventId')
            ->with(self::SOURCE_PRIMARY, self::MAX_EVENTS_PER_REQUEST);

        $loader = new EventLoader(
            sources: [$this->source],
            storage: $this->storage,
            stateManager: $this->stateManager,
            lock: $this->lock,
            logger: $this->logger,
        );

        $loader->run(maxIterations: 1);
    }

    public function testProcessesSourcesInRoundRobinFashion(): void
    {
        $source1 = $this->createMock(EventSourceInterface::class);
        $source2 = $this->createMock(EventSourceInterface::class);
        $source3 = $this->createMock(EventSourceInterface::class);

        $source1->method('getName')->willReturn(self::SOURCE_PRIMARY);
        $source2->method('getName')->willReturn(self::SOURCE_SECONDARY);
        $source3->method('getName')->willReturn(self::SOURCE_TERTIARY);

        $source1->method('getMinimumIntervalMs')->willReturn(self::RATE_LIMIT_MS);
        $source2->method('getMinimumIntervalMs')->willReturn(self::RATE_LIMIT_MS);
        $source3->method('getMinimumIntervalMs')->willReturn(self::RATE_LIMIT_MS);

        $callOrder = [];

        $source1->expects($this->exactly(3))
            ->method('fetchEvents')
            ->willReturnCallback(function () use (&$callOrder) {
                $callOrder[] = self::SOURCE_PRIMARY;

                return [];
            });

        $source2->expects($this->exactly(3))
            ->method('fetchEvents')
            ->willReturnCallback(function () use (&$callOrder) {
                $callOrder[] = self::SOURCE_SECONDARY;

                return [];
            });

        $source3->expects($this->exactly(3))
            ->method('fetchEvents')
            ->willReturnCallback(function () use (&$callOrder) {
                $callOrder[] = self::SOURCE_TERTIARY;

                return [];
            });

        $this->lock->method('acquire')->willReturn(true);
        $this->stateManager->method('getLastEventId')->willReturn(self::NO_PREVIOUS_SYNC);
        $this->stateManager->method('getLastRequestTime')->willReturn(null);

        $loader = new EventLoader(
            sources: [$source1, $source2, $source3],
            storage: $this->storage,
            stateManager: $this->stateManager,
            lock: $this->lock,
            logger: $this->logger,
        );

        $loader->run(maxIterations: 3);

        $expectedOrder = [
            self::SOURCE_PRIMARY, self::SOURCE_SECONDARY, self::SOURCE_TERTIARY,
            self::SOURCE_PRIMARY, self::SOURCE_SECONDARY, self::SOURCE_TERTIARY,
            self::SOURCE_PRIMARY, self::SOURCE_SECONDARY, self::SOURCE_TERTIARY,
        ];

        $this->assertEquals($expectedOrder, $callOrder);
    }

    public function testEnforcesMinimumIntervalBetweenRequestsToSameSource(): void
    {
        $this->source->method('getName')->willReturn(self::SOURCE_PRIMARY);
        $this->source->method('fetchEvents')->willReturn([]);
        $this->source->method('getMinimumIntervalMs')->willReturn(self::RATE_LIMIT_MS);

        $this->lock->method('acquire')->willReturn(true);

        $lastRequestAt = microtime(true) - 0.050;

        $this->stateManager->method('getLastEventId')->willReturn(self::NO_PREVIOUS_SYNC);
        $this->stateManager->method('getLastRequestTime')->willReturn($lastRequestAt);

        $startTime = microtime(true);

        $loader = new EventLoader(
            sources: [$this->source],
            storage: $this->storage,
            stateManager: $this->stateManager,
            lock: $this->lock,
            logger: $this->logger,
        );

        $loader->run(maxIterations: 1);

        $elapsedMs = (microtime(true) - $startTime) * 1000;

        $this->assertGreaterThan(100, $elapsedMs, 'Rate limit not triggered');
        $this->assertLessThan(300, $elapsedMs, 'Waited too long');
    }

    public function testPerformsIncrementalSyncUsingLastEventId(): void
    {
        $this->source->method('getName')->willReturn(self::SOURCE_PRIMARY);
        $this->source->method('getMinimumIntervalMs')->willReturn(self::RATE_LIMIT_MS);

        $this->lock->method('acquire')->willReturn(true);
        $this->stateManager->method('getLastRequestTime')->willReturn(null);

        $this->stateManager->method('getLastEventId')
            ->with(self::SOURCE_PRIMARY)
            ->willReturn(self::NO_PREVIOUS_SYNC);

        $events = $this->createEventBatch(500);

        $this->source->expects($this->once())
            ->method('fetchEvents')
            ->with(self::NO_PREVIOUS_SYNC)
            ->willReturn($events);

        $this->stateManager->expects($this->once())
            ->method('setLastEventId')
            ->with(self::SOURCE_PRIMARY, 500);

        $this->storage->expects($this->once())
            ->method('storeEvents')
            ->with(self::SOURCE_PRIMARY, $events);

        $loader = new EventLoader(
            sources: [$this->source],
            storage: $this->storage,
            stateManager: $this->stateManager,
            lock: $this->lock,
            logger: $this->logger,
        );

        $loader->run(maxIterations: 1);
    }

    public function testSkipsSourceWhenApiFailsAndContinuesWithOthers(): void
    {
        $storage = $this->createMock(EventStorageInterface::class);
        $workingSource = $this->createMock(EventSourceInterface::class);
        $failingSource = $this->createMock(EventSourceInterface::class);

        $workingSource->method('getName')->willReturn(self::SOURCE_PRIMARY);
        $failingSource->method('getName')->willReturn(self::SOURCE_SECONDARY);

        $workingSource->method('getMinimumIntervalMs')->willReturn(self::RATE_LIMIT_MS);
        $failingSource->method('getMinimumIntervalMs')->willReturn(self::RATE_LIMIT_MS);

        $this->lock->method('acquire')->willReturn(true);
        $this->stateManager->method('getLastEventId')->willReturn(self::NO_PREVIOUS_SYNC);
        $this->stateManager->method('getLastRequestTime')->willReturn(null);

        $events = $this->createEventBatch(100);

        $workingSource->expects($this->once())
            ->method('fetchEvents')
            ->willReturn($events);

        $failingSource->expects($this->once())
            ->method('fetchEvents')
            ->willThrowException(
                EventSourceException::networkFailure(self::SOURCE_SECONDARY),
            );

        $this->logger->expects($this->once())
            ->method('warning')
            ->with('Event source unavailable', $this->callback(function ($context) {
                return $context['source'] === self::SOURCE_SECONDARY
                    && str_contains($context['error'], 'Network failure');
            }));

        $storage->expects($this->once())
            ->method('storeEvents')
            ->with(self::SOURCE_PRIMARY, $events);

        $loader = new EventLoader(
            sources: [$failingSource, $workingSource],
            storage: $storage,
            stateManager: $this->stateManager,
            lock: $this->lock,
            logger: $this->logger,
        );

        $loader->run(maxIterations: 1);
    }

    public function testSkipsSourceWhenLockedByAnotherInstance(): void
    {
        $this->source->method('getName')->willReturn(self::SOURCE_PRIMARY);
        $this->source->method('getMinimumIntervalMs')->willReturn(self::RATE_LIMIT_MS);

        $this->lock->method('acquire')->willReturn(false);

        $this->source->expects($this->never())->method('fetchEvents');
        $this->storage->expects($this->never())->method('storeEvents');
        $this->lock->expects($this->never())->method('release');

        $this->stateManager->method('getLastEventId')->willReturn(self::NO_PREVIOUS_SYNC);

        $loader = new EventLoader(
            sources: [$this->source],
            storage: $this->storage,
            stateManager: $this->stateManager,
            lock: $this->lock,
            logger: $this->logger,
        );

        $loader->run(maxIterations: 1);
    }

    public function testReleasesLockEvenWhenStorageFails(): void
    {
        $this->source->method('getName')->willReturn(self::SOURCE_PRIMARY);
        $this->source->method('getMinimumIntervalMs')->willReturn(self::RATE_LIMIT_MS);
        $this->source->method('fetchEvents')->willReturn($this->createEventBatch(10));

        $this->lock->method('acquire')->willReturn(true);
        $this->lock->expects($this->once())->method('release')->with(self::SOURCE_PRIMARY);

        $this->stateManager->method('getLastEventId')->willReturn(self::NO_PREVIOUS_SYNC);
        $this->stateManager->method('getLastRequestTime')->willReturn(null);

        $this->storage->expects($this->once())
            ->method('storeEvents')
            ->willThrowException(new \RuntimeException('Database connection failed'));

        $loader = new EventLoader(
            sources: [$this->source],
            storage: $this->storage,
            stateManager: $this->stateManager,
            lock: $this->lock,
            logger: $this->logger,
        );

        $this->expectException(\RuntimeException::class);
        $loader->run(maxIterations: 1);
    }

    public function testSkipsStorageWhenSourceReturnsNoNewEvents(): void
    {
        $this->source->method('getName')->willReturn(self::SOURCE_PRIMARY);
        $this->source->method('getMinimumIntervalMs')->willReturn(self::RATE_LIMIT_MS);
        $this->source->method('fetchEvents')->willReturn([]);

        $this->lock->method('acquire')->willReturn(true);
        $this->lock->expects($this->once())->method('release');

        $this->stateManager->method('getLastEventId')->willReturn(100);
        $this->stateManager->method('getLastRequestTime')->willReturn(null);

        $this->storage->expects($this->never())->method('storeEvents');
        $this->stateManager->expects($this->never())->method('setLastEventId');

        $loader = new EventLoader(
            sources: [$this->source],
            storage: $this->storage,
            stateManager: $this->stateManager,
            lock: $this->lock,
            logger: $this->logger,
        );

        $loader->run(maxIterations: 1);
    }

    public function testPersistsStateAcrossMultipleIterations(): void
    {
        $this->source->method('getName')->willReturn(self::SOURCE_PRIMARY);
        $this->source->method('getMinimumIntervalMs')->willReturn(self::RATE_LIMIT_MS);
        $this->lock->method('acquire')->willReturn(true);
        $this->stateManager->method('getLastRequestTime')->willReturn(null);

        $eventsForIteration1 = $this->createEventBatch(100);
        $eventsForIteration2 = $this->createEventBatch(50);

        $afterIdUsedInIteration1 = null;
        $afterIdUsedInIteration2 = null;

        $this->stateManager->method('getLastEventId')
            ->willReturnOnConsecutiveCalls(
                self::NO_PREVIOUS_SYNC,
                100,
            );

        $callNumber = 0;
        $this->source->method('fetchEvents')
            ->willReturnCallback(function ($afterId) use (
                &$callNumber,
                &$afterIdUsedInIteration1,
                &$afterIdUsedInIteration2,
                $eventsForIteration1,
                $eventsForIteration2
            ) {
                $callNumber++;

                if ($callNumber === 1) {
                    $afterIdUsedInIteration1 = $afterId;

                    return $eventsForIteration1;
                }

                $afterIdUsedInIteration2 = $afterId;

                return $eventsForIteration2;
            });

        $loader = new EventLoader(
            sources: [$this->source],
            storage: $this->storage,
            stateManager: $this->stateManager,
            lock: $this->lock,
            logger: $this->logger,
        );

        $loader->run(maxIterations: 2);

        $this->assertEquals(self::NO_PREVIOUS_SYNC, $afterIdUsedInIteration1);

        $this->assertEquals(100, $afterIdUsedInIteration2);
    }

    public function testThrowsExceptionWhenNoSourcesProvided(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('At least one event source must be provided');

        new EventLoader(
            sources: [],
            storage: $this->storage,
            stateManager: $this->stateManager,
            lock: $this->lock,
            logger: $this->logger,
        );
    }

    private function createEventBatch(int $count): array
    {
        $events = [];
        for ($i = 1; $i <= $count; $i++) {
            $events[] = Event::create($i, ['data' => 'event_' . $i]);
        }

        return $events;
    }
}
