<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Auth;

/**
 * An authenticated caller.
 *
 * The server needs nothing but a stable identifier (it ends up in the logs
 * and in the rate limiter keys). An integration is free to carry whatever
 * its framework calls a user in its own implementation.
 */
interface IdentityInterface
{
    public function getIdentifier(): string;
}
