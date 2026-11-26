<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Exception;

use Kraz\JsonRpcServer\Message\Error;
use RuntimeException;
use Throwable;

/**
 * An exception which is reported to the client as a JSON-RPC error object.
 *
 * Application code may throw it (or a subclass) from a method with any code
 * outside of the range reserved by the specification (-32768 to -32000).
 * The message and the data are sent to the client as they are, so they must
 * never carry anything the caller is not supposed to see.
 */
class JsonRpcException extends RuntimeException
{
    public function __construct(
        string $message,
        int $code,
        private readonly mixed $data = null,
        Throwable|null $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    public function getData(): mixed
    {
        return $this->data;
    }

    public function toError(): Error
    {
        return new Error($this->getCode(), $this->getMessage(), $this->data);
    }
}
