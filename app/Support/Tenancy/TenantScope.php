<?php

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/** @implements Scope<Model> */
final class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $tenancy = app(Tenancy::class);

        if ($tenancy->isBypassed()) {
            return;
        }

        // Throws when no company is set. A forgotten context must be a crash, not a data leak.
        $builder->where($model->qualifyColumn('company_id'), $tenancy->company()->id);
    }
}
