<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Method;

use Kraz\JsonRpcServer\Auth\AccessPolicy;

use function array_filter;
use function array_values;

/**
 * Everything the server knows about an exposed method, short of how to call
 * it. A descriptor is plain data, so it can be cached and published.
 */
final readonly class MethodDescriptor
{
    /**
     * @param list<ParameterDescriptor> $parameters        in the order of the PHP signature
     * @param AccessPolicy|null         $access            null leaves the decision to the default of the server
     * @param list<string>              $servers           names of the servers which expose the method
     * @param class-string|null         $className         the class which declares the method, when there is one
     * @param string|null               $methodName        the name of the PHP method, when there is one
     * @param string|null               $returnDescription what the method returns; documentation only
     */
    public function __construct(
        public string $name,
        public array $parameters = [],
        public ParameterType $returnType = new ParameterType(),
        public string|null $description = null,
        public AccessPolicy|null $access = null,
        public array $servers = ['default'],
        public string|null $className = null,
        public string|null $methodName = null,
        public string|null $returnDescription = null,
    ) {
    }

    /**
     * The parameters the caller is expected to send.
     *
     * @return list<ParameterDescriptor>
     */
    public function getCallerParameters(): array
    {
        return array_values(array_filter($this->parameters, static fn (ParameterDescriptor $parameter): bool => $parameter->inject === null));
    }
}
