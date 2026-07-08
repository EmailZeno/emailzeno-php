<?php

declare(strict_types=1);

namespace EmailZeno\Exception;

use Exception;
use Throwable;

/**
 * Base exception for all EmailZeno SDK errors.
 *
 * Every API error is thrown, never returned. All exceptions extend this
 * class. See `sdks/CONTRACT.md` section 4 for the canonical status-code
 * mapping this hierarchy implements.
 */
class EmailZenoException extends Exception
{
    /** @var array<string, mixed>|null */
    private ?array $body;

    /**
     * @param array<string, mixed>|null $body Raw parsed response body, if present.
     */
    public function __construct(
        string $message,
        private readonly ?int $statusCode = null,
        private readonly ?string $errorCode = null,
        ?array $body = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
        $this->body = $body;
    }

    public function getStatusCode(): ?int
    {
        return $this->statusCode;
    }

    public function getErrorCode(): ?string
    {
        return $this->errorCode;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getBody(): ?array
    {
        return $this->body;
    }
}
