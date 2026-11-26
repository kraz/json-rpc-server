<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Tests;

use Kraz\JsonRpcServer\Auth\ApiKeyAuthenticator;
use Kraz\JsonRpcServer\Auth\Identity;
use Kraz\JsonRpcServer\Context;
use Kraz\JsonRpcServer\Exception\AuthenticationException;
use Kraz\JsonRpcServer\Method\MethodRegistry;
use Kraz\JsonRpcServer\Server;
use Kraz\JsonRpcServer\ServerOptions;
use Kraz\JsonRpcServer\Smd\SmdGenerator;
use Kraz\JsonRpcServer\Tests\Fixtures\AccountService;
use Kraz\JsonRpcServer\Tests\Fixtures\MathService;
use PHPUnit\Framework\TestCase;

use function array_column;
use function array_keys;
use function json_encode;

use const JSON_THROW_ON_ERROR;

final class SmdGeneratorTest extends TestCase
{
    public function testEnvelope(): void
    {
        $server = new Server(new MethodRegistry()->addService(new MathService()), new ServerOptions(description: 'Demo'));
        $smd    = new SmdGenerator()->generate($server, new Context(), 'https://example.com/rpc');

        self::assertSame('POST', $smd['transport']);
        self::assertSame('JSON-RPC-2.0', $smd['envelope']);
        self::assertSame('application/json', $smd['contentType']);
        self::assertSame('2.0', $smd['SMDVersion']);
        self::assertSame('https://example.com/rpc', $smd['target']);
        self::assertSame('Demo', $smd['description']);
        self::assertSame(
            ['math.divide', 'math.fail', 'math.move', 'math.power', 'math.resource', 'math.subtract', 'math.sum', 'math.update'],
            array_keys($smd['services']),
        );
    }

    public function testServices(): void
    {
        $server   = new Server(new MethodRegistry()->addService(new MathService()));
        $services = new SmdGenerator()->generate($server, new Context(), '/rpc')['services'];

        self::assertSame([
            'description' => 'Subtracts one number from another.',
            'parameters' => [
                ['name' => 'minuend', 'type' => 'integer', 'description' => 'the number to subtract from'],
                ['name' => 'subtrahend', 'type' => 'integer', 'description' => 'the number to subtract'],
            ],
            'returns' => ['type' => 'integer', 'description' => 'the difference'],
        ], $services['math.subtract']);

        self::assertSame([
            ['name' => 'base', 'type' => 'integer'],
            ['name' => 'exponent', 'type' => 'integer', 'optional' => true, 'default' => 2],
            ['name' => 'negate', 'type' => 'boolean', 'optional' => true, 'default' => false],
        ], $services['math.power']['parameters']);

        self::assertSame([
            ['name' => 'numbers', 'type' => 'array', 'items' => ['type' => ['integer', 'number']], 'optional' => true],
        ], $services['math.sum']['parameters']);
        self::assertSame(['type' => ['integer', 'number']], $services['math.sum']['returns']);

        // The injected context is not a parameter of the caller.
        self::assertSame(['values'], array_column($services['math.update']['parameters'], 'name'));
        self::assertSame(['type' => 'null'], $services['math.update']['returns']);

        self::assertSame([
            [
                'name' => 'point',
                'type' => 'object',
                'properties' => [
                    'x' => ['type' => 'integer'],
                    'y' => ['type' => 'integer', 'optional' => true],
                    'color' => ['type' => ['string', 'null'], 'enum' => ['red', 'green'], 'optional' => true],
                ],
            ],
            ['name' => 'color', 'type' => 'string', 'enum' => ['red', 'green'], 'optional' => true, 'default' => 'red'],
            ['name' => 'at', 'type' => ['string', 'null'], 'format' => 'date-time', 'optional' => true, 'default' => null],
        ], $services['math.move']['parameters']);
        self::assertSame(['type' => 'any'], $services['math.resource']['returns']);
    }

    public function testOnlyTheMethodsTheCallerMayCallAreListed(): void
    {
        $server    = new Server(
            new MethodRegistry()->addService(new AccountService()),
            authenticator: new ApiKeyAuthenticator(['reader-key' => new Identity('reader', ['account.read'])]),
        );
        $generator = new SmdGenerator();

        self::assertSame(['account.ping'], array_keys($generator->generate($server, new Context(), '/rpc')['services']));
        self::assertSame(
            ['account.ping', 'account.whoami'],
            array_keys($generator->generate($server, new Context(['X-API-Key' => 'reader-key']), '/rpc')['services']),
        );

        $this->expectException(AuthenticationException::class);
        $generator->generate($server, new Context(['X-API-Key' => 'wrong']), '/rpc');
    }

    public function testAnEmptyServiceMapIsAnObject(): void
    {
        $smd = new SmdGenerator()->generate(new Server(new MethodRegistry()), new Context(), '/rpc');

        self::assertStringContainsString('"services":{}', json_encode($smd, JSON_THROW_ON_ERROR));
    }
}
