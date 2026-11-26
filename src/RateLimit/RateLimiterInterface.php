<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\RateLimit;

interface RateLimiterInterface
{
    /**
     * @param string $key    who is calling: the identifier of the caller, or its network address
     * @param int    $tokens how many calls the payload carries
     */
    public function consume(string $key, int $tokens = 1): RateLimit;
}
