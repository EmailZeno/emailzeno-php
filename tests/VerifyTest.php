<?php

declare(strict_types=1);

namespace EmailZeno\Tests;

use EmailZeno\Exception\ValidationException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Tests for `Client::verify()` and `Client::verifyBulk()`. */
final class VerifyTest extends TestCase
{
    #[Test]
    public function verifyHappyPath(): void
    {
        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'email' => 'someone@example.com',
                'status' => 'valid',
                'flags' => [],
                'smtp_code' => 250,
                'smtp_message' => 'OK',
                'mx_host' => 'mx.example.com',
                'duration_ms' => 120,
                'quality_score' => 92,
                'quality_band' => 'excellent',
                'mx_provider' => 'google',
                'is_free_mailbox' => false,
                'signals' => [['key' => 'syntax', 'label' => 'Syntax OK', 'kind' => 'ok']],
                'credit_charged' => 1,
                'credit_skip_reason' => null,
                'state' => 'deliverable',
                'reason' => 'accepted_email',
                'score' => 92,
            ], JSON_THROW_ON_ERROR)),
        ]);
        $client = TestClientFactory::make($mock);

        $result = $client->verify('someone@example.com');

        $this->assertSame('someone@example.com', $result->email);
        $this->assertSame('valid', $result->status);
        $this->assertSame('deliverable', $result->state);
        $this->assertTrue($result->isDeliverable());
        $this->assertTrue($result->isValid());
        $this->assertSame('syntax', $result->signals[0]->key);
    }

    #[Test]
    public function verifyTestModeReducedShape(): void
    {
        // §11: ec_test_ keys return a reduced field set; extra fields must be null.
        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'email' => 'someone@example.com',
                'status' => 'valid',
                'flags' => [],
                'smtp_code' => 250,
                'smtp_message' => 'OK',
                'mx_host' => 'mx.example.com',
                'duration_ms' => 5,
                'test_mode' => true,
                'credit_charged' => 0,
                'credit_skip_reason' => 'test_mode',
            ], JSON_THROW_ON_ERROR)),
        ]);
        $client = TestClientFactory::make($mock);

        $result = $client->verify('someone@example.com');

        $this->assertTrue($result->testMode);
        $this->assertSame('valid', $result->status);
        $this->assertNull($result->qualityScore);
        $this->assertNull($result->qualityBand);
        $this->assertNull($result->mxProvider);
        $this->assertNull($result->isFreeMailbox);
        $this->assertSame([], $result->signals);
        $this->assertNull($result->state);
    }

    #[Test]
    public function verifyRejectsEmptyEmail(): void
    {
        $client = TestClientFactory::make(new MockHandler([]));

        $this->expectException(InvalidArgumentException::class);
        $client->verify('');
    }

    #[Test]
    public function verifyDoesNotRetryOn503(): void
    {
        // CONTRACT §5: verify is credit-mutating and must NEVER auto-retry.
        $mock = new MockHandler([
            new Response(503, [], json_encode(['message' => 'engine unavailable'], JSON_THROW_ON_ERROR)),
            new Response(503, [], json_encode(['message' => 'engine unavailable'], JSON_THROW_ON_ERROR)),
        ]);
        $history = [];
        $client = TestClientFactory::make($mock, $history, ['max_retries' => 3]);

        try {
            $client->verify('someone@example.com');
            $this->fail('Expected EmailZenoException');
        } catch (\EmailZeno\Exception\EmailZenoException) {
            // expected
        }

        $this->assertCount(1, $history, 'verify() must not be retried on 503');
    }

    #[Test]
    public function verifyBulkDoesNotRetryOn503(): void
    {
        $mock = new MockHandler([
            new Response(503, [], json_encode(['message' => 'engine unavailable'], JSON_THROW_ON_ERROR)),
            new Response(503, [], json_encode(['message' => 'engine unavailable'], JSON_THROW_ON_ERROR)),
        ]);
        $history = [];
        $client = TestClientFactory::make($mock, $history, ['max_retries' => 3]);

        try {
            $client->verifyBulk(['a@example.com', 'b@example.com']);
            $this->fail('Expected EmailZenoException');
        } catch (\EmailZeno\Exception\EmailZenoException) {
            // expected
        }

        $this->assertCount(1, $history, 'verifyBulk() must not be retried on 503');
    }

    #[Test]
    public function verifyBulkLiveModeReturnsJobHandle(): void
    {
        $mock = new MockHandler([
            new Response(202, [], json_encode([
                'job_id' => 42,
                'id' => '42',
                'email_count' => 2,
                'status' => 'queued',
                'message' => 'Job queued',
                'credits_used' => 2,
            ], JSON_THROW_ON_ERROR)),
        ]);
        $client = TestClientFactory::make($mock);

        $job = $client->verifyBulk(['a@example.com', 'b@example.com']);

        $this->assertSame(42, $job->jobId);
        $this->assertSame('queued', $job->status);
        $this->assertSame([], $job->results);
        $this->assertNull($job->testMode);
    }

    #[Test]
    public function verifyBulkTestModeInlinesResults(): void
    {
        // §11: test-mode verifyBulk returns HTTP 200 with inlined results, no job_id.
        $mock = new MockHandler([
            new Response(200, [], json_encode([
                'status' => 'completed',
                'email_count' => 1,
                'results' => [
                    ['email' => 'a@example.com', 'status' => 'valid', 'flags' => [], 'test_mode' => true],
                ],
                'test_mode' => true,
            ], JSON_THROW_ON_ERROR)),
        ]);
        $client = TestClientFactory::make($mock);

        $job = $client->verifyBulk(['a@example.com']);

        $this->assertNull($job->jobId);
        $this->assertTrue($job->testMode);
        $this->assertTrue($job->isTestModeResult());
        $this->assertCount(1, $job->results);
        $this->assertSame('a@example.com', $job->results[0]->email);
    }

    #[Test]
    public function verifyBulkSplitsCsvString(): void
    {
        $mock = new MockHandler([
            new Response(202, [], json_encode(
                ['job_id' => 1, 'email_count' => 3, 'status' => 'queued', 'credits_used' => 3],
                JSON_THROW_ON_ERROR,
            )),
        ]);
        $history = [];
        $client = TestClientFactory::make($mock, $history);

        $client->verifyBulk("a@example.com, b@example.com,\nc@example.com");

        $sent = json_decode((string) $history[0]['request']->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(
            ['a@example.com', 'b@example.com', 'c@example.com'],
            $sent['emails'],
        );
    }

    #[Test]
    public function verifyBulkRejectsEmptyList(): void
    {
        $client = TestClientFactory::make(new MockHandler([]));

        $this->expectException(InvalidArgumentException::class);
        $client->verifyBulk([]);
    }

    #[Test]
    public function verifyBulkRejectsTooManyEmails(): void
    {
        $client = TestClientFactory::make(new MockHandler([]));
        $emails = array_map(static fn (int $i): string => "user{$i}@example.com", range(1, 100_001));

        $this->expectException(InvalidArgumentException::class);
        $client->verifyBulk($emails);
    }

    #[Test]
    public function serverRejectsStringPayloadWith422(): void
    {
        // Documents server behavior if a raw string ever reached the wire (it must not,
        // since verifyBulk() always normalizes to an array before sending).
        $errorMessage = 'The emails field must be an array.';
        $mock = new MockHandler([
            new Response(422, [], json_encode(
                ['message' => $errorMessage, 'errors' => ['emails' => [$errorMessage]]],
                JSON_THROW_ON_ERROR,
            )),
        ]);
        $client = TestClientFactory::make($mock);

        try {
            $client->verifyBulk(['not-an-array-marker']); // triggers the mocked 422
            $this->fail('Expected ValidationException');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('emails', $exception->getErrors());
        }
    }
}
