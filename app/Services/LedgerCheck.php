<?php

namespace App\Services;

use App\Enums\InvoiceKind;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentKind;
use App\Models\Allocation;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;

/** Re-derives the ledger from raw rows and lists everything that does not add up. */
final readonly class LedgerCheck
{
    public function __construct(private InvoiceCalculator $calculator) {}

    /** @return list<string> */
    public function problems(): array
    {
        $problems = [];

        foreach (Invoice::query()->withBalance()->with('lines')->where('status', InvoiceStatus::Issued)->lazyById() as $invoice) {
            $lines = $invoice->lines;

            if ($invoice->isCreditNote()) {
                if ($lines->sum('net_minor') + $invoice->tax_minor !== $invoice->total_minor) {
                    $problems[] = "{$invoice->number}: lines and tax do not add up to the total.";
                }

                continue;
            }

            $inputs = array_values($lines->map(static fn (InvoiceLine $line): array => [
                'quantity_milli' => $line->quantity_milli, 'unit_price_minor' => $line->unit_price_minor, 'tax_rate_bp' => $line->tax_rate_bp,
            ])->all());

            if ($this->calculator->calculate($inputs, $invoice->discount_type, $invoice->discount_value)['total_minor'] !== $invoice->total_minor) {
                $problems[] = "{$invoice->number}: the stored total differs from its lines.";
            }

            if ($invoice->balanceMinor() < 0 || $invoice->allocatedMinor() < 0) {
                $problems[] = "{$invoice->number}: more money or credit is assigned than the invoice needs.";
            }
        }

        foreach (Payment::query()->withRemainder()->where('kind', PaymentKind::Payment)->lazyById() as $payment) {
            if ($payment->unallocatedMinor() < 0) {
                $problems[] = "Payment #{$payment->id}: more was assigned or returned than received.";
            }
        }

        $held = DB::query()->fromSub(
            Allocation::query()->toBase()->groupBy('payment_id', 'invoice_id')->selectRaw('payment_id, invoice_id, sum(amount_minor) as held'), 'pairs',
        )->where('held', '<', 0)->count();

        if ($held > 0) {
            $problems[] = "{$held} payment-invoice pairs hold a negative amount.";
        }

        return [...$problems, ...$this->numberingProblems()];
    }

    /** @return list<string> */
    private function numberingProblems(): array
    {
        $problems = [];

        foreach (InvoiceKind::cases() as $kind) {
            $years = Invoice::query()->where('kind', $kind)->where('status', InvoiceStatus::Issued)->groupBy('number_year')
                ->selectRaw('number_year, count(*) as documents, min(number_seq) as first, max(number_seq) as last')->toBase()->get();

            foreach ($years as $year) {
                if ((int) $year->first !== 1 || (int) $year->last !== (int) $year->documents) {
                    $problems[] = "{$kind->value} {$year->number_year}: the numbering has a gap.";
                }
            }
        }

        return $problems;
    }
}
