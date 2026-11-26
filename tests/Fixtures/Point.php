<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Tests\Fixtures;

final class Point
{
    public ?string $label = null;

    public function __construct(
        public readonly int $x,
        public readonly int $y = 0,
        public readonly ?Color $color = null,
    ) {
    }
}
