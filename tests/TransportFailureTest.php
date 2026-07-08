<?php

declare(strict_types=1);

namespace EmailZeno\Tests;

use EmailZeno\Client;
use EmailZeno\Exception\ConnectionException;
use EmailZeno\Exception\EmailZenoException;
use EmailZeno\Exception\TimeoutException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Tests for transport-level failure mapping and the non-retry guarantee on timeout (CONTRACT §5). */
final class TransportFailureTest extends TestCase
{
    #[Test]
    public function verifyDoesNotRetryOnTimeout(): void
    {
        $request = new Request('POST', TestClientFactory::BASE_URL . '/v1/verify');
        $mock = new MockHandler([
            new ConnectException('cURL error 28: Operation timed out', $request),
            new ConnectException('cURL error 28: Operation timed out', $request),
        ]);
        $history = [];
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));
        $client = new Client(TestClientFactory::FAKE_API_KEY, [
            'base_url' => TestClientFactory::BASE_URL,
            'handler' => $stack,
            'max_retries' => 3,
        ]);

        $this->expectException(TimeoutException::class);

        try {
            $client->verify('someone@example.com');
        } finally {
            $this->assertCount(1, $history, 'verify() must not be retried on transport timeout');
        }
    }

    #[Test]
    public function connectionFailureMapsToConnectionException(): void
    {
        $request = new Request('GET', TestClientFactory::BASE_URL . '/v1/ping');
        $mock = new MockHandler([
            new ConnectException('Could not resolve host', $request),
        ]);
        $client = new Client(TestClientFactory::FAKE_API_KEY, [
            'base_url' => TestClientFactory::BASE_URL,
            'handler' => HandlerStack::create($mock),
            'max_retries' => 0,
        ]);

        $this->expectException(ConnectionException::class);
        $client->ping();
    }

    #[Test]
    public function genericErrorStatusMapsToBaseException(): void
    {
        $mock = new MockHandler([
            new \GuzzleHttp\Psr7\Response(418, [], json_encode(['message' => "I'm a teapot"], JSON_THROW_ON_ERROR)),
        ]);
        $client = TestClientFactory::make($mock);

        $this->expectException(EmailZenoException::class);
        $client->ping();
    }
}
