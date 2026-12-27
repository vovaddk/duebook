<?php

namespace App\Actions\Invoices;

use App\Enums\AllocationReason;
use App\Enums\DiscountType;
use App\Enums\InvoiceKind;
use App\Enums\InvoiceStatus;
use App\Exceptions\RuleViolation;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Allocator;
use App\Services\CreditNoteCalculator;
use App\Services\InvoiceNumbering;
use App\Services\PartySnapshot;
use App\Support\Audit\Audit;
use App\Support\Idempotency\Idempotency;

/** The only way to correct an issued invoice: a numbered document that takes part of it back. */
final readonly class IssueCreditNote
{
    public function __construct(
        private CreditNoteCalculator $calculator,
        private InvoiceNumbering $numbering,
        private Allocator $allocator,
        private Idempotency $idempotency,
        private Audit $audit,
    ) {}

    /** @param array<int, int> $quantities Quantity to credit in thousandths, by invoice line id. */
    public function handle(Invoice $invoice, User $actor, string $key, array $quantities, string $reason): Invoice
    {
        ksort($quantities);
        $payload = ['invoice' => $invoice->id, 'quantities' => $quantities, 'reason' => $reason];

        return $this->idempotency->run($key, 'credit_note', $actor, $payload, Invoice::class, function () use ($invoice, $actor, $quantities, $reason): Invoice {
            $customer = Customer::lock($invoice->customer_id);
            $invoice = Invoice::query()->findOrFail($invoice->id);

            if ($invoice->isDraft() || $invoice->isCreditNote()) {
                throw new RuleViolation('only_issued_invoices_are_credited');
            }

            $credit = $this->calculator->calculate($invoice, $quantities);

            if ($credit['total_minor'] === 0) {
                throw new RuleViolation('credit_is_empty');
            }

            $company = Company::query()->findOrFail($invoice->company_id);
            $lines = $credit['lines'];
            unset($credit['lines']);

            $note = Invoice::create([
                ...$credit,
                'customer_id' => $invoice->customer_id,
                'kind' => InvoiceKind::CreditNote,
                'status' => InvoiceStatus::Draft,
                'corrects_invoice_id' => $invoice->id,
                'correction_reason' => $reason,
                'currency' => $invoice->currency,
                'payment_terms_days' => 0,
                'discount_type' => DiscountType::Amount,
                'discount_value' => $credit['discount_minor'],
                'created_by' => $actor->id,
            ]);

            foreach ($lines as $index => $line) {
                $source = $line['source'];
                unset($line['source']);
                $note->lines()->create([
                    ...$line,
                    'source_line_id' => $source->id,
                    'position' => $index + 1,
                    'description' => $source->description,
                    'unit' => $source->unit,
                    'unit_price_minor' => $source->unit_price_minor,
                    'tax_rate_bp' => $source->tax_rate_bp,
                ]);
            }

            // Lines are frozen the moment the document is issued, so that comes last.
            $number = $this->numbering->next($company, InvoiceKind::CreditNote);
            $note->update([
                ...$number,
                'due_date' => $number['issue_date'],
                'status' => InvoiceStatus::Issued,
                'seller' => PartySnapshot::seller($company),
                'buyer' => PartySnapshot::buyer($customer),
                'issued_at' => now(),
            ]);

            // A paid invoice now holds more money than it needs. The surplus becomes credit.
            $surplus = -$this->allocator->balanceOf($invoice);

            if ($surplus > 0) {
                $this->allocator->releaseFromInvoice($invoice, $surplus, AllocationReason::CreditNote, $actor);
            }

            $this->audit->record('credit_note.issued', $note, $actor, [
                'total_minor' => $note->total_minor, 'invoice' => $invoice->number, 'reason' => $reason,
            ]);

            return $note;
        });
    }
}
