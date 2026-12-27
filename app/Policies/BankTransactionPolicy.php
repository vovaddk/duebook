<?php

namespace App\Policies;

use App\Models\BankTransaction;
use App\Models\User;

class BankTransactionPolicy
{
    use ChecksRole;

    public function viewAny(User $user): bool
    {
        return $this->isMember($user);
    }

    public function create(User $user): bool
    {
        return $this->managesBooks($user);
    }

    public function update(User $user, BankTransaction $transaction): bool
    {
        return $this->managesBooks($user, $transaction->company_id);
    }
}
