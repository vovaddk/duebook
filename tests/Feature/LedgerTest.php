<?php

use App\Actions\Invoices\IssueCreditNote;
use App\Actions\Invoices\IssueInvoice;
use App\Actions\Invoices\SaveInvoiceDraft;
use App\Actions\Payments\ApplyCredit;
use App\Actions\Payments\RecordPayment;
use App\Actions\Payments\ReturnPayment;
use App\Enums\DiscountType;
use App\Enums\InvoiceState;
use App\Exceptions\RuleViolation;
use App\Models\Allocation;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\DebtReport;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo('2026-06-15 10:00:00');
    [$this->company, $this->user] = company();
    $this->customer = customerOf($this->company);
});

afterEach(function () {
    expectLedgerToAddUp();
});

function creditNote(Invoice $invoice, array $quantities, ?string $key = null): Invoice
{
    return app(IssueCreditNote::class)->handle($invoice, test()->user, $key ?? (string) Str::uuid(), $quantities, 'Wrong quantity');
}

function refund(Payment $payment, int $amount, ?string $key = null): Payment
{
    return app(ReturnPayment::class)->refund(test()->company, $payment, test()->user, $key ?? (string) Str::uuid(), $amount, '2026-06-15', null);
}

function state(Invoice $invoice): InvoiceState
{
    return Invoice::query()->withBalance()->findOrFail($invoice->id)->state(test()->company->today());
}

test('the full path: customer, invoice, payment, debt', function () {
    $invoice = issuedInvoice($this->company, $this->user, $this->customer, [line(10000, 2000, 2000)]);

    expect($invoice->number)->toBe('INV-2026-0001')
        ->and($invoice->issue_date->toDateString())->toBe('2026-06-15')
        ->and($invoice->due_date->toDateString())->toBe('2026-06-29')
        ->and(balance($invoice))->toBe(24000)
        ->and(state($invoice))->toBe(InvoiceState::Open);

    pay($this->company, $this->user, $this->customer, 9000, $invoice);
    expect(balance($invoice))->toBe(15000)->and(state($invoice))->toBe(InvoiceState::Partial);

    $this->travelTo('2026-06-30 10:00:00');
    expect(state($invoice))->toBe(InvoiceState::Overdue);

    pay($this->company, $this->user, $this->customer, 15000, $invoice);
    expect(balance($invoice))->toBe(0)->and(state($invoice))->toBe(InvoiceState::Paid)
        ->and(app(DebtReport::class)->debtors($this->company))->toBe([]);
});

test('numbers run without gaps and start again each year', function () {
    $numbers = [];

    foreach (['2026-12-30 12:00', '2026-12-31 21:30', '2026-12-31 22:30'] as $moment) {
        $this->travelTo($moment);
        $numbers[] = issuedInvoice($this->company, $this->user, $this->customer, [line(100)])->number;
    }

    // 22:30 UTC on 31 December is already the next year in Kyiv.
    expect($numbers)->toBe(['INV-2026-0001', 'INV-2026-0002', 'INV-2027-0001']);
});

test('a failed issue does not use up a number', function () {
    $empty = draftInvoice($this->company, $this->user, $this->customer, [line(0)]);
    expectRule('invoice_is_empty', fn () => app(IssueInvoice::class)->handle($empty, $this->user, 1));

    $good = draftInvoice($this->company, $this->user, $this->customer, [line(100)]);

    try {
        DB::transaction(function () use ($good) {
            app(IssueInvoice::class)->handle($good, $this->user, 1);
            throw new RuntimeException('Something later fails.');
        });
    } catch (RuntimeException) {
    }

    expect(app(IssueInvoice::class)->handle($good->refresh(), $this->user, 1)->number)->toBe('INV-2026-0001');
});

test('issuing twice keeps the first number', function () {
    $draft = draftInvoice($this->company, $this->user, $this->customer, [line(100)]);
    $first = app(IssueInvoice::class)->handle($draft, $this->user, 1);
    $second = app(IssueInvoice::class)->handle($draft, $this->user, 1);

    expect($second->number)->toBe($first->number)
        ->and(issuedInvoice($this->company, $this->user, $this->customer, [line(100)])->number)->toBe('INV-2026-0002');
});

test('two people editing one draft do not overwrite each other', function () {
    $draft = draftInvoice($this->company, $this->user, $this->customer, [line(100)]);
    $data = ['customer_id' => $this->customer->id, 'payment_terms_days' => 14, 'discount_type' => DiscountType::Percent, 'discount_value' => 0, 'notes' => null];
    app(SaveInvoiceDraft::class)->update($draft, $this->user, 1, [...$data, 'lines' => [line(200)]]);

    expectRule('draft_changed_by_someone', fn () => app(SaveInvoiceDraft::class)->update($draft, $this->user, 1, [...$data, 'lines' => [line(300)]]));
    expectRule('draft_changed_by_someone', fn () => app(IssueInvoice::class)->handle($draft, $this->user, 1));
    expect($draft->refresh()->total_minor)->toBe(200);
});

test('an issued invoice cannot be edited through the application', function () {
    $invoice = issuedInvoice($this->company, $this->user, $this->customer, [line(100)]);

    expectRule('invoice_already_issued', fn () => app(SaveInvoiceDraft::class)->update($invoice, $this->user, 1, [
        'customer_id' => $this->customer->id, 'payment_terms_days' => 14, 'discount_type' => DiscountType::Percent, 'discount_value' => 0, 'notes' => null, 'lines' => [line(1)],
    ]));
});

test('the database refuses to change issued documents and ledger rows', function (Closure $change) {
    $invoice = issuedInvoice($this->company, $this->user, $this->customer, [line(100)]);
    pay($this->company, $this->user, $this->customer, 50, $invoice);

    // Inside a savepoint, because PostgreSQL gives up on a transaction after an error.
    expect(fn () => DB::transaction(fn () => $change()))->toThrow(QueryException::class);
})->with([
    'change an issued invoice' => [fn () => DB::table('invoices')->update(['total_minor' => 1])],
    'delete an issued invoice' => [fn () => DB::table('invoices')->delete()],
    'change a line' => [fn () => DB::table('invoice_lines')->update(['net_minor' => 1])],
    'move a line of a draft onto it' => [function () {
        $draft = draftInvoice(test()->company, test()->user, test()->customer, [line(100)]);
        DB::table('invoice_lines')->where('invoice_id', $draft->id)->update(['invoice_id' => DB::table('invoices')->where('status', 'issued')->value('id'), 'position' => 9]);
    }],
    'delete a line' => [fn () => DB::table('invoice_lines')->delete()],
    'add a line' => [fn () => DB::table('invoice_lines')->insert([
        'invoice_id' => DB::table('invoices')->value('id'), 'position' => 2, 'description' => 'x', 'quantity_milli' => 1,
        'unit_price_minor' => 1, 'tax_rate_bp' => 0, 'gross_minor' => 0, 'discount_minor' => 0, 'net_minor' => 0,
    ])],
    'change a payment' => [fn () => DB::table('payments')->update(['amount_minor' => 1])],
    'delete an allocation' => [fn () => DB::table('allocations')->delete()],
    'rewrite the activity log' => [fn () => DB::table('audit_events')->update(['action' => 'x'])],
]);

test('later edits to the company or customer do not change an issued invoice', function () {
    $name = $this->customer->name;
    $invoice = issuedInvoice($this->company, $this->user, $this->customer, [line(100)]);
    $this->customer->update(['name' => 'Renamed']);

    expect($invoice->refresh()->buyer['name'])->toBe($name);
});

test('repeating a payment request records one payment', function () {
    $invoice = issuedInvoice($this->company, $this->user, $this->customer, [line(10000)]);
    $key = (string) Str::uuid();
    $first = pay($this->company, $this->user, $this->customer, 4000, $invoice, $key);
    $second = pay($this->company, $this->user, $this->customer, 4000, $invoice, strtoupper($key));

    expect($second->id)->toBe($first->id)->and(Payment::count())->toBe(1)->and(balance($invoice))->toBe(6000);
});

test('one key cannot be reused for a different payment', function () {
    $key = (string) Str::uuid();
    pay($this->company, $this->user, $this->customer, 4000, key: $key);

    expectRule('idempotency_conflict', fn () => pay($this->company, $this->user, $this->customer, 5000, key: $key));
    expect(Payment::count())->toBe(1);
});

test('a refused payment does not burn its key', function () {
    $key = (string) Str::uuid();
    $draft = draftInvoice($this->company, $this->user, $this->customer, [line(100)]);
    expectRule('invoice_not_payable', fn () => pay($this->company, $this->user, $this->customer, 100, $draft, $key));
    app(IssueInvoice::class)->handle($draft, $this->user, 1);

    pay($this->company, $this->user, $this->customer, 100, $draft, $key);
    expect(balance($draft))->toBe(0);
});

test('an overpayment becomes credit that can settle another invoice', function () {
    $first = issuedInvoice($this->company, $this->user, $this->customer, [line(10000)]);
    pay($this->company, $this->user, $this->customer, 13000, $first);
    $second = issuedInvoice($this->company, $this->user, $this->customer, [line(5000)]);

    expect(balance($first))->toBe(0)->and(balance($second))->toBe(5000)
        ->and(app(DebtReport::class)->forCustomer($this->company, $this->customer->id))->toBe(['debt_minor' => 5000, 'credit_minor' => 3000]);

    $key = (string) Str::uuid();
    app(ApplyCredit::class)->handle($second, $this->user, $key);
    app(ApplyCredit::class)->handle($second, $this->user, $key);

    expect(balance($second))->toBe(2000)
        ->and(app(DebtReport::class)->forCustomer($this->company, $this->customer->id))->toBe(['debt_minor' => 2000, 'credit_minor' => 0]);
    expectRule('no_credit', fn () => app(ApplyCredit::class)->handle($second, $this->user, (string) Str::uuid()));
});

test('a payment without an invoice settles the oldest debts first', function () {
    $late = issuedInvoice($this->company, $this->user, $this->customer, [line(1000)], ['payment_terms_days' => 30]);
    $early = issuedInvoice($this->company, $this->user, $this->customer, [line(1000)], ['payment_terms_days' => 5]);
    pay($this->company, $this->user, $this->customer, 1400);

    expect(balance($early))->toBe(0)->and(balance($late))->toBe(600);
});

test('a refund uses the unused credit first and then reopens the invoice', function () {
    $invoice = issuedInvoice($this->company, $this->user, $this->customer, [line(10000)]);
    $payment = pay($this->company, $this->user, $this->customer, 12000, $invoice);

    refund($payment, 1500);
    expect(balance($invoice))->toBe(0);

    refund($payment, 3500);
    expect(balance($invoice))->toBe(3000);

    expectRule('refund_exceeds_payment', fn () => refund($payment, 7001));
    refund($payment, 7000);
    expect(balance($invoice))->toBe(10000);
    expectRule('nothing_to_refund', fn () => refund($payment, 1));
});

test('a refund cannot itself be refunded', function () {
    $payment = pay($this->company, $this->user, $this->customer, 500);
    $refund = refund($payment, 200);

    expectRule('nothing_to_refund', fn () => refund($refund, 100));
});

test('a mistaken payment is reversed in full, once', function () {
    $invoice = issuedInvoice($this->company, $this->user, $this->customer, [line(10000)]);
    $payment = pay($this->company, $this->user, $this->customer, 10000, $invoice);
    app(ReturnPayment::class)->reverse($this->company, $payment, $this->user, (string) Str::uuid(), null);

    expect(balance($invoice))->toBe(10000)->and(Payment::count())->toBe(2);
    expectRule('nothing_to_refund', fn () => app(ReturnPayment::class)->reverse($this->company, $payment, $this->user, (string) Str::uuid(), null));
});

test('partial credit notes add up to exactly the invoice total', function () {
    // Prices, discount and tax chosen so that every partial credit needs rounding.
    $invoice = issuedInvoice($this->company, $this->user, $this->customer, [line(3333, 3000, 2000, 'A'), line(777, 7000, 700, 'B')], ['discount_value' => 333]);
    [$a, $b] = $invoice->lines()->pluck('id')->all();
    $credited = 0;

    foreach ([[$a => 1000], [$a => 1000, $b => 3000], [$b => 1500], [$a => 1000, $b => 2500]] as $quantities) {
        $credited += creditNote($invoice, $quantities)->total_minor;
    }

    expect($credited)->toBe($invoice->total_minor)->and(balance($invoice))->toBe(0)->and(state($invoice))->toBe(InvoiceState::Credited);
    expectRule('credit_exceeds_quantity', fn () => creditNote($invoice, [$a => 1]));
});

test('random partial credits never leave a stray cent', function () {
    mt_srand(42);

    for ($run = 0; $run < 15; $run++) {
        $invoice = issuedInvoice($this->company, $this->user, $this->customer, [
            line(mt_rand(1, 9999), 1000 * mt_rand(1, 5), 2000), line(mt_rand(1, 9999), 1000 * mt_rand(1, 5), 700), line(mt_rand(1, 9999), 1000 * mt_rand(1, 5), 2000),
        ], ['discount_value' => mt_rand(0, 9000)]);
        $left = $invoice->lines()->pluck('quantity_milli', 'id')->map(fn ($quantity) => (int) $quantity)->all();
        $credited = 0;

        while (array_sum($left) > 0) {
            $part = array_filter(array_map(fn ($quantity) => 1000 * mt_rand(0, intdiv($quantity, 1000)), $left));
            $part = $part ?: array_filter($left);

            try {
                $credited += creditNote($invoice, $part)->total_minor;
            } catch (RuleViolation $violation) {
                expect($violation->rule)->toBe('credit_is_empty');
                $part = array_filter($left);
                $credited += creditNote($invoice, $part)->total_minor;
            }

            foreach ($part as $id => $quantity) {
                $left[$id] -= $quantity;
            }
        }

        expect($credited)->toBe($invoice->total_minor);
    }
});

test('crediting a paid invoice turns the surplus into credit', function () {
    $invoice = issuedInvoice($this->company, $this->user, $this->customer, [line(5000, 2000)]);
    pay($this->company, $this->user, $this->customer, 10000, $invoice);
    $note = creditNote($invoice, [$invoice->lines()->value('id') => 1000]);

    expect($note->number)->toBe('CN-2026-0001')->and($note->total_minor)->toBe(5000)->and(balance($invoice))->toBe(0)
        ->and(app(DebtReport::class)->forCustomer($this->company, $this->customer->id))->toBe(['debt_minor' => 0, 'credit_minor' => 5000])
        ->and(Allocation::query()->where('amount_minor', '<', 0)->sum('amount_minor'))->toEqual(-5000);
});

test('a repeated credit note request issues one document', function () {
    $invoice = issuedInvoice($this->company, $this->user, $this->customer, [line(5000, 2000)]);
    $key = (string) Str::uuid();
    $quantities = [$invoice->lines()->value('id') => 1000];

    expect(creditNote($invoice, $quantities, $key)->id)->toBe(creditNote($invoice, $quantities, $key)->id)->and(balance($invoice))->toBe(5000);
});

test('debt is grouped by age', function () {
    foreach (['2026-02-01' => 100, '2026-04-01' => 200, '2026-05-01' => 400, '2026-05-25' => 800, '2026-06-15' => 1600] as $date => $amount) {
        $this->travelTo("{$date} 10:00");
        issuedInvoice($this->company, $this->user, $this->customer, [line($amount)], ['payment_terms_days' => 10]);
    }

    expect(app(DebtReport::class)->debtors($this->company)[0])->toMatchArray([
        'debt_minor' => 3100, 'overdue_minor' => 1500, 'oldest_due' => '2026-02-11', 'invoices' => 5,
        'buckets' => ['current' => 1600, 'd1_30' => 800, 'd31_60' => 400, 'd61_90' => 200, 'd90_plus' => 100],
    ]);
});

test('an archived customer gets no new invoices', function () {
    $draft = draftInvoice($this->company, $this->user, $this->customer, [line(100)]);
    $this->customer->update(['archived_at' => now()]);

    expectRule('customer_archived', fn () => app(IssueInvoice::class)->handle($draft, $this->user, 1));
    expectRule('customer_archived', fn () => draftInvoice($this->company, $this->user, $this->customer, [line(100)]));
});

test('a payment cannot be dated in the future', function () {
    expectRule('payment_in_future', fn () => app(RecordPayment::class)->handle(
        $this->company, $this->user, (string) Str::uuid(), [...paymentData($this->customer, 100), 'received_on' => '2026-06-16'],
    ));
});

test('PostgreSQL does not let a ledger table be emptied', function (string $table) {
    expect(fn () => DB::transaction(fn () => DB::statement("TRUNCATE {$table} CASCADE")))->toThrow(QueryException::class, 'append-only');
})->with(['invoices', 'invoice_lines', 'payments', 'allocations', 'audit_events'])
    ->skip(fn () => DB::getDriverName() !== 'pgsql', 'SQLite has no TRUNCATE.');

test('a prefix used by the other kind of document is refused', function () {
    $invoice = issuedInvoice($this->company, $this->user, $this->customer, [line(100)]);
    $settings = [
        'name' => 'A', 'legal_name' => 'A', 'timezone' => 'Europe/Kyiv', 'payment_terms_days' => 14, 'default_tax_rate' => '20',
        'reminders_enabled' => true, 'reminder_offsets' => [1],
    ];
    $this->actingAs($this->user);
    $this->put(route('settings.update', $this->company), [...$settings, 'invoice_prefix' => 'NEW', 'credit_note_prefix' => Str::before($invoice->number, '-')])
        ->assertSessionHasErrors(['credit_note_prefix' => __('validation.prefix_used')]);
    $this->put(route('settings.update', $this->company), [...$settings, 'invoice_prefix' => 'NEW', 'credit_note_prefix' => 'CN'])->assertSessionHasNoErrors();
});

test('a large payment can be refunded in one step', function () {
    $payment = pay($this->company, $this->user, $this->customer, 5_000_000_000);
    $this->actingAs($this->user)->post(route('payments.refund', [$this->company, $payment]), ['key' => (string) Str::uuid(), 'amount' => '50000000.00', 'date' => $this->company->today()->toDateString()])
        ->assertSessionHasNoErrors();
});

test('an address with something other than a number is not found', function () {
    $this->actingAs($this->user)->get("/c/{$this->company->slug}/invoices/abc")->assertNotFound();
    tenancy()->enter($this->company);
});

test('a credit note is never late', function () {
    $invoice = issuedInvoice($this->company, $this->user, $this->customer, [line(100)]);
    $note = creditNote($invoice, [$invoice->lines()->value('id') => 1000]);
    $this->travel(60)->days();
    expect(state($note))->toBe(InvoiceState::Open);
});
