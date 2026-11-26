<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Smd;

use BackedEnum;
use DateTimeInterface;
use Kraz\JsonRpcServer\Context;
use Kraz\JsonRpcServer\Exception\AuthenticationException;
use Kraz\JsonRpcServer\Method\MethodDescriptor;
use Kraz\JsonRpcServer\Method\ParameterType;
use Kraz\JsonRpcServer\Server;
use LogicException;
use ReflectionClass;
use stdClass;
use UnitEnum;

use function array_map;
use function array_unique;
use function array_values;
use function class_exists;
use function count;
use function in_array;
use function is_a;
use function is_int;

/**
 * Describes a server as a Service Mapping Description (SMD 2.0) document.
 *
 * The description is made for a caller: it lists the methods that caller may
 * call, and nothing else.
 */
final class SmdGenerator
{
    public const string VERSION = '2.0';

    private const int MAX_DEPTH = 4;

    /**
     * @param string $target the address of the endpoint the description is published for
     *
     * @return array<string, mixed>
     *
     * @throws AuthenticationException when the caller presented credentials which are not valid.
     */
    public function generate(Server $server, Context $context, string $target): array
    {
        $smd = [
            'transport' => 'POST',
            'envelope' => 'JSON-RPC-2.0',
            'contentType' => 'application/json',
            'SMDVersion' => self::VERSION,
            'target' => $target,
        ];

        $description = $server->getOptions()->description;
        if ($description !== null) {
            $smd['description'] = $description;
        }

        $services = [];
        foreach ($server->getAccessibleMethods($context) as $name => $method) {
            $services[$name] = $this->describeMethod($method);
        }

        // An empty map must still be a JSON object.
        $smd['services'] = $services === [] ? new stdClass() : $services;

        return $smd;
    }

    /** @return array<string, mixed> */
    private function describeMethod(MethodDescriptor $method): array
    {
        $service = [];
        if ($method->description !== null) {
            $service['description'] = $method->description;
        }

        $service['parameters'] = [];
        foreach ($method->getCallerParameters() as $parameter) {
            $described = ['name' => $parameter->name] + $this->describeType($parameter->type);
            if ($parameter->variadic) {
                $described = ['name' => $parameter->name, 'type' => 'array', 'items' => $this->describeType($parameter->type)];
            }

            if ($parameter->optional) {
                $described['optional'] = true;
            }

            if ($parameter->hasDefault) {
                $described['default'] = $parameter->default;
            }

            if ($parameter->description !== null) {
                $described['description'] = $parameter->description;
            }

            $service['parameters'][] = $described;
        }

        $service['returns'] = $this->describeType($method->returnType);
        if ($method->returnDescription !== null) {
            $service['returns']['description'] = $method->returnDescription;
        }

        return $service;
    }

    /** @return array<string, mixed> */
    private function describeType(ParameterType $type, int $depth = 0): array
    {
        if ($type->isMixed()) {
            return ['type' => 'any'];
        }

        $types = [];
        $extra = [];
        foreach ($type->names as $name) {
            [$jsonType, $details] = $this->describeNamedType($name, $depth);
            $types[]              = $jsonType;
            // The details of a member of a union would be ambiguous: publish them for a single type only.
            $extra = count($type->names) === 1 ? $details : [];
        }

        if ($type->nullable && ! in_array('null', $types, true)) {
            $types[] = 'null';
        }

        $types = array_values(array_unique($types));

        return ['type' => count($types) === 1 ? $types[0] : $types] + $extra;
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function describeNamedType(string $name, int $depth): array
    {
        switch ($name) {
            case 'int':
                return ['integer', []];

            case 'float':
                return ['number', []];

            case 'string':
                return ['string', []];

            case 'bool':
            case 'true':
            case 'false':
                return ['boolean', []];

            case 'array':
            case 'iterable':
                return ['array', []];

            case 'void':
            case 'never':
            case 'null':
                return ['null', []];

            case 'object':
            case stdClass::class:
                return ['object', []];
        }

        if (is_a($name, UnitEnum::class, true)) {
            $values = array_map(static fn (UnitEnum $case): int|string => $case instanceof BackedEnum ? $case->value : $case->name, $name::cases());

            return [$values !== [] && is_int($values[0]) ? 'integer' : 'string', ['enum' => $values]];
        }

        if (is_a($name, DateTimeInterface::class, true)) {
            return ['string', ['format' => 'date-time']];
        }

        if (! class_exists($name) || $depth >= self::MAX_DEPTH) {
            return ['object', []];
        }

        $reflection = new ReflectionClass($name);
        $properties = [];
        foreach ($reflection->getConstructor()?->getParameters() ?? [] as $parameter) {
            try {
                $property = $this->describeType(ParameterType::fromReflection($parameter->getType(), $reflection), $depth + 1);
            } catch (LogicException) {
                $property = ['type' => 'any'];
            }

            if ($parameter->isOptional()) {
                $property['optional'] = true;
            }

            $properties[$parameter->getName()] = $property;
        }

        return ['object', $properties === [] ? [] : ['properties' => $properties]];
    }
}
