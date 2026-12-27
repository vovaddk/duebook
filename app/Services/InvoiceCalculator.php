<?php

namespace App\Services;

use App\Enums\DiscountType;
use App\Exceptions\RuleViolation;
use App\Support\Money\Arithmetic;

/**
 * Turns invoice lines into totals. The only place where invoice amounts are computed.
 *
 * Rounding rule, in order:
 *  1. Each line is quantity × unit price, rounded to a minor unit.
 *  2. The document discount is computed once from the subtotal, then split across the lines by
 *     the largest-remainder method, so the parts always add up to the discount.
 *  3. Tax is computed once per tax rate, from the sum of the discounted lines with that rate.
 *
 * Halves are rounded away from zero.
 *
 * @phpstan-type LineInput array{quantity_milli: int, unit_price_minor: int, tax_rate_bp: int}
 * @phpstan-type LineAmounts array{gross_minor: int, discount_minor: int, net_minor: int}
 * @phpstan-type TaxGroup array{rate_bp: int, base_minor: int, tax_minor: int}
 * @phpstan-type Totals array{lines: list<LineAmounts>, tax_breakdown: list<TaxGroup>, subtotal_minor: int, discount_minor: int, tax_minor: int, total_minor: int}
 */
final class InvoiceCalculator
{
    /** 10 billion in major units. Keeps every stored sum far away from the 64-bit limit. */
    public const int MAX_SUBTOTAL_MINOR = 1_000_000_000_000;

    /**
     * @param  list<LineInput>  $lines
     * @param  int  $discountValue  Basis points for a percentage, minor units for a fixed amount.
     * @return Totals
     */
    public function calculate(array $lines, DiscountType $discountType, int $discountValue): array
    {
        $gross = [];
        $subtotal = 0;

        foreach ($lines as $line) {
            $amount = Arithmetic::mulDiv($line['quantity_milli'], $line['unit_price_minor'], 1000);
            $gross[] = $amount;
            $subtotal += $amount;

            if ($subtotal > self::MAX_SUBTOTAL_MINOR) {
                throw new RuleViolation('invoice_too_large');
            }
        }

        $discount = match ($discountType) {
            DiscountType::Percent => Arithmetic::mulDiv($subtotal, $discountValue, 10_000),
            DiscountType::Amount => $discountValue,
        };

        if ($discount > $subtotal) {
            throw new RuleViolation('discount_exceeds_subtotal');
        }

        $discounts = Arithmetic::allocate($discount, $gross);
        $amounts = [];
        $bases = [];

        foreach ($gross as $index => $lineGross) {
            $net = $lineGross - $discounts[$index];
            $rate = $lines[$index]['tax_rate_bp'];
            $amounts[] = ['gross_minor' => $lineGross, 'discount_minor' => $discounts[$index], 'net_minor' => $net];
            $bases[$rate] = ($bases[$rate] ?? 0) + $net;
        }

        krsort($bases);
        $breakdown = [];
        $tax = 0;

        foreach ($bases as $rate => $base) {
            $groupTax = Arithmetic::mulDiv($base, $rate, 10_000);
            $breakdown[] = ['rate_bp' => $rate, 'base_minor' => $base, 'tax_minor' => $groupTax];
            $tax += $groupTax;
        }

        return [
            'lines' => $amounts,
            'tax_breakdown' => $breakdown,
            'subtotal_minor' => $subtotal,
            'discount_minor' => $discount,
            'tax_minor' => $tax,
            'total_minor' => $subtotal - $discount + $tax,
        ];
    }
}
