<?php

namespace App\Casts;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * A calendar date without a time. Laravel's own `date` cast writes "2026-01-31 00:00:00", which
 * SQLite stores as text, so comparing it with "2026-01-31" gives the wrong answer there.
 *
 * @implements CastsAttributes<CarbonImmutable, DateTimeInterface|string>
 */
final class LocalDate implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?CarbonImmutable
    {
        return is_string($value) ? CarbonImmutable::parse($value, 'UTC')->startOfDay() : null;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return match (true) {
            $value === null => null,
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            default => CarbonImmutable::parse($value)->format('Y-m-d'),
        };
    }
}
