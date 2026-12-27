<?php

namespace App\Support\Money;

use Brick\Math\BigInteger;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Integer arithmetic for money. Intermediate products can exceed 64 bits, where PHP would
 * silently switch to floats, so they are computed with arbitrary-precision integers.
 */
final class Arithmetic
{
    /**
     * value × numerator ÷ denominator, with halves rounded away from zero.
     */
    public static function mulDiv(int $value, int $numerator, int $denominator): int
    {
        return BigInteger::of($value)
            ->multipliedBy($numerator)
            ->dividedBy($denominator, RoundingMode::HalfUp)
            ->toInt();
    }

    /**
     * Split an amount in proportion to the weights so that the parts add up to it exactly.
     *
     * Every part is first rounded down. The leftover minor units go to the parts with the
     * largest remainders; equal remainders are resolved in favour of the earlier part.
     *
     * @param  list<int>  $weights
     * @return list<int>
     */
    public static function allocate(int $amount, array $weights): array
    {
        if ($amount < 0) {
            throw new InvalidArgumentException('Only a non-negative amount can be allocated.');
        }

        foreach ($weights as $weight) {
            if ($weight < 0) {
                throw new InvalidArgumentException('Weights cannot be negative.');
            }
        }

        $total = array_sum($weights);

        if ($total === 0) {
            if ($amount !== 0) {
                throw new InvalidArgumentException('Cannot allocate an amount across zero weights.');
            }

            return array_map(static fn (): int => 0, $weights);
        }

        $parts = [];
        $remainders = [];

        foreach ($weights as $index => $weight) {
            [$quotient, $remainder] = BigInteger::of($amount)->multipliedBy($weight)->quotientAndRemainder($total);
            $parts[$index] = $quotient->toInt();
            $remainders[$index] = $remainder->toInt();
        }

        $leftover = $amount - array_sum($parts);
        $order = array_keys($weights);
        usort($order, static fn (int $a, int $b): int => $remainders[$b] <=> $remainders[$a] ?: $a <=> $b);

        foreach (array_slice($order, 0, $leftover) as $index) {
            $parts[$index]++;
        }

        return array_values($parts);
    }
}
