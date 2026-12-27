<?php

namespace App\Http\Controllers;

use App\Actions\Reminders\RetryReminder;
use App\Enums\ReminderStatus;
use App\Models\Company;
use App\Models\Reminder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ReminderController extends Controller
{
    public function index(Company $company): Response
    {
        Gate::authorize('viewAny', Reminder::class);

        return Inertia::render('reminders/index', [
            'enabled' => $company->reminders_enabled,
            'offsets' => $company->reminder_offsets,
            'reminders' => Reminder::query()->with('invoice.customer')->orderByDesc('id')->paginate(25)
                ->through(static fn (Reminder $reminder): array => [
                    ...$reminder->only(['id', 'offset_days', 'attempts', 'email']),
                    // Other errors come from the mail server and can name its account.
                    'skip_reason' => $reminder->status === ReminderStatus::Skipped ? $reminder->last_error : null,
                    'status' => $reminder->status->value,
                    'sent_at' => $reminder->sent_at?->toIso8601String(),
                    'created_at' => $reminder->created_at?->toIso8601String(),
                    'invoice' => $reminder->invoice->only(['id', 'number']),
                    'customer' => $reminder->invoice->customer->only(['id', 'name']),
                ]),
        ]);
    }

    public function retry(Request $request, Company $company, Reminder $reminder, RetryReminder $retry): RedirectResponse
    {
        Gate::authorize('update', $reminder);
        $retry->handle($reminder, $this->actor($request));
        $this->notice('reminder_queued');

        return back();
    }
}
