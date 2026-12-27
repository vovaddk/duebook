<?php

use App\Actions\Payments\ReturnPayment;
use App\Actions\Reminders\PlanReminders;
use App\Actions\Reminders\RetryReminder;
use App\Enums\ReminderStatus;
use App\Jobs\SendReminder;
use App\Mail\ReminderMail;
use App\Models\AuditEvent;
use App\Models\Company;
use App\Models\InvoiceLink;
use App\Models\Membership;
use App\Models\Reminder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo('2026-06-01 10:00:00');
    [$this->company, $this->user] = company();
    $this->customer = customerOf($this->company, ['locale' => 'uk', 'email' => 'client@example.com']);
    $this->invoice = issuedInvoice($this->company, $this->user, $this->customer, [line(100000)]); // Due on 15 June.
});

function plan(): int
{
    return app(PlanReminders::class)->handle(test()->company);
}

function send(Reminder $reminder): void
{
    app()->call([new SendReminder($reminder->id, $reminder->company_id), 'handle']);
}

test('each stage is planned once, however often the planner runs', function () {
    Queue::fake();
    $planned = [];

    foreach (range(1, 45) as $ignored) {
        foreach (['09:00', '10:00', '17:00'] as $time) {
            $this->travelTo(now()->setTimeFromTimeString($time));
            plan();
        }

        $this->travel(1)->days();
    }

    expect(Reminder::query()->orderBy('id')->pluck('offset_days')->all())->toBe([-3, 1, 7, 21])
        ->and(DB::table('reminders')->orderBy('id')->pluck('created_at')->map(fn ($time) => substr($time, 0, 10))->all())
        ->toBe(['2026-06-12', '2026-06-16', '2026-06-22', '2026-07-06']);
});

test('after downtime only the latest stage goes out', function () {
    Queue::fake();
    $this->travelTo('2026-06-30 10:00:00');
    plan();

    expect(Reminder::query()->pluck('offset_days')->all())->toBe([7]);
});

test('nothing goes out at night, for paid invoices, or where reminders are off', function () {
    Queue::fake();
    $this->travelTo('2026-06-16 05:30:00'); // 08:30 in Kyiv.
    expect(plan())->toBe(0);

    $this->travelTo('2026-06-16 06:30:00');
    $this->customer->update(['reminders_enabled' => false]);
    expect(plan())->toBe(0);

    $this->customer->update(['reminders_enabled' => true]);
    pay($this->company, $this->user, $this->customer, 100000, $this->invoice);
    expect(plan())->toBe(0);
    Queue::assertNothingPushed();
});

test('the email is in the customer\'s language and its link works', function () {
    Mail::fake();
    pay($this->company, $this->user, $this->customer, 25000, $this->invoice);
    $this->travelTo('2026-06-16 10:00:00');
    plan();

    Mail::assertSent(ReminderMail::class, function (ReminderMail $mail) {
        $mail->assertHasTo('client@example.com')->assertHasSubject('Рахунок INV-2026-0001 прострочено')->assertSeeInText("750,00\u{00A0}UAH");
        $this->get($mail->url)->assertOk();

        return true;
    });
    tenancy()->enter($this->company);
    expect(Reminder::sole()->status)->toBe(ReminderStatus::Sent);
});

test('a debt paid while the job waited is not chased', function () {
    Queue::fake();
    Mail::fake();
    $this->travelTo('2026-06-16 10:00:00');
    plan();
    pay($this->company, $this->user, $this->customer, 100000, $this->invoice);
    send(Reminder::sole());

    Mail::assertNothingSent();
    expect(Reminder::sole()->status)->toBe(ReminderStatus::Skipped);
});

test('a second copy of the job sends nothing', function () {
    Queue::fake();
    Mail::fake();
    $this->travelTo('2026-06-16 10:00:00');
    plan();
    send(Reminder::sole());
    send(Reminder::sole());

    Mail::assertSentCount(1);
});

test('a refused email is tried again and leaves no unused link', function () {
    Queue::fake();
    $this->travelTo('2026-06-16 10:00:00');
    plan();
    Mail::shouldReceive('to->send')->once()->andThrow(new RuntimeException('Connection refused'));

    expect(fn () => send(Reminder::sole()))->toThrow(RuntimeException::class);
    expect(Reminder::sole()->only(['status', 'attempts', 'last_error']))->toBe(['status' => ReminderStatus::Queued, 'attempts' => 1, 'last_error' => 'Connection refused'])
        ->and(InvoiceLink::count())->toBe(0);
});

test('a worker that died while sending leads to a question, not a second email', function () {
    Queue::fake();
    Mail::fake();
    $this->travelTo('2026-06-16 10:00:00');
    plan();
    Reminder::sole()->update(['status' => ReminderStatus::Sending, 'claimed_at' => now(), 'attempts' => 1]);

    send(Reminder::sole());
    expect(Reminder::sole()->status)->toBe(ReminderStatus::Sending);

    $this->travel(5)->minutes();
    send(Reminder::sole());
    expect(Reminder::sole()->status)->toBe(ReminderStatus::Uncertain);
    Mail::assertNothingSent();

    app(RetryReminder::class)->handle(Reminder::sole(), $this->user);
    send(Reminder::sole());
    expect(Reminder::sole()->status)->toBe(ReminderStatus::Sent);
    Mail::assertSentCount(1);
});

test('after the last attempt the failure is visible and can be retried', function () {
    Queue::fake();
    $this->travelTo('2026-06-16 10:00:00');
    plan();
    (new SendReminder(Reminder::sole()->id, $this->company->id))->failed(new RuntimeException('x'));

    expect(Reminder::sole()->status)->toBe(ReminderStatus::Failed)->and(AuditEvent::query()->where('action', 'reminder.failed')->count())->toBe(1);
    $this->actingAs($this->user)->post(route('reminders.retry', [$this->company, Reminder::sole()]))->assertSessionHasNoErrors();
    tenancy()->enter($this->company);
    expect(Reminder::sole()->status)->toBe(ReminderStatus::Queued);
    expectRule('reminder_not_retryable', fn () => app(RetryReminder::class)->handle(Reminder::sole(), $this->user));
});

test('a job that never reached the queue is sent again', function () {
    Queue::fake();
    $this->travelTo('2026-06-16 10:00:00');
    plan();
    $this->travel(2)->hours();
    plan();
    Queue::assertPushedTimes(SendReminder::class, 1); // It may still be waiting for its next attempt.

    $this->travel(1)->hours();
    plan();
    Queue::assertPushedTimes(SendReminder::class, 2);
});

test('one broken company does not stop the others', function () {
    Queue::fake();
    $broken = Company::factory()->create();
    DB::table('companies')->where('id', $this->company->id)->update(['timezone' => 'Nowhere/Land']);
    $member = $this->user;
    Membership::create(['company_id' => $broken->id, 'user_id' => $member->id, 'role' => 'owner']);
    tenancy()->enter($broken);
    issuedInvoice($broken, $member, customerOf($broken), [line(100)]);
    $this->travelTo('2026-06-16 10:00:00');
    Exceptions::fake();

    $this->artisan('reminders:plan')->assertFailed();
    tenancy()->enter($broken);
    expect(Reminder::count())->toBe(1);
});

test('a reminder comes from the company, and answers go to it', function () {
    Mail::fake();
    $this->company->update(['legal_name' => 'Seller Ltd', 'email' => 'billing@seller.example']);
    $invoice = issuedInvoice($this->company, $this->user, $this->customer, [line(5000)]);
    $this->travel(20)->days();
    plan();

    Mail::assertSent(ReminderMail::class, fn (ReminderMail $mail): bool => $mail->invoice->is($invoice)
        && $mail->hasFrom(config('mail.from.address'), 'Seller Ltd')
        && $mail->hasReplyTo('billing@seller.example'));
});

test('a queue that stood still for weeks sends one email, not one per stage', function () {
    Queue::fake();
    Mail::fake();

    foreach (['2026-06-12', '2026-06-16', '2026-06-22'] as $day) {
        $this->travelTo("{$day} 10:00:00");
        plan();
    }

    Reminder::query()->orderBy('id')->get()->each(send(...));

    Mail::assertSentCount(1);
    expect(Reminder::query()->orderBy('id')->get()->map(fn (Reminder $reminder) => [$reminder->status, $reminder->last_error])->all())
        ->toBe([[ReminderStatus::Skipped, 'superseded'], [ReminderStatus::Skipped, 'superseded'], [ReminderStatus::Sent, null]]);
});

test('a replaced reminder cannot be sent by hand', function () {
    Queue::fake();
    $this->travelTo('2026-06-16 10:00:00');
    plan();
    Reminder::sole()->update(['status' => ReminderStatus::Failed]);
    $this->travelTo('2026-06-22 10:00:00');
    plan();

    expectRule('reminder_superseded', fn () => app(RetryReminder::class)->handle(Reminder::query()->oldest('id')->first(), $this->user));
});

test('switching reminders off stops the ones already in the queue', function (Closure $switchOff) {
    Queue::fake();
    Mail::fake();
    $this->travelTo('2026-06-16 10:00:00');
    plan();
    $switchOff($this);
    send(Reminder::sole());

    Mail::assertNothingSent();
    expect(Reminder::sole()->last_error)->toBe('turned_off');
})->with([
    'for the company' => [fn ($test) => $test->company->update(['reminders_enabled' => false])],
    'for the customer' => [fn ($test) => $test->customer->update(['reminders_enabled' => false])],
]);

test('a skipped reminder goes out once its reason is gone', function () {
    Queue::fake();
    Mail::fake();
    $this->travelTo('2026-06-16 10:00:00');
    plan();
    $payment = pay($this->company, $this->user, $this->customer, 100000, $this->invoice);
    send(Reminder::sole());
    expect(plan())->toBe(0);

    app(ReturnPayment::class)->reverse($this->company, $payment, $this->user, (string) Str::uuid(), null);
    expect(plan())->toBe(1)->and(plan())->toBe(0);
    send(Reminder::sole());
    Mail::assertSentCount(1);

    // Without an address nothing changes from hour to hour, so nothing is queued again.
    Reminder::sole()->update(['status' => ReminderStatus::Skipped]);
    $this->customer->update(['email' => null]);
    expect(plan())->toBe(0);
});

test('errors of the mail server are not shown to the company', function () {
    Queue::fake();
    $this->travelTo('2026-06-16 10:00:00');
    plan();
    Reminder::sole()->update(['last_error' => 'Failed to authenticate as smtp-account']);

    $this->actingAs($this->user)->get(route('reminders.index', $this->company))->assertOk()->assertDontSee('smtp-account');
});
