<?php

namespace App\Actions\Bank;

use App\Actions\Payments\RecordPayment;
use App\Enums\BankTransactionStatus;
use App\Enums\PaymentMethod;
use App\Exceptions\RuleViolation;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\User;
use App\Support\Audit\Audit;
use App\Support\Idempotency\Idempotency;
use Illuminate\Support\Facades\DB;

/** A person decides what an imported bank payment is. */
final readonly class SettleTransaction
{
    public function __construct(
        private RecordPayment $recordPayment,
        private Idempotency $idempotency,
        private Audit $audit,
    ) {}

    /** Records the payment for the customer; without an invoice it goes to the oldest debts. */
    public function confirm(Company $company, User $actor, string $key, BankTransaction $transaction, int $customerId, ?int $invoiceId): Payment
    {
        $payload = ['transaction' => $transaction->id, 'customer' => $customerId, 'invoice' => $invoiceId];

        return $this->idempotency->run($key, 'bank.confirm', $actor, $payload, Payment::class, function () use ($company, $actor, $transaction, $customerId, $invoiceId): Payment {
            $customer = Customer::lock($customerId);
            // Two people with different keys can confirm the same row; the lock lets one through.
            $transaction = $this->pending($transaction);

            $payment = $this->recordPayment->record($company, $customer, $actor, [
                'customer_id' => $customerId,
                'invoice_id' => $invoiceId,
                'amount_minor' => $transaction->amount_minor,
                'received_on' => $transaction->booked_on->toDateString(),
                'method' => PaymentMethod::BankTransfer,
                'reference' => $transaction->description === null ? null : mb_substr($transaction->description, 0, 140),
                'note' => null,
            ]);
            $transaction->update(['status' => BankTransactionStatus::Matched, 'payment_id' => $payment->id]);
            $this->audit->record('bank.confirmed', $transaction, $actor, ['amount_minor' => $transaction->amount_minor], $customer->name);

            return $payment;
        });
    }

    public function ignore(BankTransaction $transaction, User $actor): void
    {
        DB::transaction(function () use ($transaction, $actor): void {
            $transaction = $this->pending($transaction);
            $transaction->update(['status' => BankTransactionStatus::Ignored]);
            $this->audit->record('bank.ignored', $transaction, $actor, ['amount_minor' => $transaction->amount_minor], $transaction->counterparty);
        }, attempts: 3);
    }

    public function restore(BankTransaction $transaction, User $actor): void
    {
        DB::transaction(function () use ($transaction, $actor): void {
            $transaction = BankTransaction::query()->lockForUpdate()->findOrFail($transaction->id);

            if ($transaction->status === BankTransactionStatus::Ignored) {
                $transaction->update(['status' => BankTransactionStatus::Pending]);
                $this->audit->record('bank.restored', $transaction, $actor, ['amount_minor' => $transaction->amount_minor], $transaction->counterparty);
            }
        }, attempts: 3);
    }

    private function pending(BankTransaction $transaction): BankTransaction
    {
        $transaction = BankTransaction::query()->lockForUpdate()->findOrFail($transaction->id);

        if ($transaction->status !== BankTransactionStatus::Pending) {
            throw new RuleViolation('transaction_already_handled');
        }

        return $transaction;
    }
}
