<?php

declare(strict_types=1);

namespace EmailZeno\Model;

/**
 * Generic paginated list envelope for `listJobs()` / `getJobResults()` /
 * autoresponder list endpoints.
 */
final class Page
{
    /**
     * @param list<array<string, mixed>> $items
     */
    public function __construct(
        public readonly array $items = [],
        public readonly ?int $page = null,
        public readonly ?int $perPage = null,
        public readonly ?int $total = null,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data, string $itemsKey = 'data'): self
    {
        $items = $data[$itemsKey] ?? $data['items'] ?? [];
        $metaRaw = $data['meta'] ?? null;
        /** @var array<string, mixed> $meta */
        $meta = is_array($metaRaw) ? $metaRaw : $data;

        return new self(
            items: array_values(is_array($items) ? $items : []),
            page: $meta['current_page'] ?? $meta['page'] ?? null,
            perPage: $meta['per_page'] ?? null,
            total: $meta['total'] ?? null,
        );
    }

    /**
     * @return list<VerifyResult>
     */
    public function toVerifyResults(): array
    {
        return array_map(
            static fn (array $item): VerifyResult => VerifyResult::fromArray($item),
            $this->items,
        );
    }

    /**
     * @return list<JobStatus>
     */
    public function toJobStatuses(): array
    {
        return array_map(
            static fn (array $item): JobStatus => JobStatus::fromArray($item),
            $this->items,
        );
    }
}
