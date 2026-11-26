<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Tests;

use ArrayObject;
use DomainException;
use Kraz\JsonRpcServer\Auth\AccessPolicy;
use Kraz\JsonRpcServer\Auth\ApiKeyAuthenticator;
use Kraz\JsonRpcServer\Auth\Identity;
use Kraz\JsonRpcServer\Context;
use Kraz\JsonRpcServer\Exception\JsonRpcException;
use Kraz\JsonRpcServer\ExceptionConverterInterface;
use Kraz\JsonRpcServer\Invocation;
use Kraz\JsonRpcServer\Message\Request;
use Kraz\JsonRpcServer\Method\MethodRegistry;
use Kraz\JsonRpcServer\Middleware\MiddlewareInterface;
use Kraz\JsonRpcServer\RateLimit\CacheRateLimiter;
use Kraz\JsonRpcServer\ResultNormalizerInterface;
use Kraz\JsonRpcServer\Server;
use Kraz\JsonRpcServer\ServerOptions;
use Kraz\JsonRpcServer\Tests\Fixtures\AccountService;
use Kraz\JsonRpcServer\Tests\Fixtures\MathService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Throwable;

use function array_keys;
use function json_decode;
use function json_encode;

use const JSON_THROW_ON_ERROR;

final class ServerTest extends TestCase
{
    private MathService $math;

    protected function setUp(): void
    {
        $this->math = new MathService();
    }

    /**
     * The examples of section 7 of the JSON-RPC 2.0 specification.
     */
    #[DataProvider('provideSpecificationExamples')]
    public function testSpecificationExamples(string $payload, string|null $expected): void
    {
        $result = $this->server()->handle($payload);

        if ($expected === null) {
            self::assertTrue($result->isEmpty());
            self::assertSame('', (string) $result);

            return;
        }

        self::assertNotNull($result->body);
        self::assertJsonStringEqualsJsonString($expected, $result->body);
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function provideSpecificationExamples(): iterable
    {
        yield 'positional parameters' => [
            '{"jsonrpc": "2.0", "method": "math.subtract", "params": [42, 23], "id": 1}',
            '{"jsonrpc": "2.0", "result": 19, "id": 1}',
        ];

        yield 'named parameters' => [
            '{"jsonrpc": "2.0", "method": "math.subtract", "params": {"subtrahend": 23, "minuend": 42}, "id": 3}',
            '{"jsonrpc": "2.0", "result": 19, "id": 3}',
        ];

        yield 'notification' => [
            '{"jsonrpc": "2.0", "method": "math.update", "params": ["1","2","3","4","5"]}',
            null,
        ];

        yield 'notification of a non-existent method' => [
            '{"jsonrpc": "2.0", "method": "foobar"}',
            null,
        ];

        yield 'non-existent method' => [
            '{"jsonrpc": "2.0", "method": "foobar", "id": "1"}',
            '{"jsonrpc": "2.0", "error": {"code": -32601, "message": "Method not found"}, "id": "1"}',
        ];

        yield 'invalid JSON' => [
            '{"jsonrpc": "2.0", "method": "foobar, "params": "bar", "baz]',
            '{"jsonrpc": "2.0", "error": {"code": -32700, "message": "Parse error"}, "id": null}',
        ];

        yield 'invalid request object' => [
            '{"jsonrpc": "2.0", "method": 1, "params": "bar"}',
            '{"jsonrpc": "2.0", "error": {"code": -32600, "message": "Invalid Request"}, "id": null}',
        ];

        yield 'batch, invalid JSON' => [
            '[{"jsonrpc": "2.0", "method": "sum", "params": [1,2,4], "id": "1"}, {"jsonrpc": "2.0", "method"]',
            '{"jsonrpc": "2.0", "error": {"code": -32700, "message": "Parse error"}, "id": null}',
        ];

        yield 'empty array' => [
            '[]',
            '{"jsonrpc": "2.0", "error": {"code": -32600, "message": "Invalid Request"}, "id": null}',
        ];

        yield 'invalid batch, but not empty' => [
            '[1]',
            '[{"jsonrpc": "2.0", "error": {"code": -32600, "message": "Invalid Request"}, "id": null}]',
        ];

        yield 'invalid batch' => [
            '[1,2,3]',
            '[
                {"jsonrpc": "2.0", "error": {"code": -32600, "message": "Invalid Request"}, "id": null},
                {"jsonrpc": "2.0", "error": {"code": -32600, "message": "Invalid Request"}, "id": null},
                {"jsonrpc": "2.0", "error": {"code": -32600, "message": "Invalid Request"}, "id": null}
            ]',
        ];

        yield 'batch' => [
            '[
                {"jsonrpc": "2.0", "method": "math.sum", "params": [1,2,4], "id": "1"},
                {"jsonrpc": "2.0", "method": "math.update", "params": ["7"]},
                {"jsonrpc": "2.0", "method": "math.subtract", "params": [42,23], "id": "2"},
                {"foo": "boo"},
                {"jsonrpc": "2.0", "method": "foo.get", "params": {"name": "myself"}, "id": "5"},
                {"jsonrpc": "2.0", "method": "math.power", "id": "9", "params": [3]}
            ]',
            '[
                {"jsonrpc": "2.0", "result": 7, "id": "1"},
                {"jsonrpc": "2.0", "result": 19, "id": "2"},
                {"jsonrpc": "2.0", "error": {"code": -32600, "message": "Invalid Request"}, "id": null},
                {"jsonrpc": "2.0", "error": {"code": -32601, "message": "Method not found"}, "id": "5"},
                {"jsonrpc": "2.0", "result": 9, "id": "9"}
            ]',
        ];

        yield 'batch of notifications' => [
            '[{"jsonrpc": "2.0", "method": "math.update", "params": ["1"]}, {"jsonrpc": "2.0", "method": "math.update", "params": ["2"]}]',
            null,
        ];
    }

    #[DataProvider('provideInvalidRequests')]
    public function testInvalidRequests(string $payload, mixed $expectedId = null): void
    {
        $response = $this->decode($this->server()->handle($payload)->body);

        self::assertSame(-32600, $response['error']['code']);
        self::assertSame($expectedId, $response['id']);
    }

    /** @return iterable<string, array{0: string, 1?: mixed}> */
    public static function provideInvalidRequests(): iterable
    {
        yield 'a scalar' => ['"math.sum"'];
        yield 'missing version' => ['{"method": "math.sum", "id": 7}', 7];
        yield 'wrong version' => ['{"jsonrpc": "1.0", "method": "math.sum", "id": "a"}', 'a'];
        yield 'numeric version' => ['{"jsonrpc": 2.0, "method": "math.sum", "id": 1}', 1];
        yield 'missing method' => ['{"jsonrpc": "2.0", "id": 1}', 1];
        yield 'empty method' => ['{"jsonrpc": "2.0", "method": "", "id": 1}', 1];
        yield 'scalar params' => ['{"jsonrpc": "2.0", "method": "math.sum", "params": 5, "id": 1}', 1];
        yield 'null params' => ['{"jsonrpc": "2.0", "method": "math.sum", "params": null, "id": 1}', 1];
        yield 'structured id' => ['{"jsonrpc": "2.0", "method": "math.sum", "id": [1]}'];
        yield 'boolean id' => ['{"jsonrpc": "2.0", "method": "math.sum", "id": true}'];
    }

    public function testNotificationsAreExecutedButNeverAnswered(): void
    {
        $result = $this->server()->handle('{"jsonrpc": "2.0", "method": "math.update", "params": ["a", "b"]}', new Context(transport: 'cli'));

        self::assertTrue($result->isEmpty());
        self::assertSame(['cli:a,b'], $this->math->log);

        // Not even when they fail.
        self::assertTrue($this->server()->handle('{"jsonrpc": "2.0", "method": "math.subtract", "params": ["x"]}')->isEmpty());
        self::assertTrue($this->server()->handle('{"jsonrpc": "2.0", "method": "math.fail"}')->isEmpty());
    }

    public function testANullIdIsAnIdAndIsAnswered(): void
    {
        $response = $this->decode($this->server()->handle('{"jsonrpc": "2.0", "method": "math.sum", "params": [1, 2], "id": null}')->body);

        self::assertSame(['jsonrpc' => '2.0', 'result' => 3, 'id' => null], $response);
    }

    public function testVoidMethodsAnswerNull(): void
    {
        $body = $this->server()->handle('{"jsonrpc": "2.0", "method": "math.update", "id": 1}')->body;

        self::assertSame('{"jsonrpc":"2.0","result":null,"id":1}', $body);
    }

    public function testFloatsKeepTheirFraction(): void
    {
        $body = $this->server()->handle('{"jsonrpc": "2.0", "method": "math.divide", "params": [4, 2], "id": 1}')->body;

        self::assertSame('{"jsonrpc":"2.0","result":2.0,"id":1}', $body);
    }

    public function testApplicationErrorsReachTheCaller(): void
    {
        $response = $this->decode($this->server()->handle('{"jsonrpc": "2.0", "method": "math.divide", "params": [4, 0], "id": 1}')->body);

        self::assertSame(['code' => 1001, 'message' => 'Division by zero', 'data' => ['dividend' => 4.0]], $response['error']);
    }

    public function testUnexpectedExceptionsAreHidden(): void
    {
        $body = $this->server()->handle('{"jsonrpc": "2.0", "method": "math.fail", "id": 1}')->body;

        self::assertSame('{"jsonrpc":"2.0","error":{"code":-32603,"message":"Internal error"},"id":1}', $body);
    }

    public function testUnexpectedExceptionsAreExposedInDebugMode(): void
    {
        $server   = $this->server(new ServerOptions(debug: true));
        $response = $this->decode($server->handle('{"jsonrpc": "2.0", "method": "math.fail", "id": 1}')->body);

        self::assertSame(-32603, $response['error']['code']);
        self::assertSame(DomainException::class, $response['error']['data']['exception']);
        self::assertSame('The secret reason', $response['error']['data']['message']);
    }

    public function testExceptionConverters(): void
    {
        $converter = new class implements ExceptionConverterInterface {
            public function convert(Throwable $exception, Request $request, Context $context): JsonRpcException|null
            {
                return $exception instanceof DomainException ? new JsonRpcException('Domain rule: ' . $exception->getMessage(), 2000) : null;
            }
        };
        $server    = new Server($this->registry(), exceptionConverters: [$converter]);
        $response  = $this->decode($server->handle('{"jsonrpc": "2.0", "method": "math.fail", "id": 1}')->body);

        self::assertSame(['code' => 2000, 'message' => 'Domain rule: The secret reason'], $response['error']);
    }

    public function testAnUnserializableResultFailsItsCallOnly(): void
    {
        $body = $this->server()->handle('[{"jsonrpc": "2.0", "method": "math.resource", "id": 1}, {"jsonrpc": "2.0", "method": "math.sum", "params": [1], "id": 2}]')->body;

        self::assertSame('[{"jsonrpc":"2.0","error":{"code":-32603,"message":"Internal error"},"id":1},{"jsonrpc":"2.0","result":1,"id":2}]', $body);
    }

    public function testBatchSizeLimit(): void
    {
        $server = $this->server(new ServerOptions(maxBatchSize: 2));
        $call   = '{"jsonrpc": "2.0", "method": "math.sum", "params": [1], "id": 1}';

        self::assertCount(2, $server->handle('[' . $call . ',' . $call . ']')->responses);

        $response = $this->decode($server->handle('[' . $call . ',' . $call . ',' . $call . ']')->body);
        self::assertSame(-32600, $response['error']['code']);
        self::assertSame(['maxBatchSize' => 2], $response['error']['data']);
    }

    public function testMiddlewareWrapsTheCallsInOrder(): void
    {
        $trace = new ArrayObject();
        $layer = static fn (string $name): MiddlewareInterface => new class ($name, $trace) implements MiddlewareInterface {
            /** @param ArrayObject<int, string> $trace */
            public function __construct(private readonly string $name, private readonly ArrayObject $trace)
            {
            }

            public function process(Invocation $invocation, callable $next): mixed
            {
                $this->trace[] = $this->name . ' before ' . $invocation->method->name;
                $result        = $next($invocation);
                $this->trace[] = $this->name . ' after';

                return $this->name === 'outer' ? $result * 10 : $result;
            }
        };

        $server   = new Server($this->registry(), middleware: [$layer('outer'), $layer('inner')]);
        $response = $this->decode($server->handle('{"jsonrpc": "2.0", "method": "math.sum", "params": [1, 2], "id": 1}')->body);

        self::assertSame(30, $response['result']);
        self::assertSame(['outer before math.sum', 'inner before math.sum', 'inner after', 'outer after'], $trace->getArrayCopy());
    }

    public function testResultNormalizer(): void
    {
        $normalizer = new class implements ResultNormalizerInterface {
            public function normalize(mixed $result, Invocation $invocation): mixed
            {
                return ['value' => $result];
            }
        };
        $server     = new Server($this->registry(), resultNormalizer: $normalizer);

        self::assertSame('{"jsonrpc":"2.0","result":{"value":3},"id":1}', $server->handle('{"jsonrpc": "2.0", "method": "math.sum", "params": [1, 2], "id": 1}')->body);
    }

    public function testWithoutAnAuthenticatorEveryUnrestrictedMethodIsPublic(): void
    {
        $server = $this->server();

        self::assertSame(3, $this->call($server, 'math.sum', [1, 2])['result']);
        self::assertSame('pong', $this->call($server, 'account.ping')['result']);
        // ... but a method which asks for an authenticated caller still does.
        self::assertSame(-32001, $this->call($server, 'account.whoami')['error']['code']);
    }

    public function testAuthenticationAndAuthorization(): void
    {
        $server    = $this->securedServer();
        $anonymous = new Context();
        $reader    = new Context(['X-API-Key' => 'reader-key']);
        $admin     = new Context(['Authorization' => 'Bearer admin-key']);

        // With an authenticator, a method is for authenticated callers unless it says otherwise.
        self::assertSame(['code' => -32001, 'message' => 'Authentication required'], $this->call($server, 'math.sum', [1], $anonymous)['error']);
        self::assertSame(1, $this->call($server, 'math.sum', [1], $reader)['result']);

        self::assertSame('pong', $this->call($server, 'account.ping', [], $anonymous)['result']);
        self::assertSame('pong reader', $this->call($server, 'account.ping', [], $reader)['result']);
        self::assertSame('admin', $this->call($server, 'account.whoami', [], $admin)['result']);

        // Every listed permission is required.
        self::assertSame(['code' => -32003, 'message' => 'Access denied'], $this->call($server, 'account.export', [], $reader)['error']);
        self::assertSame([], $this->call($server, 'account.export', [], $admin)['result']);
    }

    public function testAccessIsDecidedPerCallOfABatch(): void
    {
        $result = $this->securedServer()->handle(
            '[{"jsonrpc": "2.0", "method": "account.ping", "id": 1}, {"jsonrpc": "2.0", "method": "account.whoami", "id": 2}]',
        );

        $responses = $this->decode($result->body);
        self::assertSame('pong', $responses[0]['result']);
        self::assertSame(-32001, $responses[1]['error']['code']);
        self::assertFalse($result->authenticationFailed);
    }

    public function testInvalidCredentialsFailTheWholePayload(): void
    {
        $math   = $this->math;
        $result = $this->securedServer()->handle(
            '[{"jsonrpc": "2.0", "method": "account.ping", "id": 1}, {"jsonrpc": "2.0", "method": "math.update", "params": ["x"]}]',
            new Context(['X-API-Key' => 'wrong']),
        );

        self::assertTrue($result->authenticationFailed);
        self::assertSame('[{"jsonrpc":"2.0","error":{"code":-32001,"message":"Invalid API key"},"id":1}]', $result->body);
        self::assertSame([], $math->log);
    }

    public function testAnApiKeyInTheQueryStringIsAcceptedOnlyWhenAskedFor(): void
    {
        $identities = ['legacy-key' => new Identity('legacy'), 'other-key' => new Identity('other')];
        $inQuery    = new Context(attributes: [Context::ATTRIBUTE_HTTP_QUERY => ['key' => 'legacy-key']]);

        // Off by default: the caller stays anonymous.
        $server = new Server($this->registry(), authenticator: new ApiKeyAuthenticator($identities));
        self::assertSame(-32001, $this->call($server, 'account.whoami', [], $inQuery)['error']['code']);

        $server = new Server($this->registry(), authenticator: new ApiKeyAuthenticator($identities, queryParameter: 'key'));
        self::assertSame('legacy', $this->call($server, 'account.whoami', [], $inQuery)['result']);

        // A header wins over the query string.
        $both = new Context(['X-API-Key' => 'other-key'], attributes: [Context::ATTRIBUTE_HTTP_QUERY => ['key' => 'legacy-key']]);
        self::assertSame('other', $this->call($server, 'account.whoami', [], $both)['result']);

        // A wrong key is a failed authentication, anything which is not a string is no key at all.
        $wrong = new Context(attributes: [Context::ATTRIBUTE_HTTP_QUERY => ['key' => 'nope']]);
        self::assertTrue($server->handle('{"jsonrpc": "2.0", "method": "account.ping", "id": 1}', $wrong)->authenticationFailed);
        $array = new Context(attributes: [Context::ATTRIBUTE_HTTP_QUERY => ['key' => ['legacy-key']]]);
        self::assertSame('pong', $this->call($server, 'account.ping', [], $array)['result']);
    }

    public function testAnIdentityOfTheTransportIsTrusted(): void
    {
        $context = new Context(identity: new Identity('from-the-framework'));

        self::assertSame('from-the-framework', $this->call($this->securedServer(), 'account.whoami', [], $context)['result']);
    }

    public function testDefaultAccessOption(): void
    {
        $server = new Server(
            $this->registry(),
            new ServerOptions(defaultAccess: AccessPolicy::public()),
            new ApiKeyAuthenticator(['reader-key' => new Identity('reader')]),
        );

        self::assertSame(1, $this->call($server, 'math.sum', [1])['result']);
        self::assertSame(-32001, $this->call($server, 'account.whoami')['error']['code']);
    }

    public function testAccessibleMethods(): void
    {
        $server = $this->securedServer();

        self::assertSame(['account.ping'], array_keys($server->getAccessibleMethods(new Context())));
        self::assertNotContains('account.export', array_keys($server->getAccessibleMethods(new Context(['X-API-Key' => 'reader-key']))));
        self::assertContains('account.export', array_keys($server->getAccessibleMethods(new Context(['X-API-Key' => 'admin-key']))));
    }

    public function testRateLimiting(): void
    {
        $now     = 1_000_000_040;
        $limiter = new CacheRateLimiter(new ArrayAdapter(), limit: 3, interval: 60, clock: static function () use (&$now): int {
            return $now;
        });
        $server  = new Server($this->registry(), rateLimiter: $limiter);
        $call    = '{"jsonrpc": "2.0", "method": "math.update", "params": ["x"], "id": 1}';
        $alice   = new Context(clientAddress: '10.0.0.1');

        $result = $server->handle('[' . $call . ',' . $call . ']', $alice);
        self::assertFalse($result->isRateLimited());
        self::assertSame(1, $result->rateLimit?->remaining);

        // Two more calls do not fit in the budget of three: none of them is made.
        $result = $server->handle('[' . $call . ',' . $call . ']', $alice);
        self::assertTrue($result->isRateLimited());
        self::assertSame(40, $result->rateLimit?->retryAfter);
        $responses = $this->decode($result->body);
        self::assertSame(['code' => -32029, 'message' => 'Rate limit exceeded', 'data' => ['retryAfter' => 40]], $responses[0]['error']);
        self::assertCount(2, $this->math->log);

        // Another caller has a budget of its own, and the window moves on.
        self::assertFalse($server->handle($call, new Context(clientAddress: '10.0.0.2'))->isRateLimited());
        $now += 40;
        self::assertFalse($server->handle('[' . $call . ',' . $call . ']', $alice)->isRateLimited());
    }

    private function registry(): MethodRegistry
    {
        return new MethodRegistry()->addService($this->math)->addService(new AccountService(), 'default');
    }

    private function server(ServerOptions $options = new ServerOptions()): Server
    {
        return new Server($this->registry(), $options);
    }

    private function securedServer(): Server
    {
        return new Server($this->registry(), authenticator: new ApiKeyAuthenticator([
            'reader-key' => new Identity('reader', ['account.read']),
            'admin-key' => new Identity('admin', ['account.read', 'account.export']),
        ]));
    }

    /**
     * @param array<array-key, mixed> $params
     *
     * @return array<string, mixed>
     */
    private function call(Server $server, string $method, array $params = [], Context|null $context = null): array
    {
        $payload = json_encode(['jsonrpc' => '2.0', 'method' => $method, 'params' => $params, 'id' => 1], JSON_THROW_ON_ERROR);

        return $this->decode($server->handle($payload, $context)->body);
    }

    /** @return array<array-key, mixed> */
    private function decode(string|null $json): array
    {
        self::assertNotNull($json);

        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }
}
