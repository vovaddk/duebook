import { usePage } from '@inertiajs/react';
import type { Locale } from '@/types';

/** Stored integer to a decimal string: 123456 with scale 2 is "1234.56". Never goes through a float. */
export function toDecimal(value: number, scale: number): string {
    const digits = String(Math.abs(value)).padStart(scale + 1, '0');

    return `${value < 0 ? '-' : ''}${digits.slice(0, -scale)}.${digits.slice(-scale)}`;
}

/** The same without trailing zeros, for form fields: "2.5", "20". */
export function toInput(value: number, scale: number): string {
    return toDecimal(value, scale).replace(/\.?0+$/, '');
}

export function createFormatters(locale: Locale, currency: string | undefined) {
    const tag = locale === 'uk' ? 'uk-UA' : 'en-GB';
    // Intl reads decimal strings exactly; the type only accepts strings that look like numbers.
    const number = (text: string, options: Intl.NumberFormatOptions) =>
        new Intl.NumberFormat(tag, options).format(text as Intl.StringNumericLiteral);
    const day = new Intl.DateTimeFormat(tag, { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
    const moment = new Intl.DateTimeFormat(tag, { dateStyle: 'medium', timeStyle: 'short' });

    return {
        /** With the currency, for amounts that stand on their own. */
        money: (minor: number, code = currency ?? 'UAH') =>
            number(toDecimal(minor, 2), { style: 'currency', currency: code, minimumFractionDigits: 2 }),
        /** Without it, for columns that name the currency in the heading. */
        amount: (minor: number) => number(toDecimal(minor, 2), { minimumFractionDigits: 2 }),
        quantity: (milli: number) => number(toDecimal(milli, 3), { maximumFractionDigits: 3 }),
        percent: (basisPoints: number) => `${number(toDecimal(basisPoints, 2), { maximumFractionDigits: 2 })}%`,
        date: (date: string | null) => (date === null ? '—' : day.format(new Date(`${date}T00:00:00Z`))),
        dateTime: (timestamp: string) => moment.format(new Date(timestamp)),
    };
}

export function useFormat() {
    const { locale, company } = usePage().props;

    return createFormatters(locale, company?.currency);
}
