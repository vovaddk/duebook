<?php

namespace App\Enums;

/** What people see. Always computed from the ledger and today's date, never stored. */
enum InvoiceState: string
{
    case Draft = 'draft';
    case Open = 'open';
    case Partial = 'partial';
    case Overdue = 'overdue';
    case Paid = 'paid';
    case Credited = 'credited';
}
