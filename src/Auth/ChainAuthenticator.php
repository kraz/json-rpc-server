<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Auth;

use Kraz\JsonRpcServer\Context;

/**
 * Asks several authenticators in turn; the first one which recognizes the caller wins.
 */
final readonly class ChainAuthenticator implements AuthenticatorInterface
{
    /**
     * @param iterable<AuthenticatorInterface> $authenticators
     */
    public function __construct(private iterable $authenticators)
    {
    }

    public function authenticate(Context $context): ?IdentityInterface
    {
        foreach ($this->authenticators as $authenticator) {
            if (null !== $identity = $authenticator->authenticate($context)) {
                return $identity;
            }
        }

        return null;
    }
}
