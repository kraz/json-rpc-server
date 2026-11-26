<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\RateLimit;

use Closure;
use InvalidArgumentException;
use Psr\Cache\CacheItemPoolInterface;

use function hash;
use function intdiv;
use function is_int;
use function max;
use function time;

/**
 * A fixed window limiter over any PSR-6 cache pool: at most $limit calls per
 * caller in every window of $interval seconds.
 *
 * PSR-6 has no atomic increment, so concurrent payloads of the same caller
 * may slip a few calls past the limit. That is fine for protecting a server
 * from a runaway client; use a limiter with proper locking (the Symfony bundle
 * adapts symfony/rate-limiter) where the limit is a contract.
 */
final readonly class CacheRateLimiter implements RateLimiterInterface
{
    /** @var Closure(): int */
    private Closure $clock;

    /** @param (Closure(): int)|null $clock returns the current UNIX timestamp */
    public function __construct(
        private CacheItemPoolInterface $cache,
        private int $limit,
        private int $interval = 60,
        Closure|null $clock = null,
        private string $prefix = 'kraz_json_rpc_server.limit.',
    ) {
        if ($limit < 1 || $interval < 1) {
            throw new InvalidArgumentException('The limit and the interval of a rate limiter must be positive.');
        }

        $this->clock = $clock ?? time(...);
    }

    public function consume(string $key, int $tokens = 1): RateLimit
    {
        $now        = ($this->clock)();
        $window     = intdiv($now, $this->interval);
        $retryAfter = ($window + 1) * $this->interval - $now;

        $item = $this->cache->getItem($this->prefix . hash('xxh128', $key) . '.' . $window);
        $used = $item->isHit() && is_int($item->get()) ? $item->get() : 0;

        if ($used + $tokens > $this->limit) {
            return new RateLimit(false, $this->limit, max(0, $this->limit - $used), $retryAfter);
        }

        $item->set($used + $tokens);
        $item->expiresAfter($retryAfter);
        $this->cache->save($item);

        return new RateLimit(true, $this->limit, $this->limit - $used - $tokens);
    }
}
