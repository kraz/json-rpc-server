<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Auth;

use Kraz\JsonRpcServer\Context;

/**
 * Asks several authenticators in turn; the first one which recognizes the caller wins.
 */
final readonly class ChainAuthenticator implements AuthenticatorInterface
{
    /** @param iterable<AuthenticatorInterface> $authenticators */
    public function __construct(private iterable $authenticators)
    {
    }

    public function authenticate(Context $context): IdentityInterface|null
    {
        foreach ($this->authenticators as $authenticator) {
            $identity = $authenticator->authenticate($context);
            if ($identity !== null) {
                return $identity;
            }
        }

        return null;
    }
}
