<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Auth;

use Closure;
use Kraz\JsonRpcServer\Context;

final readonly class CallbackAuthenticator implements AuthenticatorInterface
{
    /** @param Closure(Context): ?IdentityInterface $callback */
    public function __construct(private Closure $callback)
    {
    }

    public function authenticate(Context $context): IdentityInterface|null
    {
        return ($this->callback)($context);
    }
}
