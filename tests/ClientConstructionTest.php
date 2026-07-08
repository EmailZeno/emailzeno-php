<?php

declare(strict_types=1);

namespace EmailZeno\Tests;

use EmailZeno\Client;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Tests for `Client::__construct()` validation (CONTRACT §1). */
final class ClientConstructionTest extends TestCase
{
    #[Test]
    public function rejectsHttpBaseUrlByDefault(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/https/');

        new Client('ec_test_EXAMPLE', ['base_url' => 'http://app.emailzeno.com/api']);
    }

    #[Test]
    public function allowsHttpBaseUrlWithAllowInsecure(): void
    {
        $client = new Client('ec_test_EXAMPLE', [
            'base_url' => 'http://localhost:8080/api',
            'allow_insecure' => true,
        ]);

        $this->assertInstanceOf(Client::class, $client);
    }

    #[Test]
    public function rejectsEmptyApiKey(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Client('');
    }

    #[Test]
    public function acceptsHttpsBaseUrlByDefault(): void
    {
        $client = new Client('ec_test_EXAMPLE');

        $this->assertInstanceOf(Client::class, $client);
    }
}
