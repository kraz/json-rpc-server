<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Auth;

use Kraz\JsonRpcServer\Context;
use Kraz\JsonRpcServer\Exception\AuthenticationException;

/**
 * Tells who sent a payload.
 *
 * This is the seam between the server and whatever really authenticates the
 * caller. A standalone application reads an API key or a token out of the
 * context; a framework integration usually only reports the user its own
 * security layer has already established.
 */
interface AuthenticatorInterface
{
    /**
     * @return IdentityInterface|null null when the caller presented no credentials at all
     *
     * @throws AuthenticationException when the caller presented credentials which are not valid.
     */
    public function authenticate(Context $context): IdentityInterface|null;
}
