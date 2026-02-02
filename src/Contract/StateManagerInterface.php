<?php

declare(strict_types=1);

namespace EventLoader\Contract;

interface StateManagerInterface
{
    /**
     * @param string $sourceName
     * @return int
     */
    public function getLastEventId(string $sourceName): int;

    /**
     * @param string $sourceName
     * @param int $eventId
     * @return void
     */
    public function setLastEventId(string $sourceName, int $eventId): void;

    /**
     * @param string $sourceName
     * @return float|null
     */
    public function getLastRequestTime(string $sourceName): ?float;

    /**
     * @param string $sourceName
     * @return void
     */
    public function setLastRequestTime(string $sourceName): void;
}
