<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'invoice_id', 'source_line_id', 'position', 'description', 'quantity_milli', 'unit', 'unit_price_minor', 'tax_rate_bp',
    'gross_minor', 'discount_minor', 'net_minor',
])]
class InvoiceLine extends Model
{
    public $timestamps = false;

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
