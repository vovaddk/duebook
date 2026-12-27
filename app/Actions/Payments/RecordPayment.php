<?php

namespace App\Actions\Payments;

use App\Enums\AllocationReason;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
use App\Exceptions\RuleViolation;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Services\Allocator;
use App\Support\Audit\Audit;
use App\Support\Idempotency\Idempotency;
use Carbon\CarbonImmutable;

/**
 * @phpstan-type PaymentData array{customer_id: int, invoice_id: int|null, amount_minor: int, received_on: string, method: PaymentMethod, reference: string|null, note: string|null}
 */
final readonly class RecordPayment
{
    public function __construct(
        private Allocator $allocator,
        private Idempotency $idempotency,
        private Audit $audit,
    ) {}

    /** @param PaymentData $data */
    public function handle(Company $company, User $actor, string $key, array $data): Payment
    {
        return $this->idempotency->run($key, 'payment', $actor, $data, Payment::class, function () use ($company, $actor, $data): Payment {
            return $this->record($company, Customer::lock($data['customer_id']), $actor, $data);
        });
    }

    /**
     * Records the payment inside a transaction the caller has opened, with the customer locked.
     *
     * With an invoice, the money goes to it; without one, to the oldest debts first. Whatever
     * does not fit is kept as the customer's credit, never dropped and never forced onto an invoice.
     *
     * @param  PaymentData  $data
     */
    public function record(Company $company, Customer $customer, User $actor, array $data): Payment
    {
        if (CarbonImmutable::parse($data['received_on'], 'UTC')->isAfter($company->today())) {
            throw new RuleViolation('payment_in_future');
        }

        $invoice = null;

        if ($data['invoice_id'] !== null) {
            $invoice = Invoice::query()->outstanding()->where('customer_id', $customer->id)->find($data['invoice_id'])
                ?? throw new RuleViolation('invoice_not_payable');
        }

        $payment = Payment::create([
            'customer_id' => $customer->id,
            'kind' => PaymentKind::Payment,
            'amount_minor' => $data['amount_minor'],
            'currency' => $company->currency,
            'received_on' => $data['received_on'],
            'method' => $data['method'],
            'reference' => $data['reference'],
            'note' => $data['note'],
            'created_by' => $actor->id,
        ]);

        $left = $invoice === null
            ? $this->allocator->toOldest($payment, $customer, $payment->amount_minor, AllocationReason::Payment, $actor)
            : $this->allocator->toInvoice($payment, $invoice, $payment->amount_minor, AllocationReason::Payment, $actor);

        $this->audit->record('payment.recorded', $payment, $actor, [
            'amount_minor' => $payment->amount_minor, 'credit_minor' => $left, 'invoice' => $invoice?->number,
        ], $customer->name);

        return $payment;
    }
}
