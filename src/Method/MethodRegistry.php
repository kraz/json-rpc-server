<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Method;

use Kraz\JsonRpcServer\Auth\AccessPolicy;
use Kraz\JsonRpcServer\Exception\DefinitionException;
use Kraz\JsonRpcServer\Exception\MethodNotFoundException;

use function assert;
use function in_array;
use function is_callable;
use function ksort;
use function sprintf;

/**
 * A registry filled by hand: with callables, or with service objects whose
 * methods carry the #[JsonRpcMethod] attribute.
 */
final class MethodRegistry implements MethodRegistryInterface
{
    /** @var array<string, MethodDescriptor> */
    private array $descriptors = [];

    /** @var array<string, callable> */
    private array $callables = [];

    public function __construct(
        private readonly MethodDescriber $describer = new MethodDescriber(),
    ) {
    }

    public function add(MethodDescriptor $descriptor, callable $callable): static
    {
        if (isset($this->descriptors[$descriptor->name])) {
            throw new DefinitionException(sprintf('A method named "%s" is already registered.', $descriptor->name));
        }

        $this->descriptors[$descriptor->name] = $descriptor;
        $this->callables[$descriptor->name]   = $callable;
        ksort($this->descriptors);

        return $this;
    }

    /**
     * Exposes a callable; its parameters are read from its signature.
     */
    public function addCallable(string $name, callable $callable, string|null $description = null, AccessPolicy|null $access = null): static
    {
        return $this->add($this->describer->describeCallable($name, $callable, $description, $access), $callable);
    }

    /**
     * Exposes the methods of an object which carry #[JsonRpcMethod].
     *
     * @param string|null $server when given, only the methods declared for that server are exposed
     */
    public function addService(object $service, string|null $server = null): static
    {
        $descriptors = $this->describer->describeClass($service::class);
        if ($descriptors === []) {
            throw new DefinitionException(sprintf('The class "%s" exposes nothing: none of its methods carries the #[JsonRpcMethod] attribute.', $service::class));
        }

        foreach ($descriptors as $descriptor) {
            if ($server !== null && ! in_array($server, $descriptor->servers, true)) {
                continue;
            }

            $callable = [$service, (string) $descriptor->methodName];
            assert(is_callable($callable));
            $this->add($descriptor, $callable);
        }

        return $this;
    }

    public function has(string $name): bool
    {
        return isset($this->descriptors[$name]);
    }

    public function get(string $name): MethodDescriptor
    {
        return $this->descriptors[$name] ?? throw new MethodNotFoundException();
    }

    /** @inheritDoc */
    public function all(): array
    {
        return $this->descriptors;
    }

    public function getCallable(string $name): callable
    {
        return $this->callables[$name] ?? throw new MethodNotFoundException();
    }
}
