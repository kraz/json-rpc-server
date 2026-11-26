<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Method;

use Kraz\JsonRpcServer\Exception\DefinitionException;

/**
 * The declared PHP type of a parameter or of a return value, reduced to
 * what can be cached and what matters when a JSON value is mapped onto it.
 */
final readonly class ParameterType implements \Stringable
{
    /**
     * @param list<string> $names    builtin type names and class names; empty means "mixed"
     * @param bool         $nullable whether null is an accepted value
     */
    public function __construct(
        public array $names = [],
        public bool $nullable = true,
    ) {
    }

    /**
     * @param \ReflectionClass<object>|null $scope the class "self" and "static" refer to
     */
    public static function fromReflection(?\ReflectionType $type, ?\ReflectionClass $scope = null): self
    {
        if (null === $type) {
            return new self();
        }

        if ($type instanceof \ReflectionIntersectionType) {
            throw new DefinitionException(\sprintf('Intersection types are not supported ("%s").', $type));
        }

        $names = [];
        foreach ($type instanceof \ReflectionUnionType ? $type->getTypes() : [$type] as $part) {
            if (!$part instanceof \ReflectionNamedType) {
                throw new DefinitionException(\sprintf('Intersection types are not supported ("%s").', $type));
            }

            $name = $part->getName();
            if ('mixed' === $name) {
                return new self();
            }
            if ('null' === $name) {
                continue;
            }
            if (\in_array($name, ['self', 'static'], true) && null !== $scope) {
                $name = $scope->getName();
            }
            $names[] = $name;
        }

        return new self($names, $type->allowsNull());
    }

    public function isMixed(): bool
    {
        return [] === $this->names;
    }

    public function __toString(): string
    {
        if ([] === $this->names) {
            return 'mixed';
        }

        return implode('|', $this->names).($this->nullable ? '|null' : '');
    }
}
