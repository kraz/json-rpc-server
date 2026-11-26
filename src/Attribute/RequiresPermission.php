<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Attribute;

use Attribute;

use function array_values;

/**
 * The method (or every method of the class) may be called only by an
 * authenticated caller who is granted every listed permission.
 *
 * What a permission is, is up to the authorization checker of the server:
 * a role, an ACL resource, a scope of an access token.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final readonly class RequiresPermission
{
    /** @var list<string> */
    public array $permissions;

    public function __construct(string ...$permissions)
    {
        $this->permissions = array_values($permissions);
    }
}
