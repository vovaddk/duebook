<?php

namespace App\Models;

use App\Enums\ReminderStatus;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property-read Invoice $invoice
 */
#[Fillable(['company_id', 'invoice_id', 'offset_days', 'status', 'email', 'attempts', 'last_error', 'claimed_at', 'sent_at'])]
class Reminder extends Model
{
    use BelongsToCompany;

    /** @return array{status: 'App\Enums\ReminderStatus', claimed_at: 'immutable_datetime', sent_at: 'immutable_datetime'} */
    protected function casts(): array
    {
        return ['status' => ReminderStatus::class, 'claimed_at' => 'immutable_datetime', 'sent_at' => 'immutable_datetime'];
    }

    /** A later reminder for the same invoice replaces this one, so a customer gets one email at a time. */
    public function isSuperseded(): bool
    {
        return self::query()->where('invoice_id', $this->invoice_id)->where('offset_days', '>', $this->offset_days)->exists();
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
