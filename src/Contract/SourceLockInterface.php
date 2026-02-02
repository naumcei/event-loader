<?php

declare(strict_types=1);

namespace EventLoader\Contract;

interface SourceLockInterface
{
    /**
     * @param string $sourceName
     * @return bool True if lock was acquired, false if already locked by another process
     */
    public function acquire(string $sourceName): bool;

    /**
     * @param string $sourceName
     * @return void
     */
    public function release(string $sourceName): void;
}
