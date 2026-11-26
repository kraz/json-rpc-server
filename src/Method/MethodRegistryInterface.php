<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Method;

use Kraz\JsonRpcServer\Exception\MethodNotFoundException;

interface MethodRegistryInterface
{
    public function has(string $name): bool;

    /**
     * @throws MethodNotFoundException
     */
    public function get(string $name): MethodDescriptor;

    /**
     * @return array<string, MethodDescriptor> indexed and ordered by method name
     */
    public function all(): array;

    /**
     * @throws MethodNotFoundException
     */
    public function getCallable(string $name): callable;
}
