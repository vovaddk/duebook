<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['company_id', 'filename', 'rows_added', 'rows_duplicate', 'rows_outgoing', 'created_by'])]
class BankImport extends Model
{
    use BelongsToCompany;

    public const ?string UPDATED_AT = null;

    /** @return array{created_at: 'immutable_datetime'} */
    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
