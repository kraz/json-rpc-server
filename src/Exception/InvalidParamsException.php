<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Exception;

use Kraz\JsonRpcServer\ErrorCode;
use Throwable;

/**
 * The parameters do not match the signature of the requested method.
 */
class InvalidParamsException extends JsonRpcException
{
    public function __construct(string $message = 'Invalid params', mixed $data = null, Throwable|null $previous = null)
    {
        parent::__construct($message, ErrorCode::INVALID_PARAMS, $data, $previous);
    }
}
