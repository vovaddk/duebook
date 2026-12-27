<?php

namespace App\Jobs;

use App\Enums\ReminderStatus;
use App\Mail\ReminderMail;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Reminder;
use App\Services\InvoiceLinks;
use App\Support\Audit\Audit;
use App\Support\Tenancy\Tenancy;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends one reminder.
 *
 * The row is claimed before the email goes out and marked as sent after. If the worker dies in
 * between, nobody can know whether the email left. The next attempt then marks the reminder as
 * uncertain instead of guessing, because a customer must not be chased twice for one debt.
 */
class SendReminder implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** Shorter than the queue's retry_after, so a slow job is stopped before it is handed out again. */
    public int $timeout = 60;

    /** A claim older than this belongs to a worker that is gone. */
    private const int STALE_CLAIM_SECONDS = 120;

    private const int LINK_DAYS = 30;

    public function __construct(public readonly int $reminderId, public readonly int $companyId) {}

    /** @return list<int> Seconds between attempts. */
    public function backoff(): array
    {
        return [60, 300, 1800, 7200];
    }

    public function handle(Tenancy $tenancy, InvoiceLinks $links, Audit $audit): void
    {
        $tenancy->run(Company::query()->findOrFail($this->companyId), fn () => $this->send($links, $audit));
    }

    private function send(InvoiceLinks $links, Audit $audit): void
    {
        $invoice = DB::transaction(fn (): ?Invoice => $this->claim(), attempts: 3);

        if ($invoice === null) {
            return;
        }

        $email = (string) $invoice->customer->email;
        ['link' => $link, 'url' => $url] = $links->create($invoice, now()->toImmutable()->addDays(self::LINK_DAYS), null);
        $overdue = $invoice->daysOverdue($invoice->company->today()) > 0;

        try {
            Mail::to($email)->send(new ReminderMail($invoice, $invoice->balanceMinor(), $overdue, $url, $invoice->customer->locale));
        } catch (Throwable $exception) {
            // The mail server did not take the message: safe to try again.
            $link->delete();
            $this->reminder()->update(['status' => ReminderStatus::Queued, 'last_error' => Str::limit($exception->getMessage(), 480)]);

            throw $exception;
        }

        $this->reminder()->update(['status' => ReminderStatus::Sent, 'email' => $email, 'sent_at' => now(), 'last_error' => null]);
        $audit->record('reminder.sent', $this->reminder(), null, ['email' => $email], $invoice->number);
    }

    /** Takes the reminder for this worker, or returns null when there is nothing to send. */
    private function claim(): ?Invoice
    {
        $reminder = Reminder::query()->lockForUpdate()->findOrFail($this->reminderId);

        if ($reminder->status === ReminderStatus::Sending) {
            if ($reminder->claimed_at?->isBefore(now()->subSeconds(self::STALE_CLAIM_SECONDS))) {
                $reminder->update(['status' => ReminderStatus::Uncertain]);
            } else {
                // Either a second copy of this job or a worker that has just died. Look again later.
                $this->release(self::STALE_CLAIM_SECONDS);
            }

            return null;
        }

        if ($reminder->status !== ReminderStatus::Queued) {
            return null;
        }

        // Much may have changed while the job was waiting.
        $invoice = Invoice::query()->withBalance()->with(['customer', 'company'])->findOrFail($reminder->invoice_id);
        $reason = match (true) {
            $invoice->balanceMinor() <= 0 => 'settled',
            ! $invoice->company->reminders_enabled || ! $invoice->customer->reminders_enabled => 'turned_off',
            $reminder->isSuperseded() => 'superseded',
            blank($invoice->customer->email) => 'no_email',
            default => null,
        };

        if ($reason !== null) {
            $reminder->update(['status' => ReminderStatus::Skipped, 'last_error' => $reason]);

            return null;
        }

        $reminder->update(['status' => ReminderStatus::Sending, 'claimed_at' => now(), 'attempts' => $reminder->attempts + 1]);

        return $invoice;
    }

    /** Runs once, after the last attempt. */
    public function failed(?Throwable $exception): void
    {
        $tenancy = app(Tenancy::class);
        $tenancy->run(Company::query()->findOrFail($this->companyId), function (): void {
            $reminder = $this->reminder();
            $outcome = match ($reminder->status) {
                ReminderStatus::Queued => ReminderStatus::Failed,
                ReminderStatus::Sending => ReminderStatus::Uncertain,
                default => null,
            };

            if ($outcome !== null) {
                $reminder->update(['status' => $outcome]);
                app(Audit::class)->record('reminder.failed', $reminder, null, ['status' => $outcome->value], $reminder->invoice()->value('number'));
            }
        });
    }

    private function reminder(): Reminder
    {
        return Reminder::query()->findOrFail($this->reminderId);
    }
}
