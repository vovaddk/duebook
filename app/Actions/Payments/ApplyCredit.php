<?php

namespace App\Actions\Payments;

use App\Enums\AllocationReason;
use App\Exceptions\RuleViolation;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Services\Allocator;
use App\Support\Audit\Audit;
use App\Support\Idempotency\Idempotency;

/** Uses money the customer has already paid in excess to settle one of their invoices. */
final readonly class ApplyCredit
{
    public function __construct(
        private Allocator $allocator,
        private Idempotency $idempotency,
        private Audit $audit,
    ) {}

    public function handle(Invoice $invoice, User $actor, string $key): Invoice
    {
        return $this->idempotency->run($key, 'credit.apply', $actor, ['invoice' => $invoice->id], Invoice::class, function () use ($invoice, $actor): Invoice {
            $customer = Customer::lock($invoice->customer_id);
            $invoice = Invoice::query()->outstanding()->find($invoice->id) ?? throw new RuleViolation('invoice_not_payable');
            $applied = 0;

            $payments = Payment::query()->withRemainder()->withCredit()->where('customer_id', $customer->id)
                ->orderBy('received_on')->orderBy('id')->get();

            foreach ($payments as $payment) {
                $available = $payment->unallocatedMinor();
                $applied += $available - $this->allocator->toInvoice($payment, $invoice, $available, AllocationReason::CreditApplied, $actor);
            }

            if ($applied === 0) {
                throw new RuleViolation('no_credit');
            }

            $this->audit->record('credit.applied', $invoice, $actor, ['amount_minor' => $applied]);

            return $invoice;
        });
    }
}
