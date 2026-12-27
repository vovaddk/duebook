<?php

namespace App\Http\Presenters;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Services\PartySnapshot;
use App\Support\Money\Decimal;

/** Shapes invoices for the interface. Amounts stay integers; the browser only formats them. */
final class InvoicePresenter
{
    /** @return array<string, mixed> */
    public static function row(Invoice $invoice, Company $company): array
    {
        $today = $company->today();

        return [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'customer' => $invoice->customer->only(['id', 'name']),
            'issue_date' => $invoice->issue_date?->toDateString(),
            'due_date' => $invoice->due_date?->toDateString(),
            'state' => $invoice->state($today)->value,
            'days_overdue' => max(0, $invoice->daysOverdue($today)),
            'total_minor' => $invoice->total_minor,
            'balance_minor' => $invoice->isDraft() ? 0 : $invoice->balanceMinor(),
        ];
    }

    /** @return array<string, mixed> The document itself: safe to show to the customer too. */
    public static function document(Invoice $invoice): array
    {
        return [
            'kind' => $invoice->kind->value,
            'number' => $invoice->number,
            'currency' => $invoice->currency,
            'issue_date' => $invoice->issue_date?->toDateString(),
            'due_date' => $invoice->due_date?->toDateString(),
            'payment_terms_days' => $invoice->payment_terms_days,
            ...PartySnapshot::of($invoice),
            'notes' => $invoice->notes,
            'correction_reason' => $invoice->correction_reason,
            'subtotal_minor' => $invoice->subtotal_minor,
            'discount_minor' => $invoice->discount_minor,
            'tax_minor' => $invoice->tax_minor,
            'total_minor' => $invoice->total_minor,
            'tax_breakdown' => $invoice->tax_breakdown,
            'lines' => $invoice->lines->map(static fn (InvoiceLine $line): array => $line->only([
                'id', 'position', 'description', 'quantity_milli', 'unit', 'unit_price_minor', 'tax_rate_bp', 'gross_minor',
            ]))->all(),
        ];
    }

    /** @return array<string, mixed> Draft values as the strings a form field holds. */
    public static function form(Invoice $invoice): array
    {
        return [
            'customer_id' => $invoice->customer_id,
            'payment_terms_days' => $invoice->payment_terms_days,
            'discount_type' => $invoice->discount_type->value,
            'discount_value' => Decimal::toString($invoice->discount_value, 2, trim: true),
            'notes' => $invoice->notes ?? '',
            'lock_version' => $invoice->lock_version,
            'lines' => $invoice->lines->map(static fn (InvoiceLine $line): array => [
                'description' => $line->description,
                'quantity' => Decimal::toString($line->quantity_milli, 3, trim: true),
                'unit' => $line->unit ?? '',
                'unit_price' => Decimal::toString($line->unit_price_minor, 2),
                'tax_rate' => Decimal::toString($line->tax_rate_bp, 2, trim: true),
            ])->all(),
        ];
    }
}
