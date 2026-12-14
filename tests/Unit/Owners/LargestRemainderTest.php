<?php

declare(strict_types=1);

use App\Services\Owners\LargestRemainder;
use Brick\Math\BigInteger;

/**
 * @param  array<int|string, BigInteger>  $parts
 * @return array<int|string, string>
 */
function asStrings(array $parts): array
{
    return array_map(static fn (BigInteger $part): string => (string) $part, $parts);
}

test('RM100.00 across three equal weights adds up to exactly RM100.00, the extra sen goes to the first key', function () {
    $parts = LargestRemainder::split(BigInteger::of(10000), [1 => 1, 2 => 1, 3 => 1]);

    expect(asStrings($parts))->toBe([1 => '3334', 2 => '3333', 3 => '3333'])
        ->and((string) array_reduce($parts, fn (BigInteger $sum, BigInteger $part) => $sum->plus($part), BigInteger::zero()))->toBe('10000');
});

test('unequal weights get their proportion, and the largest remainder takes the leftover sen', function () {
    expect(asStrings(LargestRemainder::split(BigInteger::of(100), ['a' => 3, 'b' => 1])))->toBe(['a' => '75', 'b' => '25']);
    // 10 sen by 2:1:1 -> 5, 2.5, 2.5. The two halves tie, so the earlier key takes the extra sen.
    expect(asStrings(LargestRemainder::split(BigInteger::of(10), ['x' => 2, 'y' => 1, 'z' => 1])))->toBe(['x' => '5', 'y' => '3', 'z' => '2']);
});

test('the tie break follows the order of the weights, not the keys', function () {
    expect(asStrings(LargestRemainder::split(BigInteger::of(10000), [9 => 1, 3 => 1, 5 => 1])))->toBe([9 => '3334', 3 => '3333', 5 => '3333']);
});

test('a zero weight gets nothing, even when sen are left over', function () {
    expect(asStrings(LargestRemainder::split(BigInteger::of(1), ['a' => 0, 'b' => 1, 'c' => 1])))->toBe(['a' => '0', 'b' => '1', 'c' => '0']);
});

test('the parts always add up to the total, for many totals and weights', function () {
    mt_srand(17);

    for ($run = 0; $run < 300; $run++) {
        $weights = array_map(fn () => mt_rand(0, 40), range(1, mt_rand(1, 9)));
        if (array_sum($weights) === 0) {
            $weights[0] = 1;
        }
        $total = BigInteger::of(mt_rand(0, 5_000_000));
        $parts = LargestRemainder::split($total, $weights);

        expect((string) array_reduce($parts, fn (BigInteger $sum, BigInteger $part) => $sum->plus($part), BigInteger::zero()))->toBe((string) $total);
    }
});

test('weights that cannot share anything are refused', function () {
    expect(fn () => LargestRemainder::split(BigInteger::of(100), [0, 0]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => LargestRemainder::split(BigInteger::of(-1), [1]))->toThrow(InvalidArgumentException::class);
});
