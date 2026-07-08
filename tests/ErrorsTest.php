<?php

declare(strict_types=1);

namespace EmailZeno\Tests;

use EmailZeno\Exception\AuthenticationException;
use EmailZeno\Exception\InsufficientCreditsException;
use EmailZeno\Exception\PermissionException;
use EmailZeno\Exception\RateLimitException;
use EmailZeno\Exception\ServiceUnavailableException;
use EmailZeno\Exception\ValidationException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Tests for the error taxonomy (CONTRACT §4) mapped from HTTP status codes. */
final class ErrorsTest extends TestCase
{
    #[Test]
    public function status401MapsToAuthenticationException(): void
    {
        $mock = new MockHandler([
            new Response(401, [], json_encode(['message' => 'Invalid API key'], JSON_THROW_ON_ERROR)),
        ]);
        $client = TestClientFactory::make($mock);

        try {
            $client->verify('someone@example.com');
            $this->fail('Expected AuthenticationException');
        } catch (AuthenticationException $exception) {
            $this->assertSame(401, $exception->getStatusCode());
        }
    }

    #[Test]
    public function status402MapsToInsufficientCreditsException(): void
    {
        $mock = new MockHandler([
            new Response(402, [], json_encode(
                ['message' => 'Not enough credits', 'required' => 1, 'balance' => 0],
                JSON_THROW_ON_ERROR,
            )),
        ]);
        $client = TestClientFactory::make($mock);

        try {
            $client->verify('someone@example.com');
            $this->fail('Expected InsufficientCreditsException');
        } catch (InsufficientCreditsException $exception) {
            $this->assertSame(1, $exception->getRequired());
            $this->assertSame(0, $exception->getBalance());
        }
    }

    #[Test]
    public function status403MapsToPermissionException(): void
    {
        $mock = new MockHandler([
            new Response(403, [], json_encode(
                ['message' => 'Missing permission', 'code' => 'missing_permission'],
                JSON_THROW_ON_ERROR,
            )),
        ]);
        $client = TestClientFactory::make($mock);

        try {
            $client->autoresponders->listConnections();
            $this->fail('Expected PermissionException');
        } catch (PermissionException $exception) {
            $this->assertSame('missing_permission', $exception->getErrorCode());
        }
    }

    #[Test]
    public function status422MapsToValidationException(): void
    {
        $mock = new MockHandler([
            new Response(422, [], json_encode([
                'message' => 'The email field is invalid.',
                'errors' => ['email' => ['The email field is invalid.']],
            ], JSON_THROW_ON_ERROR)),
        ]);
        $client = TestClientFactory::make($mock);

        try {
            $client->verify('someone@example.com');
            $this->fail('Expected ValidationException');
        } catch (ValidationException $exception) {
            $this->assertSame(['email' => ['The email field is invalid.']], $exception->getErrors());
        }
    }

    #[Test]
    public function status429MapsToRateLimitExceptionWithRetryAfter(): void
    {
        // verify() is a POST — must surface the 429, not retry it.
        $mock = new MockHandler([
            new Response(429, ['Retry-After' => '12'], json_encode(
                ['message' => 'Too many requests'],
                JSON_THROW_ON_ERROR,
            )),
        ]);
        $client = TestClientFactory::make($mock);

        try {
            $client->verify('someone@example.com');
            $this->fail('Expected RateLimitException');
        } catch (RateLimitException $exception) {
            $this->assertSame(12.0, $exception->getRetryAfter());
        }
    }

    #[Test]
    public function status503MapsToServiceUnavailableException(): void
    {
        $mock = new MockHandler([
            new Response(503, [], json_encode(['message' => 'Engine unavailable'], JSON_THROW_ON_ERROR)),
        ]);
        $client = TestClientFactory::make($mock);

        $this->expectException(ServiceUnavailableException::class);
        $client->verify('someone@example.com');
    }

    #[Test]
    public function status504MapsToServiceUnavailableException(): void
    {
        $mock = new MockHandler([
            new Response(504, [], json_encode(['message' => 'Upstream timeout'], JSON_THROW_ON_ERROR)),
        ]);
        $client = TestClientFactory::make($mock);

        $this->expectException(ServiceUnavailableException::class);
        $client->verify('someone@example.com');
    }
}
