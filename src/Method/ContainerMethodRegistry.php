<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Method;

use Kraz\JsonRpcServer\Exception\MethodNotFoundException;
use LogicException;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Container\ContainerInterface;

use function array_keys;
use function hash;
use function is_array;
use function is_callable;
use function ksort;
use function sprintf;

/**
 * A registry over a PSR-11 container: it knows which service exposes which
 * method, and neither instantiates a service nor reads its signature before
 * the method is actually needed.
 */
final class ContainerMethodRegistry implements MethodRegistryInterface
{
    /** @var array<class-string, array<string, MethodDescriptor>> */
    private array $classes = [];

    /**
     * @param array<string, array{0: string, 1: class-string}> $methods for every method name: the id of the service in the
     *                                                                  container and the class which carries the attributes
     * @param CacheItemPoolInterface|null                      $cache   keeps the descriptors between requests
     */
    public function __construct(
        private readonly ContainerInterface $container,
        private array $methods,
        private readonly MethodDescriber $describer = new MethodDescriber(),
        private readonly CacheItemPoolInterface|null $cache = null,
        private readonly string $cachePrefix = 'kraz_json_rpc_server.',
    ) {
        ksort($this->methods);
    }

    public function has(string $name): bool
    {
        return isset($this->methods[$name]);
    }

    public function get(string $name): MethodDescriptor
    {
        [, $class] = $this->methods[$name] ?? throw new MethodNotFoundException();

        return $this->describeClass($class)[$name]
            ?? throw new LogicException(sprintf('The class "%s" does not expose a method named "%s" (anymore). Is the method map or the cache stale?', $class, $name));
    }

    /** @inheritDoc */
    public function all(): array
    {
        $descriptors = [];
        foreach (array_keys($this->methods) as $name) {
            $descriptors[$name] = $this->get($name);
        }

        return $descriptors;
    }

    public function getCallable(string $name): callable
    {
        [$id] = $this->methods[$name] ?? throw new MethodNotFoundException();

        $callable = [$this->container->get($id), (string) $this->get($name)->methodName];
        if (! is_callable($callable)) {
            throw new LogicException(sprintf('The service "%s" cannot handle the method "%s".', $id, $name));
        }

        return $callable;
    }

    /**
     * @param class-string $class
     *
     * @return array<string, MethodDescriptor>
     */
    private function describeClass(string $class): array
    {
        if (isset($this->classes[$class])) {
            return $this->classes[$class];
        }

        if ($this->cache === null) {
            return $this->classes[$class] = $this->describer->describeClass($class);
        }

        $item        = $this->cache->getItem($this->cachePrefix . hash('xxh128', $class));
        $descriptors = $item->get();
        if (! $item->isHit() || ! is_array($descriptors)) {
            $descriptors = $this->describer->describeClass($class);
            $this->cache->save($item->set($descriptors));
        }

        return $this->classes[$class] = $descriptors;
    }
}
