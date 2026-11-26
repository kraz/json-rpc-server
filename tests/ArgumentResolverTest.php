<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Tests;

use Kraz\JsonRpcServer\Context;
use Kraz\JsonRpcServer\Exception\InvalidParamsException;
use Kraz\JsonRpcServer\Invocation;
use Kraz\JsonRpcServer\Message\Request;
use Kraz\JsonRpcServer\Method\MethodDescriber;
use Kraz\JsonRpcServer\Params\ArgumentResolver;
use Kraz\JsonRpcServer\Tests\Fixtures\Color;
use Kraz\JsonRpcServer\Tests\Fixtures\MathService;
use Kraz\JsonRpcServer\Tests\Fixtures\Point;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function array_is_list;

final class ArgumentResolverTest extends TestCase
{
    public function testPositionalAndNamedParametersGiveTheSameCall(): void
    {
        self::assertSame(-9, $this->invoke('math.power', [3, 2, true]));
        self::assertSame(-9, $this->invoke('math.power', ['negate' => true, 'exponent' => 2, 'base' => 3]));
    }

    public function testALeftOutOptionalParameterKeepsItsDefault(): void
    {
        self::assertSame(9, $this->invoke('math.power', [3]));
        // "exponent" is skipped: what follows it is passed by name.
        self::assertSame(-9, $this->invoke('math.power', ['base' => 3, 'negate' => true]));
    }

    public function testVariadicParameters(): void
    {
        self::assertSame(0, $this->invoke('math.sum', []));
        self::assertSame(6.5, $this->invoke('math.sum', [1, 2, 3.5]));
        self::assertSame(3, $this->invoke('math.sum', ['numbers' => [1, 2]]));
    }

    public function testObjectsEnumsAndDates(): void
    {
        $result = $this->invoke('math.move', [
            'point' => ['x' => 1, 'color' => 'green', 'label' => 'A'],
            'at' => '2026-11-26T10:00:00+02:00',
        ]);

        self::assertSame(['x' => 2, 'y' => 0, 'label' => 'A', 'pointColor' => 'green', 'color' => 'red', 'at' => '2026-11-26'], $result);
    }

    public function testResolvedArgumentsAreTyped(): void
    {
        $arguments = $this->resolve('math.move', [['x' => 1], 'green']);

        self::assertInstanceOf(Point::class, $arguments[0]);
        self::assertSame(Color::Green, $arguments[1]);
    }

    /** @param array<array-key, mixed> $params */
    #[DataProvider('provideInvalidParams')]
    public function testInvalidParams(string $method, array $params, string $message, string|null $parameter = null): void
    {
        try {
            $this->resolve($method, $params);
            self::fail('The parameters were accepted.');
        } catch (InvalidParamsException $e) {
            self::assertSame(-32602, $e->getCode());
            self::assertSame('Invalid params: ' . $message, $e->getMessage());
            if ($parameter !== null) {
                self::assertSame($parameter, $e->getData()['parameter']);
            }
        }
    }

    /** @return iterable<string, array{0: string, 1: array<array-key, mixed>, 2: string, 3?: string}> */
    public static function provideInvalidParams(): iterable
    {
        yield 'missing positional' => ['math.subtract', [1], 'the parameter "subtrahend" is required.', 'subtrahend'];
        yield 'missing named' => ['math.subtract', ['subtrahend' => 1], 'the parameter "minuend" is required.', 'minuend'];
        yield 'too many' => ['math.subtract', [1, 2, 3], 'too many parameters, the method accepts 2.'];
        yield 'unknown name' => ['math.subtract', ['minuend' => 1, 'subtrahend' => 2, 'extra' => 3], 'unknown parameter "extra".', 'extra'];
        yield 'a string is not an integer' => ['math.subtract', ['42', 23], '"minuend" must be of type integer, string given.', 'minuend'];
        yield 'a float is not an integer' => ['math.subtract', [1.5, 23], '"minuend" must be of type integer, number given.'];
        yield 'null is not an integer' => ['math.subtract', [null, 23], '"minuend" must be of type integer, null given.'];
        yield 'an integer is not a boolean' => ['math.power', [1, 2, 1], '"negate" must be of type boolean, integer given.'];
        yield 'union' => ['math.sum', [1, 'two'], '"numbers[1]" must be of type integer|number, string given.', 'numbers[1]'];
        yield 'variadic by name must be a list' => ['math.sum', ['numbers' => 5], 'the parameter "numbers" must be an array.'];
        yield 'object from a list' => ['math.move', [[1, 2]], '"point" must be of type object, array given.'];
        yield 'object member type' => ['math.move', [['x' => 'one']], '"point.x" must be of type integer, string given.', 'point.x'];
        yield 'object member missing' => ['math.move', [['y' => 1]], '"point.x" is required.', 'point.x'];
        yield 'object member unknown' => ['math.move', [['x' => 1, 'z' => 1]], 'unknown member "point.z".', 'point.z'];
        yield 'enum value' => ['math.move', [['x' => 1], 'blue'], '"color" must be one of ["red","green"].', 'color'];
        yield 'nested enum value' => ['math.move', [['x' => 1, 'color' => 'blue']], '"point.color" must be one of ["red","green"].'];
        yield 'date' => ['math.move', [['x' => 1], 'red', 'not a date'], '"at" must be a date and time string (ISO 8601).', 'at'];
    }

    /**
     * @param array<array-key, mixed> $params
     *
     * @return array<int|string, mixed>
     */
    private function resolve(string $method, array $params): array
    {
        $descriptor = new MethodDescriber()->describeClass(MathService::class)[$method];
        $request    = new Request($method, $params, 1, namedParams: $params !== [] && ! array_is_list($params));

        return new ArgumentResolver()->resolve(new Invocation($request, $descriptor, new Context()));
    }

    /** @param array<array-key, mixed> $params */
    private function invoke(string $method, array $params): mixed
    {
        $descriptor = new MethodDescriber()->describeClass(MathService::class)[$method];

        $callable = [new MathService(), $descriptor->methodName];
        self::assertIsCallable($callable);

        return $callable(...$this->resolve($method, $params));
    }
}
