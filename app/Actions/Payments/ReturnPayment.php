<?php

namespace App\Actions\Payments;

use App\Enums\AllocationReason;
use App\Enums\BankTransactionStatus;
use App\Enums\PaymentKind;
use App\Exceptions\RuleViolation;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\User;
use App\Services\Allocator;
use App\Support\Audit\Audit;
use App\Support\Idempotency\Idempotency;
use Carbon\CarbonImmutable;

/**
 * Undoes a payment, in full or in part, by adding an opposite entry. Unused credit is taken
 * first; only then does money come off invoices, which makes them unpaid again.
 */
final readonly class ReturnPayment
{
    public function __construct(
        private Allocator $allocator,
        private Idempotency $idempotency,
        private Audit $audit,
    ) {}

    /** Money goes back to the customer. */
    public function refund(Company $company, Payment $payment, User $actor, string $key, int $amount, string $date, ?string $note): Payment
    {
        $payload = ['payment' => $payment->id, 'amount' => $amount, 'date' => $date, 'note' => $note];

        return $this->idempotency->run($key, 'refund', $actor, $payload, Payment::class, function () use ($company, $payment, $actor, $amount, $date, $note): Payment {
            if (CarbonImmutable::parse($date, 'UTC')->isAfter($company->today())) {
                throw new RuleViolation('payment_in_future');
            }

            return $this->giveBack($payment, PaymentKind::Refund, $actor, $amount, $date, $note);
        });
    }

    /** The payment was a mistake. Everything still held is undone and a bank row can be matched again. */
    public function reverse(Company $company, Payment $payment, User $actor, string $key, ?string $note): Payment
    {
        $payload = ['payment' => $payment->id, 'note' => $note];

        return $this->idempotency->run($key, 'reversal', $actor, $payload, Payment::class, function () use ($company, $payment, $actor, $note): Payment {
            $entry = $this->giveBack($payment, PaymentKind::Reversal, $actor, null, $company->today()->toDateString(), $note);

            BankTransaction::query()->where('payment_id', $payment->id)
                ->update(['status' => BankTransactionStatus::Pending, 'payment_id' => null]);

            return $entry;
        });
    }

    private function giveBack(Payment $payment, PaymentKind $kind, User $actor, ?int $amount, string $date, ?string $note): Payment
    {
        $customer = Customer::lock($payment->customer_id);
        $payment = Payment::query()->withRemainder()->findOrFail($payment->id);
        $refundable = $payment->refundableMinor();
        $amount ??= $refundable;

        if ($refundable === 0) {
            throw new RuleViolation('nothing_to_refund');
        }

        if ($amount > $refundable) {
            throw new RuleViolation('refund_exceeds_payment');
        }

        // A reversal says "this payment never happened", which is untrue once some was sent back.
        if ($kind === PaymentKind::Reversal && $payment->returnedMinor() > 0) {
            throw new RuleViolation('refunded_payment_cannot_be_reversed');
        }

        $fromInvoices = $amount - min($amount, $payment->unallocatedMinor());

        if ($fromInvoices > 0) {
            $reason = $kind === PaymentKind::Refund ? AllocationReason::Refund : AllocationReason::Reversal;
            $this->allocator->releaseFromPayment($payment, $fromInvoices, $reason, $actor);
        }

        $entry = Payment::create([
            'customer_id' => $payment->customer_id,
            'kind' => $kind,
            'refund_of_id' => $payment->id,
            'amount_minor' => $amount,
            'currency' => $payment->currency,
            'received_on' => $date,
            'method' => $payment->method,
            'reference' => $payment->reference,
            'note' => $note,
            'created_by' => $actor->id,
        ]);

        $this->audit->record($kind === PaymentKind::Refund ? 'payment.refunded' : 'payment.reversed', $entry, $actor, [
            'amount_minor' => $amount, 'reopened_minor' => $fromInvoices,
        ], $customer->name);

        return $entry;
    }
}
