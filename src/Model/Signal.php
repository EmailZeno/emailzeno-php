<?php

declare(strict_types=1);

namespace EmailZeno\Model;

/** A single verification signal (from `VerifyResult::$signals`). */
final class Signal
{
    public function __construct(
        public readonly ?string $key = null,
        public readonly ?string $label = null,
        public readonly ?string $kind = null,
        public readonly ?string $detail = null,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            key: isset($data['key']) ? (string) $data['key'] : null,
            label: isset($data['label']) ? (string) $data['label'] : null,
            kind: isset($data['kind']) ? (string) $data['kind'] : null,
            detail: isset($data['detail']) ? (string) $data['detail'] : null,
        );
    }
}
