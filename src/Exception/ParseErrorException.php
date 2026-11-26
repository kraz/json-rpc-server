<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Exception;

use Kraz\JsonRpcServer\ErrorCode;
use Throwable;

/**
 * The payload is not valid JSON.
 */
class ParseErrorException extends JsonRpcException
{
    public function __construct(string $message = 'Parse error', mixed $data = null, Throwable|null $previous = null)
    {
        parent::__construct($message, ErrorCode::PARSE_ERROR, $data, $previous);
    }
}
