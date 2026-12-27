<?php

namespace App\Actions\Invoices;

use App\Enums\InvoiceStatus;
use App\Exceptions\RuleViolation;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\User;
use App\Services\InvoiceCalculator;
use App\Services\InvoiceNumbering;
use App\Services\PartySnapshot;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

final readonly class IssueInvoice
{
    public function __construct(
        private InvoiceNumbering $numbering,
        private InvoiceCalculator $calculator,
        private Audit $audit,
    ) {}

    /**
     * Gives the draft its number and freezes it. Issuing an issued invoice changes nothing, so a
     * double click cannot use up a second number.
     */
    public function handle(Invoice $invoice, User $actor, int $expectedVersion): Invoice
    {
        return DB::transaction(function () use ($invoice, $actor, $expectedVersion): Invoice {
            $customer = Customer::lock($invoice->customer_id);
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if (! $invoice->isDraft()) {
                return $invoice;
            }

            // What gets issued must be what the person was looking at.
            if ($invoice->lock_version !== $expectedVersion) {
                throw new RuleViolation('draft_changed_by_someone');
            }

            if ($customer->archived_at !== null) {
                throw new RuleViolation('customer_archived');
            }

            $lines = array_values($invoice->lines()->get()->map(static fn (InvoiceLine $line): array => [
                'quantity_milli' => $line->quantity_milli,
                'unit_price_minor' => $line->unit_price_minor,
                'tax_rate_bp' => $line->tax_rate_bp,
            ])->all());
            $totals = $this->calculator->calculate($lines, $invoice->discount_type, $invoice->discount_value);

            if ($totals['total_minor'] === 0) {
                throw new RuleViolation('invoice_is_empty');
            }

            // Read the company again: its details are copied onto the document for good.
            $company = Company::query()->findOrFail($invoice->company_id);
            $number = $this->numbering->next($company, $invoice->kind);
            unset($totals['lines']);

            $invoice->update([
                ...$totals,
                ...$number,
                'due_date' => $number['issue_date']->addDays($invoice->payment_terms_days),
                'status' => InvoiceStatus::Issued,
                'seller' => PartySnapshot::seller($company),
                'buyer' => PartySnapshot::buyer($customer),
                'issued_at' => now(),
            ]);
            $this->audit->record('invoice.issued', $invoice, $actor, ['total_minor' => $invoice->total_minor]);

            return $invoice;
        }, attempts: 3);
    }
}
