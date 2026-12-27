<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;

class CustomerPolicy
{
    use ChecksRole;

    public function viewAny(User $user): bool
    {
        return $this->isMember($user);
    }

    public function view(User $user, Customer $customer): bool
    {
        return $this->isMember($user, $customer->company_id);
    }

    public function create(User $user): bool
    {
        return $this->managesBooks($user);
    }

    public function update(User $user, Customer $customer): bool
    {
        return $this->managesBooks($user, $customer->company_id);
    }
}
