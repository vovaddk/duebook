<?php

namespace App\Support\Idempotency;

use App\Exceptions\RuleViolation;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Makes a money operation safe to repeat.
 *
 * The form creates a key when it opens and sends the same key with every retry. The key row and
 * the operation share one transaction. On PostgreSQL a second request with that key waits on the
 * unique index until the first one commits, then returns the first one's result; if the first
 * one rolled back, its key is gone and the second request does the work.
 */
final readonly class Idempotency
{
    public function __construct(private Tenancy $tenancy) {}

    /**
     * @template T of Model
     *
     * @param  array<string, mixed>  $payload
     * @param  class-string<T>  $resultType
     * @param  Closure(): T  $operation
     * @return T
     */
    public function run(string $key, string $name, User $actor, array $payload, string $resultType, Closure $operation): Model
    {
        $companyId = $this->tenancy->company()->id;
        $fingerprint = hash('sha256', json_encode([$name, $actor->id, $payload], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($companyId, $key, $name, $fingerprint, $resultType, $operation): Model {
            $row = ['company_id' => $companyId, 'key' => strtolower($key)];

            $isFirst = DB::table('idempotency_keys')->insertOrIgnore([
                ...$row, 'operation' => $name, 'fingerprint' => $fingerprint, 'created_at' => now(),
            ]) === 1;

            if (! $isFirst) {
                $earlier = DB::table('idempotency_keys')->where($row)->first(['fingerprint', 'result_id']);

                // Same key, different content: returning the old result would hide the mismatch.
                if ($earlier === null || $earlier->fingerprint !== $fingerprint) {
                    throw new RuleViolation('idempotency_conflict');
                }

                return $resultType::query()->whereKey($earlier->result_id)->firstOrFail();
            }

            $result = $operation();
            DB::table('idempotency_keys')->where($row)->update(['result_id' => $result->getKey()]);

            return $result;
        }, attempts: 3);
    }
}
