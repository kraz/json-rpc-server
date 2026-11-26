<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Exception;

use Kraz\JsonRpcServer\ErrorCode;
use Throwable;

/**
 * The caller sent more calls than the rate limiter allows.
 */
class RateLimitExceededException extends JsonRpcException
{
    public function __construct(string $message = 'Rate limit exceeded', mixed $data = null, Throwable|null $previous = null)
    {
        parent::__construct($message, ErrorCode::RATE_LIMIT_EXCEEDED, $data, $previous);
    }
}
