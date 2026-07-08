<?php

declare(strict_types=1);

namespace EmailZeno\Exception;

/** Raised on HTTP 503/504 — engine/SMTP unavailable, or an upstream timeout mapped from 504. */
class ServiceUnavailableException extends EmailZenoException
{
}
