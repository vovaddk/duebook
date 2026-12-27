<?php

namespace App\Services;

use App\Enums\AllocationReason;
use App\Models\Allocation;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use LogicException;

/**
 * Moves payment money onto invoices and off them. Callers hold the customer's lock.
 *
 * Two rules always hold afterwards: an invoice never has more than it needs, and a payment never
 * gives out more than was received.
 */
final class Allocator
{
    /** Puts as much of the payment as fits onto the invoice and returns what is left. */
    public function toInvoice(Payment $payment, Invoice $invoice, int $available, AllocationReason $reason, User $actor): int
    {
        $amount = min($available, $this->balanceOf($invoice));

        if ($amount > 0) {
            $this->move($payment->id, $invoice->id, $amount, $reason, $actor);
        }

        return $available - max($amount, 0);
    }

    /** Pays the customer's invoices, the earliest due date first, and returns what is left. */
    public function toOldest(Payment $payment, Customer $customer, int $available, AllocationReason $reason, User $actor): int
    {
        $invoices = Invoice::query()->outstanding()->where('customer_id', $customer->id)
            ->orderBy('due_date')->orderBy('id')->get();

        foreach ($invoices as $invoice) {
            if ($available === 0) {
                break;
            }

            $available = $this->toInvoice($payment, $invoice, $available, $reason, $actor);
        }

        return $available;
    }

    /** Takes money off an invoice, the latest payment first. It becomes the customer's credit. */
    public function releaseFromInvoice(Invoice $invoice, int $amount, AllocationReason $reason, User $actor): void
    {
        $held = Allocation::query()->where('invoice_id', $invoice->id)->groupBy('payment_id')
            ->selectRaw('payment_id, sum(amount_minor) as held')->orderByDesc('payment_id')->toBase()->get();

        foreach ($held as $row) {
            $part = min($amount, (int) $row->held);

            if ($part > 0) {
                $this->move((int) $row->payment_id, $invoice->id, -$part, $reason, $actor);
                $amount -= $part;
            }
        }

        $this->assertNothingLeft($amount);
    }

    /** Takes a payment's money off its invoices, the latest due date first. */
    public function releaseFromPayment(Payment $payment, int $amount, AllocationReason $reason, User $actor): void
    {
        $held = Allocation::query()->join('invoices', 'invoices.id', '=', 'allocations.invoice_id')
            ->where('payment_id', $payment->id)->groupBy('allocations.invoice_id', 'invoices.due_date')
            ->selectRaw('allocations.invoice_id, sum(allocations.amount_minor) as held')
            ->orderByDesc('invoices.due_date')->orderByDesc('allocations.invoice_id')->toBase()->get();

        foreach ($held as $row) {
            $part = min($amount, (int) $row->held);

            if ($part > 0) {
                $this->move($payment->id, (int) $row->invoice_id, -$part, $reason, $actor);
                $amount -= $part;
            }
        }

        $this->assertNothingLeft($amount);
    }

    public function balanceOf(Invoice $invoice): int
    {
        return Invoice::query()->withBalance()->findOrFail($invoice->id)->balanceMinor();
    }

    private function move(int $paymentId, int $invoiceId, int $amount, AllocationReason $reason, User $actor): void
    {
        Allocation::create([
            'payment_id' => $paymentId, 'invoice_id' => $invoiceId, 'amount_minor' => $amount,
            'reason' => $reason, 'created_by' => $actor->id,
        ]);
    }

    private function assertNothingLeft(int $amount): void
    {
        if ($amount !== 0) {
            throw new LogicException('The ledger does not hold the amount that was to be released.');
        }
    }
}
