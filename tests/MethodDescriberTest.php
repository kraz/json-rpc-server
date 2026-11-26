<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Tests;

use Kraz\JsonRpcServer\Attribute\JsonRpcMethod;
use Kraz\JsonRpcServer\Attribute\PublicAccess;
use Kraz\JsonRpcServer\Attribute\RequiresAuthentication;
use Kraz\JsonRpcServer\Auth\AccessPolicy;
use Kraz\JsonRpcServer\Exception\DefinitionException;
use Kraz\JsonRpcServer\Exception\MethodNotFoundException;
use Kraz\JsonRpcServer\Method\ContainerMethodRegistry;
use Kraz\JsonRpcServer\Method\MethodDescriber;
use Kraz\JsonRpcServer\Method\MethodRegistry;
use Kraz\JsonRpcServer\Method\ParameterDescriptor;
use Kraz\JsonRpcServer\Tests\Fixtures\AccountService;
use Kraz\JsonRpcServer\Tests\Fixtures\MathService;
use LogicException;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

use function array_column;
use function array_keys;
use function serialize;
use function strlen;

final class MethodDescriberTest extends TestCase
{
    public function testOnlyMarkedMethodsAreExposedUnderTheNamespaceOfTheService(): void
    {
        $descriptors = new MethodDescriber()->describeClass(MathService::class);

        self::assertSame(
            ['math.subtract', 'math.sum', 'math.divide', 'math.power', 'math.update', 'math.move', 'math.fail', 'math.resource'],
            array_keys($descriptors),
        );
        self::assertSame(MathService::class, $descriptors['math.update']->className);
        self::assertSame('record', $descriptors['math.update']->methodName);
    }

    public function testSignatureAndDocBlockAreDescribed(): void
    {
        $descriptors = new MethodDescriber()->describeClass(MathService::class);

        $subtract = $descriptors['math.subtract'];
        self::assertSame('Subtracts one number from another.', $subtract->description);
        self::assertSame('the difference', $subtract->returnDescription);
        self::assertSame('int', (string) $subtract->returnType);
        self::assertSame('the number to subtract from', $subtract->parameters[0]->description);
        self::assertFalse($subtract->parameters[0]->optional);

        // The type of a tag may contain spaces.
        self::assertSame('where the point ended up', $descriptors['math.move']->returnDescription);
        self::assertNull($descriptors['math.divide']->returnDescription);

        self::assertSame('Adds numbers.', $descriptors['math.sum']->description);
        self::assertTrue($descriptors['math.sum']->parameters[0]->variadic);
        self::assertSame(['int', 'float'], $descriptors['math.sum']->parameters[0]->type->names);

        $power = $descriptors['math.power'];
        self::assertTrue($power->parameters[1]->optional);
        self::assertTrue($power->parameters[1]->hasDefault);
        self::assertSame(2, $power->parameters[1]->default);

        // An enum default is published as its value; an injected parameter is not for the caller.
        self::assertSame('red', $descriptors['math.move']->parameters[1]->default);
        self::assertSame(ParameterDescriptor::INJECT_CONTEXT, $descriptors['math.update']->parameters[0]->inject);
        self::assertSame(['values'], array_column($descriptors['math.update']->getCallerParameters(), 'name'));
    }

    public function testAccessAttributes(): void
    {
        $descriptors = new MethodDescriber()->describeClass(AccountService::class);

        $describe = static fn (AccessPolicy|null $policy): array => [$policy?->public, $policy?->permissions];

        self::assertSame([false, []], $describe($descriptors['account.whoami']->access));
        self::assertSame([true, []], $describe($descriptors['account.ping']->access));
        self::assertSame([false, ['account.read', 'account.export']], $describe($descriptors['account.export']->access));
        self::assertNull(new MethodDescriber()->describeClass(MathService::class)['math.sum']->access);
    }

    public function testServers(): void
    {
        $descriptors = new MethodDescriber()->describeClass(AccountService::class);

        self::assertSame(['default', 'admin'], $descriptors['account.whoami']->servers);
        self::assertSame(['admin'], $descriptors['account.delete']->servers);

        self::assertFalse(new MethodRegistry()->addService(new AccountService(), 'default')->has('account.delete'));
        self::assertTrue(new MethodRegistry()->addService(new AccountService(), 'admin')->has('account.delete'));
        self::assertTrue(new MethodRegistry()->addService(new AccountService())->has('account.delete'));
    }

    public function testCallables(): void
    {
        $registry = new MethodRegistry()
            ->addCallable('echo', static fn (string $text): string => $text, 'Says it back.', AccessPolicy::public())
            ->addCallable('length', strlen(...));

        self::assertSame(['echo', 'length'], array_keys($registry->all()));
        self::assertSame('Says it back.', $registry->get('echo')->description);
        self::assertSame('hi', $registry->getCallable('echo')('hi'));
        self::assertSame('string', $registry->get('length')->parameters[0]->name);

        $this->expectException(MethodNotFoundException::class);
        $registry->get('missing');
    }

    public function testReservedNamesAreRefused(): void
    {
        $this->expectException(DefinitionException::class);
        $this->expectExceptionMessage('reserved by the JSON-RPC specification');

        new MethodRegistry()->addCallable('rpc.discover', static fn (): array => []);
    }

    public function testDuplicatesAreRefused(): void
    {
        $this->expectException(DefinitionException::class);
        $this->expectExceptionMessage('A method named "math.sum" is already registered.');

        new MethodRegistry()->addService(new MathService())->addCallable('math.sum', static fn (): int => 0);
    }

    public function testNonPublicMethodsAreRefused(): void
    {
        $service = new class {
            #[JsonRpcMethod]
            protected function hidden(): void
            {
            }
        };

        $this->expectException(DefinitionException::class);
        $this->expectExceptionMessage('must be a public, non-static and non-abstract method');

        new MethodDescriber()->describeClass($service::class);
    }

    public function testContradictingAccessIsRefused(): void
    {
        $service = new class {
            #[JsonRpcMethod]
            #[PublicAccess]
            #[RequiresAuthentication]
            public function confused(): void
            {
            }
        };

        $this->expectException(DefinitionException::class);
        $this->expectExceptionMessage('declared both public and restricted');

        new MethodDescriber()->describeClass($service::class);
    }

    public function testReferenceParametersAreRefused(): void
    {
        $this->expectException(DefinitionException::class);
        $this->expectExceptionMessage('passed by reference');

        new MethodRegistry()->addCallable('sort', static function (array &$items): void {
        });
    }

    public function testContainerRegistryIsLazyAndCached(): void
    {
        $container = new class implements ContainerInterface {
            public int $loaded = 0;

            public function get(string $id): object
            {
                ++$this->loaded;

                return match ($id) {
                    'app.math' => new MathService(),
                    default => throw new LogicException('Unknown service ' . $id),
                };
            }

            public function has(string $id): bool
            {
                return $id === 'app.math';
            }
        };
        $cache     = new ArrayAdapter();
        $methods   = ['math.sum' => ['app.math', MathService::class], 'math.subtract' => ['app.math', MathService::class]];

        $registry = new ContainerMethodRegistry($container, $methods, cache: $cache);

        self::assertTrue($registry->has('math.sum'));
        self::assertFalse($registry->has('math.power'), 'Only the mapped methods are exposed.');
        self::assertSame(['math.subtract', 'math.sum'], array_keys($registry->all()));
        self::assertSame(0, $container->loaded, 'Describing the methods must not instantiate the services.');
        self::assertCount(1, $cache->getValues());

        self::assertSame(3, $registry->getCallable('math.sum')(1, 2));
        self::assertSame(1, $container->loaded);

        // A second registry is served from the cache.
        $cached = new ContainerMethodRegistry($container, $methods, cache: $cache);
        self::assertSame(serialize($registry->get('math.sum')), serialize($cached->get('math.sum')));

        $this->expectException(MethodNotFoundException::class);
        $registry->getCallable('math.power');
    }
}
