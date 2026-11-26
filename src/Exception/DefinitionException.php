<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Exception;

use LogicException;

/**
 * A method cannot be exposed the way it is declared. This is a programming
 * error found while the methods are registered, never while they are called.
 */
final class DefinitionException extends LogicException
{
}
