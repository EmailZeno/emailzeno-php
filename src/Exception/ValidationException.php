<?php

declare(strict_types=1);

namespace EmailZeno\Exception;

use Throwable;

/** Raised on HTTP 422 — request failed server-side validation. */
class ValidationException extends EmailZenoException
{
    /**
     * @param array<string, mixed>|null $body
     * @param array<string, list<string>> $errors Mapping of field name to error messages.
     */
    public function __construct(
        string $message,
        ?int $statusCode = null,
        ?string $errorCode = null,
        ?array $body = null,
        private readonly array $errors = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $errorCode, $body, $previous);
    }

    /**
     * @return array<string, list<string>>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
