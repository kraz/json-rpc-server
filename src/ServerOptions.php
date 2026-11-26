<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer;

use Closure;
use Kraz\JsonRpcServer\Auth\AccessPolicy;

final readonly class ServerOptions
{
    /**
     * @param string                           $name          how the server is told apart from the others of the application;
     *                                                        #[JsonRpcService] and #[JsonRpcMethod] refer to it
     * @param string|null                      $description   published in the service mapping description
     * @param bool                             $debug         adds the class, the message and the trace of an unexpected exception
     *                                                        to the "Internal error" the caller gets; never turn it on in production
     * @param int                              $maxBatchSize  number of calls allowed in a batch; 1 refuses every batch
     *                                                        of more than one call, 0 turns the limit off
     * @param int                              $maxDepth      nesting limit of the JSON payload
     * @param AccessPolicy|null                $defaultAccess who may call a method which does not say so itself; by default
     *                                                        authenticated callers when the server has an authenticator, anyone otherwise
     * @param (Closure(Context): ?string)|null $rateLimitKey  what the rate limiter counts by; by default the identifier
     *                                                         of the caller, or its network address when it is anonymous
     */
    public function __construct(
        public string $name = 'default',
        public string|null $description = null,
        public bool $debug = false,
        public int $maxBatchSize = 100,
        public int $maxDepth = 64,
        public AccessPolicy|null $defaultAccess = null,
        public Closure|null $rateLimitKey = null,
    ) {
    }
}
