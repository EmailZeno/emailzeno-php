<?php

declare(strict_types=1);

namespace EmailZeno\Model;

final class UsagePlan
{
    public function __construct(
        public readonly ?string $name = null,
        public readonly ?string $code = null,
        public readonly ?string $billingPeriod = null,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            name: $data['name'] ?? null,
            code: $data['code'] ?? null,
            billingPeriod: $data['billing_period'] ?? null,
        );
    }
}
