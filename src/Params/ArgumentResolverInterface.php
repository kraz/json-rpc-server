<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Params;

use Kraz\JsonRpcServer\Exception\InvalidParamsException;
use Kraz\JsonRpcServer\Invocation;

interface ArgumentResolverInterface
{
    /**
     * Binds the parameters of a request to the signature of its method.
     *
     * @throws InvalidParamsException
     *
     * @return array<int|string, mixed> the arguments to spread into the callable: by position first,
     *                                  then by name once an optional parameter was left out
     */
    public function resolve(Invocation $invocation): array;
}
