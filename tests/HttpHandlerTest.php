<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Tests;

use Kraz\JsonRpcServer\Auth\ApiKeyAuthenticator;
use Kraz\JsonRpcServer\Auth\Identity;
use Kraz\JsonRpcServer\Context;
use Kraz\JsonRpcServer\Http\HttpHandler;
use Kraz\JsonRpcServer\Http\HttpOptions;
use Kraz\JsonRpcServer\Method\MethodRegistry;
use Kraz\JsonRpcServer\RateLimit\CacheRateLimiter;
use Kraz\JsonRpcServer\Server;
use Kraz\JsonRpcServer\Tests\Fixtures\AccountService;
use Kraz\JsonRpcServer\Tests\Fixtures\MathService;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

use function json_decode;

use const JSON_THROW_ON_ERROR;

final class HttpHandlerTest extends TestCase
{
    private const string CALL = '{"jsonrpc": "2.0", "method": "math.sum", "params": [1, 2], "id": 1}';

    public function testCall(): void
    {
        $response = $this->post(self::CALL);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame('{"jsonrpc":"2.0","result":3,"id":1}', (string) $response->getBody());
    }

    public function testErrorsOfTheProtocolAreAnsweredWith200(): void
    {
        $response = $this->post('{nope');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{"jsonrpc":"2.0","error":{"code":-32700,"message":"Parse error"},"id":null}', (string) $response->getBody());
    }

    public function testNotificationsAreAnsweredWithNoContent(): void
    {
        $response = $this->post('{"jsonrpc": "2.0", "method": "math.update", "params": ["x"]}');

        self::assertSame(204, $response->getStatusCode());
        self::assertSame('', (string) $response->getBody());
    }

    public function testTheContextDescribesTheRequest(): void
    {
        $registry = new MethodRegistry()->addCallable('inspect', static fn (Context $context): array => [
            'transport' => $context->transport,
            'client' => $context->clientAddress,
            'agent' => $context->getHeader('user-agent'),
            'request' => $context->getAttribute(Context::ATTRIBUTE_HTTP_REQUEST)::class,
        ]);
        $request  = new ServerRequest('POST', 'https://example.com/rpc', ['User-Agent' => 'test'], '{"jsonrpc": "2.0", "method": "inspect", "id": 1}', '1.1', ['REMOTE_ADDR' => '10.1.2.3']);

        $response = $this->handler(new Server($registry))->handle($request);

        self::assertSame(
            ['transport' => 'http', 'client' => '10.1.2.3', 'agent' => 'test', 'request' => ServerRequest::class],
            json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR)['result'],
        );
    }

    public function testOnlyPostCarriesCalls(): void
    {
        $handler = $this->handler();

        foreach (['GET', 'PUT', 'DELETE'] as $method) {
            $response = $handler->handle(new ServerRequest($method, 'https://example.com/rpc'));
            self::assertSame(405, $response->getStatusCode());
            self::assertStringContainsString('POST', $response->getHeaderLine('Allow'));
            self::assertStringContainsString('"code":-32600', (string) $response->getBody());
        }
    }

    public function testContentTypeAndBodySizeAreChecked(): void
    {
        self::assertSame(415, $this->post(self::CALL, ['Content-Type' => 'text/xml'])->getStatusCode());
        self::assertSame(200, $this->post(self::CALL, ['Content-Type' => 'application/json; charset=utf-8'])->getStatusCode());
        self::assertSame(200, $this->post(self::CALL, ['Content-Type' => 'application/json-rpc'])->getStatusCode());

        $handler  = $this->handler(options: new HttpOptions(maxBodySize: 20));
        $response = $handler->handle(new ServerRequest('POST', 'https://example.com/rpc', [], self::CALL));
        self::assertSame(413, $response->getStatusCode());
    }

    public function testServiceMappingDescription(): void
    {
        $response = $this->handler()->handle(new ServerRequest('GET', 'https://example.com/rpc?smd')->withQueryParams(['smd' => '']));
        $smd      = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        self::assertSame('https://example.com/rpc', $smd['target']);
        self::assertSame('2.0', $smd['SMDVersion']);
        self::assertArrayHasKey('math.sum', $smd['services']);
    }

    public function testServiceMappingDescriptionCanBeTurnedOff(): void
    {
        $handler  = $this->handler(options: new HttpOptions(smd: false));
        $response = $handler->handle(new ServerRequest('GET', 'https://example.com/rpc?smd')->withQueryParams(['smd' => '']));

        self::assertSame(405, $response->getStatusCode());
    }

    public function testInvalidCredentialsAreAnsweredWith401(): void
    {
        $server  = new Server(
            new MethodRegistry()->addService(new AccountService()),
            authenticator: new ApiKeyAuthenticator(['good' => new Identity('client')]),
        );
        $handler = $this->handler($server);
        $call    = '{"jsonrpc": "2.0", "method": "account.whoami", "id": 1}';

        $response = $handler->handle(new ServerRequest('POST', '/rpc', ['X-API-Key' => 'bad'], $call));
        self::assertSame(401, $response->getStatusCode());
        self::assertStringContainsString('"code":-32001', (string) $response->getBody());

        $response = $handler->handle(new ServerRequest('GET', '/rpc?smd', ['X-API-Key' => 'bad'])->withQueryParams(['smd' => '']));
        self::assertSame(401, $response->getStatusCode());

        // No credentials at all is not a failed authentication: the call itself is refused.
        $response = $handler->handle(new ServerRequest('POST', '/rpc', [], $call));
        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('"code":-32001', (string) $response->getBody());

        $response = $handler->handle(new ServerRequest('POST', '/rpc', ['X-API-Key' => 'good'], $call));
        self::assertSame('{"jsonrpc":"2.0","result":"client","id":1}', (string) $response->getBody());
    }

    public function testAnApiKeyInTheQueryString(): void
    {
        $server  = new Server(
            new MethodRegistry()->addService(new AccountService()),
            authenticator: new ApiKeyAuthenticator(['good' => new Identity('legacy')], queryParameter: 'key'),
        );
        $handler = $this->handler($server);
        $call    = '{"jsonrpc": "2.0", "method": "account.whoami", "id": 1}';

        $response = $handler->handle(new ServerRequest('POST', 'https://example.com/rpc?key=good', [], $call)->withQueryParams(['key' => 'good']));
        self::assertSame('{"jsonrpc":"2.0","result":"legacy","id":1}', (string) $response->getBody());

        $response = $handler->handle(new ServerRequest('POST', 'https://example.com/rpc?key=bad', [], $call)->withQueryParams(['key' => 'bad']));
        self::assertSame(401, $response->getStatusCode());

        // The description is the one of the caller, and its target never carries the key.
        $response = $handler->handle(new ServerRequest('GET', 'https://example.com/rpc?smd&key=good')->withQueryParams(['smd' => '', 'key' => 'good']));
        $smd      = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('https://example.com/rpc', $smd['target']);
        self::assertArrayHasKey('account.whoami', $smd['services']);
    }

    public function testRateLimitedRequestsAreAnsweredWith429(): void
    {
        $server  = new Server(
            new MethodRegistry()->addService(new MathService()),
            rateLimiter: new CacheRateLimiter(new ArrayAdapter(), limit: 1, interval: 60, clock: static fn (): int => 600),
        );
        $handler = $this->handler($server);
        $request = new ServerRequest('POST', '/rpc', [], self::CALL);

        $response = $handler->handle($request);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('1', $response->getHeaderLine('X-RateLimit-Limit'));
        self::assertSame('0', $response->getHeaderLine('X-RateLimit-Remaining'));
        self::assertFalse($response->hasHeader('Retry-After'));

        $response = $handler->handle($request);
        self::assertSame(429, $response->getStatusCode());
        self::assertSame('60', $response->getHeaderLine('Retry-After'));
        self::assertStringContainsString('"code":-32029', (string) $response->getBody());
    }

    private function handler(Server|null $server = null, HttpOptions $options = new HttpOptions()): HttpHandler
    {
        $factory = new Psr17Factory();

        return new HttpHandler($server ?? new Server(new MethodRegistry()->addService(new MathService())), $factory, $factory, $options);
    }

    /** @param array<string, string> $headers */
    private function post(string $body, array $headers = ['Content-Type' => 'application/json']): ResponseInterface
    {
        return $this->handler()->handle(new ServerRequest('POST', 'https://example.com/rpc', $headers, $body));
    }
}
