<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer;

use Kraz\JsonRpcServer\Message\Response;
use Kraz\JsonRpcServer\RateLimit\RateLimit;
use Stringable;

/**
 * What the server answers to a payload.
 */
final readonly class ServerResult implements Stringable
{
    /**
     * @param string|null    $body                 the JSON document to send back; null when there is nothing to send
     *                                             (the payload carried notifications only)
     * @param list<Response> $responses            the responses the body is made of
     * @param bool           $batch                whether the body is a JSON array
     * @param RateLimit|null $rateLimit            the answer of the rate limiter, when the server has one
     * @param bool           $authenticationFailed the caller presented credentials which are not valid: nothing was called
     */
    public function __construct(
        public string|null $body,
        public array $responses = [],
        public bool $batch = false,
        public RateLimit|null $rateLimit = null,
        public bool $authenticationFailed = false,
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->body === null;
    }

    /**
     * The rate limiter refused the payload: nothing was called.
     */
    public function isRateLimited(): bool
    {
        return $this->rateLimit?->accepted === false;
    }

    public function __toString(): string
    {
        return $this->body ?? '';
    }
}
