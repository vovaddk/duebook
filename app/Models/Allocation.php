<?php

namespace App\Models;

use App\Enums\AllocationReason;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One movement of a payment's money onto (+) or off (−) an invoice. Never updated.
 *
 * @property-read Invoice $invoice
 * @property-read Payment $payment
 */
#[Fillable(['company_id', 'payment_id', 'invoice_id', 'amount_minor', 'reason', 'created_by'])]
class Allocation extends Model
{
    use BelongsToCompany;

    public const ?string UPDATED_AT = null;

    /** @return array{reason: 'App\Enums\AllocationReason', created_at: 'immutable_datetime'} */
    protected function casts(): array
    {
        return ['reason' => AllocationReason::class, 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
