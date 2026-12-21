<?php

declare(strict_types=1);

namespace VeliraPay\Exceptions;

use VeliraPay\Http\ApiResponse;

/**
 * The API failed to handle the request (5xx).
 */
class ServerException extends ApiException
{
    /**
     * Keep the key to reuse if the write reached the API before the failure.
     */
    public function __construct(
        string $message,
        ApiResponse $response,
        public readonly ?string $idempotencyKey = null,
    ) {
        parent::__construct($message, $response);
    }
}
