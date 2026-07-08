<?php

declare(strict_types=1);

namespace EmailZeno\Exception;

use Throwable;

/** Raised on HTTP 402 — account lacks credits for the request. */
class InsufficientCreditsException extends EmailZenoException
{
    /**
     * @param array<string, mixed>|null $body
     */
    public function __construct(
        string $message,
        ?int $statusCode = null,
        ?string $errorCode = null,
        ?array $body = null,
        private readonly int|float|null $required = null,
        private readonly int|float|null $balance = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $errorCode, $body, $previous);
    }

    public function getRequired(): int|float|null
    {
        return $this->required;
    }

    public function getBalance(): int|float|null
    {
        return $this->balance;
    }
}
