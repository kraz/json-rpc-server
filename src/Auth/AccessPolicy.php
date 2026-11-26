<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Auth;

use function array_unique;
use function array_values;

/**
 * Who may call a method.
 */
final readonly class AccessPolicy
{
    /** @param list<string> $permissions */
    private function __construct(
        public bool $public,
        public array $permissions = [],
    ) {
    }

    /**
     * Anyone, authenticated or not.
     */
    public static function public(): self
    {
        return new self(true);
    }

    /**
     * Any authenticated caller.
     */
    public static function authenticated(): self
    {
        return new self(false);
    }

    /**
     * An authenticated caller who is granted every one of the permissions.
     */
    public static function permissions(string ...$permissions): self
    {
        return new self(false, array_values(array_unique($permissions)));
    }
}
