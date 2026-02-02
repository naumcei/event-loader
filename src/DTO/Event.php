<?php

declare(strict_types=1);

namespace EventLoader\DTO;

use EventLoader\Contract\EventInterface;

final readonly class Event implements EventInterface
{
    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        private int $id,
        private array $payload,
        private \DateTimeImmutable $occurredAt,
    ) {
    }

    /**
     * @return int
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * @return array<string, mixed>
     */
    public function getPayload(): array
    {
        return $this->payload;
    }

    /**
     * @return \DateTimeImmutable
     */
    public function getOccurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    /**
     * Factory method that creates an event with the current timestamp
     *
     * @param array<string, mixed> $payload
     */
    public static function create(int $id, array $payload = []): self
    {
        return new self($id, $payload, new \DateTimeImmutable());
    }
}
