<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Middleware;

use Kraz\JsonRpcServer\Exception\JsonRpcException;
use Kraz\JsonRpcServer\Invocation;

/**
 * Wraps every call of a server: the place for auditing, transactions,
 * metrics, tenant resolution and whatever else cuts across the methods.
 *
 * A middleware runs once the method is known to exist, and before the access
 * of the caller is checked and the parameters are bound.
 */
interface MiddlewareInterface
{
    /**
     * @param callable(Invocation): mixed $next makes the call (through the rest of the middleware) and returns its result
     *
     * @return mixed the result of the call
     *
     * @throws JsonRpcException to answer the call with an error.
     */
    public function process(Invocation $invocation, callable $next): mixed;
}
