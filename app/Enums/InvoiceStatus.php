<?php

namespace App\Enums;

/** What is stored. Whether an issued invoice is paid or overdue is derived, see InvoiceState. */
enum InvoiceStatus: string
{
    case Draft = 'draft';
    case Issued = 'issued';
}
