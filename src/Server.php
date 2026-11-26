<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer;

use Closure;
use JsonException;
use Kraz\JsonRpcServer\Auth\AccessPolicy;
use Kraz\JsonRpcServer\Auth\AuthenticatorInterface;
use Kraz\JsonRpcServer\Auth\AuthorizationCheckerInterface;
use Kraz\JsonRpcServer\Auth\IdentityAuthorizationChecker;
use Kraz\JsonRpcServer\Exception\AccessDeniedException;
use Kraz\JsonRpcServer\Exception\AuthenticationException;
use Kraz\JsonRpcServer\Exception\InternalErrorException;
use Kraz\JsonRpcServer\Exception\JsonRpcException;
use Kraz\JsonRpcServer\Exception\RateLimitExceededException;
use Kraz\JsonRpcServer\Message\Request;
use Kraz\JsonRpcServer\Message\Response;
use Kraz\JsonRpcServer\Method\MethodDescriptor;
use Kraz\JsonRpcServer\Method\MethodRegistryInterface;
use Kraz\JsonRpcServer\Middleware\MiddlewareInterface;
use Kraz\JsonRpcServer\Params\ArgumentResolver;
use Kraz\JsonRpcServer\Params\ArgumentResolverInterface;
use Kraz\JsonRpcServer\Protocol\MessageParser;
use Kraz\JsonRpcServer\RateLimit\RateLimiterInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Throwable;

use function array_filter;
use function array_reverse;
use function count;
use function explode;
use function hrtime;
use function implode;
use function iterator_to_array;
use function json_encode;
use function max;
use function round;

use const JSON_PRESERVE_ZERO_FRACTION;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * A JSON-RPC 2.0 server: give it a JSON payload, get the JSON answer.
 *
 * It knows nothing about the transport. Whatever received the payload
 * describes its origin in a {@see Context} and sends the body of the
 * {@see ServerResult} back, if there is one.
 */
final class Server
{
    private const int JSON_FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION;

    private readonly MessageParser $parser;
    private readonly AuthorizationCheckerInterface $authorizationChecker;
    private readonly ArgumentResolverInterface $argumentResolver;
    private readonly LoggerInterface $logger;

    /** @var list<ExceptionConverterInterface> */
    private readonly array $exceptionConverters;

    /** @var Closure(Invocation): mixed */
    private readonly Closure $pipeline;

    /**
     * @param iterable<MiddlewareInterface>         $middleware          wrapped around every call, the first one outermost
     * @param iterable<ExceptionConverterInterface> $exceptionConverters asked in turn about every exception which is not a JSON-RPC one
     */
    public function __construct(
        private readonly MethodRegistryInterface $methods,
        private readonly ServerOptions $options = new ServerOptions(),
        private readonly AuthenticatorInterface|null $authenticator = null,
        AuthorizationCheckerInterface|null $authorizationChecker = null,
        private readonly RateLimiterInterface|null $rateLimiter = null,
        LoggerInterface|null $logger = null,
        iterable $middleware = [],
        iterable $exceptionConverters = [],
        ArgumentResolverInterface|null $argumentResolver = null,
        private readonly ResultNormalizerInterface|null $resultNormalizer = null,
    ) {
        $this->parser               = new MessageParser($options->maxDepth, $options->maxBatchSize);
        $this->authorizationChecker = $authorizationChecker ?? new IdentityAuthorizationChecker();
        $this->argumentResolver     = $argumentResolver ?? new ArgumentResolver();
        $this->logger               = $logger ?? new NullLogger();
        $this->exceptionConverters  = iterator_to_array($exceptionConverters, false);

        $pipeline = $this->invoke(...);
        foreach (array_reverse(iterator_to_array($middleware, false)) as $layer) {
            $pipeline = static fn (Invocation $invocation): mixed => $layer->process($invocation, $pipeline);
        }

        $this->pipeline = $pipeline;
    }

    public function getName(): string
    {
        return $this->options->name;
    }

    public function getOptions(): ServerOptions
    {
        return $this->options;
    }

    public function getMethods(): MethodRegistryInterface
    {
        return $this->methods;
    }

    /**
     * Answers a JSON-RPC payload: a single request, a notification or a batch.
     *
     * Never throws: whatever goes wrong is reported the way the specification
     * prescribes, as an error response, and written to the log.
     */
    public function handle(string $json, Context|null $context = null): ServerResult
    {
        $context ??= new Context();
        $payload   = $this->parser->parse($json);
        $requests  = $payload->getRequests();

        $failure = null;
        try {
            $context = $this->authenticate($context);
        } catch (AuthenticationException $e) {
            $failure = $e;
            $this->logger->notice('JSON-RPC authentication failed: {reason}', $this->logContext($context) + ['reason' => $e->getMessage()]);
        }

        $rateLimit = $this->rateLimiter?->consume($this->rateLimitKey($context), max(1, count($requests)));
        if ($rateLimit?->accepted === false) {
            $failure = new RateLimitExceededException(data: ['retryAfter' => $rateLimit->retryAfter]);
            $this->logger->notice('JSON-RPC rate limit exceeded.', $this->logContext($context) + ['calls' => count($requests)]);
        }

        $responses = [];
        foreach ($payload->items as $item) {
            if ($item instanceof Response) {
                $responses[] = $item;
                continue;
            }

            if ($failure === null) {
                $response = $this->call($item, $context);
            } else {
                $response = $item->notification ? null : Response::failure($item->id, $failure->toError());
            }

            if ($response === null) {
                continue;
            }

            $responses[] = $response;
        }

        return new ServerResult(
            $this->encode($responses, $payload->batch),
            $responses,
            $payload->batch,
            $rateLimit,
            $failure instanceof AuthenticationException,
        );
    }

    /**
     * Establishes who the caller is, unless the transport has already done so.
     *
     * @throws AuthenticationException when the caller presented credentials which are not valid.
     */
    public function authenticate(Context $context): Context
    {
        if ($context->identity !== null || $this->authenticator === null) {
            return $context;
        }

        return $context->withIdentity($this->authenticator->authenticate($context));
    }

    /**
     * The methods the caller described by the context may call.
     *
     * @return array<string, MethodDescriptor>
     *
     * @throws AuthenticationException when the caller presented credentials which are not valid.
     */
    public function getAccessibleMethods(Context $context): array
    {
        $context = $this->authenticate($context);

        return array_filter($this->methods->all(), fn (MethodDescriptor $method): bool => $this->isAccessible($method, $context));
    }

    /**
     * Whether the caller of an (already authenticated) context may call the method.
     */
    public function isAccessible(MethodDescriptor $method, Context $context): bool
    {
        try {
            $this->checkAccess($method, $context);
        } catch (JsonRpcException) {
            return false;
        }

        return true;
    }

    /**
     * Who may call a method, once the default of the server is applied.
     */
    public function getAccessPolicy(MethodDescriptor $method): AccessPolicy
    {
        return $method->access
            ?? $this->options->defaultAccess
            ?? ($this->authenticator === null ? AccessPolicy::public() : AccessPolicy::authenticated());
    }

    private function call(Request $request, Context $context): Response|null
    {
        $started = hrtime(true);
        $log     = $this->logContext($context) + ['method' => $request->method, 'id' => $request->id, 'notification' => $request->notification];

        try {
            $result   = ($this->pipeline)(new Invocation($request, $this->methods->get($request->method), $context));
            $response = Response::success($request->id, $result);

            $this->logger->info('JSON-RPC call "{method}" succeeded.', $log + ['duration_ms' => $this->elapsed($started)]);
        } catch (Throwable $e) {
            $error = $this->toJsonRpcException($e, $request, $context);
            $log  += ['duration_ms' => $this->elapsed($started), 'code' => $error->getCode(), 'error' => $error->getMessage()];

            if ($error instanceof InternalErrorException) {
                $this->logger->error('JSON-RPC call "{method}" failed: {exception_message}', $log + ['exception' => $e, 'exception_message' => $e->getMessage()]);
            } else {
                $this->logger->warning('JSON-RPC call "{method}" was answered with the error {code}: {error}', $log);
            }

            $response = Response::failure($request->id, $error->toError());
        }

        return $request->notification ? null : $response;
    }

    private function invoke(Invocation $invocation): mixed
    {
        $this->checkAccess($invocation->method, $invocation->context);

        $arguments = $this->argumentResolver->resolve($invocation);
        $result    = ($this->methods->getCallable($invocation->method->name))(...$arguments);

        return $this->resultNormalizer === null ? $result : $this->resultNormalizer->normalize($result, $invocation);
    }

    private function checkAccess(MethodDescriptor $method, Context $context): void
    {
        $policy = $this->getAccessPolicy($method);
        if ($policy->public) {
            return;
        }

        $identity = $context->identity;
        if ($identity === null) {
            throw new AuthenticationException();
        }

        foreach ($policy->permissions as $permission) {
            if (! $this->authorizationChecker->isGranted($permission, $identity, $method, $context)) {
                throw new AccessDeniedException();
            }
        }
    }

    private function toJsonRpcException(Throwable $e, Request $request, Context $context): JsonRpcException
    {
        if ($e instanceof JsonRpcException) {
            return $e;
        }

        foreach ($this->exceptionConverters as $converter) {
            $converted = $converter->convert($e, $request, $context);
            if ($converted !== null) {
                return $converted;
            }
        }

        $data = null;
        if ($this->options->debug) {
            $data = [
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => explode("\n", $e->getTraceAsString()),
            ];
        }

        return new InternalErrorException(data: $data, previous: $e);
    }

    /** @param list<Response> $responses */
    private function encode(array $responses, bool $batch): string|null
    {
        if ($responses === []) {
            return null;
        }

        $encoded = [];
        foreach ($responses as $response) {
            try {
                $encoded[] = json_encode($response, self::JSON_FLAGS);
            } catch (JsonException $e) {
                $this->logger->error('A JSON-RPC response could not be encoded: {exception_message}', ['exception' => $e, 'exception_message' => $e->getMessage()]);
                $encoded[] = json_encode(Response::failure($response->id, new InternalErrorException()->toError()), self::JSON_FLAGS);
            }
        }

        return $batch ? '[' . implode(',', $encoded) . ']' : $encoded[0];
    }

    private function rateLimitKey(Context $context): string
    {
        $key = $this->options->rateLimitKey !== null
            ? ($this->options->rateLimitKey)($context)
            : $context->identity?->getIdentifier() ?? $context->clientAddress;

        return $this->options->name . ':' . ($key ?? 'anonymous');
    }

    /** @return array<string, mixed> */
    private function logContext(Context $context): array
    {
        return [
            'server' => $this->options->name,
            'caller' => $context->identity?->getIdentifier(),
            'client' => $context->clientAddress,
        ];
    }

    private function elapsed(int|float $started): float
    {
        return round((hrtime(true) - $started) / 1e6, 2);
    }
}
