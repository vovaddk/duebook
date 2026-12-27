<?php

namespace App\Services;

use App\Exceptions\RuleViolation;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Support\Money\Arithmetic;
use Illuminate\Support\Collection;

/**
 * Works out what a credit note takes back from an invoice.
 *
 * Rounding each partial credit on its own would leave stray minor units behind. Instead every
 * amount is the difference between two running totals: what should be credited after this note,
 * minus what should have been credited before it. Whatever the split, crediting everything gives
 * back exactly the invoice total.
 *
 * @phpstan-type CreditLine array{source: InvoiceLine, quantity_milli: int, gross_minor: int, discount_minor: int, net_minor: int}
 */
final class CreditNoteCalculator
{
    /**
     * @param  array<int, int>  $quantities  Quantity to credit in thousandths, by invoice line id.
     * @return array{lines: list<CreditLine>, tax_breakdown: list<array{rate_bp: int, base_minor: int, tax_minor: int}>, subtotal_minor: int, discount_minor: int, tax_minor: int, total_minor: int}
     */
    public function calculate(Invoice $invoice, array $quantities): array
    {
        /** @var Collection<int, InvoiceLine> $sourceLines */
        $sourceLines = $invoice->lines()->get()->keyBy('id');
        $before = $this->creditedQuantities($invoice);

        if (array_diff_key($quantities, $sourceLines->all()) !== []) {
            throw new RuleViolation('credit_line_unknown');
        }

        $lines = [];
        $netBefore = [];
        $netAfter = [];

        foreach ($sourceLines as $id => $source) {
            $was = $before[$id] ?? 0;
            $now = $was + ($quantities[$id] ?? 0);

            if ($now > $source->quantity_milli) {
                throw new RuleViolation('credit_exceeds_quantity', ['line' => $source->description]);
            }

            $gross = $this->share($source->gross_minor, $now, $source) - $this->share($source->gross_minor, $was, $source);
            $netWas = $this->share($source->net_minor, $was, $source);
            $netNow = $this->share($source->net_minor, $now, $source);
            $rate = $source->tax_rate_bp;
            $netBefore[$rate] = ($netBefore[$rate] ?? 0) + $netWas;
            $netAfter[$rate] = ($netAfter[$rate] ?? 0) + $netNow;

            if ($now > $was) {
                $net = $netNow - $netWas;
                $lines[] = [
                    'source' => $source, 'quantity_milli' => $now - $was,
                    'gross_minor' => max($gross, $net), 'discount_minor' => max($gross, $net) - $net, 'net_minor' => $net,
                ];
            }
        }

        $breakdown = [];

        foreach ($invoice->tax_breakdown as $group) {
            $rate = $group['rate_bp'];
            $base = $netAfter[$rate] - $netBefore[$rate];

            if ($base > 0) {
                $breakdown[] = [
                    'rate_bp' => $rate,
                    'base_minor' => $base,
                    'tax_minor' => Arithmetic::mulDiv($group['tax_minor'], $netAfter[$rate], $group['base_minor'])
                        - Arithmetic::mulDiv($group['tax_minor'], $netBefore[$rate], $group['base_minor']),
                ];
            }
        }

        $subtotal = array_sum(array_column($lines, 'gross_minor'));
        $discount = array_sum(array_column($lines, 'discount_minor'));
        $tax = array_sum(array_column($breakdown, 'tax_minor'));

        return [
            'lines' => $lines, 'tax_breakdown' => $breakdown, 'subtotal_minor' => $subtotal,
            'discount_minor' => $discount, 'tax_minor' => $tax, 'total_minor' => $subtotal - $discount + $tax,
        ];
    }

    /** @return array<int, int> Quantity already credited, by invoice line id. */
    public function creditedQuantities(Invoice $invoice): array
    {
        $result = [];
        $rows = InvoiceLine::query()
            ->whereIn('invoice_id', $invoice->creditNotes()->select('id'))
            ->groupBy('source_line_id')
            ->selectRaw('source_line_id, sum(quantity_milli) as credited')
            ->toBase()->get();

        foreach ($rows as $row) {
            $result[(int) $row->source_line_id] = (int) $row->credited;
        }

        return $result;
    }

    private function share(int $amount, int $quantity, InvoiceLine $line): int
    {
        return Arithmetic::mulDiv($amount, $quantity, $line->quantity_milli);
    }
}
