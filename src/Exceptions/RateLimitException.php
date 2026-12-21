<?php

declare(strict_types=1);

namespace VeliraPay\Exceptions;

use VeliraPay\Http\ApiResponse;

/**
 * The API key made too many requests, or an invoice was emailed too often (429).
 */
class RateLimitException extends ApiException
{
    /**
     * Keep the key to reuse if an earlier attempt reached the API.
     */
    public function __construct(
        string $message,
        ApiResponse $response,
        public readonly ?string $idempotencyKey = null,
    ) {
        parent::__construct($message, $response);
    }
}
