<?php

namespace App\Http\Requests;

use App\Enums\DiscountType;
use App\Models\Invoice;
use App\Rules\DecimalInput;
use App\Support\Money\Decimal;
use App\Support\Tenancy\Tenancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class InvoiceDraftRequest extends FormRequest
{
    /** Checked before the fields, so someone without access learns nothing about them. */
    public function authorize(): bool
    {
        $invoice = $this->route('invoice');

        return $invoice instanceof Invoice ? Gate::allows('update', $invoice) : Gate::allows('create', Invoice::class);
    }

    /** @return array<string, mixed> */
    public function rules(Tenancy $tenancy): array
    {
        return [
            'key' => [Rule::requiredIf($this->isMethod('post')), 'uuid'],
            'lock_version' => [Rule::requiredIf($this->isMethod('put')), 'integer'],
            'customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->where('company_id', $tenancy->company()->id)],
            'payment_terms_days' => ['required', 'integer', 'between:0,365'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'lines.*.description' => ['required', 'string', 'max:500'],
            'lines.*.unit' => ['nullable', 'string', 'max:20'],
            ...self::amountRules($this->input('discount_type')),
        ];
    }

    /** @return array<string, mixed> The fields the totals depend on, shared with the live preview. */
    public static function amountRules(mixed $discountType): array
    {
        return [
            'discount_type' => ['required', Rule::enum(DiscountType::class)],
            'discount_value' => ['required', $discountType === DiscountType::Percent->value ? DecimalInput::percent() : DecimalInput::money()],
            'lines' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'lines.*.quantity' => ['required', DecimalInput::quantity()],
            'lines.*.unit_price' => ['required', DecimalInput::money()],
            'lines.*.tax_rate' => ['required', DecimalInput::percent()],
        ];
    }

    /** @return array{customer_id: int, payment_terms_days: int, discount_type: DiscountType, discount_value: int, notes: string|null, lines: list<array{description: string, quantity_milli: int, unit: string|null, unit_price_minor: int, tax_rate_bp: int}>} */
    public function draft(): array
    {
        $data = $this->validated();

        return [
            'customer_id' => (int) $data['customer_id'],
            'payment_terms_days' => (int) $data['payment_terms_days'],
            'discount_type' => DiscountType::from($data['discount_type']),
            'discount_value' => Decimal::parse($data['discount_value'], 2),
            'notes' => $data['notes'] ?? null,
            'lines' => array_values(array_map(static fn (array $line): array => [
                'description' => $line['description'], 'unit' => $line['unit'] ?? null, ...self::amounts($line),
            ], $data['lines'])),
        ];
    }

    /**
     * @param  array<string, string>  $line
     * @return array{quantity_milli: int, unit_price_minor: int, tax_rate_bp: int}
     */
    public static function amounts(array $line): array
    {
        return [
            'quantity_milli' => Decimal::parse($line['quantity'], 3),
            'unit_price_minor' => Decimal::parse($line['unit_price'], 2),
            'tax_rate_bp' => Decimal::parse($line['tax_rate'], 2),
        ];
    }
}
