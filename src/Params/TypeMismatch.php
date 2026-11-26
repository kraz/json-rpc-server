<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Params;

use Kraz\JsonRpcServer\Exception\InvalidParamsException;

/**
 * The JSON type of a value does not fit a PHP type. Internal to the value
 * converter, which turns it into a message naming the parameter.
 *
 * @internal
 */
final class TypeMismatch extends InvalidParamsException
{
}
