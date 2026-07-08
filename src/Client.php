<?php

declare(strict_types=1);

namespace EmailZeno;

use EmailZeno\Exception\EmailZenoException;
use EmailZeno\Model\BulkJob;
use EmailZeno\Model\JobStatus;
use EmailZeno\Model\Page;
use EmailZeno\Model\Usage;
use GuzzleHttp\HandlerStack;
use InvalidArgumentException;

/**
 * Official EmailZeno client for the bulk SMTP email verification API.
 *
 * ```php
 * $client = new EmailZeno\Client('ec_live_...');
 * $result = $client->verify('someone@example.com');
 * ```
 */
final class Client
{
    private const DEFAULT_BASE_URL = 'https://app.emailzeno.com/api';
    private const DEFAULT_TIMEOUT = 15.0;
    private const DEFAULT_BULK_TIMEOUT = 60.0;
    private const DEFAULT_MAX_RETRIES = 2;

    /** `waitForJob` polling defaults (CONTRACT §6 — mandatory timeout, never infinite). */
    private const DEFAULT_POLL_INTERVAL = 2.0;
    private const DEFAULT_WAIT_TIMEOUT = 300.0;

    private readonly HttpTransport $http;
    private readonly float $bulkTimeout;

    public readonly AutorespondersClient $autoresponders;

    /**
     * @param string $apiKey Your EmailZeno API key (`ec_live_...` or `ec_test_...`).
     * @param array{
     *     base_url?: string,
     *     timeout?: float,
     *     bulk_timeout?: float,
     *     max_retries?: int,
     *     user_agent?: string,
     *     allow_insecure?: bool,
     *     handler?: HandlerStack,
     * } $options Client options. `handler` is a Guzzle `HandlerStack` injection
     *     point, primarily for testing.
     *
     * @throws InvalidArgumentException If `apiKey` is empty, or `base_url` is
     *     not HTTPS and `allow_insecure` is not true.
     */
    public function __construct(string $apiKey, array $options = [])
    {
        if ($apiKey === '') {
            throw new InvalidArgumentException('apiKey is required');
        }

        $baseUrl = $options['base_url'] ?? self::DEFAULT_BASE_URL;
        $allowInsecure = $options['allow_insecure'] ?? false;
        if (!$allowInsecure && !str_starts_with($baseUrl, 'https://')) {
            throw new InvalidArgumentException(
                'base_url must use https:// (the Bearer key is sent on every request; '
                . 'pass allow_insecure: true to override for local development)',
            );
        }

        $timeout = (float) ($options['timeout'] ?? self::DEFAULT_TIMEOUT);
        $this->bulkTimeout = (float) ($options['bulk_timeout'] ?? self::DEFAULT_BULK_TIMEOUT);
        $maxRetries = (int) ($options['max_retries'] ?? self::DEFAULT_MAX_RETRIES);
        $userAgent = $options['user_agent'] ?? null;
        $handler = $options['handler'] ?? null;

        $this->http = new HttpTransport($baseUrl, $apiKey, $timeout, $maxRetries, $userAgent, $handler);
        $this->autoresponders = new AutorespondersClient($this->http);
    }

    // -- Core -----------------------------------------------------------

    /**
     * Verify a single email address.
     *
     * Credit-mutating — never auto-retried on failure (CONTRACT §5).
     *
     * @throws InvalidArgumentException If `email` is empty.
     * @throws EmailZenoException On any API error, per the status-code
     *     taxonomy in CONTRACT §4.
     */
    public function verify(string $email, bool $deepProbe = false): Model\VerifyResult
    {
        if ($email === '') {
            throw new InvalidArgumentException('email must be a non-empty string');
        }

        $payload = ['email' => $email];
        if ($deepProbe) {
            $payload['deep_probe'] = true;
        }

        $data = $this->http->post('/v1/verify', $payload);

        return Model\VerifyResult::fromArray($data);
    }

    /**
     * Submit a bulk verification job.
     *
     * `emails` may be an array of up to 100,000 addresses, or a CSV string
     * (comma/newline separated) which is split into an array client-side
     * before sending — the server requires an array and rejects a raw
     * string with a 422 (CONTRACT §2).
     *
     * Returns a `BulkJob` handle. In live mode this is a queued-job handle
     * (HTTP 202, no results). In test mode (`ec_test_` keys) the server
     * responds HTTP 200 with inlined `results` and no `job_id` — check
     * `isTestModeResult()` / `$results` to distinguish (CONTRACT §11).
     *
     * Credit-mutating — never auto-retried on failure (CONTRACT §5).
     *
     * @param list<string>|string $emails
     * @throws InvalidArgumentException If `emails` is empty or exceeds 100,000 entries.
     * @throws EmailZenoException On any API error.
     */
    public function verifyBulk(array|string $emails, bool $deepProbe = false): BulkJob
    {
        $emailList = $this->normalizeEmails($emails);

        $payload = ['emails' => $emailList];
        if ($deepProbe) {
            $payload['deep_probe'] = true;
        }

        $response = $this->http->post('/v1/verify/bulk', $payload, $this->bulkTimeout);

        return BulkJob::fromArray($response);
    }

    /**
     * @param list<string>|string $emails
     * @return list<string>
     */
    private function normalizeEmails(array|string $emails): array
    {
        if (is_string($emails)) {
            // SDK-side convenience: split a CSV/newline-separated string.
            $parts = preg_split('/\r?\n|,/', $emails) ?: [];
            $emailList = array_values(array_filter(array_map(trim(...), $parts), static fn (string $e): bool => $e !== ''));
        } else {
            $emailList = array_values($emails);
        }

        if ($emailList === []) {
            throw new InvalidArgumentException('emails must not be empty');
        }
        if (count($emailList) > 100_000) {
            throw new InvalidArgumentException('emails must not exceed 100,000 entries');
        }

        return $emailList;
    }

    /** Fetch job status. The only job-status route available to API keys. */
    public function getJob(string|int $jobId): JobStatus
    {
        return JobStatus::fromArray($this->http->get('/v1/jobs/' . rawurlencode((string) $jobId)));
    }

    /** List jobs, paginated. */
    public function listJobs(?string $status = null, ?string $since = null, int $page = 1, int $perPage = 20): Page
    {
        $params = ['page' => $page, 'per_page' => $perPage];
        if ($status !== null) {
            $params['status'] = $status;
        }
        if ($since !== null) {
            $params['since'] = $since;
        }

        return Page::fromArray($this->http->get('/v1/jobs', $params));
    }

    /** Fetch a page of per-email results for a job — the canonical bulk-results path. */
    public function getJobResults(string|int $jobId, int $page = 1, int $perPage = 50): Page
    {
        $params = ['page' => $page, 'per_page' => $perPage];

        return Page::fromArray($this->http->get('/v1/jobs/' . rawurlencode((string) $jobId) . '/results', $params));
    }

    /** Fetch the raw CSV export of job results. */
    public function exportJobResults(string|int $jobId): string
    {
        return $this->http->getRaw('/v1/jobs/' . rawurlencode((string) $jobId) . '/results/export');
    }

    /**
     * Lightweight auth/account check. Does not consume credits.
     *
     * @return array<string, mixed>
     */
    public function ping(): array
    {
        return $this->http->get('/v1/ping');
    }

    /** Account credits, plan, and daily quota. Use this for balance checks. */
    public function getUsage(): Usage
    {
        return Usage::fromArray($this->http->get('/v1/usage'));
    }

    /**
     * Daily verification + push counts for the last `days` days (1-90).
     *
     * @return list<array<string, mixed>>
     */
    public function getUsageSeries(int $days = 30): array
    {
        if ($days < 1 || $days > 90) {
            throw new InvalidArgumentException('days must be between 1 and 90');
        }

        $data = $this->http->get('/v1/usage/series', ['days' => $days]);

        if (array_is_list($data)) {
            return $data;
        }

        $series = $data['data'] ?? $data['series'] ?? null;

        return is_array($series) ? array_values($series) : [];
    }

    // -- Helpers ----------------------------------------------------------

    /**
     * Poll `getJob()` until the job reaches a terminal state.
     *
     * Exits on ANY terminal state (`completed`, `failed`, `cancelled`).
     * Returns on `completed`; throws `EmailZenoException` on `failed` or
     * `cancelled`. Always bounded by `timeout` — a failed job never
     * transitions to `completed`, so unconditional polling would hang
     * forever; in-flight jobs are also lost on engine restart by design.
     *
     * @throws EmailZenoException If the job reaches `failed`/`cancelled`,
     *     or if `timeout` elapses before a terminal state is reached.
     */
    public function waitForJob(
        string|int $jobId,
        float $pollInterval = self::DEFAULT_POLL_INTERVAL,
        float $timeout = self::DEFAULT_WAIT_TIMEOUT,
    ): JobStatus {
        if ($pollInterval <= 0) {
            throw new InvalidArgumentException('pollInterval must be positive');
        }
        if ($timeout <= 0) {
            throw new InvalidArgumentException('timeout must be positive');
        }

        $deadline = microtime(true) + $timeout;

        while (true) {
            $job = $this->getJob($jobId);

            if ($job->status === 'completed') {
                return $job;
            }
            if ($job->status === 'failed' || $job->status === 'cancelled') {
                throw new EmailZenoException(
                    sprintf('Job %s ended with status "%s"', (string) $jobId, $job->status),
                    errorCode: $job->status,
                    body: ['job' => $job],
                );
            }

            $remaining = $deadline - microtime(true);
            if ($remaining <= 0) {
                throw new EmailZenoException(
                    sprintf(
                        'Timed out after %.0fs waiting for job %s (last status: "%s")',
                        $timeout,
                        (string) $jobId,
                        (string) $job->status,
                    ),
                );
            }

            usleep((int) (min($pollInterval, $remaining) * 1_000_000));

            if (microtime(true) >= $deadline) {
                throw new EmailZenoException(
                    sprintf(
                        'Timed out after %.0fs waiting for job %s (last status: "%s")',
                        $timeout,
                        (string) $jobId,
                        (string) $job->status,
                    ),
                );
            }
        }
    }
}
