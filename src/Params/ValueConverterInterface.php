<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Params;

use Kraz\JsonRpcServer\Exception\InvalidParamsException;
use Kraz\JsonRpcServer\Method\ParameterType;

/**
 * Maps a decoded JSON value onto the PHP type a parameter declares.
 */
interface ValueConverterInterface
{
    /**
     * @param string $path where the value sits in the parameters, for the error message: "filter.createdAt"
     *
     * @throws InvalidParamsException when the value does not fit the type.
     */
    public function convert(mixed $value, ParameterType $type, string $path): mixed;
}
