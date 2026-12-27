<?php

namespace App\Actions\Companies;

use App\Enums\Role;
use App\Models\Company;
use App\Models\Membership;
use App\Models\User;
use App\Support\Audit\Audit;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class CreateCompany
{
    public function __construct(private Audit $audit, private Tenancy $tenancy) {}

    /** @param array{name: string, legal_name: string, currency: string, timezone: string} $data */
    public function handle(User $owner, array $data): Company
    {
        return DB::transaction(function () use ($owner, $data): Company {
            $company = Company::create([
                ...$data,
                'slug' => Str::limit(Str::slug($data['name']) ?: 'company', 60, '').'-'.Str::lower(Str::random(6)),
                'invoice_prefix' => 'INV',
                'credit_note_prefix' => 'CN',
                'payment_terms_days' => 14,
                'default_tax_rate_bp' => 0,
                'reminders_enabled' => true,
                'reminder_offsets' => [-3, 1, 7, 21],
            ]);
            Membership::create(['company_id' => $company->id, 'user_id' => $owner->id, 'role' => Role::Owner]);
            $this->tenancy->run($company, fn () => $this->audit->record('company.created', $company, $owner));

            return $company;
        });
    }
}
