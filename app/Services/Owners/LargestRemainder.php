<?php

declare(strict_types=1);

namespace App\Services\Owners;

use Brick\Math\BigInteger;
use InvalidArgumentException;

/**
 * Splits a whole number of sen by integer weights so the parts add up to the total exactly. Each part gets its floor,
 * then the sen left over go one by one to the largest remainders. Equal remainders go to the key that comes first in
 * the weights array, so the caller's ordering decides, never the order requests arrive in.
 */
final class LargestRemainder
{
    /**
     * @param  array<int|string, int>  $weights  Non-negative weights. Their order is the tie-break order.
     * @return array<int|string, BigInteger>
     */
    public static function split(BigInteger $total, array $weights): array
    {
        $sum = array_sum($weights);

        if ($weights === [] || $sum <= 0 || $total->isNegative() || min($weights) < 0) {
            throw new InvalidArgumentException('Weights must be non-negative with a positive sum, and the total must not be negative.');
        }

        $parts = [];
        $remainders = [];
        $assigned = BigInteger::zero();

        foreach ($weights as $key => $weight) {
            [$quotient, $remainder] = $total->multipliedBy($weight)->quotientAndRemainder($sum);
            $parts[$key] = $quotient;
            $remainders[$key] = $remainder;
            $assigned = $assigned->plus($quotient);
        }

        $keys = array_keys($weights);
        $position = array_flip($keys);
        usort($keys, static fn (int|string $a, int|string $b): int => $remainders[$b]->compareTo($remainders[$a]) ?: $position[$a] <=> $position[$b]);

        // The leftover is smaller than the number of weights, and a zero weight has a zero remainder, so it gets none.
        foreach (array_slice($keys, 0, $total->minus($assigned)->toInt()) as $key) {
            $parts[$key] = $parts[$key]->plus(1);
        }

        return $parts;
    }
}
