<?php

namespace App\Http\Requests;

use App\Http\Middleware\SetLocale;
use App\Models\Customer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class CustomerRequest extends FormRequest
{
    /** Checked before the fields, so someone without access learns nothing about them. */
    public function authorize(): bool
    {
        $customer = $this->route('customer');

        return $customer instanceof Customer ? Gate::allows('update', $customer) : Gate::allows('create', Customer::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'tax_id' => ['nullable', 'string', 'max:32'],
            'address' => ['nullable', 'string', 'max:500'],
            'locale' => ['required', Rule::in(SetLocale::LOCALES)],
            'payment_terms_days' => ['nullable', 'integer', 'between:0,365'],
            'reminders_enabled' => ['required', 'boolean'],
        ];
    }
}
