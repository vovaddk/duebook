<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;

class PaymentPolicy
{
    use ChecksRole;

    public function viewAny(User $user): bool
    {
        return $this->isMember($user);
    }

    public function view(User $user, Payment $payment): bool
    {
        return $this->isMember($user, $payment->company_id);
    }

    public function create(User $user): bool
    {
        return $this->managesBooks($user);
    }

    public function giveBack(User $user, Payment $payment): bool
    {
        return $this->managesBooks($user, $payment->company_id);
    }
}
