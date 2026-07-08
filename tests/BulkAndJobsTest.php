<?php

declare(strict_types=1);

namespace EmailZeno\Tests;

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Tests for `getJob`, `listJobs`, `getJobResults`, `exportJobResults`. */
final class BulkAndJobsTest extends TestCase
{
    #[Test]
    public function getJobUnwrapsJobEnvelope(): void
    {
        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'job' => [
                    'id' => 42,
                    'status' => 'pending',
                    'total_emails' => 10,
                    'processed_emails' => 0,
                ],
            ], JSON_THROW_ON_ERROR)),
        ]);
        $client = TestClientFactory::make($mock);

        $job = $client->getJob(42);

        $this->assertSame(42, $job->id);
        $this->assertSame('pending', $job->status);
        $this->assertFalse($job->isTerminal());
    }

    #[Test]
    public function listJobsReturnsPaginatedPage(): void
    {
        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'data' => [
                    ['id' => 1, 'status' => 'completed'],
                    ['id' => 2, 'status' => 'processing'],
                ],
                'meta' => ['current_page' => 1, 'per_page' => 20, 'total' => 2],
            ], JSON_THROW_ON_ERROR)),
        ]);
        $client = TestClientFactory::make($mock);

        $page = $client->listJobs();

        $this->assertCount(2, $page->items);
        $this->assertSame(1, $page->page);
        $this->assertSame(2, $page->total);
    }

    #[Test]
    public function getJobResultsReturnsPaginatedResultRows(): void
    {
        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'data' => [
                    ['email' => 'a@example.com', 'status' => 'valid', 'flags' => []],
                ],
                'meta' => ['current_page' => 1, 'per_page' => 50, 'total' => 1],
            ], JSON_THROW_ON_ERROR)),
        ]);
        $client = TestClientFactory::make($mock);

        $page = $client->getJobResults(42);
        $results = $page->toVerifyResults();

        $this->assertCount(1, $results);
        $this->assertSame('a@example.com', $results[0]->email);
        $this->assertTrue($results[0]->isValid());
    }

    #[Test]
    public function exportJobResultsReturnsRawCsv(): void
    {
        $csv = "email,status\na@example.com,valid\n";
        $mock = new MockHandler([
            new Response(200, ['Content-Type' => 'text/csv'], $csv),
        ]);
        $client = TestClientFactory::make($mock);

        $this->assertSame($csv, $client->exportJobResults(42));
    }

    #[Test]
    public function getUsageReturnsCreditsAndPlan(): void
    {
        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'credits_balance' => 500,
                'plan' => ['name' => 'Growth', 'code' => 'growth', 'billing_period' => 'monthly'],
                'daily_quota' => ['limit' => 1000, 'used' => 200, 'remaining' => 800],
            ], JSON_THROW_ON_ERROR)),
        ]);
        $client = TestClientFactory::make($mock);

        $usage = $client->getUsage();

        $this->assertSame(500, $usage->creditsBalance);
        $this->assertSame('growth', $usage->plan?->code);
        $this->assertSame(800, $usage->dailyQuota?->remaining);
    }
}
