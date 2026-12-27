<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use App\Models\Payment;
use App\Rules\DecimalInput;
use App\Support\Money\Decimal;
use App\Support\Tenancy\Tenancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PaymentRequest extends FormRequest
{
    /** Checked before the fields, so someone without access learns nothing about them. */
    public function authorize(): bool
    {
        return Gate::allows('create', Payment::class);
    }

    /** @return array<string, mixed> */
    public function rules(Tenancy $tenancy): array
    {
        $companyId = $tenancy->company()->id;

        return [
            'key' => ['required', 'uuid'],
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->where('company_id', $companyId)],
            'invoice_id' => ['nullable', 'integer', Rule::exists('invoices', 'id')->where('company_id', $companyId)],
            'amount' => ['required', DecimalInput::payment()],
            'received_on' => ['required', 'date_format:Y-m-d'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'reference' => ['nullable', 'string', 'max:140'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array{customer_id: int, invoice_id: int|null, amount_minor: int, received_on: string, method: PaymentMethod, reference: string|null, note: string|null} */
    public function payment(): array
    {
        $data = $this->validated();

        return [
            'customer_id' => (int) $data['customer_id'],
            'invoice_id' => isset($data['invoice_id']) ? (int) $data['invoice_id'] : null,
            'amount_minor' => Decimal::parse($data['amount'], 2),
            'received_on' => $data['received_on'],
            'method' => PaymentMethod::from($data['method']),
            'reference' => $data['reference'] ?? null,
            'note' => $data['note'] ?? null,
        ];
    }
}
