<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Company;
use App\Models\User;

class CompanyPolicy
{
    use ChecksRole;

    public function view(User $user, Company $company): bool
    {
        return $this->isMember($user, $company->id);
    }

    public function update(User $user, Company $company): bool
    {
        return $this->role($user, $company->id) === Role::Owner;
    }

    public function manageTeam(User $user, Company $company): bool
    {
        return $this->role($user, $company->id) === Role::Owner;
    }
}
