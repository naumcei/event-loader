<?php

declare(strict_types=1);

namespace EventLoader\Contract;

interface EventSourceInterface
{
    public function getName(): string;

    /**
     * Fetches events that occurred after the specified event ID
     *
     * @param int $afterId
     * @return EventInterface[]
     */
    public function fetchEvents(int $afterId): array;

    /**
     * Returns minimum milliseconds required between consecutive requests
     */
    public function getMinimumIntervalMs(): int;
}
