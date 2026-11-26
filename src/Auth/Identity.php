<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Auth;

final readonly class Identity implements PermissionsAwareIdentityInterface
{
    /**
     * @param list<string>         $permissions
     * @param array<string, mixed> $attributes  free-form details about the caller
     */
    public function __construct(
        private string $identifier,
        private array $permissions = [],
        public array $attributes = [],
    ) {
    }

    public function getIdentifier(): string
    {
        return $this->identifier;
    }

    /** @inheritDoc */
    public function getPermissions(): array
    {
        return $this->permissions;
    }
}
