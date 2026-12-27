<?php

namespace App\Support\Audit;

use App\Models\AuditEvent;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Writes the activity log.
 *
 * The entry is written after the main transaction commits. Inside it, a failed insert would
 * abort the whole transaction on PostgreSQL, and a broken log must not stop a payment from being
 * recorded. The failure is reported, so it is not silent either. The ledger rows carry their own
 * author and time, so losing a log line never loses who moved the money.
 */
final readonly class Audit
{
    public function __construct(private Tenancy $tenancy) {}

    /** @param array<string, mixed> $details */
    public function record(string $action, Model $subject, ?User $actor, array $details = [], ?string $label = null): void
    {
        $event = [
            'company_id' => $this->tenancy->company()->id,
            'actor_id' => $actor?->id,
            'action' => $action,
            'subject_type' => $subject->getTable(),
            'subject_id' => $subject->getKey(),
            'subject_label' => $label ?? match (true) {
                $subject instanceof Invoice => $subject->number,
                $subject instanceof Customer, $subject instanceof Company => $subject->name,
                default => null,
            },
            'details' => $details,
        ];

        DB::afterCommit(static function () use ($event): void {
            try {
                AuditEvent::create($event);
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }
}
