<?php

declare(strict_types=1);

namespace EventLoader\Contract;

interface EventStorageInterface
{
    /**
     * @param string $sourceName
     * @param EventInterface[] $events
     * @return void
     */
    public function storeEvents(string $sourceName, array $events): void;
}
