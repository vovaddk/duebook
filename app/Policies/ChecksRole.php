<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Membership;
use App\Models\User;
use App\Support\Tenancy\Tenancy;

/** Looks the role up in the company the record belongs to, not in whichever one is open. */
trait ChecksRole
{
    protected function role(User $user, ?int $companyId = null): ?Role
    {
        $tenancy = app(Tenancy::class);
        $companyId ??= $tenancy->company()->id;
        $current = $tenancy->membership();

        if ($current !== null && $current->user_id === $user->id && $current->company_id === $companyId) {
            return $current->role;
        }

        return Membership::query()->where('company_id', $companyId)->where('user_id', $user->id)->first()?->role;
    }

    protected function isMember(User $user, ?int $companyId = null): bool
    {
        return $this->role($user, $companyId) !== null;
    }

    protected function managesBooks(User $user, ?int $companyId = null): bool
    {
        return $this->role($user, $companyId)?->canManageBooks() ?? false;
    }
}
