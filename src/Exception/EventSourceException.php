<?php

declare(strict_types=1);

namespace EventLoader\Exception;

class EventSourceException extends \RuntimeException
{
    public function __construct(
        private readonly string $sourceName,
        string $message,
        int $code = 0,
        ?\Throwable $previous = null,
    ) {
        parent::__construct(
            sprintf('[%s] %s', $sourceName, $message),
            $code,
            $previous,
        );
    }

    /**
     * @return string
     */
    public function getSourceName(): string
    {
        return $this->sourceName;
    }

    /**
     * @param string $sourceName
     * @param \Throwable|null $previous
     * @return self
     */
    public static function networkFailure(
        string $sourceName,
        ?\Throwable $previous = null,
    ): self {
        return new self(
            $sourceName,
            'Network failure while connecting to event source',
            0,
            $previous,
        );
    }

    /**
     * @param string $sourceName
     * @param int $statusCode
     * @param \Throwable|null $previous
     * @return self
     */
    public static function serverError(
        string $sourceName,
        int $statusCode,
        ?\Throwable $previous = null,
    ): self {
        return new self(
            $sourceName,
            sprintf('Server returned error status code: %d', $statusCode),
            $statusCode,
            $previous,
        );
    }

    /**
     * @param string $sourceName
     * @param \Throwable|null $previous
     * @return self
     */
    public static function timeout(
        string $sourceName,
        ?\Throwable $previous = null,
    ): self {
        return new self(
            $sourceName,
            'Request timed out',
            0,
            $previous,
        );
    }
}
