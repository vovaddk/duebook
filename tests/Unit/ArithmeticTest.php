<?php

use App\Support\Money\Arithmetic;

it('rounds halves away from zero', function (int $value, int $numerator, int $denominator, int $expected) {
    expect(Arithmetic::mulDiv($value, $numerator, $denominator))->toBe($expected);
})->with([
    'half goes up' => [1, 1, 2, 1],
    'below half goes down' => [149, 1, 100, 1],
    'exactly half of a cent' => [105, 1000, 10000, 11],
    'negative half goes away from zero' => [-1, 1, 2, -1],
    'no rounding needed' => [200, 3, 2, 300],
]);

it('stays exact where a 64-bit product would overflow', function () {
    expect(Arithmetic::mulDiv(1_000_000_000_000, 999_999_999_999, 1_000_000_000_000))->toBe(999_999_999_999);
});

it('gives the leftover units to the largest remainders', function () {
    // 100 across 1:1:1 is 33.33 each; the first part takes the extra unit.
    expect(Arithmetic::allocate(100, [1, 1, 1]))->toBe([34, 33, 33])
        // 10 across 6:3:3 is 5, 2.5 and 2.5.
        ->and(Arithmetic::allocate(10, [6, 3, 3]))->toBe([5, 3, 2])
        ->and(Arithmetic::allocate(0, [5, 5]))->toBe([0, 0])
        ->and(Arithmetic::allocate(0, [0, 0]))->toBe([0, 0])
        ->and(Arithmetic::allocate(7, [0, 1]))->toBe([0, 7]);
});

it('always hands out exactly the amount, within one unit of the fair share', function () {
    mt_srand(20261227);

    for ($run = 0; $run < 500; $run++) {
        $weights = array_map(static fn () => mt_rand(0, 5_000_000), range(1, mt_rand(1, 12)));
        $weights[0]++;
        $amount = mt_rand(0, array_sum($weights));
        $parts = Arithmetic::allocate($amount, $weights);

        expect(array_sum($parts))->toBe($amount);

        foreach ($parts as $index => $part) {
            $fair = $amount * $weights[$index] / array_sum($weights);
            expect(abs($part - $fair))->toBeLessThan(1.0)->and($part)->toBeLessThanOrEqual($weights[$index]);
        }
    }
});

it('refuses impossible allocations', function (int $amount, array $weights) {
    Arithmetic::allocate($amount, $weights);
})->with([[-1, [1]], [1, [0, 0]], [1, [-1, 2]]])->throws(InvalidArgumentException::class);
