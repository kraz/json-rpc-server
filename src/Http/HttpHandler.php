<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Http;

use Closure;
use Kraz\JsonRpcServer\Context;
use Kraz\JsonRpcServer\Exception\AuthenticationException;
use Kraz\JsonRpcServer\Exception\InvalidRequestException;
use Kraz\JsonRpcServer\Exception\JsonRpcException;
use Kraz\JsonRpcServer\Message\Response;
use Kraz\JsonRpcServer\Server;
use Kraz\JsonRpcServer\Smd\SmdGenerator;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\RequestHandlerInterface;

use function array_key_exists;
use function array_map;
use function implode;
use function is_string;
use function json_encode;
use function mb_strlen;
use function mb_strtolower;
use function mb_strtoupper;
use function str_contains;

use const JSON_PRESERVE_ZERO_FRACTION;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Serves a JSON-RPC server over HTTP as a PSR-15 request handler.
 *
 *  - POST <endpoint>     answers the JSON-RPC payload of the body
 *  - GET  <endpoint>?smd answers the service mapping description of the server
 *
 * A JSON-RPC answer is always sent with the status 200 — errors included, they
 * are part of the protocol — or with 204 when there is nothing to answer
 * (notifications). The exceptions are the conditions under which nothing at
 * all was called: 401 (the credentials are not valid) and 429 (rate limited).
 * Those still carry a JSON-RPC error body.
 */
final readonly class HttpHandler implements RequestHandlerInterface
{
    /** @var Closure(ServerRequestInterface): Context */
    private Closure $contextFactory;

    /**
     * @param (Closure(ServerRequestInterface): Context)|null $contextFactory describes the origin of a request; replace it to trust
     *                                                                         a proxy header for the client address, or to hand over
     *                                                                         an identity a PSR-15 middleware has established
     */
    public function __construct(
        private Server $server,
        private ResponseFactoryInterface $responseFactory,
        private StreamFactoryInterface $streamFactory,
        private HttpOptions $options = new HttpOptions(),
        private SmdGenerator $smdGenerator = new SmdGenerator(),
        Closure|null $contextFactory = null,
    ) {
        $this->contextFactory = $contextFactory ?? self::createContext(...);
    }

    public static function createContext(ServerRequestInterface $request): Context
    {
        $address = $request->getServerParams()['REMOTE_ADDR'] ?? null;

        return new Context(
            array_map(static fn (array $values): string => implode(', ', $values), $request->getHeaders()),
            is_string($address) ? $address : null,
            [Context::ATTRIBUTE_HTTP_REQUEST => $request, Context::ATTRIBUTE_HTTP_QUERY => $request->getQueryParams()],
            transport: 'http',
        );
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $method = mb_strtoupper($request->getMethod());

        if ($method === 'GET' || $method === 'HEAD') {
            if ($this->options->smd && array_key_exists('smd', $request->getQueryParams())) {
                return $this->describe($request);
            }

            return $this->error(405, new InvalidRequestException('Invalid Request: a JSON-RPC call must be sent with the POST method.'))
                ->withHeader('Allow', 'POST');
        }

        if ($method !== 'POST') {
            return $this->error(405, new InvalidRequestException('Invalid Request: a JSON-RPC call must be sent with the POST method.'))
                ->withHeader('Allow', $this->options->smd ? 'GET, POST' : 'POST');
        }

        $contentType = mb_strtolower($request->getHeaderLine('Content-Type'));
        if ($contentType !== '' && ! str_contains($contentType, 'json')) {
            return $this->error(415, new InvalidRequestException('Invalid Request: the content type must be "application/json".'));
        }

        $body  = $request->getBody();
        $limit = $this->options->maxBodySize;
        if ($limit > 0 && ($body->getSize() ?? 0) > $limit) {
            return $this->error(413, new InvalidRequestException('Invalid Request: the payload is too large.', ['maxBodySize' => $limit]));
        }

        $json = (string) $body;
        if ($limit > 0 && mb_strlen($json, '8bit') > $limit) {
            return $this->error(413, new InvalidRequestException('Invalid Request: the payload is too large.', ['maxBodySize' => $limit]));
        }

        $result = $this->server->handle($json, ($this->contextFactory)($request));

        $status = match (true) {
            $result->isRateLimited() => 429,
            $result->authenticationFailed => 401,
            $result->isEmpty() => 204,
            default => 200,
        };

        $response = $this->responseFactory->createResponse($status);
        if ($result->body !== null) {
            $response = $this->withJson($response, $result->body);
        }

        $rateLimit = $result->rateLimit;
        if ($rateLimit !== null) {
            $response = $response
                ->withHeader('X-RateLimit-Limit', (string) $rateLimit->limit)
                ->withHeader('X-RateLimit-Remaining', (string) $rateLimit->remaining);
            if (! $rateLimit->accepted) {
                $response = $response->withHeader('Retry-After', (string) $rateLimit->retryAfter);
            }
        }

        return $response;
    }

    private function describe(ServerRequestInterface $request): ResponseInterface
    {
        $target = (string) $request->getUri()->withQuery('')->withFragment('');

        try {
            $smd = $this->smdGenerator->generate($this->server, ($this->contextFactory)($request), $target);
        } catch (AuthenticationException $e) {
            return $this->error(401, $e);
        }

        return $this->withJson(
            $this->responseFactory->createResponse(200),
            json_encode($smd, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION),
        );
    }

    private function error(int $status, JsonRpcException $exception): ResponseInterface
    {
        return $this->withJson(
            $this->responseFactory->createResponse($status),
            json_encode(Response::failure(null, $exception->toError()), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        );
    }

    private function withJson(ResponseInterface $response, string $json): ResponseInterface
    {
        return $response
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Cache-Control', 'no-store')
            ->withBody($this->streamFactory->createStream($json));
    }
}
