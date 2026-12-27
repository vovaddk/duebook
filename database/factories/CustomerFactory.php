<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Customer> */
class CustomerFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => fake()->company(),
            'email' => fake()->safeEmail(),
            'tax_id' => fake()->numerify('########'),
            'address' => 'Example street 2',
            'locale' => 'en',
            'payment_terms_days' => null,
            'reminders_enabled' => true,
        ];
    }
}
