<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Auth;

/**
 * An identity which knows what it is allowed to do. The built-in
 * authorization checker grants nothing to an identity which does not.
 */
interface PermissionsAwareIdentityInterface extends IdentityInterface
{
    /**
     * @return list<string>
     */
    public function getPermissions(): array;
}
