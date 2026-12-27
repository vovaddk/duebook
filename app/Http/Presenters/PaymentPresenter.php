<?php

namespace App\Http\Presenters;

use App\Models\Payment;

final class PaymentPresenter
{
    /** @return array<string, mixed> */
    public static function row(Payment $payment): array
    {
        return [
            'id' => $payment->id,
            'kind' => $payment->kind->value,
            'customer' => $payment->customer->only(['id', 'name']),
            'amount_minor' => $payment->amount_minor,
            'credit_minor' => $payment->refund_of_id === null ? $payment->unallocatedMinor() : 0,
            'received_on' => $payment->received_on->toDateString(),
            'method' => $payment->method->value,
            'reference' => $payment->reference,
        ];
    }
}
