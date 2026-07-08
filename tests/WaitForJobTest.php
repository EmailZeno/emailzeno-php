<?php

declare(strict_types=1);

namespace EmailZeno\Tests;

use EmailZeno\Exception\EmailZenoException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Tests for `Client::waitForJob()` (CONTRACT §6). */
final class WaitForJobTest extends TestCase
{
    private static function jobResponse(string $status): Response
    {
        return new Response(200, [], json_encode(
            ['job' => ['id' => 1, 'status' => $status, 'total_emails' => 10]],
            JSON_THROW_ON_ERROR,
        ));
    }

    #[Test]
    public function returnsOnCompleted(): void
    {
        $mock = new MockHandler([
            self::jobResponse('processing'),
            self::jobResponse('processing'),
            self::jobResponse('completed'),
        ]);
        $history = [];
        $client = TestClientFactory::make($mock, $history);

        $result = $client->waitForJob(1, pollInterval: 0.01, timeout: 5);

        $this->assertSame('completed', $result->status);
        $this->assertCount(3, $history);
    }

    #[Test]
    public function raisesOnFailed(): void
    {
        $mock = new MockHandler([self::jobResponse('failed')]);
        $client = TestClientFactory::make($mock);

        $this->expectException(EmailZenoException::class);
        $this->expectExceptionMessageMatches('/failed/');
        $client->waitForJob(1, pollInterval: 0.01, timeout: 5);
    }

    #[Test]
    public function raisesOnCancelled(): void
    {
        $mock = new MockHandler([self::jobResponse('cancelled')]);
        $client = TestClientFactory::make($mock);

        $this->expectException(EmailZenoException::class);
        $this->expectExceptionMessageMatches('/cancelled/');
        $client->waitForJob(1, pollInterval: 0.01, timeout: 5);
    }

    #[Test]
    public function honorsTimeout(): void
    {
        // A job stuck in "processing" forever must raise once the timeout
        // elapses, never hang indefinitely.
        $mock = new MockHandler(array_fill(0, 20, self::jobResponse('processing')));
        $client = TestClientFactory::make($mock);

        $this->expectException(EmailZenoException::class);
        $this->expectExceptionMessageMatches('/Timed out/');
        $client->waitForJob(1, pollInterval: 0.05, timeout: 0.2);
    }

    #[Test]
    public function rejectsNonPositivePollInterval(): void
    {
        $client = TestClientFactory::make(new MockHandler([]));

        $this->expectException(InvalidArgumentException::class);
        $client->waitForJob(1, pollInterval: 0, timeout: 5);
    }

    #[Test]
    public function rejectsNonPositiveTimeout(): void
    {
        $client = TestClientFactory::make(new MockHandler([]));

        $this->expectException(InvalidArgumentException::class);
        $client->waitForJob(1, pollInterval: 1, timeout: 0);
    }
}
