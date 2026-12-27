<?php

namespace App\Models;

use App\Casts\LocalDate;
use App\Enums\BankTransactionStatus;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property CarbonImmutable $booked_on
 */
#[Fillable(['company_id', 'bank_import_id', 'booked_on', 'amount_minor', 'counterparty', 'counterparty_tax_id', 'description', 'fingerprint', 'status', 'payment_id'])]
class BankTransaction extends Model
{
    use BelongsToCompany;

    /** @return array{booked_on: 'App\Casts\LocalDate', status: 'App\Enums\BankTransactionStatus'} */
    protected function casts(): array
    {
        return ['booked_on' => LocalDate::class, 'status' => BankTransactionStatus::class];
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
