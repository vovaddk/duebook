<?php

namespace App\Models;

use App\Casts\LocalDate;
use App\Enums\DiscountType;
use App\Enums\InvoiceKind;
use App\Enums\InvoiceState;
use App\Enums\InvoiceStatus;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * An invoice or a credit note. What is owed on it is never stored: it is the total, minus issued
 * credit notes, minus allocations, summed by the database whenever it is needed.
 *
 * @property array<string, string|null>|null $seller
 * @property array<string, string|null>|null $buyer
 * @property list<array{rate_bp: int, base_minor: int, tax_minor: int}> $tax_breakdown
 * @property-read Customer $customer
 * @property-read Company $company
 */
#[Fillable([
    'company_id', 'customer_id', 'kind', 'status', 'corrects_invoice_id', 'correction_reason', 'number', 'number_year',
    'number_seq', 'issue_date', 'due_date', 'payment_terms_days', 'currency', 'discount_type', 'discount_value', 'notes',
    'subtotal_minor', 'discount_minor', 'tax_minor', 'total_minor', 'tax_breakdown', 'seller', 'buyer', 'lock_version',
    'created_by', 'issued_at',
])]
class Invoice extends Model
{
    use BelongsToCompany;

    public const string CREDITED_SQL = "(select coalesce(sum(cn.total_minor), 0) from invoices cn where cn.corrects_invoice_id = invoices.id and cn.status = 'issued')";

    public const string ALLOCATED_SQL = '(select coalesce(sum(al.amount_minor), 0) from allocations al where al.invoice_id = invoices.id)';

    public const string BALANCE_SQL = '(invoices.total_minor - '.self::CREDITED_SQL.' - '.self::ALLOCATED_SQL.')';

    /**
     * @return array{
     *     kind: 'App\Enums\InvoiceKind', status: 'App\Enums\InvoiceStatus', discount_type: 'App\Enums\DiscountType',
     *     issue_date: 'App\Casts\LocalDate', due_date: 'App\Casts\LocalDate', issued_at: 'immutable_datetime',
     *     tax_breakdown: 'array', seller: 'array', buyer: 'array', credited_minor: 'integer', allocated_minor: 'integer'
     * }
     */
    protected function casts(): array
    {
        return [
            'kind' => InvoiceKind::class,
            'status' => InvoiceStatus::class,
            'discount_type' => DiscountType::class,
            'issue_date' => LocalDate::class,
            'due_date' => LocalDate::class,
            'issued_at' => 'immutable_datetime',
            'tax_breakdown' => 'array',
            'seller' => 'array',
            'buyer' => 'array',
            'credited_minor' => 'integer',
            'allocated_minor' => 'integer',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return HasMany<InvoiceLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('position');
    }

    /** @return HasMany<Allocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(Allocation::class);
    }

    /** @return HasMany<Invoice, $this> */
    public function creditNotes(): HasMany
    {
        return $this->hasMany(self::class, 'corrects_invoice_id')->where('status', InvoiceStatus::Issued);
    }

    /** @return BelongsTo<Invoice, $this> */
    public function correctedInvoice(): BelongsTo
    {
        return $this->belongsTo(self::class, 'corrects_invoice_id');
    }

    /** @return HasMany<InvoiceLink, $this> */
    public function links(): HasMany
    {
        return $this->hasMany(InvoiceLink::class);
    }

    /** @return HasMany<Reminder, $this> */
    public function reminders(): HasMany
    {
        return $this->hasMany(Reminder::class);
    }

    /** @param Builder<$this> $query */
    #[Scope]
    protected function withBalance(Builder $query): void
    {
        if ($query->getQuery()->columns === null) {
            $query->select('invoices.*');
        }

        $query->selectRaw(self::CREDITED_SQL.' as credited_minor')->selectRaw(self::ALLOCATED_SQL.' as allocated_minor');
    }

    /**
     * Issued invoices that still have something to pay.
     *
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function outstanding(Builder $query): void
    {
        $query->where('invoices.kind', InvoiceKind::Invoice)
            ->where('invoices.status', InvoiceStatus::Issued)
            ->whereRaw(self::BALANCE_SQL.' > 0');
    }

    public function isDraft(): bool
    {
        return $this->status === InvoiceStatus::Draft;
    }

    public function isCreditNote(): bool
    {
        return $this->kind === InvoiceKind::CreditNote;
    }

    public function creditedMinor(): int
    {
        return $this->ledgerSum('credited_minor');
    }

    public function allocatedMinor(): int
    {
        return $this->ledgerSum('allocated_minor');
    }

    public function balanceMinor(): int
    {
        return $this->total_minor - $this->creditedMinor() - $this->allocatedMinor();
    }

    public function daysOverdue(CarbonImmutable $today): int
    {
        return $this->due_date === null || $this->isCreditNote() ? 0 : (int) $this->due_date->diffInDays($today, false);
    }

    public function state(CarbonImmutable $today): InvoiceState
    {
        if ($this->isDraft()) {
            return InvoiceState::Draft;
        }

        $balance = $this->balanceMinor();

        return match (true) {
            $balance <= 0 && $this->creditedMinor() >= $this->total_minor => InvoiceState::Credited,
            $balance <= 0 => InvoiceState::Paid,
            $this->daysOverdue($today) > 0 => InvoiceState::Overdue,
            $balance < $this->total_minor => InvoiceState::Partial,
            default => InvoiceState::Open,
        };
    }

    /** Fails loudly when the query forgot withBalance(), instead of treating the debt as unpaid. */
    private function ledgerSum(string $key): int
    {
        if (! array_key_exists($key, $this->attributes)) {
            throw new LogicException('Load the invoice with withBalance() before reading its balance.');
        }

        return (int) $this->attributes[$key];
    }
}
