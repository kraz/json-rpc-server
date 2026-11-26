<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer;

use Kraz\JsonRpcServer\Message\Request;
use Kraz\JsonRpcServer\Method\MethodDescriptor;

/**
 * A call which is about to be made: the request, the method it resolved to
 * and the context of the payload it arrived in.
 */
final readonly class Invocation
{
    public function __construct(
        public Request $request,
        public MethodDescriptor $method,
        public Context $context,
    ) {
    }

    public function withRequest(Request $request): self
    {
        return new self($request, $this->method, $this->context);
    }

    public function withContext(Context $context): self
    {
        return new self($this->request, $this->method, $context);
    }
}
