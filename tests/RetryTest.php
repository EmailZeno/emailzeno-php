<?php

declare(strict_types=1);

namespace EmailZeno\Tests;

use EmailZeno\Exception\EmailZenoException;
use EmailZeno\Exception\ServiceUnavailableException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Tests for GET-only retry policy (CONTRACT §5). */
final class RetryTest extends TestCase
{
    #[Test]
    public function getRetriesOn503ThenSucceeds(): void
    {
        $mock = new MockHandler([
            new Response(503, [], json_encode(['message' => 'unavailable'], JSON_THROW_ON_ERROR)),
            new Response(503, [], json_encode(['message' => 'unavailable'], JSON_THROW_ON_ERROR)),
            new Response(200, [], json_encode(['ok' => true, 'credits_balance' => 100], JSON_THROW_ON_ERROR)),
        ]);
        $history = [];
        $client = TestClientFactory::make($mock, $history, ['max_retries' => 3]);

        $result = $client->ping();

        $this->assertCount(3, $history);
        $this->assertTrue($result['ok']);
    }

    #[Test]
    public function getExhaustsRetriesAndThrows(): void
    {
        $mock = new MockHandler([
            new Response(503, [], json_encode(['message' => 'unavailable'], JSON_THROW_ON_ERROR)),
            new Response(503, [], json_encode(['message' => 'unavailable'], JSON_THROW_ON_ERROR)),
            new Response(503, [], json_encode(['message' => 'unavailable'], JSON_THROW_ON_ERROR)),
        ]);
        $history = [];
        $client = TestClientFactory::make($mock, $history, ['max_retries' => 2]);

        $this->expectException(ServiceUnavailableException::class);

        try {
            $client->ping();
        } finally {
            $this->assertCount(3, $history); // initial attempt + 2 retries
        }
    }

    #[Test]
    public function getDoesNotRetryOtherFourXx(): void
    {
        $mock = new MockHandler([
            new Response(404, [], json_encode(['message' => 'not found'], JSON_THROW_ON_ERROR)),
        ]);
        $history = [];
        $client = TestClientFactory::make($mock, $history, ['max_retries' => 3]);

        $this->expectException(EmailZenoException::class);

        try {
            $client->getJob(999);
        } finally {
            $this->assertCount(1, $history);
        }
    }

    #[Test]
    public function getRetriesOn429(): void
    {
        $mock = new MockHandler([
            new Response(429, ['Retry-After' => '0'], json_encode(['message' => 'slow down'], JSON_THROW_ON_ERROR)),
            new Response(200, [], json_encode(['ok' => true], JSON_THROW_ON_ERROR)),
        ]);
        $history = [];
        $client = TestClientFactory::make($mock, $history, ['max_retries' => 2]);

        $result = $client->ping();

        $this->assertCount(2, $history);
        $this->assertTrue($result['ok']);
    }
}
