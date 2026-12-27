<?php

namespace App\Models;

use App\Casts\LocalDate;
use App\Enums\PaymentKind;
use App\Enums\PaymentMethod;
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
 * A ledger entry: money in, money back, or the undoing of a mistaken entry. Never updated.
 *
 * @property CarbonImmutable $received_on
 * @property-read Customer $customer
 * @property-read User $author
 */
#[Fillable(['company_id', 'customer_id', 'kind', 'refund_of_id', 'amount_minor', 'currency', 'received_on', 'method', 'reference', 'note', 'created_by'])]
class Payment extends Model
{
    use BelongsToCompany;

    public const ?string UPDATED_AT = null;

    public const string ALLOCATED_SQL = '(select coalesce(sum(al.amount_minor), 0) from allocations al where al.payment_id = payments.id)';

    public const string RETURNED_SQL = '(select coalesce(sum(r.amount_minor), 0) from payments r where r.refund_of_id = payments.id)';

    public const string UNALLOCATED_SQL = '(payments.amount_minor - '.self::ALLOCATED_SQL.' - '.self::RETURNED_SQL.')';

    /**
     * @return array{
     *     kind: 'App\Enums\PaymentKind', method: 'App\Enums\PaymentMethod', received_on: 'App\Casts\LocalDate',
     *     created_at: 'immutable_datetime', allocated_minor: 'integer', returned_minor: 'integer'
     * }
     */
    protected function casts(): array
    {
        return [
            'kind' => PaymentKind::class,
            'method' => PaymentMethod::class,
            'received_on' => LocalDate::class,
            'created_at' => 'immutable_datetime',
            'allocated_minor' => 'integer',
            'returned_minor' => 'integer',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<Allocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(Allocation::class);
    }

    /** @return HasMany<Payment, $this> */
    public function returns(): HasMany
    {
        return $this->hasMany(self::class, 'refund_of_id');
    }

    /** @return BelongsTo<Payment, $this> */
    public function original(): BelongsTo
    {
        return $this->belongsTo(self::class, 'refund_of_id');
    }

    /** @param Builder<$this> $query */
    #[Scope]
    protected function withRemainder(Builder $query): void
    {
        if ($query->getQuery()->columns === null) {
            $query->select('payments.*');
        }

        $query->selectRaw(self::ALLOCATED_SQL.' as allocated_minor')->selectRaw(self::RETURNED_SQL.' as returned_minor');
    }

    /**
     * Received payments with money not yet assigned to an invoice.
     *
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function withCredit(Builder $query): void
    {
        $query->where('payments.kind', PaymentKind::Payment)->whereRaw(self::UNALLOCATED_SQL.' > 0');
    }

    public function returnedMinor(): int
    {
        return $this->ledgerSum('returned_minor');
    }

    /** Money received but not assigned to an invoice: the customer's credit. */
    public function unallocatedMinor(): int
    {
        return $this->amount_minor - $this->ledgerSum('allocated_minor') - $this->returnedMinor();
    }

    public function refundableMinor(): int
    {
        return $this->kind === PaymentKind::Payment ? $this->amount_minor - $this->returnedMinor() : 0;
    }

    private function ledgerSum(string $key): int
    {
        if (! array_key_exists($key, $this->attributes)) {
            throw new LogicException('Load the payment with withRemainder() before reading what is left of it.');
        }

        return (int) $this->attributes[$key];
    }
}
