<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Method;

final readonly class ParameterDescriptor
{
    public const string INJECT_CONTEXT  = 'context';
    public const string INJECT_REQUEST  = 'request';
    public const string INJECT_IDENTITY = 'identity';
    public const string INJECT_METHOD   = 'method';

    /**
     * @param bool        $optional   the caller may leave the parameter out
     * @param bool        $hasDefault the default value is known and can be published
     * @param string|null $inject     one of the INJECT_* constants when the server supplies the value;
     *                                such a parameter is invisible to the caller
     */
    public function __construct(
        public string $name,
        public ParameterType $type,
        public bool $optional = false,
        public bool $hasDefault = false,
        public mixed $default = null,
        public bool $variadic = false,
        public string|null $description = null,
        public string|null $inject = null,
    ) {
    }
}
