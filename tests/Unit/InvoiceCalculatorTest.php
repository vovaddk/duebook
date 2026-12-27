<?php

use App\Enums\DiscountType;
use App\Exceptions\RuleViolation;
use App\Services\InvoiceCalculator;

function calculate(array $lines, DiscountType $type = DiscountType::Percent, int $discount = 0): array
{
    return (new InvoiceCalculator)->calculate($lines, $type, $discount);
}

it('computes tax once per rate, not once per line', function () {
    // Three lines of 0.33 at 20%: per line that is 0.07 × 3 = 0.21, from the sum it is 0.20.
    $result = calculate([line(33, tax: 2000), line(33, tax: 2000), line(33, tax: 2000)]);

    expect($result['tax_minor'])->toBe(20)->and($result['total_minor'])->toBe(119);
});

it('keeps every tax rate apart', function () {
    $result = calculate([line(10000, tax: 2000), line(5000, tax: 700), line(1000)]);

    expect($result['tax_breakdown'])->toBe([
        ['rate_bp' => 2000, 'base_minor' => 10000, 'tax_minor' => 2000],
        ['rate_bp' => 700, 'base_minor' => 5000, 'tax_minor' => 350],
        ['rate_bp' => 0, 'base_minor' => 1000, 'tax_minor' => 0],
    ])->and($result['total_minor'])->toBe(18350);
});

it('splits a percentage discount across the lines without losing a cent', function () {
    $result = calculate([line(3333), line(3333), line(3334)], DiscountType::Percent, 1050);

    expect($result['discount_minor'])->toBe(1050)
        ->and(array_sum(array_column($result['lines'], 'discount_minor')))->toBe(1050)
        ->and($result['total_minor'])->toBe(8950);
});

it('takes a fixed discount off before tax', function () {
    $result = calculate([line(10000, tax: 2000)], DiscountType::Amount, 2500);

    expect($result['tax_minor'])->toBe(1500)->and($result['total_minor'])->toBe(9000);
});

it('rounds fractional quantities to a cent', function () {
    expect(calculate([line(999, 333)])['total_minor'])->toBe(333)
        ->and(calculate([line(1, 500)])['total_minor'])->toBe(1)
        ->and(calculate([line(1, 499)])['total_minor'])->toBe(0);
});

it('refuses a discount above the subtotal and absurdly large invoices', function () {
    expect(fn () => calculate([line(100)], DiscountType::Amount, 101))->toThrow(RuleViolation::class, 'discount_exceeds_subtotal')
        ->and(fn () => calculate([line(1_000_000_000, 100_000_000), line(1)]))->toThrow(RuleViolation::class, 'invoice_too_large');
});

it('always adds up', function () {
    mt_srand(7);

    for ($run = 0; $run < 300; $run++) {
        $lines = array_map(static fn () => line(mt_rand(0, 99999), mt_rand(1, 20000), [0, 700, 2000][mt_rand(0, 2)]), range(1, mt_rand(1, 8)));
        $result = calculate($lines, DiscountType::Percent, mt_rand(0, 10000));
        $net = array_sum(array_column($result['lines'], 'net_minor'));

        expect($net)->toBe($result['subtotal_minor'] - $result['discount_minor'])
            ->and(array_sum(array_column($result['tax_breakdown'], 'base_minor')))->toBe($net)
            ->and($result['total_minor'])->toBe($net + $result['tax_minor'])
            ->and(min(array_column($result['lines'], 'net_minor')))->toBeGreaterThanOrEqual(0);
    }
});
