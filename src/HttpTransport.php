<?php

declare(strict_types=1);

namespace EmailZeno;

use EmailZeno\Exception\AuthenticationException;
use EmailZeno\Exception\ConnectionException;
use EmailZeno\Exception\EmailZenoException;
use EmailZeno\Exception\InsufficientCreditsException;
use EmailZeno\Exception\PermissionException;
use EmailZeno\Exception\RateLimitException;
use EmailZeno\Exception\ServiceUnavailableException;
use EmailZeno\Exception\TimeoutException;
use EmailZeno\Exception\ValidationException;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\HandlerStack;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * Internal HTTP transport: auth header, retry policy, and error mapping.
 *
 * Not part of the public API — use `EmailZeno\Client` instead.
 *
 * Retry policy (CONTRACT §5, load-bearing):
 *   - GET requests retry on 429 (honoring `Retry-After`) and 5xx with
 *     exponential backoff, up to `maxRetries` attempts.
 *   - POST requests are NEVER auto-retried, regardless of status or
 *     transport failure. Credit-mutating endpoints must not be resubmitted
 *     blindly — a blind retry after a 503 can double-charge (the server's
 *     503 refund path is best-effort and may already have failed), and a
 *     blind retry on `push` duplicates ESP writes.
 */
final class HttpTransport
{
    /** @var array<int, true> */
    private const RETRYABLE_STATUSES = [429 => true, 500 => true, 502 => true, 503 => true, 504 => true];

    private const SDK_VERSION = '0.1.0';

    private readonly GuzzleClient $client;

    public function __construct(
        string $baseUrl,
        string $apiKey,
        float $timeout,
        private readonly int $maxRetries,
        ?string $userAgent = null,
        ?HandlerStack $handler = null,
    ) {
        $config = [
            'base_uri' => rtrim($baseUrl, '/') . '/',
            'timeout' => $timeout,
            'http_errors' => false,
            'headers' => [
                'Authorization' => 'Bearer ' . $apiKey,
                'Accept' => 'application/json',
                'User-Agent' => $userAgent ?? ('emailzeno-php/' . self::SDK_VERSION),
            ],
        ];
        if ($handler !== null) {
            $config['handler'] = $handler;
        }
        $this->client = new GuzzleClient($config);
    }

    /**
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function get(string $path, array $query = []): array
    {
        $response = $this->send('GET', $path, retryable: true, query: $query);
        $this->raiseForError($response);

        return $this->decodeJson($response);
    }

    /**
     * GET that returns the raw response body (for non-JSON payloads like CSV export).
     *
     * @param array<string, mixed> $query
     */
    public function getRaw(string $path, array $query = []): string
    {
        $response = $this->send('GET', $path, retryable: true, query: $query);
        $this->raiseForError($response);

        return (string) $response->getBody();
    }

    /**
     * @param array<string, mixed>|null $json
     * @return array<string, mixed>
     */
    public function post(string $path, ?array $json = null, ?float $timeoutOverride = null): array
    {
        // Never retryable: credit-mutating / non-idempotent endpoints.
        $response = $this->send('POST', $path, retryable: false, json: $json, timeoutOverride: $timeoutOverride);
        $this->raiseForError($response);

        return $this->decodeJson($response);
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed>|null $json
     */
    private function send(
        string $method,
        string $path,
        bool $retryable,
        array $query = [],
        ?array $json = null,
        ?float $timeoutOverride = null,
    ): ResponseInterface {
        $attempts = 0;
        $maxAttempts = $retryable ? $this->maxRetries + 1 : 1;
        $lastException = null;

        $options = [];
        if ($query !== []) {
            $options['query'] = $query;
        }
        if ($json !== null) {
            $options['json'] = $json;
        }
        if ($timeoutOverride !== null) {
            $options['timeout'] = $timeoutOverride;
        }

        while ($attempts < $maxAttempts) {
            $attempts++;
            try {
                $response = $this->client->request($method, ltrim($path, '/'), $options);
            } catch (ConnectException $exception) {
                $lastException = $exception;
                if ($retryable && $attempts < $maxAttempts) {
                    usleep((int) ($this->backoffSeconds($attempts) * 1_000_000));
                    continue;
                }
                if ($this->isTimeout($exception)) {
                    throw new TimeoutException($exception->getMessage() ?: 'Request timed out', $exception);
                }
                throw new ConnectionException($exception->getMessage() ?: 'Connection failed', $exception);
            } catch (RequestException $exception) {
                $lastException = $exception;
                if ($retryable && $attempts < $maxAttempts) {
                    usleep((int) ($this->backoffSeconds($attempts) * 1_000_000));
                    continue;
                }
                if ($this->isTimeout($exception)) {
                    throw new TimeoutException($exception->getMessage() ?: 'Request timed out', $exception);
                }
                throw new ConnectionException($exception->getMessage() ?: 'Connection failed', $exception);
            } catch (GuzzleException $exception) {
                $lastException = $exception;
                if ($retryable && $attempts < $maxAttempts) {
                    usleep((int) ($this->backoffSeconds($attempts) * 1_000_000));
                    continue;
                }
                throw new ConnectionException($exception->getMessage() ?: 'Connection failed', $exception);
            }

            $status = $response->getStatusCode();
            if ($retryable && isset(self::RETRYABLE_STATUSES[$status]) && $attempts < $maxAttempts) {
                $wait = $status === 429 ? $this->parseRetryAfter($response) : null;
                usleep((int) (($wait ?? $this->backoffSeconds($attempts)) * 1_000_000));
                continue;
            }

            return $response;
        }

        // Unreachable in practice (loop always returns or throws), but keeps
        // static analysis satisfied and guards against future refactors.
        if ($lastException instanceof Throwable) {
            throw new ConnectionException($lastException->getMessage(), $lastException);
        }

        throw new EmailZenoException('Request failed with no response');
    }

    private function isTimeout(GuzzleException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'timed out') || str_contains($message, 'timeout');
    }

    private function backoffSeconds(int $attempt): float
    {
        return min(0.5 * (2 ** ($attempt - 1)), 8.0);
    }

    private function parseRetryAfter(ResponseInterface $response): ?float
    {
        $raw = $response->getHeaderLine('Retry-After');
        if ($raw === '') {
            return null;
        }

        return is_numeric($raw) ? (float) $raw : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJson(ResponseInterface $response): array
    {
        $body = (string) $response->getBody();
        if ($body === '') {
            return [];
        }

        $decoded = json_decode($body, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function raiseForError(ResponseInterface $response): void
    {
        $status = $response->getStatusCode();
        if ($status < 400) {
            return;
        }

        $body = $this->decodeJson($response);
        $message = (string) ($body['message'] ?? $body['error'] ?? 'EmailZeno API error');
        $code = isset($body['code']) ? (string) $body['code'] : null;

        throw match (true) {
            $status === 401 => new AuthenticationException($message, $status, $code, $body),
            $status === 402 => new InsufficientCreditsException(
                $message,
                $status,
                $code,
                $body,
                $body['required'] ?? null,
                $body['balance'] ?? null,
            ),
            $status === 403 => new PermissionException($message, $status, $code, $body),
            $status === 422 => new ValidationException(
                $message,
                $status,
                $code,
                $body,
                is_array($body['errors'] ?? null) ? $body['errors'] : [],
            ),
            $status === 429 => new RateLimitException(
                $message,
                $status,
                $code,
                $body,
                $this->parseRetryAfter($response),
            ),
            $status === 503 || $status === 504 => new ServiceUnavailableException($message, $status, $code, $body),
            default => new EmailZenoException($message, $status, $code, $body),
        };
    }
}
