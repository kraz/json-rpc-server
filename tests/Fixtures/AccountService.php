<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Tests\Fixtures;

use Kraz\JsonRpcServer\Attribute\JsonRpcMethod;
use Kraz\JsonRpcServer\Attribute\JsonRpcService;
use Kraz\JsonRpcServer\Attribute\PublicAccess;
use Kraz\JsonRpcServer\Attribute\RequiresAuthentication;
use Kraz\JsonRpcServer\Attribute\RequiresPermission;
use Kraz\JsonRpcServer\Auth\IdentityInterface;

#[JsonRpcService('account', servers: ['default', 'admin'])]
#[RequiresAuthentication]
final class AccountService
{
    #[JsonRpcMethod]
    public function whoami(IdentityInterface $identity): string
    {
        return $identity->getIdentifier();
    }

    #[JsonRpcMethod]
    #[PublicAccess]
    public function ping(?IdentityInterface $identity = null): string
    {
        return null === $identity ? 'pong' : 'pong '.$identity->getIdentifier();
    }

    #[JsonRpcMethod(servers: 'admin')]
    #[RequiresPermission('account.delete')]
    public function delete(int $id): bool
    {
        return true;
    }

    /**
     * @return list<string>
     */
    #[JsonRpcMethod]
    #[RequiresPermission('account.read', 'account.export')]
    public function export(): array
    {
        return [];
    }
}
