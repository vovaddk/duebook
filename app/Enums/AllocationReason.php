<?php

namespace App\Enums;

/** Why money moved to an invoice (positive) or away from it (negative). */
enum AllocationReason: string
{
    case Payment = 'payment';
    case CreditApplied = 'credit_applied';
    case CreditNote = 'credit_note';
    case Refund = 'refund';
    case Reversal = 'reversal';
}
