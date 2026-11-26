<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\RateLimit;

/**
 * The answer of a rate limiter.
 */
final readonly class RateLimit
{
    /**
     * @param bool $accepted   whether the calls may be made
     * @param int  $limit      size of the budget
     * @param int  $remaining  what is left of the budget
     * @param int  $retryAfter seconds until enough of the budget is available again; 0 when accepted
     */
    public function __construct(
        public bool $accepted,
        public int $limit,
        public int $remaining,
        public int $retryAfter = 0,
    ) {
    }
}
