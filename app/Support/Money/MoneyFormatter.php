<?php

namespace App\Support\Money;

/**
 * Formats amounts for PDFs and emails. Written out by hand so that a document looks the same
 * on every machine, whatever ICU version PHP was built with.
 */
final class MoneyFormatter
{
    public static function amount(int $minor, string $locale): string
    {
        [$integer, $fraction] = explode('.', Decimal::toString(abs($minor), 2));
        [$group, $point] = self::separators($locale);
        $grouped = strrev(implode(strrev($group), str_split(strrev($integer), 3)));

        return ($minor < 0 ? "\u{2212}" : '').$grouped.$point.$fraction;
    }

    public static function money(int $minor, string $currency, string $locale): string
    {
        return self::amount($minor, $locale)."\u{00A0}".$currency;
    }

    public static function quantity(int $milli, string $locale): string
    {
        return str_replace('.', self::separators($locale)[1], Decimal::toString($milli, 3, trim: true));
    }

    public static function percent(int $basisPoints, string $locale): string
    {
        return str_replace('.', self::separators($locale)[1], Decimal::toString($basisPoints, 2, trim: true)).'%';
    }

    /** @return array{string, string} */
    private static function separators(string $locale): array
    {
        return $locale === 'uk' ? ["\u{00A0}", ','] : [',', '.'];
    }
}
