<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property array<string, mixed> $details */
#[Fillable(['company_id', 'actor_id', 'action', 'subject_type', 'subject_id', 'subject_label', 'details'])]
class AuditEvent extends Model
{
    use BelongsToCompany;

    public const ?string UPDATED_AT = null;

    /** @return array{details: 'array', created_at: 'immutable_datetime'} */
    protected function casts(): array
    {
        return ['details' => 'array', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
