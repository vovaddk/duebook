<?php

use App\Actions\Bank\ImportStatement;
use App\Enums\Role;
use App\Models\Allocation;
use App\Models\BankTransaction;
use App\Models\Invoice;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\Reminder;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

/*
 * Real processes against a real PostgreSQL. SQLite allows one writer at a time, so it cannot show
 * whether the locks work. In CI a missing database is a failure, not a skipped test.
 */

const WORKERS = 6;

beforeEach(function () {
    if (DB::getDriverName() !== 'pgsql') {
        if (getenv('REQUIRE_POSTGRES')) {
            $this->fail('These tests must run against PostgreSQL here.');
        }

        $this->markTestSkipped('Needs PostgreSQL, see the README.');
    }

    static $migrated = false;

    if (! $migrated) {
        $this->artisan('migrate:fresh')->assertSuccessful();
        $migrated = true;
    }

    [$this->company, $this->user] = company();
    $this->customer = customerOf($this->company);
});

/**
 * Runs one process per task, all released at the same instant.
 *
 * @param  list<array<string, mixed>>  $tasks
 * @return list<array<string, mixed>>
 */
function together(string $job, array $tasks): array
{
    $gate = random_int(1, PHP_INT_MAX);
    DB::select('select pg_advisory_lock(?)', [$gate]);
    $processes = [];

    foreach ($tasks as $task) {
        $task = [...$task, 'job' => $job, 'gate' => $gate, 'company' => test()->company->id, 'user' => test()->user->id];
        $process = new Process([PHP_BINARY, __DIR__.'/worker.php', base64_encode(json_encode($task, JSON_THROW_ON_ERROR))], env: [
            'APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'MAIL_MAILER' => 'array', 'QUEUE_CONNECTION' => 'database', 'CACHE_STORE' => 'array',
        ], timeout: 90);
        $process->start();
        $processes[] = $process;
    }

    foreach ($processes as $process) {
        $process->waitUntil(static fn (string $type, string $output): bool => str_contains($process->getOutput(), 'ready'));
    }

    DB::select('select pg_advisory_unlock(?)', [$gate]);
    $outcomes = [];

    foreach ($processes as $process) {
        $process->wait();
        $lines = explode("\n", trim($process->getOutput()));
        $outcome = json_decode((string) end($lines), true);
        expect($outcome)->toBeArray("Worker failed: {$process->getOutput()}{$process->getErrorOutput()}")->not->toHaveKey('error');
        $outcomes[] = $outcome;
    }

    return $outcomes;
}

function successes(array $outcomes): int
{
    return count(array_filter($outcomes, static fn (array $outcome): bool => array_key_exists('result', $outcome)));
}

test('invoices issued at the same time get numbers without gaps or repeats', function () {
    // A customer per process, so the customers' locks cannot be what puts them in order.
    $tasks = array_map(function (): array {
        $customer = customerOf($this->company);

        return ['invoices' => array_map(fn () => draftInvoice($this->company, $this->user, $customer, [line(100)])->id, range(1, 5))];
    }, range(1, WORKERS));
    $numbers = array_merge(...array_column(together('issue', $tasks), 'result'));
    sort($numbers);

    expect($numbers)->toBe(array_map(fn (int $number) => sprintf('INV-%d-%04d', $this->company->today()->year, $number), range(1, WORKERS * 5)));
    expectLedgerToAddUp();
});

test('one draft issued by several people gets one number', function () {
    $draft = draftInvoice($this->company, $this->user, $this->customer, [line(100)]);
    $outcomes = together('issue', array_fill(0, WORKERS, ['invoices' => [$draft->id]]));

    expect(array_unique(array_merge(...array_column($outcomes, 'result'))))->toHaveCount(1);
    expectLedgerToAddUp();
});

test('one payment request sent several times at once records one payment', function () {
    $invoice = issuedInvoice($this->company, $this->user, $this->customer, [line(10000)]);
    $task = ['customer' => $this->customer->id, 'invoice' => $invoice->id, 'amount' => 4000, 'key' => (string) Str::uuid()];
    $outcomes = together('pay', array_fill(0, WORKERS, $task));

    expect(array_unique(array_column($outcomes, 'result')))->toHaveCount(1)->and(Payment::count())->toBe(1)->and(balance($invoice))->toBe(6000);
});

test('different payments at once never put more on an invoice than it needs', function () {
    $invoice = issuedInvoice($this->company, $this->user, $this->customer, [line(10000)]);
    $outcomes = together('pay', array_map(fn () => [
        'customer' => $this->customer->id, 'invoice' => $invoice->id, 'amount' => 4000, 'key' => (string) Str::uuid(),
    ], range(1, WORKERS)));

    // Three payments cover the invoice; the rest are told there is nothing left to pay.
    expect(successes($outcomes))->toBe(3)->and(balance($invoice))->toBe(0);
    expectLedgerToAddUp();
});

test('refunds at once never return more than was paid', function () {
    $payment = pay($this->company, $this->user, $this->customer, 10000);
    $outcomes = together('refund', array_map(fn () => ['payment' => $payment->id, 'amount' => 3000, 'key' => (string) Str::uuid()], range(1, WORKERS)));

    expect(successes($outcomes))->toBe(3);
    expectLedgerToAddUp();
});

test('credit notes at once never credit more than was invoiced', function () {
    $invoice = issuedInvoice($this->company, $this->user, $this->customer, [line(3333, 2000, 2000)]);
    pay($this->company, $this->user, $this->customer, $invoice->total_minor, $invoice);
    $outcomes = together('credit', array_map(fn () => [
        'invoice' => $invoice->id, 'quantities' => [$invoice->lines()->value('id') => 1000], 'key' => (string) Str::uuid(),
    ], range(1, WORKERS)));

    expect(successes($outcomes))->toBe(2)->and((int) $invoice->creditNotes()->sum('total_minor'))->toBe($invoice->total_minor)->and(balance($invoice))->toBe(0);
    expectLedgerToAddUp();
});

test('one credit cannot be spent on several invoices at once', function () {
    pay($this->company, $this->user, $this->customer, 10000);
    $invoices = array_map(fn () => issuedInvoice($this->company, $this->user, $this->customer, [line(4000)]), range(1, WORKERS));
    together('apply', array_map(fn (Invoice $invoice) => ['invoice' => $invoice->id, 'key' => (string) Str::uuid()], $invoices));

    expect((int) Allocation::query()->sum('amount_minor'))->toBe(10000);
    expectLedgerToAddUp();
});

test('a bank row confirmed by several people is recorded once', function () {
    app(ImportStatement::class)->handle($this->company, $this->user, 'a.csv', "Date;Amount\n2026-01-10;50.00\n");
    $transaction = BankTransaction::sole();
    // Everyone picks another customer, so only the lock on the bank row can keep them apart.
    $outcomes = together('confirm', array_map(fn () => [
        'transaction' => $transaction->id, 'customer' => customerOf($this->company)->id, 'key' => (string) Str::uuid(),
    ], range(1, WORKERS)));

    expect(successes($outcomes))->toBe(1)->and(Payment::count())->toBe(1);
});

test('two owners cannot both step down at once', function () {
    $other = User::factory()->create();
    Membership::create(['company_id' => $this->company->id, 'user_id' => $other->id, 'role' => Role::Owner]);
    $outcomes = together('step-down', $this->company->memberships()->pluck('id')->map(fn ($id) => ['membership' => $id])->all());

    expect(successes($outcomes))->toBe(1)->and($this->company->memberships()->where('role', Role::Owner)->count())->toBe(1);
});

test('several planners and workers send one reminder', function () {
    issuedInvoice($this->company, $this->user, $this->customer, [line(4000)]);
    // The planner looks at the real clock in its own process, so every stage is already due and
    // the time zone is one where it is working hours now.
    $hour = (int) now('UTC')->format('G');
    $this->company->update(['reminder_offsets' => [-30], 'timezone' => $hour < 11 ? 'Asia/Tokyo' : 'Europe/London']);
    $outcomes = together('plan', array_fill(0, WORKERS, []));
    expect(array_sum(array_column($outcomes, 'result')))->toBe(1);

    $reminder = Reminder::sole();
    together('send', array_fill(0, WORKERS, ['reminder' => $reminder->id]));
    expect($reminder->refresh()->only(['attempts']))->toBe(['attempts' => 1])->and($reminder->status->value)->toBe('sent')
        ->and($reminder->invoice->links()->count())->toBe(1);
});
