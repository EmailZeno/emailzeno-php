<?php

declare(strict_types=1);

namespace EmailZeno\Tests;

use EmailZeno\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;

/** Shared fixtures for constructing a `Client` wired to a Guzzle `MockHandler`. */
final class TestClientFactory
{
    public const FAKE_API_KEY = 'ec_test_EXAMPLE';
    public const BASE_URL = 'https://app.emailzeno.com/api';

    /**
     * @param list<array{request: \Psr\Http\Message\RequestInterface, response?: \Psr\Http\Message\ResponseInterface}> $history
     *     Populated with a transaction record (`request`, `response`, etc.) for every request the client sends.
     * @param array<string, mixed> $extraOptions
     */
    public static function make(MockHandler $mock, array &$history = [], array $extraOptions = []): Client
    {
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));

        return new Client(self::FAKE_API_KEY, [
            'base_url' => self::BASE_URL,
            'handler' => $stack,
            'max_retries' => 2,
            ...$extraOptions,
        ]);
    }
}
