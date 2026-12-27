<?php

namespace App\Support\Money;

use InvalidArgumentException;

/**
 * Converts between what people type ("1 234,56") and the integers the application stores.
 * No step goes through a float.
 */
final class Decimal
{
    /**
     * Parse a non-negative decimal with at most $scale fraction digits into an integer.
     *
     * Accepts a dot or a comma as the decimal separator and spaces as thousands separators.
     * Extra fraction digits are an error, not something to round: a typed price must never
     * change silently.
     */
    public static function parse(string $input, int $scale): int
    {
        $value = str_replace(',', '.', self::withoutSpaces($input));

        if (preg_match('/^(\d{1,15})(?:\.(\d{1,'.$scale.'}))?$/', $value, $match) !== 1) {
            throw new InvalidArgumentException('Not a valid number.');
        }

        return (int) ($match[1].str_pad($match[2] ?? '', $scale, '0'));
    }

    /**
     * Parse a signed amount from a bank statement, where either separator may group thousands:
     * "1,234.56", "1.234,56", "-1 234,56".
     */
    public static function parseStatementAmount(string $input): int
    {
        $value = str_replace("\u{2212}", '-', self::withoutSpaces($input));
        $negative = str_starts_with($value, '-');
        $value = ltrim($value, '+-');

        // The last separator followed by one or two digits is the decimal one.
        if (preg_match('/^(.*?)(?:[.,](\d{1,2}))?$/', $value, $match) !== 1) {
            throw new InvalidArgumentException('Not a valid amount.');
        }

        $integer = $match[1];
        $separators = count_chars((string) preg_replace('/\d/', '', $integer), 3);

        if (preg_match('/^(\d{1,12}|\d{1,3}(?:[.,\']\d{3}){1,3})$/', $integer) !== 1 || strlen($separators) > 1) {
            throw new InvalidArgumentException('Not a valid amount.');
        }

        $minor = (int) (preg_replace('/\D/', '', $integer).str_pad($match[2] ?? '', 2, '0'));

        return $negative ? -$minor : $minor;
    }

    /** Render an integer as a plain decimal string: 123456 with scale 2 is "1234.56". */
    public static function toString(int $value, int $scale, bool $trim = false): string
    {
        $digits = str_pad((string) abs($value), $scale + 1, '0', STR_PAD_LEFT);
        $integer = substr($digits, 0, -$scale);
        $fraction = substr($digits, -$scale);

        if ($trim) {
            $fraction = rtrim($fraction, '0');
        }

        return ($value < 0 ? '-' : '').$integer.($fraction === '' ? '' : '.'.$fraction);
    }

    private static function withoutSpaces(string $input): string
    {
        return (string) preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', $input);
    }
}
