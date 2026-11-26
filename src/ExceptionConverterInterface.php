<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer;

use Kraz\JsonRpcServer\Exception\JsonRpcException;
use Kraz\JsonRpcServer\Message\Request;
use Throwable;

/**
 * Translates an exception a method has thrown into the error the caller gets.
 *
 * Anything no converter recognizes is answered with a bare "Internal error",
 * so this is how domain and framework exceptions (validation failures, a
 * missing entity, an access decision) reach the client in a meaningful shape.
 */
interface ExceptionConverterInterface
{
    public function convert(Throwable $exception, Request $request, Context $context): JsonRpcException|null;
}
