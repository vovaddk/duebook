<?php

namespace App\Rules;

use App\Services\InvoiceCalculator;
use App\Support\Money\Decimal;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use InvalidArgumentException;

/** A number typed by a person, checked with the same parser that will store it. */
final readonly class DecimalInput implements ValidationRule
{
    /** @param int $min Smallest and largest value allowed, as stored integers. */
    public function __construct(private int $scale, private int $min, private int $max) {}

    public static function money(): self
    {
        return new self(2, 0, 1_000_000_000);
    }

    /** A payment can cover the largest invoice there is, with tax. */
    public static function payment(): self
    {
        return new self(2, 1, 2 * InvoiceCalculator::MAX_SUBTOTAL_MINOR);
    }

    public static function quantity(int $min = 1): self
    {
        return new self(3, $min, 100_000_000);
    }

    public static function percent(): self
    {
        return new self(2, 0, 10_000);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            $parsed = Decimal::parse(is_string($value) ? $value : '', $this->scale);
        } catch (InvalidArgumentException) {
            $fail('validation.decimal_input')->translate(['scale' => $this->scale]);

            return;
        }

        if ($parsed < $this->min) {
            $fail($this->min === 1 ? 'validation.decimal_positive' : 'validation.decimal_min')->translate(['min' => Decimal::toString($this->min, $this->scale, trim: true)]);
        }

        if ($parsed > $this->max) {
            $fail('validation.decimal_max')->translate(['max' => Decimal::toString($this->max, $this->scale, trim: true)]);
        }
    }
}
