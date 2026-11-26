<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Auth;

use Kraz\JsonRpcServer\Context;
use Kraz\JsonRpcServer\Method\MethodDescriptor;

/**
 * Decides whether an authenticated caller holds a permission a method requires.
 */
interface AuthorizationCheckerInterface
{
    public function isGranted(string $permission, IdentityInterface $identity, MethodDescriptor $method, Context $context): bool;
}
