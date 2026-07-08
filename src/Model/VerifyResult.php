<?php

declare(strict_types=1);

namespace EmailZeno\Model;

/**
 * Result of a single-email verification.
 *
 * Exposes both the EmailZeno v1 field set and the Emailable-compatible
 * alias fields (additive). Fields beyond the test-mode reduced core
 * (`email, status, flags, smtp_code, smtp_message, mx_host, duration_ms,
 * test_mode, credit_charged, credit_skip_reason`) are nullable so a
 * response from an `ec_test_` key deserializes cleanly (CONTRACT §11).
 */
final class VerifyResult
{
    /**
     * @param list<string> $flags
     * @param list<Signal> $signals
     */
    public function __construct(
        // -- v1 core --
        public readonly ?string $email = null,
        public readonly ?string $status = null,
        public readonly array $flags = [],
        public readonly ?int $smtpCode = null,
        public readonly ?string $smtpMessage = null,
        public readonly ?string $mxHost = null,
        public readonly ?int $durationMs = null,
        public readonly int|float|null $qualityScore = null,
        public readonly ?string $qualityBand = null,
        public readonly ?string $mxProvider = null,
        public readonly ?bool $isFreeMailbox = null,
        public readonly array $signals = [],
        public readonly int|float|null $creditCharged = null,
        public readonly ?string $creditSkipReason = null,
        // -- Emailable-compat aliases (additive) --
        public readonly ?string $state = null,
        public readonly ?string $reason = null,
        public readonly int|float|null $score = null,
        public readonly ?bool $free = null,
        public readonly ?bool $role = null,
        public readonly ?bool $disposable = null,
        public readonly ?bool $acceptAll = null,
        public readonly ?bool $mailboxFull = null,
        public readonly ?string $smtpProvider = null,
        public readonly ?string $didYouMean = null,
        public readonly ?string $domain = null,
        public readonly ?string $user = null,
        public readonly ?string $mxRecord = null,
        public readonly int|float|null $duration = null,
        // -- test-mode marker --
        public readonly ?bool $testMode = null,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $signalsRaw = $data['signals'] ?? [];
        $signals = array_map(
            static fn (mixed $s): Signal => is_array($s) ? Signal::fromArray($s) : new Signal(key: (string) $s),
            is_array($signalsRaw) ? $signalsRaw : [],
        );

        return new self(
            email: $data['email'] ?? null,
            status: $data['status'] ?? null,
            flags: array_values((array) ($data['flags'] ?? [])),
            smtpCode: $data['smtp_code'] ?? null,
            smtpMessage: $data['smtp_message'] ?? null,
            mxHost: $data['mx_host'] ?? null,
            durationMs: $data['duration_ms'] ?? null,
            qualityScore: $data['quality_score'] ?? null,
            qualityBand: $data['quality_band'] ?? null,
            mxProvider: $data['mx_provider'] ?? null,
            isFreeMailbox: $data['is_free_mailbox'] ?? null,
            signals: $signals,
            creditCharged: $data['credit_charged'] ?? null,
            creditSkipReason: $data['credit_skip_reason'] ?? null,
            state: $data['state'] ?? null,
            reason: $data['reason'] ?? null,
            score: $data['score'] ?? null,
            free: $data['free'] ?? null,
            role: $data['role'] ?? null,
            disposable: $data['disposable'] ?? null,
            acceptAll: $data['accept_all'] ?? null,
            mailboxFull: $data['mailbox_full'] ?? null,
            smtpProvider: $data['smtp_provider'] ?? null,
            didYouMean: $data['did_you_mean'] ?? null,
            domain: $data['domain'] ?? null,
            user: $data['user'] ?? null,
            mxRecord: $data['mx_record'] ?? null,
            duration: $data['duration'] ?? null,
            testMode: $data['test_mode'] ?? null,
        );
    }

    /** True when `state === 'deliverable'`. */
    public function isDeliverable(): bool
    {
        return $this->state === 'deliverable';
    }

    /** True when `state === 'risky'`. */
    public function isRisky(): bool
    {
        return $this->state === 'risky';
    }

    /** True when `status === 'valid'`. */
    public function isValid(): bool
    {
        return $this->status === 'valid';
    }
}
