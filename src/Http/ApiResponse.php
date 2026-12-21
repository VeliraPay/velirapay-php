<?php

declare(strict_types=1);

namespace VeliraPay\Http;

use DateTimeImmutable;
use DateTimeZone;
use JsonException;
use Psr\Http\Message\ResponseInterface;
use stdClass;
use VeliraPay\Exceptions\UnexpectedResponseException;

/**
 * A response from the VeliraPay API.
 */
final class ApiResponse
{
    /**
     * Create a new response.
     *
     * @param  array<string, list<string>>  $headers  Header values keyed by lowercase name.
     */
    public function __construct(
        public readonly int $status,
        public readonly array $headers,
        public readonly string $body,
        private readonly ?string $idempotencyKey = null,
    ) {
        //
    }

    /**
     * Create a response from a PSR-7 response.
     */
    public static function fromPsr(ResponseInterface $response, ?string $idempotencyKey = null): self
    {
        $headers = [];

        foreach ($response->getHeaders() as $name => $values) {
            $headers[strtolower((string) $name)] = array_values($values);
        }

        return new self($response->getStatusCode(), $headers, (string) $response->getBody(), $idempotencyKey);
    }

    /**
     * Get the request key to reuse if the response cannot be read.
     */
    public function idempotencyKey(): ?string
    {
        return $this->idempotencyKey;
    }

    /**
     * Determine whether the request succeeded.
     */
    public function isSuccessful(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    /**
     * Get the first value of a header.
     */
    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)][0] ?? null;
    }

    /**
     * Determine whether the API replayed the response to an earlier request with the same idempotency key.
     */
    public function wasReplayed(): bool
    {
        return strtolower((string) $this->header('Idempotent-Replayed')) === 'true';
    }

    /**
     * Get how many seconds the API asked to wait before trying again.
     */
    public function retryAfter(): ?int
    {
        $value = trim((string) $this->header('Retry-After'));

        if ($value === '' || str_contains($value, "\0")) {
            return null;
        }

        if (ctype_digit($value)) {
            return (int) $value;
        }

        $format = 'D, d M Y H:i:s \G\M\T';
        $date = DateTimeImmutable::createFromFormat($format, $value, new DateTimeZone('UTC'));

        // The date parser can silently move an impossible day into the following month.
        if ($date === false || $date->format($format) !== $value) {
            return null;
        }

        return max(0, $date->getTimestamp() - time());
    }

    /**
     * Get the body as decoded JSON.
     *
     * @return array<string, mixed>
     *
     * @throws UnexpectedResponseException
     */
    public function json(): array
    {
        $decoded = $this->decode();

        if ($decoded === null) {
            throw new UnexpectedResponseException('The VeliraPay API answered with a body that is not a JSON object.', $this);
        }

        return $decoded;
    }

    /**
     * Get what the body carries under "meta", such as the mode of a list, or an empty array when it carries none.
     *
     * @return array<string, mixed>
     */
    public function meta(): array
    {
        $meta = $this->decode()['meta'] ?? null;

        /** @var array<string, mixed> */
        return is_array($meta) ? $meta : [];
    }

    /**
     * Whether the body carries a JSON list under "data", such as a page of charges. Decoded to arrays, an empty list and an empty object read the same, and an object's values can be walked like a list's, so the body itself is asked.
     */
    public function dataIsList(): bool
    {
        return is_array($this->rawData());
    }

    /**
     * Whether the body carries a JSON object under "data", such as one charge.
     */
    public function dataIsObject(): bool
    {
        return $this->rawData() instanceof stdClass;
    }

    /**
     * What the body carries under "data" with objects kept apart from lists, or null when it carries none.
     */
    private function rawData(): mixed
    {
        try {
            $decoded = json_decode($this->body, false, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (JsonException) {
            return null;
        }

        return $decoded instanceof stdClass ? ($decoded->data ?? null) : null;
    }

    /**
     * Get the body as decoded JSON, or null when it is not a JSON object.
     *
     * @return array<string, mixed>|null
     */
    public function decode(): ?array
    {
        if (! str_starts_with(ltrim($this->body), '{')) {
            return null;
        }

        try {
            $decoded = json_decode($this->body, true, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (JsonException) {
            return null;
        }

        if (! is_array($decoded)) {
            return null;
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }
}
