<?php

declare(strict_types=1);

namespace EmailZeno\Exception;

use Throwable;

/** Raised on transport/connection failure (e.g. DNS, TCP refused). */
class ConnectionException extends EmailZenoException
{
    public function __construct(string $message = 'Connection failed', ?Throwable $previous = null)
    {
        parent::__construct($message, null, null, null, $previous);
    }
}
