<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use App\Models\Membership;
use App\Support\Tenancy\Tenancy;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'locale' => fn (): string => app()->getLocale(),
            'user' => fn (): ?array => $request->user()?->only(['id', 'name', 'email']),
            'company' => fn (): ?array => $this->company(),
            'companies' => fn (): array => $request->user() === null ? [] : $request->user()->companies()
                ->orderBy('name')->get(['companies.id', 'name', 'slug'])->map->only(['name', 'slug'])->all(),
        ];
    }

    /** @return array<string, mixed>|null */
    private function company(): ?array
    {
        $tenancy = app(Tenancy::class);
        $company = $tenancy->companyOrNull();
        $membership = $tenancy->membership();

        if ($company === null || ! $membership instanceof Membership) {
            return null;
        }

        return [
            ...$company->only(['name', 'slug', 'currency']),
            'today' => $company->today()->toDateString(),
            'role' => $membership->role->value,
            // Decides which buttons are shown. The policies decide what is allowed.
            'can' => ['manage' => $membership->role->canManageBooks(), 'administer' => $membership->role === Role::Owner],
        ];
    }
}
