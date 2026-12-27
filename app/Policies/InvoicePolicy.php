<?php

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;

/** Who may act. Whether the document's state allows it is decided by the actions, under a lock. */
class InvoicePolicy
{
    use ChecksRole;

    public function viewAny(User $user): bool
    {
        return $this->isMember($user);
    }

    public function view(User $user, Invoice $invoice): bool
    {
        return $this->isMember($user, $invoice->company_id);
    }

    public function create(User $user): bool
    {
        return $this->managesBooks($user);
    }

    public function update(User $user, Invoice $invoice): bool
    {
        return $this->managesBooks($user, $invoice->company_id);
    }

    public function delete(User $user, Invoice $invoice): bool
    {
        return $this->managesBooks($user, $invoice->company_id);
    }

    public function issue(User $user, Invoice $invoice): bool
    {
        return $this->managesBooks($user, $invoice->company_id);
    }

    public function credit(User $user, Invoice $invoice): bool
    {
        return $this->managesBooks($user, $invoice->company_id);
    }

    public function share(User $user, Invoice $invoice): bool
    {
        return $this->managesBooks($user, $invoice->company_id);
    }
}
