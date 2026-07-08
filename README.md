# EmailZeno PHP SDK

Official PHP client for the [EmailZeno](https://emailzeno.com) real-time SMTP email verification API.
Every probe uses `EHLO → MAIL FROM → RCPT TO → QUIT` — no `DATA` is ever sent, so your sender reputation stays clean.

Requires PHP 8.1+. Ships as `emailzeno/emailzeno` on Packagist.

## Install

```
composer require emailzeno/emailzeno
```

## Quickstart

```php
<?php

require __DIR__ . '/vendor/autoload.php';

$client = new EmailZeno\Client('ec_live_...');

$result = $client->verify('someone@example.com');

echo $result->status; // "valid"
echo $result->state;  // "deliverable" (Emailable-compatible alias)
var_dump($result->isDeliverable());
```

`VerifyResult` exposes both EmailZeno fields (`status`, `qualityScore`, `signals`, …) and Emailable-compatible
aliases (`state`, `reason`, `score`, …). Use `$result->isDeliverable()` / `isRisky()` / `isValid()` for quick
booleans.

## Bulk verification

Bulk is asynchronous: submit returns a **job handle** (not results). Poll for results.

```php
<?php

$job = $client->verifyBulk(['a@example.com', 'b@example.com', 'c@example.com']);
// or a CSV/newline-separated string — split into an array client-side before sending:
// $job = $client->verifyBulk("a@example.com, b@example.com\nc@example.com");

echo $job->jobId;  // int, live mode only
echo $job->status; // "queued"

// Poll until the job reaches a terminal state (throws on failed/cancelled,
// always bounded by a timeout — never polls forever).
$finalStatus = $client->waitForJob($job->jobId, timeout: 300.0);

$page = $client->getJobResults($job->jobId, page: 1, perPage: 50);
foreach ($page->toVerifyResults() as $result) {
    echo "{$result->email}: {$result->status}\n";
}

// Or fetch the raw CSV export:
$csv = $client->exportJobResults($job->jobId);
```

> **Test-mode note:** an `ec_test_` key returns synthetic results with no credits/engine call — but
> `verifyBulk()`'s response SHAPE differs: it responds HTTP 200 with `results` inlined directly on the
> `BulkJob` (no `jobId`). Check `$job->isTestModeResult()` to distinguish from the live 202 job handle.

## Error handling

```php
<?php

use EmailZeno\Exception\{
    AuthenticationException,
    InsufficientCreditsException,
    PermissionException,
    ValidationException,
    RateLimitException,
    ServiceUnavailableException,
    EmailZenoException,
};

try {
    $result = $client->verify('someone@example.com');
} catch (InsufficientCreditsException $e) {
    // $e->getRequired(), $e->getBalance()
} catch (RateLimitException $e) {
    // $e->getRetryAfter() — seconds, from Retry-After
} catch (ValidationException $e) {
    // $e->getErrors() — array<string, list<string>>
} catch (EmailZenoException $e) {
    // catch-all: $e->getMessage(), $e->getStatusCode(), $e->getErrorCode()
}
```

Exceptions: `AuthenticationException` (401), `InsufficientCreditsException` (402), `PermissionException` (403),
`ValidationException` (422), `RateLimitException` (429), `ServiceUnavailableException` (503/504),
`TimeoutException`, `ConnectionException` — all extend `EmailZeno\Exception\EmailZenoException`.

> **Retry note:** the SDK auto-retries only idempotent GETs (429 honoring `Retry-After`, and 5xx with
> backoff, up to `max_retries`). `verify()` / `verifyBulk()` / `autoresponders->pushJob()` are **never**
> auto-retried — they charge credits or write to third parties, so a blind retry after a timeout could
> double-charge or duplicate work. Handle their failures yourself.

## Client options

```php
<?php

$client = new EmailZeno\Client('ec_live_...', [
    'base_url' => 'https://app.emailzeno.com/api', // must be https:// unless allow_insecure
    'timeout' => 15,        // seconds, per-request
    'bulk_timeout' => 60,   // seconds, verifyBulk() only
    'max_retries' => 2,     // idempotent GETs only
    'user_agent' => 'my-app/1.0',
    'allow_insecure' => false, // set true to permit a non-https base_url (local dev only)
]);
```

## Autoresponders (permission-gated)

Requires the `autoresponders.view` / `autoresponders.push` permission on the API key and an
OAuth-connected ESP.

```php
<?php

$connections = $client->autoresponders->listConnections();
$lists = $client->autoresponders->listLists($connectionId);
$push = $client->autoresponders->pushJob($jobId, $connectionId, $listId);
$pushStatus = $client->autoresponders->getPush($push['id']);
```

## Migrating from Emailable

Change the base URL to `https://app.emailzeno.com/api` and use an `ec_live_` key. The response includes
Emailable-style `state` / `reason` / `score` fields, so most code needs no other change.

## Get an API key

Sign up at [emailzeno.com](https://emailzeno.com) → **API & Usage**. Keys are prefixed `ec_live_`
(production) or `ec_test_` (test mode — synthetic results, no credits used).

## Links

- API docs: https://emailzeno.com/docs
- All SDKs: https://emailzeno.com/docs/sdks
- OpenAPI spec: https://emailzeno.com/openapi.yaml

## License

MIT — see [LICENSE](./LICENSE).
