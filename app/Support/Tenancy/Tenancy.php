<?php

namespace App\Support\Tenancy;

use App\Models\Company;
use App\Models\Membership;
use Closure;

/**
 * Holds the company the current request, job or command works for. Models that belong to a
 * company refuse to be queried until one is set.
 */
final class Tenancy
{
    private ?Company $company = null;

    private ?Membership $membership = null;

    private bool $bypassed = false;

    public function enter(Company $company, ?Membership $membership = null): void
    {
        $this->company = $company;
        $this->membership = $membership;
    }

    public function leave(): void
    {
        $this->company = null;
        $this->membership = null;
    }

    public function company(): Company
    {
        return $this->company ?? throw new MissingTenant;
    }

    public function companyOrNull(): ?Company
    {
        return $this->company;
    }

    public function membership(): ?Membership
    {
        return $this->membership;
    }

    public function isBypassed(): bool
    {
        return $this->bypassed;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function run(Company $company, Closure $callback): mixed
    {
        [$previousCompany, $previousMembership] = [$this->company, $this->membership];
        $this->enter($company);

        try {
            return $callback();
        } finally {
            $this->company = $previousCompany;
            $this->membership = $previousMembership;
        }
    }

    /**
     * For the few places that look across companies on purpose, such as resolving a public token.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function acrossCompanies(Closure $callback): mixed
    {
        $previous = $this->bypassed;
        $this->bypassed = true;

        try {
            return $callback();
        } finally {
            $this->bypassed = $previous;
        }
    }
}
