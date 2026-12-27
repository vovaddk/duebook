<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\Company;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Company> */
class CompanyFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'name' => $name,
            'legal_name' => $name.' LLC',
            'tax_id' => fake()->numerify('########'),
            'address' => 'Example street 1',
            'email' => fake()->safeEmail(),
            'iban' => null,
            'currency' => 'UAH',
            'timezone' => 'Europe/Kyiv',
            'invoice_prefix' => 'INV',
            'credit_note_prefix' => 'CN',
            'payment_terms_days' => 14,
            'default_tax_rate_bp' => 2000,
            'reminders_enabled' => true,
            'reminder_offsets' => [-3, 1, 7, 21],
        ];
    }

    public function withMember(User $user, Role $role): static
    {
        return $this->afterCreating(function (Company $company) use ($user, $role): void {
            Membership::create(['company_id' => $company->id, 'user_id' => $user->id, 'role' => $role]);
        });
    }
}
