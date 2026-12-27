<?php

namespace App\Http\Requests;

use App\Enums\InvoiceKind;
use App\Models\Invoice;
use App\Rules\DecimalInput;
use App\Support\Money\Decimal;
use App\Support\Tenancy\Tenancy;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class CompanySettingsRequest extends FormRequest
{
    /** Checked before the fields, so someone without access learns nothing about them. */
    public function authorize(): bool
    {
        return Gate::allows('update', app(Tenancy::class)->company());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $prefix = ['required', 'string', 'regex:/^[\p{Lu}\d]{1,10}$/u'];

        return [
            'name' => ['required', 'string', 'max:255'],
            'legal_name' => ['required', 'string', 'max:255'],
            'tax_id' => ['nullable', 'string', 'max:32'],
            'address' => ['nullable', 'string', 'max:500'],
            'email' => ['nullable', 'email', 'max:255'],
            'iban' => ['nullable', 'string', 'regex:/^[A-Z]{2}\d{2}[A-Z\d]{11,30}$/'],
            'timezone' => ['required', 'timezone'],
            'invoice_prefix' => $prefix,
            // Both documents share one unique number per company.
            'credit_note_prefix' => [...$prefix, 'different:invoice_prefix'],
            'payment_terms_days' => ['required', 'integer', 'between:0,365'],
            'default_tax_rate' => ['required', DecimalInput::percent()],
            'reminders_enabled' => ['required', 'boolean'],
            'reminder_offsets' => ['present', 'array', 'list', 'max:8'],
            'reminder_offsets.*' => ['required', 'integer', 'between:-30,180', 'distinct'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['iban' => preg_replace('/\s+/', '', (string) $this->input('iban')) ?: null]);
    }

    /**
     * The two kinds count separately, so a prefix the other kind has already used would sooner or
     * later produce a number that exists, and nothing more could be issued.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach (['invoice_prefix' => InvoiceKind::CreditNote, 'credit_note_prefix' => InvoiceKind::Invoice] as $field => $otherKind) {
                $prefix = $this->input($field);

                if (is_string($prefix) && $validator->errors()->missing($field)
                    && Invoice::query()->where('kind', $otherKind)->whereLike('number', $prefix.'-%', caseSensitive: true)->exists()) {
                    $validator->errors()->add($field, __('validation.prefix_used'));
                }
            }
        }];
    }

    /** @return array<string, mixed> */
    public function settings(): array
    {
        $data = $this->validated();
        $offsets = array_map(intval(...), $data['reminder_offsets']);
        sort($offsets);
        $data['reminder_offsets'] = $offsets;
        $data['default_tax_rate_bp'] = Decimal::parse($data['default_tax_rate'], 2);
        unset($data['default_tax_rate']);

        return $data;
    }
}
