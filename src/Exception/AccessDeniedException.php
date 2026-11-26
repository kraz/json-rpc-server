<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Exception;

use Kraz\JsonRpcServer\ErrorCode;
use Throwable;

/**
 * The caller is known, but not allowed to call the method.
 */
class AccessDeniedException extends JsonRpcException
{
    public function __construct(string $message = 'Access denied', mixed $data = null, Throwable|null $previous = null)
    {
        parent::__construct($message, ErrorCode::ACCESS_DENIED, $data, $previous);
    }
}
