<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Exception;

use Kraz\JsonRpcServer\ErrorCode;
use Throwable;

/**
 * The requested method does not exist on the server.
 */
class MethodNotFoundException extends JsonRpcException
{
    public function __construct(string $message = 'Method not found', mixed $data = null, Throwable|null $previous = null)
    {
        parent::__construct($message, ErrorCode::METHOD_NOT_FOUND, $data, $previous);
    }
}
