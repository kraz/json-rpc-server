<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Params;

use Kraz\JsonRpcServer\Exception\InvalidParamsException;
use Kraz\JsonRpcServer\Invocation;
use Kraz\JsonRpcServer\Method\ParameterDescriptor;
use LogicException;

use function array_diff_key;
use function array_is_list;
use function array_key_exists;
use function array_keys;
use function array_slice;
use function count;
use function is_array;
use function lcfirst;
use function sprintf;

final readonly class ArgumentResolver implements ArgumentResolverInterface
{
    public function __construct(
        private ValueConverterInterface $converter = new ValueConverter(),
    ) {
    }

    /** @inheritDoc */
    public function resolve(Invocation $invocation): array
    {
        $params = $invocation->request->params;
        $named  = $invocation->request->namedParams;

        $arguments = [];
        $byName    = false;
        $position  = 0;
        $known     = [];
        $variadic  = false;

        foreach ($invocation->method->parameters as $parameter) {
            if ($parameter->inject !== null) {
                $value = match ($parameter->inject) {
                    ParameterDescriptor::INJECT_CONTEXT => $invocation->context,
                    ParameterDescriptor::INJECT_REQUEST => $invocation->request,
                    ParameterDescriptor::INJECT_METHOD => $invocation->method,
                    ParameterDescriptor::INJECT_IDENTITY => $invocation->context->identity,
                    default => throw new LogicException(sprintf('Unknown injection "%s".', $parameter->inject)),
                };
                if ($value === null && ! $parameter->type->nullable) {
                    throw new LogicException(sprintf('The method "%s" expects the identity of the caller in "$%s", but the caller is anonymous. Restrict the access to the method, or make the parameter nullable.', $invocation->method->name, $parameter->name));
                }

                if ($byName) {
                    $arguments[$parameter->name] = $value;
                } else {
                    $arguments[] = $value;
                }

                continue;
            }

            $known[$parameter->name] = true;

            if ($parameter->variadic) {
                $variadic = true;
                $rest     = $named ? ($params[$parameter->name] ?? []) : array_slice($params, $position);
                if (! is_array($rest) || ! array_is_list($rest)) {
                    throw $this->invalid(sprintf('The parameter "%s" must be an array.', $parameter->name), $parameter->name);
                }

                if ($rest !== [] && $byName) {
                    throw $this->invalid(sprintf('The parameter "%s" cannot be used when an optional parameter before it is left out.', $parameter->name), $parameter->name);
                }

                foreach ($rest as $index => $value) {
                    $arguments[] = $this->converter->convert($value, $parameter->type, sprintf('%s[%d]', $parameter->name, $index));
                }

                $position = count($params);
                continue;
            }

            $exists = $named ? array_key_exists($parameter->name, $params) : $position < count($params);
            if (! $exists) {
                if (! $parameter->optional) {
                    throw $this->invalid(sprintf('The parameter "%s" is required.', $parameter->name), $parameter->name);
                }

                // The default of the PHP signature applies; everything after it is passed by name.
                $byName = true;
                ++$position;
                continue;
            }

            $value = $this->converter->convert($params[$named ? $parameter->name : $position], $parameter->type, $parameter->name);
            ++$position;

            if ($byName) {
                $arguments[$parameter->name] = $value;
            } else {
                $arguments[] = $value;
            }
        }

        if ($named) {
            $unknown = array_keys(array_diff_key($params, $known));
            if ($unknown !== []) {
                throw $this->invalid(sprintf('Unknown parameter "%s".', $unknown[0]), (string) $unknown[0]);
            }
        } elseif (! $variadic && count($params) > count($known)) {
            throw new InvalidParamsException(sprintf('Invalid params: too many parameters, the method accepts %d.', count($known)));
        }

        return $arguments;
    }

    private function invalid(string $reason, string $parameter): InvalidParamsException
    {
        return new InvalidParamsException('Invalid params: ' . lcfirst($reason), ['parameter' => $parameter]);
    }
}
