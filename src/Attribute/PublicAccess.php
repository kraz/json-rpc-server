<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Attribute;

use Attribute;

/**
 * The method (or every method of the class) may be called by anyone.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
final readonly class PublicAccess
{
}
