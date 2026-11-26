<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Protocol;

use Kraz\JsonRpcServer\Message\Request;
use Kraz\JsonRpcServer\Message\Response;

use function array_filter;
use function array_values;

/**
 * What a decoded payload asks for: the calls to make, in order. A member
 * which is not a valid request is already replaced by its error response.
 */
final readonly class Payload
{
    /** @param list<Request|Response> $items */
    public function __construct(
        public array $items,
        public bool $batch,
    ) {
    }

    /** @return list<Request> */
    public function getRequests(): array
    {
        return array_values(array_filter($this->items, static fn (Request|Response $item): bool => $item instanceof Request));
    }
}
