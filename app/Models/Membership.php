<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property-read Company $company
 * @property-read User $user
 */
#[Fillable(['company_id', 'user_id', 'role'])]
class Membership extends Model
{
    /** @return array{role: 'App\Enums\Role'} */
    protected function casts(): array
    {
        return ['role' => Role::class];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
