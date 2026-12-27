<?php

namespace App\Actions\Invoices;

use App\Enums\DiscountType;
use App\Enums\InvoiceKind;
use App\Enums\InvoiceStatus;
use App\Exceptions\RuleViolation;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use App\Services\InvoiceCalculator;
use App\Support\Audit\Audit;
use App\Support\Idempotency\Idempotency;
use Illuminate\Support\Facades\DB;

/**
 * @phpstan-type DraftLine array{description: string, quantity_milli: int, unit: string|null, unit_price_minor: int, tax_rate_bp: int}
 * @phpstan-type Draft array{customer_id: int, payment_terms_days: int, discount_type: DiscountType, discount_value: int, notes: string|null, lines: list<DraftLine>}
 */
final readonly class SaveInvoiceDraft
{
    public function __construct(
        private InvoiceCalculator $calculator,
        private Idempotency $idempotency,
        private Audit $audit,
    ) {}

    /** @param Draft $draft */
    public function create(Company $company, User $actor, string $key, array $draft): Invoice
    {
        return $this->idempotency->run($key, 'invoice.draft', $actor, $draft, Invoice::class, function () use ($company, $actor, $draft): Invoice {
            $this->activeCustomer($draft['customer_id']);

            $invoice = Invoice::create([
                ...$this->attributes($draft),
                'kind' => InvoiceKind::Invoice,
                'status' => InvoiceStatus::Draft,
                'currency' => $company->currency,
                'created_by' => $actor->id,
            ]);
            $this->writeLines($invoice, $draft);
            $this->audit->record('invoice.drafted', $invoice, $actor, ['total_minor' => $invoice->total_minor]);

            return $invoice;
        });
    }

    /** @param Draft $draft */
    public function update(Invoice $invoice, User $actor, int $expectedVersion, array $draft): Invoice
    {
        return DB::transaction(function () use ($invoice, $actor, $expectedVersion, $draft): Invoice {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if (! $invoice->isDraft()) {
                throw new RuleViolation('invoice_already_issued');
            }

            if ($invoice->lock_version !== $expectedVersion) {
                throw new RuleViolation('draft_changed_by_someone');
            }

            $this->activeCustomer($draft['customer_id']);
            $invoice->update([...$this->attributes($draft), 'lock_version' => $expectedVersion + 1]);
            $invoice->lines()->delete();
            $this->writeLines($invoice, $draft);
            $this->audit->record('invoice.updated', $invoice, $actor, ['total_minor' => $invoice->total_minor]);

            return $invoice;
        }, attempts: 3);
    }

    /**
     * @param  Draft  $draft
     * @return array<string, mixed>
     */
    private function attributes(array $draft): array
    {
        $totals = $this->calculator->calculate($draft['lines'], $draft['discount_type'], $draft['discount_value']);
        unset($totals['lines'], $draft['lines']);

        return [...$draft, ...$totals];
    }

    /** @param Draft $draft */
    private function writeLines(Invoice $invoice, array $draft): void
    {
        $amounts = $this->calculator->calculate($draft['lines'], $draft['discount_type'], $draft['discount_value'])['lines'];

        foreach ($draft['lines'] as $index => $line) {
            $invoice->lines()->create([...$line, ...$amounts[$index], 'position' => $index + 1]);
        }
    }

    private function activeCustomer(int $id): void
    {
        if (Customer::query()->findOrFail($id)->archived_at !== null) {
            throw new RuleViolation('customer_archived');
        }
    }
}
