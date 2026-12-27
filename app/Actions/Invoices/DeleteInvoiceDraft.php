<?php

namespace App\Actions\Invoices;

use App\Exceptions\RuleViolation;
use App\Models\Invoice;
use App\Models\User;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

final readonly class DeleteInvoiceDraft
{
    public function __construct(private Audit $audit) {}

    public function handle(Invoice $invoice, User $actor): void
    {
        DB::transaction(function () use ($invoice, $actor): void {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if (! $invoice->isDraft()) {
                throw new RuleViolation('invoice_already_issued');
            }

            $this->audit->record('invoice.deleted', $invoice, $actor, ['total_minor' => $invoice->total_minor]);
            $invoice->delete();
        }, attempts: 3);
    }
}
