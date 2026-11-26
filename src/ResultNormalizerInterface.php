<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer;

/**
 * Turns what a method returned into something json_encode() understands.
 */
interface ResultNormalizerInterface
{
    public function normalize(mixed $result, Invocation $invocation): mixed;
}
