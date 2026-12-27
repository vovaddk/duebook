<?php

namespace App\Enums;

enum BankTransactionStatus: string
{
    case Pending = 'pending';
    case Matched = 'matched';
    case Ignored = 'ignored';
}
