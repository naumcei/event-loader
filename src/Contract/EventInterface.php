<?php

declare(strict_types=1);

namespace EventLoader\Contract;

interface EventInterface
{
    /**
     * @return int
     */
    public function getId(): int;

    /**
     * @return array<string, mixed>
     */
    public function getPayload(): array;

    /**
     * @return \DateTimeImmutable
     */
    public function getOccurredAt(): \DateTimeImmutable;
}
