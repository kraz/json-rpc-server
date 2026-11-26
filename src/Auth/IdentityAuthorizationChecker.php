<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Auth;

use Kraz\JsonRpcServer\Context;
use Kraz\JsonRpcServer\Method\MethodDescriptor;

use function in_array;

/**
 * The default checker: a permission is granted when the identity lists it.
 */
final class IdentityAuthorizationChecker implements AuthorizationCheckerInterface
{
    public function isGranted(string $permission, IdentityInterface $identity, MethodDescriptor $method, Context $context): bool
    {
        return $identity instanceof PermissionsAwareIdentityInterface
            && in_array($permission, $identity->getPermissions(), true);
    }
}
