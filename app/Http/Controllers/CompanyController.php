<?php

namespace App\Http\Controllers;

use App\Actions\Companies\CreateCompany;
use App\Http\Requests\CompanySettingsRequest;
use App\Models\Company;
use App\Support\Audit\Audit;
use App\Support\Money\Decimal;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CompanyController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('companies/create', [
            'currencies' => Company::CURRENCIES,
            'timezones' => DateTimeZone::listIdentifiers(),
        ]);
    }

    public function store(Request $request, CreateCompany $createCompany): RedirectResponse
    {
        /** @var array{name: string, legal_name: string, currency: string, timezone: string} $data */
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'legal_name' => ['required', 'string', 'max:255'],
            'currency' => ['required', Rule::in(Company::CURRENCIES)],
            'timezone' => ['required', 'timezone'],
        ]);

        return to_route('dashboard', $createCompany->handle($this->actor($request), $data));
    }

    public function edit(Company $company): Response
    {
        Gate::authorize('update', $company);

        return Inertia::render('settings/company', [
            'settings' => [
                ...$company->only([
                    'name', 'legal_name', 'tax_id', 'address', 'email', 'iban', 'timezone', 'invoice_prefix', 'credit_note_prefix',
                    'payment_terms_days', 'reminders_enabled', 'reminder_offsets',
                ]),
                'default_tax_rate' => Decimal::toString($company->default_tax_rate_bp, 2, trim: true),
            ],
            'timezones' => DateTimeZone::listIdentifiers(),
        ]);
    }

    public function update(CompanySettingsRequest $request, Company $company, Audit $audit): RedirectResponse
    {
        DB::transaction(function () use ($request, $company, $audit): void {
            $company->update($request->settings());

            if ($company->wasChanged()) {
                $audit->record('company.updated', $company, $this->actor($request), [
                    'fields' => array_values(array_diff(array_keys($company->getChanges()), ['updated_at'])),
                ]);
            }
        });
        $this->notice('saved');

        return back();
    }
}
