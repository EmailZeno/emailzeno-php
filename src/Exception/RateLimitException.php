<?php

declare(strict_types=1);

namespace EmailZeno\Exception;

use Throwable;

/** Raised on HTTP 429 — rate limit exceeded. */
class RateLimitException extends EmailZenoException
{
    /**
     * @param array<string, mixed>|null $body
     */
    public function __construct(
        string $message,
        ?int $statusCode = null,
        ?string $errorCode = null,
        ?array $body = null,
        private readonly ?float $retryAfter = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $errorCode, $body, $previous);
    }

    /** Seconds to wait before retrying, from the `Retry-After` header, if present. */
    public function getRetryAfter(): ?float
    {
        return $this->retryAfter;
    }
}
