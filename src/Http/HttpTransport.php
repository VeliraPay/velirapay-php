<?php

declare(strict_types=1);

namespace VeliraPay\Http;

use BackedEnum;
use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use JsonException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use SensitiveParameter;
use VeliraPay\Exceptions\ApiException;
use VeliraPay\Exceptions\ConnectionException;
use VeliraPay\Exceptions\InvalidArgumentException;

/**
 * Sends requests to the VeliraPay API and turns its answers into responses or exceptions.
 */
final class HttpTransport
{
    /**
     * The statuses worth another attempt for any request, Cloudflare's 520 to 524 for an origin it could not get an answer from included.
     */
    private const RETRYABLE_STATUSES = [429, 502, 503, 504, 520, 521, 522, 523, 524];

    /**
     * The response to the most recent request.
     */
    private ?ApiResponse $lastResponse = null;

    /**
     * Waits the given number of seconds between attempts.
     *
     * @var Closure(float): void
     */
    private readonly Closure $sleep;

    /**
     * Create a new transport.
     *
     * @param  (Closure(float): void)|null  $sleep
     * @param  int  $maxRetryAfter  The longest Retry-After, in seconds, that is waited out rather than reported.
     */
    public function __construct(
        #[SensitiveParameter] private readonly string $apiKey,
        private readonly ClientInterface $client,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly StreamFactoryInterface $streamFactory,
        private readonly string $baseUrl,
        private readonly int $maxRetries,
        private readonly string $userAgent,
        ?Closure $sleep = null,
        private readonly int $maxRetryAfter = 10,
    ) {
        $this->sleep = $sleep ?? static function (float $seconds): void {
            usleep((int) round($seconds * 1_000_000));
        };
    }

    /**
     * Leave the API key out of var_dump(), print_r() and dd().
     *
     * @return array<mixed>
     */
    public function __debugInfo(): array
    {
        $shown = get_object_vars($this);
        $shown['apiKey'] = '[redacted]';

        return $shown;
    }

    /**
     * Send a request and return the successful response.
     *
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>|null  $body
     *
     * @throws ApiException
     * @throws ConnectionException
     */
    public function request(string $method, string $path, array $query = [], ?array $body = null, ?string $idempotencyKey = null): ApiResponse
    {
        $method = strtoupper($method);

        // No header carries the whitespace around a key, and the API reads a blank key as none, so one is treated as none here too.
        $idempotencyKey = $idempotencyKey === null ? null : trim($idempotencyKey);

        if ($idempotencyKey === '') {
            $idempotencyKey = null;
        }

        // A retried write must not be carried out twice, so every attempt carries the same key.
        if ($method !== 'GET' && $idempotencyKey === null && $this->maxRetries > 0) {
            $idempotencyKey = self::uuid();
        }

        // Every attempt must carry the same bytes, even when a value changes as it is serialized.
        $params = http_build_query(self::normalize($query), '', '&', PHP_QUERY_RFC3986);
        $payload = $body === null ? null : self::encode($body);
        $attempt = 0;

        while (true) {
            try {
                $response = $this->send($method, $path, $params, $payload, $idempotencyKey);
            } catch (NetworkExceptionInterface $exception) {
                if ($attempt >= $this->maxRetries) {
                    throw new ConnectionException('Could not reach the VeliraPay API: '.$exception->getMessage(), 0, $exception, $idempotencyKey);
                }

                ($this->sleep)($this->backoff($attempt++));

                continue;
            } catch (ClientExceptionInterface $exception) {
                // An answer cut off after its headers may follow a write that was carried out, so only a request the API can recognise is repeated.
                if ($attempt >= $this->maxRetries || ($method !== 'GET' && $idempotencyKey === null)) {
                    throw new ConnectionException('Could not send the request to the VeliraPay API: '.$exception->getMessage(), 0, $exception, $idempotencyKey);
                }

                ($this->sleep)($this->backoff($attempt++));

                continue;
            }

            $this->lastResponse = $response;

            if ($response->isSuccessful()) {
                return $response;
            }

            $delay = $this->retryDelay($method, $response, $attempt);

            if ($delay === null) {
                throw ApiException::fromResponse($response, $idempotencyKey);
            }

            ($this->sleep)($delay);
            $attempt++;
        }
    }

    /**
     * Get the response to the most recent request.
     */
    public function lastResponse(): ?ApiResponse
    {
        return $this->lastResponse;
    }

    /**
     * Send one attempt of a request.
     *
     * @throws ClientExceptionInterface
     */
    private function send(string $method, string $path, string $params, ?string $payload, ?string $idempotencyKey): ApiResponse
    {
        $uri = rtrim($this->baseUrl, '/').'/'.ltrim($path, '/');
        $request = $this->requestFactory->createRequest($method, $uri)
            ->withHeader('Authorization', 'Bearer '.$this->apiKey)
            ->withHeader('Accept', 'application/json')
            ->withHeader('User-Agent', $this->userAgent);

        if ($params !== '') {
            $existing = rtrim($request->getUri()->getQuery(), '&');
            $request = $request->withUri($request->getUri()->withQuery($existing === '' ? $params : $existing.'&'.$params));
        }

        if ($payload !== null) {
            $request = $request
                ->withHeader('Content-Type', 'application/json')
                ->withBody($this->streamFactory->createStream($payload));
        }

        if ($idempotencyKey !== null) {
            $request = $request->withHeader('Idempotency-Key', $idempotencyKey);
        }

        return ApiResponse::fromPsr($this->client->sendRequest($request), $idempotencyKey);
    }

    /**
     * Get how long to wait before trying a failed request again, or null when it should not be retried.
     */
    private function retryDelay(string $method, ApiResponse $response, int $attempt): ?float
    {
        if ($attempt >= $this->maxRetries) {
            return null;
        }

        $retryAfter = $response->retryAfter();

        // A conflict that says when to come back is an earlier request with the same idempotency key still being processed.
        $retryable = in_array($response->status, self::RETRYABLE_STATUSES, true)
            || ($response->status === 500 && $method === 'GET')
            || ($response->status === 409 && $retryAfter !== null);

        if (! $retryable) {
            return null;
        }

        if ($retryAfter === null) {
            return $this->backoff($attempt);
        }

        return $retryAfter <= $this->maxRetryAfter ? (float) $retryAfter : null;
    }

    /**
     * Get the wait before an attempt: half a second, doubling each time, with some jitter.
     */
    private function backoff(int $attempt): float
    {
        return min(8.0, 0.5 * (2 ** $attempt)) * (0.75 + random_int(0, 500) / 1000);
    }

    /**
     * Encode a request body as JSON.
     *
     * @param  array<string, mixed>  $body
     */
    private static function encode(array $body): string
    {
        try {
            return json_encode(self::normalize($body), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('The request could not be encoded as JSON: '.$exception->getMessage(), 0, $exception);
        }
    }

    /**
     * Replace enums and dates in request parameters with the values the API expects, dates as the same moment in UTC.
     *
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private static function normalize(array $values): array
    {
        foreach ($values as $key => $value) {
            $values[$key] = match (true) {
                $value instanceof BackedEnum => $value->value,
                $value instanceof DateTimeInterface => DateTimeImmutable::createFromInterface($value)
                    ->setTimezone(new DateTimeZone('UTC'))
                    ->format($value->format('u') === '000000' ? DATE_ATOM : 'Y-m-d\TH:i:s.uP'),
                is_array($value) => self::normalize($value),
                default => $value,
            };
        }

        return $values;
    }

    /**
     * Generate a random UUID for an idempotency key.
     */
    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr(ord($bytes[6]) & 0x0F | 0x40);
        $bytes[8] = chr(ord($bytes[8]) & 0x3F | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
