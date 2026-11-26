<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Method;

use BackedEnum;
use Kraz\JsonRpcServer\Attribute\JsonRpcMethod;
use Kraz\JsonRpcServer\Attribute\JsonRpcService;
use Kraz\JsonRpcServer\Attribute\PublicAccess;
use Kraz\JsonRpcServer\Attribute\RequiresAuthentication;
use Kraz\JsonRpcServer\Attribute\RequiresPermission;
use Kraz\JsonRpcServer\Auth\AccessPolicy;
use Kraz\JsonRpcServer\Auth\IdentityInterface;
use Kraz\JsonRpcServer\Context;
use Kraz\JsonRpcServer\Exception\DefinitionException;
use Kraz\JsonRpcServer\Message\Request;
use ReflectionClass;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionMethod;

use function array_unique;
use function array_values;
use function class_exists;
use function count;
use function implode;
use function in_array;
use function is_a;
use function is_array;
use function is_scalar;
use function mb_strlen;
use function mb_substr;
use function mb_trim;
use function preg_match;
use function preg_replace;
use function preg_split;
use function sprintf;
use function str_starts_with;

/**
 * Builds method descriptors out of PHP signatures, attributes and doc blocks.
 */
final class MethodDescriber
{
    /**
     * Describes the methods of a class which carry #[JsonRpcMethod].
     *
     * @param class-string $class
     *
     * @return array<string, MethodDescriptor> indexed by JSON-RPC method name
     */
    public function describeClass(string $class): array
    {
        if (! class_exists($class)) {
            throw new DefinitionException(sprintf('The class "%s" does not exist.', $class));
        }

        $reflection  = new ReflectionClass($class);
        $service     = ($reflection->getAttributes(JsonRpcService::class)[0] ?? null)?->newInstance();
        $namespace   = $service?->namespace;
        $classAccess = $this->readAccess($reflection);

        $descriptors = [];
        foreach ($reflection->getMethods() as $method) {
            $attribute = ($method->getAttributes(JsonRpcMethod::class)[0] ?? null)?->newInstance();
            if ($attribute === null) {
                continue;
            }

            $where = sprintf('%s::%s()', $reflection->getName(), $method->getName());
            if (! $method->isPublic() || $method->isStatic() || $method->isAbstract()) {
                throw new DefinitionException(sprintf('%s cannot be exposed: a JSON-RPC method must be a public, non-static and non-abstract method.', $where));
            }

            $name = $attribute->name ?? $method->getName();
            if ($namespace !== null && $namespace !== '') {
                $name = $namespace . '.' . $name;
            }

            if (isset($descriptors[$name])) {
                throw new DefinitionException(sprintf('%s cannot be exposed: the class already exposes a method named "%s".', $where, $name));
            }

            $descriptors[$name] = $this->describe(
                $name,
                $method,
                $attribute->description,
                $this->readAccess($method) ?? $classAccess,
                $attribute->servers ?? $service->servers ?? ['default'],
                $reflection,
            );
        }

        return $descriptors;
    }

    /**
     * Describes any callable: a closure, an invokable object, a method of an object.
     *
     * @param list<string> $servers
     */
    public function describeCallable(string $name, callable $callable, string|null $description = null, AccessPolicy|null $access = null, array $servers = ['default']): MethodDescriptor
    {
        $closure  = $callable(...);
        $function = new ReflectionFunction($closure);

        return $this->describe($name, $function, $description, $access, $servers, $function->getClosureScopeClass());
    }

    /**
     * @param list<string>                 $servers
     * @param ReflectionClass<object>|null $scope
     */
    private function describe(string $name, ReflectionFunctionAbstract $function, string|null $description, AccessPolicy|null $access, array $servers, ReflectionClass|null $scope): MethodDescriptor
    {
        $where = $function instanceof ReflectionMethod
            ? sprintf('%s::%s()', $scope?->getName() ?? $function->getDeclaringClass()->getName(), $function->getName())
            : sprintf('The callable of the method "%s"', $name);

        if ($name === '' || preg_match('/\s/', $name) === 1) {
            throw new DefinitionException(sprintf('%s cannot be exposed: "%s" is not a valid method name.', $where, $name));
        }

        if (str_starts_with($name, 'rpc.')) {
            throw new DefinitionException(sprintf('%s cannot be exposed as "%s": method names beginning with "rpc." are reserved by the JSON-RPC specification.', $where, $name));
        }

        if ($servers === []) {
            throw new DefinitionException(sprintf('%s cannot be exposed: the list of servers is empty.', $where));
        }

        $doc = $this->parseDocBlock($function->getDocComment());

        $parameters = [];
        foreach ($function->getParameters() as $parameter) {
            if ($parameter->isPassedByReference()) {
                throw new DefinitionException(sprintf('%s cannot be exposed: the parameter "$%s" is passed by reference.', $where, $parameter->getName()));
            }

            try {
                $type = ParameterType::fromReflection($parameter->getType(), $scope);
            } catch (DefinitionException $e) {
                throw new DefinitionException(sprintf('%s cannot be exposed: the type of the parameter "$%s" is not supported. %s', $where, $parameter->getName(), $e->getMessage()), 0, $e);
            }

            $hasDefault = false;
            $default    = null;
            if ($parameter->isDefaultValueAvailable()) {
                $value = $parameter->getDefaultValue();
                if ($value === null || is_scalar($value) || is_array($value)) {
                    $hasDefault = true;
                    $default    = $value;
                } elseif ($value instanceof BackedEnum) {
                    $hasDefault = true;
                    $default    = $value->value;
                }
            }

            $parameters[] = new ParameterDescriptor(
                $parameter->getName(),
                $type,
                $parameter->isOptional(),
                $hasDefault,
                $default,
                $parameter->isVariadic(),
                $doc['params'][$parameter->getName()] ?? null,
                $this->detectInjection($type),
            );
        }

        return new MethodDescriptor(
            $name,
            $parameters,
            ParameterType::fromReflection($function->getReturnType(), $scope),
            $description ?? $doc['summary'],
            $access,
            array_values(array_unique($servers)),
            $function instanceof ReflectionMethod ? $scope?->getName() ?? $function->getDeclaringClass()->getName() : null,
            $function instanceof ReflectionMethod ? $function->getName() : null,
            $doc['return'],
        );
    }

    private function detectInjection(ParameterType $type): string|null
    {
        if (count($type->names) !== 1) {
            return null;
        }

        $name = $type->names[0];

        return match (true) {
            $name === Context::class => ParameterDescriptor::INJECT_CONTEXT,
            $name === Request::class => ParameterDescriptor::INJECT_REQUEST,
            $name === MethodDescriptor::class => ParameterDescriptor::INJECT_METHOD,
            is_a($name, IdentityInterface::class, true) => ParameterDescriptor::INJECT_IDENTITY,
            default => null,
        };
    }

    /** @param ReflectionClass<object>|ReflectionMethod $reflection */
    private function readAccess(ReflectionClass|ReflectionMethod $reflection): AccessPolicy|null
    {
        $public        = $reflection->getAttributes(PublicAccess::class) !== [];
        $authenticated = $reflection->getAttributes(RequiresAuthentication::class) !== [];
        $permissions   = [];
        foreach ($reflection->getAttributes(RequiresPermission::class) as $attribute) {
            $permissions = [...$permissions, ...$attribute->newInstance()->permissions];
        }

        if ($public && ($authenticated || $permissions !== [])) {
            throw new DefinitionException(sprintf('%s is declared both public and restricted: #[PublicAccess] cannot be combined with #[RequiresAuthentication] or #[RequiresPermission].', $reflection instanceof ReflectionMethod ? $reflection->class . '::' . $reflection->getName() . '()' : $reflection->getName()));
        }

        return match (true) {
            $public => AccessPolicy::public(),
            $permissions !== [] => AccessPolicy::permissions(...$permissions),
            $authenticated => AccessPolicy::authenticated(),
            default => null,
        };
    }

    /** @return array{summary: ?string, params: array<string, string>, return: ?string} */
    private function parseDocBlock(string|false $docComment): array
    {
        $result = ['summary' => null, 'params' => [], 'return' => null];
        if ($docComment === false) {
            return $result;
        }

        $summary = [];
        $inTags  = false;
        $lines   = preg_split('/\R/', $docComment);
        foreach ($lines === false ? [] : $lines as $line) {
            $line = mb_trim((string) preg_replace('#^\s*(/\*\*|\*/|\*)\s?|\s*\*/\s*$#', '', $line));

            if (str_starts_with($line, '@')) {
                $inTags = true;
                if (preg_match('/^@param\s+(?:.*?\s)?\.{0,3}\$(\w+)\s*(.*)$/', $line, $matches) === 1 && $matches[2] !== '') {
                    $result['params'][$matches[1]] = $matches[2];
                } elseif (preg_match('/^@return\s+(.+)$/', $line, $matches) === 1) {
                    $description = self::stripType($matches[1]);
                    if ($description !== '') {
                        $result['return'] = $description;
                    }
                }

                continue;
            }

            if ($inTags) {
                continue;
            }

            $summary[] = $line;
        }

        $summary           = mb_trim(implode("\n", $summary));
        $result['summary'] = $summary === '' ? null : $summary;

        return $result;
    }

    /**
     * Removes the leading type of a tag, which may contain spaces: "array<string, mixed> the totals".
     */
    private static function stripType(string $text): string
    {
        $depth  = 0;
        $length = mb_strlen($text);
        for ($i = 0; $i < $length; ++$i) {
            $char = mb_substr($text, $i, 1);
            if (in_array($char, ['<', '(', '[', '{'], true)) {
                ++$depth;
            } elseif (in_array($char, ['>', ')', ']', '}'], true)) {
                --$depth;
            } elseif ($depth === 0 && preg_match('/\s/', $char) === 1) {
                return mb_trim(mb_substr($text, $i));
            }
        }

        return '';
    }
}
