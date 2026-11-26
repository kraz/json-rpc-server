<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Exception;

use Kraz\JsonRpcServer\ErrorCode;
use Throwable;

/**
 * The payload is valid JSON, but not a valid JSON-RPC 2.0 request.
 */
class InvalidRequestException extends JsonRpcException
{
    public function __construct(string $message = 'Invalid Request', mixed $data = null, Throwable|null $previous = null)
    {
        parent::__construct($message, ErrorCode::INVALID_REQUEST, $data, $previous);
    }
}
