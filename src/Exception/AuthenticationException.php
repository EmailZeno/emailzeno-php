<?php

declare(strict_types=1);

namespace EmailZeno\Exception;

/** Raised on HTTP 401 — invalid or missing API key. */
class AuthenticationException extends EmailZenoException
{
}
