<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Exception;

use Kraz\JsonRpcServer\ErrorCode;
use Throwable;

/**
 * The caller is anonymous, or the credentials it sent are not valid.
 */
class AuthenticationException extends JsonRpcException
{
    public function __construct(string $message = 'Authentication required', mixed $data = null, Throwable|null $previous = null)
    {
        parent::__construct($message, ErrorCode::AUTHENTICATION_REQUIRED, $data, $previous);
    }
}
