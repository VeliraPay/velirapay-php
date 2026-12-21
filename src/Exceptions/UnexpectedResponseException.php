<?php

declare(strict_types=1);

namespace VeliraPay\Exceptions;

use VeliraPay\Http\ApiResponse;

/**
 * The API answered with something this library cannot read.
 */
class UnexpectedResponseException extends ApiException
{
    /**
     * The request key, if any, since the API may already have completed the write.
     */
    public readonly ?string $idempotencyKey;

    /**
     * Keep the key of the request whose response could not be read.
     */
    public function __construct(string $message, ApiResponse $response)
    {
        parent::__construct($message, $response);

        $this->idempotencyKey = $response->idempotencyKey();
    }
}
