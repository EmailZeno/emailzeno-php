<?php

declare(strict_types=1);

namespace EmailZeno;

use EmailZeno\Model\Page;

/**
 * Namespace for `autoresponders.*` methods (permission-gated: `autoresponders.view` /
 * `autoresponders.push`; needs an OAuth-connected ESP).
 *
 * A key lacking the required permission gets HTTP 403
 * `{code: "missing_permission"}`, mapped to
 * `EmailZeno\Exception\PermissionException` by the transport layer.
 */
final class AutorespondersClient
{
    public function __construct(private readonly HttpTransport $http)
    {
    }

    public function listConnections(): Page
    {
        return Page::fromArray($this->http->get('/v1/autoresponders/connections'));
    }

    public function listLists(string|int $connectionId): Page
    {
        return Page::fromArray(
            $this->http->get('/v1/autoresponders/connections/' . rawurlencode((string) $connectionId) . '/lists'),
        );
    }

    /**
     * Push job results to a connected ESP list.
     *
     * Mutating (writes to a third-party ESP) — never auto-retried, per
     * CONTRACT §5.
     *
     * @param array<string, mixed>|null $filters
     * @param list<string>|null $tags
     * @return array<string, mixed>
     */
    public function pushJob(
        string|int $jobId,
        string|int $connectionId,
        string|int $listId,
        ?array $filters = null,
        ?array $tags = null,
    ): array {
        $payload = ['connection_id' => $connectionId, 'list_id' => $listId];
        if ($filters !== null) {
            $payload['filters'] = $filters;
        }
        if ($tags !== null) {
            $payload['tags'] = $tags;
        }

        return $this->http->post('/v1/autoresponders/jobs/' . rawurlencode((string) $jobId) . '/push', $payload);
    }

    /**
     * @return array<string, mixed>
     */
    public function getPush(string|int $pushId): array
    {
        return $this->http->get('/v1/autoresponders/pushes/' . rawurlencode((string) $pushId));
    }
}
