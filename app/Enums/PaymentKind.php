<?php

namespace App\Enums;

enum PaymentKind: string
{
    /** Money received from a customer. */
    case Payment = 'payment';

    /** Money sent back to the customer. */
    case Refund = 'refund';

    /** The payment was recorded by mistake; no money moved. */
    case Reversal = 'reversal';
}
