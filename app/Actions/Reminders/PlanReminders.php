<?php

namespace App\Actions\Reminders;

use App\Enums\ReminderStatus;
use App\Jobs\SendReminder;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Reminder;
use Illuminate\Support\Facades\DB;

/**
 * Decides which reminders are due for one company. Runs every hour and can run as often as it
 * likes: the unique (invoice, stage) row is what makes a reminder happen once.
 */
final class PlanReminders
{
    /** Local time from which reminders are planned, so they do not go out in the small hours. */
    private const int FROM_HOUR = 9;

    /**
     * Longer than the longest pause between attempts. A row still queued after this has probably
     * lost its job, so another is dispatched. If the first one is alive after all, the claim lets
     * only one of them send.
     */
    private const int LOST_AFTER_MINUTES = 150;

    public function handle(Company $company): int
    {
        if (! $company->reminders_enabled || now($company->timezone)->hour < self::FROM_HOUR) {
            return 0;
        }

        $planned = 0;
        $today = $company->today();
        $invoices = Invoice::query()->outstanding()->with('customer')
            ->whereHas('customer', static fn ($query) => $query->where('reminders_enabled', true))
            ->where('due_date', '<=', $today->addDays(max(0, -min([0, ...$company->reminder_offsets])))->toDateString())
            ->lazyById();

        foreach ($invoices as $invoice) {
            $days = $invoice->daysOverdue($today);
            $reached = array_filter($company->reminder_offsets, static fn (int $offset): bool => $offset <= $days);

            // Only the latest stage counts. After a week of downtime a customer gets one email,
            // not every one that was missed.
            if ($reached !== [] && $this->plan($invoice, max($reached))) {
                $planned++;
            }
        }

        $this->rescueLostJobs();

        return $planned;
    }

    private function plan(Invoice $invoice, int $offset): bool
    {
        $latest = $invoice->reminders()->where('offset_days', '>=', $offset)->orderByDesc('offset_days')->first();

        if ($latest !== null) {
            return $latest->offset_days === $offset && $this->revive($latest, $invoice);
        }

        return DB::transaction(function () use ($invoice, $offset): bool {
            $inserted = DB::table('reminders')->insertOrIgnore([
                'company_id' => $invoice->company_id, 'invoice_id' => $invoice->id, 'offset_days' => $offset,
                'status' => ReminderStatus::Queued->value, 'created_at' => now(), 'updated_at' => now(),
            ]);

            if ($inserted === 1) {
                $reminder = $invoice->reminders()->where('offset_days', $offset)->firstOrFail();
                SendReminder::dispatch($reminder->id, $reminder->company_id);
            }

            return $inserted === 1;
        });
    }

    /** A skipped reminder is due again if its reason is gone, for example when a payment was reversed. */
    private function revive(Reminder $reminder, Invoice $invoice): bool
    {
        if ($reminder->status !== ReminderStatus::Skipped || blank($invoice->customer->email)) {
            return false;
        }

        return DB::transaction(function () use ($reminder): bool {
            $revived = Reminder::query()->whereKey($reminder->id)->where('status', ReminderStatus::Skipped)
                ->update(['status' => ReminderStatus::Queued, 'last_error' => null]);

            if ($revived === 1) {
                SendReminder::dispatch($reminder->id, $reminder->company_id);
            }

            return $revived === 1;
        });
    }

    private function rescueLostJobs(): void
    {
        $lost = Reminder::query()->where('status', ReminderStatus::Queued)
            ->where('updated_at', '<', now()->subMinutes(self::LOST_AFTER_MINUTES))->get();

        foreach ($lost as $reminder) {
            $reminder->touch();
            SendReminder::dispatch($reminder->id, $reminder->company_id);
        }
    }
}
