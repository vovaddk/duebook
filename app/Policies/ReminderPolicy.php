<?php

namespace App\Policies;

use App\Models\Reminder;
use App\Models\User;

class ReminderPolicy
{
    use ChecksRole;

    public function viewAny(User $user): bool
    {
        return $this->isMember($user);
    }

    public function update(User $user, Reminder $reminder): bool
    {
        return $this->managesBooks($user, $reminder->company_id);
    }
}
