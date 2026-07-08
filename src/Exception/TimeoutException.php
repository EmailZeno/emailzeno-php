<?php

declare(strict_types=1);

namespace EmailZeno\Exception;

use Throwable;

/** Raised when a request exceeds the configured client timeout. */
class TimeoutException extends EmailZenoException
{
    public function __construct(string $message = 'Request timed out', ?Throwable $previous = null)
    {
        parent::__construct($message, null, null, null, $previous);
    }
}
