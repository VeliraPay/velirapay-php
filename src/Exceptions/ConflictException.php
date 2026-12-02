<?php

declare(strict_types=1);

namespace VeliraPay\Exceptions;

use VeliraPay\Http\ApiResponse;

/**
 * The object's state does not allow the action, or an idempotency key was reused for a different request or is held by one still being processed (409).
 */
class ConflictException extends ApiException
{
    /**
     * Create a new exception.
     */
    final public function __construct(
        string $message,
        ApiResponse $response,
        /** The Idempotency-Key the request was sent with, the one the library made up included, so it can be repeated under the same key; null for a read, or with retries off and no key given. */
        public readonly ?string $idempotencyKey = null,
    ) {
        parent::__construct($message, $response);
    }

    /**
     * Determine whether the API answered from an earlier request with the same idempotency key: that request succeeded, but its answer carried an API key or a signing secret, which is shown once and not kept, or changed a member or an API key, which is read again rather than replayed.
     */
    public function wasReplayed(): bool
    {
        return $this->response->wasReplayed();
    }
}
