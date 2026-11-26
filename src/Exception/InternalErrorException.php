<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Exception;

use Kraz\JsonRpcServer\ErrorCode;

/**
 * The method failed for a reason the caller cannot do anything about.
 */
class InternalErrorException extends JsonRpcException
{
    public function __construct(string $message = 'Internal error', mixed $data = null, ?\Throwable $previous = null)
    {
        parent::__construct($message, ErrorCode::INTERNAL_ERROR, $data, $previous);
    }
}
