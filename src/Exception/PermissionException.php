<?php

declare(strict_types=1);

namespace EmailZeno\Exception;

/** Raised on HTTP 403 — the API key lacks a required permission (e.g. `missing_permission`). */
class PermissionException extends EmailZenoException
{
}
