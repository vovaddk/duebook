<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property-read Company $company
 * @property-read Invoice $invoice
 */
#[Fillable(['company_id', 'invoice_id', 'token_hash', 'expires_at', 'revoked_at', 'views', 'last_viewed_at', 'created_by'])]
class InvoiceLink extends Model
{
    use BelongsToCompany;

    /** @return array{expires_at: 'immutable_datetime', revoked_at: 'immutable_datetime', last_viewed_at: 'immutable_datetime'} */
    protected function casts(): array
    {
        return ['expires_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime', 'last_viewed_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null && $this->expires_at->isFuture();
    }
}
