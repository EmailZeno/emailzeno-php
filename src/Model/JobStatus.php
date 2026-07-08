<?php

declare(strict_types=1);

namespace EmailZeno\Model;

/**
 * Job status from `getJob(id)` — the `jobResource` envelope.
 *
 * The API response is enveloped as `{"job": {...}}`; callers get this model
 * already unwrapped from the `job` key by the client.
 */
final class JobStatus
{
    public const NON_TERMINAL_STATUSES = ['queued', 'pending', 'processing'];
    public const TERMINAL_STATUSES = ['completed', 'failed', 'cancelled'];

    /**
     * @param array<string, mixed>|null $summary
     */
    public function __construct(
        public readonly string|int|null $id = null,
        public readonly ?string $status = null,
        public readonly ?int $totalEmails = null,
        public readonly ?int $processedEmails = null,
        public readonly int|float|null $progressPct = null,
        public readonly ?array $summary = null,
        public readonly ?string $queuedAt = null,
        public readonly ?string $startedAt = null,
        public readonly ?string $completedAt = null,
        public readonly int|float|null $durationSeconds = null,
        public readonly int|float|null $creditsConsumed = null,
        public readonly ?string $errorMessage = null,
        public readonly ?string $createdAt = null,
        public readonly mixed $fileUpload = null,
    ) {
    }

    /**
     * Accepts either the enveloped `{"job": {...}}` body or an already
     * unwrapped job array.
     *
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $jobRaw = $data['job'] ?? null;
        /** @var array<string, mixed> $job */
        $job = is_array($jobRaw) ? $jobRaw : $data;

        return new self(
            id: $job['id'] ?? null,
            status: $job['status'] ?? null,
            totalEmails: $job['total_emails'] ?? null,
            processedEmails: $job['processed_emails'] ?? null,
            progressPct: $job['progress_pct'] ?? null,
            summary: is_array($job['summary'] ?? null) ? $job['summary'] : null,
            queuedAt: $job['queued_at'] ?? null,
            startedAt: $job['started_at'] ?? null,
            completedAt: $job['completed_at'] ?? null,
            durationSeconds: $job['duration_seconds'] ?? null,
            creditsConsumed: $job['credits_consumed'] ?? null,
            errorMessage: $job['error_message'] ?? null,
            createdAt: $job['created_at'] ?? null,
            fileUpload: $job['file_upload'] ?? null,
        );
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, self::TERMINAL_STATUSES, true);
    }
}
