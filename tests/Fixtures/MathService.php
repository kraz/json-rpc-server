<?php

declare(strict_types=1);

namespace Kraz\JsonRpcServer\Tests\Fixtures;

use DateTimeImmutable;
use DomainException;
use Kraz\JsonRpcServer\Attribute\JsonRpcMethod;
use Kraz\JsonRpcServer\Attribute\JsonRpcService;
use Kraz\JsonRpcServer\Context;
use Kraz\JsonRpcServer\Exception\JsonRpcException;

use function array_sum;
use function implode;

use const NAN;

#[JsonRpcService('math', description: 'Arithmetic')]
final class MathService
{
    /** @var list<string> */
    public array $log = [];

    /**
     * Subtracts one number from another.
     *
     * @param int $minuend    the number to subtract from
     * @param int $subtrahend the number to subtract
     *
     * @return int the difference
     */
    #[JsonRpcMethod]
    public function subtract(int $minuend, int $subtrahend): int
    {
        return $minuend - $subtrahend;
    }

    #[JsonRpcMethod(description: 'Adds numbers.')]
    public function sum(int|float ...$numbers): int|float
    {
        return array_sum($numbers);
    }

    #[JsonRpcMethod]
    public function divide(float $dividend, float $divisor): float
    {
        if ($divisor === 0.0) {
            throw new JsonRpcException('Division by zero', 1001, ['dividend' => $dividend]);
        }

        return $dividend / $divisor;
    }

    #[JsonRpcMethod]
    public function power(int $base, int $exponent = 2, bool $negate = false): int
    {
        return ($negate ? -1 : 1) * $base ** $exponent;
    }

    #[JsonRpcMethod('update')]
    public function record(Context $context, string ...$values): void
    {
        $this->log[] = $context->transport . ':' . implode(',', $values);
    }

    /** @return array<string, int|string|null> where the point ended up */
    #[JsonRpcMethod]
    public function move(Point $point, Color $color = Color::Red, DateTimeImmutable|null $at = null): array
    {
        return ['x' => $point->x + 1, 'y' => $point->y, 'label' => $point->label, 'pointColor' => $point->color?->value, 'color' => $color->value, 'at' => $at?->format('Y-m-d')];
    }

    #[JsonRpcMethod]
    public function fail(): never
    {
        throw new DomainException('The secret reason');
    }

    #[JsonRpcMethod]
    public function resource(): mixed
    {
        return NAN;
    }

    public function notExposed(): string
    {
        return 'hidden';
    }
}
