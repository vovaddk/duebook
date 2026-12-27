<?php

namespace App\Actions\Reminders;

use App\Enums\ReminderStatus;
use App\Exceptions\RuleViolation;
use App\Jobs\SendReminder;
use App\Models\Reminder;
use App\Models\User;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/** Sends a failed or uncertain reminder again because a person decided to. */
final readonly class RetryReminder
{
    public function __construct(private Audit $audit) {}

    public function handle(Reminder $reminder, User $actor): void
    {
        DB::transaction(function () use ($reminder, $actor): void {
            $reminder = Reminder::query()->lockForUpdate()->with('invoice')->findOrFail($reminder->id);

            if (! in_array($reminder->status, [ReminderStatus::Failed, ReminderStatus::Uncertain], true)) {
                throw new RuleViolation('reminder_not_retryable');
            }

            if ($reminder->isSuperseded()) {
                throw new RuleViolation('reminder_superseded');
            }

            $reminder->update(['status' => ReminderStatus::Queued, 'claimed_at' => null, 'last_error' => null]);
            SendReminder::dispatch($reminder->id, $reminder->company_id);
            $this->audit->record('reminder.retried', $reminder, $actor, [], $reminder->invoice->number);
        }, attempts: 3);
    }
}
