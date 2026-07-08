<?php

declare(strict_types=1);

namespace EmailZeno\Model;

/**
 * Handle returned by `verifyBulk()` (HTTP 202, live mode).
 *
 * In test mode, `verifyBulk` returns HTTP 200 with inlined `results`
 * instead of a job handle — see `sdks/CONTRACT.md` section 11. This model
 * accommodates both shapes: `$results` is populated only in the test-mode
 * case, and `$jobId`/`$id` are `null` in that case.
 */
final class BulkJob
{
    /**
     * @param list<VerifyResult> $results Test-mode-only (CONTRACT §11).
     */
    public function __construct(
        public readonly ?int $jobId = null,
        public readonly ?string $id = null,
        public readonly ?int $emailCount = null,
        public readonly ?string $status = null,
        public readonly ?string $message = null,
        public readonly int|float|null $creditsUsed = null,
        public readonly ?bool $testMode = null,
        public readonly array $results = [],
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $resultsRaw = $data['results'] ?? [];
        $results = array_map(
            static fn (mixed $r): VerifyResult => VerifyResult::fromArray(is_array($r) ? $r : []),
            is_array($resultsRaw) ? $resultsRaw : [],
        );

        $jobId = $data['job_id'] ?? null;
        $id = $data['id'] ?? ($jobId !== null ? (string) $jobId : null);

        return new self(
            jobId: $jobId,
            id: $id !== null ? (string) $id : null,
            emailCount: $data['email_count'] ?? null,
            status: $data['status'] ?? null,
            message: $data['message'] ?? null,
            creditsUsed: $data['credits_used'] ?? null,
            testMode: $data['test_mode'] ?? null,
            results: $results,
        );
    }

    /** True when this response is the inlined test-mode shape (CONTRACT §11). */
    public function isTestModeResult(): bool
    {
        return $this->testMode === true;
    }
}
