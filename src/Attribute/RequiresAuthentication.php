<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Attribute;

use Attribute;

/**
 * The method (or every method of the class) may be called by any
 * authenticated caller, whatever the default of the server is.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
final readonly class RequiresAuthentication
{
}
