<?php

declare(strict_types=1);

namespace EmailZeno\Model;

final class UsageDailyQuota
{
    public function __construct(
        public readonly ?int $limit = null,
        public readonly ?int $used = null,
        public readonly ?int $remaining = null,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            limit: $data['limit'] ?? null,
            used: $data['used'] ?? null,
            remaining: $data['remaining'] ?? null,
        );
    }
}
