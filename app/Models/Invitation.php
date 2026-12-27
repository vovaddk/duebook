<?php

namespace App\Models;

use App\Enums\Role;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property-read Company $company
 * @property-read User $inviter
 */
#[Fillable(['company_id', 'email', 'role', 'token_hash', 'invited_by', 'expires_at', 'accepted_at'])]
class Invitation extends Model
{
    use BelongsToCompany;

    /** @return array{role: 'App\Enums\Role', expires_at: 'immutable_datetime', accepted_at: 'immutable_datetime'} */
    protected function casts(): array
    {
        return ['role' => Role::class, 'expires_at' => 'immutable_datetime', 'accepted_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function isOpen(): bool
    {
        return $this->accepted_at === null && $this->expires_at->isFuture();
    }
}
