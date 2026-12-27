<?php

namespace App\Services;

use App\Models\BankTransaction;
use App\Models\Invoice;
use Illuminate\Support\Collection;

/**
 * Suggests which invoice a bank payment is for, and says why. It only suggests: nothing is
 * recorded until a person confirms.
 *
 * @phpstan-type Suggestion array{invoice: Invoice, score: int, reasons: list<string>}
 */
final class BankMatcher
{
    private const int MINIMUM = 25;

    /**
     * @param  Collection<int, Invoice>  $invoices  Outstanding invoices with customers and balances.
     * @return list<Suggestion> The best three, strongest first.
     */
    public function suggest(BankTransaction $transaction, Collection $invoices): array
    {
        $suggestions = [];

        foreach ($invoices as $invoice) {
            $reasons = $this->reasons($transaction, $invoice);
            $score = array_sum($reasons);

            if ($score >= self::MINIMUM) {
                $suggestions[] = ['invoice' => $invoice, 'score' => $score, 'reasons' => array_keys($reasons)];
            }
        }

        usort($suggestions, static fn (array $a, array $b): int => [$b['score'], $a['invoice']->due_date, $a['invoice']->id] <=> [$a['score'], $b['invoice']->due_date, $b['invoice']->id]);

        return array_slice($suggestions, 0, 3);
    }

    /** @return array<string, int> */
    private function reasons(BankTransaction $transaction, Invoice $invoice): array
    {
        $reasons = [];

        if ($this->mentions((string) $transaction->description, (string) $invoice->number)) {
            $reasons['number'] = 60;
        }

        if ($transaction->amount_minor === $invoice->balanceMinor()) {
            $reasons['amount'] = 30;
        }

        $taxId = $invoice->customer->tax_id;

        if ($taxId !== null && $taxId !== '' && $taxId === $transaction->counterparty_tax_id) {
            $reasons['tax_id'] = 40;
        } elseif ($this->sameName((string) $transaction->counterparty, $invoice->customer->name)) {
            $reasons['name'] = 25;
        }

        return $reasons;
    }

    /**
     * People write "inv 2026 1" for INV-2026-0001, so separators and leading zeros are optional.
     * A longer number that merely starts the same way does not count.
     */
    private function mentions(string $text, string $number): bool
    {
        $parts = explode('-', $number);
        $sequence = ltrim((string) array_pop($parts), '0');
        $prefix = implode('[\s\-_\/№#]*', array_map(static fn (string $part): string => preg_quote($part, '/'), $parts));

        return preg_match('/(?<![\p{L}\d])'.$prefix.'[\s\-_\/№#]*0*'.$sequence.'(?!\d)/iu', $text) === 1;
    }

    private function sameName(string $a, string $b): bool
    {
        $a = $this->normalize($a);
        $b = $this->normalize($b);

        return $a !== '' && $a === $b;
    }

    private function normalize(string $name): string
    {
        $name = (string) preg_replace('/[^\p{L}\d\s]+/u', ' ', mb_strtolower($name));
        $words = preg_split('/\s+/u', $name, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode(' ', array_diff($words, ['тов', 'фоп', 'пп', 'ат', 'llc', 'ltd', 'inc', 'gmbh']));
    }
}
