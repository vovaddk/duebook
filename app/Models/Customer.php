<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['company_id', 'name', 'email', 'tax_id', 'address', 'locale', 'payment_terms_days', 'reminders_enabled', 'archived_at'])]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use BelongsToCompany, HasFactory;

    /** @return array{reminders_enabled: 'boolean', archived_at: 'immutable_datetime'} */
    protected function casts(): array
    {
        return ['reminders_enabled' => 'boolean', 'archived_at' => 'immutable_datetime'];
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Take the lock every money operation on this customer starts with. One lock, always taken
     * first, means two such operations can wait for each other but never deadlock.
     *
     * Must be called inside a transaction.
     */
    public static function lock(int $id): self
    {
        return self::query()->lockForUpdate()->findOrFail($id);
    }
}
