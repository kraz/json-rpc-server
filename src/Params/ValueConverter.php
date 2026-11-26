<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Params;

use BackedEnum;
use DateTimeImmutable;
use DateTimeInterface;
use Kraz\JsonRpcServer\Exception\DefinitionException;
use Kraz\JsonRpcServer\Exception\InvalidParamsException;
use Kraz\JsonRpcServer\Method\ParameterType;
use ReflectionClass;
use ReflectionEnum;
use stdClass;
use Throwable;
use UnitEnum;

use function array_diff_key;
use function array_is_list;
use function array_key_exists;
use function array_map;
use function class_exists;
use function implode;
use function in_array;
use function is_a;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_string;
use function json_encode;
use function mb_trim;
use function sprintf;

use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * Strict by design: a value is never coerced between JSON types (the string
 * "5" is not the integer 5), with the one exception JSON itself forces — an
 * integer is accepted where a float is expected.
 *
 * Beyond the builtin types it maps strings and integers onto enums, strings
 * onto dates, and JSON objects onto classes by passing the members to the
 * constructor by name.
 */
final class ValueConverter implements ValueConverterInterface
{
    private const int MAX_DEPTH = 32;

    public function convert(mixed $value, ParameterType $type, string $path): mixed
    {
        return $this->doConvert($value, $type, $path, 0);
    }

    private function doConvert(mixed $value, ParameterType $type, string $path, int $depth): mixed
    {
        if ($type->isMixed()) {
            return $value;
        }

        if ($value === null) {
            return $type->nullable ? null : throw $this->mismatch($type, $value, $path);
        }

        $failure = null;
        foreach ($type->names as $name) {
            try {
                return $this->convertTo($value, $name, $path, $depth);
            } catch (InvalidParamsException $e) {
                // In a union the most specific complaint is the one of the last type tried
                // which got past the type of the value itself.
                if ($failure === null || ! $e instanceof TypeMismatch) {
                    $failure = $e;
                }
            }
        }

        if ($failure instanceof TypeMismatch || $failure === null) {
            throw $this->mismatch($type, $value, $path);
        }

        throw $failure;
    }

    private function convertTo(mixed $value, string $name, string $path, int $depth): mixed
    {
        switch ($name) {
            case 'int':
                return is_int($value) ? $value : throw new TypeMismatch();

            case 'float':
                return is_int($value) || is_float($value) ? (float) $value : throw new TypeMismatch();

            case 'string':
                return is_string($value) ? $value : throw new TypeMismatch();

            case 'bool':
                return is_bool($value) ? $value : throw new TypeMismatch();

            case 'true':
                return $value === true ? true : throw new TypeMismatch();

            case 'false':
                return $value === false ? false : throw new TypeMismatch();

            case 'array':
            case 'iterable':
                return is_array($value) ? $value : throw new TypeMismatch();

            case 'object':
            case stdClass::class:
                return is_array($value) && ($value === [] || ! array_is_list($value)) ? (object) $value : throw new TypeMismatch();
        }

        if (is_a($name, UnitEnum::class, true)) {
            return $this->convertToEnum($value, $name, $path);
        }

        if (is_a($name, DateTimeInterface::class, true)) {
            return $this->convertToDate($value, $name, $path);
        }

        if (class_exists($name)) {
            if ($depth >= self::MAX_DEPTH) {
                throw new InvalidParamsException(sprintf('Invalid params: "%s" is nested too deeply.', $path), ['parameter' => $path]);
            }

            return $this->convertToObject($value, $name, $path, $depth);
        }

        throw new DefinitionException(sprintf('The type "%s" of "%s" cannot be mapped from a JSON value.', $name, $path));
    }

    /** @param class-string<UnitEnum> $enum */
    private function convertToEnum(mixed $value, string $enum, string $path): UnitEnum
    {
        if (! is_string($value) && ! is_int($value)) {
            throw new TypeMismatch();
        }

        $allowed = [];
        foreach ($enum::cases() as $case) {
            $allowed[] = $key = $case instanceof BackedEnum ? $case->value : $case->name;
            if ($key === $value) {
                return $case;
            }
        }

        throw new InvalidParamsException(sprintf('Invalid params: "%s" must be one of %s.', $path, json_encode($allowed, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), ['parameter' => $path, 'allowed' => $allowed]);
    }

    /** @param class-string<DateTimeInterface> $class */
    private function convertToDate(mixed $value, string $class, string $path): DateTimeInterface
    {
        if (! is_string($value) || mb_trim($value) === '') {
            throw new TypeMismatch();
        }

        if ($class === DateTimeInterface::class) {
            $class = DateTimeImmutable::class;
        }

        try {
            return new $class($value);
        } catch (Throwable) {
            throw new InvalidParamsException(sprintf('Invalid params: "%s" must be a date and time string (ISO 8601).', $path), ['parameter' => $path]);
        }
    }

    /** @param class-string $class */
    private function convertToObject(mixed $value, string $class, string $path, int $depth): object
    {
        if (! is_array($value) || ($value !== [] && array_is_list($value))) {
            throw new TypeMismatch();
        }

        $reflection = new ReflectionClass($class);
        if (! $reflection->isInstantiable()) {
            throw new DefinitionException(sprintf('The type "%s" of "%s" cannot be mapped from a JSON value: it is not instantiable.', $class, $path));
        }

        $arguments = [];
        $known     = [];
        foreach ($reflection->getConstructor()?->getParameters() ?? [] as $parameter) {
            $name         = $parameter->getName();
            $known[$name] = true;

            if (! array_key_exists($name, $value)) {
                if (! $parameter->isOptional()) {
                    throw new InvalidParamsException(sprintf('Invalid params: "%s.%s" is required.', $path, $name), ['parameter' => $path . '.' . $name]);
                }

                continue;
            }

            $arguments[$name] = $this->doConvert($value[$name], ParameterType::fromReflection($parameter->getType(), $reflection), $path . '.' . $name, $depth + 1);
        }

        $properties = [];
        foreach (array_diff_key($value, $known) as $name => $item) {
            $name     = (string) $name;
            $property = $reflection->hasProperty($name) ? $reflection->getProperty($name) : null;
            if ($property === null || ! $property->isPublic() || $property->isStatic() || $property->isReadOnly()) {
                throw new InvalidParamsException(sprintf('Invalid params: unknown member "%s.%s".', $path, $name), ['parameter' => $path . '.' . $name]);
            }

            $properties[] = [$property, $this->doConvert($item, ParameterType::fromReflection($property->getType(), $reflection), $path . '.' . $name, $depth + 1)];
        }

        $object = $reflection->newInstanceArgs($arguments);
        foreach ($properties as [$property, $item]) {
            $property->setValue($object, $item);
        }

        return $object;
    }

    private function mismatch(ParameterType $type, mixed $value, string $path): InvalidParamsException
    {
        $expected = implode('|', array_map(self::describeType(...), $type->names)) . ($type->nullable ? '|null' : '');

        return new InvalidParamsException(
            sprintf('Invalid params: "%s" must be of type %s, %s given.', $path, $expected, self::describeValue($value)),
            ['parameter' => $path, 'expected' => $expected],
        );
    }

    private static function describeType(string $name): string
    {
        return match (true) {
            $name === 'int' => 'integer',
            $name === 'float' => 'number',
            $name === 'bool' => 'boolean',
            $name === 'array', $name === 'iterable' => 'array',
            $name === 'object', $name === stdClass::class => 'object',
            in_array($name, ['string', 'true', 'false'], true) => $name,
            is_a($name, BackedEnum::class, true) => (string) new ReflectionEnum($name)->getBackingType() === 'int' ? 'integer' : 'string',
            is_a($name, UnitEnum::class, true), is_a($name, DateTimeInterface::class, true) => 'string',
            default => 'object',
        };
    }

    private static function describeValue(mixed $value): string
    {
        return match (true) {
            $value === null => 'null',
            is_bool($value) => 'boolean',
            is_int($value) => 'integer',
            is_float($value) => 'number',
            is_string($value) => 'string',
            is_array($value) && ($value === [] || array_is_list($value)) => 'array',
            default => 'object',
        };
    }
}
