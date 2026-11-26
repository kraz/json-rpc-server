<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Message;

/**
 * A single, structurally valid JSON-RPC 2.0 call.
 */
final readonly class Request
{
    /**
     * @param array<array-key, mixed> $params       a list (by-position) or a map (by-name), decoded into arrays all the way down
     * @param bool                    $notification the call carries no "id" member: it must never be answered
     * @param bool                    $namedParams  "params" was a JSON object
     */
    public function __construct(
        public string $method,
        public array $params = [],
        public string|int|float|null $id = null,
        public bool $notification = false,
        public bool $namedParams = false,
    ) {
    }
}
